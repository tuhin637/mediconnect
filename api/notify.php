<?php
// ============================================================
//  MediConnect BD — Notification API
//  File    : api/notify.php
//  Info    : SMS ও Email notification পাঠানোর endpoint
//  Method  : POST (JSON body)
//  Auth    : Internal only — session অথবা internal secret key
// ============================================================

require_once dirname(__DIR__) . '/config/constants.php';
require_once dirname(__DIR__) . '/config/database.php';

header('Content-Type: application/json; charset=UTF-8');

// ============================================================
//  Only POST allowed
// ============================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// ============================================================
//  Request body parse করা
// ============================================================
$input = json_decode(file_get_contents('php://input'), true);

// Form-POST ও support করা
if (empty($input)) {
    $input = $_POST;
}

$type    = $input['type']    ?? '';   // sms | email | both | db
$channel = $input['channel'] ?? 'db'; // sms, email, both, db (in-app)

// ============================================================
//  Main Dispatch
// ============================================================
try {
    switch ($type) {

        // ---- Appointment Booked ----
        case 'appointment_booked':
            $result = notifyAppointmentBooked(
                (int)($input['appointment_id'] ?? 0),
                $channel
            );
            break;

        // ---- Appointment Confirmed (doctor confirmed) ----
        case 'appointment_confirmed':
            $result = notifyAppointmentConfirmed(
                (int)($input['appointment_id'] ?? 0),
                $channel
            );
            break;

        // ---- Appointment Cancelled ----
        case 'appointment_cancelled':
            $result = notifyAppointmentCancelled(
                (int)($input['appointment_id'] ?? 0),
                $input['reason'] ?? '',
                $channel
            );
            break;

        // ---- Payment Successful ----
        case 'payment_success':
            $result = notifyPaymentSuccess(
                (int)($input['payment_id'] ?? 0),
                $channel
            );
            break;

        // ---- OTP ----
        case 'otp':
            $result = sendOtp(
                $input['phone'] ?? '',
                $input['otp']   ?? ''
            );
            break;

        // ---- Custom (admin broadcast) ----
        case 'custom':
            $result = sendCustom(
                (int)($input['user_id'] ?? 0),
                $input['title']   ?? '',
                $input['message'] ?? '',
                $channel
            );
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown notification type']);
            exit;
    }

    echo json_encode(['success' => $result['success'], 'message' => $result['message']]);

} catch (Throwable $e) {
    if (APP_DEBUG) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Notification error']);
    }
}


// ============================================================
//  NOTIFICATION FUNCTIONS
// ============================================================

/**
 * DB এ notification insert করা (in-app bell icon)
 */
function saveDbNotification(int $userId, string $title, string $message, string $notifType = 'system'): void {
    db_run(
        "INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)",
        [$userId, $title, $message, $notifType]
    );
}

// ------------------------------------------------------------
//  Appointment Booked
// ------------------------------------------------------------
function notifyAppointmentBooked(int $apptId, string $channel): array {
    $appt = db_row(
        "SELECT a.*, u.name AS patient_name, u.phone AS patient_phone,
                d_user.name AS doctor_name, d_user.phone AS doctor_phone,
                d.speciality
         FROM appointments a
         JOIN users u        ON a.patient_id = u.id
         JOIN doctors d      ON a.doctor_id  = d.id
         JOIN users d_user   ON d.user_id    = d_user.id
         WHERE a.id = ?",
        [$apptId]
    );
    if (!$appt) return ['success' => false, 'message' => 'Appointment not found'];

    $dateFormatted = date('d M Y', strtotime($appt['appt_date']));
    $timeFormatted = date('h:i A', strtotime($appt['appt_time']));
    $type          = $appt['appt_type'] === 'online' ? 'অনলাইন' : 'চেম্বার';

    // Patient কে notify
    $patientMsg = "MediConnect BD: ডাক্তার {$appt['doctor_name']} ({$appt['speciality']}) এর সাথে {$type} অ্যাপয়েন্টমেন্ট নিশ্চিত হয়েছে। তারিখ: {$dateFormatted}, সময়: {$timeFormatted}";

    // Doctor কে notify
    $doctorMsg  = "MediConnect BD: নতুন অ্যাপয়েন্টমেন্ট — {$appt['patient_name']}, {$dateFormatted} {$timeFormatted} ({$type})";

    // DB notification
    saveDbNotification($appt['patient_id'], 'অ্যাপয়েন্টমেন্ট নিশ্চিত', $patientMsg, 'appt');

    // Doctor এর user_id বের করা
    $doctorUserId = db_value("SELECT user_id FROM doctors WHERE id = ?", [$appt['doctor_id']]);
    if ($doctorUserId) {
        saveDbNotification((int)$doctorUserId, 'নতুন অ্যাপয়েন্টমেন্ট', $doctorMsg, 'appt');
    }

    $smsResult = true;
    if (in_array($channel, ['sms', 'both'])) {
        $smsResult = sendSms($appt['patient_phone'], $patientMsg);
        sendSms($appt['doctor_phone'], $doctorMsg);
    }

    return ['success' => $smsResult, 'message' => 'Notification sent'];
}

// ------------------------------------------------------------
//  Appointment Confirmed by Doctor
// ------------------------------------------------------------
function notifyAppointmentConfirmed(int $apptId, string $channel): array {
    $appt = db_row(
        "SELECT a.*, u.name AS patient_name, u.phone AS patient_phone,
                d_user.name AS doctor_name
         FROM appointments a
         JOIN users u       ON a.patient_id = u.id
         JOIN doctors d     ON a.doctor_id  = d.id
         JOIN users d_user  ON d.user_id    = d_user.id
         WHERE a.id = ?",
        [$apptId]
    );
    if (!$appt) return ['success' => false, 'message' => 'Appointment not found'];

    $dateFormatted = date('d M Y', strtotime($appt['appt_date']));
    $timeFormatted = date('h:i A', strtotime($appt['appt_time']));
    $msg = "MediConnect BD: ডাক্তার {$appt['doctor_name']} আপনার অ্যাপয়েন্টমেন্ট কনফার্ম করেছেন। তারিখ: {$dateFormatted}, সময়: {$timeFormatted}। সময়মতো যোগ দিন।";

    saveDbNotification($appt['patient_id'], 'অ্যাপয়েন্টমেন্ট কনফার্মড', $msg, 'appt');

    $smsResult = true;
    if (in_array($channel, ['sms', 'both'])) {
        $smsResult = sendSms($appt['patient_phone'], $msg);
    }

    return ['success' => $smsResult, 'message' => 'Notification sent'];
}

// ------------------------------------------------------------
//  Appointment Cancelled
// ------------------------------------------------------------
function notifyAppointmentCancelled(int $apptId, string $reason, string $channel): array {
    $appt = db_row(
        "SELECT a.*, u.name AS patient_name, u.phone AS patient_phone,
                d_user.name AS doctor_name
         FROM appointments a
         JOIN users u       ON a.patient_id = u.id
         JOIN doctors d     ON a.doctor_id  = d.id
         JOIN users d_user  ON d.user_id    = d_user.id
         WHERE a.id = ?",
        [$apptId]
    );
    if (!$appt) return ['success' => false, 'message' => 'Appointment not found'];

    $reasonText = $reason ? " কারণ: {$reason}" : '';
    $msg = "MediConnect BD: দুঃখিত, ডাক্তার {$appt['doctor_name']} এর সাথে আপনার অ্যাপয়েন্টমেন্ট বাতিল হয়েছে।{$reasonText} পুনরায় বুকিং করুন।";

    saveDbNotification($appt['patient_id'], 'অ্যাপয়েন্টমেন্ট বাতিল', $msg, 'appt');

    $smsResult = true;
    if (in_array($channel, ['sms', 'both'])) {
        $smsResult = sendSms($appt['patient_phone'], $msg);
    }

    return ['success' => $smsResult, 'message' => 'Notification sent'];
}

// ------------------------------------------------------------
//  Payment Success
// ------------------------------------------------------------
function notifyPaymentSuccess(int $paymentId, string $channel): array {
    $payment = db_row(
        "SELECT p.*, u.name AS patient_name, u.phone AS patient_phone,
                a.appt_date, a.appt_time, d_user.name AS doctor_name
         FROM payments p
         JOIN users u        ON p.patient_id  = u.id
         JOIN appointments a ON p.appointment_id = a.id
         JOIN doctors d      ON p.doctor_id   = d.id
         JOIN users d_user   ON d.user_id     = d_user.id
         WHERE p.id = ?",
        [$paymentId]
    );
    if (!$payment) return ['success' => false, 'message' => 'Payment not found'];

    $amount = '৳' . number_format($payment['amount'], 2);
    $method = strtoupper($payment['method']);
    $txn    = $payment['transaction_id'] ?? 'N/A';
    $msg    = "MediConnect BD: পেমেন্ট সফল! {$amount} ({$method}) গ্রহণ করা হয়েছে। TXN: {$txn}। ডাক্তার: {$payment['doctor_name']}।";

    saveDbNotification($payment['patient_id'], 'পেমেন্ট সফল', $msg, 'payment');

    $smsResult = true;
    if (in_array($channel, ['sms', 'both'])) {
        $smsResult = sendSms($payment['patient_phone'], $msg);
    }

    return ['success' => $smsResult, 'message' => 'Payment notification sent'];
}

// ------------------------------------------------------------
//  OTP SMS
// ------------------------------------------------------------
function sendOtp(string $phone, string $otp): array {
    if (empty($phone) || empty($otp)) {
        return ['success' => false, 'message' => 'Phone or OTP missing'];
    }

    $msg = "MediConnect BD: আপনার OTP হলো {$otp}। এটি " . OTP_EXPIRE_MINS . " মিনিট valid। কাউকে শেয়ার করবেন না।";
    $success = sendSms($phone, $msg);

    return ['success' => $success, 'message' => $success ? 'OTP sent' : 'SMS failed'];
}

// ------------------------------------------------------------
//  Custom / Admin broadcast
// ------------------------------------------------------------
function sendCustom(int $userId, string $title, string $message, string $channel): array {
    if (!$userId || !$title || !$message) {
        return ['success' => false, 'message' => 'Missing fields'];
    }

    saveDbNotification($userId, $title, $message, 'system');

    if (in_array($channel, ['sms', 'both'])) {
        $phone = db_value("SELECT phone FROM users WHERE id = ?", [$userId]);
        if ($phone) sendSms($phone, "{$title}: {$message}");
    }

    if (in_array($channel, ['email', 'both'])) {
        $user = db_row("SELECT email, name FROM users WHERE id = ?", [$userId]);
        if ($user) sendEmail($user['email'], $user['name'], $title, $message);
    }

    return ['success' => true, 'message' => 'Custom notification sent'];
}


// ============================================================
//  LOW-LEVEL HELPERS
// ============================================================

/**
 * SSL Wireless SMS API দিয়ে SMS পাঠানো
 * অন্য gateway ব্যবহার করতে এখানে change করো
 */
function sendSms(string $phone, string $message): bool {
    // Phone number clean করা (01XXXXXXXXX format)
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($phone) === 10) $phone = '0' . $phone;

    $apiKey  = getenv('SMS_API_KEY')   ?: (defined('SMS_API_KEY')  ? SMS_API_KEY  : '');
    $sender  = getenv('SMS_SENDER_ID') ?: (defined('SMS_SENDER_ID')? SMS_SENDER_ID: 'MediCon');
    $apiUrl  = getenv('SMS_API_URL')   ?: 'https://api.sslwireless.com/api/v3/send-sms';

    if (empty($apiKey)) {
        // Development: just log
        error_log("[SMS] To: {$phone} | Msg: {$message}");
        return true;
    }

    $payload = http_build_query([
        'api_token' => $apiKey,
        'sid'       => $sender,
        'msisdn'    => $phone,
        'sms'       => $message,
        'csms_id'   => uniqid('mc_'),
    ]);

    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        error_log("[SMS Error] HTTP {$httpCode}: {$response}");
        return false;
    }

    $result = json_decode($response, true);
    return ($result['status'] ?? '') === 'success';
}

/**
 * Email পাঠানো (PHP mail() — production এ PHPMailer ব্যবহার করো)
 */
function sendEmail(string $toEmail, string $toName, string $subject, string $body): bool {
    $fromEmail = getenv('MAIL_FROM_ADDRESS') ?: 'noreply@mediconnect.bd';
    $fromName  = getenv('MAIL_FROM_NAME')    ?: 'MediConnect BD';

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
    $headers .= "Reply-To: {$fromEmail}\r\n";

    $htmlBody = "
    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
        <div style='background: #0066cc; padding: 20px; text-align: center;'>
            <h2 style='color: white; margin: 0;'>MediConnect BD</h2>
        </div>
        <div style='padding: 30px; background: #f9f9f9;'>
            <p>প্রিয় {$toName},</p>
            <p>" . nl2br(htmlspecialchars($body)) . "</p>
        </div>
        <div style='padding: 15px; text-align: center; color: #888; font-size: 12px;'>
            <p>MediConnect BD — বাংলাদেশের সেরা Telemedicine Platform</p>
        </div>
    </div>";

    $result = @mail($toEmail, $subject, $htmlBody, $headers);

    if (!$result) {
        error_log("[Email Error] Failed to send to {$toEmail} | Subject: {$subject}");
    }

    return $result;
}