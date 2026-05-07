<?php
// ============================================================
//  MediConnect BD — Forgot Password
//  File : auth/forgot-password.php
//  Flow : Step 1 → Email দাও → OTP পাঠাও (debug mode-এ দেখাবে)
//         Step 2 → OTP verify করো + নতুন password দাও
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

if (is_logged_in()) {
    redirect('/app/views/' . $_SESSION['user_role'] . '/dashboard.php');
}

$step   = $_SESSION['fp_step']   ?? 1;  // 1 = email, 2 = otp+newpass
$errors = [];

// ============================================================
//  STEP 1 — Email Submit
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_otp') {

    if (!verify_csrf()) { $errors[] = 'Invalid request. Please try again.'; }
    else {
        $email = strtolower(trim($_POST['email'] ?? ''));

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'সঠিক email address দাও।';
        } else {
            $user = db_row("SELECT id, name, email, phone, is_active FROM users WHERE email = ?", [$email]);

            // Security: সব ক্ষেত্রেই same message দেখাও (user enumeration ঠেকাতে)
            if ($user && $user['is_active']) {
                $otp    = generate_otp();
                $expiry = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));

                db_run(
                    "UPDATE users SET otp = ?, otp_expires_at = ? WHERE id = ?",
                    [$otp, $expiry, $user['id']]
                );

                // Session এ user ID রাখো
                $_SESSION['fp_user_id'] = $user['id'];
                $_SESSION['fp_email']   = $email;
                $_SESSION['fp_step']    = 2;

                // Debug mode: OTP দেখাও। Production-এ email/SMS পাঠাও।
                if (APP_DEBUG) {
                    set_flash(FLASH_INFO, "🔑 Debug OTP: <strong>$otp</strong> (শুধু development-এ দেখায়)");
                } else {
                    // TODO: send_mail($email, "Password Reset OTP", "তোমার OTP: $otp");
                    set_flash(FLASH_SUCCESS, 'OTP পাঠানো হয়েছে। Email চেক করো।');
                }
            } else {
                // User না থাকলেও same flash (security)
                if (APP_DEBUG && !$user) {
                    set_flash(FLASH_WARNING, 'এই email-এ কোনো account নেই। (debug info)');
                    // Step change করব না
                    goto render;
                }
                $_SESSION['fp_step'] = 2;
                // Fake step 2 দেখাবে — কিন্তু fp_user_id নেই তাই submit কাজ করবে না
            }
        }

        if (empty($errors)) {
            redirect('/auth/forgot-password.php');
        }
    }
}

// ============================================================
//  STEP 2 — OTP + New Password Submit
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_password') {

    if (!verify_csrf()) { $errors[] = 'Invalid request.'; }
    elseif (empty($_SESSION['fp_user_id'])) {
        set_flash(FLASH_ERROR, 'Session শেষ হয়ে গেছে। আবার চেষ্টা করো।');
        unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_email']);
        redirect('/auth/forgot-password.php');
    } else {
        $userId = (int) $_SESSION['fp_user_id'];

        // OTP collect (6 individual inputs)
        $digits = [];
        for ($i = 1; $i <= OTP_LENGTH; $i++) {
            $digits[] = trim($_POST["otp_$i"] ?? '');
        }
        $enteredOtp = implode('', $digits);

        $newPass     = $_POST['new_password']     ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        // Validation
        if (strlen($enteredOtp) !== OTP_LENGTH || !ctype_digit($enteredOtp)) {
            $errors['otp'] = 'সঠিক ' . OTP_LENGTH . '-সংখ্যার OTP দাও।';
        }
        if (strlen($newPass) < 8) {
            $errors['new_password'] = 'Password কমপক্ষে ৮ character হতে হবে।';
        }
        if ($newPass !== $confirmPass) {
            $errors['confirm_password'] = 'Password দুটো মিলছে না।';
        }

        if (empty($errors)) {
            $fresh = db_row("SELECT otp, otp_expires_at FROM users WHERE id = ?", [$userId]);

            if (empty($fresh['otp'])) {
                $errors['otp'] = 'OTP পাওয়া যায়নি। আবার চেষ্টা করো।';
            } elseif (strtotime($fresh['otp_expires_at']) < time()) {
                $errors['otp'] = 'OTP মেয়াদ শেষ। নতুন OTP নাও।';
            } elseif (!hash_equals($fresh['otp'], $enteredOtp)) {
                $errors['otp'] = 'OTP ভুল হয়েছে। আবার চেষ্টা করো।';
            } else {
                // ✅ Password update করো
                $hashedPass = password_hash($newPass, PASSWORD_DEFAULT);
                db_run(
                    "UPDATE users SET password = ?, otp = NULL, otp_expires_at = NULL WHERE id = ?",
                    [$hashedPass, $userId]
                );

                // Session clear
                unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_email']);

                set_flash(FLASH_SUCCESS, '✅ Password সফলভাবে পরিবর্তন হয়েছে! এখন login করো।');
                redirect('/auth/login.php');
            }
        }
    }
}

// Resend OTP (step 2 থেকে)
if (isset($_GET['resend']) && !empty($_SESSION['fp_user_id'])) {
    $userId = (int) $_SESSION['fp_user_id'];
    $otp    = generate_otp();
    $expiry = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));
    db_run("UPDATE users SET otp = ?, otp_expires_at = ? WHERE id = ?", [$otp, $expiry, $userId]);

    if (APP_DEBUG) {
        set_flash(FLASH_INFO, "🔑 নতুন OTP (debug): <strong>$otp</strong>");
    } else {
        set_flash(FLASH_SUCCESS, 'নতুন OTP পাঠানো হয়েছে।');
    }
    redirect('/auth/forgot-password.php');
}

// Go back to step 1
if (isset($_GET['back'])) {
    unset($_SESSION['fp_step'], $_SESSION['fp_user_id'], $_SESSION['fp_email']);
    redirect('/auth/forgot-password.php');
}

$step        = $_SESSION['fp_step']  ?? 1;
$maskedEmail = '';
if (!empty($_SESSION['fp_email'])) {
    $parts = explode('@', $_SESSION['fp_email']);
    $name  = $parts[0];
    $domain= $parts[1] ?? '';
    $maskedEmail = substr($name, 0, 2) . str_repeat('*', max(strlen($name) - 2, 2)) . '@' . $domain;
}

render:
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password ভুলে গেছো? — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{--primary:#1565C0;--primary-lt:#1976D2;--primary-dk:#0D47A1;--accent:#00BCD4;--text-dark:#0D1B2A;--text-mid:#334E68;--text-muted:#627D98;--border:#E2ECF8;--bg-soft:#F0F7FF;--white:#FFFFFF;--radius:16px;--radius-sm:10px;--shadow:0 20px 60px rgba(13,71,161,.14);--tr:.3s cubic-bezier(.4,0,.2,1);}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{height:100%;}
body{font-family:'Hind Siliguri','Plus Jakarta Sans',sans-serif;min-height:100vh;background:#E8F1FB;display:flex;align-items:center;justify-content:center;padding:20px;position:relative;overflow-x:hidden;}
.bg-shapes{position:fixed;inset:0;overflow:hidden;pointer-events:none;z-index:0;}
.bg-shape{position:absolute;border-radius:50%;filter:blur(70px);opacity:.22;animation:drift 12s ease-in-out infinite alternate;}
.s1{width:500px;height:500px;background:#1565C0;top:-150px;right:-100px;animation-delay:0s;}
.s2{width:350px;height:350px;background:#00BCD4;bottom:-100px;left:-80px;animation-delay:-4s;}
.s3{width:200px;height:200px;background:#7C3AED;top:50%;left:55%;animation-delay:-8s;}
@keyframes drift{from{transform:translate(0,0) scale(1);}to{transform:translate(30px,20px) scale(1.08);}}
.auth-outer{position:relative;z-index:1;width:100%;max-width:980px;display:grid;grid-template-columns:1fr 1fr;background:var(--white);border-radius:28px;box-shadow:var(--shadow);overflow:hidden;animation:slide-up .55s cubic-bezier(.4,0,.2,1) both;}
@keyframes slide-up{from{opacity:0;transform:translateY(40px);}to{opacity:1;transform:translateY(0);}}
/* LEFT PANEL */
.auth-panel-left{background:linear-gradient(160deg,var(--primary-dk) 0%,var(--primary) 50%,#1976D2 100%);padding:48px 40px;display:flex;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden;color:white;}
.auth-panel-left::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");}
.panel-blob{position:absolute;border-radius:50%;opacity:.1;background:white;}
.pb1{width:280px;height:280px;top:-80px;right:-80px;}
.pb2{width:180px;height:180px;bottom:-50px;left:-50px;}
.panel-brand{display:flex;align-items:center;gap:12px;position:relative;z-index:1;}
.panel-brand-icon{width:46px;height:46px;border-radius:14px;background:rgba(255,255,255,.2);backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center;font-size:1.1rem;}
.panel-brand-name{font-size:1.25rem;font-weight:800;font-family:'Plus Jakarta Sans',sans-serif;}
.panel-content{position:relative;z-index:1;flex:1;display:flex;flex-direction:column;justify-content:center;padding:36px 0;}
.panel-icon-big{width:80px;height:80px;border-radius:24px;background:rgba(255,255,255,.15);backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center;font-size:2rem;margin-bottom:24px;}
.panel-title{font-size:1.9rem;font-weight:800;line-height:1.3;margin-bottom:12px;font-family:'Plus Jakarta Sans',sans-serif;}
.panel-sub{font-size:.9rem;opacity:.8;line-height:1.7;margin-bottom:28px;}
.panel-steps{display:flex;flex-direction:column;gap:12px;}
.panel-step{display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.1);border-radius:12px;padding:11px 14px;backdrop-filter:blur(10px);}
.panel-step-num{width:28px;height:28px;border-radius:50%;background:rgba(255,255,255,.25);display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:700;flex-shrink:0;}
.panel-step-num.active{background:white;color:var(--primary);}
.panel-step-text{font-size:.86rem;font-weight:500;}
/* RIGHT PANEL */
.auth-panel-right{padding:48px 42px;display:flex;flex-direction:column;justify-content:center;}
.auth-header{margin-bottom:28px;}
.auth-welcome{font-size:1.75rem;font-weight:800;color:var(--text-dark);margin-bottom:6px;font-family:'Plus Jakarta Sans',sans-serif;}
.auth-subtext{font-size:.9rem;color:var(--text-muted);}
.auth-subtext a{color:var(--primary);font-weight:600;text-decoration:none;transition:var(--tr);}
.auth-subtext a:hover{color:var(--primary-dk);text-decoration:underline;}
/* FIELDS */
.field-group{margin-bottom:18px;}
.field-label{display:flex;justify-content:space-between;align-items:center;font-size:.83rem;font-weight:600;color:var(--text-mid);margin-bottom:7px;}
.field-wrap{position:relative;display:flex;align-items:center;border:2px solid var(--border);border-radius:var(--radius-sm);overflow:hidden;transition:var(--tr);background:var(--bg-soft);}
.field-wrap:focus-within{border-color:var(--primary);background:var(--white);box-shadow:0 0 0 4px rgba(21,101,192,.08);}
.field-wrap.is-error{border-color:#EF5350;background:#fff5f5;}
.field-icon{width:44px;display:flex;align-items:center;justify-content:center;color:var(--text-muted);font-size:.88rem;flex-shrink:0;transition:var(--tr);}
.field-wrap:focus-within .field-icon{color:var(--primary);}
.field-input{flex:1;border:none;outline:none;background:transparent;padding:12px 4px;font-size:.9rem;color:var(--text-dark);font-family:'Hind Siliguri','Plus Jakarta Sans',sans-serif;}
.field-input::placeholder{color:var(--text-muted);font-size:.86rem;}
.field-action{width:44px;display:flex;align-items:center;justify-content:center;background:none;border:none;cursor:pointer;color:var(--text-muted);transition:var(--tr);flex-shrink:0;}
.field-action:hover{color:var(--primary);}
.field-error{font-size:.76rem;color:#EF5350;margin-top:5px;display:flex;align-items:center;gap:4px;}
/* OTP inputs */
.otp-row{display:flex;gap:8px;justify-content:center;margin:6px 0 4px;}
.otp-digit{width:46px;height:54px;text-align:center;font-size:1.4rem;font-weight:700;border-radius:10px;border:2px solid var(--border);background:var(--bg-soft);color:var(--text-dark);outline:none;transition:var(--tr);font-family:'Plus Jakarta Sans',sans-serif;}
.otp-digit:focus{border-color:var(--primary);background:var(--white);box-shadow:0 0 0 4px rgba(21,101,192,.08);}
.otp-digit.is-error{border-color:#EF5350;background:#fff5f5;}
/* SUBMIT */
.btn-submit{width:100%;padding:13px;border:none;border-radius:var(--radius-sm);background:linear-gradient(135deg,var(--primary-dk),var(--primary-lt));color:white;font-size:.95rem;font-weight:700;font-family:'Plus Jakarta Sans','Hind Siliguri',sans-serif;cursor:pointer;transition:var(--tr);display:flex;align-items:center;justify-content:center;gap:10px;box-shadow:0 6px 20px rgba(13,71,161,.3);position:relative;overflow:hidden;}
.btn-submit:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(13,71,161,.4);}
.btn-submit:active{transform:translateY(0);}
.btn-submit.loading .btn-text{opacity:0;}
.btn-submit.loading::after{content:'';position:absolute;width:20px;height:20px;border:2.5px solid rgba(255,255,255,.4);border-top-color:white;border-radius:50%;animation:spin .7s linear infinite;}
@keyframes spin{to{transform:rotate(360deg);}}
/* DIVIDER */
.auth-divider{display:flex;align-items:center;gap:14px;margin:20px 0;}
.auth-divider::before,.auth-divider::after{content:'';flex:1;height:1px;background:var(--border);}
.auth-divider span{font-size:.78rem;color:var(--text-muted);white-space:nowrap;}
/* SECONDARY BTN */
.btn-secondary-outline{width:100%;padding:11px;border:2px solid var(--border);border-radius:var(--radius-sm);background:var(--bg-soft);color:var(--text-mid);font-size:.88rem;font-weight:600;cursor:pointer;transition:var(--tr);display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;}
.btn-secondary-outline:hover{border-color:var(--primary);color:var(--primary);background:rgba(21,101,192,.04);}
/* ALERT */
.auth-alert{border-radius:var(--radius-sm);padding:11px 15px;margin-bottom:18px;display:flex;align-items:flex-start;gap:9px;font-size:.85rem;animation:fade-in .3s ease;}
@keyframes fade-in{from{opacity:0;transform:translateY(-6px);}to{opacity:1;transform:translateY(0);}}
.auth-alert.danger{background:#FEF2F2;border:1.5px solid #FECACA;color:#991B1B;}
.countdown{font-size:.82rem;color:var(--text-muted);text-align:center;margin:6px 0 14px;}
.countdown span{color:#EF5350;font-weight:600;}
.email-badge{display:inline-flex;align-items:center;gap:6px;background:var(--bg-soft);border:1.5px solid var(--border);border-radius:8px;padding:7px 12px;font-size:.85rem;color:var(--text-mid);font-weight:500;margin-bottom:18px;}
/* RESPONSIVE */
@media(max-width:768px){
    body{padding:12px;}
    .auth-outer{grid-template-columns:1fr;}
    .auth-panel-left{display:none;}
    .auth-panel-right{padding:32px 24px;}
    .auth-welcome{font-size:1.5rem;}
    .otp-digit{width:40px;height:48px;font-size:1.2rem;}
}
@media(max-width:400px){.auth-panel-right{padding:24px 18px;}.otp-digit{width:36px;height:44px;}}
</style>
</head>
<body>
<div class="bg-shapes">
    <div class="bg-shape s1"></div>
    <div class="bg-shape s2"></div>
    <div class="bg-shape s3"></div>
</div>
<div class="auth-outer">
    <!-- LEFT PANEL -->
    <div class="auth-panel-left">
        <div class="panel-blob pb1"></div>
        <div class="panel-blob pb2"></div>
        <div class="panel-brand">
            <div class="panel-brand-icon"><i class="fa-solid fa-stethoscope"></i></div>
            <div class="panel-brand-name"><?= APP_NAME ?></div>
        </div>
        <div class="panel-content">
            <div class="panel-icon-big"><i class="fa-solid fa-lock-open"></i></div>
            <h2 class="panel-title">Password<br>Reset করো</h2>
            <p class="panel-sub">মাত্র দুটো ধাপে তোমার account-এ আবার access ফিরে পাও।</p>
            <div class="panel-steps">
                <div class="panel-step">
                    <div class="panel-step-num <?= $step == 1 ? 'active' : '' ?>">১</div>
                    <div class="panel-step-text">Email address দাও</div>
                </div>
                <div class="panel-step">
                    <div class="panel-step-num <?= $step == 2 ? 'active' : '' ?>">২</div>
                    <div class="panel-step-text">OTP verify + নতুন password দাও</div>
                </div>
            </div>
        </div>
        <div style="position:relative;z-index:1;font-size:.78rem;opacity:.6;text-align:center;">
            <?= APP_NAME ?> &copy; <?= date('Y') ?>
        </div>
    </div>

    <!-- RIGHT PANEL -->
    <div class="auth-panel-right">

        <?php if ($step == 1): ?>
        <!-- ===== STEP 1: EMAIL ===== -->
        <div class="auth-header">
            <h1 class="auth-welcome">🔑 Password ভুলে গেছো?</h1>
            <p class="auth-subtext">চিন্তা নেই! Email দাও, OTP পাঠাবো।</p>
        </div>

        <?= get_flash() ?>

        <?php if (!empty($errors[0])): ?>
        <div class="auth-alert danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= h($errors[0]) ?></span></div>
        <?php endif; ?>

        <form method="POST" action="" novalidate id="step1Form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send_otp">

            <div class="field-group">
                <label class="field-label"><span>Email Address <span style="color:#EF5350">*</span></span></label>
                <div class="field-wrap <?= isset($errors['email']) ? 'is-error' : '' ?>">
                    <div class="field-icon"><i class="fa-solid fa-envelope"></i></div>
                    <input type="email" name="email" class="field-input"
                        placeholder="তোমার registered email"
                        value="<?= h($_POST['email'] ?? '') ?>"
                        autocomplete="email" autofocus>
                </div>
                <?php if (!empty($errors['email'])): ?>
                <div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn1">
                <span class="btn-text"><i class="fa-solid fa-paper-plane"></i> OTP পাঠাও</span>
            </button>

            <div class="auth-divider"><span>অথবা</span></div>
            <a href="login.php" class="btn-secondary-outline">
                <i class="fa-solid fa-arrow-left"></i> Login-এ ফিরে যাও
            </a>
        </form>

        <?php else: ?>
        <!-- ===== STEP 2: OTP + NEW PASSWORD ===== -->
        <div class="auth-header">
            <h1 class="auth-welcome">✅ OTP Verify করো</h1>
            <p class="auth-subtext">নতুন password সেট করো।</p>
        </div>

        <?php if (!empty($maskedEmail)): ?>
        <div class="email-badge">
            <i class="fa-solid fa-envelope" style="color:var(--primary)"></i>
            <?= h($maskedEmail) ?>-এ OTP পাঠানো হয়েছে
        </div>
        <?php endif; ?>

        <?= get_flash() ?>

        <?php if (!empty($errors['otp'])): ?>
        <div class="auth-alert danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= h($errors['otp']) ?></span></div>
        <?php endif; ?>

        <form method="POST" action="" novalidate id="step2Form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">

            <!-- OTP inputs -->
            <div class="field-group">
                <label class="field-label"><span><?= OTP_LENGTH ?>-সংখ্যার OTP <span style="color:#EF5350">*</span></span></label>
                <div class="otp-row">
                    <?php for ($i = 1; $i <= OTP_LENGTH; $i++): ?>
                    <input type="text" name="otp_<?= $i ?>" id="otp_<?= $i ?>"
                        class="otp-digit <?= !empty($errors['otp']) ? 'is-error' : '' ?>"
                        maxlength="1" pattern="[0-9]" inputmode="numeric"
                        autocomplete="one-time-code">
                    <?php endfor; ?>
                </div>
                <p class="countdown" id="countdownText">
                    OTP মেয়াদ: <span id="timer"><?= OTP_EXPIRE_MINS * 60 ?></span> সেকেন্ড বাকি
                </p>
            </div>

            <!-- New Password -->
            <div class="field-group">
                <label class="field-label"><span>নতুন Password <span style="color:#EF5350">*</span></span></label>
                <div class="field-wrap <?= isset($errors['new_password']) ? 'is-error' : '' ?>">
                    <div class="field-icon"><i class="fa-solid fa-lock"></i></div>
                    <input type="password" name="new_password" id="newPass" class="field-input"
                        placeholder="কমপক্ষে ৮ character" autocomplete="new-password">
                    <button type="button" class="field-action" onclick="togglePass('newPass', this)">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
                <?php if (!empty($errors['new_password'])): ?>
                <div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['new_password']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Confirm Password -->
            <div class="field-group">
                <label class="field-label"><span>Password নিশ্চিত করো <span style="color:#EF5350">*</span></span></label>
                <div class="field-wrap <?= isset($errors['confirm_password']) ? 'is-error' : '' ?>">
                    <div class="field-icon"><i class="fa-solid fa-lock-open"></i></div>
                    <input type="password" name="confirm_password" id="confirmPass" class="field-input"
                        placeholder="আবার password দাও" autocomplete="new-password">
                    <button type="button" class="field-action" onclick="togglePass('confirmPass', this)">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
                <?php if (!empty($errors['confirm_password'])): ?>
                <div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['confirm_password']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn2">
                <span class="btn-text"><i class="fa-solid fa-rotate"></i> Password পরিবর্তন করো</span>
            </button>
        </form>

        <div class="auth-divider"><span>অথবা</span></div>
        <div style="display:flex;gap:10px;">
            <a href="?resend=1" class="btn-secondary-outline" id="resendBtn" style="flex:1">
                <i class="fa-solid fa-rotate-right"></i> নতুন OTP
            </a>
            <a href="?back=1" class="btn-secondary-outline" style="flex:1">
                <i class="fa-solid fa-arrow-left"></i> পিছনে
            </a>
        </div>

        <?php endif; ?>

    </div><!-- end right panel -->
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Toggle password visibility
function togglePass(id, btn) {
    const inp = document.getElementById(id);
    const ico = btn.querySelector('i');
    if (inp.type === 'password') {
        inp.type = 'text';
        ico.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        inp.type = 'password';
        ico.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

// OTP input auto-advance
const otpInputs = document.querySelectorAll('.otp-digit');
otpInputs.forEach((inp, idx) => {
    inp.addEventListener('input', e => {
        const val = e.target.value.replace(/\D/g, '');
        e.target.value = val.slice(-1);
        if (val && idx < otpInputs.length - 1) otpInputs[idx + 1].focus();
    });
    inp.addEventListener('keydown', e => {
        if (e.key === 'Backspace' && !e.target.value && idx > 0) {
            otpInputs[idx - 1].focus();
        }
    });
    inp.addEventListener('paste', e => {
        e.preventDefault();
        const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
        [...pasted.slice(0, otpInputs.length)].forEach((ch, i) => {
            if (otpInputs[i]) otpInputs[i].value = ch;
        });
        const last = Math.min(pasted.length, otpInputs.length) - 1;
        if (otpInputs[last]) otpInputs[last].focus();
    });
});
if (otpInputs.length) otpInputs[0].focus();

// Countdown timer (step 2 only)
const timerEl = document.getElementById('timer');
const resendBtn = document.getElementById('resendBtn');
if (timerEl && resendBtn) {
    resendBtn.style.pointerEvents = 'none';
    resendBtn.style.opacity = '0.4';
    let seconds = <?= OTP_EXPIRE_MINS * 60 ?>;
    const interval = setInterval(() => {
        seconds--;
        timerEl.textContent = seconds;
        if (seconds <= 0) {
            clearInterval(interval);
            document.getElementById('countdownText').innerHTML = '<span style="color:#EF5350;font-weight:600;">OTP মেয়াদ শেষ।</span> নতুন OTP নাও।';
            resendBtn.style.pointerEvents = 'auto';
            resendBtn.style.opacity = '1';
        }
    }, 1000);
}

// Loading state on submit
['step1Form', 'step2Form'].forEach(id => {
    const form = document.getElementById(id);
    if (form) {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('.btn-submit');
            if (btn) btn.classList.add('loading');
        });
    }
});
</script>
</body>
</html>