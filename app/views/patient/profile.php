<?php
// ============================================================
//  MediConnect BD — Patient Profile
//  File : app/views/patient/profile.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_PATIENT);

$userId    = (int)$_SESSION['user_id'];
$user      = db_row("SELECT * FROM users WHERE id = ?", [$userId]);
$record    = db_row("SELECT * FROM patient_records WHERE patient_id = ?", [$userId]);
$errors    = [];
$success   = '';

// ========================
//  Update Profile
// ========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!verify_csrf()) {
        $errors[] = 'Invalid request.';
    } else {
        $name   = trim($_POST['name']          ?? '');
        $phone  = trim($_POST['phone']         ?? '');
        $gender = $_POST['gender']             ?? null;
        $dob    = $_POST['date_of_birth']      ?? null;
        $blood  = $_POST['blood_group']        ?? null;
        $addr   = trim($_POST['address']       ?? '');

        if (strlen($name) < 3)  $errors['name']  = 'নাম কমপক্ষে ৩ অক্ষর।';
        if (!preg_match('/^01[3-9]\d{8}$/', $phone)) $errors['phone'] = 'সঠিক ফোন নম্বর দাও।';

        if (empty($errors['phone']) &&
            db_exists("SELECT id FROM users WHERE phone = ? AND id != ?", [$phone, $userId])) {
            $errors['phone'] = 'এই ফোন অন্য account এ আছে।';
        }

        if (empty($errors)) {
            db_run(
                "UPDATE users SET name=?, phone=?, gender=?, date_of_birth=?, blood_group=?, address=? WHERE id=?",
                [$name, $phone, $gender ?: null, $dob ?: null, $blood ?: null, $addr, $userId]
            );
            $_SESSION['user_name'] = $name;

            // Update health record
            $weight  = (float)($_POST['weight_kg'] ?? 0);
            $height  = (float)($_POST['height_cm'] ?? 0);
            $allergy = trim($_POST['allergies'] ?? '');
            $chronic = trim($_POST['chronic_diseases'] ?? '');
            $meds    = trim($_POST['current_meds'] ?? '');
            $ec_name = trim($_POST['emergency_contact_name'] ?? '');
            $ec_ph   = trim($_POST['emergency_contact_phone'] ?? '');

            if ($record) {
                db_run(
                    "UPDATE patient_records SET weight_kg=?,height_cm=?,allergies=?,chronic_diseases=?,current_meds=?,emergency_contact_name=?,emergency_contact_phone=? WHERE patient_id=?",
                    [$weight ?: null, $height ?: null, $allergy ?: null, $chronic ?: null, $meds ?: null, $ec_name ?: null, $ec_ph ?: null, $userId]
                );
            } else {
                db_insert(
                    "INSERT INTO patient_records (patient_id,weight_kg,height_cm,allergies,chronic_diseases,current_meds,emergency_contact_name,emergency_contact_phone) VALUES (?,?,?,?,?,?,?,?)",
                    [$userId, $weight ?: null, $height ?: null, $allergy ?: null, $chronic ?: null, $meds ?: null, $ec_name ?: null, $ec_ph ?: null]
                );
            }
            $user   = db_row("SELECT * FROM users WHERE id = ?", [$userId]);
            $record = db_row("SELECT * FROM patient_records WHERE patient_id = ?", [$userId]);
            $success = 'Profile সফলভাবে আপডেট হয়েছে।';
        }
    }
}

// ========================
//  Change Password
// ========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!verify_csrf()) {
        $errors[] = 'Invalid request.';
    } else {
        $current = $_POST['current_pass'] ?? '';
        $new     = $_POST['new_pass']     ?? '';
        $confirm = $_POST['confirm_pass'] ?? '';

        if (!password_verify($current, $user['password']))  $errors['current'] = 'বর্তমান password ভুল।';
        if (strlen($new) < 8)                               $errors['new']     = 'নতুন password কমপক্ষে ৮ অক্ষর।';
        elseif ($new !== $confirm)                          $errors['confirm'] = 'Password মিলছে না।';

        if (empty($errors)) {
            db_run("UPDATE users SET password = ? WHERE id = ?",
                [password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $userId]);
            $success = 'Password পরিবর্তন হয়েছে।';
        }
    }
}

// ========================
//  Avatar Upload
// ========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar'])) {
    $file = $_FILES['avatar'];
    if ($file['error'] === UPLOAD_ERR_OK) {
        if ($file['size'] > MAX_FILE_SIZE) {
            $errors['avatar'] = 'File size সর্বোচ্চ 5MB।';
        } elseif (!in_array($file['type'], ALLOWED_IMG_TYPES)) {
            $errors['avatar'] = 'শুধু JPG/PNG/WEBP।';
        } else {
            if (!is_dir(AVATAR_PATH)) mkdir(AVATAR_PATH, 0755, true);
            $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], AVATAR_PATH . '/' . $filename)) {
                $old = db_value("SELECT avatar FROM users WHERE id = ?", [$userId]);
                if ($old && $old !== 'default-avatar.png' && file_exists(AVATAR_PATH . '/' . $old)) {
                    @unlink(AVATAR_PATH . '/' . $old);
                }
                db_run("UPDATE users SET avatar = ? WHERE id = ?", [$filename, $userId]);
                $_SESSION['user_avatar'] = $filename;
                $success = 'Profile photo আপডেট হয়েছে।';
                $user    = db_row("SELECT * FROM users WHERE id = ?", [$userId]);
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
    <title>Profile — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
</head>
<body class="bg-light">

<?php include '../partials/navbar.php'; ?>

<div class="container py-4">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h5 class="fw-bold mb-0"><i class="fa-solid fa-user-circle text-primary me-2"></i>My Profile</h5>
            <p class="text-muted small mb-0">আপনার ব্যক্তিগত তথ্য পরিচালনা করুন</p>
        </div>
        <a href="<?= APP_URL ?>/app/views/patient/dashboard.php"
           class="btn btn-outline-secondary btn-sm rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Dashboard
        </a>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible rounded-4 border-0 shadow-sm">
            <i class="fa-solid fa-circle-check me-2"></i><?= h($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Left: Avatar & Quick Info -->
        <div class="col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 text-center p-4">
                <div class="position-relative d-inline-block mx-auto mb-3">
                    <img src="<?= AVATAR_URL ?>/<?= h($user['avatar'] ?? 'default-avatar.png') ?>"
                         class="rounded-circle border" width="100" height="100" style="object-fit:cover;"
                         id="avatarPreview">
                    <label for="avatarInput" class="position-absolute bottom-0 end-0 btn btn-primary btn-sm rounded-circle p-1"
                           style="width:28px;height:28px;cursor:pointer;">
                        <i class="fa-solid fa-camera" style="font-size:.6rem;"></i>
                    </label>
                </div>
                <h6 class="fw-bold mb-0"><?= h($user['name']) ?></h6>
                <small class="text-muted"><?= h($user['email']) ?></small>
                <span class="badge bg-primary-subtle text-primary mt-2">Patient</span>

                <!-- Avatar Upload Form -->
                <form method="POST" enctype="multipart/form-data" class="mt-3">
                    <?= csrf_field() ?>
                    <input type="file" id="avatarInput" name="avatar" accept="image/*" class="d-none">
                    <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill w-100" id="avatarSubmit" style="display:none !important;">
                        Upload
                    </button>
                </form>
                <?php if (!empty($errors['avatar'])): ?>
                    <div class="text-danger small mt-1"><?= h($errors['avatar']) ?></div>
                <?php endif; ?>

                <hr>
                <div class="text-start small">
                    <div class="d-flex align-items-center gap-2 mb-2 text-muted">
                        <i class="fa-solid fa-phone text-primary" style="width:16px;"></i>
                        <?= h($user['phone'] ?? '—') ?>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-2 text-muted">
                        <i class="fa-solid fa-droplet text-danger" style="width:16px;"></i>
                        <?= $user['blood_group'] ? h($user['blood_group']) : '—' ?>
                    </div>
                    <div class="d-flex align-items-center gap-2 text-muted">
                        <i class="fa-solid fa-calendar text-info" style="width:16px;"></i>
                        <?= $user['date_of_birth'] ? bangla_date($user['date_of_birth']) : '—' ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Forms -->
        <div class="col-lg-9">

            <!-- Tabs -->
            <ul class="nav nav-pills mb-4 gap-2">
                <li class="nav-item">
                    <button class="nav-link active rounded-pill px-4" data-bs-toggle="pill" data-bs-target="#tab-info">
                        <i class="fa-solid fa-user me-1"></i> ব্যক্তিগত তথ্য
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link rounded-pill px-4" data-bs-toggle="pill" data-bs-target="#tab-health">
                        <i class="fa-solid fa-heart-pulse me-1"></i> স্বাস্থ্য তথ্য
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link rounded-pill px-4" data-bs-toggle="pill" data-bs-target="#tab-password">
                        <i class="fa-solid fa-lock me-1"></i> Password
                    </button>
                </li>
            </ul>

            <div class="tab-content">

                <!-- Personal Info -->
                <div class="tab-pane fade show active" id="tab-info">
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-4">ব্যক্তিগত তথ্য পরিবর্তন করুন</h6>
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="update_profile" value="1">
                                <!-- Preserve health fields so they are not lost on personal info tab save -->
                                <input type="hidden" name="weight_kg"               value="<?= h($record['weight_kg'] ?? '') ?>">
                                <input type="hidden" name="height_cm"               value="<?= h($record['height_cm'] ?? '') ?>">
                                <input type="hidden" name="allergies"               value="<?= h($record['allergies'] ?? '') ?>">
                                <input type="hidden" name="chronic_diseases"        value="<?= h($record['chronic_diseases'] ?? '') ?>">
                                <input type="hidden" name="current_meds"            value="<?= h($record['current_meds'] ?? '') ?>">
                                <input type="hidden" name="emergency_contact_name"  value="<?= h($record['emergency_contact_name'] ?? '') ?>">
                                <input type="hidden" name="emergency_contact_phone" value="<?= h($record['emergency_contact_phone'] ?? '') ?>">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">পূর্ণ নাম <span class="text-danger">*</span></label>
                                        <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                                               value="<?= h($user['name']) ?>" required>
                                        <?php if (!empty($errors['name'])): ?>
                                            <div class="invalid-feedback"><?= h($errors['name']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">ফোন নম্বর <span class="text-danger">*</span></label>
                                        <input type="tel" name="phone" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                                               value="<?= h($user['phone']) ?>" maxlength="11" required>
                                        <?php if (!empty($errors['phone'])): ?>
                                            <div class="invalid-feedback"><?= h($errors['phone']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-medium">লিঙ্গ</label>
                                        <select name="gender" class="form-select">
                                            <option value="">নির্বাচন করুন</option>
                                            <option value="male"   <?= ($user['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>পুরুষ</option>
                                            <option value="female" <?= ($user['gender'] ?? '') === 'female' ? 'selected' : '' ?>>মহিলা</option>
                                            <option value="other"  <?= ($user['gender'] ?? '') === 'other'  ? 'selected' : '' ?>>অন্যান্য</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-medium">জন্ম তারিখ</label>
                                        <input type="date" name="date_of_birth" class="form-control"
                                               value="<?= h($user['date_of_birth'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-medium">রক্তের গ্রুপ</label>
                                        <select name="blood_group" class="form-select">
                                            <option value="">নির্বাচন করুন</option>
                                            <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bg): ?>
                                            <option value="<?= $bg ?>" <?= ($user['blood_group'] ?? '') === $bg ? 'selected' : '' ?>><?= $bg ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small fw-medium">ঠিকানা</label>
                                        <textarea name="address" class="form-control" rows="2"
                                                  placeholder="আপনার বর্তমান ঠিকানা"><?= h($user['address'] ?? '') ?></textarea>
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <button type="submit" class="btn btn-primary rounded-pill px-5">
                                        <i class="fa-solid fa-floppy-disk me-2"></i> সংরক্ষণ করুন
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Health Info -->
                <div class="tab-pane fade" id="tab-health">
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-4">স্বাস্থ্য তথ্য আপডেট করুন</h6>
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="update_profile" value="1">
                                <!-- Copy basic info hidden so they are not lost on health tab save -->
                                <input type="hidden" name="name"          value="<?= h($user['name']) ?>">
                                <input type="hidden" name="phone"         value="<?= h($user['phone']) ?>">
                                <input type="hidden" name="gender"        value="<?= h($user['gender'] ?? '') ?>">
                                <input type="hidden" name="date_of_birth" value="<?= h($user['date_of_birth'] ?? '') ?>">
                                <input type="hidden" name="blood_group"   value="<?= h($user['blood_group'] ?? '') ?>">
                                <input type="hidden" name="address"       value="<?= h($user['address'] ?? '') ?>">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label small fw-medium">ওজন (kg)</label>
                                        <input type="number" name="weight_kg" class="form-control" step="0.1"
                                               value="<?= h($record['weight_kg'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-medium">উচ্চতা (cm)</label>
                                        <input type="number" name="height_cm" class="form-control" step="0.1"
                                               value="<?= h($record['height_cm'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">অ্যালার্জি</label>
                                        <input type="text" name="allergies" class="form-control"
                                               placeholder="যেমন: পেনিসিলিন, সামুদ্রিক মাছ"
                                               value="<?= h($record['allergies'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">দীর্ঘমেয়াদী রোগ</label>
                                        <input type="text" name="chronic_diseases" class="form-control"
                                               placeholder="যেমন: ডায়াবেটিস, উচ্চ রক্তচাপ"
                                               value="<?= h($record['chronic_diseases'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">চলমান ওষুধ</label>
                                        <input type="text" name="current_meds" class="form-control"
                                               placeholder="যেমন: মেটফর্মিন ৫০০mg"
                                               value="<?= h($record['current_meds'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">জরুরি যোগাযোগ (নাম)</label>
                                        <input type="text" name="emergency_contact_name" class="form-control"
                                               value="<?= h($record['emergency_contact_name'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium">জরুরি যোগাযোগ (ফোন)</label>
                                        <input type="tel" name="emergency_contact_phone" class="form-control"
                                               value="<?= h($record['emergency_contact_phone'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <button type="submit" class="btn btn-primary rounded-pill px-5">
                                        <i class="fa-solid fa-floppy-disk me-2"></i> সংরক্ষণ করুন
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Password -->
                <div class="tab-pane fade" id="tab-password">
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-4">Password পরিবর্তন করুন</h6>
                            <form method="POST" style="max-width:420px;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="change_password" value="1">
                                <div class="mb-3">
                                    <label class="form-label small fw-medium">বর্তমান Password</label>
                                    <input type="password" name="current_pass"
                                           class="form-control <?= isset($errors['current']) ? 'is-invalid' : '' ?>"
                                           placeholder="বর্তমান password">
                                    <?php if (!empty($errors['current'])): ?>
                                        <div class="invalid-feedback"><?= h($errors['current']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-medium">নতুন Password</label>
                                    <input type="password" name="new_pass"
                                           class="form-control <?= isset($errors['new']) ? 'is-invalid' : '' ?>"
                                           placeholder="কমপক্ষে ৮ অক্ষর">
                                    <?php if (!empty($errors['new'])): ?>
                                        <div class="invalid-feedback"><?= h($errors['new']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label small fw-medium">নতুন Password নিশ্চিত করুন</label>
                                    <input type="password" name="confirm_pass"
                                           class="form-control <?= isset($errors['confirm']) ? 'is-invalid' : '' ?>"
                                           placeholder="আবার লিখুন">
                                    <?php if (!empty($errors['confirm'])): ?>
                                        <div class="invalid-feedback"><?= h($errors['confirm']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <button type="submit" class="btn btn-danger rounded-pill px-5">
                                    <i class="fa-solid fa-lock me-2"></i> Password পরিবর্তন করুন
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Avatar preview
document.getElementById('avatarInput').addEventListener('change', function () {
    if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            document.getElementById('avatarPreview').src = e.target.result;
        };
        reader.readAsDataURL(this.files[0]);
        this.form.submit();
    }
});
</script>
</body>
</html>