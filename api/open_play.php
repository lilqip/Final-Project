<?php
declare(strict_types=1);

require_once __DIR__ . '/../access_control.php';
require_once __DIR__ . '/../booking_logic.php';

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(['ok' => false, 'error' => 'Database unavailable.'], 503);
}

$user = requireAuthApi($conn);
$accId = (int) $user['acc_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $includePast = filter_var($_GET['include_past'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    $mineOnly = filter_var($_GET['mine'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

    try {
        $where = $includePast ? "1=1" : "op.[date] >= CAST(GETDATE() AS DATE)";
        $sessions = dbFetchAll(
            $conn,
            "SELECT op.open_play_id,
                    ISNULL(op.title, c.name + N' Open Play') AS title,
                    op.description,
                    op.court_id,
                    op.[date],
                    CONVERT(VARCHAR(5), op.start_time, 108) AS start_time,
                    CONVERT(VARCHAR(5), op.end_time, 108) AS end_time,
                    op.max_slots,
                    op.price,
                    op.status,
                    c.name AS court_name,
                    v.venue_id,
                    v.name AS venue_name,
                    v.location AS venue_location,
                    CASE WHEN v.acc_id = ? THEN 1 ELSE 0 END AS is_own_venue
             FROM dbo.open_play op
             INNER JOIN dbo.court c ON c.court_id = op.court_id
             INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
             WHERE {$where} AND ISNULL(op.status, N'Scheduled') <> N'Cancelled'
             ORDER BY op.[date] ASC, op.start_time ASC",
            [$accId]
        );

        $reservations = dbFetchAll(
            $conn,
            "SELECT sr.open_play_id, sr.user_id, sr.slots_reserved, sr.receipt_code, sr.status,
                    a.full_name, a.username
             FROM dbo.slots_reserved sr
             INNER JOIN dbo.Account_Details a ON a.acc_id = sr.user_id
             WHERE ISNULL(sr.status, N'Joined') <> N'Left'"
        );

        $rosterBySession = [];
        foreach ($reservations as $res) {
            $opId = (int) $res['open_play_id'];
            $rosterBySession[$opId][] = $res;
        }

        $result = [];
        foreach ($sessions as $s) {
            $opId = (int) $s['open_play_id'];
            $roster = $rosterBySession[$opId] ?? [];
            $taken = 0;
            $mySlots = 0;
            $myReceipt = null;
            $players = [];

            foreach ($roster as $r) {
                $cnt = (int) $r['slots_reserved'];
                $taken += $cnt;
                if ((int) $r['user_id'] === $accId) {
                    $mySlots += $cnt;
                    $myReceipt = $r['receipt_code'];
                }
                $players[] = [
                    'user_id' => (int) $r['user_id'],
                    'full_name' => (string) ($r['full_name'] ?: $r['username']),
                    'slots_reserved' => $cnt,
                ];
            }

            if ($mineOnly && $mySlots === 0) {
                continue;
            }

            $s['slots_taken'] = $taken;
            $s['slots_remaining'] = max(0, (int) $s['max_slots'] - $taken);
            $s['my_slots'] = $mySlots;
            $s['my_receipt_code'] = $myReceipt;
            $s['roster'] = $players;
            $result[] = $s;
        }

        sqlsrv_close($conn);
        jsonResponse(['ok' => true, 'sessions' => $result]);
    } catch (Throwable $e) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Failed to load open play sessions.'], 500);
    }
}

if ($method === 'POST') {
    $body = readJsonBody();
    $action = trim((string) ($body['action'] ?? 'join'));
    $openPlayId = (int) ($body['open_play_id'] ?? 0);

    if ($openPlayId <= 0) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Invalid open_play_id.'], 400);
    }

    if (!sqlsrv_begin_transaction($conn)) {
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Could not start transaction.'], 500);
    }

    try {
        $session = dbFetchOne(
            $conn,
            "SELECT open_play_id, max_slots, price, status FROM dbo.open_play WITH (UPDLOCK, HOLDLOCK) WHERE open_play_id = ?",
            [$openPlayId]
        );
        if (!$session || ($session['status'] ?? '') === 'Cancelled') {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'Open play session not found.'], 404);
        }

        if ($action === 'leave') {
            $affected = dbExecute(
                $conn,
                "DELETE FROM dbo.slots_reserved WHERE open_play_id = ? AND user_id = ?",
                [$openPlayId, $accId]
            );
            sqlsrv_commit($conn);
            sqlsrv_close($conn);
            if ($affected === 0) {
                jsonResponse(['ok' => false, 'error' => 'You have no reservation in this session.'], 404);
            }
            jsonResponse(['ok' => true, 'message' => 'You have left the Open Play session and your slots were freed.']);
        }

        // Checked after "leave" so an existing reservation can always be given up.
        $ownVenue = dbFetchOne(
            $conn,
            "SELECT v.venue_id
             FROM dbo.open_play op
             INNER JOIN dbo.court c ON c.court_id = op.court_id
             INNER JOIN dbo.Venues v ON v.venue_id = c.venue_id
             WHERE op.open_play_id = ? AND v.acc_id = ?",
            [$openPlayId, $accId]
        );
        if ($ownVenue) {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => 'You cannot join a session at your own venue.'], 403);
        }

        $requestedSlots = (int) ($body['slots'] ?? 1);
        $agg = dbFetchOne(
            $conn,
            "SELECT ISNULL(SUM(slots_reserved), 0) AS total_taken
             FROM dbo.slots_reserved WITH (UPDLOCK, HOLDLOCK)
             WHERE open_play_id = ? AND ISNULL(status, N'Joined') <> N'Left'",
            [$openPlayId]
        );
        $taken = (int) ($agg['total_taken'] ?? 0);
        $check = validateOpenPlayReservation((int) $session['max_slots'], $taken, $requestedSlots);
        if (!$check['ok']) {
            sqlsrv_rollback($conn);
            sqlsrv_close($conn);
            jsonResponse(['ok' => false, 'error' => $check['error']], 409);
        }

        $existing = dbFetchOne(
            $conn,
            "SELECT reservation_id, slots_reserved, receipt_code FROM dbo.slots_reserved WHERE open_play_id = ? AND user_id = ?",
            [$openPlayId, $accId]
        );

        if ($existing) {
            $newCount = (int) $existing['slots_reserved'] + $requestedSlots;
            $receipt = (string) ($existing['receipt_code'] ?: generateReceiptCode('OP'));
            dbExecute(
                $conn,
                "UPDATE dbo.slots_reserved SET slots_reserved = ?, receipt_code = ?, status = N'Joined' WHERE reservation_id = ?",
                [$newCount, $receipt, (int) $existing['reservation_id']]
            );
        } else {
            $receipt = generateReceiptCode('OP');
            dbExecute(
                $conn,
                "INSERT INTO dbo.slots_reserved (open_play_id, user_id, slots_reserved, receipt_code, status)
                 VALUES (?, ?, ?, ?, N'Joined')",
                [$openPlayId, $accId, $requestedSlots, $receipt]
            );
        }

        sqlsrv_commit($conn);
        sqlsrv_close($conn);
        jsonResponse([
            'ok' => true,
            'receipt_code' => $receipt,
            'slots_reserved' => $requestedSlots,
            'remaining_slots' => $check['remaining'],
            'message' => 'Reserved ' . $requestedSlots . ' slot(s) for Open Play.',
        ], 201);
    } catch (Throwable $e) {
        sqlsrv_rollback($conn);
        sqlsrv_close($conn);
        jsonResponse(['ok' => false, 'error' => 'Failed to update Open Play reservation.'], 500);
    }
}

sqlsrv_close($conn);
jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
