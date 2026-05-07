<?php
// ============================================================
//  MediConnect BD — Payment Model
//  File    : app/models/Payment.php
//  Fixed   : column নাম 'method' → 'payment_method' (schema এর সাথে মিলানো হয়েছে)
// ============================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';

class Payment {

    // --------------------------------------------------------
    //  CREATE
    // --------------------------------------------------------

    public static function create(array $data): int|false {
        $sql = "INSERT INTO payments
                    (appointment_id, patient_id, doctor_id, amount,
                     platform_fee, doctor_earnings,
                     payment_method, transaction_id, status, gateway_response)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";

        // ✅ FIX: column নাম 'method' → 'payment_method'
        $id = db_insert($sql, [
            $data['appointment_id'],
            $data['patient_id'],
            $data['doctor_id'],
            $data['amount'],
            $data['platform_fee']    ?? 0.00,
            $data['doctor_earnings'] ?? 0.00,
            $data['payment_method'],              // ✅ fixed
            $data['transaction_id']   ?? null,
            $data['gateway_response'] ?? null,
        ]);

        return $id ? (int)$id : false;
    }

    // --------------------------------------------------------
    //  READ
    // --------------------------------------------------------

    public static function findById(int $id): ?array {
        return db_row("SELECT * FROM payments WHERE id = ?", [$id]);
    }

    public static function findByAppointment(int $appointmentId): ?array {
        return db_row(
            "SELECT p.*, u.name AS patient_name, d_user.name AS doctor_name
             FROM payments p
             JOIN users u       ON p.patient_id = u.id
             JOIN doctors d     ON p.doctor_id  = d.id
             JOIN users d_user  ON d.user_id    = d_user.id
             WHERE p.appointment_id = ?
             ORDER BY p.created_at DESC
             LIMIT 1",
            [$appointmentId]
        );
    }

    public static function findByTransaction(string $txnId): ?array {
        return db_row("SELECT * FROM payments WHERE transaction_id = ?", [$txnId]);
    }

    public static function getByPatient(int $patientId, int $limit = 20, int $offset = 0): array {
        return db_rows(
            "SELECT p.*, a.appt_date, a.appt_time, a.appt_type,
                    d_user.name AS doctor_name, d.speciality
             FROM payments p
             JOIN appointments a ON p.appointment_id = a.id
             JOIN doctors d      ON p.doctor_id = d.id
             JOIN users d_user   ON d.user_id = d_user.id
             WHERE p.patient_id = ?
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            [$patientId, $limit, $offset]
        );
    }

    public static function getByDoctor(int $doctorId, int $limit = 20, int $offset = 0): array {
        return db_rows(
            "SELECT p.*, a.appt_date, a.appt_time, a.appt_type,
                    u.name AS patient_name, u.phone AS patient_phone
             FROM payments p
             JOIN appointments a ON p.appointment_id = a.id
             JOIN users u        ON p.patient_id = u.id
             WHERE p.doctor_id = ? AND p.status = 'paid'
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            [$doctorId, $limit, $offset]
        );
    }

    public static function getAll(array $filters = [], int $limit = 30, int $offset = 0): array {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[]  = "p.status = ?";
            $params[] = $filters['status'];
        }
        // ✅ FIX: filter key ও column নাম 'payment_method' use করা হচ্ছে
        if (!empty($filters['payment_method'])) {
            $where[]  = "p.payment_method = ?";
            $params[] = $filters['payment_method'];
        }
        if (!empty($filters['date_from'])) {
            $where[]  = "DATE(p.created_at) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[]  = "DATE(p.created_at) <= ?";
            $params[] = $filters['date_to'];
        }

        $whereStr = implode(' AND ', $where);
        $params[] = $limit;
        $params[] = $offset;

        return db_rows(
            "SELECT p.*,
                    u.name AS patient_name,
                    d_user.name AS doctor_name,
                    d.speciality,
                    a.appt_date, a.appt_type
             FROM payments p
             JOIN appointments a ON p.appointment_id = a.id
             JOIN users u        ON p.patient_id  = u.id
             JOIN doctors d      ON p.doctor_id   = d.id
             JOIN users d_user   ON d.user_id     = d_user.id
             WHERE {$whereStr}
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?",
            $params
        );
    }

    // --------------------------------------------------------
    //  UPDATE
    // --------------------------------------------------------

    public static function updateStatus(int $id, string $status, ?string $txnId = null): bool {
        if ($txnId) {
            return db_run(
                "UPDATE payments SET status = ?, transaction_id = ?, paid_at = NOW() WHERE id = ?",
                [$status, $txnId, $id]
            ) > 0;
        }
        return db_run(
            "UPDATE payments SET status = ?, paid_at = IF(? = 'paid', NOW(), paid_at) WHERE id = ?",
            [$status, $status, $id]
        ) > 0;
    }

    public static function saveGatewayResponse(int $id, array $response): bool {
        return db_run(
            "UPDATE payments SET gateway_response = ? WHERE id = ?",
            [json_encode($response, JSON_UNESCAPED_UNICODE), $id]
        ) > 0;
    }

    public static function setTransaction(int $id, string $txnId): bool {
        return db_run(
            "UPDATE payments SET transaction_id = ? WHERE id = ?",
            [$txnId, $id]
        ) > 0;
    }

    public static function refund(int $id, ?string $refundTxnId = null): bool {
        return db_run(
            "UPDATE payments SET status = 'refunded', refund_txn_id = ?, refunded_at = NOW()
             WHERE id = ? AND status = 'paid'",
            [$refundTxnId, $id]
        ) > 0;
    }

    // --------------------------------------------------------
    //  ANALYTICS
    // --------------------------------------------------------

    public static function totalEarningsByDoctor(int $doctorId): float {
        return (float) db_value(
            "SELECT COALESCE(SUM(doctor_earnings), 0) FROM payments
             WHERE doctor_id = ? AND status = 'paid'",
            [$doctorId]
        );
    }

    public static function monthlyEarningsByDoctor(int $doctorId): float {
        return (float) db_value(
            "SELECT COALESCE(SUM(doctor_earnings), 0) FROM payments
             WHERE doctor_id = ? AND status = 'paid'
               AND MONTH(paid_at) = MONTH(NOW())
               AND YEAR(paid_at)  = YEAR(NOW())",
            [$doctorId]
        );
    }

    public static function totalRevenue(): float {
        return (float) db_value(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid'"
        );
    }

    public static function monthlyRevenue(int $months = 6): array {
        return db_rows(
            "SELECT
                DATE_FORMAT(paid_at, '%Y-%m') AS month_label,
                SUM(amount)                   AS total,
                COUNT(*)                      AS count
             FROM payments
             WHERE status = 'paid'
               AND paid_at >= DATE_SUB(NOW(), INTERVAL ? MONTH)
             GROUP BY DATE_FORMAT(paid_at, '%Y-%m')
             ORDER BY month_label ASC",
            [$months]
        );
    }

    public static function methodBreakdown(): array {
        // ✅ FIX: column নাম 'payment_method'
        return db_rows(
            "SELECT payment_method, COUNT(*) AS count, SUM(amount) AS total
             FROM payments
             WHERE status = 'paid'
             GROUP BY payment_method"
        );
    }

    public static function countPending(): int {
        return (int) db_value("SELECT COUNT(*) FROM payments WHERE status = 'pending'");
    }

    public static function todayRevenue(): float {
        return (float) db_value(
            "SELECT COALESCE(SUM(amount), 0) FROM payments
             WHERE status = 'paid' AND DATE(paid_at) = CURDATE()"
        );
    }

    // --------------------------------------------------------
    //  HELPERS
    // --------------------------------------------------------

    public static function isPaid(int $appointmentId): bool {
        return db_exists(
            "SELECT id FROM payments WHERE appointment_id = ? AND status = 'paid'",
            [$appointmentId]
        );
    }

    public static function formatBDT(float $amount): string {
        return '৳ ' . number_format($amount, 2);
    }

    // ✅ FIX: method নাম 'payment_method' হিসেবে treat
    public static function methodLabel(string $method): string {
        return match($method) {
            'bkash'  => 'bKash',
            'nagad'  => 'Nagad',
            'rocket' => 'Rocket',
            'card'   => 'Card (SSL)',
            'cash'   => 'নগদ / Cash',
            default  => ucfirst($method),
        };
    }

    public static function statusBadge(string $status): string {
        $map = [
            'paid'     => ['success',   'পেইড'],
            'pending'  => ['warning',   'পেন্ডিং'],
            'failed'   => ['danger',    'ব্যর্থ'],
            'refunded' => ['secondary', 'রিফান্ড'],
        ];
        [$cls, $label] = $map[$status] ?? ['dark', $status];
        return "<span class=\"badge bg-{$cls}\">{$label}</span>";
    }
}