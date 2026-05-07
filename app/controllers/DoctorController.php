<?php
// ============================================================
//  MediConnect BD — Doctor Controller
//  File : app/controllers/DoctorController.php
// ============================================================
if (!defined('ROOT_PATH')) require_once __DIR__ . '/../../config/constants.php';
if (!defined('DB_HOST'))   require_once __DIR__ . '/../../config/database.php';

class DoctorController {

    // ========================
    //  Doctor List (search/filter)
    // ========================
    public static function getList(array $filters = [], int $page = 1): array {
        $where  = ["d.is_verified = 1", "u.is_active = 1"];
        $params = [];

        if (!empty($filters['search'])) {
            $like     = '%' . $filters['search'] . '%';
            $where[]  = "(u.name LIKE ? OR d.speciality LIKE ? OR d.hospital_name LIKE ?)";
            $params   = array_merge($params, [$like, $like, $like]);
        }
        if (!empty($filters['speciality'])) {
            $where[]  = "d.speciality = ?";
            $params[] = $filters['speciality'];
        }
        if (!empty($filters['min_fee'])) {
            $where[]  = "d.consultation_fee >= ?";
            $params[] = (float)$filters['min_fee'];
        }
        if (!empty($filters['max_fee'])) {
            $where[]  = "d.consultation_fee <= ?";
            $params[] = (float)$filters['max_fee'];
        }
        if (!empty($filters['available'])) {
            $where[]  = "d.is_available = 1";
        }

        $sortMap = [
            'rating'     => 'd.rating DESC, d.total_reviews DESC',
            'fee_low'    => 'd.consultation_fee ASC',
            'fee_high'   => 'd.consultation_fee DESC',
            'experience' => 'd.experience_years DESC',
        ];
        $orderSQL  = "ORDER BY " . ($sortMap[$filters['sort'] ?? 'rating'] ?? $sortMap['rating']);
        $whereSQL  = "WHERE " . implode(" AND ", $where);
        $offset    = ($page - 1) * DOCTORS_PER_PAGE;

        $total = (int) db_value(
            "SELECT COUNT(*) FROM doctors d JOIN users u ON d.user_id = u.id $whereSQL",
            $params
        );

        $doctors = db_rows(
            "SELECT d.id, u.name, u.avatar, d.speciality, d.qualification,
                    d.experience_years, d.consultation_fee, d.chamber_fee,
                    d.hospital_name, d.rating, d.total_reviews, d.total_patients,
                    d.is_available, d.bio
             FROM doctors d
             JOIN users u ON d.user_id = u.id
             $whereSQL $orderSQL
             LIMIT ? OFFSET ?",
            array_merge($params, [DOCTORS_PER_PAGE, $offset])
        );

        return [
            'doctors'     => $doctors,
            'total'       => $total,
            'total_pages' => max(1, (int) ceil($total / DOCTORS_PER_PAGE)),
            'current_page'=> $page,
        ];
    }

    // ========================
    //  Single Doctor Profile
    // ========================
    public static function getProfile(int $doctorId): ?array {
        return db_row(
            "SELECT d.*, u.name, u.email, u.phone, u.avatar, u.gender, u.date_of_birth, u.address
             FROM doctors d
             JOIN users u ON d.user_id = u.id
             WHERE d.id = ? AND d.is_verified = 1 AND u.is_active = 1",
            [$doctorId]
        );
    }

    // ========================
    //  Update Doctor Profile
    // ========================
    public static function updateProfile(int $userId, array $data): array {
        $errors = [];

        $speciality  = trim($data['speciality']       ?? '');
        $qual        = trim($data['qualification']    ?? '');
        $bmdc        = trim($data['bmdc_reg_number']  ?? '');
        $exp         = (int)($data['experience_years']?? 0);
        $hospital    = trim($data['hospital_name']    ?? '');
        $hospAddr    = trim($data['hospital_address'] ?? '');
        $fee         = (float)($data['consultation_fee'] ?? 0);
        $chamberFee  = (float)($data['chamber_fee']   ?? 0);
        $bio         = trim($data['bio']              ?? '');
        $languages   = trim($data['languages']        ?? 'Bangla, English');

        if (empty($speciality)) $errors['speciality']  = 'বিভাগ নির্বাচন করো।';
        if (empty($qual))       $errors['qualification']= 'qualification দাও।';
        if (empty($bmdc))       $errors['bmdc']         = 'BMDC নম্বর দাও।';
        if ($fee <= 0)          $errors['fee']           = 'ফি দাও।';

        if (!empty($errors)) return ['success' => false, 'errors' => $errors];

        $doctorId = db_value("SELECT id FROM doctors WHERE user_id = ?", [$userId]);

        // BMDC duplicate check (exclude self)
        if (db_exists("SELECT id FROM doctors WHERE bmdc_reg_number = ? AND id != ?", [$bmdc, $doctorId])) {
            return ['success' => false, 'errors' => ['bmdc' => 'এই BMDC নম্বর আগেই registered।']];
        }

        db_run(
            "UPDATE doctors SET speciality=?, qualification=?, bmdc_reg_number=?,
             experience_years=?, hospital_name=?, hospital_address=?,
             consultation_fee=?, chamber_fee=?, bio=?, languages=?
             WHERE user_id=?",
            [$speciality, $qual, $bmdc, $exp, $hospital, $hospAddr, $fee, $chamberFee, $bio, $languages, $userId]
        );

        return ['success' => true];
    }

    // ========================
    //  Schedule Management
    // ========================
    public static function getSchedules(int $doctorId): array {
        return db_rows(
            "SELECT * FROM doctor_schedules WHERE doctor_id = ? ORDER BY FIELD(day_of_week,'Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday')",
            [$doctorId]
        );
    }

    public static function saveSchedule(int $doctorId, array $schedules): bool {
        // Delete existing and re-insert
        db_run("DELETE FROM doctor_schedules WHERE doctor_id = ?", [$doctorId]);

        $days = ['Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday'];
        foreach ($schedules as $schedule) {
            if (!in_array($schedule['day_of_week'], $days)) continue;
            if (empty($schedule['start_time']) || empty($schedule['end_time'])) continue;
            if ($schedule['start_time'] >= $schedule['end_time']) continue;

            db_insert(
                "INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time, slot_duration, max_patients, is_active)
                 VALUES (?,?,?,?,?,?,1)",
                [
                    $doctorId,
                    $schedule['day_of_week'],
                    $schedule['start_time'],
                    $schedule['end_time'],
                    max(15, (int)($schedule['slot_duration'] ?? DEFAULT_SLOT_MINS)),
                    max(1,  (int)($schedule['max_patients']  ?? 10)),
                ]
            );
        }
        return true;
    }

    // ========================
    //  Available Slots (API)
    // ========================
    public static function getAvailableSlots(int $doctorId, string $date): array {
        $dayName = date('l', strtotime($date));
        $schedule = db_row(
            "SELECT * FROM doctor_schedules WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1",
            [$doctorId, $dayName]
        );

        if (!$schedule) return [];

        // Generate all slots
        $slots    = [];
        $duration = (int)$schedule['slot_duration'];
        [$sh, $sm] = array_map('intval', explode(':', $schedule['start_time']));
        [$eh, $em] = array_map('intval', explode(':', $schedule['end_time']));
        $endMins   = $eh * 60 + $em;

        while ($sh * 60 + $sm < $endMins) {
            $slots[] = sprintf('%02d:%02d:00', $sh, $sm);
            $sm += $duration;
            if ($sm >= 60) { $sh += intdiv($sm, 60); $sm %= 60; }
        }

        // Remove already booked slots
        $booked = db_rows(
            "SELECT appt_time FROM appointments WHERE doctor_id = ? AND appt_date = ? AND status NOT IN ('cancelled','no_show')",
            [$doctorId, $date]
        );
        $bookedTimes = array_column($booked, 'appt_time');

        return array_filter($slots, fn($s) => !in_array($s, $bookedTimes));
    }

    // ========================
    //  Dashboard Stats
    // ========================
    public static function getDashboardStats(int $doctorId): array {
        return [
            'total_patients'   => (int) db_value("SELECT total_patients FROM doctors WHERE id = ?", [$doctorId]),
            'total_revenue'    => (float) db_value("SELECT COALESCE(SUM(doctor_earnings),0) FROM payments WHERE doctor_id = ? AND status = 'paid'", [$doctorId]),
            'today_appts'      => (int) db_value("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appt_date = CURDATE() AND status NOT IN ('cancelled')", [$doctorId]),
            'pending_appts'    => (int) db_value("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = 'pending'", [$doctorId]),
            'avg_rating'       => (float) db_value("SELECT COALESCE(AVG(rating),0) FROM reviews WHERE doctor_id = ? AND is_approved = 1", [$doctorId]),
            'monthly_revenue'  => (float) db_value("SELECT COALESCE(SUM(doctor_earnings),0) FROM payments WHERE doctor_id = ? AND status = 'paid' AND MONTH(paid_at) = MONTH(NOW()) AND YEAR(paid_at) = YEAR(NOW())", [$doctorId]),
        ];
    }

    // ========================
    //  Toggle Availability
    // ========================
    public static function toggleAvailability(int $doctorId): bool {
        $current = (int) db_value("SELECT is_available FROM doctors WHERE id = ?", [$doctorId]);
        db_run("UPDATE doctors SET is_available = ? WHERE id = ?", [($current ? 0 : 1), $doctorId]);
        return !$current;
    }

    // ========================
    //  Doctor Reviews
    // ========================
    public static function getReviews(int $doctorId, int $page = 1): array {
        $perPage = 10;
        $offset  = ($page - 1) * $perPage;
        $total   = (int) db_value("SELECT COUNT(*) FROM reviews WHERE doctor_id = ? AND is_approved = 1", [$doctorId]);

        $reviews = db_rows(
            "SELECT r.*, u.name AS patient_name, u.avatar AS patient_avatar
             FROM reviews r
             JOIN users u ON r.patient_id = u.id
             WHERE r.doctor_id = ? AND r.is_approved = 1
             ORDER BY r.created_at DESC
             LIMIT ? OFFSET ?",
            [$doctorId, $perPage, $offset]
        );

        return ['reviews' => $reviews, 'total' => $total, 'total_pages' => max(1, (int)ceil($total / $perPage))];
    }
}