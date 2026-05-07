<?php
// ============================================================
//  MediConnect BD — Appointment Controller
//  File : app/controllers/AppointmentController.php
// ============================================================
if (!defined('ROOT_PATH')) require_once __DIR__ . '/../../config/constants.php';
if (!defined('DB_HOST'))   require_once __DIR__ . '/../../config/database.php';

class AppointmentController {

    // ========================
    //  Book Appointment
    // ========================
    public static function book(int $patientId, array $data): array {
        $doctorId  = (int)($data['doctor_id']   ?? 0);
        $date      = $data['appt_date']          ?? '';
        $time      = $data['appt_time']          ?? '';
        $type      = $data['appt_type']          ?? 'online';
        $complaint = trim($data['complaint']     ?? '');

        $errors = [];

        if (!$doctorId) $errors['doctor'] = 'ডাক্তার নির্বাচন করো।';
        if (empty($date) || strtotime($date) < strtotime('today'))
            $errors['date'] = 'সঠিক তারিখ দাও।';
        if (empty($time)) $errors['time'] = 'সময় নির্বাচন করো।';
        if (!in_array($type, ['online', 'in_person'])) $errors['type'] = 'ধরন নির্বাচন করো।';

        if (empty($errors)) {
            $slotTaken = db_exists(
                "SELECT id FROM appointments WHERE doctor_id = ? AND appt_date = ? AND appt_time = ? AND status NOT IN ('cancelled','no_show')",
                [$doctorId, $date, $time]
            );
            if ($slotTaken) $errors['time'] = 'এই slot আগেই book হয়ে গেছে।';
        }

        if (!empty($errors)) return ['success' => false, 'errors' => $errors];

        // Doctor fee নাও
        $doctor = db_row("SELECT consultation_fee, chamber_fee FROM doctors WHERE id = ?", [$doctorId]);
        $fee    = ($type === 'online') ? $doctor['consultation_fee'] : $doctor['chamber_fee'];

        // Room ID (online হলে)
        $roomId = ($type === 'online')
            ? WEBRTC_ROOM_PREFIX . $doctorId . '_' . bin2hex(random_bytes(6))
            : null;

        $apptId = db_insert(
            "INSERT INTO appointments (patient_id, doctor_id, appt_date, appt_time, appt_type, chief_complaint, room_id, status)
             VALUES (?,?,?,?,?,?,?,'pending')",
            [$patientId, $doctorId, $date, $time, $type, $complaint, $roomId]
        );

        // Payment record (pending)
        $platformFee    = round($fee * PLATFORM_FEE_PERCENT / 100, 2);
        $doctorEarnings = $fee - $platformFee;
        db_insert(
            "INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, platform_fee, doctor_earnings, payment_method, status)
             VALUES (?,?,?,?,?,?,'bkash','pending')",
            [$apptId, $patientId, $doctorId, $fee, $platformFee, $doctorEarnings]
        );

        // Notification to patient
        self::sendNotification($patientId, 'Appointment নেওয়া হয়েছে',
            "আপনার appointment নেওয়া হয়েছে। তারিখ: $date, সময়: $time",
            NOTIF_APPOINTMENT, '/app/views/patient/dashboard.php');

        return ['success' => true, 'appt_id' => $apptId, 'fee' => $fee];
    }

    // ========================
    //  Confirm Appointment (doctor)
    // ========================
    public static function confirm(int $apptId, int $doctorId): bool {
        $rows = db_run(
            "UPDATE appointments SET status = 'confirmed' WHERE id = ? AND doctor_id = ? AND status = 'pending'",
            [$apptId, $doctorId]
        );

        if ($rows > 0) {
            $appt = db_row("SELECT patient_id, appt_date, appt_time FROM appointments WHERE id = ?", [$apptId]);
            self::sendNotification($appt['patient_id'], 'Appointment নিশ্চিত হয়েছে!',
                "আপনার appointment {$appt['appt_date']} তারিখে {$appt['appt_time']} তে নিশ্চিত হয়েছে।",
                NOTIF_APPOINTMENT, '/app/views/patient/dashboard.php');
        }
        return $rows > 0;
    }

    // ========================
    //  Cancel Appointment
    // ========================
    public static function cancel(int $apptId, int $userId, string $role, string $reason = ''): array {
        $appt = db_row("SELECT * FROM appointments WHERE id = ?", [$apptId]);
        if (!$appt) return ['success' => false, 'message' => 'Appointment পাওয়া যায়নি।'];

        // Permission check
        if ($role === ROLE_PATIENT && (int)$appt['patient_id'] !== $userId) {
            return ['success' => false, 'message' => 'Permission নেই।'];
        }

        // Too late to cancel?
        if ($role === ROLE_PATIENT) {
            $apptDateTime = strtotime($appt['appt_date'] . ' ' . $appt['appt_time']);
            if (($apptDateTime - time()) < (CANCEL_BEFORE_MINS * 60)) {
                return ['success' => false, 'message' => "Appointment এর " . CANCEL_BEFORE_MINS . " মিনিট আগে cancel করা যাবে না।"];
            }
        }

        if (!in_array($appt['status'], ['pending', 'confirmed'])) {
            return ['success' => false, 'message' => 'এই appointment cancel করা সম্ভব নয়।'];
        }

        db_run(
            "UPDATE appointments SET status = 'cancelled', cancelled_by = ?, cancel_reason = ? WHERE id = ?",
            [$role, $reason, $apptId]
        );

        // Refund pending payment
        db_run("UPDATE payments SET status = 'refunded', refunded_at = NOW(), refund_reason = ? WHERE appointment_id = ? AND status = 'paid'",
            [$reason, $apptId]);

        // Notify other party
        $notifyUserId = ($role === ROLE_PATIENT) ? $appt['doctor_id'] : $appt['patient_id'];
        // For doctor notification, we need user_id from doctors table
        if ($role === ROLE_PATIENT) {
            $notifyUserId = (int) db_value("SELECT user_id FROM doctors WHERE id = ?", [$appt['doctor_id']]);
        }
        self::sendNotification($notifyUserId, 'Appointment Cancel হয়েছে',
            "Appointment ID #$apptId cancel করা হয়েছে।",
            NOTIF_APPOINTMENT);

        return ['success' => true];
    }

    // ========================
    //  Complete Appointment
    // ========================
    public static function complete(int $apptId, int $doctorId): bool {
        $rows = db_run(
            "UPDATE appointments SET status = 'completed', ended_at = NOW() WHERE id = ? AND doctor_id = ? AND status = 'ongoing'",
            [$apptId, $doctorId]
        );
        if ($rows > 0) {
            $appt = db_row("SELECT patient_id FROM appointments WHERE id = ?", [$apptId]);
            self::sendNotification($appt['patient_id'], 'Consultation শেষ হয়েছে',
                "আপনার consultation শেষ হয়েছে। Prescription দেখুন।",
                NOTIF_PRESCRIPTION, '/app/views/patient/dashboard.php');
        }
        return $rows > 0;
    }

    // ========================
    //  Get Patient Appointments
    // ========================
    public static function getPatientAppointments(int $patientId, string $status = '', int $page = 1): array {
        $where  = ["a.patient_id = ?"];
        $params = [$patientId];
        if ($status) { $where[] = "a.status = ?"; $params[] = $status; }

        $whereSQL = "WHERE " . implode(" AND ", $where);
        $total    = (int) db_value("SELECT COUNT(*) FROM appointments a $whereSQL", $params);
        $offset   = ($page - 1) * APPTS_PER_PAGE;

        $appts = db_rows(
            "SELECT a.*, du.name AS doctor_name, du.avatar AS doctor_avatar,
                    d.speciality, d.consultation_fee,
                    p.status AS payment_status, p.amount
             FROM appointments a
             JOIN doctors d ON a.doctor_id = d.id
             JOIN users du ON d.user_id = du.id
             LEFT JOIN payments p ON p.appointment_id = a.id
             $whereSQL
             ORDER BY a.appt_date DESC, a.appt_time DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [APPTS_PER_PAGE, $offset])
        );

        return ['appointments' => $appts, 'total' => $total, 'total_pages' => max(1, (int)ceil($total / APPTS_PER_PAGE))];
    }

    // ========================
    //  Get Doctor Appointments
    // ========================
    public static function getDoctorAppointments(int $doctorId, string $date = '', string $status = ''): array {
        $where  = ["a.doctor_id = ?"];
        $params = [$doctorId];
        if ($date)   { $where[] = "a.appt_date = ?"; $params[] = $date; }
        if ($status) { $where[] = "a.status = ?";    $params[] = $status; }

        $whereSQL = "WHERE " . implode(" AND ", $where);

        return db_rows(
            "SELECT a.*, pu.name AS patient_name, pu.avatar AS patient_avatar, pu.phone AS patient_phone,
                    p.status AS payment_status, p.amount
             FROM appointments a
             JOIN users pu ON a.patient_id = pu.id
             LEFT JOIN payments p ON p.appointment_id = a.id
             $whereSQL
             ORDER BY a.appt_date ASC, a.appt_time ASC",
            $params
        );
    }

    // ========================
    //  Today's Appointments
    // ========================
    public static function getTodayAppointments(int $doctorId): array {
        return self::getDoctorAppointments($doctorId, date('Y-m-d'));
    }

    // ========================
    //  Reschedule
    // ========================
    public static function reschedule(int $apptId, int $patientId, string $newDate, string $newTime): array {
        $appt = db_row("SELECT * FROM appointments WHERE id = ? AND patient_id = ?", [$apptId, $patientId]);
        if (!$appt) return ['success' => false, 'message' => 'Appointment পাওয়া যায়নি।'];
        if (!in_array($appt['status'], ['pending', 'confirmed'])) {
            return ['success' => false, 'message' => 'Reschedule সম্ভব নয়।'];
        }

        // New slot taken?
        if (db_exists("SELECT id FROM appointments WHERE doctor_id = ? AND appt_date = ? AND appt_time = ? AND id != ? AND status NOT IN ('cancelled','no_show')",
            [$appt['doctor_id'], $newDate, $newTime, $apptId])) {
            return ['success' => false, 'message' => 'এই slot আগেই নেওয়া।'];
        }

        db_run(
            "UPDATE appointments SET appt_date = ?, appt_time = ?, status = 'pending' WHERE id = ?",
            [$newDate, $newTime, $apptId]
        );

        return ['success' => true];
    }

    // ========================
    //  Private: Notification helper
    // ========================
    private static function sendNotification(int $userId, string $title, string $message, string $type, string $link = ''): void {
        db_insert(
            "INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,?,?)",
            [$userId, $title, $message, $type, $link]
        );
    }
}