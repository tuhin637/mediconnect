<?php
// ============================================================
//  MediConnect BD — Patient Payment Page  (Redesigned + OTP)
//  File : app/views/patient/payment.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';
require_once '../../controllers/PaymentController.php';

require_login();
require_role(ROLE_PATIENT);

$patientId = (int)$_SESSION['user_id'];
$apptId    = (int)($_GET['appt'] ?? 0);

if (!$apptId) {
    set_flash('error', 'Invalid appointment।');
    redirect('/app/views/patient/dashboard.php');
}

// Appointment + payment info
$appt = db_row(
    "SELECT a.*,
            du.name AS doctor_name, du.avatar AS doctor_avatar,
            du.phone AS patient_phone,
            d.speciality, d.consultation_fee, d.chamber_fee, d.id AS doctor_table_id,
            p.id AS pay_id, p.amount, p.status AS pay_status, p.payment_method,
            p.transaction_id, p.paid_at
     FROM appointments a
     JOIN doctors d  ON a.doctor_id = d.id
     JOIN users du   ON d.user_id   = du.id
     LEFT JOIN payments p ON p.appointment_id = a.id
     WHERE a.id = ? AND a.patient_id = ?",
    [$apptId, $patientId]
);

if (!$appt) {
    set_flash('error', 'Appointment পাওয়া যায়নি।');
    redirect('/app/views/patient/dashboard.php');
}

// Get current patient's phone
$patientInfo = db_row("SELECT phone FROM users WHERE id = ?", [$patientId]);
$patientPhone = $patientInfo['phone'] ?? '';
$maskedPhone  = $patientPhone ? (substr($patientPhone, 0, 4) . '****' . substr($patientPhone, -3)) : '01*******';

$alreadyPaid = ($appt['pay_status'] === 'paid');
$isOnline    = ($appt['appt_type'] === 'online');
$errors      = [];

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyPaid) {
    verify_csrf();
    $action = $_POST['action'] ?? 'pay';
    $method = $_POST['method'] ?? '';

    // Step 1: Initiate payment → send OTP (simulated)
    if ($action === 'initiate_otp') {
        if (!in_array($method, ['bkash','nagad','rocket','card','cash'])) {
            $errors[] = 'সঠিক payment method বেছে নিন।';
        } else {
            // Generate & store OTP in session (in production: send via SMS)
            $otp = str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT);
            $_SESSION['pay_otp']        = $otp;
            $_SESSION['pay_otp_method'] = $method;
            $_SESSION['pay_otp_appt']   = $apptId;
            $_SESSION['pay_otp_expiry'] = time() + 300; // 5 min
            // Store account number (phone/card) so simulator can pre-fill
            $_SESSION['pay_account']    = $_POST['account_number'] ?? '';
            // TODO: send $otp via SMS to $patientPhone
            // For demo, we pass it to JS via a hidden div
            $otpSent = true;
            $otpDemo = $otp; // remove in production
        }
    }

    // Step 2: Verify OTP → complete payment
    if ($action === 'verify_otp') {
        $enteredOtp = trim($_POST['otp'] ?? '');
        $method     = $_SESSION['pay_otp_method'] ?? '';
        $storedOtp  = $_SESSION['pay_otp'] ?? '';
        $expiry     = $_SESSION['pay_otp_expiry'] ?? 0;

        if (time() > $expiry) {
            $errors[] = 'OTP মেয়াদ শেষ। আবার চেষ্টা করুন।';
            unset($_SESSION['pay_otp'], $_SESSION['pay_otp_method'], $_SESSION['pay_otp_appt'], $_SESSION['pay_otp_expiry']);
        } elseif ($enteredOtp !== $storedOtp) {
            $errors[] = 'OTP সঠিক নয়। আবার চেক করুন।';
            $showOtpPanel = true;
            $savedMethod  = $method;
        } else {
            // OTP correct → process payment
            $simPhone = $_SESSION['pay_account'] ?? '';
            unset($_SESSION['pay_otp'], $_SESSION['pay_otp_method'], $_SESSION['pay_otp_appt'], $_SESSION['pay_otp_expiry'], $_SESSION['pay_account']);

            if ($method === 'cash') {
                set_flash('success', '✅ Appointment নিশ্চিত! ডাক্তারের কাছে সরাসরি payment করুন।');
                redirect('/app/views/patient/payment.php?appt=' . $apptId);
            }

            $result = PaymentController::initiate($patientId, $apptId, $method);
            if ($result['success']) {
                if (isset($result['redirect_url'])) {
                    $redirectUrl = $result['redirect_url'];
                    if ($simPhone) $redirectUrl .= '&phone=' . urlencode($simPhone);
                    header('Location: ' . $redirectUrl);
                    exit;
                }
                set_flash('success', '✅ Payment সফল হয়েছে!');
                redirect('/app/views/patient/payment.php?appt=' . $apptId);
            } else {
                $errors[] = $result['message'] ?? 'Payment শুরু করা যায়নি। আবার চেষ্টা করুন।';
            }
        }
    }
}

$displayFee  = $isOnline ? (float)$appt['consultation_fee'] : (float)$appt['chamber_fee'];
$apptDateFmt = date('d M Y', strtotime($appt['appt_date']));
$apptTimeFmt = date('h:i A', strtotime($appt['appt_time']));

// Initialize OTP state variables (prevent undefined variable warnings)
$otpSent      = $otpSent      ?? false;
$otpDemo      = $otpDemo      ?? '';
$showOtpPanel = $showOtpPanel ?? false;
$savedMethod  = $savedMethod  ?? '';
$errors       = $errors       ?? [];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <style>
    /* ══════════════════════════════════════════
       PAYMENT PAGE — CUSTOM STYLES
    ══════════════════════════════════════════ */

    .payment-page {
        background: linear-gradient(135deg, #f0f4ff 0%, #f8fbff 60%, #f0faf8 100%);
        min-height: 100vh;
        padding: 28px 0 60px;
    }

    /* ── Stepper ── */
    .pay-stepper {
        display: flex;
        align-items: flex-start;
        justify-content: center;
        margin-bottom: 28px;
        position: relative;
    }
    .pay-step {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
        flex: 1;
        max-width: 120px;
        position: relative;
        z-index: 1;
    }
    .pay-step:not(:last-child)::after {
        content: '';
        position: absolute;
        top: 17px; left: 55%;
        width: 90%; height: 2.5px;
        background: var(--border);
        z-index: 0;
        transition: background 0.4s;
    }
    .pay-step.done::after  { background: linear-gradient(90deg, #22c55e, #0d6efd); }
    .pay-step.active::after { background: var(--border); }
    .ps-num {
        width: 36px; height: 36px;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-weight: 700; font-size: 0.85rem;
        position: relative; z-index: 1;
        transition: all 0.3s;
    }
    .pay-step.done .ps-num   { background: #22c55e; color: #fff; box-shadow: 0 0 0 4px rgba(34,197,94,0.2); }
    .pay-step.active .ps-num { background: var(--primary); color: #fff; box-shadow: 0 0 0 5px rgba(13,110,253,0.2); }
    .pay-step.pending .ps-num { background: #e9ecef; color: #adb5bd; }
    .ps-lbl { font-size: 0.72rem; font-weight: 600; color: var(--text-muted); text-align: center; }
    .pay-step.active .ps-lbl { color: var(--primary); font-weight: 700; }
    .pay-step.done .ps-lbl   { color: #22c55e; }

    /* ── Cards ── */
    .pay-card {
        background: var(--white);
        border-radius: 20px;
        box-shadow: 0 4px 30px rgba(13,110,253,0.07);
        border: 1px solid rgba(13,110,253,0.07);
        overflow: hidden;
        margin-bottom: 16px;
    }
    .pay-card-header {
        background: linear-gradient(90deg, #f8faff, #eef4ff);
        padding: 16px 22px;
        border-bottom: 1px solid rgba(13,110,253,0.08);
        display: flex; align-items: center; gap: 12px;
    }
    .pay-card-header .ph-icon {
        width: 38px; height: 38px;
        border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1rem; color: #fff; flex-shrink: 0;
    }
    .pay-card-header .ph-icon.blue  { background: linear-gradient(135deg, #0d6efd, #0a58ca); }
    .pay-card-header .ph-icon.purple { background: linear-gradient(135deg, #7e22ce, #6d28d9); }
    .pay-card-header h6 { font-weight: 700; margin: 0; font-size: 0.95rem; }
    .pay-card-header p  { font-size: 0.75rem; color: var(--text-muted); margin: 2px 0 0; }
    .pay-card-body { padding: 20px 22px; }

    /* ── Doctor summary row ── */
    .doc-sum-row {
        display: flex; align-items: center; gap: 14px;
        padding-bottom: 16px; margin-bottom: 16px;
        border-bottom: 1px solid var(--border);
    }
    .doc-sum-row img {
        width: 54px; height: 54px;
        border-radius: 12px; object-fit: cover;
        border: 2px solid var(--border);
        flex-shrink: 0;
    }
    .doc-sum-row .doc-info .doc-name { font-weight: 700; font-size: 0.92rem; color: var(--dark); }
    .doc-sum-row .doc-info .doc-spec { font-size: 0.78rem; color: var(--text-muted); }
    .appt-type-badge {
        display: inline-flex; align-items: center; gap: 5px;
        font-size: 0.73rem; font-weight: 700; padding: 4px 10px; border-radius: 20px;
        white-space: nowrap;
    }
    .appt-type-badge.online    { background: rgba(13,110,253,0.1);  color: var(--primary); }
    .appt-type-badge.in-person { background: rgba(5,150,105,0.1);   color: #059669; }

    /* ── Summary rows ── */
    .sum-row {
        display: flex; justify-content: space-between; align-items: center;
        padding: 9px 0; border-bottom: 1px dashed var(--border);
        font-size: 0.875rem;
    }
    .sum-row:last-of-type { border-bottom: none; }
    .sum-row .sr-lbl { color: var(--text-muted); display: flex; align-items: center; gap: 6px; }
    .sum-row .sr-val { font-weight: 600; color: var(--dark); }
    .sum-total-box {
        background: linear-gradient(135deg, #f0f6ff, #eef4ff);
        border: 1.5px solid rgba(13,110,253,0.15);
        border-radius: 12px;
        padding: 14px 16px;
        display: flex; justify-content: space-between; align-items: center;
        margin-top: 10px;
    }
    .sum-total-box .total-lbl { font-weight: 700; font-size: 0.9rem; }
    .sum-total-box .total-amt { font-size: 1.4rem; font-weight: 800; color: var(--primary); }

    /* ── Payment method cards ── */
    .pay-methods-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
    .pm-card {
        border: 2px solid var(--border);
        border-radius: 14px;
        padding: 16px 12px 14px;
        cursor: pointer;
        transition: all 0.22s;
        text-align: center;
        background: #fafbff;
        position: relative;
        user-select: none;
    }
    .pm-card:hover {
        border-color: var(--primary);
        background: var(--primary-light);
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(13,110,253,0.12);
    }
    .pm-card.active {
        border-color: var(--primary);
        background: var(--primary-light);
        box-shadow: 0 0 0 4px rgba(13,110,253,0.12);
        transform: translateY(-2px);
    }
    .pm-check {
        position: absolute; top: 9px; right: 10px;
        width: 20px; height: 20px; border-radius: 50%;
        background: var(--primary); color: #fff;
        font-size: 0.6rem;
        display: none; align-items: center; justify-content: center;
    }
    .pm-card.active .pm-check { display: flex; }

    /* Brand logos / icons */
    .pm-logo {
        width: 48px; height: 48px;
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        margin: 0 auto 8px;
        overflow: hidden;
        position: relative;
        flex-shrink: 0;
    }
    .pm-logo svg { width: 48px; height: 48px; display: block; }
    .pm-card .pm-name { font-weight: 700; font-size: 0.88rem; color: var(--dark); margin-bottom: 3px; }
    .pm-card .pm-desc { font-size: 0.7rem; color: var(--text-muted); }

    /* bKash logo */
    .logo-bkash { background: transparent; }
    /* Nagad logo */
    .logo-nagad  { background: transparent; }
    /* Rocket logo */
    .logo-rocket { background: transparent; }
    /* Card logo */
    .logo-card   { background: transparent; }
    /* Cash logo */
    .logo-cash   { background: transparent; }

    /* Method input panel */
    .method-input-panel {
        display: none;
        animation: fadeSlideIn 0.25s ease;
        margin-bottom: 14px;
    }
    .method-input-panel.show { display: block; }

    .mip-header {
        display: flex; align-items: center; gap: 10px;
        background: #f8faff;
        border: 1px solid rgba(13,110,253,0.12);
        border-radius: 12px 12px 0 0;
        padding: 11px 16px;
        font-size: 0.8rem; color: var(--text-muted);
        border-bottom: none;
    }
    .mip-header i { color: var(--primary); }
    .mip-header.cash-header {
        background: #f0fdf4;
        border-color: rgba(34,197,94,0.2);
    }
    .mip-header.cash-header i { color: #059669; }

    .mip-body {
        background: #fff;
        border: 1px solid rgba(13,110,253,0.12);
        border-radius: 0 0 12px 12px;
        padding: 14px 16px;
    }
    .mip-body.cash-body {
        background: #f9fef9;
        border-color: rgba(34,197,94,0.2);
    }

    /* Input field */
    .pay-input-wrap {
        position: relative;
    }
    .pay-input-wrap .pi-prefix {
        position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
        font-size: 0.88rem; font-weight: 600; color: var(--text-muted);
        pointer-events: none;
        display: flex; align-items: center; gap: 6px;
    }
    .pay-input-field {
        width: 100%;
        border: 2px solid var(--border);
        border-radius: 12px;
        padding: 12px 14px 12px 100px;
        font-size: 1rem; font-weight: 600;
        font-family: var(--font-main);
        color: var(--dark);
        background: #fafbff;
        transition: all 0.2s;
        outline: none;
        letter-spacing: 0.5px;
    }
    .pay-input-field.no-prefix { padding-left: 14px; }
    .pay-input-field:focus {
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(13,110,253,0.1);
    }
    .pay-input-field.valid {
        border-color: #22c55e;
        background: #f0fdf4;
    }
    .pay-input-field.invalid {
        border-color: var(--danger);
        background: #fff5f5;
    }
    .input-valid-icon {
        position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
        color: #22c55e; font-size: 1rem;
        display: none;
    }
    .pay-input-field.valid ~ .input-valid-icon { display: block; }

    /* Card fields */
    .card-fields { display: flex; flex-direction: column; gap: 10px; }
    .card-row { display: flex; gap: 10px; }
    .card-row > * { flex: 1; }

    .input-label {
        font-size: 0.75rem; font-weight: 600; color: var(--text-muted);
        margin-bottom: 5px; display: block;
        text-transform: uppercase; letter-spacing: 0.5px;
    }

    .cash-note {
        display: flex; align-items: flex-start; gap: 10px;
        font-size: 0.83rem; color: #059669;
    }
    .cash-note i { margin-top: 2px; flex-shrink: 0; font-size: 1rem; }

    @keyframes fadeSlideIn {
        from { opacity: 0; transform: translateY(-6px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    /* ── OTP Panel ── */
    .otp-panel {
        display: none;
        animation: fadeSlideIn 0.3s ease;
    }
    .otp-panel.show { display: block; }
    .otp-header {
        text-align: center;
        padding: 8px 0 16px;
    }
    .otp-header .otp-icon-wrap {
        width: 60px; height: 60px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--primary), #0a58ca);
        display: flex; align-items: center; justify-content: center;
        font-size: 1.5rem; color: #fff;
        margin: 0 auto 12px;
        box-shadow: 0 6px 20px rgba(13,110,253,0.3);
    }
    .otp-header h6 { font-size: 1rem; font-weight: 700; margin-bottom: 4px; }
    .otp-header p  { font-size: 0.82rem; color: var(--text-muted); margin: 0; }
    .otp-inputs {
        display: flex; gap: 10px; justify-content: center;
        margin: 18px 0;
    }
    .otp-box {
        width: 56px; height: 62px;
        border: 2px solid var(--border);
        border-radius: 12px;
        text-align: center;
        font-size: 1.5rem; font-weight: 700;
        font-family: var(--font-heading);
        color: var(--dark);
        background: #fafbff;
        transition: all 0.2s;
        outline: none;
        caret-color: var(--primary);
    }
    .otp-box:focus {
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(13,110,253,0.12);
    }
    .otp-box.filled { border-color: var(--primary); background: var(--primary-light); }
    .otp-box.error  { border-color: var(--danger);  background: #fff5f5; }
    .otp-timer {
        text-align: center; font-size: 0.8rem; color: var(--text-muted);
        margin-bottom: 12px;
    }
    .otp-timer span { font-weight: 700; color: var(--primary); }
    .otp-timer .expired { color: var(--danger); }
    .resend-btn {
        background: none; border: none; padding: 0;
        color: var(--primary); font-weight: 600;
        font-size: 0.82rem; cursor: pointer;
        display: none;
        font-family: var(--font-main);
    }
    .resend-btn:hover { text-decoration: underline; }

    /* Demo OTP hint */
    .otp-demo-hint {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 8px;
        padding: 8px 14px;
        font-size: 0.78rem;
        color: #92400e;
        text-align: center;
        margin-bottom: 12px;
    }

    /* ── Pay Button ── */
    .btn-pay {
        background: linear-gradient(135deg, #0d6efd, #0a58ca);
        color: #fff; border: none;
        border-radius: 14px;
        padding: 14px 20px;
        font-size: 0.95rem; font-weight: 700;
        width: 100%;
        display: flex; align-items: center; justify-content: center; gap: 10px;
        transition: all 0.3s;
        font-family: var(--font-main);
        position: relative; overflow: hidden;
    }
    .btn-pay::before {
        content: '';
        position: absolute; top: 0; left: -100%;
        width: 100%; height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.15), transparent);
        transition: left 0.5s;
    }
    .btn-pay:hover:not(:disabled)::before { left: 100%; }
    .btn-pay:hover:not(:disabled) {
        transform: translateY(-2px);
        box-shadow: 0 8px 28px rgba(13,110,253,0.38);
        color: #fff;
    }
    .btn-pay:disabled { background: #adb5bd; box-shadow: none; cursor: not-allowed; transform: none; }

    .btn-verify-otp {
        background: linear-gradient(135deg, #22c55e, #16a34a);
        box-shadow: 0 4px 18px rgba(34,197,94,0.3);
    }
    .btn-verify-otp:hover:not(:disabled) {
        box-shadow: 0 8px 28px rgba(34,197,94,0.4);
    }

    /* ── Success state ── */
    .success-wrap { text-align: center; padding: 10px 0; }
    .success-ring {
        width: 80px; height: 80px;
        border-radius: 50%;
        background: linear-gradient(135deg, #22c55e, #16a34a);
        display: flex; align-items: center; justify-content: center;
        font-size: 2rem; color: #fff;
        margin: 0 auto 16px;
        box-shadow: 0 8px 28px rgba(34,197,94,0.3);
        animation: popIn 0.5s cubic-bezier(0.34,1.56,0.64,1);
    }
    @keyframes popIn {
        from { transform: scale(0); opacity: 0; }
        to   { transform: scale(1); opacity: 1; }
    }
    .txn-badge {
        display: inline-flex; align-items: center; gap: 7px;
        background: #f0fdf4; border: 1.5px solid #a3e6c8;
        border-radius: 10px; padding: 7px 14px;
        font-family: monospace; font-size: 0.85rem;
        color: #059669; font-weight: 600; margin-bottom: 20px;
    }

    /* ── Back link ── */
    .back-link {
        display: inline-flex; align-items: center; gap: 7px;
        color: var(--text-muted); font-size: 0.83rem; font-weight: 500;
        margin-bottom: 20px; transition: color 0.2s;
    }
    .back-link:hover { color: var(--primary); }

    /* ── Security note ── */
    .security-note {
        display: flex; align-items: center; justify-content: center; gap: 6px;
        font-size: 0.75rem; color: var(--text-muted);
        margin-top: 10px;
    }

    /* ── Responsive ── */
    @media (max-width: 480px) {
        .payment-page { padding: 14px 0 50px; }
        .pay-card-body { padding: 16px; }
        .pay-methods-grid { gap: 8px; }
        .pm-card { padding: 12px 8px 10px; }
        .otp-box { width: 48px; height: 56px; font-size: 1.3rem; }
        .otp-inputs { gap: 7px; }
        .sum-total-box .total-amt { font-size: 1.2rem; }
    }
    /* ── Bangla Font Enhancements ── */
    * { font-family: 'Hind Siliguri', 'Poppins', sans-serif; }
    h1,h2,h3,h4,h5,h6,
    .pay-card-header h6,
    .sum-total-box .total-lbl,
    .otp-header h6 {
        font-family: 'Hind Siliguri', 'Poppins', sans-serif;
        font-weight: 700;
        letter-spacing: -0.2px;
    }
    .otp-box {
        font-family: 'Poppins', monospace;
    }
    p, span, div, a, button, label, li {
        font-family: 'Hind Siliguri', 'Poppins', sans-serif;
        line-height: 1.7;
    }
    .pay-card-header p {
        font-size: 0.8rem;
        color: var(--text-muted);
        line-height: 1.5;
    }
    .sum-row .sr-lbl {
        font-size: 0.875rem;
        line-height: 1.6;
    }
    .pm-card .pm-desc {
        font-size: 0.72rem;
        line-height: 1.5;
    }
    .otp-header p {
        font-size: 0.85rem;
        line-height: 1.65;
        color: #64748b;
    }
    .otp-timer {
        font-size: 0.82rem;
        letter-spacing: 0;
    }
    .security-note {
        font-size: 0.76rem;
        line-height: 1.5;
    }
    .back-link {
        font-size: 0.85rem;
    }
    .input-label {
        font-size: 0.76rem;
        letter-spacing: 0.3px;
    }
    .cash-note {
        font-size: 0.85rem;
        line-height: 1.65;
    }
    /* Better Bangla text rendering */
    body {
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
        text-rendering: optimizeLegibility;
    }
    </style>
</head>
<body>
<?php include ROOT_PATH . '/app/views/partials/navbar.php'; ?>

<div class="payment-page">
<div class="container" style="max-width: 640px;">

    <!-- Back -->
    <a href="<?= APP_URL ?>/app/views/patient/dashboard.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i> Dashboard এ ফিরে যাও
    </a>

    <!-- Stepper -->
    <div class="pay-stepper">
        <div class="pay-step done">
            <div class="ps-num"><i class="fa-solid fa-check"></i></div>
            <div class="ps-lbl">Booking</div>
        </div>
        <div class="pay-step <?= $alreadyPaid ? 'done' : 'active' ?>">
            <div class="ps-num"><?= $alreadyPaid ? '<i class="fa-solid fa-check"></i>' : '2' ?></div>
            <div class="ps-lbl">Payment</div>
        </div>
        <div class="pay-step <?= $alreadyPaid ? 'active' : 'pending' ?>">
            <div class="ps-num"><?= $alreadyPaid ? '<i class="fa-solid fa-check"></i>' : '3' ?></div>
            <div class="ps-lbl">নিশ্চিত</div>
        </div>
    </div>

    <!-- Flash / Errors -->
    <?= get_flash() ?>
    <?php foreach ($errors as $e): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 rounded-3 py-2 mb-3">
        <i class="fa-solid fa-circle-exclamation"></i> <?= h($e) ?>
    </div>
    <?php endforeach; ?>


    <?php if ($alreadyPaid): /* ══════════ SUCCESS STATE ══════════ */ ?>

    <div class="pay-card">
        <div class="pay-card-body">
            <div class="success-wrap">
                <div class="success-ring">
                    <i class="fa-solid fa-check"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#059669">Payment সফল হয়েছে!</h5>
                <p class="text-muted small mb-3">আপনার appointment নিশ্চিত হয়েছে।</p>

                <?php if ($appt['transaction_id']): ?>
                <div class="txn-badge">
                    <i class="fa-solid fa-receipt"></i>
                    Txn: <?= h($appt['transaction_id']) ?>
                </div>
                <?php endif; ?>

                <div class="text-start mt-2">
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-solid fa-user-doctor"></i> ডাক্তার</span>
                        <strong>Dr. <?= h($appt['doctor_name']) ?></strong>
                    </div>
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-solid fa-stethoscope"></i> Speciality</span>
                        <span><?= h($appt['speciality']) ?></span>
                    </div>
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-regular fa-calendar"></i> তারিখ</span>
                        <span><?= $apptDateFmt ?></span>
                    </div>
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-regular fa-clock"></i> সময়</span>
                        <span><?= $apptTimeFmt ?></span>
                    </div>
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-solid fa-tag"></i> ধরন</span>
                        <span class="appt-type-badge <?= $isOnline ? 'online' : 'in-person' ?>">
                            <i class="fa-solid <?= $isOnline ? 'fa-video' : 'fa-hospital-user' ?>"></i>
                            <?= $isOnline ? 'Video Call' : 'In-Person' ?>
                        </span>
                    </div>
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-solid fa-credit-card"></i> Payment</span>
                        <span class="text-capitalize fw-semibold"><?= h($appt['payment_method'] ?? '-') ?></span>
                    </div>
                    <?php if ($appt['paid_at']): ?>
                    <div class="sum-row">
                        <span class="sr-lbl"><i class="fa-regular fa-clock"></i> সময়</span>
                        <span><?= date('d M Y, h:i A', strtotime($appt['paid_at'])) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="sum-total-box mt-3">
                        <span class="total-lbl">মোট পরিশোধিত</span>
                        <span class="total-amt">৳<?= number_format((float)$appt['amount']) ?></span>
                    </div>
                </div>

                <?php if ($isOnline): ?>
                <a href="<?= APP_URL ?>/public/video-call.php?room=<?= urlencode($appt['room_id'] ?? '') ?>&appt=<?= $apptId ?>"
                   class="btn-pay btn-verify-otp mt-4 text-decoration-none">
                    <i class="fa-solid fa-video"></i> Video Call এ যোগ দিন
                </a>
                <?php endif; ?>

                <div class="d-flex gap-2 mt-3">
                    <a href="<?= APP_URL ?>/app/views/patient/dashboard.php"
                       class="btn btn-outline-secondary flex-fill fw-semibold rounded-3 py-2">
                        <i class="fa-solid fa-gauge me-1"></i> Dashboard
                    </a>
                    <a href="<?= APP_URL ?>/app/views/patient/history.php"
                       class="btn btn-outline-primary flex-fill fw-semibold rounded-3 py-2">
                        <i class="fa-solid fa-clock-rotate-left me-1"></i> History
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php else: /* ══════════ PAYMENT FORM ══════════ */ ?>

    <!-- ── Appointment Summary Card ── -->
    <div class="pay-card">
        <div class="pay-card-header">
            <div class="ph-icon blue"><i class="fa-solid fa-calendar-check"></i></div>
            <div>
                <h6>Appointment Summary</h6>
                <p>আপনার appointment এর বিবরণ</p>
            </div>
        </div>
        <div class="pay-card-body">
            <!-- Doctor row -->
            <div class="doc-sum-row">
                <img src="<?= $appt['doctor_avatar'] ? AVATAR_URL . '/' . h($appt['doctor_avatar']) : DEFAULT_AVATAR ?>"
                     alt="Dr. <?= h($appt['doctor_name']) ?>"
                     onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                <div class="doc-info flex-grow-1">
                    <div class="doc-name">Dr. <?= h($appt['doctor_name']) ?></div>
                    <div class="doc-spec"><?= h($appt['speciality']) ?></div>
                </div>
                <span class="appt-type-badge <?= $isOnline ? 'online' : 'in-person' ?>">
                    <i class="fa-solid <?= $isOnline ? 'fa-video' : 'fa-hospital-user' ?>"></i>
                    <?= $isOnline ? 'Video Call' : 'In-Person' ?>
                </span>
            </div>

            <!-- Details -->
            <div class="sum-row">
                <span class="sr-lbl"><i class="fa-regular fa-calendar"></i> তারিখ</span>
                <strong class="sr-val"><?= $apptDateFmt ?></strong>
            </div>
            <div class="sum-row">
                <span class="sr-lbl"><i class="fa-regular fa-clock"></i> সময়</span>
                <strong class="sr-val"><?= $apptTimeFmt ?></strong>
            </div>
            <div class="sum-row">
                <span class="sr-lbl"><i class="fa-solid fa-bangladeshi-taka-sign"></i> Consultation Fee</span>
                <span class="sr-val">৳<?= number_format($displayFee) ?></span>
            </div>

            <div class="sum-total-box">
                <span class="total-lbl"><i class="fa-solid fa-receipt me-1 text-primary"></i> মোট ফি</span>
                <span class="total-amt">৳<?= number_format((float)$appt['amount']) ?></span>
            </div>
        </div>
    </div>

    <!-- ── Payment Method + OTP Card ── -->
    <div class="pay-card">
        <div class="pay-card-header">
            <div class="ph-icon purple"><i class="fa-solid fa-credit-card"></i></div>
            <div>
                <h6>Payment Method বেছে নিন</h6>
                <p>আপনার পছন্দের মাধ্যমে payment করুন</p>
            </div>
        </div>
        <div class="pay-card-body">

            <!-- ── STEP A: Method selection ── -->
            <div id="methodSection">
                <form method="POST" id="initiateForm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="initiate_otp">
                    <input type="hidden" name="method" id="selectedMethod" value="<?= h($_POST['method'] ?? $savedMethod ?? '') ?>">

                    <!-- Payment method grid -->
                    <div class="pay-methods-grid">

                        <!-- bKash -->
                        <div class="pm-card <?= (($_POST['method'] ?? $savedMethod ?? '') === 'bkash') ? 'active' : '' ?>"
                             id="pm-bkash" onclick="selectMethod('bkash')">
                            <div class="pm-check"><i class="fa-solid fa-check"></i></div>
                            <div class="pm-logo logo-bkash">
                                <svg viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg">
                                    <rect width="48" height="48" rx="12" fill="#e2136e"/>
                                    <!-- bKash stylized logo -->
                                    <text x="24" y="20" text-anchor="middle" font-family="Arial,sans-serif" font-size="12" font-weight="900" fill="white" letter-spacing="-0.5">bKash</text>
                                    <rect x="9" y="25" width="30" height="2" rx="1" fill="rgba(255,255,255,0.45)"/>
                                    <text x="24" y="37" text-anchor="middle" font-family="Arial,sans-serif" font-size="7.5" fill="rgba(255,255,255,0.8)" letter-spacing="0.5">MOBILE BANKING</text>
                                </svg>
                            </div>
                            <div class="pm-name">bKash</div>
                            <div class="pm-desc">Mobile Banking</div>
                        </div>

                        <!-- Nagad -->
                        <div class="pm-card <?= (($_POST['method'] ?? $savedMethod ?? '') === 'nagad') ? 'active' : '' ?>"
                             id="pm-nagad" onclick="selectMethod('nagad')">
                            <div class="pm-check"><i class="fa-solid fa-check"></i></div>
                            <div class="pm-logo logo-nagad">
                                <svg viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg">
                                    <defs><linearGradient id="nagad-pm" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#f97316"/><stop offset="100%" stop-color="#ef4444"/></linearGradient></defs>
                                    <rect width="48" height="48" rx="12" fill="url(#nagad-pm)"/>
                                    <!-- Nagad stylized N letter -->
                                    <polyline points="13,34 13,16 24,32 35,16 35,34" fill="none" stroke="white" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round"/>
                                </svg>
                            </div>
                            <div class="pm-name">Nagad</div>
                            <div class="pm-desc">Digital Banking</div>
                        </div>

                        <!-- Rocket -->
                        <div class="pm-card <?= (($_POST['method'] ?? $savedMethod ?? '') === 'rocket') ? 'active' : '' ?>"
                             id="pm-rocket" onclick="selectMethod('rocket')">
                            <div class="pm-check"><i class="fa-solid fa-check"></i></div>
                            <div class="pm-logo logo-rocket">
                                <svg viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg">
                                    <defs><linearGradient id="rocket-pm" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#9333ea"/><stop offset="100%" stop-color="#6d28d9"/></linearGradient></defs>
                                    <rect width="48" height="48" rx="12" fill="url(#rocket-pm)"/>
                                    <!-- Rocket body -->
                                    <path d="M24 8 C24 8 17 15 17 24 L17 31 L24 35 L31 31 L31 24 C31 15 24 8 24 8Z" fill="white" opacity="0.95"/>
                                    <!-- Window -->
                                    <circle cx="24" cy="22" r="3.5" fill="#6d28d9"/>
                                    <!-- Fins -->
                                    <path d="M17 29 L12 38 L17 34Z" fill="rgba(255,255,255,0.75)"/>
                                    <path d="M31 29 L36 38 L31 34Z" fill="rgba(255,255,255,0.75)"/>
                                    <!-- Flame -->
                                    <ellipse cx="24" cy="37" rx="3.5" ry="2.5" fill="#fbbf24" opacity="0.9"/>
                                </svg>
                            </div>
                            <div class="pm-name">Rocket</div>
                            <div class="pm-desc">DBBL MFS</div>
                        </div>

                        <!-- Card -->
                        <div class="pm-card <?= (($_POST['method'] ?? $savedMethod ?? '') === 'card') ? 'active' : '' ?>"
                             id="pm-card" onclick="selectMethod('card')">
                            <div class="pm-check"><i class="fa-solid fa-check"></i></div>
                            <div class="pm-logo logo-card">
                                <svg viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg">
                                    <defs><linearGradient id="card-pm" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#1e3a8a"/><stop offset="100%" stop-color="#1d4ed8"/></linearGradient></defs>
                                    <rect width="48" height="48" rx="12" fill="url(#card-pm)"/>
                                    <!-- Card outline -->
                                    <rect x="7" y="14" width="34" height="22" rx="4" fill="none" stroke="white" stroke-width="1.8" opacity="0.85"/>
                                    <!-- Magnetic stripe -->
                                    <rect x="7" y="19" width="34" height="5.5" fill="rgba(255,255,255,0.12)"/>
                                    <!-- Chip -->
                                    <rect x="11" y="27" width="8" height="5" rx="1.5" fill="#fbbf24" opacity="0.9"/>
                                    <!-- MC circles -->
                                    <circle cx="34" cy="29.5" r="4.5" fill="rgba(255,255,255,0.22)"/>
                                    <circle cx="38" cy="29.5" r="4.5" fill="rgba(251,191,36,0.28)"/>
                                </svg>
                            </div>
                            <div class="pm-name">Card</div>
                            <div class="pm-desc">Visa / Mastercard</div>
                        </div>

                        <?php if (!$isOnline): ?>
                        <!-- Cash (only for in-person) -->
                        <div class="pm-card <?= (($_POST['method'] ?? $savedMethod ?? '') === 'cash') ? 'active' : '' ?>"
                             id="pm-cash" onclick="selectMethod('cash')" style="grid-column:span 2;">
                            <div class="pm-check"><i class="fa-solid fa-check"></i></div>
                            <div class="pm-logo logo-cash" style="width:40px;height:40px;border-radius:10px;">
                                <svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
                                    <defs><linearGradient id="cash-pm" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#059669"/><stop offset="100%" stop-color="#047857"/></linearGradient></defs>
                                    <rect width="40" height="40" rx="10" fill="url(#cash-pm)"/>
                                    <!-- Taka sign -->
                                    <text x="20" y="26" text-anchor="middle" font-family="Arial,sans-serif" font-size="18" font-weight="900" fill="white">৳</text>
                                </svg>
                            </div>
                            <div class="pm-name">Cash</div>
                            <div class="pm-desc">ডাক্তারের কাছে সরাসরি দিন</div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- ── Dynamic Input Panel ── -->
                    <div class="method-input-panel" id="inputPanel">

                        <!-- bKash / Nagad / Rocket phone input -->
                        <div id="panel-phone">
                            <div class="mip-header">
                                <i class="fa-solid fa-mobile-screen-button"></i>
                                <span id="phoneMethodLabel">আপনার bKash নম্বর দিন</span>
                                <span class="ms-auto text-danger" style="font-size:0.72rem;">* প্রয়োজনীয়</span>
                            </div>
                            <div class="mip-body">
                                <label class="input-label">মোবাইল নম্বর</label>
                                <div class="pay-input-wrap">
                                    <span class="pi-prefix">
                                        <i class="fa-solid fa-phone" style="font-size:0.8rem;"></i>
                                        +880
                                    </span>
                                    <input type="tel" id="phoneInput" name="account_number"
                                           class="pay-input-field"
                                           placeholder="01XXXXXXXXX"
                                           maxlength="11" inputmode="numeric"
                                           autocomplete="tel">
                                    <i class="fa-solid fa-circle-check input-valid-icon"></i>
                                </div>
                                <div style="font-size:0.73rem;color:var(--text-muted);margin-top:6px;">
                                    <i class="fa-solid fa-circle-info me-1"></i>
                                    এই নম্বরে OTP পাঠানো হবে
                                </div>
                            </div>
                        </div>

                        <!-- Card input -->
                        <div id="panel-card" style="display:none;">
                            <div class="mip-header">
                                <i class="fa-solid fa-credit-card"></i>
                                Card এর তথ্য দিন
                                <span class="ms-auto text-danger" style="font-size:0.72rem;">* প্রয়োজনীয়</span>
                            </div>
                            <div class="mip-body">
                                <div class="card-fields">
                                    <div>
                                        <label class="input-label">Card নম্বর</label>
                                        <div class="pay-input-wrap">
                                            <input type="text" id="cardNumber" name="card_number"
                                                   class="pay-input-field no-prefix"
                                                   placeholder="0000  0000  0000  0000"
                                                   maxlength="19" inputmode="numeric"
                                                   autocomplete="cc-number">
                                            <i class="fa-solid fa-circle-check input-valid-icon"></i>
                                        </div>
                                    </div>
                                    <div class="card-row">
                                        <div>
                                            <label class="input-label">Expiry Date</label>
                                            <input type="text" id="cardExpiry" name="card_expiry"
                                                   class="pay-input-field no-prefix"
                                                   placeholder="MM / YY"
                                                   maxlength="7" inputmode="numeric"
                                                   autocomplete="cc-exp">
                                        </div>
                                        <div>
                                            <label class="input-label">CVV</label>
                                            <input type="password" id="cardCvv" name="card_cvv"
                                                   class="pay-input-field no-prefix"
                                                   placeholder="• • •"
                                                   maxlength="4" inputmode="numeric"
                                                   autocomplete="cc-csc">
                                        </div>
                                    </div>
                                    <div>
                                        <label class="input-label">Card এ নাম</label>
                                        <input type="text" id="cardName" name="card_name"
                                               class="pay-input-field no-prefix"
                                               placeholder="যেমন: Md. Tuhinuzzaman"
                                               autocomplete="cc-name">
                                    </div>
                                </div>
                                <div style="font-size:0.73rem;color:var(--text-muted);margin-top:8px;">
                                    <i class="fa-solid fa-shield-halved me-1 text-success"></i>
                                    Registered নম্বরে OTP পাঠানো হবে (3D Secure)
                                </div>
                            </div>
                        </div>

                        <!-- Cash info -->
                        <div id="panel-cash" style="display:none;">
                            <div class="mip-header cash-header">
                                <i class="fa-solid fa-circle-info"></i>
                                Cash Payment এর তথ্য
                            </div>
                            <div class="mip-body cash-body">
                                <div class="cash-note">
                                    <i class="fa-solid fa-hand-holding-dollar"></i>
                                    <div>
                                        Appointment এর দিন ডাক্তারের কাছে সরাসরি
                                        <strong>৳<?= number_format((float)$appt['amount']) ?></strong> দিন।
                                        Appointment নিশ্চিত করতে নিচের বোতামে চাপুন।
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div><!-- /inputPanel -->

                    <!-- Initiate button -->
                    <button type="submit" class="btn-pay" id="initiateBtn" disabled>
                        <i class="fa-solid fa-lock" id="initiateIcon"></i>
                        <span id="initiateText">Payment Method বেছে নিন</span>
                    </button>

                    <div class="security-note">
                        <i class="fa-solid fa-shield-halved text-success"></i>
                        256-bit SSL encrypted | আপনার তথ্য সম্পূর্ণ সুরক্ষিত
                    </div>
                </form>
            </div><!-- /methodSection -->


            <!-- ── STEP B: OTP Verification Panel ── -->
            <div class="otp-panel <?= (!empty($otpSent) || !empty($showOtpPanel)) ? 'show' : '' ?>"
                 id="otpPanel">

                <form method="POST" id="otpForm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="verify_otp">
                    <input type="hidden" name="method" value="<?= h($_SESSION['pay_otp_method'] ?? $_POST['method'] ?? '') ?>">
                    <input type="hidden" name="otp" id="otpCombined" value="">

                    <div class="otp-header">
                        <div class="otp-icon-wrap">
                            <i class="fa-solid fa-mobile-screen-button"></i>
                        </div>
                        <h6>OTP যাচাই করুন</h6>
                        <p>
                            আপনার নম্বরে
                            <strong><?= $maskedPhone ?></strong>
                            একটি ৪ সংখ্যার OTP পাঠানো হয়েছে
                        </p>
                    </div>

                    <?php if (!empty($otpDemo)): ?>
                    <div class="otp-demo-hint">
                        <i class="fa-solid fa-flask me-1"></i>
                        <strong>Demo OTP:</strong> <?= $otpDemo ?>
                        &nbsp;(Production-এ এটি SMS-এ যাবে)
                    </div>
                    <?php endif; ?>

                    <!-- 4-digit OTP boxes -->
                    <div class="otp-inputs">
                        <input type="text" class="otp-box <?= !empty($errors) ? 'error' : '' ?>"
                               id="otp1" maxlength="1" inputmode="numeric" autocomplete="one-time-code">
                        <input type="text" class="otp-box <?= !empty($errors) ? 'error' : '' ?>"
                               id="otp2" maxlength="1" inputmode="numeric">
                        <input type="text" class="otp-box <?= !empty($errors) ? 'error' : '' ?>"
                               id="otp3" maxlength="1" inputmode="numeric">
                        <input type="text" class="otp-box <?= !empty($errors) ? 'error' : '' ?>"
                               id="otp4" maxlength="1" inputmode="numeric">
                    </div>

                    <!-- Timer -->
                    <div class="otp-timer">
                        OTP মেয়াদ: <span id="otpCountdown">5:00</span>
                        <button type="button" class="resend-btn ms-2" id="resendBtn" onclick="resendOtp()">
                            <i class="fa-solid fa-rotate me-1"></i>আবার পাঠান
                        </button>
                    </div>

                    <!-- Verify button -->
                    <button type="submit" class="btn-pay btn-verify-otp" id="verifyBtn" disabled>
                        <i class="fa-solid fa-circle-check"></i>
                        <span>OTP যাচাই করুন</span>
                    </button>

                    <!-- Back to method -->
                    <button type="button" class="d-flex align-items-center gap-2 mx-auto mt-3
                            bg-transparent border-0 text-muted"
                            style="font-size:0.82rem; font-family:var(--font-main); cursor:pointer;"
                            onclick="backToMethod()">
                        <i class="fa-solid fa-arrow-left"></i> অন্য method বেছে নিন
                    </button>
                </form>
            </div><!-- /otpPanel -->

        </div>
    </div><!-- /pay-card -->

    <?php endif; ?>

</div><!-- /container -->
</div><!-- /payment-page -->

<?php include ROOT_PATH . '/app/views/partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
/* ============================================================
   PAYMENT PAGE — JS  (fixed)
   ============================================================ */

const totalAmt = '৳<?= number_format((float)$appt['amount']) ?>';
const totalNum = <?= (float)$appt['amount'] ?>;

/* ── Method info texts ── */
const phoneMethodLabels = {
    bkash:  'আপনার bKash নম্বর দিন',
    nagad:  'আপনার Nagad নম্বর দিন',
    rocket: 'আপনার Rocket নম্বর দিন',
};
const methodLabel = {
    bkash:  ['fa-mobile-screen', 'bKash — ' + totalAmt + ' Payment'],
    nagad:  ['fa-mobile-screen', 'Nagad — ' + totalAmt + ' Payment'],
    rocket: ['fa-rocket',        'Rocket — ' + totalAmt + ' Payment'],
    card:   ['fa-credit-card',   'Card — ' + totalAmt + ' Payment'],
    cash:   ['fa-money-bill-wave','Cash এ নিশ্চিত করুন'],
};

function selectMethod(method) {
    document.querySelectorAll('.pm-card').forEach(c => c.classList.remove('active'));
    const card = document.getElementById('pm-' + method);
    if (card) card.classList.add('active');
    document.getElementById('selectedMethod').value = method;

    const panel = document.getElementById('inputPanel');
    panel.classList.add('show');

    ['panel-phone','panel-card','panel-cash'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.style.display = 'none';
    });

    if (['bkash','nagad','rocket'].includes(method)) {
        const pp = document.getElementById('panel-phone');
        pp.style.display = 'block';
        const lbl = document.getElementById('phoneMethodLabel');
        if (lbl) lbl.textContent = phoneMethodLabels[method] || 'মোবাইল নম্বর দিন';
        validatePhone();
    } else if (method === 'card') {
        document.getElementById('panel-card').style.display = 'block';
        validateCard();
    } else if (method === 'cash') {
        document.getElementById('panel-cash').style.display = 'block';
    }

    const btn  = document.getElementById('initiateBtn');
    const icon = document.getElementById('initiateIcon');
    const span = document.getElementById('initiateText');
    const [ico, lbl2] = methodLabel[method] || ['fa-lock', 'Pay করুন'];
    icon.className = 'fa-solid ' + ico;
    span.textContent = lbl2 + (method !== 'cash' ? ' — পরবর্তী ধাপ' : '');

    if (method === 'cash') {
        btn.disabled = false;
    } else {
        btn.disabled = true;
    }
}

/* ── Phone validation ── */
function validatePhone() {
    const input = document.getElementById('phoneInput');
    if (!input) return false;
    const val = input.value.replace(/\D/g,'');
    const valid = /^01[3-9]\d{8}$/.test(val);
    input.classList.toggle('valid',   valid);
    input.classList.toggle('invalid', val.length === 11 && !valid);
    document.getElementById('initiateBtn').disabled = !valid;
    return valid;
}
document.getElementById('phoneInput')?.addEventListener('input', (e) => {
    e.target.value = e.target.value.replace(/\D/g,'').slice(0,11);
    validatePhone();
});

/* ── Card validation ── */
document.getElementById('cardNumber')?.addEventListener('input', (e) => {
    let v = e.target.value.replace(/\D/g,'').slice(0,16);
    e.target.value = v.replace(/(.{4})/g,'$1  ').trim();
    validateCard();
});
document.getElementById('cardExpiry')?.addEventListener('input', (e) => {
    let v = e.target.value.replace(/\D/g,'').slice(0,4);
    if (v.length >= 2) v = v.slice(0,2) + ' / ' + v.slice(2);
    e.target.value = v;
    validateCard();
});
document.getElementById('cardCvv')?.addEventListener('input', (e) => {
    e.target.value = e.target.value.replace(/\D/g,'').slice(0,4);
    validateCard();
});
document.getElementById('cardName')?.addEventListener('input', validateCard);

function validateCard() {
    const num    = (document.getElementById('cardNumber')?.value  || '').replace(/\s/g,'');
    const expiry = (document.getElementById('cardExpiry')?.value  || '').replace(/\s/g,'');
    const cvv    = (document.getElementById('cardCvv')?.value     || '');
    const name   = (document.getElementById('cardName')?.value    || '').trim();
    const numOk    = num.length === 16;
    const expiryOk = /^\d{2}\/\d{2}$/.test(expiry);
    const cvvOk    = cvv.length >= 3;
    const nameOk   = name.length >= 2;
    const cardNumEl = document.getElementById('cardNumber');
    if (cardNumEl) {
        cardNumEl.classList.toggle('valid',   numOk);
        cardNumEl.classList.toggle('invalid', num.length > 0 && !numOk);
    }
    const allOk = numOk && expiryOk && cvvOk && nameOk;
    document.getElementById('initiateBtn').disabled = !allOk;
    return allOk;
}

const preMethod = document.getElementById('selectedMethod')?.value;
if (preMethod) selectMethod(preMethod);

/* ── Prevent double-submit (initiate) ── */
document.getElementById('initiateForm')?.addEventListener('submit', function(e) {
    const m = document.getElementById('selectedMethod').value;
    if (!m) { e.preventDefault(); return; }
    const btn = document.getElementById('initiateBtn');
    btn.disabled = true;
    document.getElementById('initiateText').textContent = 'পাঠানো হচ্ছে…';
    document.getElementById('initiateIcon').className = 'fa-solid fa-spinner fa-spin';
});

/* ── OTP Panel show/hide ── */
<?php if (!empty($otpSent) || !empty($showOtpPanel)): ?>
document.getElementById('methodSection').style.display = 'none';
document.getElementById('otpPanel').classList.add('show');
<?php endif; ?>

/* ── OTP input logic ── */
// NOTE: otpBoxes initialized via function so it always picks up live DOM elements
function getOtpBoxes() {
    return ['otp1','otp2','otp3','otp4']
        .map(id => document.getElementById(id))
        .filter(Boolean);
}

function checkOtpComplete() {
    const boxes    = getOtpBoxes();
    const combined = boxes.map(b => b.value).join('');
    const hidden   = document.getElementById('otpCombined');
    if (hidden) hidden.value = combined;
    const btn = document.getElementById('verifyBtn');
    if (btn) btn.disabled = (combined.length < 4);
}

function initOtpBoxes() {
    const boxes = getOtpBoxes();
    boxes.forEach((box, i) => {
        // Remove any old listeners by cloning
        const fresh = box.cloneNode(true);
        box.parentNode.replaceChild(fresh, box);
    });

    // Re-query after clone
    const freshBoxes = getOtpBoxes();
    freshBoxes.forEach((box, i) => {
        box.addEventListener('input', (e) => {
            const val = e.target.value.replace(/\D/g, '');
            e.target.value = val ? val[0] : '';
            box.classList.toggle('filled', !!e.target.value);
            if (val && i < freshBoxes.length - 1) freshBoxes[i+1].focus();
            checkOtpComplete();
        });
        box.addEventListener('keydown', (e) => {
            if (e.key === 'Backspace' && !box.value && i > 0) freshBoxes[i-1].focus();
        });
        box.addEventListener('paste', (e) => {
            e.preventDefault();
            const paste = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g,'');
            freshBoxes.forEach((b, idx) => {
                b.value = paste[idx] || '';
                b.classList.toggle('filled', !!b.value);
            });
            if (paste.length >= 4) freshBoxes[3].focus();
            checkOtpComplete();
        });
    });
}

/* ── OTP countdown timer ── */
let otpTimerInterval;
function startOtpTimer(seconds = 300) {
    const el = document.getElementById('otpCountdown');
    const resendBtn = document.getElementById('resendBtn');
    if (!el) return;
    clearInterval(otpTimerInterval);
    let remaining = seconds;
    function tick() {
        remaining--;
        const m = Math.floor(remaining / 60);
        const s = remaining % 60;
        el.textContent = m + ':' + String(s).padStart(2,'0');
        if (remaining <= 30) el.classList.add('expired');
        if (remaining <= 0) {
            clearInterval(otpTimerInterval);
            el.textContent = 'মেয়াদ শেষ';
            if (resendBtn) resendBtn.style.display = 'inline-block';
            const verifyBtn = document.getElementById('verifyBtn');
            if (verifyBtn) verifyBtn.disabled = true;
        }
    }
    tick();
    otpTimerInterval = setInterval(tick, 1000);
}

function resendOtp() {
    const resendForm = document.getElementById('initiateForm');
    if (resendForm) resendForm.submit();
}

function backToMethod() {
    document.getElementById('methodSection').style.display = 'block';
    document.getElementById('otpPanel').classList.remove('show');
}

/* ── OTP form submit ── */
document.getElementById('otpForm')?.addEventListener('submit', function(e) {
    const boxes    = getOtpBoxes();
    const combined = boxes.map(b => b.value).join('');
    if (combined.length < 4) { e.preventDefault(); return; }
    document.getElementById('otpCombined').value = combined;
    const btn = document.getElementById('verifyBtn');
    btn.disabled = true;
    btn.querySelector('span').textContent = 'যাচাই হচ্ছে…';
    btn.querySelector('i').className = 'fa-solid fa-spinner fa-spin';
});

/* ── Auto-init on page load ── */
window.addEventListener('DOMContentLoaded', () => {
    initOtpBoxes();
    checkOtpComplete(); // set initial button state

    if (document.getElementById('otpPanel')?.classList.contains('show')) {
        startOtpTimer(<?= isset($_SESSION['pay_otp_expiry']) ? max(0, $_SESSION['pay_otp_expiry'] - time()) : 300 ?>);
        setTimeout(() => getOtpBoxes()[0]?.focus(), 150);
    }
});
</script>
</body>
</html>