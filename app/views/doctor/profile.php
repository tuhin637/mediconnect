<?php
// ============================================================
//  MediConnect BD — Doctor Profile Edit (Redesigned v2)
//  File : app/views/doctor/profile.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId = (int)$_SESSION['user_id'];

$doctor = db_row(
    "SELECT d.*, u.name, u.email, u.phone, u.avatar, u.gender, u.date_of_birth
     FROM doctors d JOIN users u ON d.user_id = u.id
     WHERE d.user_id = ?",
    [$userId]
);
if (!$doctor) redirect('/auth/login.php');

$doctorId = (int)$doctor['id'];
$errors   = [];

// ── Handle POST ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_profile') {
        $speciality      = trim($_POST['speciality']       ?? '');
        $subSpeciality   = trim($_POST['sub_speciality']   ?? '');
        $qualification   = trim($_POST['qualification']    ?? '');
        $experienceYears = (int)($_POST['experience_years'] ?? 0);
        $hospitalName    = trim($_POST['hospital_name']    ?? '');
        $hospitalAddress = trim($_POST['hospital_address'] ?? '');
        $consultationFee = (float)($_POST['consultation_fee'] ?? 0);
        $chamberFee      = (float)($_POST['chamber_fee']   ?? 0);
        $bio             = trim($_POST['bio']              ?? '');
        $languages       = trim($_POST['languages']        ?? 'Bangla, English');
        $isAvailable     = isset($_POST['is_available']) ? 1 : 0;
        $name            = trim($_POST['name']             ?? '');
        $phone           = trim($_POST['phone']            ?? '');
        $gender          = trim($_POST['gender']           ?? '');

        if (!$speciality)    $errors[] = 'বিশেষজ্ঞতা (Specialization) দিতে হবে।';
        if (!$qualification) $errors[] = 'শিক্ষাগত যোগ্যতা (Qualification) দিতে হবে।';
        if ($consultationFee < 0) $errors[] = 'Consultation fee ঋণাত্মক হতে পারবে না।';

        if (empty($errors)) {
            db_run("UPDATE users SET name = ?, phone = ?, gender = ? WHERE id = ?", [$name, $phone, $gender, $userId]);
            db_run(
                "UPDATE doctors SET speciality=?, sub_speciality=?, qualification=?,
                 experience_years=?, hospital_name=?, hospital_address=?,
                 consultation_fee=?, chamber_fee=?, bio=?, languages=?, is_available=?
                 WHERE id=?",
                [$speciality,$subSpeciality,$qualification,$experienceYears,
                 $hospitalName,$hospitalAddress,$consultationFee,$chamberFee,
                 $bio,$languages,$isAvailable,$doctorId]
            );
            $_SESSION['user_name'] = $name;
            set_flash('success', '✅ প্রোফাইল সফলভাবে সংরক্ষিত হয়েছে!');
            redirect('/app/views/doctor/profile.php');
        }
    }

    if ($action === 'upload_avatar') {
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $file    = $_FILES['avatar'];
            $allowed = ['image/jpeg','image/png','image/webp'];
            $maxSize = 2 * 1024 * 1024;
            if (!in_array($file['type'], $allowed)) {
                $errors[] = 'শুধু JPG, PNG বা WebP ছবি আপলোড করুন।';
            } elseif ($file['size'] > $maxSize) {
                $errors[] = 'ছবির সাইজ সর্বোচ্চ 2MB হতে হবে।';
            } else {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'doctor_' . $userId . '_' . time() . '.' . $ext;
                $dest     = AVATAR_PATH . '/' . $filename;
                if (!is_dir(AVATAR_PATH)) mkdir(AVATAR_PATH, 0755, true);
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    $old = $doctor['avatar'] ?? '';
                    if ($old && $old !== 'default-avatar.png' && file_exists(AVATAR_PATH . '/' . $old)) @unlink(AVATAR_PATH . '/' . $old);
                    db_run("UPDATE users SET avatar = ? WHERE id = ?", [$filename, $userId]);
                    $_SESSION['user_avatar'] = $filename;
                    set_flash('success', '📷 প্রোফাইল ছবি আপডেট হয়েছে!');
                    redirect('/app/views/doctor/profile.php');
                } else {
                    $errors[] = 'ছবি আপলোড করা যায়নি। আবার চেষ্টা করুন।';
                }
            }
        } else {
            $errors[] = 'কোনো ছবি সিলেক্ট করা হয়নি।';
        }
    }
}

$doctor = db_row(
    "SELECT d.*, u.name, u.email, u.phone, u.avatar, u.gender, u.date_of_birth
     FROM doctors d JOIN users u ON d.user_id = u.id
     WHERE d.user_id = ?",
    [$userId]
);
$flash = get_flash();

$specialities = [
    'কার্ডিওলজিস্ট (হৃদরোগ বিশেষজ্ঞ)','নিউরোলজিস্ট (মস্তিষ্ক ও স্নায়ু বিশেষজ্ঞ)',
    'চর্মরোগ বিশেষজ্ঞ','শিশু বিশেষজ্ঞ','গাইনোকোলজিস্ট (মহিলা রোগ বিশেষজ্ঞ)',
    'অর্থোপেডিক্স (হাড় ও জয়েন্ট বিশেষজ্ঞ)','চক্ষু বিশেষজ্ঞ','নাক-কান-গলা বিশেষজ্ঞ',
    'সাধারণ চিকিৎসক','মনোরোগ বিশেষজ্ঞ','ডায়াবেটিস ও হরমোন বিশেষজ্ঞ',
    'কিডনি বিশেষজ্ঞ','ক্যান্সার বিশেষজ্ঞ','দন্ত বিশেষজ্ঞ','ফিজিওথেরাপিস্ট',
    'পুষ্টি বিশেষজ্ঞ','সার্জন','অ্যানেস্থেসিওলজিস্ট','রেডিওলজিস্ট','প্যাথোলজিস্ট',
    'Cardiologist','Neurologist','Dermatologist','Pediatrician','Gynecologist',
    'Orthopedics','Ophthalmologist','ENT Specialist','General Physician','Psychiatrist',
    'Endocrinologist','Nephrologist','Oncologist','Dentist','Physiotherapist',
    'Nutritionist','Surgeon','Anesthesiologist','Radiologist','Pathologist',
];
sort($specialities);

$pageTitle = 'প্রোফাইল সম্পাদনা';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($pageTitle) ?> — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Sora:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
<style>
/* ==============================================
   MediConnect BD — Doctor Profile v2
   Premium Redesign
============================================== */
:root {
    --brand:        #1a56db;
    --brand-dark:   #1341a8;
    --brand-light:  #ebf1fd;
    --brand-glow:   rgba(26,86,219,0.18);
    --teal:         #0d9488;
    --teal-light:   #ccfbf1;
    --emerald:      #059669;
    --emerald-light:#d1fae5;
    --amber:        #d97706;
    --amber-light:  #fef3c7;
    --rose:         #e11d48;
    --rose-light:   #ffe4e6;
    --violet:       #7c3aed;
    --violet-light: #ede9fe;
    --orange:       #ea580c;
    --orange-light: #fff7ed;

    --bg:           #f0f4ff;
    --surface:      #ffffff;
    --surface-2:    #f8faff;
    --border:       #e3e8f4;
    --border-soft:  #eef1f8;

    --text:         #0f1b3d;
    --text-2:       #4a5680;
    --text-3:       #8895b3;

    --shadow-xs:    0 1px 3px rgba(15,27,61,0.06);
    --shadow-sm:    0 2px 10px rgba(15,27,61,0.07);
    --shadow:       0 6px 24px rgba(15,27,61,0.09);
    --shadow-lg:    0 16px 48px rgba(15,27,61,0.13);

    --r:            14px;
    --r-lg:         20px;
    --r-xl:         28px;

    --font-bn:      'Hind Siliguri', sans-serif;
    --font-en:      'Sora', sans-serif;
    --nav-h:        68px;
    --ease:         cubic-bezier(.4,0,.2,1);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

body {
    font-family: var(--font-bn);
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
}

/* ── NAVBAR ── */
.mc-navbar {
    position: sticky; top: 0; z-index: 1040;
    height: var(--nav-h);
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    box-shadow: var(--shadow-xs);
    display: flex; align-items: center;
    padding: 0 28px; gap: 20px;
}
.mc-brand { display: flex; align-items: center; gap: 10px; text-decoration: none; flex-shrink: 0; }
.mc-brand-icon {
    width: 40px; height: 40px;
    background: linear-gradient(135deg, var(--brand), var(--teal));
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    color: white; font-size: 1rem;
    box-shadow: 0 4px 12px var(--brand-glow);
}
.mc-brand-name { font-family: var(--font-en); font-size: 1.1rem; font-weight: 700; color: var(--text); }
.mc-brand-name span { color: var(--brand); }
.mc-nav-links { display: flex; align-items: center; gap: 4px; list-style: none; margin: 0; padding: 0; }
.mc-nav-links a {
    display: flex; align-items: center; gap: 7px;
    padding: 8px 16px; border-radius: 10px; text-decoration: none;
    font-size: .875rem; font-weight: 500; color: var(--text-2);
    transition: all .2s var(--ease);
}
.mc-nav-links a:hover { background: var(--brand-light); color: var(--brand); }
.mc-nav-links a.active { background: var(--brand); color: white; box-shadow: 0 4px 12px var(--brand-glow); }
.mc-nav-spacer { flex: 1; }
.mc-nav-right { display: flex; align-items: center; gap: 10px; }
.mc-icon-btn {
    width: 40px; height: 40px;
    background: var(--surface-2); border: 1px solid var(--border-soft);
    border-radius: 10px; display: flex; align-items: center; justify-content: center;
    color: var(--text-2); font-size: 1rem; cursor: pointer; text-decoration: none;
    transition: all .2s var(--ease); position: relative;
}
.mc-icon-btn:hover { background: var(--brand-light); color: var(--brand); border-color: var(--brand-light); }
.notif-badge {
    position: absolute; top: -3px; right: -3px;
    width: 18px; height: 18px; background: var(--rose); color: white;
    font-size: .6rem; font-weight: 700; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    border: 2px solid var(--surface); font-family: var(--font-en);
}
.mc-user-btn {
    display: flex; align-items: center; gap: 10px;
    padding: 6px 12px 6px 6px;
    background: var(--surface-2); border: 1px solid var(--border-soft);
    border-radius: 12px; cursor: pointer; transition: all .2s var(--ease);
}
.mc-user-btn:hover { border-color: var(--brand-light); background: var(--brand-light); }
.mc-user-btn img { width: 32px; height: 32px; border-radius: 8px; object-fit: cover; }
.mc-user-btn .u-name { font-size: .825rem; font-weight: 600; color: var(--text); }
.mc-user-btn .u-role { font-size: .7rem; color: var(--text-3); }
.dropdown-menu {
    border-radius: var(--r); border: 1px solid var(--border);
    box-shadow: var(--shadow-lg); padding: 8px; font-size: .875rem;
}
.dropdown-item { border-radius: 8px; padding: 8px 12px; color: var(--text-2); }
.dropdown-item:hover { background: var(--brand-light); color: var(--brand); }
.dropdown-divider { border-color: var(--border-soft); }

/* ── PAGE ── */
.mc-page { padding: 28px; max-width: 960px; margin: 0 auto; }

/* ── FLASH ── */
.mc-flash {
    display: flex; align-items: center; gap: 12px;
    padding: 14px 20px; border-radius: var(--r);
    margin-bottom: 20px; font-weight: 600; font-size: .9rem;
    animation: fadeUp .35s var(--ease);
}
.mc-flash.success { background: var(--emerald-light); color: #065f46; border: 1px solid #a7f3d0; }
.mc-flash.error   { background: var(--rose-light);    color: #9f1239; border: 1px solid #fecdd3; }

/* ── HERO HEADER ── */
.profile-hero {
    background: linear-gradient(135deg, #1341a8 0%, #1a56db 40%, #0d9488 100%);
    border-radius: var(--r-xl);
    padding: 32px 36px 28px;
    margin-bottom: 24px;
    position: relative;
    overflow: hidden;
}
.profile-hero::before {
    content: ''; position: absolute;
    top: -60px; right: -60px;
    width: 240px; height: 240px;
    background: rgba(255,255,255,.06); border-radius: 50%;
}
.profile-hero::after {
    content: ''; position: absolute;
    bottom: -80px; left: 50%;
    width: 180px; height: 180px;
    background: rgba(255,255,255,.04); border-radius: 50%;
}
.hero-back {
    display: inline-flex; align-items: center; gap: 6px;
    color: rgba(255,255,255,.75); font-size: .82rem; font-weight: 500;
    text-decoration: none; margin-bottom: 20px;
    transition: color .2s; padding: 6px 14px;
    background: rgba(255,255,255,.1); border-radius: 20px;
    border: 1px solid rgba(255,255,255,.2);
}
.hero-back:hover { color: white; background: rgba(255,255,255,.18); }

.hero-body {
    display: flex; align-items: flex-start; gap: 24px;
    position: relative; z-index: 2; flex-wrap: wrap;
}

/* ── AVATAR ── */
.avatar-zone { position: relative; flex-shrink: 0; }
.avatar-ring {
    width: 96px; height: 96px;
    border-radius: 24px;
    background: rgba(255,255,255,.15);
    border: 3px solid rgba(255,255,255,.35);
    padding: 3px;
    box-shadow: 0 8px 32px rgba(0,0,0,.2);
    cursor: pointer;
    transition: all .25s var(--ease);
    position: relative;
    overflow: hidden;
}
.avatar-ring:hover { border-color: rgba(255,255,255,.7); transform: scale(1.04); }
.avatar-ring img {
    width: 100%; height: 100%;
    border-radius: 20px; object-fit: cover;
}
.avatar-overlay {
    position: absolute; inset: 0;
    background: rgba(15,27,61,.55);
    border-radius: 20px;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 4px; opacity: 0; transition: opacity .25s;
    color: white; font-size: .7rem; font-weight: 600;
}
.avatar-overlay i { font-size: 1.1rem; }
.avatar-ring:hover .avatar-overlay { opacity: 1; }

.avatar-upload-hint {
    margin-top: 8px;
    font-size: .7rem;
    color: rgba(255,255,255,.6);
    text-align: center;
    line-height: 1.3;
}

/* ── HERO INFO ── */
.hero-info { flex: 1; min-width: 200px; }
.hero-name-row {
    display: flex; align-items: center; gap: 10px;
    flex-wrap: wrap; margin-bottom: 6px;
}
.hero-name {
    font-family: var(--font-en);
    font-size: 1.5rem; font-weight: 800;
    color: white; letter-spacing: -0.5px;
}
.verified-pill {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: .75rem; font-weight: 700;
    padding: 4px 12px; border-radius: 20px;
}
.verified-pill.ok  { background: rgba(16,185,129,.2); color: #6ee7b7; border: 1px solid rgba(16,185,129,.35); }
.verified-pill.wait{ background: rgba(251,191,36,.15); color: #fde68a; border: 1px solid rgba(251,191,36,.3); }

.hero-specialty {
    color: rgba(255,255,255,.8);
    font-size: .9rem; margin-bottom: 16px;
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
}
.hero-specialty span { display: flex; align-items: center; gap: 5px; }
.hero-specialty .dot { color: rgba(255,255,255,.4); }

/* ── STAT PILLS ── */
.hero-stats { display: flex; gap: 10px; flex-wrap: wrap; }
.hero-stat {
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.2);
    backdrop-filter: blur(10px);
    border-radius: 12px;
    padding: 10px 18px;
    text-align: center;
    min-width: 80px;
    transition: background .2s;
}
.hero-stat:hover { background: rgba(255,255,255,.22); }
.hero-stat .sv {
    font-family: var(--font-en);
    font-size: 1.25rem; font-weight: 800;
    color: white; line-height: 1;
}
.hero-stat .sl {
    font-size: .7rem; color: rgba(255,255,255,.7);
    margin-top: 3px; font-weight: 500;
}

/* ── SECTION CARD ── */
.sec-card {
    background: var(--surface);
    border: 1px solid var(--border-soft);
    border-radius: var(--r-lg);
    box-shadow: var(--shadow-xs);
    margin-bottom: 20px;
    overflow: hidden;
    transition: box-shadow .25s var(--ease);
}
.sec-card:hover { box-shadow: var(--shadow-sm); }

.sec-head {
    display: flex; align-items: center; gap: 12px;
    padding: 18px 24px;
    border-bottom: 1px solid var(--border-soft);
}
.sec-head-icon {
    width: 36px; height: 36px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: .9rem; flex-shrink: 0;
}
.sec-head-title {
    font-weight: 700; font-size: .95rem;
    color: var(--text); flex: 1;
}
.sec-body { padding: 24px; }

/* ── FORM ELEMENTS ── */
.f-label {
    display: block;
    font-size: .8rem; font-weight: 700;
    color: var(--text-2); margin-bottom: 6px;
    letter-spacing: .2px;
}
.f-label .req { color: var(--rose); margin-left: 2px; }

.f-input, .f-select, .f-textarea {
    width: 100%;
    border: 1.5px solid var(--border);
    border-radius: 10px;
    font-family: var(--font-bn);
    font-size: .875rem;
    color: var(--text);
    padding: 11px 14px;
    background: var(--surface);
    transition: border-color .2s var(--ease), box-shadow .2s var(--ease), background .2s;
    outline: none;
}
.f-input:focus, .f-select:focus, .f-textarea:focus {
    border-color: var(--brand);
    box-shadow: 0 0 0 3px rgba(26,86,219,.1);
    background: #fafbff;
}
.f-input:disabled, .f-select:disabled {
    background: var(--surface-2);
    color: var(--text-3);
    cursor: not-allowed;
}
.f-input::placeholder, .f-textarea::placeholder { color: var(--text-3); }

.f-hint { font-size: .74rem; color: var(--text-3); margin-top: 5px; display: flex; align-items: center; gap: 4px; }
.f-hint i { font-size: .68rem; }

.f-group { position: relative; }
.f-prefix {
    position: absolute; left: 1px; top: 1px; bottom: 1px;
    display: flex; align-items: center; padding: 0 14px;
    background: var(--surface-2); border-right: 1.5px solid var(--border);
    border-radius: 9px 0 0 9px;
    color: var(--text-3); font-size: .85rem; font-weight: 600;
    font-family: var(--font-en);
}
.f-group .f-input { padding-left: 56px; }
.f-group.wide-prefix .f-prefix { padding: 0 12px; font-size: .8rem; }
.f-group.wide-prefix .f-input  { padding-left: 72px; }

/* ── AVAILABILITY TOGGLE ── */
.avail-row {
    display: flex; align-items: center;
    justify-content: space-between;
    padding: 16px 20px;
    background: var(--surface-2);
    border: 1.5px solid var(--border-soft);
    border-radius: var(--r);
    transition: border-color .2s, background .2s;
}
.avail-row.on  { background: #f0fdf4; border-color: #a7f3d0; }
.avail-row.off { background: var(--rose-light); border-color: #fecdd3; }

.avail-label { font-weight: 700; font-size: .9rem; color: var(--text); }
.avail-sub   { font-size: .78rem; color: var(--text-3); margin-top: 2px; }

/* Custom switch */
.mc-switch { position: relative; display: inline-block; width: 50px; height: 28px; }
.mc-switch input { opacity: 0; width: 0; height: 0; }
.mc-switch-slider {
    position: absolute; inset: 0;
    background: #cbd5e1; border-radius: 14px;
    cursor: pointer; transition: background .2s;
}
.mc-switch-slider::before {
    content: ''; position: absolute;
    height: 20px; width: 20px;
    left: 4px; bottom: 4px;
    background: white; border-radius: 50%;
    transition: transform .2s var(--ease);
    box-shadow: 0 1px 4px rgba(0,0,0,.2);
}
.mc-switch input:checked + .mc-switch-slider { background: var(--emerald); }
.mc-switch input:checked + .mc-switch-slider::before { transform: translateX(22px); }

/* ── BIO COUNTER ── */
.bio-footer {
    display: flex; align-items: center; justify-content: space-between;
    margin-top: 8px;
}
.bio-counter {
    font-family: var(--font-en);
    font-size: .75rem; font-weight: 600;
    color: var(--text-3);
    background: var(--surface-2);
    padding: 3px 10px; border-radius: 20px;
    border: 1px solid var(--border-soft);
}

/* ── SAVE BAR ── */
.save-bar {
    display: flex; align-items: center; justify-content: flex-end;
    gap: 12px; padding: 20px 0 40px;
}
.btn-cancel {
    padding: 11px 24px; border-radius: 12px;
    border: 1.5px solid var(--border);
    background: var(--surface); color: var(--text-2);
    font-family: var(--font-bn); font-size: .9rem; font-weight: 600;
    cursor: pointer; text-decoration: none;
    transition: all .2s var(--ease);
}
.btn-cancel:hover { border-color: var(--text-3); color: var(--text); background: var(--surface-2); }

.btn-save {
    display: flex; align-items: center; gap: 8px;
    padding: 12px 32px; border-radius: 12px; border: none;
    background: linear-gradient(135deg, var(--brand), var(--brand-dark));
    color: white; font-family: var(--font-bn); font-size: .95rem; font-weight: 700;
    cursor: pointer; box-shadow: 0 4px 16px var(--brand-glow);
    transition: all .2s var(--ease);
}
.btn-save:hover { transform: translateY(-2px); box-shadow: 0 8px 24px var(--brand-glow); }
.btn-save:active { transform: translateY(0); }

/* ── ROW GRID ── */
.fg { display: grid; gap: 16px; }
.fg-2 { grid-template-columns: 1fr 1fr; }
.fg-3 { grid-template-columns: 1fr 1fr 1fr; }
@media (max-width: 640px) {
    .fg-2, .fg-3 { grid-template-columns: 1fr; }
}

/* ── ANIMATIONS ── */
@keyframes fadeUp {
    from { opacity: 0; transform: translateY(16px); }
    to   { opacity: 1; transform: translateY(0); }
}
.anim-up { animation: fadeUp .4s var(--ease) both; }

/* ── RESPONSIVE NAVBAR ── */
@media (max-width: 768px) {
    .mc-navbar { padding: 0 16px; }
    .mc-brand-name { display: none; }
    .mc-nav-links { display: none; }
    .mc-user-btn .u-name, .mc-user-btn .u-role { display: none; }
    .mc-user-btn { padding: 4px; }
    .mc-page { padding: 16px; }
    .profile-hero { padding: 20px; border-radius: var(--r-lg); }
    .hero-name { font-size: 1.2rem; }
}

/* ── SECTION DIVIDER TAG ── */
.field-group-label {
    font-size: .7rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: 1px; color: var(--text-3); margin-bottom: 12px;
    display: flex; align-items: center; gap: 8px;
    font-family: var(--font-en);
}
.field-group-label::after {
    content: ''; flex: 1; height: 1px; background: var(--border-soft);
}

/* ── ERROR ALERT ── */
.mc-error {
    background: var(--rose-light); border: 1px solid #fecdd3;
    border-radius: var(--r); padding: 14px 18px;
    margin-bottom: 20px; color: #9f1239;
    display: flex; align-items: flex-start; gap: 10px;
}
.mc-error i { margin-top: 2px; flex-shrink: 0; }
</style>
</head>
<body>

<!-- ======= NAVBAR ======= -->
<nav class="mc-navbar">
    <a href="<?= APP_URL ?>/public/index.php" class="mc-brand">
        <div class="mc-brand-icon"><i class="fa-solid fa-stethoscope"></i></div>
        <span class="mc-brand-name">Medi<span>Connect</span> BD</span>
    </a>
    <ul class="mc-nav-links ms-4">
        <li>
            <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php">
                <i class="fa-solid fa-gauge-high"></i> ড্যাশবোর্ড
            </a>
        </li>
        <li>
            <a href="<?= APP_URL ?>/app/views/doctor/schedule.php">
                <i class="fa-regular fa-calendar"></i> সময়সূচী
            </a>
        </li>
    </ul>
    <div class="mc-nav-spacer"></div>
    <div class="mc-nav-right">
        <div class="dropdown">
            <button class="mc-icon-btn" data-bs-toggle="dropdown">
                <i class="fa-regular fa-bell"></i>
                <?php
                $unreadNotif = 0;
                if (is_logged_in()) $unreadNotif = (int)db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0", [$_SESSION['user_id']]);
                if ($unreadNotif > 0): ?><span class="notif-badge"><?= $unreadNotif ?></span><?php endif; ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><h6 class="dropdown-header">বিজ্ঞপ্তি</h6></li>
                <li><span class="dropdown-item text-muted small">কোনো নতুন বিজ্ঞপ্তি নেই</span></li>
            </ul>
        </div>
        <div class="dropdown">
            <div class="mc-user-btn" data-bs-toggle="dropdown">
                <img src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>" onerror="this.src='<?= DEFAULT_AVATAR ?>'" alt="">
                <div>
                    <div class="u-name">Dr. <?= h(explode(' ', $doctor['name'])[0]) ?></div>
                    <div class="u-role">Doctor</div>
                </div>
                <i class="fa-solid fa-chevron-down ms-2" style="font-size:.65rem; color:var(--text-3);"></i>
            </div>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item active" href="#"><i class="fa-regular fa-user me-2"></i> প্রোফাইল</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="<?= APP_URL ?>/auth/logout.php"><i class="fa-solid fa-arrow-right-from-bracket me-2"></i> লগআউট</a></li>
            </ul>
        </div>
    </div>
</nav>

<!-- ======= PAGE ======= -->
<div class="mc-page">

    <!-- Flash message -->
    <?php if ($flash): ?>
    <div class="mc-flash success anim-up">
        <i class="fa-solid fa-circle-check"></i>
        <?= $flash ?>
    </div>
    <?php endif; ?>

    <!-- Errors -->
    <?php if (!empty($errors)): ?>
    <div class="mc-error anim-up">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <div><?= implode('<br>', array_map('h', $errors)) ?></div>
    </div>
    <?php endif; ?>

    <!-- ── HERO PROFILE HEADER ── -->
    <div class="profile-hero anim-up">
        <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="hero-back">
            <i class="fa-solid fa-arrow-left"></i> ড্যাশবোর্ডে ফিরুন
        </a>

        <div class="hero-body">
            <!-- Avatar upload -->
            <div class="avatar-zone">
                <div class="avatar-ring" onclick="document.getElementById('avatarFile').click()" title="ছবি পরিবর্তন করুন">
                    <img id="avatarPreview"
                         src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>"
                         onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                         alt="Doctor Avatar">
                    <div class="avatar-overlay">
                        <i class="fa-solid fa-camera"></i>
                        <span>পরিবর্তন</span>
                    </div>
                </div>
                <div class="avatar-upload-hint">ছবিতে<br>ক্লিক করুন</div>
            </div>

            <!-- Doctor Info -->
            <div class="hero-info">
                <div class="hero-name-row">
                    <div class="hero-name">Dr. <?= h($doctor['name']) ?></div>
                    <?php if ($doctor['is_verified']): ?>
                    <span class="verified-pill ok"><i class="fa-solid fa-circle-check"></i> যাচাইকৃত</span>
                    <?php else: ?>
                    <span class="verified-pill wait"><i class="fa-solid fa-clock"></i> যাচাই বাকি</span>
                    <?php endif; ?>
                </div>
                <div class="hero-specialty">
                    <?php if ($doctor['speciality']): ?>
                    <span><i class="fa-solid fa-briefcase-medical" style="font-size:.75rem;"></i> <?= h($doctor['speciality']) ?></span>
                    <?php endif; ?>
                    <?php if ($doctor['hospital_name']): ?>
                    <span class="dot">•</span>
                    <span><i class="fa-solid fa-hospital" style="font-size:.75rem;"></i> <?= h($doctor['hospital_name']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="hero-stats">
                    <div class="hero-stat">
                        <div class="sv"><?= (int)($doctor['experience_years'] ?? 0) ?></div>
                        <div class="sl">বছর অভিজ্ঞতা</div>
                    </div>
                    <div class="hero-stat">
                        <div class="sv"><?= number_format($doctor['total_patients'] ?? 0) ?>+</div>
                        <div class="sl">রোগী</div>
                    </div>
                    <div class="hero-stat">
                        <div class="sv">৳<?= number_format($doctor['consultation_fee'] ?? 0) ?></div>
                        <div class="sl">ফি (অনলাইন)</div>
                    </div>
                    <div class="hero-stat">
                        <div class="sv" style="font-size:.95rem;"><?= $doctor['is_available'] ? '✅' : '🔴' ?></div>
                        <div class="sl"><?= $doctor['is_available'] ? 'উপলব্ধ' : 'অনুপলব্ধ' ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden avatar form -->
    <form method="POST" enctype="multipart/form-data" id="avatarForm" style="display:none;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="upload_avatar">
        <input type="file" id="avatarFile" name="avatar" accept="image/jpeg,image/png,image/webp"
               onchange="previewAndUpload(this)">
    </form>

    <!-- ── MAIN FORM ── -->
    <form method="POST" id="profileForm">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="save_profile">

        <!-- 1. Personal Info -->
        <div class="sec-card anim-up">
            <div class="sec-head">
                <div class="sec-head-icon" style="background:#ebf1fd; color:var(--brand);">
                    <i class="fa-solid fa-user"></i>
                </div>
                <div class="sec-head-title">ব্যক্তিগত তথ্য</div>
            </div>
            <div class="sec-body">
                <div class="fg fg-2">
                    <div>
                        <label class="f-label">পুরো নাম <span class="req">*</span></label>
                        <input type="text" name="name" class="f-input"
                               value="<?= h($doctor['name']) ?>" required
                               placeholder="আপনার পুরো নাম লিখুন">
                    </div>
                    <div>
                        <label class="f-label">ইমেইল ঠিকানা</label>
                        <input type="email" class="f-input"
                               value="<?= h($doctor['email']) ?>" disabled>
                        <div class="f-hint"><i class="fa-solid fa-lock"></i> ইমেইল পরিবর্তন করা যাবে না</div>
                    </div>
                    <div>
                        <label class="f-label">মোবাইল নম্বর</label>
                        <div class="f-group wide-prefix">
                            <span class="f-prefix">+880</span>
                            <input type="tel" name="phone" class="f-input"
                                   value="<?= h($doctor['phone']) ?>"
                                   placeholder="01XXXXXXXXX">
                        </div>
                    </div>
                    <div>
                        <label class="f-label">লিঙ্গ</label>
                        <select name="gender" class="f-select">
                            <option value="">— নির্বাচন করুন —</option>
                            <option value="male"   <?= ($doctor['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>পুরুষ (Male)</option>
                            <option value="female" <?= ($doctor['gender'] ?? '') === 'female' ? 'selected' : '' ?>>মহিলা (Female)</option>
                            <option value="other"  <?= ($doctor['gender'] ?? '') === 'other'  ? 'selected' : '' ?>>অন্যান্য</option>
                        </select>
                    </div>
                    <div>
                        <label class="f-label">BMDC নিবন্ধন নম্বর</label>
                        <input type="text" class="f-input"
                               value="<?= h($doctor['bmdc_reg_number'] ?? '') ?>" disabled>
                        <div class="f-hint"><i class="fa-solid fa-shield"></i> BMDC নম্বর পরিবর্তনযোগ্য নয়</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Professional Info -->
        <div class="sec-card anim-up">
            <div class="sec-head">
                <div class="sec-head-icon" style="background:var(--emerald-light); color:var(--emerald);">
                    <i class="fa-solid fa-stethoscope"></i>
                </div>
                <div class="sec-head-title">পেশাদার তথ্য</div>
            </div>
            <div class="sec-body">
                <div class="fg fg-2" style="margin-bottom:16px;">
                    <div>
                        <label class="f-label">বিশেষজ্ঞতা <span class="req">*</span></label>
                        <select name="speciality" class="f-select" id="specialitySelect" required>
                            <option value="">— বিশেষজ্ঞতা বেছে নিন —</option>
                            <?php foreach ($specialities as $sp): ?>
                            <option value="<?= h($sp) ?>" <?= ($doctor['speciality'] ?? '') === $sp ? 'selected' : '' ?>>
                                <?= h($sp) ?>
                            </option>
                            <?php endforeach; ?>
                            <option value="__custom__" <?= !in_array($doctor['speciality'] ?? '', $specialities) && !empty($doctor['speciality']) ? 'selected' : '' ?>>
                                ✏️ অন্যান্য (নিজে লিখুন)
                            </option>
                        </select>
                        <input type="text" id="customSpeciality" name="speciality_custom"
                               class="f-input mt-2 <?= !in_array($doctor['speciality'] ?? '', $specialities) && !empty($doctor['speciality']) ? '' : 'd-none' ?>"
                               value="<?= !in_array($doctor['speciality'] ?? '', $specialities) ? h($doctor['speciality']) : '' ?>"
                               placeholder="আপনার বিশেষজ্ঞতা লিখুন">
                    </div>
                    <div>
                        <label class="f-label">উপ-বিশেষজ্ঞতা</label>
                        <input type="text" name="sub_speciality" class="f-input"
                               value="<?= h($doctor['sub_speciality'] ?? '') ?>"
                               placeholder="যেমন: Interventional Cardiology">
                        <div class="f-hint"><i class="fa-solid fa-circle-info"></i> না থাকলে খালি রাখুন</div>
                    </div>
                </div>

                <div style="margin-bottom:16px;">
                    <label class="f-label">শিক্ষাগত যোগ্যতা <span class="req">*</span></label>
                    <input type="text" name="qualification" class="f-input"
                           value="<?= h($doctor['qualification'] ?? '') ?>"
                           placeholder="যেমন: MBBS (DMCH), MD (Cardiology), FCPS" required>
                    <div class="f-hint"><i class="fa-solid fa-circle-info"></i> একাধিক ডিগ্রি comma (,) দিয়ে আলাদা করুন</div>
                </div>

                <div class="fg fg-3">
                    <div>
                        <label class="f-label">অভিজ্ঞতা (বছর)</label>
                        <input type="number" name="experience_years" class="f-input"
                               value="<?= (int)($doctor['experience_years'] ?? 0) ?>"
                               min="0" max="60" placeholder="০">
                    </div>
                    <div>
                        <label class="f-label">অনলাইন ফি (৳)</label>
                        <div class="f-group">
                            <span class="f-prefix">৳</span>
                            <input type="number" name="consultation_fee" class="f-input"
                                   value="<?= (float)($doctor['consultation_fee'] ?? 0) ?>"
                                   min="0" step="50" placeholder="৫০০">
                        </div>
                        <div class="f-hint"><i class="fa-solid fa-video" style="font-size:.65rem;"></i> ভিডিও consultation ফি</div>
                    </div>
                    <div>
                        <label class="f-label">চেম্বার ফি (৳)</label>
                        <div class="f-group">
                            <span class="f-prefix">৳</span>
                            <input type="number" name="chamber_fee" class="f-input"
                                   value="<?= (float)($doctor['chamber_fee'] ?? 0) ?>"
                                   min="0" step="50" placeholder="৮০০">
                        </div>
                        <div class="f-hint"><i class="fa-solid fa-hospital" style="font-size:.65rem;"></i> সরাসরি সাক্ষাতের ফি</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Hospital Info -->
        <div class="sec-card anim-up">
            <div class="sec-head">
                <div class="sec-head-icon" style="background:var(--orange-light); color:var(--orange);">
                    <i class="fa-solid fa-hospital"></i>
                </div>
                <div class="sec-head-title">হাসপাতাল ও চেম্বারের তথ্য</div>
            </div>
            <div class="sec-body">
                <div class="fg fg-2" style="margin-bottom:16px;">
                    <div>
                        <label class="f-label">হাসপাতাল / ক্লিনিকের নাম</label>
                        <input type="text" name="hospital_name" class="f-input"
                               value="<?= h($doctor['hospital_name'] ?? '') ?>"
                               placeholder="যেমন: ঢাকা মেডিকেল কলেজ হাসপাতাল">
                    </div>
                    <div>
                        <label class="f-label">ঠিকানা</label>
                        <input type="text" name="hospital_address" class="f-input"
                               value="<?= h($doctor['hospital_address'] ?? '') ?>"
                               placeholder="যেমন: মিন্টো রোড, ঢাকা-১০০০">
                    </div>
                </div>
                <div>
                    <label class="f-label">যোগাযোগের ভাষাসমূহ</label>
                    <input type="text" name="languages" class="f-input"
                           value="<?= h($doctor['languages'] ?? 'Bangla, English') ?>"
                           placeholder="Bangla, English">
                    <div class="f-hint"><i class="fa-solid fa-language"></i> রোগীর সাথে কোন কোন ভাষায় কথা বলতে পারেন</div>
                </div>
            </div>
        </div>

        <!-- 4. Bio -->
        <div class="sec-card anim-up">
            <div class="sec-head">
                <div class="sec-head-icon" style="background:var(--violet-light); color:var(--violet);">
                    <i class="fa-solid fa-file-lines"></i>
                </div>
                <div class="sec-head-title">সংক্ষিপ্ত পরিচিতি</div>
            </div>
            <div class="sec-body">
                <label class="f-label">Bio / বিবরণ</label>
                <textarea name="bio" class="f-textarea" id="bioField" rows="5"
                          style="resize:vertical;"
                          placeholder="আপনার অভিজ্ঞতা, দক্ষতা ও বিশেষজ্ঞতা নিয়ে সংক্ষেপে লিখুন...&#10;&#10;উদাহরণ: হৃদরোগ ও উচ্চ রক্তচাপে ২০ বছরের অভিজ্ঞতাসম্পন্ন বিশেষজ্ঞ চিকিৎসক। জাতীয় হৃদরোগ ইনস্টিটিউটে দীর্ঘদিন কর্মরত।"><?= h($doctor['bio'] ?? '') ?></textarea>
                <div class="bio-footer">
                    <div class="f-hint"><i class="fa-solid fa-magnifying-glass"></i> রোগীরা ডাক্তার খোঁজার সময় এই বিবরণ দেখবেন</div>
                    <div class="bio-counter" id="bioCount">০ / ৫০০</div>
                </div>
            </div>
        </div>

        <!-- 5. Availability -->
        <div class="sec-card anim-up">
            <div class="sec-head">
                <div class="sec-head-icon" style="background:var(--emerald-light); color:var(--emerald);">
                    <i class="fa-solid fa-circle-dot"></i>
                </div>
                <div class="sec-head-title">সেবা প্রাপ্যতা (Availability)</div>
            </div>
            <div class="sec-body">
                <div class="avail-row" id="availRow">
                    <div>
                        <div class="avail-label" id="availLabel">অনলাইন Consultation চালু রয়েছে</div>
                        <div class="avail-sub">বন্ধ করলে রোগীরা নতুন appointment নিতে পারবেন না</div>
                    </div>
                    <label class="mc-switch">
                        <input type="checkbox" name="is_available" id="isAvailable"
                               <?= ($doctor['is_available'] ?? 1) ? 'checked' : '' ?>>
                        <span class="mc-switch-slider"></span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Save Bar -->
        <div class="save-bar">
            <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="btn-cancel">
                বাতিল করুন
            </a>
            <button type="submit" class="btn-save">
                <i class="fa-solid fa-floppy-disk"></i>
                প্রোফাইল সংরক্ষণ করুন
            </button>
        </div>

    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Avatar preview & upload
function previewAndUpload(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    if (file.size > 2 * 1024 * 1024) {
        alert('ছবির সাইজ সর্বোচ্চ 2MB হতে হবে।');
        input.value = '';
        return;
    }
    const reader = new FileReader();
    reader.onload = e => document.getElementById('avatarPreview').src = e.target.result;
    reader.readAsDataURL(file);
    document.getElementById('avatarForm').submit();
}

// Custom speciality toggle
const specSelect  = document.getElementById('specialitySelect');
const customInput = document.getElementById('customSpeciality');

specSelect.addEventListener('change', function() {
    if (this.value === '__custom__') {
        customInput.classList.remove('d-none');
        customInput.required = true;
        customInput.focus();
    } else {
        customInput.classList.add('d-none');
        customInput.required = false;
        customInput.value = '';
    }
});

// Before submit: handle custom speciality
document.getElementById('profileForm').addEventListener('submit', function(e) {
    if (specSelect.value === '__custom__') {
        if (!customInput.value.trim()) {
            e.preventDefault();
            customInput.focus();
            alert('Custom specialization লিখুন।');
            return;
        }
        specSelect.name = '';
        customInput.name = 'speciality';
    }
});

// Bio character counter (Bangla numerals)
const bioField = document.getElementById('bioField');
const bioCount = document.getElementById('bioCount');
const bnDigits = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
function toBn(n) { return String(n).split('').map(d => bnDigits[d] ?? d).join(''); }
function updateBioCount() {
    const len = bioField.value.length;
    bioCount.textContent = toBn(len) + ' / ৫০০';
    bioCount.style.color = len > 450 ? 'var(--rose)' : 'var(--text-3)';
    bioCount.style.background = len > 450 ? 'var(--rose-light)' : '';
}
bioField.addEventListener('input', updateBioCount);
updateBioCount();

// Availability toggle UI
const availToggle = document.getElementById('isAvailable');
const availRow    = document.getElementById('availRow');
const availLabel  = document.getElementById('availLabel');
function updateAvail() {
    if (availToggle.checked) {
        availRow.className = 'avail-row on';
        availLabel.textContent = '✅ অনলাইন Consultation চালু রয়েছে';
    } else {
        availRow.className = 'avail-row off';
        availLabel.textContent = '🔴 অনলাইন Consultation বন্ধ রয়েছে';
    }
}
availToggle.addEventListener('change', updateAvail);
updateAvail();
</script>
</body>
</html>