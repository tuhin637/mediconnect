<?php
// ============================================================
//  MediConnect BD — Auth Controller
//  File : app/controllers/AuthController.php
// ============================================================
if (!defined('ROOT_PATH')) require_once __DIR__ . '/../../config/constants.php';
if (!defined('DB_HOST'))   require_once __DIR__ . '/../../config/database.php';

class AuthController {

    // ========================
    //  Register (POST handler)
    // ========================
    public static function register(array $data): array {
        $errors = [];

        $name    = trim($data['name']         ?? '');
        $email   = strtolower(trim($data['email']    ?? ''));
        $phone   = trim($data['phone']        ?? '');
        $role    = $data['role']              ?? 'patient';
        $pass    = $data['password']          ?? '';
        $confirm = $data['confirm_pass']      ?? '';

        if (strlen($name) < 3)
            $errors['name']  = 'নাম কমপক্ষে ৩ অক্ষর হতে হবে।';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))
            $errors['email'] = 'সঠিক email দাও।';
        if (!preg_match('/^01[3-9]\d{8}$/', $phone))
            $errors['phone'] = 'সঠিক বাংলাদেশি ফোন নম্বর দাও।';
        if (!in_array($role, [ROLE_PATIENT, ROLE_DOCTOR]))
            $errors['role']  = 'সঠিক role বেছে নাও।';
        if (strlen($pass) < 8)
            $errors['password'] = 'Password কমপক্ষে ৮ অক্ষর।';
        elseif ($pass !== $confirm)
            $errors['confirm']  = 'Password মিলছে না।';

        if (empty($errors)) {
            if (db_exists("SELECT id FROM users WHERE email = ?", [$email]))
                $errors['email'] = 'এই email দিয়ে আগেই account আছে।';
            if (db_exists("SELECT id FROM users WHERE phone = ?", [$phone]))
                $errors['phone'] = 'এই phone নম্বর আগেই registered।';
        }

        if (!empty($errors)) return ['success' => false, 'errors' => $errors];

        $hashed  = password_hash($pass, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $otp     = generate_otp();
        $otpExp  = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));

        $userId = db_insert(
            "INSERT INTO users (name, email, phone, password, role, otp, otp_expires_at) VALUES (?,?,?,?,?,?,?)",
            [$name, $email, $phone, $hashed, $role, $otp, $otpExp]
        );

        if ($role === ROLE_DOCTOR) {
            db_run(
                "INSERT INTO doctors (user_id, speciality, qualification, bmdc_reg_number, consultation_fee) VALUES (?,?,?,?,0)",
                [$userId, '', '', '']
            );
        }
        if ($role === ROLE_PATIENT) {
            db_run("INSERT INTO patient_records (patient_id) VALUES (?)", [$userId]);
        }

        return ['success' => true, 'user_id' => $userId, 'otp' => $otp, 'phone' => $phone];
    }

    // ========================
    //  Login
    // ========================
    public static function login(string $email, string $password): array {
        $email = strtolower(trim($email));

        $user = db_row(
            "SELECT id, name, email, phone, password, role, is_verified, is_active, avatar
             FROM users WHERE email = ?",
            [$email]
        );

        if (!$user || !password_verify($password, $user['password'])) {
            return ['success' => false, 'error' => 'auth', 'message' => 'Email বা Password ভুল।'];
        }
        if (!$user['is_active']) {
            return ['success' => false, 'error' => 'inactive', 'message' => 'Account নিষ্ক্রিয়।'];
        }
        if (!$user['is_verified']) {
            return ['success' => false, 'error' => 'unverified', 'user_id' => $user['id']];
        }

        self::setSession($user);
        db_run("UPDATE users SET last_login = NOW() WHERE id = ?", [$user['id']]);

        // Rehash if cost changed
        if (password_needs_rehash($user['password'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST])) {
            $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            db_run("UPDATE users SET password = ? WHERE id = ?", [$newHash, $user['id']]);
        }

        return ['success' => true, 'role' => $user['role']];
    }

    // ========================
    //  Verify OTP
    // ========================
    public static function verifyOtp(int $userId, string $enteredOtp): array {
        $user = db_row("SELECT otp, otp_expires_at FROM users WHERE id = ?", [$userId]);

        if (!$user || empty($user['otp'])) {
            return ['success' => false, 'message' => 'OTP পাওয়া যায়নি।'];
        }
        if (strtotime($user['otp_expires_at']) < time()) {
            return ['success' => false, 'message' => 'OTP মেয়াদ শেষ।'];
        }
        if (!hash_equals($user['otp'], $enteredOtp)) {
            return ['success' => false, 'message' => 'OTP ভুল।'];
        }

        db_run("UPDATE users SET is_verified = 1, otp = NULL, otp_expires_at = NULL WHERE id = ?", [$userId]);
        return ['success' => true];
    }

    // ========================
    //  Forgot Password
    // ========================
    public static function forgotPassword(string $email): array {
        $user = db_row("SELECT id, name, phone FROM users WHERE email = ? AND is_active = 1", [strtolower(trim($email))]);

        if (!$user) {
            // Security: same response regardless
            return ['success' => true];
        }

        $otp    = generate_otp();
        $expiry = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));
        db_run("UPDATE users SET otp = ?, otp_expires_at = ? WHERE id = ?", [$otp, $expiry, $user['id']]);

        // TODO: send_sms / send_email
        return ['success' => true, 'user_id' => $user['id'], 'otp' => $otp];
    }

    // ========================
    //  Reset Password
    // ========================
    public static function resetPassword(int $userId, string $newPass): bool {
        $hashed = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $rows   = db_run("UPDATE users SET password = ?, otp = NULL, otp_expires_at = NULL WHERE id = ?", [$hashed, $userId]);
        return $rows > 0;
    }

    // ========================
    //  Logout
    // ========================
    public static function logout(): void {
        if (is_logged_in()) {
            db_run("UPDATE users SET remember_token = NULL WHERE id = ?", [$_SESSION['user_id']]);
        }
        if (isset($_COOKIE['remember_token'])) {
            setcookie('remember_token', '', time() - 3600, '/');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    // ========================
    //  Update Profile
    // ========================
    public static function updateProfile(int $userId, array $data): array {
        $errors = [];
        $name   = trim($data['name']    ?? '');
        $phone  = trim($data['phone']   ?? '');
        $gender = $data['gender']       ?? null;
        $dob    = $data['date_of_birth']?? null;
        $blood  = $data['blood_group']  ?? null;
        $addr   = trim($data['address'] ?? '');

        if (strlen($name) < 3) $errors['name'] = 'নাম কমপক্ষে ৩ অক্ষর।';
        if (!preg_match('/^01[3-9]\d{8}$/', $phone)) $errors['phone'] = 'সঠিক ফোন নম্বর দাও।';

        // Duplicate phone check (exclude self)
        if (empty($errors['phone']) && db_exists("SELECT id FROM users WHERE phone = ? AND id != ?", [$phone, $userId])) {
            $errors['phone'] = 'এই phone নম্বর অন্য কেউ ব্যবহার করছে।';
        }

        if (!empty($errors)) return ['success' => false, 'errors' => $errors];

        db_run(
            "UPDATE users SET name=?, phone=?, gender=?, date_of_birth=?, blood_group=?, address=? WHERE id=?",
            [$name, $phone, $gender, $dob ?: null, $blood ?: null, $addr, $userId]
        );

        // Session update
        $_SESSION['user_name'] = $name;

        return ['success' => true];
    }

    // ========================
    //  Change Password
    // ========================
    public static function changePassword(int $userId, string $current, string $new, string $confirm): array {
        $user = db_row("SELECT password FROM users WHERE id = ?", [$userId]);
        if (!password_verify($current, $user['password'])) {
            return ['success' => false, 'errors' => ['current' => 'বর্তমান password ভুল।']];
        }
        if (strlen($new) < 8) {
            return ['success' => false, 'errors' => ['new' => 'নতুন password কমপক্ষে ৮ অক্ষর।']];
        }
        if ($new !== $confirm) {
            return ['success' => false, 'errors' => ['confirm' => 'Password মিলছে না।']];
        }

        $hashed = password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        db_run("UPDATE users SET password = ? WHERE id = ?", [$hashed, $userId]);
        return ['success' => true];
    }

    // ========================
    //  Upload Avatar
    // ========================
    public static function uploadAvatar(int $userId, array $file): array {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'File upload ব্যর্থ হয়েছে।'];
        }
        if ($file['size'] > MAX_FILE_SIZE) {
            return ['success' => false, 'message' => 'File size সর্বোচ্চ 5MB।'];
        }
        if (!in_array($file['type'], ALLOWED_IMG_TYPES)) {
            return ['success' => false, 'message' => 'শুধু JPG/PNG/WEBP format গ্রহণযোগ্য।'];
        }

        $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
        $dest     = AVATAR_PATH . '/' . $filename;

        if (!is_dir(AVATAR_PATH)) mkdir(AVATAR_PATH, 0755, true);

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return ['success' => false, 'message' => 'File save করা যায়নি।'];
        }

        // Delete old avatar
        $old = db_value("SELECT avatar FROM users WHERE id = ?", [$userId]);
        if ($old && $old !== 'default-avatar.png' && file_exists(AVATAR_PATH . '/' . $old)) {
            unlink(AVATAR_PATH . '/' . $old);
        }

        db_run("UPDATE users SET avatar = ? WHERE id = ?", [$filename, $userId]);
        $_SESSION['user_avatar'] = $filename;

        return ['success' => true, 'filename' => $filename];
    }

    // ========================
    //  Private: Set Session
    // ========================
    private static function setSession(array $user): void {
        session_regenerate_id(true);
        $_SESSION['user_id']     = $user['id'];
        $_SESSION['user_name']   = $user['name'];
        $_SESSION['user_email']  = $user['email'];
        $_SESSION['user_role']   = $user['role'];
        $_SESSION['user_avatar'] = $user['avatar'] ?? 'default-avatar.png';
    }
}