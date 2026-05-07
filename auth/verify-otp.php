<?php
// ============================================================
//  MediConnect BD — OTP Verification
//  File : auth/verify-otp.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

// Session এ otp_user_id না থাকলে register এ পাঠাও
if (empty($_SESSION['otp_user_id'])) {
    redirect('/auth/register.php');
}

$userId  = (int) $_SESSION['otp_user_id'];
$purpose = $_SESSION['otp_purpose'] ?? 'registration';
$errors  = [];

// User আনো
$user = db_row("SELECT id, name, phone, otp, otp_expires_at, is_verified FROM users WHERE id = ?", [$userId]);
if (!$user) {
    unset($_SESSION['otp_user_id'], $_SESSION['otp_purpose']);
    set_flash(FLASH_ERROR, 'User পাওয়া যায়নি।');
    redirect('/auth/register.php');
}

// ইতোমধ্যে verified হলে login এ পাঠাও
if ($user['is_verified']) {
    unset($_SESSION['otp_user_id'], $_SESSION['otp_purpose']);
    set_flash(FLASH_INFO, 'Account ইতোমধ্যে verified। Login করো।');
    redirect('/auth/login.php');
}

// ========================
//  Resend OTP
// ========================
if (isset($_GET['resend'])) {
    $newOtp    = generate_otp();
    $newExpiry = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));
    db_run(
        "UPDATE users SET otp = ?, otp_expires_at = ? WHERE id = ?",
        [$newOtp, $newExpiry, $userId]
    );
    // TODO: send_sms($user['phone'], "MediConnect OTP: $newOtp");
    if (APP_DEBUG) {
        set_flash(FLASH_INFO, "নতুন OTP (debug): <strong>$newOtp</strong>");
    } else {
        set_flash(FLASH_SUCCESS, 'নতুন OTP পাঠানো হয়েছে।');
    }
    redirect('/auth/verify-otp.php');
}

// ========================
//  OTP Submit
// ========================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        $errors[] = 'Invalid request.';
    } else {
        // 6 digits একত্রিত করো
        $digits = [];
        for ($i = 1; $i <= OTP_LENGTH; $i++) {
            $digits[] = trim($_POST["otp_$i"] ?? '');
        }
        $enteredOtp = implode('', $digits);

        if (strlen($enteredOtp) !== OTP_LENGTH || !ctype_digit($enteredOtp)) {
            $errors['otp'] = 'সঠিক ' . OTP_LENGTH . '-সংখ্যার OTP দাও।';
        } else {
            // DB থেকে fresh data নাও
            $fresh = db_row("SELECT otp, otp_expires_at FROM users WHERE id = ?", [$userId]);

            if (empty($fresh['otp'])) {
                $errors['otp'] = 'OTP পাওয়া যায়নি। নতুন OTP নাও।';
            } elseif (strtotime($fresh['otp_expires_at']) < time()) {
                $errors['otp'] = 'OTP মেয়াদ শেষ। নতুন OTP নাও।';
            } elseif (!hash_equals($fresh['otp'], $enteredOtp)) {
                $errors['otp'] = 'OTP ভুল হয়েছে। আবার চেষ্টা করো।';
            } else {
                // ✅ OTP সঠিক — verify করো
                db_run(
                    "UPDATE users SET is_verified = 1, otp = NULL, otp_expires_at = NULL WHERE id = ?",
                    [$userId]
                );

                unset($_SESSION['otp_user_id'], $_SESSION['otp_purpose']);

                set_flash(FLASH_SUCCESS, '🎉 Account সফলভাবে verified হয়েছে! এখন login করো।');
                redirect('/auth/login.php');
            }
        }
    }
}

// Phone mask করা (01XXXXXXX89 → 01XXXXX**89)
$maskedPhone = substr($user['phone'], 0, 5) . '****' . substr($user['phone'], -2);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OTP Verify — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/auth.css">
    <style>
        .otp-inputs { display: flex; gap: 10px; justify-content: center; margin: 20px 0; }
        .otp-inputs input {
            width: 48px; height: 56px; text-align: center;
            font-size: 1.5rem; font-weight: 700; border-radius: 10px;
            border: 2px solid #dee2e6;
        }
        .otp-inputs input:focus { border-color: #0d6efd; box-shadow: 0 0 0 3px rgba(13,110,253,.2); outline: none; }
        .otp-inputs input.is-invalid { border-color: #dc3545; }
        .countdown { font-size: .875rem; color: #6c757d; }
        .countdown span { color: #dc3545; font-weight: 600; }
    </style>
</head>
<body class="auth-body">

<div class="auth-wrapper">
    <div class="auth-card">

        <div class="auth-logo">
            <i class="fa-solid fa-shield-halved text-primary"></i>
            <span><?= APP_NAME ?></span>
        </div>

        <h4 class="auth-title">OTP Verification</h4>
        <p class="auth-subtitle text-center">
            <strong><?= h($maskedPhone) ?></strong> নম্বরে পাঠানো<br>
            <?= OTP_LENGTH ?>-সংখ্যার OTP টি লিখুন
        </p>

        <?= get_flash() ?>

        <?php if (!empty($errors['otp'])): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                <?= h($errors['otp']) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" id="otpForm">
            <?= csrf_field() ?>

            <!-- OTP digit inputs -->
            <div class="otp-inputs">
                <?php for ($i = 1; $i <= OTP_LENGTH; $i++): ?>
                    <input type="text" name="otp_<?= $i ?>" id="otp_<?= $i ?>"
                        class="otp-digit <?= !empty($errors['otp']) ? 'is-invalid' : '' ?>"
                        maxlength="1" pattern="[0-9]" inputmode="numeric"
                        autocomplete="one-time-code" required>
                <?php endfor; ?>
            </div>

            <!-- Countdown timer -->
            <p class="text-center countdown" id="countdownText">
                OTP মেয়াদ: <span id="timer"><?= OTP_EXPIRE_MINS * 60 ?></span> সেকেন্ড
            </p>

            <button type="submit" class="btn btn-primary w-100 btn-lg auth-btn">
                <i class="fa-solid fa-check-circle me-2"></i> Verify করুন
            </button>
        </form>

        <div class="text-center mt-3">
            <span class="text-muted small">OTP পাওনি? </span>
            <a href="?resend=1" class="small" id="resendLink">নতুন OTP পাঠাও</a>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto-focus & auto-advance OTP inputs
const inputs = document.querySelectorAll('.otp-digit');
inputs.forEach((inp, idx) => {
    inp.addEventListener('input', e => {
        const val = e.target.value.replace(/\D/g, '');
        e.target.value = val.slice(-1);
        if (val && idx < inputs.length - 1) inputs[idx + 1].focus();
    });
    inp.addEventListener('keydown', e => {
        if (e.key === 'Backspace' && !e.target.value && idx > 0) {
            inputs[idx - 1].focus();
        }
    });
    inp.addEventListener('paste', e => {
        e.preventDefault();
        const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
        [...pasted.slice(0, inputs.length)].forEach((ch, i) => {
            if (inputs[i]) inputs[i].value = ch;
        });
        const last = Math.min(pasted.length, inputs.length) - 1;
        if (inputs[last]) inputs[last].focus();
    });
});
// Focus first input
inputs[0]?.focus();

// Auto-submit when all filled
document.querySelectorAll('.otp-digit').forEach(inp => {
    inp.addEventListener('input', () => {
        const filled = [...inputs].every(i => i.value !== '');
        if (filled) document.getElementById('otpForm').submit();
    });
});

// Countdown timer
let seconds = <?= OTP_EXPIRE_MINS * 60 ?>;
const timerEl = document.getElementById('timer');
const resendLink = document.getElementById('resendLink');
resendLink.style.pointerEvents = 'none';
resendLink.style.opacity = '0.4';

const interval = setInterval(() => {
    seconds--;
    timerEl.textContent = seconds;
    if (seconds <= 0) {
        clearInterval(interval);
        document.getElementById('countdownText').innerHTML = '<span class="text-danger">OTP মেয়াদ শেষ।</span> নতুন OTP নাও।';
        resendLink.style.pointerEvents = 'auto';
        resendLink.style.opacity = '1';
    }
}, 1000);
</script>
</body>
</html>