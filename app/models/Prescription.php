<?php
// ============================================================
//  MediConnect BD — Prescription Model
//  File    : app/models/Prescription.php
//  Info    : prescriptions table এর সব DB operation এখানে
//  ⚠️  Bug Fix: Original file এ class name ভুল ছিল (Appointment লেখা ছিল)
// ============================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';

class Prescription {

    // --------------------------------------------------------
    //  CREATE
    // --------------------------------------------------------

    /**
     * নতুন prescription তৈরি করা (doctor করবে)
     * @return int|false  new prescription ID অথবা false
     */
    public static function create(array $data): int|false {
        $sql = "INSERT INTO prescriptions
                    (appointment_id, patient_id, doctor_id,
                     diagnosis, medicines, lab_tests, advice, follow_up_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        $id = db_insert($sql, [
            $data['appointment_id'],
            $data['patient_id'],
            $data['doctor_id'],
            $data['diagnosis'],
            is_array($data['medicines'])
                ? json_encode($data['medicines'], JSON_UNESCAPED_UNICODE)
                : $data['medicines'],
            isset($data['lab_tests'])
                ? (is_array($data['lab_tests'])
                    ? json_encode($data['lab_tests'], JSON_UNESCAPED_UNICODE)
                    : $data['lab_tests'])
                : null,
            $data['advice']        ?? null,
            $data['follow_up_date']?? null,
        ]);

        return $id ? (int)$id : false;
    }

    // --------------------------------------------------------
    //  READ — Single
    // --------------------------------------------------------

    /** ID দিয়ে prescription আনা (সব join সহ) */
    public static function findById(int $id): ?array {
        $row = db_row(
            "SELECT p.*,
                    pu.name         AS patient_name,
                    pu.phone        AS patient_phone,
                    pu.email        AS patient_email,
                    pu.gender       AS patient_gender,
                    pu.date_of_birth AS patient_dob,
                    pu.blood_group  AS patient_blood_group,
                    du.name         AS doctor_name,
                    du.avatar       AS doctor_avatar,
                    d.speciality,
                    d.qualification,
                    d.bmdc_reg_number,
                    d.hospital_name,
                    a.appt_date, a.appt_time, a.appt_type
             FROM prescriptions p
             JOIN users   pu ON p.patient_id = pu.id
             JOIN doctors d  ON p.doctor_id  = d.id
             JOIN users   du ON d.user_id    = du.id
             JOIN appointments a ON p.appointment_id = a.id
             WHERE p.id = ?",
            [$id]
        );

        if ($row) {
            // medicines JSON decode করা
            $row['medicines']  = json_decode($row['medicines'],  true) ?? [];
            $row['lab_tests']  = json_decode($row['lab_tests'],  true) ?? [];
        }

        return $row;
    }

    /** Appointment ID দিয়ে prescription খোঁজা */
    public static function findByAppointment(int $appointmentId): ?array {
        $row = db_row(
            "SELECT p.*,
                    du.name AS doctor_name, d.speciality
             FROM prescriptions p
             JOIN doctors d ON p.doctor_id = d.id
             JOIN users du  ON d.user_id   = du.id
             WHERE p.appointment_id = ?",
            [$appointmentId]
        );

        if ($row) {
            $row['medicines'] = json_decode($row['medicines'], true) ?? [];
            $row['lab_tests'] = json_decode($row['lab_tests'], true) ?? [];
        }

        return $row;
    }

    // --------------------------------------------------------
    //  READ — Lists
    // --------------------------------------------------------

    /** Patient এর সব prescriptions */
    public static function getByPatient(int $patientId, int $limit = 20, int $offset = 0): array {
        $rows = db_rows(
            "SELECT p.id, p.diagnosis, p.follow_up_date, p.pdf_path, p.created_at,
                    du.name    AS doctor_name,
                    du.avatar  AS doctor_avatar,
                    d.speciality,
                    a.appt_date, a.appt_type
             FROM prescriptions p
             JOIN doctors d  ON p.doctor_id = d.id
             JOIN users   du ON d.user_id   = du.id
             JOIN appointments a ON p.appointment_id = a.id
             WHERE p.patient_id = ?
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            [$patientId, $limit, $offset]
        );

        return $rows;
    }

    /** Doctor এর সব prescriptions */
    public static function getByDoctor(int $doctorId, int $limit = 20, int $offset = 0): array {
        return db_rows(
            "SELECT p.id, p.diagnosis, p.follow_up_date, p.pdf_path, p.created_at,
                    pu.name  AS patient_name,
                    pu.phone AS patient_phone,
                    a.appt_date, a.appt_type
             FROM prescriptions p
             JOIN users pu ON p.patient_id = pu.id
             JOIN appointments a ON p.appointment_id = a.id
             WHERE p.doctor_id = ?
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            [$doctorId, $limit, $offset]
        );
    }

    /** Doctor এর prescription count */
    public static function countByDoctor(int $doctorId): int {
        return (int) db_value(
            "SELECT COUNT(*) FROM prescriptions WHERE doctor_id = ?",
            [$doctorId]
        );
    }

    /** Patient এর prescription count */
    public static function countByPatient(int $patientId): int {
        return (int) db_value(
            "SELECT COUNT(*) FROM prescriptions WHERE patient_id = ?",
            [$patientId]
        );
    }

    // --------------------------------------------------------
    //  UPDATE
    // --------------------------------------------------------

    /** Prescription update করা (doctor) */
    public static function update(int $id, array $data): bool {
        $fields = [];
        $params = [];

        if (isset($data['diagnosis'])) {
            $fields[] = "diagnosis = ?";
            $params[] = $data['diagnosis'];
        }
        if (isset($data['medicines'])) {
            $fields[] = "medicines = ?";
            $params[] = is_array($data['medicines'])
                ? json_encode($data['medicines'], JSON_UNESCAPED_UNICODE)
                : $data['medicines'];
        }
        if (isset($data['lab_tests'])) {
            $fields[] = "lab_tests = ?";
            $params[] = is_array($data['lab_tests'])
                ? json_encode($data['lab_tests'], JSON_UNESCAPED_UNICODE)
                : $data['lab_tests'];
        }
        if (array_key_exists('advice', $data)) {
            $fields[] = "advice = ?";
            $params[] = $data['advice'];
        }
        if (array_key_exists('follow_up_date', $data)) {
            $fields[] = "follow_up_date = ?";
            $params[] = $data['follow_up_date'] ?: null;
        }
        if (isset($data['pdf_path'])) {
            $fields[] = "pdf_path = ?";
            $params[] = $data['pdf_path'];
        }

        if (empty($fields)) return false;

        $params[] = $id;
        return db_run(
            "UPDATE prescriptions SET " . implode(', ', $fields) . " WHERE id = ?",
            $params
        ) > 0;
    }

    /** PDF path save করা */
    public static function savePdfPath(int $id, string $path): bool {
        return db_run(
            "UPDATE prescriptions SET pdf_path = ? WHERE id = ?",
            [$path, $id]
        ) > 0;
    }

    // --------------------------------------------------------
    //  DELETE
    // --------------------------------------------------------

    /** Prescription delete (admin only) */
    public static function delete(int $id): bool {
        // PDF ফাইলও মুছে দাও
        $row = db_row("SELECT pdf_path FROM prescriptions WHERE id = ?", [$id]);
        if ($row && !empty($row['pdf_path'])) {
            $fullPath = (defined('PUBLIC_PATH') ? PUBLIC_PATH : '') . '/' . ltrim($row['pdf_path'], '/');
            if (file_exists($fullPath)) @unlink($fullPath);
        }
        return db_run("DELETE FROM prescriptions WHERE id = ?", [$id]) > 0;
    }

    // --------------------------------------------------------
    //  ACCESS CONTROL
    // --------------------------------------------------------

    /**
     * User prescription access করতে পারবে কিনা চেক
     * patient নিজেরটা, doctor নিজে যা দিয়েছে, admin সব
     */
    public static function canAccess(int $prescId, int $userId, string $role): bool {
        if ($role === ROLE_ADMIN) return true;

        $presc = db_row(
            "SELECT p.patient_id, d.user_id AS doctor_user_id
             FROM prescriptions p
             JOIN doctors d ON p.doctor_id = d.id
             WHERE p.id = ?",
            [$prescId]
        );

        if (!$presc) return false;

        if ($role === ROLE_PATIENT) return $presc['patient_id'] === $userId;
        if ($role === ROLE_DOCTOR)  return $presc['doctor_user_id'] === $userId;

        return false;
    }

    // --------------------------------------------------------
    //  HELPERS
    // --------------------------------------------------------

    /** Medicine list decode করা */
    public static function decodeMedicines(string|array $medicines): array {
        if (is_array($medicines)) return $medicines;
        return json_decode($medicines, true) ?? [];
    }

    /** Prescription already exists কিনা (একটা appointment এ একটাই হবে) */
    public static function existsForAppointment(int $appointmentId): bool {
        return db_exists(
            "SELECT id FROM prescriptions WHERE appointment_id = ?",
            [$appointmentId]
        );
    }
}