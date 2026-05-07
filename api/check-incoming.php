<?php
// ============================================================
//  MediConnect BD — Incoming Video Call Checker
//  File : api/check-incoming.php
//  Info : Doctor dashboard এই endpoint poll করে প্রতি 5 সেকেন্ডে
//         Patient call room এ join করলে doctor কে alert দেখায়
// ============================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store');

require_once '../config/constants.php';
require_once '../config/database.php';

require_login();

// শুধু doctor access করতে পারবে
if (!is_role(ROLE_DOCTOR)) {
    echo json_encode(['incoming' => false]);
    exit;
}

// এই doctor এর id বের করো
$doctorId = db_value("SELECT id FROM doctors WHERE user_id = ?", [$_SESSION['user_id']]);
if (!$doctorId) {
    echo json_encode(['incoming' => false]);
    exit;
}

// Doctor এর confirmed online appointments যেগুলোতে patient joined signal আছে (last 3 মিনিটে)
$rows = db_rows(
    "SELECT a.id AS appt_id, a.room_id,
            pu.name AS patient_name, pu.avatar AS patient_avatar,
            a.appt_time, a.appt_date
     FROM appointments a
     JOIN users pu ON a.patient_id = pu.id
     WHERE a.doctor_id   = ?
       AND a.appt_type   = 'online'
       AND a.status      IN ('confirmed', 'ongoing')
       AND a.room_id     IS NOT NULL
       AND EXISTS (
           SELECT 1 FROM rtc_signals rs
           WHERE rs.room_id      = a.room_id
             AND rs.signal_type  = 'joined'
             AND rs.sender_role  = 'patient'
             AND rs.created_at   >= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
       )
     ORDER BY a.appt_date ASC, a.appt_time ASC
     LIMIT 1",
    [$doctorId]
);

if (empty($rows)) {
    echo json_encode(['incoming' => false]);
    exit;
}

$call = $rows[0];
echo json_encode([
    'incoming'       => true,
    'appt_id'        => (int)$call['appt_id'],
    'patient_name'   => $call['patient_name'],
    'patient_avatar' => $call['patient_avatar'],
    'appt_time'      => date('h:i A', strtotime($call['appt_time'])),
    'call_url'       => APP_URL . '/public/video-call.php?appt=' . $call['appt_id'],
]);