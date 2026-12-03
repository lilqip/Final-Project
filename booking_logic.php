<?php
declare(strict_types=1);

/**
 * Pure domain helpers for court booking conflict checks, blocked-slot checks,
 * open-play capacity math, and receipt generation.
 */

function parseMinutes(string $hhmm): int
{
    $parts = explode(':', trim($hhmm));
    if (count($parts) < 2) {
        throw new InvalidArgumentException("Invalid time format: {$hhmm}");
    }
    $h = (int) $parts[0];
    $m = (int) $parts[1];
    if ($h < 0 || $h > 23 || $m < 0 || $m > 59) {
        throw new InvalidArgumentException("Time out of range: {$hhmm}");
    }
    return $h * 60 + $m;
}

function formatMinutes(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d', $h, $m);
}

/**
 * Returns true if [startA, endA) overlaps [startB, endB).
 * Adjacent slots (e.g. 09:00-10:00 and 10:00-11:00) do NOT overlap.
 */
function rangesOverlap(string $startA, string $endA, string $startB, string $endB): bool
{
    $a1 = parseMinutes($startA);
    $a2 = parseMinutes($endA);
    $b1 = parseMinutes($startB);
    $b2 = parseMinutes($endB);
    if ($a2 <= $a1 || $b2 <= $b1) {
        throw new InvalidArgumentException('End time must be after start time.');
    }
    return $a1 < $b2 && $a2 > $b1;
}

/**
 * Checks if a requested [start, end) conflicts with any active booking or blocked slot.
 * Returns ['conflict' => bool, 'reason' => string|null].
 */
function checkCourtSlotConflict(
    string $startTime,
    string $endTime,
    array $activeBookings,
    array $blockedSlots
): array {
    foreach ($blockedSlots as $block) {
        if (rangesOverlap($startTime, $endTime, (string) $block['start_time'], (string) $block['end_time'])) {
            $reason = trim((string) ($block['reason'] ?? ''));
            return [
                'conflict' => true,
                'reason' => $reason !== '' ? "Blocked ({$reason})" : 'Blocked by venue manager',
            ];
        }
    }

    foreach ($activeBookings as $booking) {
        $status = strtolower(trim((string) ($booking['status'] ?? 'confirmed')));
        if ($status === 'cancelled') {
            continue;
        }
        if (rangesOverlap($startTime, $endTime, (string) $booking['start_time'], (string) $booking['end_time'])) {
            return [
                'conflict' => true,
                'reason' => 'Already booked for this time slot',
            ];
        }
    }

    return ['conflict' => false, 'reason' => null];
}

/**
 * Builds hourly availability slots between openHour and closeHour.
 */
function buildHourlyAvailability(
    array $activeBookings,
    array $blockedSlots,
    int $openHour = 6,
    int $closeHour = 22
): array {
    $slots = [];
    for ($h = $openHour; $h < $closeHour; $h++) {
        $start = sprintf('%02d:00', $h);
        $end = sprintf('%02d:00', $h + 1);
        $check = checkCourtSlotConflict($start, $end, $activeBookings, $blockedSlots);
        $status = 'available';
        if ($check['conflict']) {
            $status = str_starts_with((string) $check['reason'], 'Blocked') ? 'blocked' : 'booked';
        }
        $slots[] = [
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
            'reason' => $check['reason'],
        ];
    }
    return $slots;
}

/**
 * Validates whether $requestedSlots can be reserved for an Open Play session.
 * Returns ['ok' => bool, 'remaining' => int, 'error' => string|null].
 */
function validateOpenPlayReservation(int $maxSlots, int $currentlyReserved, int $requestedSlots): array
{
    if ($requestedSlots < 1) {
        return ['ok' => false, 'remaining' => max(0, $maxSlots - $currentlyReserved), 'error' => 'Must reserve at least 1 slot.'];
    }
    $remaining = max(0, $maxSlots - $currentlyReserved);
    if ($requestedSlots > $remaining) {
        return [
            'ok' => false,
            'remaining' => $remaining,
            'error' => $remaining === 0 ? 'This session is already full.' : "Only {$remaining} slot(s) remaining.",
        ];
    }
    return ['ok' => true, 'remaining' => $remaining - $requestedSlots, 'error' => null];
}

function generateReceiptCode(string $prefix = 'PB'): string
{
    $datePart = date('Ymd');
    $randPart = strtoupper(bin2hex(random_bytes(3)));
    return "{$prefix}-{$datePart}-{$randPart}";
}
