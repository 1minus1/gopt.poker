<?php
// Issue #7: a matrix stays open on the event day (America/New_York) and closes the day after.
$dir = sys_get_temp_dir() . '/gopt-event-day-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
putenv('GOPT_HISTORY_STORE_DIR=' . $dir);
require __DIR__ . '/../api/matrix-lib.php';
function expect($condition, $message) { if (!$condition) throw new RuntimeException($message); }

$eastern = new DateTimeZone('America/New_York');
$today = (new DateTimeImmutable('now', $eastern))->format('Y-m-d');
$yesterday = (new DateTimeImmutable('yesterday', $eastern))->format('Y-m-d');
$tomorrow = (new DateTimeImmutable('tomorrow', $eastern))->format('Y-m-d');

expect(gopt_matrix_date_is_editable($today), 'Today should be editable');
expect(gopt_matrix_date_is_editable($tomorrow), 'Tomorrow should be editable');
expect(!gopt_matrix_date_is_editable($yesterday), 'Yesterday should be closed');

$matrix = ['id' => 'event-day', 'name' => 'Event day', 'dates' => [['id' => $today, 'date' => $today]], 'responses' => []];
expect(gopt_matrix_is_editable($matrix), 'A same-day matrix should be editable');
expect(gopt_matrix_date_can_accept_response($matrix, $today), 'Same-day responses should be accepted');

$locked = ['id' => 'locked', 'name' => 'Locked', 'deltaLockedDateId' => $today,
    'dates' => [['id' => $today, 'date' => $today], ['id' => $tomorrow, 'date' => $tomorrow]], 'responses' => []];
expect(gopt_matrix_is_editable($locked), 'A matrix delta-locked to today should stay editable');

$past = ['id' => 'past', 'name' => 'Past', 'dates' => [['id' => $yesterday, 'date' => $yesterday]], 'responses' => []];
expect(!gopt_matrix_is_editable($past), 'A matrix with only past dates should be closed');

echo "Matrix event-day checks passed\n";
