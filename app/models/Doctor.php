<?php
// ============================================================
//  MediConnect BD — Doctor Model
//  File    : app/models/Doctor.php
//  Info    : doctors table এর সব DB operation এখানে
// ============================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';

class Doctor {

    // --------------------------------------------------------
    //  CREATE
    // --------------------------------------------------------

    /**
     * নতুন doctor profile তৈরি করা (user register হওয়ার পরে)
     * @return int|false  new doctor ID অথবা false
     */
    public static function create(array $data): int|false {
        $sql = "INSERT INTO doctors
                    (user_id, bmdc_reg_number, speciality, sub_speciality,
                     qualification, experience_years, hospital_name,
                     hospital_address, consultation_fee, chamber_fee, bio, languages)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $id = db_insert($sql, [
            $data['user_id'],
            $data['bmdc_reg_number'],
            $data['speciality'],
            $data['sub_speciality']    ?? null,
            $data['qualification'],
            $data['experience_years']  ?? 0,
            $data['hospital_name']     ?? null,
            $data['hospital_address']  ?? null,
            $data['consultation_fee']  ?? 0.00,
            $data['chamber_fee']       ?? 0.00,
            $data['bio']               ?? null,
            $data['languages']         ?? 'Bangla, English',
        ]);

        return $id ? (int)$id : false;
    }

    // --------------------------------------------------------
    //  READ — Single Doctor
    // --------------------------------------------------------

    /** Doctor ID দিয়ে খোঁজা */
    public static function findById(int $id): ?array {
        return db_row(
            "SELECT d.*, u.name, u.email, u.phone, u.avatar, u.gender, u.is_active
             FROM doctors d
             JOIN users u ON d.user_id = u.id
             WHERE d.id = ?",
            [$id]
        );
    }

    /** User ID দিয়ে doctor profile খোঁজা */
    public static function findByUserId(int $userId): ?array {
        return db_row(
            "SELECT d.*, u.name, u.email, u.phone, u.avatar, u.gender
             FROM doctors d
             JOIN users u ON d.user_id = u.id
             WHERE d.user_id = ?",
            [$userId]
        );
    }

    /** BMDC registration number দিয়ে খোঁজা */
    public static function findByBmdc(string $bmdc): ?array {
        return db_row("SELECT * FROM doctors WHERE bmdc_reg_number = ?", [$bmdc]);
    }

    // --------------------------------------------------------
    //  READ — Doctor List (Search & Filter)
    // --------------------------------------------------------

    /**
     * Doctor list আনা — filter সহ
     * @param array $filters  ['speciality', 'min_fee', 'max_fee', 'rating', 'search', 'available_today']
     */
    public static function getList(array $filters = [], int $limit = 12, int $offset = 0): array {
        $where  = ["d.is_verified = 1", "u.is_active = 1"];
        $params = [];

        if (!empty($filters['speciality'])) {
            $where[]  = "d.speciality = ?";
            $params[] = $filters['speciality'];
        }

        if (!empty($filters['min_fee'])) {
            $where[]  = "d.consultation_fee >= ?";
            $params[] = $filters['min_fee'];
        }

        if (!empty($filters['max_fee'])) {
            $where[]  = "d.consultation_fee <= ?";
            $params[] = $filters['max_fee'];
        }

        if (!empty($filters['min_rating'])) {
            $where[]  = "d.rating >= ?";
            $params[] = $filters['min_rating'];
        }

        if (!empty($filters['search'])) {
            $where[]  = "(u.name LIKE ? OR d.speciality LIKE ? OR d.hospital_name LIKE ?)";
            $term     = '%' . $filters['search'] . '%';
            $params   = array_merge($params, [$term, $term, $term]);
        }

        // Sort
        $orderBy = match($filters['sort'] ?? 'rating') {
            'fee_low'  => "d.consultation_fee ASC",
            'fee_high' => "d.consultation_fee DESC",
            'newest'   => "d.created_at DESC",
            default    => "d.rating DESC, d.total_reviews DESC",
        };

        $sql = "SELECT d.id AS doctor_id, d.speciality, d.qualification,
                       d.experience_years, d.consultation_fee, d.chamber_fee,
                       d.rating, d.total_reviews, d.total_patients,
                       d.hospital_name, d.is_available, d.bio,
                       u.name, u.avatar, u.gender
                FROM doctors d
                JOIN users u ON d.user_id = u.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY $orderBy
                LIMIT ? OFFSET ?";

        $params[] = $limit;
        $params[] = $offset;

        return db_rows($sql, $params);
    }

    /** Total doctor count (filter সহ) */
    public static function countList(array $filters = []): int {
        $where  = ["d.is_verified = 1", "u.is_active = 1"];
        $params = [];

        if (!empty($filters['speciality'])) {
            $where[]  = "d.speciality = ?";
            $params[] = $filters['speciality'];
        }
        if (!empty($filters['search'])) {
            $where[]  = "(u.name LIKE ? OR d.speciality LIKE ?)";
            $term     = '%' . $filters['search'] . '%';
            $params   = array_merge($params, [$term, $term]);
        }

        return (int) db_value(
            "SELECT COUNT(*) FROM doctors d JOIN users u ON d.user_id = u.id
             WHERE " . implode(' AND ', $where),
            $params
        );
    }

    /** Admin panel — unverified doctors list */
    public static function getPending(): array {
        return db_rows(
            "SELECT d.*, u.name, u.email, u.phone, u.created_at AS registered_at
             FROM doctors d
             JOIN users u ON d.user_id = u.id
             WHERE d.is_verified = 0
             ORDER BY u.created_at DESC"
        );
    }

    /** সব speciality list (unique) */
    public static function getAllSpecialities(): array {
        return db_rows("SELECT DISTINCT speciality FROM doctors WHERE is_verified = 1 ORDER BY speciality");
    }

    // --------------------------------------------------------
    //  READ — Schedule & Slots
    // --------------------------------------------------------

    /** Doctor এর weekly schedule আনা */
    public static function getSchedule(int $doctorId): array {
        return db_rows(
            "SELECT * FROM doctor_schedules
             WHERE doctor_id = ? AND is_active = 1
             ORDER BY FIELD(day_of_week,'Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday')",
            [$doctorId]
        );
    }

    /** নির্দিষ্ট দিনের schedule আনা */
    public static function getDaySchedule(int $doctorId, string $dayOfWeek): ?array {
        return db_row(
            "SELECT * FROM doctor_schedules
             WHERE doctor_id = ? AND day_of_week = ? AND is_active = 1",
            [$doctorId, $dayOfWeek]
        );
    }

    /**
     * নির্দিষ্ট date এর available slots বের করা
     * Booked slots বাদ দিয়ে available time slots return করে
     */
    public static function getAvailableSlots(int $doctorId, string $date): array {
        $dayOfWeek = date('l', strtotime($date)); // Monday, Tuesday...
        // Bangladesh: Saturday = first day
        $dayMap = [
            'Saturday'  => 'Saturday',
            'Sunday'    => 'Sunday',
            'Monday'    => 'Monday',
            'Tuesday'   => 'Tuesday',
            'Wednesday' => 'Wednesday',
            'Thursday'  => 'Thursday',
            'Friday'    => 'Friday',
        ];
        $day = $dayMap[$dayOfWeek] ?? $dayOfWeek;

        $schedule = self::getDaySchedule($doctorId, $day);
        if (!$schedule) return [];

        // সব booked slots আনা
        $booked = db_rows(
            "SELECT appt_time FROM appointments
             WHERE doctor_id = ? AND appt_date = ?
             AND status NOT IN ('cancelled', 'no_show')",
            [$doctorId, $date]
        );
        $bookedTimes = array_column($booked, 'appt_time');

        // Slots generate করা
        $slots        = [];
        $slotMins     = (int)$schedule['slot_duration'];
        $current      = strtotime($date . ' ' . $schedule['start_time']);
        $end          = strtotime($date . ' ' . $schedule['end_time']);
        $now          = time();

        while ($current + ($slotMins * 60) <= $end) {
            $timeStr = date('H:i:s', $current);
            $slots[] = [
                'time'      => $timeStr,
                'time_fmt'  => date('h:i A', $current),
                'available' => !in_array($timeStr, $bookedTimes) && $current > $now,
            ];
            $current += $slotMins * 60;
        }

        return $slots;
    }

    // --------------------------------------------------------
    //  UPDATE
    // --------------------------------------------------------

    /** Doctor profile update */
    public static function updateProfile(int $id, array $data): bool {
        $allowed = [
            'speciality', 'sub_speciality', 'qualification',
            'experience_years', 'hospital_name', 'hospital_address',
            'consultation_fee', 'chamber_fee', 'bio', 'languages', 'is_available'
        ];

        $fields = [];
        $params = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($fields)) return false;

        $params[] = $id;
        return db_run(
            "UPDATE doctors SET " . implode(', ', $fields) . " WHERE id = ?",
            $params
        ) > 0;
    }

    /** Admin — doctor verify করা */
    public static function verify(int $id): bool {
        return db_run("UPDATE doctors SET is_verified = 1 WHERE id = ?", [$id]) > 0;
    }

    /** Admin — doctor reject/unverify করা */
    public static function unverify(int $id): bool {
        return db_run("UPDATE doctors SET is_verified = 0 WHERE id = ?", [$id]) > 0;
    }

    /** Schedule save/update করা */
    public static function saveSchedule(int $doctorId, array $schedules): bool {
        // আগের schedule মুছে নতুন দিয়ে replace
        db_run("DELETE FROM doctor_schedules WHERE doctor_id = ?", [$doctorId]);

        foreach ($schedules as $s) {
            if (empty($s['day_of_week']) || empty($s['start_time']) || empty($s['end_time'])) continue;

            db_insert(
                "INSERT INTO doctor_schedules
                    (doctor_id, day_of_week, start_time, end_time, slot_duration, max_patients)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $doctorId,
                    $s['day_of_week'],
                    $s['start_time'],
                    $s['end_time'],
                    $s['slot_duration'] ?? DEFAULT_SLOT_MINS,
                    $s['max_patients']  ?? 10,
                ]
            );
        }

        return true;
    }

    // --------------------------------------------------------
    //  STATS / DASHBOARD
    // --------------------------------------------------------

    /** Doctor এর earnings summary */
    public static function getEarnings(int $doctorId, string $period = 'month'): array {
        $dateCondition = match($period) {
            'week'  => "paid_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            'year'  => "paid_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)",
            default => "paid_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
        };

        return db_row(
            "SELECT
                COUNT(*)                AS total_transactions,
                SUM(amount)             AS gross,
                SUM(doctor_earnings)    AS net_earnings,
                SUM(platform_fee)       AS platform_cut
             FROM payments
             WHERE doctor_id = ? AND status = 'paid' AND $dateCondition",
            [$doctorId]
        ) ?? [];
    }

    /** Doctor dashboard stats */
    public static function getDashboardStats(int $doctorId): array {
        $today = date('Y-m-d');

        return [
            'today_appointments' => (int) db_value(
                "SELECT COUNT(*) FROM appointments
                 WHERE doctor_id = ? AND appt_date = ? AND status != 'cancelled'",
                [$doctorId, $today]
            ),
            'total_patients' => (int) db_value(
                "SELECT total_patients FROM doctors WHERE id = ?",
                [$doctorId]
            ),
            'pending_appointments' => (int) db_value(
                "SELECT COUNT(*) FROM appointments
                 WHERE doctor_id = ? AND status = 'pending'",
                [$doctorId]
            ),
            'avg_rating' => (float) db_value(
                "SELECT IFNULL(rating, 0) FROM doctors WHERE id = ?",
                [$doctorId]
            ),
        ];
    }

    /** BMDC number already exists কিনা */
    public static function bmdcExists(string $bmdc): bool {
        return db_exists("SELECT id FROM doctors WHERE bmdc_reg_number = ?", [$bmdc]);
    }
}