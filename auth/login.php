<?php
// ============================================================
//  MediConnect BD — User Login (Redesigned)
//  File : auth/login.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

if (is_logged_in()) {
    $role = $_SESSION['user_role'] ?? '';
    $validRoles = ['doctor', 'patient', 'admin'];
    if (in_array($role, $validRoles)) {
        redirect('/app/views/' . $role . '/dashboard.php');
    }
    // Invalid role হলে redirect করব না — loop ঠেকাতে
}

$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $email    = strtolower(trim($_POST['email']    ?? ''));
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember_me']);
        $old      = ['email' => $email];

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL))
            $errors['email'] = 'সঠিক email address দাও।';
        if (empty($password))
            $errors['password'] = 'Password দাও।';

        if (empty($errors)) {
            $lockout_key  = 'login_attempts_' . md5($email);
            $attempts     = $_SESSION[$lockout_key]['count']   ?? 0;
            $last_attempt = $_SESSION[$lockout_key]['time']    ?? 0;

            if ($attempts >= MAX_LOGIN_ATTEMPTS && (time() - $last_attempt) < (LOCKOUT_MINS * 60)) {
                $wait = ceil((LOCKOUT_MINS * 60 - (time() - $last_attempt)) / 60);
                $errors[] = "অনেক বার ভুল হয়েছে। {$wait} মিনিট পর আবার চেষ্টা করো।";
            } else {
                if ((time() - $last_attempt) >= (LOCKOUT_MINS * 60)) { unset($_SESSION[$lockout_key]); $attempts = 0; }
                $user = db_row("SELECT id, name, email, phone, password, role, is_verified, is_active, avatar FROM users WHERE email = ?", [$email]);
                if (!$user || !password_verify($password, $user['password'])) {
                    $_SESSION[$lockout_key] = ['count' => $attempts + 1, 'time' => time()];
                    $remaining = MAX_LOGIN_ATTEMPTS - ($attempts + 1);
                    $errors['auth'] = $remaining > 0 ? "Email বা Password ভুল। আরও {$remaining} বার সুযোগ আছে।" : 'অনেক বার ভুল হয়েছে। ' . LOCKOUT_MINS . ' মিনিট পর চেষ্টা করো।';
                } elseif (!$user['is_active']) {
                    $errors['auth'] = 'তোমার account টি নিষ্ক্রিয় করা হয়েছে।';
                } elseif (!$user['is_verified']) {
                    $_SESSION['otp_user_id'] = $user['id']; $_SESSION['otp_purpose'] = 'registration';
                    set_flash(FLASH_WARNING, 'Account verify করা হয়নি।'); redirect('/auth/verify-otp.php');
                } else {
                    unset($_SESSION[$lockout_key]);
                    // Session data আগে set করো, তারপর regenerate (XAMPP Windows fix)
                    $_SESSION['user_id']    = $user['id'];
                    $_SESSION['user_name']  = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role']  = $user['role'];
                    $_SESSION['user_avatar']= $user['avatar'] ?? 'default-avatar.png';
                    // Session ঠিকমতো disk-এ লিখে তারপর redirect করো (XAMPP fix)
                    session_regenerate_id(false);
                    db_run("UPDATE users SET last_login = NOW() WHERE id = ?", [$user['id']]);
                    if ($remember) { $token=generate_token(64); db_run("UPDATE users SET remember_token = ? WHERE id = ?", [$token,$user['id']]); setcookie('remember_token',$token,time()+(REMEMBER_ME_DAYS*86400),'/','',false,true); }
                    set_flash(FLASH_SUCCESS, 'স্বাগতম, ' . $user['name'] . '! 👋');
                    $dashPath = '/app/views/' . $user['role'] . '/dashboard.php';
                    session_write_close(); // session disk-এ save করো redirect-এর আগে
                    header('Location: ' . APP_URL . $dashPath);
                    exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= APP_NAME ?></title>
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
.panel-title{font-size:1.9rem;font-weight:800;line-height:1.3;margin-bottom:12px;font-family:'Plus Jakarta Sans',sans-serif;}
.panel-sub{font-size:.9rem;opacity:.8;line-height:1.7;margin-bottom:28px;}
.panel-features{display:flex;flex-direction:column;gap:12px;}
.panel-feat{display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.1);border-radius:12px;padding:11px 14px;backdrop-filter:blur(10px);transition:var(--tr);}
.panel-feat:hover{background:rgba(255,255,255,.18);transform:translateX(4px);}
.panel-feat-icon{width:34px;height:34px;border-radius:9px;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:.85rem;flex-shrink:0;}
.panel-feat-text{font-size:.86rem;font-weight:500;}
.panel-footer{position:relative;z-index:1;}
.panel-stats{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;}
.panel-stat{background:rgba(255,255,255,.12);border-radius:10px;padding:11px;text-align:center;backdrop-filter:blur(10px);}
.panel-stat-num{font-size:1.3rem;font-weight:800;font-family:'Plus Jakarta Sans',sans-serif;}
.panel-stat-lbl{font-size:.7rem;opacity:.75;margin-top:2px;}
/* RIGHT PANEL */
.auth-panel-right{padding:48px 42px;display:flex;flex-direction:column;justify-content:center;}
.auth-header{margin-bottom:28px;}
.auth-welcome{font-size:1.85rem;font-weight:800;color:var(--text-dark);margin-bottom:6px;font-family:'Plus Jakarta Sans',sans-serif;}
.auth-subtext{font-size:.9rem;color:var(--text-muted);}
.auth-subtext a{color:var(--primary);font-weight:600;text-decoration:none;transition:var(--tr);}
.auth-subtext a:hover{color:var(--primary-dk);text-decoration:underline;}
/* FIELDS */
.field-group{margin-bottom:18px;}
.field-label{display:flex;justify-content:space-between;align-items:center;font-size:.83rem;font-weight:600;color:var(--text-mid);margin-bottom:7px;}
.field-label .forgot-link{font-size:.78rem;color:var(--primary);font-weight:600;text-decoration:none;transition:var(--tr);}
.field-label .forgot-link:hover{color:var(--primary-dk);}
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
/* REMEMBER */
.remember-row{display:flex;align-items:center;margin-bottom:22px;}
.custom-check{width:17px;height:17px;border-radius:5px;border:2px solid var(--border);appearance:none;cursor:pointer;transition:var(--tr);flex-shrink:0;position:relative;background:var(--bg-soft);}
.custom-check:checked{background:var(--primary);border-color:var(--primary);}
.custom-check:checked::after{content:'';position:absolute;top:2px;left:4px;width:5px;height:8px;border:2px solid white;border-top:none;border-left:none;transform:rotate(45deg);}
.check-label{font-size:.85rem;color:var(--text-mid);margin-left:8px;cursor:pointer;}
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
/* RESPONSIVE */
@media(max-width:768px){
    body{padding:12px;}
    .auth-outer{grid-template-columns:1fr;}
    .auth-panel-left{display:none;}
    .auth-panel-right{padding:32px 24px;}
    .auth-welcome{font-size:1.6rem;}
    .mobile-top-bar{display:block!important;}
}
@media(max-width:400px){.auth-panel-right{padding:24px 18px;}}
.mobile-top-bar{display:none;height:5px;background:linear-gradient(90deg,var(--primary),var(--accent));border-radius:4px;margin-bottom:24px;}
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
            <h2 class="panel-title">ঘরে বসেই<br>সেরা সেবা নিন</h2>
            <p class="panel-sub">বাংলাদেশের সেরা Telemedicine Platform। Video call-এ ডাক্তার দেখুন, prescription পান।</p>
            <div class="panel-features">
                <div class="panel-feat"><div class="panel-feat-icon"><i class="fa-solid fa-video"></i></div><div class="panel-feat-text">HD Video Consultation</div></div>
                <div class="panel-feat"><div class="panel-feat-icon"><i class="fa-solid fa-file-prescription"></i></div><div class="panel-feat-text">তাৎক্ষণিক Digital Prescription</div></div>
                <div class="panel-feat"><div class="panel-feat-icon"><i class="fa-solid fa-mobile-alt"></i></div><div class="panel-feat-text">bKash / Nagad Payment</div></div>
                <div class="panel-feat"><div class="panel-feat-icon"><i class="fa-solid fa-shield-halved"></i></div><div class="panel-feat-text">১০০% Verified Doctors</div></div>
            </div>
        </div>
        <div class="panel-footer">
            <div class="panel-stats">
                <div class="panel-stat"><div class="panel-stat-num">6+</div><div class="panel-stat-lbl">ডাক্তার</div></div>
                <div class="panel-stat"><div class="panel-stat-num">24/7</div><div class="panel-stat-lbl">সেবা</div></div>
                <div class="panel-stat"><div class="panel-stat-num">৳৩০০</div><div class="panel-stat-lbl">থেকে শুরু</div></div>
            </div>
        </div>
    </div>
    <!-- RIGHT PANEL -->
    <div class="auth-panel-right">
        <div class="mobile-top-bar"></div>
        <div class="auth-header">
            <h1 class="auth-welcome">আবার স্বাগতম! 👋</h1>
            <p class="auth-subtext">Account নেই? <a href="register.php">Register করুন</a></p>
        </div>
        <?php if (!empty($errors['auth'])): ?>
        <div class="auth-alert danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= h($errors['auth']) ?></span></div>
        <?php endif; ?>
        <?= get_flash() ?>
        <form method="POST" action="" novalidate id="loginForm">
            <?= csrf_field() ?>
            <div class="field-group">
                <label class="field-label"><span>Email Address <span style="color:#EF5350">*</span></span></label>
                <div class="field-wrap <?= isset($errors['email']) ? 'is-error' : '' ?>">
                    <div class="field-icon"><i class="fa-solid fa-envelope"></i></div>
                    <input type="email" name="email" class="field-input" placeholder="example@email.com" value="<?= h($old['email'] ?? '') ?>" autocomplete="email" autofocus>
                </div>
                <?php if (!empty($errors['email'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['email']) ?></div><?php endif; ?>
            </div>
            <div class="field-group">
                <label class="field-label">
                    <span>Password <span style="color:#EF5350">*</span></span>
                    <a href="forgot-password.php" class="forgot-link"><i class="fa-solid fa-key me-1"></i>ভুলে গেছো?</a>
                </label>
                <div class="field-wrap <?= isset($errors['password']) ? 'is-error' : '' ?>">
                    <div class="field-icon"><i class="fa-solid fa-lock"></i></div>
                    <input type="password" name="password" id="password" class="field-input" placeholder="তোমার password" autocomplete="current-password">
                    <button type="button" class="field-action" id="togglePass"><i class="fa-solid fa-eye"></i></button>
                </div>
                <?php if (!empty($errors['password'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['password']) ?></div><?php endif; ?>
            </div>
            <div class="remember-row">
                <input type="checkbox" name="remember_me" id="rememberMe" class="custom-check">
                <label for="rememberMe" class="check-label">আমাকে মনে রাখো</label>
            </div>
            <button type="submit" class="btn-submit" id="submitBtn">
                <span class="btn-text"><i class="fa-solid fa-right-to-bracket"></i> Login করুন</span>
            </button>
            <div class="auth-divider"><span>অথবা</span></div>
            <a href="<?= APP_URL ?>/public/index.php" class="btn-secondary-outline">
                <i class="fa-solid fa-house"></i> Homepage-এ ফিরে যাও
            </a>
        </form>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('togglePass').addEventListener('click',function(){
    const inp=document.getElementById('password'),ico=this.querySelector('i');
    if(inp.type==='password'){inp.type='text';ico.classList.replace('fa-eye','fa-eye-slash');}
    else{inp.type='password';ico.classList.replace('fa-eye-slash','fa-eye');}
});
document.getElementById('loginForm').addEventListener('submit',function(){
    document.getElementById('submitBtn').classList.add('loading');
});
</script>
</body>
</html>