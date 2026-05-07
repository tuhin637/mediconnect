<?php
// ============================================================
//  MediConnect BD — API: Available Slots
//  File : api/slots.php
//  Method: GET
//  Params: doctor_id, date
// ============================================================
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once '../config/constants.php';
require_once '../config/database.php';

// Only GET allowed
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

$doctorId = (int)($_GET['doctor_id'] ?? 0);
$date     = trim($_GET['date'] ?? '');

// Validation
if (!$doctorId) {
    echo json_encode(['success' => false, 'message' => 'doctor_id প্রয়োজন।']);
    exit;
}
if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['success' => false, 'message' => 'সঠিক তারিখ দাও (YYYY-MM-DD)।']);
    exit;
}
if (strtotime($date) < strtotime('today')) {
    echo json_encode(['success' => false, 'message' => 'অতীতের তারিখ দেওয়া যাবে না।']);
    exit;
}

// Doctor exists?
$doctor = db_row(
    "SELECT d.id FROM doctors d JOIN users u ON d.user_id = u.id
     WHERE d.id = ? AND d.is_verified = 1 AND u.is_active = 1",
    [$doctorId]
);
if (!$doctor) {
    echo json_encode(['success' => false, 'message' => 'Doctor পাওয়া যায়নি।']);
    exit;
}

// Day name থেকে schedule আনো
$dayName  = date('l', strtotime($date)); // e.g. "Saturday"
$schedule = db_row(
    "SELECT * FROM doctor_schedules
     WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1",
    [$doctorId, $dayName]
);

if (!$schedule) {
    echo json_encode([
        'success' => true,
        'slots'   => [],
        'message' => 'এই দিনে কোনো schedule নেই।'
    ]);
    exit;
}

// Slots generate করো
$slots    = [];
$duration = (int)$schedule['slot_duration'];
[$sh, $sm] = array_map('intval', explode(':', $schedule['start_time']));
[$eh, $em] = array_map('intval', explode(':', $schedule['end_time']));
$endMins   = $eh * 60 + $em;

while ($sh * 60 + $sm < $endMins) {
    $slots[] = sprintf('%02d:%02d:00', $sh, $sm);
    $sm += $duration;
    if ($sm >= 60) {
        $sh += intdiv($sm, 60);
        $sm %= 60;
    }
}

// Already booked slots বাদ দাও
$booked = db_rows(
    "SELECT appt_time FROM appointments
     WHERE doctor_id = ? AND appt_date = ?
     AND status NOT IN ('cancelled','no_show')",
    [$doctorId, $date]
);
$bookedTimes = array_column($booked, 'appt_time');

$availableSlots = array_values(array_filter(
    $slots,
    fn($s) => !in_array($s, $bookedTimes)
));

// Format for display
$formatted = array_map(fn($s) => [
    'value'   => $s,
    'display' => date('h:i A', strtotime($s)),
    'booked'  => false
], $availableSlots);

echo json_encode([
    'success'     => true,
    'doctor_id'   => $doctorId,
    'date'        => $date,
    'day'         => $dayName,
    'total_slots' => count($slots),
    'available'   => count($formatted),
    'slots'       => $formatted
]);