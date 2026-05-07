<?php
// ============================================================
//  MediConnect BD — Prescription Controller
//  File : app/controllers/PrescriptionController.php
// ============================================================
require_once ROOT_PATH . '/config/constants.php';
require_once ROOT_PATH . '/config/database.php';

class PrescriptionController {

    // ========================
    //  Create Prescription (doctor)
    // ========================
    public static function create(int $doctorId, array $data): array {
        $apptId      = (int)($data['appointment_id'] ?? 0);
        $diagnosis   = trim($data['diagnosis']       ?? '');
        $medicines   = $data['medicines']             ?? [];
        $advice      = trim($data['advice']           ?? '');
        $followUpDate= $data['follow_up_date']        ?? null;

        $errors = [];

        if (!$apptId)           $errors['appt']      = 'Appointment নির্বাচন করো।';
        if (empty($diagnosis))  $errors['diagnosis'] = 'Diagnosis লিখো।';
        if (empty($medicines))  $errors['medicines'] = 'কমপক্ষে একটি medicine দাও।';

        // Verify appointment belongs to this doctor
        $appt = db_row(
            "SELECT a.*, u.name AS patient_name, u.email AS patient_email
             FROM appointments a
             JOIN users u ON a.patient_id = u.id
             WHERE a.id = ? AND a.doctor_id = ?",
            [$apptId, $doctorId]
        );

        if (!$appt) {
            return ['success' => false, 'errors' => ['appt' => 'Appointment পাওয়া যায়নি।']];
        }

        // Check if prescription already exists
        if (db_exists("SELECT id FROM prescriptions WHERE appointment_id = ?", [$apptId])) {
            return ['success' => false, 'errors' => ['appt' => 'এই appointment এর prescription আগেই তৈরি করা হয়েছে।']];
        }

        if (!empty($errors)) return ['success' => false, 'errors' => $errors];

        // Validate & sanitize medicines array
        $sanitizedMeds = [];
        foreach ($medicines as $med) {
            $name     = trim($med['name']     ?? '');
            $dose     = trim($med['dose']     ?? '');
            $duration = trim($med['duration'] ?? '');
            $timing   = trim($med['timing']   ?? '');

            if (empty($name)) continue;

            $sanitizedMeds[] = [
                'name'     => $name,
                'dose'     => $dose,
                'duration' => $duration,
                'timing'   => $timing,
            ];
        }

        if (empty($sanitizedMeds)) {
            return ['success' => false, 'errors' => ['medicines' => 'Valid medicine দাও।']];
        }

        $medsJson    = json_encode($sanitizedMeds, JSON_UNESCAPED_UNICODE);
        $followUpVal = (!empty($followUpDate) && strtotime($followUpDate) > time())
                        ? $followUpDate : null;

        $prescId = db_insert(
            "INSERT INTO prescriptions
                (appointment_id, doctor_id, patient_id, diagnosis, medicines, advice, follow_up_date, status)
             VALUES (?,?,?,?,?,?,?,'active')",
            [$apptId, $doctorId, $appt['patient_id'], $diagnosis, $medsJson, $advice, $followUpVal]
        );

        // Mark appointment as done
        db_run(
            "UPDATE appointments SET status = 'done' WHERE id = ?",
            [$apptId]
        );

        // Notification to patient
        self::notifyPatient(
            $appt['patient_id'],
            'Prescription তৈরি হয়েছে',
            'আপনার prescription তৈরি হয়েছে। Patient dashboard থেকে দেখুন।',
            $prescId
        );

        return ['success' => true, 'prescription_id' => $prescId];
    }

    // ========================
    //  Update Prescription (doctor)
    // ========================
    public static function update(int $prescId, int $doctorId, array $data): array {
        $presc = db_row(
            "SELECT * FROM prescriptions WHERE id = ? AND doctor_id = ?",
            [$prescId, $doctorId]
        );

        if (!$presc) {
            return ['success' => false, 'errors' => ['presc' => 'Prescription পাওয়া যায়নি।']];
        }

        $diagnosis   = trim($data['diagnosis']    ?? $presc['diagnosis']);
        $medicines   = $data['medicines']          ?? json_decode($presc['medicines'], true);
        $advice      = trim($data['advice']        ?? $presc['advice']);
        $followUp    = $data['follow_up_date']     ?? $presc['follow_up_date'];

        $sanitizedMeds = [];
        foreach ($medicines as $med) {
            $name = trim($med['name'] ?? '');
            if (empty($name)) continue;
            $sanitizedMeds[] = [
                'name'     => $name,
                'dose'     => trim($med['dose']     ?? ''),
                'duration' => trim($med['duration'] ?? ''),
                'timing'   => trim($med['timing']   ?? ''),
            ];
        }

        if (empty($sanitizedMeds)) {
            return ['success' => false, 'errors' => ['medicines' => 'Valid medicine দাও।']];
        }

        db_run(
            "UPDATE prescriptions SET diagnosis=?, medicines=?, advice=?, follow_up_date=?, updated_at=NOW()
             WHERE id = ?",
            [$diagnosis, json_encode($sanitizedMeds, JSON_UNESCAPED_UNICODE), $advice, $followUp ?: null, $prescId]
        );

        return ['success' => true];
    }

    // ========================
    //  Get Single Prescription
    // ========================
    public static function getById(int $prescId, int $userId, string $role): ?array {
        $presc = db_row(
            "SELECT p.*,
                    u_patient.name  AS patient_name,
                    u_patient.phone AS patient_phone,
                    u_patient.email AS patient_email,
                    u_doctor.name   AS doctor_name,
                    d.speciality    AS doctor_speciality,
                    d.bmdc_reg_number,
                    a.appt_date, a.appt_time, a.appt_type
             FROM prescriptions p
             JOIN users u_patient  ON p.patient_id = u_patient.id
             JOIN doctors d        ON p.doctor_id  = d.id
             JOIN users u_doctor   ON d.user_id    = u_doctor.id
             JOIN appointments a   ON p.appointment_id = a.id
             WHERE p.id = ?",
            [$prescId]
        );

        if (!$presc) return null;

        // Access control
        if ($role === ROLE_PATIENT && $presc['patient_id'] != $userId) return null;
        if ($role === ROLE_DOCTOR) {
            $doctorRow = db_row("SELECT id FROM doctors WHERE user_id = ?", [$userId]);
            if (!$doctorRow || $presc['doctor_id'] != $doctorRow['id']) return null;
        }

        // Decode medicines JSON
        $presc['medicines'] = json_decode($presc['medicines'], true) ?? [];

        return $presc;
    }

    // ========================
    //  Patient Prescription History
    // ========================
    public static function getPatientHistory(int $patientId, int $page = 1): array {
        $perPage = PRESCRIPTIONS_PER_PAGE;
        $offset  = ($page - 1) * $perPage;

        $total = (int) db_value(
            "SELECT COUNT(*) FROM prescriptions WHERE patient_id = ?",
            [$patientId]
        );

        $list = db_rows(
            "SELECT p.id, p.diagnosis, p.follow_up_date, p.created_at, p.pdf_path,
                    u.name AS doctor_name, d.speciality, a.appt_date
             FROM prescriptions p
             JOIN doctors d  ON p.doctor_id = d.id
             JOIN users u    ON d.user_id   = u.id
             JOIN appointments a ON p.appointment_id = a.id
             WHERE p.patient_id = ?
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            [$patientId, $perPage, $offset]
        );

        return [
            'list'        => $list,
            'total'       => $total,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
            'current_page'=> $page,
        ];
    }

    // ========================
    //  Doctor Prescription History
    // ========================
    public static function getDoctorHistory(int $doctorId, int $page = 1, array $filters = []): array {
        $where  = ["p.doctor_id = ?"];
        $params = [$doctorId];

        if (!empty($filters['search'])) {
            $like     = '%' . $filters['search'] . '%';
            $where[]  = "(u.name LIKE ? OR p.diagnosis LIKE ?)";
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['from_date'])) {
            $where[]  = "p.created_at >= ?";
            $params[] = $filters['from_date'] . ' 00:00:00';
        }
        if (!empty($filters['to_date'])) {
            $where[]  = "p.created_at <= ?";
            $params[] = $filters['to_date'] . ' 23:59:59';
        }

        $whereSQL = "WHERE " . implode(" AND ", $where);
        $perPage  = PRESCRIPTIONS_PER_PAGE;
        $offset   = (($filters['page'] ?? $page) - 1) * $perPage;

        $total = (int) db_value(
            "SELECT COUNT(*) FROM prescriptions p
             JOIN users u ON p.patient_id = u.id
             $whereSQL",
            $params
        );

        $list = db_rows(
            "SELECT p.id, p.diagnosis, p.created_at, p.pdf_path,
                    u.name AS patient_name, u.phone AS patient_phone, a.appt_date
             FROM prescriptions p
             JOIN users u ON p.patient_id = u.id
             JOIN appointments a ON p.appointment_id = a.id
             $whereSQL
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'list'        => $list,
            'total'       => $total,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
            'current_page'=> (int)($filters['page'] ?? $page),
        ];
    }

    // ========================
    //  Generate & Save PDF Path
    // ========================
    public static function savePdfPath(int $prescId, string $path): bool {
        $rows = db_run(
            "UPDATE prescriptions SET pdf_path = ? WHERE id = ?",
            [$path, $prescId]
        );
        return $rows > 0;
    }

    // ========================
    //  Medicine Autocomplete (search)
    // ========================
    public static function searchMedicine(string $query): array {
        if (strlen(trim($query)) < 2) return [];

        return db_rows(
            "SELECT name, generic_name, category FROM medicine_db
             WHERE name LIKE ? OR generic_name LIKE ?
             ORDER BY name ASC
             LIMIT 15",
            ['%' . $query . '%', '%' . $query . '%']
        );
    }

    // ========================
    //  Private: Notify Patient
    // ========================
    private static function notifyPatient(int $patientId, string $title, string $msg, int $prescId): void {
        db_insert(
            "INSERT INTO notifications (user_id, title, message, type, link, is_read)
             VALUES (?,?,?,?,?,0)",
            [$patientId, $title, $msg, NOTIF_SYSTEM, '/app/views/patient/history.php?presc=' . $prescId]
        );
    }

    // ========================
    //  Delete Prescription (admin only)
    // ========================
    public static function adminDelete(int $prescId): bool {
        $presc = db_row("SELECT pdf_path FROM prescriptions WHERE id = ?", [$prescId]);
        if (!$presc) return false;

        // Remove PDF file if exists
        if (!empty($presc['pdf_path'])) {
            $fullPath = ROOT_PATH . '/public/' . ltrim($presc['pdf_path'], '/');
            if (file_exists($fullPath)) @unlink($fullPath);
        }

        db_run("DELETE FROM prescriptions WHERE id = ?", [$prescId]);
        return true;
    }
}