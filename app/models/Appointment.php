<?php
// ============================================================
//  MediConnect BD — Appointment Model
//  File    : app/models/Appointment.php
//  Info    : appointments table এর সব DB operation এখানে
// ============================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';

class Appointment {

    // --------------------------------------------------------
    //  CREATE
    // --------------------------------------------------------

    /**
     * নতুন appointment book করা
     * @return int|false  new appointment ID অথবা false
     */
    public static function create(array $data): int|false {
        // Unique room ID generate করা (video call এর জন্য)
        $roomId = WEBRTC_ROOM_PREFIX . bin2hex(random_bytes(8));

        $sql = "INSERT INTO appointments
                    (patient_id, doctor_id, appt_date, appt_time,
                     appt_type, chief_complaint, room_id, serial_number)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        // Serial number বের করা (ওইদিন doctor এর কততম patient)
        $serial = self::getNextSerial((int)$data['doctor_id'], $data['appt_date']);

        $id = db_insert($sql, [
            $data['patient_id'],
            $data['doctor_id'],
            $data['appt_date'],
            $data['appt_time'],
            $data['appt_type']        ?? 'online',
            $data['chief_complaint']  ?? null,
            $roomId,
            $serial,
        ]);

        return $id ? (int)$id : false;
    }

    /** ওই দিনের পরবর্তী serial number বের করা */
    private static function getNextSerial(int $doctorId, string $date): int {
        $last = db_value(
            "SELECT MAX(serial_number) FROM appointments
             WHERE doctor_id = ? AND appt_date = ? AND status != 'cancelled'",
            [$doctorId, $date]
        );
        return ($last ? (int)$last : 0) + 1;
    }

    // --------------------------------------------------------
    //  READ — Single
    // --------------------------------------------------------

    /** ID দিয়ে appointment আনা (সব join সহ) */
    public static function findById(int $id): ?array {
        return db_row(
            "SELECT a.*,
                    pu.name         AS patient_name,
                    pu.phone        AS patient_phone,
                    pu.avatar       AS patient_avatar,
                    pu.gender       AS patient_gender,
                    du.name         AS doctor_name,
                    du.avatar       AS doctor_avatar,
                    d.speciality,
                    d.consultation_fee,
                    d.hospital_name
             FROM appointments a
             JOIN users   pu ON a.patient_id = pu.id
             JOIN doctors d  ON a.doctor_id  = d.id
             JOIN users   du ON d.user_id    = du.id
             WHERE a.id = ?",
            [$id]
        );
    }

    /** Room ID দিয়ে appointment আনা (video call join এর জন্য) */
    public static function findByRoomId(string $roomId): ?array {
        return db_row(
            "SELECT a.*,
                    pu.name  AS patient_name,
                    du.name  AS doctor_name,
                    d.speciality
             FROM appointments a
             JOIN users   pu ON a.patient_id = pu.id
             JOIN doctors d  ON a.doctor_id  = d.id
             JOIN users   du ON d.user_id    = du.id
             WHERE a.room_id = ?",
            [$roomId]
        );
    }

    // --------------------------------------------------------
    //  READ — Lists
    // --------------------------------------------------------

    /** Patient এর সব appointments */
    public static function getByPatient(int $patientId, string $status = null): array {
        $where  = ["a.patient_id = ?"];
        $params = [$patientId];

        if ($status) {
            $where[]  = "a.status = ?";
            $params[] = $status;
        }

        return db_rows(
            "SELECT a.*,
                    du.name     AS doctor_name,
                    du.avatar   AS doctor_avatar,
                    d.speciality,
                    d.consultation_fee,
                    d.hospital_name
             FROM appointments a
             JOIN doctors d  ON a.doctor_id = d.id
             JOIN users   du ON d.user_id   = du.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY a.appt_date DESC, a.appt_time DESC",
            $params
        );
    }

    /** Doctor এর সব appointments */
    public static function getByDoctor(int $doctorId, string $status = null, string $date = null): array {
        $where  = ["a.doctor_id = ?"];
        $params = [$doctorId];

        if ($status) {
            $where[]  = "a.status = ?";
            $params[] = $status;
        }
        if ($date) {
            $where[]  = "a.appt_date = ?";
            $params[] = $date;
        }

        return db_rows(
            "SELECT a.*,
                    pu.name     AS patient_name,
                    pu.phone    AS patient_phone,
                    pu.avatar   AS patient_avatar,
                    pu.gender   AS patient_gender
             FROM appointments a
             JOIN users pu ON a.patient_id = pu.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY a.appt_date ASC, a.appt_time ASC",
            $params
        );
    }

    /** আজকের appointments (doctor) */
    public static function getTodayByDoctor(int $doctorId): array {
        return self::getByDoctor($doctorId, null, date('Y-m-d'));
    }

    /** Upcoming appointments (patient) */
    public static function getUpcomingByPatient(int $patientId, int $limit = 5): array {
        return db_rows(
            "SELECT a.*,
                    du.name     AS doctor_name,
                    du.avatar   AS doctor_avatar,
                    d.speciality
             FROM appointments a
             JOIN doctors d  ON a.doctor_id = d.id
             JOIN users   du ON d.user_id   = du.id
             WHERE a.patient_id = ?
               AND a.appt_date >= CURDATE()
               AND a.status IN ('pending','confirmed')
             ORDER BY a.appt_date ASC, a.appt_time ASC
             LIMIT ?",
            [$patientId, $limit]
        );
    }

    /** Admin — সব appointments (paginated) */
    public static function getAll(int $limit = 50, int $offset = 0, string $status = null): array {
        $where  = ["1=1"];
        $params = [];

        if ($status) {
            $where[]  = "a.status = ?";
            $params[] = $status;
        }

        $params[] = $limit;
        $params[] = $offset;

        return db_rows(
            "SELECT a.*,
                    pu.name AS patient_name,
                    du.name AS doctor_name,
                    d.speciality
             FROM appointments a
             JOIN users   pu ON a.patient_id = pu.id
             JOIN doctors d  ON a.doctor_id  = d.id
             JOIN users   du ON d.user_id    = du.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY a.created_at DESC
             LIMIT ? OFFSET ?",
            $params
        );
    }

    // --------------------------------------------------------
    //  AVAILABILITY CHECK
    // --------------------------------------------------------

    /** নির্দিষ্ট slot already booked কিনা */
    public static function isSlotBooked(int $doctorId, string $date, string $time): bool {
        return db_exists(
            "SELECT id FROM appointments
             WHERE doctor_id = ? AND appt_date = ? AND appt_time = ?
             AND status NOT IN ('cancelled','no_show')",
            [$doctorId, $date, $time]
        );
    }

    /** Patient ওই দিন ওই doctor এর সাথে already book করেছে কিনা */
    public static function isDuplicate(int $patientId, int $doctorId, string $date): bool {
        return db_exists(
            "SELECT id FROM appointments
             WHERE patient_id = ? AND doctor_id = ? AND appt_date = ?
             AND status NOT IN ('cancelled','no_show')",
            [$patientId, $doctorId, $date]
        );
    }

    // --------------------------------------------------------
    //  UPDATE — Status
    // --------------------------------------------------------

    /** Status update করা */
    public static function updateStatus(int $id, string $status): bool {
        return db_run(
            "UPDATE appointments SET status = ? WHERE id = ?",
            [$status, $id]
        ) > 0;
    }

    /** Confirm করা */
    public static function confirm(int $id): bool {
        return self::updateStatus($id, APPT_CONFIRMED);
    }

    /** Complete করা */
    public static function complete(int $id): bool {
        return db_run(
            "UPDATE appointments SET status = 'completed', ended_at = NOW() WHERE id = ?",
            [$id]
        ) > 0;
    }

    /** Cancel করা */
    public static function cancel(int $id, string $cancelledBy, string $reason = null): bool {
        return db_run(
            "UPDATE appointments SET status = 'cancelled', cancelled_by = ?, cancel_reason = ? WHERE id = ?",
            [$cancelledBy, $reason, $id]
        ) > 0;
    }

    /** Video call শুরু হলে started_at set করা */
    public static function startCall(int $id): bool {
        return db_run(
            "UPDATE appointments SET status = 'ongoing', started_at = NOW() WHERE id = ?",
            [$id]
        ) > 0;
    }

    /** Reschedule করা */
    public static function reschedule(int $id, string $newDate, string $newTime): bool {
        return db_run(
            "UPDATE appointments SET appt_date = ?, appt_time = ?, status = 'pending' WHERE id = ?",
            [$newDate, $newTime, $id]
        ) > 0;
    }

    /** Doctor notes update করা */
    public static function updateNotes(int $id, string $notes): bool {
        return db_run(
            "UPDATE appointments SET notes = ? WHERE id = ?",
            [$notes, $id]
        ) > 0;
    }

    // --------------------------------------------------------
    //  STATS
    // --------------------------------------------------------

    /** Patient dashboard stats */
    public static function getPatientStats(int $patientId): array {
        return [
            'total'     => (int) db_value(
                "SELECT COUNT(*) FROM appointments WHERE patient_id = ?", [$patientId]
            ),
            'upcoming'  => (int) db_value(
                "SELECT COUNT(*) FROM appointments
                 WHERE patient_id = ? AND appt_date >= CURDATE()
                 AND status IN ('pending','confirmed')",
                [$patientId]
            ),
            'completed' => (int) db_value(
                "SELECT COUNT(*) FROM appointments
                 WHERE patient_id = ? AND status = 'completed'",
                [$patientId]
            ),
            'cancelled' => (int) db_value(
                "SELECT COUNT(*) FROM appointments
                 WHERE patient_id = ? AND status = 'cancelled'",
                [$patientId]
            ),
        ];
    }

    /** Admin dashboard stats */
    public static function getAdminStats(): array {
        return [
            'total'     => (int) db_value("SELECT COUNT(*) FROM appointments"),
            'today'     => (int) db_value(
                "SELECT COUNT(*) FROM appointments WHERE appt_date = CURDATE()"
            ),
            'pending'   => (int) db_value(
                "SELECT COUNT(*) FROM appointments WHERE status = 'pending'"
            ),
            'completed' => (int) db_value(
                "SELECT COUNT(*) FROM appointments WHERE status = 'completed'"
            ),
        ];
    }

    /** Cancel করার সময় পার হয়ে গেছে কিনা চেক */
    public static function canCancel(array $appointment): bool {
        $apptDateTime = strtotime($appointment['appt_date'] . ' ' . $appointment['appt_time']);
        return ($apptDateTime - time()) > (CANCEL_BEFORE_MINS * 60);
    }
}