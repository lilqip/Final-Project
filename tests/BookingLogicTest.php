<?php
declare(strict_types=1);

require_once __DIR__ . '/../booking_logic.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Time overlap tests
assertTrue(rangesOverlap('09:00', '10:00', '09:30', '10:30') === true, 'Partial overlap returns true');
assertTrue(rangesOverlap('09:00', '10:00', '10:00', '11:00') === false, 'Adjacent slots do not overlap');
assertTrue(rangesOverlap('08:00', '12:00', '09:00', '10:00') === true, 'Contained slot overlaps');

// 2. Double-booking & blocked-slot checks
$bookings = [
    ['start_time' => '09:00', 'end_time' => '10:00', 'status' => 'Confirmed'],
    ['start_time' => '11:00', 'end_time' => '12:00', 'status' => 'Cancelled'],
];
$blocked = [
    ['start_time' => '13:00', 'end_time' => '15:00', 'reason' => 'Maintenance'],
];

$c1 = checkCourtSlotConflict('09:00', '10:00', $bookings, $blocked);
assertTrue($c1['conflict'] === true, 'Rejects double-booked slot');

$c2 = checkCourtSlotConflict('11:00', '12:00', $bookings, $blocked);
assertTrue($c2['conflict'] === false, 'Cancelled booking does not block slot');

$c3 = checkCourtSlotConflict('14:00', '15:00', $bookings, $blocked);
assertTrue($c3['conflict'] === true && str_contains((string) $c3['reason'], 'Maintenance'), 'Rejects manager-blocked maintenance slot');

$c4 = checkCourtSlotConflict('15:00', '16:00', $bookings, $blocked);
assertTrue($c4['conflict'] === false, 'Open slot after blocked window is available');

// 3. Open Play capacity & overbooking prevention
$op1 = validateOpenPlayReservation(10, 8, 2);
assertTrue($op1['ok'] === true && $op1['remaining'] === 0, 'Reserving exact remaining slots succeeds');

$op2 = validateOpenPlayReservation(10, 8, 3);
assertTrue($op2['ok'] === false && $op2['remaining'] === 2, 'Rejects overbooking beyond max_slots');

$op3 = validateOpenPlayReservation(10, 10, 1);
assertTrue($op3['ok'] === false, 'Rejects booking when session is full');

$op4 = validateOpenPlayReservation(10, 6, 0);
assertTrue($op4['ok'] === false, 'Rejects non-positive slot count');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
