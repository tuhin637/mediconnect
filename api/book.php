<?php
// ============================================================
//  MediConnect BD — API: Appointment Book / Call Actions
//  File : api/book.php
//  Method: POST (JSON body)
//  Actions: book, confirm, cancel, end_call, save_chat
// ============================================================
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/constants.php';
require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST only']);
    exit;
}

// JSON body বা POST form
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) $input = $_POST;

$action = $input['action'] ?? 'book';

// ========================
//  Action: end_call
// ========================
if ($action === 'end_call') {
    if (!is_logged_in()) {
        echo json_encode(['success' => false, 'message' => 'Login required']);
        exit;
    }
    $apptId = (int)($input['appt_id'] ?? 0);
    if ($apptId) {
        db_run(
            "UPDATE appointments SET status = 'completed', ended_at = NOW()
             WHERE id = ? AND status IN ('ongoing','confirmed')",
            [$apptId]
        );
    }
    echo json_encode(['success' => true]);
    exit;
}

// ========================
//  Action: save_chat
// ========================
if ($action === 'save_chat') {
    if (!is_logged_in()) {
        echo json_encode(['success' => false, 'message' => 'Login required']);
        exit;
    }
    $roomId  = trim($input['room_id'] ?? '');
    $message = trim($input['message'] ?? '');
    if ($roomId && $message) {
        db_insert(
            "INSERT INTO chat_messages (room_id, sender_id, message) VALUES (?,?,?)",
            [$roomId, $_SESSION['user_id'], $message]
        );
    }
    echo json_encode(['success' => true]);
    exit;
}

// ========================
//  Action: confirm / cancel  (doctor dashboard)
// ========================
if ($action === 'confirm' || $action === 'cancel') {
    if (!is_logged_in()) {
        echo json_encode(['success' => false, 'message' => 'Login required']);
        exit;
    }

    // CSRF check — token comes in JSON body
    $csrfToken = $input['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals(csrf_token(), $csrfToken)) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
        exit;
    }

    $apptId  = (int)($input['appointment_id'] ?? 0);
    $userId  = (int)$_SESSION['user_id'];
    $role    = $_SESSION['user_role'] ?? '';

    if (!$apptId) {
        echo json_encode(['success' => false, 'message' => 'Appointment ID নেই।']);
        exit;
    }

    // Verify this appointment belongs to this doctor (or admin)
    if ($role === ROLE_DOCTOR) {
        $doctor = db_row("SELECT id FROM doctors WHERE user_id = ?", [$userId]);
        if (!$doctor) {
            echo json_encode(['success' => false, 'message' => 'Doctor profile পাওয়া যায়নি।']);
            exit;
        }
        $appt = db_row(
            "SELECT a.id, a.patient_id, a.status FROM appointments a
             WHERE a.id = ? AND a.doctor_id = ?",
            [$apptId, $doctor['id']]
        );
    } elseif ($role === ROLE_ADMIN) {
        $appt = db_row("SELECT id, patient_id, status FROM appointments WHERE id = ?", [$apptId]);
    } else {
        echo json_encode(['success' => false, 'message' => 'অনুমতি নেই।']);
        exit;
    }

    if (!$appt) {
        echo json_encode(['success' => false, 'message' => 'Appointment পাওয়া যায়নি।']);
        exit;
    }

    if ($action === 'confirm') {
        db_run(
            "UPDATE appointments SET status = 'confirmed', updated_at = NOW() WHERE id = ?",
            [$apptId]
        );
        // Notify patient
        db_insert(
            "INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,'appointment',?)",
            [
                $appt['patient_id'],
                'Appointment নিশ্চিত হয়েছে ✅',
                'আপনার appointment ডাক্তার কর্তৃক নিশ্চিত করা হয়েছে।',
                '/app/views/patient/dashboard.php'
            ]
        );
        echo json_encode(['success' => true, 'message' => 'Appointment নিশ্চিত হয়েছে।']);
    } else {
        // cancel
        db_run(
            "UPDATE appointments SET status = 'cancelled', updated_at = NOW() WHERE id = ?",
            [$apptId]
        );
        db_insert(
            "INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,'appointment',?)",
            [
                $appt['patient_id'],
                'Appointment বাতিল হয়েছে ❌',
                'দুঃখিত, আপনার appointment বাতিল করা হয়েছে।',
                '/app/views/patient/dashboard.php'
            ]
        );
        echo json_encode(['success' => true, 'message' => 'Appointment বাতিল হয়েছে।']);
    }
    exit;
}

// ========================
//  Action: book (default)
// ========================
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

// Validate CSRF — pass token from JSON input so verify_csrf doesn't read empty $_POST
if (!empty($input['csrf_token'])) {
    $csrfToken = $input['csrf_token'];
    if (empty($csrfToken) || !hash_equals(csrf_token(), $csrfToken)) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }
}

$patientId = (int)$_SESSION['user_id'];
$doctorId  = (int)($input['doctor_id'] ?? 0);
$apptDate  = $input['appt_date']  ?? '';
$apptTime  = $input['appt_time']  ?? '';
$apptType  = $input['appt_type']  ?? 'online';
$complaint = trim($input['complaint'] ?? '');

$errors = [];

if (!$doctorId)
    $errors['doctor'] = 'Doctor নির্বাচন করো।';
if (empty($apptDate) || strtotime($apptDate) < strtotime('today'))
    $errors['date'] = 'সঠিক তারিখ দাও।';
if (empty($apptTime))
    $errors['time'] = 'সময় নির্বাচন করো।';
if (!in_array($apptType, ['online', 'in_person']))
    $errors['type'] = 'Appointment ধরন নির্বাচন করো।';

if (!empty($errors)) {
    echo json_encode(['success' => false, 'errors' => $errors]);
    exit;
}

// Slot already taken?
$slotTaken = db_exists(
    "SELECT id FROM appointments
     WHERE doctor_id = ? AND appt_date = ? AND appt_time = ?
     AND status NOT IN ('cancelled','no_show')",
    [$doctorId, $apptDate, $apptTime]
);
if ($slotTaken) {
    echo json_encode(['success' => false, 'errors' => ['time' => 'এই slot টি আগেই নেওয়া হয়েছে।']]);
    exit;
}

// Doctor fee
$doctor = db_row(
    "SELECT consultation_fee, chamber_fee FROM doctors WHERE id = ?",
    [$doctorId]
);
if (!$doctor) {
    echo json_encode(['success' => false, 'message' => 'Doctor পাওয়া যায়নি।']);
    exit;
}
$fee    = ($apptType === 'online') ? (float)$doctor['consultation_fee'] : (float)$doctor['chamber_fee'];
$roomId = ($apptType === 'online')
    ? WEBRTC_ROOM_PREFIX . $doctorId . '_' . bin2hex(random_bytes(6))
    : null;

$apptId = db_insert(
    "INSERT INTO appointments
        (patient_id, doctor_id, appt_date, appt_time, appt_type, chief_complaint, room_id, status)
     VALUES (?,?,?,?,?,?,?,'pending')",
    [$patientId, $doctorId, $apptDate, $apptTime, $apptType, $complaint, $roomId]
);

// Payment record (pending)
$platformFee    = round($fee * PLATFORM_FEE_PERCENT / 100, 2);
$doctorEarnings = $fee - $platformFee;
db_insert(
    "INSERT INTO payments
        (appointment_id, patient_id, doctor_id, amount, platform_fee, doctor_earnings, payment_method, status)
     VALUES (?,?,?,?,?,?,'bkash','pending')",
    [$apptId, $patientId, $doctorId, $fee, $platformFee, $doctorEarnings]
);

// Notification
db_insert(
    "INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,'appointment',?)",
    [
        $patientId,
        'Appointment নেওয়া হয়েছে',
        "তারিখ: $apptDate, সময়: $apptTime",
        '/app/views/patient/dashboard.php'
    ]
);

echo json_encode([
    'success'  => true,
    'appt_id'  => (int)$apptId,
    'fee'      => $fee,
    'redirect' => APP_URL . '/app/views/patient/booking.php?appt=' . $apptId
]);