<?php
// ============================================================
//  MediConnect BD — Payment Controller
//  File : app/controllers/PaymentController.php
//  Info : bKash, Nagad, SSLCommerz (card) + manual cash
// ============================================================
if (!defined('ROOT_PATH')) require_once __DIR__ . '/../../config/constants.php';
if (!defined('DB_HOST'))   require_once __DIR__ . '/../../config/database.php';

class PaymentController {

    // ========================
    //  Initiate Payment
    //  (creates pending record, returns gateway URL / token)
    // ========================
    public static function initiate(int $patientId, int $apptId, string $method): array {
        // Verify appointment belongs to patient and is pending
        $appt = db_row(
            "SELECT a.*, p.id AS pay_id, p.amount, p.status AS pay_status
             FROM appointments a
             JOIN payments p ON p.appointment_id = a.id
             WHERE a.id = ? AND a.patient_id = ?",
            [$apptId, $patientId]
        );

        if (!$appt) {
            return ['success' => false, 'message' => 'Appointment পাওয়া যায়নি।'];
        }

        if ($appt['pay_status'] === PAY_PAID) {
            return ['success' => false, 'message' => 'এই appointment এর payment আগেই সম্পন্ন হয়েছে।'];
        }

        $validMethods = ['bkash', 'nagad', 'rocket', 'card', 'cash'];
        if (!in_array($method, $validMethods)) {
            return ['success' => false, 'message' => 'Payment method সঠিক নয়।'];
        }

        // Update method
        db_run(
            "UPDATE payments SET payment_method = ?, status = 'pending' WHERE id = ?",
            [$method, $appt['pay_id']]
        );

        // Route to gateway
        return match ($method) {
            'bkash'  => self::initiateBkash($appt['pay_id'], (float)$appt['amount'], $apptId),
            'nagad'  => self::initiateNagad($appt['pay_id'], (float)$appt['amount'], $apptId),
            'card'   => self::initiateSSL($appt['pay_id'], (float)$appt['amount'], $apptId, $patientId),
            'cash'   => self::initiateCash($appt['pay_id'], $apptId),
            default  => ['success' => false, 'message' => 'Gateway error।'],
        };
    }

    // ========================
    //  bKash — Tokenized Payment
    // ========================
    private static function initiateBkash(int $payId, float $amount, int $apptId): array {
        // ── Sandbox / dev mock: real credentials নেই ──────────────────────────
        $isMock = (BKASH_APP_KEY === 'your_bkash_app_key');

        if ($isMock) {
            $invoice = 'MC-' . $payId . '-' . time();
            db_run(
                "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
                [$invoice, $payId]
            );
            return [
                'success'      => true,
                'gateway'      => 'bkash',
                'redirect_url' => APP_URL . '/api/payment-simulator.php?method=bkash&pay_id=' . $payId
                                  . '&amount=' . number_format($amount, 2, '.', ''),
            ];
        }

        // ── Production: real bKash API call ───────────────────────────────────
        $tokenRes = self::bkashRequest('/tokenized/checkout/token/grant', [
            'app_key'    => BKASH_APP_KEY,
            'app_secret' => BKASH_APP_SECRET,
        ], [], 'POST', true);

        if (empty($tokenRes['id_token'])) {
            self::logFailure($payId, 'bkash_token_failed');
            return ['success' => false, 'message' => 'bKash token পাওয়া যায়নি। আবার চেষ্টা করো।'];
        }

        $idToken = $tokenRes['id_token'];
        $invoice = 'MC-' . $payId . '-' . time();

        $createRes = self::bkashRequest('/tokenized/checkout/create', [
            'mode'                  => '0011',
            'payerReference'        => (string)$apptId,
            'callbackURL'           => APP_URL . '/api/payment-callback.php?method=bkash&pay_id=' . $payId,
            'amount'                => (string)$amount,
            'currency'              => 'BDT',
            'intent'                => 'sale',
            'merchantInvoiceNumber' => $invoice,
        ], ['Authorization' => $idToken, 'X-APP-Key' => BKASH_APP_KEY]);

        if (empty($createRes['bkashURL'])) {
            self::logFailure($payId, 'bkash_create_failed: ' . ($createRes['statusMessage'] ?? ''));
            return ['success' => false, 'message' => 'bKash payment শুরু করা যায়নি।'];
        }

        db_run(
            "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
            [$createRes['paymentID'], $payId]
        );

        return [
            'success'      => true,
            'gateway'      => 'bkash',
            'redirect_url' => $createRes['bkashURL'],
        ];
    }

    // ========================
    //  bKash — Callback / Execute
    // ========================
    public static function bkashCallback(int $payId, string $paymentId, string $status): array {
        if ($status !== 'success') {
            self::logFailure($payId, 'bkash_cancelled_by_user');
            db_run("UPDATE payments SET status = 'failed' WHERE id = ?", [$payId]);
            return ['success' => false, 'message' => 'Payment বাতিল করা হয়েছে।'];
        }

        // Execute payment
        $token    = self::getBkashToken();
        $execRes  = self::bkashRequest('/tokenized/checkout/execute', [
            'paymentID' => $paymentId,
        ], ['Authorization' => $token, 'X-APP-Key' => BKASH_APP_KEY]);

        if (($execRes['statusCode'] ?? '') === '0000') {
            return self::confirmPayment($payId, $execRes['trxID'] ?? $paymentId, 'bkash');
        }

        self::logFailure($payId, 'bkash_execute_failed: ' . ($execRes['statusMessage'] ?? ''));
        db_run("UPDATE payments SET status = 'failed' WHERE id = ?", [$payId]);
        return ['success' => false, 'message' => 'bKash payment নিশ্চিত করা যায়নি।'];
    }

    // ========================
    //  Nagad — Payment Init
    // ========================
    private static function initiateNagad(int $payId, float $amount, int $apptId): array {
        $orderId     = 'MC' . $payId . time();
        $callbackUrl = APP_URL . '/api/payment-callback.php?method=nagad&pay_id=' . $payId;

        // ── Sandbox / dev mode: real credentials নেই, তাই mock করা হচ্ছে ──────
        $isMock = (NAGAD_SANDBOX && NAGAD_MERCHANT_ID === 'your_nagad_merchant_id');

        if ($isMock) {
            db_run(
                "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
                [$orderId, $payId]
            );
            return [
                'success'      => true,
                'gateway'      => 'nagad',
                'redirect_url' => APP_URL . '/api/payment-simulator.php?method=nagad&pay_id=' . $payId . '&amount=' . number_format($amount, 2, '.', ''),
            ];
        }

        // ── Production / real sandbox: actual Nagad API call ─────────────────
        $postData = [
            'merchant_id'  => NAGAD_MERCHANT_ID,
            'order_id'     => $orderId,
            'amount'       => number_format($amount, 2, '.', ''),
            'currency'     => 'BDT',
            'callback_url' => $callbackUrl,
            'description'  => 'MediConnect Appointment #' . $apptId,
        ];

        $ch = curl_init(NAGAD_BASE_URL . '/api/dfs/check-out/initialize/' . NAGAD_MERCHANT_ID . '/' . $orderId);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($postData),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-KM-Api-Version: v-0.2.0'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $res  = curl_exec($ch);
        $data = json_decode($res, true);
        curl_close($ch);

        if (empty($data['callBackUrl'])) {
            self::logFailure($payId, 'nagad_init_failed');
            return ['success' => false, 'message' => 'Nagad payment শুরু করা যায়নি।'];
        }

        db_run(
            "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
            [$orderId, $payId]
        );

        return [
            'success'      => true,
            'gateway'      => 'nagad',
            'redirect_url' => $data['callBackUrl'],
        ];
    }

    // ========================
    //  Nagad — Callback
    // ========================
    public static function nagadCallback(int $payId, array $data): array {
        $status = strtolower($data['status'] ?? '');

        if ($status !== 'success') {
            db_run("UPDATE payments SET status = 'failed' WHERE id = ?", [$payId]);
            return ['success' => false, 'message' => 'Nagad payment ব্যর্থ হয়েছে।'];
        }

        $txId = $data['merchantOrderId'] ?? ('NAGAD-' . $payId);
        return self::confirmPayment($payId, $txId, 'nagad');
    }

    // ========================
    //  SSLCommerz — Card Payment
    // ========================
    private static function initiateSSL(int $payId, float $amount, int $apptId, int $patientId): array {
        $patient = db_row("SELECT name, email, phone FROM users WHERE id = ?", [$patientId]);

        // ── Sandbox / dev mock: real credentials নেই ──────────────────────────
        $isMock = (SSL_STORE_ID === 'your_store_id');

        if ($isMock) {
            $tranId = 'MC_' . $payId . '_' . time();
            db_run(
                "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
                [$tranId, $payId]
            );
            return [
                'success'      => true,
                'gateway'      => 'card',
                'redirect_url' => APP_URL . '/api/payment-simulator.php?method=card&pay_id=' . $payId
                                  . '&amount=' . number_format($amount, 2, '.', ''),
            ];
        }

        $postData = [
            'store_id'      => SSL_STORE_ID,
            'store_passwd'  => SSL_STORE_PASS,
            'total_amount'  => $amount,
            'currency'      => 'BDT',
            'tran_id'       => 'MC_' . $payId . '_' . time(),
            'success_url'   => APP_URL . '/api/payment-callback.php?method=card&pay_id=' . $payId . '&result=success',
            'fail_url'      => APP_URL . '/api/payment-callback.php?method=card&pay_id=' . $payId . '&result=fail',
            'cancel_url'    => APP_URL . '/api/payment-callback.php?method=card&pay_id=' . $payId . '&result=cancel',
            'ipn_url'       => APP_URL . '/api/payment-ipn.php?pay_id=' . $payId,
            'cus_name'      => $patient['name']  ?? 'Customer',
            'cus_email'     => $patient['email'] ?? 'customer@example.com',
            'cus_phone'     => $patient['phone'] ?? '01700000000',
            'cus_add1'      => 'Dhaka, Bangladesh',
            'cus_city'      => 'Dhaka',
            'cus_country'   => 'Bangladesh',
            'product_name'  => 'Doctor Appointment',
            'product_category' => 'Healthcare',
            'product_profile'  => 'non-physical-goods',
            'shipping_method'  => 'NO',
        ];

        $sslUrl = SSL_SANDBOX
            ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';

        $ch = curl_init($sslUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => !SSL_SANDBOX,
        ]);
        $res  = curl_exec($ch);
        $data = json_decode($res, true);
        curl_close($ch);

        if (($data['status'] ?? '') !== 'SUCCESS' || empty($data['GatewayPageURL'])) {
            self::logFailure($payId, 'ssl_init_failed: ' . ($data['failedreason'] ?? ''));
            return ['success' => false, 'message' => 'Card payment শুরু করা যায়নি।'];
        }

        db_run(
            "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
            [$data['sessionkey'], $payId]
        );

        return [
            'success'      => true,
            'gateway'      => 'card',
            'redirect_url' => $data['GatewayPageURL'],
        ];
    }

    // ========================
    //  SSLCommerz — IPN Verify
    // ========================
    public static function sslVerify(int $payId, array $postData): array {
        if (($postData['status'] ?? '') !== 'VALID' && ($postData['status'] ?? '') !== 'VALIDATED') {
            db_run("UPDATE payments SET status = 'failed' WHERE id = ?", [$payId]);
            return ['success' => false];
        }

        $valId = $postData['val_id'] ?? '';
        $verifyUrl = SSL_SANDBOX
            ? "https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php?val_id={$valId}&store_id=" . SSL_STORE_ID . "&store_passwd=" . SSL_STORE_PASS . "&format=json"
            : "https://securepay.sslcommerz.com/validator/api/validationserverAPI.php?val_id={$valId}&store_id=" . SSL_STORE_ID . "&store_passwd=" . SSL_STORE_PASS . "&format=json";

        $res  = file_get_contents($verifyUrl);
        $data = json_decode($res, true);

        if (($data['status'] ?? '') === 'VALID' || ($data['status'] ?? '') === 'VALIDATED') {
            return self::confirmPayment($payId, $postData['bank_tran_id'] ?? $valId, 'card');
        }

        db_run("UPDATE payments SET status = 'failed' WHERE id = ?", [$payId]);
        return ['success' => false];
    }

    // ========================
    //  Cash (in-person) — Mark Pending
    // ========================

    // ========================
    //  Rocket (DBBL MFS) — Payment
    // ========================
    private static function initiateRocket(int $payId, float $amount, int $apptId): array {
        $orderId = 'MC-R' . $payId . time();
        // Mock (demo mode) — production এ DBBL API integrate করতে হবে
        db_run(
            "UPDATE payments SET gateway_ref = ?, updated_at = NOW() WHERE id = ?",
            [$orderId, $payId]
        );
        return [
            'success'      => true,
            'gateway'      => 'rocket',
            'redirect_url' => APP_URL . '/api/payment-simulator.php?method=rocket&pay_id=' . $payId
                              . '&amount=' . number_format($amount, 2, '.', ''),
        ];
    }

    private static function initiateCash(int $payId, int $apptId): array {
        // Cash payment will be confirmed by doctor after consultation
        db_run(
            "UPDATE payments SET payment_method = 'cash', status = 'pending', updated_at = NOW() WHERE id = ?",
            [$payId]
        );

        return [
            'success'  => true,
            'gateway'  => 'cash',
            'message'  => 'Cash payment ডাক্তারের কাছে সরাসরি করুন।',
        ];
    }

    // ========================
    //  Confirm Cash Payment (doctor)
    // ========================
    public static function confirmCash(int $apptId, int $doctorId): array {
        $pay = db_row(
            "SELECT p.* FROM payments p
             JOIN appointments a ON p.appointment_id = a.id
             WHERE a.id = ? AND a.doctor_id = ? AND p.payment_method = 'cash'",
            [$apptId, $doctorId]
        );

        if (!$pay) return ['success' => false, 'message' => 'Payment পাওয়া যায়নি।'];

        return self::confirmPayment($pay['id'], 'CASH-' . $apptId . '-' . time(), 'cash');
    }

    // ========================
    //  Confirm Payment (central)
    // ========================
    private static function confirmPayment(int $payId, string $txId, string $method): array {
        $pay = db_row("SELECT * FROM payments WHERE id = ?", [$payId]);
        if (!$pay) return ['success' => false, 'message' => 'Payment record পাওয়া যায়নি।'];

        // Duplicate check
        if ($pay['status'] === PAY_PAID) {
            return ['success' => true, 'message' => 'Already paid.', 'already_paid' => true];
        }

        db_run(
            "UPDATE payments SET status = 'paid', transaction_id = ?, payment_method = ?, paid_at = NOW(), updated_at = NOW()
             WHERE id = ?",
            [$txId, $method, $payId]
        );

        // Confirm appointment
        db_run(
            "UPDATE appointments SET status = 'confirmed' WHERE id = ? AND status = 'pending'",
            [$pay['appointment_id']]
        );

        // Notify patient
        db_insert(
            "INSERT INTO notifications (user_id, title, message, type, link, is_read)
             VALUES (?,?,?,?,?,0)",
            [
                $pay['patient_id'],
                'Payment সফল হয়েছে ✓',
                number_format((float)$pay['amount'], 2) . ' টাকা payment সম্পন্ন। Transaction: ' . $txId,
                NOTIF_PAYMENT,
                '/app/views/patient/dashboard.php',
            ]
        );

        // Notify doctor
        $doctorUserId = db_value("SELECT user_id FROM doctors WHERE id = ?", [$pay['doctor_id']]);
        if ($doctorUserId) {
            db_insert(
                "INSERT INTO notifications (user_id, title, message, type, link, is_read)
                 VALUES (?,?,?,?,?,0)",
                [
                    $doctorUserId,
                    'নতুন payment পেয়েছেন',
                    number_format((float)$pay['doctor_earnings'], 2) . ' টাকা আপনার account এ যোগ হয়েছে।',
                    NOTIF_PAYMENT,
                    '/app/views/doctor/dashboard.php',
                ]
            );
        }

        return [
            'success'        => true,
            'transaction_id' => $txId,
            'amount'         => $pay['amount'],
            'message'        => 'Payment সফল হয়েছে।',
        ];
    }

    // ========================
    //  Refund (admin)
    // ========================
    public static function refund(int $payId, string $reason = ''): array {
        $pay = db_row("SELECT * FROM payments WHERE id = ?", [$payId]);
        if (!$pay)                         return ['success' => false, 'message' => 'Payment পাওয়া যায়নি।'];
        if ($pay['status'] !== PAY_PAID)   return ['success' => false, 'message' => 'শুধু paid payment refund করা যাবে।'];

        // Gateway-specific refund
        $refundOk = match ($pay['payment_method']) {
            'bkash' => self::refundBkash($pay['transaction_id'], (float)$pay['amount']),
            'cash'  => true, // manual refund
            default => true, // card/nagad: manual for now
        };

        if (!$refundOk) {
            return ['success' => false, 'message' => 'Gateway refund ব্যর্থ হয়েছে।'];
        }

        db_run(
            "UPDATE payments SET status = 'refunded', refund_reason = ?, refunded_at = NOW() WHERE id = ?",
            [$reason, $payId]
        );

        // Notify patient
        db_insert(
            "INSERT INTO notifications (user_id, title, message, type, link, is_read)
             VALUES (?,?,?,?,?,0)",
            [
                $pay['patient_id'],
                'Refund শুরু হয়েছে',
                number_format((float)$pay['amount'], 2) . ' টাকা refund প্রক্রিয়াধীন। ৩-৫ কার্যদিবসে পাবেন।',
                NOTIF_PAYMENT,
                '/app/views/patient/dashboard.php',
            ]
        );

        return ['success' => true, 'message' => 'Refund সফলভাবে শুরু হয়েছে।'];
    }

    // ========================
    //  Patient Payment History
    // ========================
    public static function getPatientHistory(int $patientId, int $page = 1): array {
        $perPage = 10;
        $offset  = ($page - 1) * $perPage;

        $total = (int) db_value(
            "SELECT COUNT(*) FROM payments WHERE patient_id = ?", [$patientId]
        );

        $list = db_rows(
            "SELECT p.id, p.amount, p.payment_method, p.status, p.transaction_id,
                    p.paid_at, p.created_at,
                    u.name AS doctor_name, d.speciality,
                    a.appt_date, a.appt_time, a.appt_type
             FROM payments p
             JOIN doctors d      ON p.doctor_id = d.id
             JOIN users u        ON d.user_id   = u.id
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
    //  Doctor Earnings Summary
    // ========================
    public static function getDoctorEarnings(int $doctorId): array {
        return [
            'total'      => (float) db_value("SELECT COALESCE(SUM(doctor_earnings),0) FROM payments WHERE doctor_id=? AND status='paid'", [$doctorId]),
            'this_month' => (float) db_value("SELECT COALESCE(SUM(doctor_earnings),0) FROM payments WHERE doctor_id=? AND status='paid' AND MONTH(paid_at)=MONTH(NOW()) AND YEAR(paid_at)=YEAR(NOW())", [$doctorId]),
            'this_week'  => (float) db_value("SELECT COALESCE(SUM(doctor_earnings),0) FROM payments WHERE doctor_id=? AND status='paid' AND YEARWEEK(paid_at)=YEARWEEK(NOW())", [$doctorId]),
            'pending'    => (float) db_value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE doctor_id=? AND status='pending'", [$doctorId]),
        ];
    }

    // ========================
    //  Admin Revenue Report
    // ========================
    public static function getAdminReport(string $from = '', string $to = ''): array {
        $where  = "WHERE status = 'paid'";
        $params = [];

        if ($from) { $where .= " AND paid_at >= ?"; $params[] = $from . ' 00:00:00'; }
        if ($to)   { $where .= " AND paid_at <= ?"; $params[] = $to   . ' 23:59:59'; }

        return [
            'total_revenue'    => (float) db_value("SELECT COALESCE(SUM(amount),0)           FROM payments $where", $params),
            'platform_revenue' => (float) db_value("SELECT COALESCE(SUM(platform_fee),0)      FROM payments $where", $params),
            'doctor_earnings'  => (float) db_value("SELECT COALESCE(SUM(doctor_earnings),0)   FROM payments $where", $params),
            'total_txns'       => (int)   db_value("SELECT COUNT(*) FROM payments $where", $params),
            'by_method'        => db_rows("SELECT payment_method, COUNT(*) AS total, SUM(amount) AS amount FROM payments $where GROUP BY payment_method", $params),
        ];
    }

    // ========================
    //  Private Helpers
    // ========================
    private static function getBkashToken(): string {
        $res = self::bkashRequest('/tokenized/checkout/token/grant', [
            'app_key'    => BKASH_APP_KEY,
            'app_secret' => BKASH_APP_SECRET,
        ], [], 'POST', true);
        return $res['id_token'] ?? '';
    }

    private static function bkashRequest(string $endpoint, array $body, array $headers = [], string $method = 'POST', bool $isTokenGrant = false): array {
        $url = BKASH_BASE_URL . $endpoint;

        $defaultHeaders = ['Content-Type: application/json'];
        if (!$isTokenGrant) {
            $defaultHeaders[] = 'username: ' . BKASH_USERNAME;
            $defaultHeaders[] = 'password: ' . BKASH_PASSWORD;
        }
        foreach ($headers as $k => $v) {
            $defaultHeaders[] = "$k: $v";
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => $defaultHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $res = curl_exec($ch);
        curl_close($ch);

        return json_decode($res, true) ?? [];
    }

    private static function refundBkash(string $txId, float $amount): bool {
        $token   = self::getBkashToken();
        $refund  = self::bkashRequest('/tokenized/checkout/payment/refund', [
            'paymentID'    => $txId,
            'amount'       => (string)$amount,
            'trxID'        => $txId,
            'sku'          => 'refund',
            'reason'       => 'appointment_cancelled',
        ], ['Authorization' => $token, 'X-APP-Key' => BKASH_APP_KEY]);

        return ($refund['statusCode'] ?? '') === '0000';
    }

    private static function logFailure(int $payId, string $note): void {
        db_run(
            "UPDATE payments SET status = 'failed', gateway_note = ?, updated_at = NOW() WHERE id = ?",
            [$note, $payId]
        );
    }
}