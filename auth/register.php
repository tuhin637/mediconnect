<?php
// ============================================================
//  MediConnect BD — User Registration (Redesigned)
//  File : auth/register.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

if (is_logged_in()) {
    redirect('/app/views/' . $_SESSION['user_role'] . '/dashboard.php');
}

$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $name     = trim($_POST['name']     ?? '');
        $email    = strtolower(trim($_POST['email']    ?? ''));
        $phone    = trim($_POST['phone']    ?? '');
        $role     = $_POST['role']          ?? 'patient';
        $password = $_POST['password']      ?? '';
        $confirm  = $_POST['confirm_pass']  ?? '';
        $old      = compact('name','email','phone','role');

        if (empty($name) || strlen($name) < 3)       $errors['name']     = 'নাম কমপক্ষে ৩ অক্ষর হতে হবে।';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email']  = 'সঠিক email address দাও।';
        if (!preg_match('/^01[3-9]\d{8}$/', $phone))   $errors['phone']  = 'সঠিক বাংলাদেশি ফোন নম্বর দাও (01XXXXXXXXX)।';
        if (!in_array($role, ['patient','doctor','admin'])) $errors['role'] = 'সঠিক role বেছে নাও।';
        if (strlen($password) < 8)                      $errors['password']= 'Password কমপক্ষে ৮ অক্ষর হতে হবে।';
        elseif ($password !== $confirm)                 $errors['confirm'] = 'Password দুটো মিলছে না।';

        if (empty($errors)) {
            if (db_exists("SELECT id FROM users WHERE email = ?", [$email])) $errors['email'] = 'এই email দিয়ে আগেই account আছে।';
            if (db_exists("SELECT id FROM users WHERE phone = ?", [$phone])) $errors['phone'] = 'এই phone number দিয়ে আগেই account আছে।';
        }

        if (empty($errors)) {
            $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            $otp    = generate_otp();
            $otp_exp = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));
            $userId = db_insert("INSERT INTO users (name, email, phone, password, role, otp, otp_expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)", [$name, $email, $phone, $hashed, $role, $otp, $otp_exp]);
            if ($role === 'doctor') { db_run("INSERT INTO doctors (user_id, speciality, qualification, bmdc_reg_number, consultation_fee) VALUES (?, '', '', '', 0)", [$userId]); }
            if ($role === 'patient') { db_run("INSERT INTO patient_records (patient_id) VALUES (?)", [$userId]); }
            if ($role === 'admin') { db_run("UPDATE users SET is_verified = 1 WHERE id = ?", [$userId]); set_flash(FLASH_SUCCESS, '✅ Admin account তৈরি হয়েছে! এখন Login করুন।'); redirect('/auth/login.php'); }
            $_SESSION['otp_user_id'] = $userId; $_SESSION['otp_purpose'] = 'registration';
            if (APP_DEBUG) { set_flash(FLASH_INFO, "OTP (debug mode): <strong>$otp</strong>"); }
            else { set_flash(FLASH_SUCCESS, "OTP পাঠানো হয়েছে $phone নম্বরে।"); }
            redirect('/auth/verify-otp.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root{--primary:#1565C0;--primary-lt:#1976D2;--primary-dk:#0D47A1;--accent:#00BCD4;--success:#2E7D32;--danger:#C62828;--text-dark:#0D1B2A;--text-mid:#334E68;--text-muted:#627D98;--border:#E2ECF8;--bg-soft:#F0F7FF;--white:#FFFFFF;--radius:16px;--radius-sm:10px;--shadow:0 20px 60px rgba(13,71,161,.14);--tr:.3s cubic-bezier(.4,0,.2,1);}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{min-height:100%;}
body{font-family:'Hind Siliguri','Plus Jakarta Sans',sans-serif;min-height:100vh;background:#E8F1FB;display:flex;align-items:center;justify-content:center;padding:20px;position:relative;overflow-x:hidden;}
.bg-shapes{position:fixed;inset:0;overflow:hidden;pointer-events:none;z-index:0;}
.bg-shape{position:absolute;border-radius:50%;filter:blur(70px);opacity:.22;animation:drift 12s ease-in-out infinite alternate;}
.s1{width:500px;height:500px;background:#1565C0;top:-150px;right:-100px;}
.s2{width:350px;height:350px;background:#00BCD4;bottom:-100px;left:-80px;animation-delay:-4s;}
.s3{width:200px;height:200px;background:#7C3AED;top:40%;left:55%;animation-delay:-8s;}
@keyframes drift{from{transform:translate(0,0) scale(1);}to{transform:translate(30px,20px) scale(1.08);}}
.auth-outer{position:relative;z-index:1;width:100%;max-width:1020px;display:grid;grid-template-columns:5fr 7fr;background:var(--white);border-radius:28px;box-shadow:var(--shadow);overflow:hidden;animation:slide-up .55s cubic-bezier(.4,0,.2,1) both;}
@keyframes slide-up{from{opacity:0;transform:translateY(40px);}to{opacity:1;transform:translateY(0);}}
/* LEFT PANEL */
.auth-panel-left{background:linear-gradient(160deg,var(--primary-dk) 0%,#1565C0 55%,#1976D2 100%);padding:44px 36px;display:flex;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden;color:white;}
.auth-panel-left::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");}
.panel-blob{position:absolute;border-radius:50%;opacity:.1;background:white;}
.pb1{width:260px;height:260px;top:-80px;right:-80px;}
.pb2{width:160px;height:160px;bottom:-40px;left:-40px;}
.panel-brand{display:flex;align-items:center;gap:12px;position:relative;z-index:1;}
.panel-brand-icon{width:44px;height:44px;border-radius:13px;background:rgba(255,255,255,.2);backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center;font-size:1rem;}
.panel-brand-name{font-size:1.2rem;font-weight:800;font-family:'Plus Jakarta Sans',sans-serif;}
.panel-content{position:relative;z-index:1;flex:1;display:flex;flex-direction:column;justify-content:center;padding:32px 0;}
.panel-title{font-size:1.75rem;font-weight:800;line-height:1.3;margin-bottom:10px;font-family:'Plus Jakarta Sans',sans-serif;}
.panel-sub{font-size:.87rem;opacity:.8;line-height:1.7;margin-bottom:26px;}
.panel-steps{display:flex;flex-direction:column;gap:10px;}
.panel-step{display:flex;align-items:center;gap:12px;}
.step-num{width:28px;height:28px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:.78rem;font-weight:700;flex-shrink:0;}
.step-text{font-size:.86rem;font-weight:500;}
.step-connector{width:1px;height:16px;background:rgba(255,255,255,.2);margin-left:13px;}
.panel-footer{position:relative;z-index:1;}
.trust-badges{display:flex;flex-direction:column;gap:8px;}
.trust-badge{display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.1);border-radius:10px;padding:9px 12px;font-size:.82rem;backdrop-filter:blur(10px);}
.trust-badge i{font-size:.85rem;opacity:.9;}
/* RIGHT PANEL */
.auth-panel-right{padding:36px 40px;display:flex;flex-direction:column;overflow-y:auto;}
.auth-header{margin-bottom:22px;}
.auth-welcome{font-size:1.7rem;font-weight:800;color:var(--text-dark);margin-bottom:5px;font-family:'Plus Jakarta Sans',sans-serif;}
.auth-subtext{font-size:.88rem;color:var(--text-muted);}
.auth-subtext a{color:var(--primary);font-weight:600;text-decoration:none;transition:var(--tr);}
.auth-subtext a:hover{color:var(--primary-dk);text-decoration:underline;}
/* ROLE SELECTOR */
.role-selector{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:20px;}
.role-option{display:none;}
.role-label{display:flex;flex-direction:column;align-items:center;gap:6px;padding:12px 8px;border:2px solid var(--border);border-radius:12px;cursor:pointer;transition:var(--tr);background:var(--bg-soft);text-align:center;}
.role-label .role-icon{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1rem;transition:var(--tr);}
.role-label .role-name{font-size:.8rem;font-weight:600;color:var(--text-mid);}
.role-label .role-desc{font-size:.7rem;color:var(--text-muted);line-height:1.3;}
.role-option:checked + .role-label{border-color:var(--primary);background:rgba(21,101,192,.06);}
.role-option:checked + .role-label .role-name{color:var(--primary);}
#role_patient:checked + .role-label .role-icon{background:#EBF5FB;color:var(--primary);}
#role_doctor:checked + .role-label .role-icon{background:#E8F5E9;color:#2E7D32;}
#role_admin:checked + .role-label .role-icon{background:#FEF2F2;color:#C62828;}
.role-label:hover{border-color:rgba(21,101,192,.3);transform:translateY(-2px);}
/* FORM GRID */
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
/* FIELDS */
.field-group{margin-bottom:14px;}
.field-label{display:flex;justify-content:space-between;align-items:center;font-size:.81rem;font-weight:600;color:var(--text-mid);margin-bottom:6px;}
.field-wrap{position:relative;display:flex;align-items:center;border:2px solid var(--border);border-radius:var(--radius-sm);overflow:hidden;transition:var(--tr);background:var(--bg-soft);}
.field-wrap:focus-within{border-color:var(--primary);background:var(--white);box-shadow:0 0 0 3px rgba(21,101,192,.08);}
.field-wrap.is-error{border-color:#EF5350;background:#fff5f5;}
.field-wrap.is-success{border-color:#4CAF50;background:#F1F8F2;}
.field-icon{width:40px;display:flex;align-items:center;justify-content:center;color:var(--text-muted);font-size:.85rem;flex-shrink:0;transition:var(--tr);}
.field-wrap:focus-within .field-icon{color:var(--primary);}
.field-input{flex:1;border:none;outline:none;background:transparent;padding:11px 4px;font-size:.88rem;color:var(--text-dark);font-family:'Hind Siliguri','Plus Jakarta Sans',sans-serif;}
.field-input::placeholder{color:var(--text-muted);font-size:.84rem;}
.field-action{width:40px;display:flex;align-items:center;justify-content:center;background:none;border:none;cursor:pointer;color:var(--text-muted);transition:var(--tr);flex-shrink:0;}
.field-action:hover{color:var(--primary);}
.field-error{font-size:.74rem;color:#EF5350;margin-top:4px;display:flex;align-items:center;gap:3px;}
/* STRENGTH BAR */
.strength-wrap{margin-top:6px;}
.strength-bar{height:4px;border-radius:2px;background:#E8ECF0;overflow:hidden;margin-bottom:4px;}
.strength-fill{height:100%;border-radius:2px;transition:width .4s ease,background .4s ease;width:0;}
.strength-text{font-size:.72rem;color:var(--text-muted);}
/* SUBMIT */
.btn-submit{width:100%;padding:13px;border:none;border-radius:var(--radius-sm);background:linear-gradient(135deg,var(--primary-dk),var(--primary-lt));color:white;font-size:.95rem;font-weight:700;font-family:'Plus Jakarta Sans','Hind Siliguri',sans-serif;cursor:pointer;transition:var(--tr);display:flex;align-items:center;justify-content:center;gap:10px;box-shadow:0 6px 20px rgba(13,71,161,.3);position:relative;overflow:hidden;margin-top:6px;}
.btn-submit:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(13,71,161,.4);}
.btn-submit.loading .btn-text{opacity:0;}
.btn-submit.loading::after{content:'';position:absolute;width:20px;height:20px;border:2.5px solid rgba(255,255,255,.4);border-top-color:white;border-radius:50%;animation:spin .7s linear infinite;}
@keyframes spin{to{transform:rotate(360deg);}}
/* ALERT */
.auth-alert{border-radius:var(--radius-sm);padding:10px 14px;margin-bottom:16px;display:flex;align-items:flex-start;gap:9px;font-size:.84rem;animation:fade-in .3s ease;}
@keyframes fade-in{from{opacity:0;transform:translateY(-6px);}to{opacity:1;transform:translateY(0);}}
.auth-alert.danger{background:#FEF2F2;border:1.5px solid #FECACA;color:#991B1B;}
/* RESPONSIVE */
@media(max-width:900px){.auth-outer{grid-template-columns:1fr;}.auth-panel-left{display:none;}.auth-panel-right{padding:28px 24px;}.mobile-top-bar{display:block!important;}.form-row{grid-template-columns:1fr;}.role-selector{grid-template-columns:1fr 1fr 1fr;}}
@media(max-width:500px){.auth-panel-right{padding:22px 16px;}.role-label{padding:10px 6px;}.role-label .role-icon{width:32px;height:32px;}.role-name{font-size:.75rem;}.role-desc{display:none;}}
.mobile-top-bar{display:none;height:5px;background:linear-gradient(90deg,var(--primary),var(--accent));border-radius:4px;margin-bottom:20px;}
/* match indicator */
.match-ok{color:#4CAF50;font-size:.74rem;margin-top:4px;display:none;}
</style>
</head>
<body>
<div class="bg-shapes">
    <div class="bg-shape s1"></div>
    <div class="bg-shape s2"></div>
    <div class="bg-shape s3"></div>
</div>
<div class="auth-outer">
    <!-- LEFT -->
    <div class="auth-panel-left">
        <div class="panel-blob pb1"></div>
        <div class="panel-blob pb2"></div>
        <div class="panel-brand">
            <div class="panel-brand-icon"><i class="fa-solid fa-stethoscope"></i></div>
            <div class="panel-brand-name"><?= APP_NAME ?></div>
        </div>
        <div class="panel-content">
            <h2 class="panel-title">সহজেই<br>শুরু করুন</h2>
            <p class="panel-sub">মাত্র ২ মিনিটে account খুলুন এবং বিশেষজ্ঞ ডাক্তারের পরামর্শ নিন।</p>
            <div class="panel-steps">
                <div class="panel-step">
                    <div class="step-num">১</div>
                    <div class="step-text">তথ্য দিয়ে Register করুন</div>
                </div>
                <div class="step-connector"></div>
                <div class="panel-step">
                    <div class="step-num">২</div>
                    <div class="step-text">OTP দিয়ে verify করুন</div>
                </div>
                <div class="step-connector"></div>
                <div class="panel-step">
                    <div class="step-num">৩</div>
                    <div class="step-text">ডাক্তার খুঁজে appointment নিন</div>
                </div>
                <div class="step-connector"></div>
                <div class="panel-step">
                    <div class="step-num">৪</div>
                    <div class="step-text">Video call-এ consultation নিন</div>
                </div>
            </div>
        </div>
        <div class="panel-footer">
            <div class="trust-badges">
                <div class="trust-badge"><i class="fa-solid fa-shield-halved"></i> ১০০% Secure & Private</div>
                <div class="trust-badge"><i class="fa-solid fa-certificate"></i> BMDC Certified Doctors</div>
                <div class="trust-badge"><i class="fa-solid fa-star"></i> ৪.৯/৫ রেটিং</div>
            </div>
        </div>
    </div>
    <!-- RIGHT -->
    <div class="auth-panel-right">
        <div class="mobile-top-bar"></div>
        <div class="auth-header">
            <h1 class="auth-welcome">নতুন Account করুন ✨</h1>
            <p class="auth-subtext">ইতিমধ্যে account আছে? <a href="login.php">Login করুন</a></p>
        </div>
        <?php if (!empty($errors[0])): ?>
        <div class="auth-alert danger"><i class="fa-solid fa-circle-exclamation"></i><span><?= h($errors[0]) ?></span></div>
        <?php endif; ?>
        <?= get_flash() ?>
        <form method="POST" action="" novalidate id="registerForm">
            <?= csrf_field() ?>
            <!-- ROLE SELECTOR -->
            <div class="role-selector">
                <div>
                    <input type="radio" class="role-option" name="role" id="role_patient" value="patient" <?= ($old['role'] ?? 'patient') === 'patient' ? 'checked' : '' ?>>
                    <label class="role-label" for="role_patient">
                        <div class="role-icon" style="background:#EBF5FB;color:#1565C0;"><i class="fa-solid fa-user"></i></div>
                        <div class="role-name">Patient</div>
                        <div class="role-desc">সেবা নিন</div>
                    </label>
                </div>
                <div>
                    <input type="radio" class="role-option" name="role" id="role_doctor" value="doctor" <?= ($old['role'] ?? '') === 'doctor' ? 'checked' : '' ?>>
                    <label class="role-label" for="role_doctor">
                        <div class="role-icon" style="background:#E8F5E9;color:#2E7D32;"><i class="fa-solid fa-user-doctor"></i></div>
                        <div class="role-name">Doctor</div>
                        <div class="role-desc">সেবা দিন</div>
                    </label>
                </div>
                <div>
                    <input type="radio" class="role-option" name="role" id="role_admin" value="admin" <?= ($old['role'] ?? '') === 'admin' ? 'checked' : '' ?>>
                    <label class="role-label" for="role_admin">
                        <div class="role-icon" style="background:#FEF2F2;color:#C62828;"><i class="fa-solid fa-shield-halved"></i></div>
                        <div class="role-name">Admin</div>
                        <div class="role-desc">পরিচালনা</div>
                    </label>
                </div>
            </div>
            <!-- NAME + PHONE -->
            <div class="form-row">
                <div class="field-group">
                    <label class="field-label"><span>পূর্ণ নাম <span style="color:#EF5350">*</span></span></label>
                    <div class="field-wrap <?= isset($errors['name']) ? 'is-error' : '' ?>">
                        <div class="field-icon"><i class="fa-solid fa-user"></i></div>
                        <input type="text" name="name" class="field-input" placeholder="আপনার পুরো নাম" value="<?= h($old['name'] ?? '') ?>">
                    </div>
                    <?php if (!empty($errors['name'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['name']) ?></div><?php endif; ?>
                </div>
                <div class="field-group">
                    <label class="field-label"><span>ফোন নম্বর <span style="color:#EF5350">*</span></span></label>
                    <div class="field-wrap <?= isset($errors['phone']) ? 'is-error' : '' ?>">
                        <div class="field-icon"><i class="fa-solid fa-phone"></i></div>
                        <input type="tel" name="phone" class="field-input" placeholder="01XXXXXXXXX" value="<?= h($old['phone'] ?? '') ?>" maxlength="11">
                    </div>
                    <?php if (!empty($errors['phone'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['phone']) ?></div><?php endif; ?>
                </div>
            </div>
            <!-- EMAIL -->
            <div class="field-group">
                <label class="field-label"><span>Email Address <span style="color:#EF5350">*</span></span></label>
                <div class="field-wrap <?= isset($errors['email']) ? 'is-error' : '' ?>">
                    <div class="field-icon"><i class="fa-solid fa-envelope"></i></div>
                    <input type="email" name="email" class="field-input" placeholder="example@email.com" value="<?= h($old['email'] ?? '') ?>">
                </div>
                <?php if (!empty($errors['email'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['email']) ?></div><?php endif; ?>
            </div>
            <!-- PASSWORD + CONFIRM -->
            <div class="form-row">
                <div class="field-group">
                    <label class="field-label"><span>Password <span style="color:#EF5350">*</span></span></label>
                    <div class="field-wrap <?= isset($errors['password']) ? 'is-error' : '' ?>">
                        <div class="field-icon"><i class="fa-solid fa-lock"></i></div>
                        <input type="password" name="password" id="password" class="field-input" placeholder="কমপক্ষে ৮ অক্ষর">
                        <button type="button" class="field-action toggle-pass" data-target="password"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="strength-wrap">
                        <div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
                        <div class="strength-text" id="strengthText"></div>
                    </div>
                    <?php if (!empty($errors['password'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['password']) ?></div><?php endif; ?>
                </div>
                <div class="field-group">
                    <label class="field-label"><span>নিশ্চিত করুন <span style="color:#EF5350">*</span></span></label>
                    <div class="field-wrap <?= isset($errors['confirm']) ? 'is-error' : '' ?>" id="confirmWrap">
                        <div class="field-icon"><i class="fa-solid fa-lock-open" id="confirmIcon"></i></div>
                        <input type="password" name="confirm_pass" id="confirm_pass" class="field-input" placeholder="একই password আবার">
                        <button type="button" class="field-action toggle-pass" data-target="confirm_pass"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="match-ok" id="matchOk"><i class="fa-solid fa-check-circle"></i> Password মিলে গেছে!</div>
                    <?php if (!empty($errors['confirm'])): ?><div class="field-error"><i class="fa-solid fa-circle-exclamation" style="font-size:.7rem"></i><?= h($errors['confirm']) ?></div><?php endif; ?>
                </div>
            </div>
            <button type="submit" class="btn-submit" id="submitBtn">
                <span class="btn-text"><i class="fa-solid fa-user-plus"></i> Register করুন</span>
            </button>
        </form>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Toggle passwords
document.querySelectorAll('.toggle-pass').forEach(btn=>{
    btn.addEventListener('click',function(){
        const inp=document.getElementById(this.dataset.target),ico=this.querySelector('i');
        if(inp.type==='password'){inp.type='text';ico.classList.replace('fa-eye','fa-eye-slash');}
        else{inp.type='password';ico.classList.replace('fa-eye-slash','fa-eye');}
    });
});
// Password strength
document.getElementById('password').addEventListener('input',function(){
    const v=this.value,fill=document.getElementById('strengthFill'),txt=document.getElementById('strengthText');
    let s=0;
    if(v.length>=8)s++;
    if(/[A-Z]/.test(v))s++;
    if(/[0-9]/.test(v))s++;
    if(/[^A-Za-z0-9]/.test(v))s++;
    const map=['','#EF5350','#FF9800','#00BCD4','#4CAF50'];
    const lbl=['','দুর্বল','মাঝারি','ভালো','শক্তিশালী ✓'];
    fill.style.width=(s*25)+'%';
    fill.style.background=map[s]||'';
    txt.textContent=v.length>0?lbl[s]:'';
    txt.style.color=map[s]||'';
    checkMatch();
});
// Password match
function checkMatch(){
    const p=document.getElementById('password').value,c=document.getElementById('confirm_pass').value;
    const wrap=document.getElementById('confirmWrap'),ok=document.getElementById('matchOk'),ico=document.getElementById('confirmIcon');
    if(c.length===0){wrap.classList.remove('is-error','is-success');ok.style.display='none';return;}
    if(p===c){wrap.classList.remove('is-error');wrap.classList.add('is-success');ok.style.display='flex';ico.className='fa-solid fa-lock text-success';}
    else{wrap.classList.remove('is-success');wrap.classList.add('is-error');ok.style.display='none';ico.className='fa-solid fa-lock text-danger';}
}
document.getElementById('confirm_pass').addEventListener('input',checkMatch);
// Submit loading
document.getElementById('registerForm').addEventListener('submit',function(){
    document.getElementById('submitBtn').classList.add('loading');
});
// Role label color update
document.querySelectorAll('.role-option').forEach(r=>{
    r.addEventListener('change',function(){
        document.querySelectorAll('.role-label').forEach(l=>l.style.transform='');
    });
});
</script>
</body>
</html>