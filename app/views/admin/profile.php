<?php
// ============================================================
//  MediConnect BD — Admin Profile
//  File : app/views/admin/profile.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_ADMIN);

$userId  = (int)$_SESSION['user_id'];
$user    = db_row("SELECT * FROM users WHERE id = ?", [$userId]);
$errors  = [];
$success = '';

// ========================
//  Update Profile
// ========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    verify_csrf();

    $name  = trim($_POST['name']  ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $addr  = trim($_POST['address'] ?? '');

    if (strlen($name) < 3)
        $errors['name'] = 'নাম কমপক্ষে ৩ অক্ষর হতে হবে।';

    if (!preg_match('/^01[3-9]\d{8}$/', $phone))
        $errors['phone'] = 'সঠিক বাংলাদেশি ফোন নম্বর দিন।';

    if (empty($errors['phone']) &&
        db_exists("SELECT id FROM users WHERE phone = ? AND id != ?", [$phone, $userId]))
        $errors['phone'] = 'এই ফোন নম্বর অন্য account এ ব্যবহার হচ্ছে।';

    if (empty($errors)) {
        // Avatar upload
        if (!empty($_FILES['avatar']['name'])) {
            $file    = $_FILES['avatar'];
            $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];

            if (!in_array($ext, $allowed)) {
                $errors['avatar'] = 'শুধু JPG, PNG, WEBP ছবি আপলোড করুন।';
            } elseif ($file['size'] > MAX_FILE_SIZE) {
                $errors['avatar'] = 'ছবির সাইজ ৫MB এর বেশি হবে না।';
            } else {
                $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                $dest     = AVATAR_PATH . '/' . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    // Delete old avatar
                    $old = $user['avatar'] ?? '';
                    if ($old && $old !== 'default-avatar.png') {
                        @unlink(AVATAR_PATH . '/' . $old);
                    }
                    db_run("UPDATE users SET avatar = ? WHERE id = ?", [$filename, $userId]);
                    $_SESSION['user_avatar'] = $filename;
                    $user['avatar'] = $filename;
                }
            }
        }

        if (empty($errors)) {
            db_run(
                "UPDATE users SET name=?, phone=?, address=? WHERE id=?",
                [$name, $phone, $addr ?: null, $userId]
            );
            $_SESSION['user_name'] = $name;
            $user    = db_row("SELECT * FROM users WHERE id = ?", [$userId]);
            $success = 'Profile সফলভাবে আপডেট হয়েছে।';
        }
    }
}

// ========================
//  Change Password
// ========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    verify_csrf();

    $current  = $_POST['current_password'] ?? '';
    $new      = $_POST['new_password']     ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!password_verify($current, $user['password']))
        $errors['current_password'] = 'বর্তমান পাসওয়ার্ড সঠিক নয়।';

    if (strlen($new) < 6)
        $errors['new_password'] = 'নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষর হতে হবে।';

    if ($new !== $confirm)
        $errors['confirm_password'] = 'পাসওয়ার্ড দুটো মিলছে না।';

    if (empty($errors)) {
        $hashed = password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        db_run("UPDATE users SET password = ? WHERE id = ?", [$hashed, $userId]);
        $success = 'পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে।';
    }
}

// Stats for admin
$totalUsers   = (int) db_value("SELECT COUNT(*) FROM users WHERE role='patient' AND is_active=1");
$totalDoctors = (int) db_value("SELECT COUNT(*) FROM doctors WHERE is_verified=1");
$totalAppts   = (int) db_value("SELECT COUNT(*) FROM appointments");
$joinedDate   = bangla_date($user['created_at']);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Profile — <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{
  --blue:#1a56db;--blue-d:#1341a3;--blue-s:#e8f0fe;
  --green:#059669;--green-s:#d1fae5;
  --amber:#d97706;--amber-s:#fef3c7;
  --violet:#7c3aed;--violet-s:#ede9fe;
  --rose:#e11d48;--rose-s:#ffe4e6;
  --bg:#f0f4f8;--surf:#fff;--border:#e2e8f0;
  --text:#0f172a;--muted:#64748b;--muted-l:#94a3b8;
  --nav-h:68px;
  --font:'Hind Siliguri','Plus Jakarta Sans',sans-serif;
  --font-en:'Plus Jakarta Sans',sans-serif;
  --r:14px;--rl:20px;
  --sh:0 2px 12px rgba(15,23,42,.07);
  --sh-md:0 4px 24px rgba(15,23,42,.10);
  --tr:all .2s ease;
}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:var(--font);background:var(--bg);color:var(--text);min-height:100vh;}

/* ── Navbar ── */
.mc-nav{height:var(--nav-h);background:var(--surf);border-bottom:1.5px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;
  padding:0 32px;position:sticky;top:0;z-index:100;gap:24px;}
.mc-brand{display:flex;align-items:center;gap:10px;text-decoration:none;}
.mc-brand-icon{width:40px;height:40px;background:linear-gradient(135deg,var(--blue),#4f8ef7);
  border-radius:10px;display:flex;align-items:center;justify-content:center;
  color:#fff;font-size:1.1rem;flex-shrink:0;}
.mc-brand-text{font-family:var(--font-en);font-weight:800;font-size:1.15rem;color:var(--blue);letter-spacing:-.4px;}
.mc-links{list-style:none;display:flex;align-items:center;gap:4px;flex:1;padding:0 16px;}
.mc-links a{display:flex;align-items:center;gap:7px;padding:8px 14px;border-radius:10px;
  font-size:.875rem;font-weight:500;color:var(--muted);text-decoration:none;
  transition:var(--tr);white-space:nowrap;font-family:var(--font-en);}
.mc-links a:hover{background:var(--bg);color:var(--blue);}
.mc-links a.active{background:var(--blue-s);color:var(--blue);font-weight:600;}
.mc-right{display:flex;align-items:center;gap:12px;}
.notif-btn{position:relative;width:40px;height:40px;background:var(--bg);
  border:1.5px solid var(--border);border-radius:50%;display:flex;align-items:center;
  justify-content:center;color:var(--muted);font-size:1rem;cursor:pointer;
  transition:var(--tr);text-decoration:none;}
.notif-btn:hover{background:var(--blue-s);border-color:var(--blue);color:var(--blue);}
.user-chip{display:flex;align-items:center;gap:8px;padding:5px 12px 5px 5px;
  background:var(--bg);border:1.5px solid var(--border);border-radius:50px;
  cursor:pointer;transition:var(--tr);text-decoration:none;}
.user-chip:hover{border-color:var(--blue);background:var(--blue-s);}
.user-chip img{width:30px;height:30px;border-radius:50%;object-fit:cover;border:2px solid var(--border);}
.user-chip span{font-size:.85rem;font-weight:600;color:var(--text);font-family:var(--font-en);}
.user-chip i{font-size:.65rem;color:var(--muted);}

/* ── Page wrapper ── */
.pw{padding:28px 32px;max-width:1100px;margin:0 auto;}

/* ── Profile Hero ── */
.profile-hero{background:linear-gradient(135deg,var(--blue) 0%,#4f8ef7 100%);
  border-radius:var(--rl);padding:32px;color:#fff;position:relative;overflow:hidden;
  margin-bottom:24px;}
.profile-hero::before{content:'';position:absolute;top:-60px;right:-60px;
  width:250px;height:250px;background:rgba(255,255,255,.07);border-radius:50%;}
.profile-hero::after{content:'';position:absolute;bottom:-80px;right:80px;
  width:180px;height:180px;background:rgba(255,255,255,.05);border-radius:50%;}
.hero-avatar-wrap{position:relative;display:inline-block;}
.hero-avatar{width:96px;height:96px;border-radius:50%;object-fit:cover;
  border:4px solid rgba(255,255,255,.4);box-shadow:0 4px 20px rgba(0,0,0,.25);}
.hero-avatar-edit{position:absolute;bottom:2px;right:2px;width:28px;height:28px;
  background:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;
  color:var(--blue);font-size:.75rem;cursor:pointer;box-shadow:var(--sh);
  border:2px solid var(--blue-s);}
.hero-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.2);
  border:1px solid rgba(255,255,255,.3);padding:4px 12px;border-radius:50px;
  font-size:.78rem;font-weight:600;font-family:var(--font-en);backdrop-filter:blur(4px);}
.hero-stat{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2);
  border-radius:12px;padding:12px 20px;text-align:center;backdrop-filter:blur(4px);}
.hero-stat-val{font-family:var(--font-en);font-size:1.5rem;font-weight:800;line-height:1;}
.hero-stat-lbl{font-size:.75rem;opacity:.85;margin-top:3px;}

/* ── Cards ── */
.card{background:var(--surf);border:1.5px solid var(--border);border-radius:var(--rl);
  box-shadow:var(--sh);overflow:hidden;}
.card-header-custom{padding:18px 24px;border-bottom:1.5px solid var(--border);
  display:flex;align-items:center;gap:10px;}
.card-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;
  justify-content:center;font-size:.9rem;}
.card-icon.blue{background:var(--blue-s);color:var(--blue);}
.card-icon.violet{background:var(--violet-s);color:var(--violet);}
.card-icon.green{background:var(--green-s);color:var(--green);}
.card-body-custom{padding:24px;}
.card-title-text{font-family:var(--font-en);font-size:1rem;font-weight:700;color:var(--text);}
.card-sub-text{font-size:.8rem;color:var(--muted);}

/* ── Form ── */
.form-label{font-size:.82rem;font-weight:600;color:var(--muted);margin-bottom:5px;
  font-family:var(--font-en);text-transform:uppercase;letter-spacing:.4px;}
.form-control,.form-select{border:1.5px solid var(--border);border-radius:10px;
  padding:10px 14px;font-size:.9rem;transition:var(--tr);background:var(--surf);}
.form-control:focus,.form-select:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(26,86,219,.12);outline:none;}
.form-control.is-invalid{border-color:var(--rose);}
.invalid-feedback{color:var(--rose);font-size:.8rem;}
.input-icon-wrap{position:relative;}
.input-icon-wrap .form-control{padding-left:40px;}
.input-icon{position:absolute;left:13px;top:50%;transform:translateY(-50%);
  color:var(--muted-l);font-size:.85rem;pointer-events:none;}

/* ── Buttons ── */
.btn-primary-custom{background:linear-gradient(135deg,var(--blue),#4f8ef7);
  border:none;color:#fff;padding:10px 24px;border-radius:10px;font-weight:600;
  font-family:var(--font-en);font-size:.9rem;cursor:pointer;transition:var(--tr);}
.btn-primary-custom:hover{transform:translateY(-1px);box-shadow:0 4px 16px rgba(26,86,219,.3);}
.btn-outline-custom{background:transparent;border:1.5px solid var(--border);
  color:var(--muted);padding:10px 20px;border-radius:10px;font-weight:600;
  font-family:var(--font-en);font-size:.875rem;cursor:pointer;transition:var(--tr);}
.btn-outline-custom:hover{border-color:var(--blue);color:var(--blue);background:var(--blue-s);}

/* ── Info Row ── */
.info-row{display:flex;align-items:flex-start;gap:14px;padding:14px 0;
  border-bottom:1px solid var(--border);}
.info-row:last-child{border-bottom:none;padding-bottom:0;}
.info-icon{width:36px;height:36px;border-radius:9px;background:var(--bg);
  display:flex;align-items:center;justify-content:center;color:var(--muted);
  font-size:.85rem;flex-shrink:0;}
.info-label{font-size:.75rem;color:var(--muted);margin-bottom:2px;font-family:var(--font-en);}
.info-val{font-size:.9rem;font-weight:600;color:var(--text);}

/* ── Avatar preview ── */
#avatarPreview{width:80px;height:80px;border-radius:50%;object-fit:cover;
  border:3px solid var(--border);display:block;}
.avatar-upload-area{display:flex;align-items:center;gap:16px;}
.avatar-upload-btn{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;
  background:var(--bg);border:1.5px dashed var(--border);border-radius:10px;
  cursor:pointer;color:var(--muted);font-size:.85rem;font-family:var(--font-en);
  transition:var(--tr);}
.avatar-upload-btn:hover{border-color:var(--blue);color:var(--blue);background:var(--blue-s);}

/* ── Alert ── */
.alert-custom{border:none;border-radius:12px;padding:12px 18px;
  display:flex;align-items:center;gap:10px;font-size:.875rem;}
.alert-success-custom{background:var(--green-s);color:var(--green);}
.alert-error-custom{background:var(--rose-s);color:var(--rose);}

/* ── Password strength ── */
.strength-bar{height:4px;border-radius:2px;background:var(--border);overflow:hidden;margin-top:6px;}
.strength-fill{height:100%;border-radius:2px;transition:all .3s;width:0%;}

@media(max-width:768px){
  .pw{padding:20px 16px}.mc-nav{padding:0 16px}
  .mc-links{display:none}
  .hero-stats{flex-direction:column;gap:8px}
}
</style>
</head>
<body>

<!-- NAVBAR -->
<nav class="mc-nav">
  <a href="<?= APP_URL ?>/public/index.php" class="mc-brand">
    <div class="mc-brand-icon"><i class="fa-solid fa-stethoscope"></i></div>
    <span class="mc-brand-text">MediConnect BD</span>
  </a>
  <ul class="mc-links">
    <li><a href="<?= APP_URL ?>/app/views/admin/dashboard.php">
      <i class="fa-solid fa-gauge-high"></i> Dashboard</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/users.php">
      <i class="fa-solid fa-users"></i> Users</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/reports.php">
      <i class="fa-solid fa-chart-bar"></i> Reports</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/settings.php">
      <i class="fa-solid fa-gear"></i> Settings</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/profile.php" class="active">
      <i class="fa-solid fa-user-shield"></i> Profile</a></li>
  </ul>
  <div class="mc-right">
    <div class="dropdown">
      <a class="notif-btn" data-bs-toggle="dropdown" href="#">
        <i class="fa-solid fa-bell"></i>
      </a>
      <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0 rounded-4" style="width:280px;">
        <div class="p-3 border-bottom fw-bold small" style="font-family:var(--font-en);">
          <i class="fa-solid fa-bell me-2" style="color:var(--blue)"></i> Notifications
        </div>
        <div class="text-center py-4 small" style="color:var(--muted);">
          <i class="fa-solid fa-bell-slash d-block fs-3 mb-2 opacity-25"></i>
          কোনো notification নেই
        </div>
      </div>
    </div>
    <div class="dropdown">
      <a class="user-chip" data-bs-toggle="dropdown" href="#">
        <img src="<?= AVATAR_URL ?>/<?= h($_SESSION['user_avatar'] ?? 'default-avatar.png') ?>"
             alt="avatar" onerror="this.src='<?= DEFAULT_AVATAR ?>'">
        <span><?= h(explode(' ', $_SESSION['user_name'])[0]) ?></span>
        <i class="fa-solid fa-chevron-down"></i>
      </a>
      <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 py-2" style="min-width:200px;">
        <li class="px-3 py-1 mb-1">
          <div class="fw-bold small" style="font-family:var(--font-en);"><?= h($_SESSION['user_name']) ?></div>
          <div class="text-muted" style="font-size:.75rem;"><?= h($_SESSION['user_email'] ?? '') ?></div>
          <span class="badge mt-1" style="font-size:.65rem;background:var(--blue-s);color:var(--blue);">Admin</span>
        </li>
        <li><hr class="dropdown-divider my-1"></li>
        <li><a class="dropdown-item py-2" href="<?= APP_URL ?>/app/views/admin/profile.php">
          <i class="fa-solid fa-user-shield me-2 text-primary"></i> My Profile</a></li>
        <li><a class="dropdown-item py-2" href="<?= APP_URL ?>/app/views/admin/settings.php">
          <i class="fa-solid fa-gear me-2 text-secondary"></i> Settings</a></li>
        <li><hr class="dropdown-divider my-1"></li>
        <li><a class="dropdown-item py-2 text-danger" href="<?= APP_URL ?>/auth/logout.php">
          <i class="fa-solid fa-right-from-bracket me-2"></i> Logout</a></li>
      </ul>
    </div>
  </div>
</nav>

<div class="pw">

  <!-- Flash / Success -->
  <?php if ($success): ?>
  <div class="alert-custom alert-success-custom mb-4">
    <i class="fa-solid fa-circle-check"></i> <?= h($success) ?>
  </div>
  <?php endif; ?>

  <!-- Profile Hero -->
  <div class="profile-hero mb-4">
    <div class="d-flex flex-wrap align-items-center gap-4 position-relative">
      <div class="hero-avatar-wrap">
        <img src="<?= AVATAR_URL ?>/<?= h($user['avatar'] ?? 'default-avatar.png') ?>"
             alt="avatar" class="hero-avatar" id="heroAvatarImg"
             onerror="this.src='<?= DEFAULT_AVATAR ?>'">
        <label for="avatarInput" class="hero-avatar-edit" title="ছবি পরিবর্তন করুন">
          <i class="fa-solid fa-camera"></i>
        </label>
      </div>
      <div class="flex-1">
        <div class="hero-badge mb-2">
          <i class="fa-solid fa-user-shield"></i> Super Admin
        </div>
        <h2 style="font-family:var(--font-en);font-size:1.6rem;font-weight:800;margin-bottom:4px;">
          <?= h($user['name']) ?>
        </h2>
        <div style="opacity:.85;font-size:.9rem;">
          <i class="fa-solid fa-envelope me-1"></i> <?= h($user['email']) ?>
        </div>
        <div style="opacity:.75;font-size:.8rem;margin-top:4px;">
          <i class="fa-solid fa-calendar-days me-1"></i> যোগ দিয়েছেন <?= $joinedDate ?>
        </div>
      </div>
      <div class="d-flex gap-3 hero-stats ms-auto">
        <div class="hero-stat">
          <div class="hero-stat-val"><?= number_format($totalUsers) ?></div>
          <div class="hero-stat-lbl">Patients</div>
        </div>
        <div class="hero-stat">
          <div class="hero-stat-val"><?= number_format($totalDoctors) ?></div>
          <div class="hero-stat-lbl">Doctors</div>
        </div>
        <div class="hero-stat">
          <div class="hero-stat-val"><?= number_format($totalAppts) ?></div>
          <div class="hero-stat-lbl">Appointments</div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">

    <!-- Left: Info + Edit Form -->
    <div class="col-lg-8">

      <!-- Edit Profile Card -->
      <div class="card mb-4">
        <div class="card-header-custom">
          <div class="card-icon blue"><i class="fa-solid fa-user-pen"></i></div>
          <div>
            <div class="card-title-text">Profile Information</div>
            <div class="card-sub-text">আপনার তথ্য আপডেট করুন</div>
          </div>
        </div>
        <div class="card-body-custom">
          <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="update_profile" value="1">

            <!-- Avatar Upload (hidden, triggered from hero) -->
            <input type="file" id="avatarInput" name="avatar" accept="image/*" class="d-none">
            <?php if (!empty($errors['avatar'])): ?>
              <div class="alert-custom alert-error-custom mb-3">
                <i class="fa-solid fa-circle-exclamation"></i> <?= h($errors['avatar']) ?>
              </div>
            <?php endif; ?>

            <div class="row g-3">
              <!-- Name -->
              <div class="col-md-6">
                <label class="form-label">পুরো নাম</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-user input-icon"></i>
                  <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                         value="<?= h($user['name']) ?>" placeholder="আপনার নাম" required>
                </div>
                <?php if (isset($errors['name'])): ?>
                  <div class="invalid-feedback d-block"><?= h($errors['name']) ?></div>
                <?php endif; ?>
              </div>

              <!-- Phone -->
              <div class="col-md-6">
                <label class="form-label">ফোন নম্বর</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-phone input-icon"></i>
                  <input type="tel" name="phone" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                         value="<?= h($user['phone'] ?? '') ?>" placeholder="01XXXXXXXXX" required>
                </div>
                <?php if (isset($errors['phone'])): ?>
                  <div class="invalid-feedback d-block"><?= h($errors['phone']) ?></div>
                <?php endif; ?>
              </div>

              <!-- Email (read only) -->
              <div class="col-md-6">
                <label class="form-label">ইমেইল <span style="color:var(--muted);font-weight:400;text-transform:none;letter-spacing:0;">(পরিবর্তনযোগ্য নয়)</span></label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-envelope input-icon"></i>
                  <input type="email" class="form-control" value="<?= h($user['email']) ?>" disabled style="background:var(--bg);cursor:not-allowed;">
                </div>
              </div>

              <!-- Role (read only) -->
              <div class="col-md-6">
                <label class="form-label">Role</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-shield input-icon"></i>
                  <input type="text" class="form-control" value="Super Admin" disabled style="background:var(--bg);cursor:not-allowed;">
                </div>
              </div>

              <!-- Address -->
              <div class="col-12">
                <label class="form-label">ঠিকানা</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-location-dot input-icon" style="top:14px;transform:none;"></i>
                  <textarea name="address" class="form-control" rows="2"
                            placeholder="আপনার ঠিকানা লিখুন..." style="padding-left:40px;"><?= h($user['address'] ?? '') ?></textarea>
                </div>
              </div>
            </div>

            <div class="d-flex gap-2 mt-4">
              <button type="submit" class="btn-primary-custom">
                <i class="fa-solid fa-floppy-disk me-2"></i> পরিবর্তন সংরক্ষণ করুন
              </button>
              <button type="reset" class="btn-outline-custom">
                <i class="fa-solid fa-rotate-left me-1"></i> Reset
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Change Password Card -->
      <div class="card">
        <div class="card-header-custom">
          <div class="card-icon violet"><i class="fa-solid fa-lock"></i></div>
          <div>
            <div class="card-title-text">পাসওয়ার্ড পরিবর্তন</div>
            <div class="card-sub-text">নিরাপত্তার জন্য নিয়মিত পাসওয়ার্ড পরিবর্তন করুন</div>
          </div>
        </div>
        <div class="card-body-custom">
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="change_password" value="1">

            <div class="row g-3">
              <div class="col-12">
                <label class="form-label">বর্তমান পাসওয়ার্ড</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-lock input-icon"></i>
                  <input type="password" name="current_password"
                         class="form-control <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>"
                         placeholder="বর্তমান পাসওয়ার্ড" required>
                </div>
                <?php if (isset($errors['current_password'])): ?>
                  <div class="invalid-feedback d-block"><?= h($errors['current_password']) ?></div>
                <?php endif; ?>
              </div>

              <div class="col-md-6">
                <label class="form-label">নতুন পাসওয়ার্ড</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-key input-icon"></i>
                  <input type="password" name="new_password" id="newPassword"
                         class="form-control <?= isset($errors['new_password']) ? 'is-invalid' : '' ?>"
                         placeholder="কমপক্ষে ৬ অক্ষর" required oninput="checkStrength(this.value)">
                </div>
                <div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
                <div id="strengthText" style="font-size:.75rem;color:var(--muted);margin-top:3px;"></div>
                <?php if (isset($errors['new_password'])): ?>
                  <div class="invalid-feedback d-block"><?= h($errors['new_password']) ?></div>
                <?php endif; ?>
              </div>

              <div class="col-md-6">
                <label class="form-label">পাসওয়ার্ড নিশ্চিত করুন</label>
                <div class="input-icon-wrap">
                  <i class="fa-solid fa-key input-icon"></i>
                  <input type="password" name="confirm_password"
                         class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                         placeholder="পুনরায় পাসওয়ার্ড লিখুন" required>
                </div>
                <?php if (isset($errors['confirm_password'])): ?>
                  <div class="invalid-feedback d-block"><?= h($errors['confirm_password']) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <button type="submit" class="btn-primary-custom mt-4" style="background:linear-gradient(135deg,var(--violet),#9d5cf5);">
              <i class="fa-solid fa-lock me-2"></i> পাসওয়ার্ড পরিবর্তন করুন
            </button>
          </form>
        </div>
      </div>

    </div>

    <!-- Right: Quick Info -->
    <div class="col-lg-4">

      <!-- Account Info Card -->
      <div class="card mb-4">
        <div class="card-header-custom">
          <div class="card-icon green"><i class="fa-solid fa-circle-info"></i></div>
          <div>
            <div class="card-title-text">Account Info</div>
            <div class="card-sub-text">আপনার account এর বিবরণ</div>
          </div>
        </div>
        <div class="card-body-custom" style="padding-top:8px;">
          <div class="info-row">
            <div class="info-icon"><i class="fa-solid fa-id-badge"></i></div>
            <div>
              <div class="info-label">User ID</div>
              <div class="info-val" style="font-family:var(--font-en);">#<?= h($user['id']) ?></div>
            </div>
          </div>
          <div class="info-row">
            <div class="info-icon"><i class="fa-solid fa-shield-halved"></i></div>
            <div>
              <div class="info-label">Role</div>
              <div class="info-val">
                <span class="badge" style="background:var(--blue-s);color:var(--blue);font-family:var(--font-en);">
                  Super Admin
                </span>
              </div>
            </div>
          </div>
          <div class="info-row">
            <div class="info-icon"><i class="fa-solid fa-circle-check"></i></div>
            <div>
              <div class="info-label">Account Status</div>
              <div class="info-val">
                <span class="badge" style="background:var(--green-s);color:var(--green);">
                  <i class="fa-solid fa-circle me-1" style="font-size:7px;"></i> Active
                </span>
              </div>
            </div>
          </div>
          <div class="info-row">
            <div class="info-icon"><i class="fa-solid fa-calendar-plus"></i></div>
            <div>
              <div class="info-label">যোগদানের তারিখ</div>
              <div class="info-val"><?= $joinedDate ?></div>
            </div>
          </div>
          <?php if (!empty($user['last_login'])): ?>
          <div class="info-row">
            <div class="info-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
            <div>
              <div class="info-label">সর্বশেষ Login</div>
              <div class="info-val"><?= bangla_date($user['last_login']) ?></div>
            </div>
          </div>
          <?php endif; ?>
          <?php if (!empty($user['phone'])): ?>
          <div class="info-row">
            <div class="info-icon"><i class="fa-solid fa-phone"></i></div>
            <div>
              <div class="info-label">ফোন</div>
              <div class="info-val" style="font-family:var(--font-en);"><?= h($user['phone']) ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Quick Actions Card -->
      <div class="card">
        <div class="card-header-custom">
          <div class="card-icon blue"><i class="fa-solid fa-bolt"></i></div>
          <div>
            <div class="card-title-text">Quick Actions</div>
            <div class="card-sub-text">দ্রুত কাজের shortcuts</div>
          </div>
        </div>
        <div class="card-body-custom" style="padding:12px;">
          <?php
          $actions = [
            ['url' => APP_URL.'/app/views/admin/dashboard.php',  'icon'=>'gauge-high',   'color'=>'var(--blue)',   'label'=>'Dashboard দেখুন'],
            ['url' => APP_URL.'/app/views/admin/users.php',      'icon'=>'users',        'color'=>'var(--violet)', 'label'=>'Users পরিচালনা'],
            ['url' => APP_URL.'/app/views/admin/reports.php',    'icon'=>'chart-bar',    'color'=>'var(--green)',  'label'=>'Reports দেখুন'],
            ['url' => APP_URL.'/app/views/admin/settings.php',   'icon'=>'gear',         'color'=>'var(--amber)',  'label'=>'Settings'],
            ['url' => APP_URL.'/auth/logout.php',                'icon'=>'right-from-bracket','color'=>'var(--rose)','label'=>'Logout'],
          ];
          foreach($actions as $a):
          ?>
          <a href="<?= $a['url'] ?>" class="d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none mb-1"
             style="transition:var(--tr);" onmouseover="this.style.background='var(--bg)'" onmouseout="this.style.background='transparent'">
            <div style="width:34px;height:34px;border-radius:9px;background:<?= $a['color'] ?>1a;
                        display:flex;align-items:center;justify-content:center;color:<?= $a['color'] ?>;font-size:.85rem;flex-shrink:0;">
              <i class="fa-solid fa-<?= $a['icon'] ?>"></i>
            </div>
            <span style="font-size:.875rem;font-weight:500;color:var(--text);"><?= $a['label'] ?></span>
            <i class="fa-solid fa-chevron-right ms-auto" style="font-size:.65rem;color:var(--muted-l);"></i>
          </a>
          <?php endforeach; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Avatar preview
document.getElementById('avatarInput').addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('heroAvatarImg').src = e.target.result;
    };
    reader.readAsDataURL(file);
    // Auto submit profile form
    this.closest('form') || document.querySelector('form[enctype]').submit();
});

// Password strength
function checkStrength(val) {
    const fill = document.getElementById('strengthFill');
    const text = document.getElementById('strengthText');
    let score = 0;
    if (val.length >= 6)  score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;

    const levels = [
        {w:'0%',   c:'',                     t:''},
        {w:'25%',  c:'var(--rose)',           t:'দুর্বল'},
        {w:'50%',  c:'var(--amber)',          t:'মাঝারি'},
        {w:'75%',  c:'#0ea5e9',              t:'ভালো'},
        {w:'100%', c:'var(--green)',          t:'শক্তিশালী ✅'},
    ];
    const lvl = levels[Math.min(score, 4)];
    fill.style.width = lvl.w;
    fill.style.background = lvl.c;
    text.textContent = lvl.t;
    text.style.color  = lvl.c;
}

// Avatar upload: click on form submit
document.getElementById('avatarInput').addEventListener('change', function() {
    if (this.files[0]) {
        // submit the profile update form
        const form = document.querySelector('form[enctype="multipart/form-data"]');
        if (form) form.submit();
    }
});
</script>
</body>
</html>