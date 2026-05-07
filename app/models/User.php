<?php
// ============================================================
//  MediConnect BD — User Model
//  File    : app/models/User.php
//  Info    : users table এর সব DB operation এখানে
// ============================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/constants.php';

class User {

    // --------------------------------------------------------
    //  CREATE
    // --------------------------------------------------------

    /**
     * নতুন user register করা
     * @return int|false  new user ID অথবা false on failure
     */
    public static function create(array $data): int|false {
        $sql = "INSERT INTO users
                    (name, email, phone, password, role, gender, date_of_birth, blood_group)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        $id = db_insert($sql, [
            $data['name'],
            $data['email'],
            $data['phone'],
            password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]),
            $data['role']        ?? ROLE_PATIENT,
            $data['gender']      ?? null,
            $data['dob']         ?? null,
            $data['blood_group'] ?? null,
        ]);

        return $id ? (int)$id : false;
    }

    // --------------------------------------------------------
    //  READ
    // --------------------------------------------------------

    /** ID দিয়ে user খোঁজা */
    public static function findById(int $id): ?array {
        return db_row("SELECT * FROM users WHERE id = ? AND is_active = 1", [$id]);
    }

    /** Email দিয়ে user খোঁজা */
    public static function findByEmail(string $email): ?array {
        return db_row("SELECT * FROM users WHERE email = ?", [$email]);
    }

    /** Phone দিয়ে user খোঁজা */
    public static function findByPhone(string $phone): ?array {
        return db_row("SELECT * FROM users WHERE phone = ?", [$phone]);
    }

    /** সব users আনা (admin panel) */
    public static function getAll(string $role = null, int $limit = 50, int $offset = 0): array {
        if ($role) {
            return db_rows(
                "SELECT * FROM users WHERE role = ? AND is_active = 1 ORDER BY created_at DESC LIMIT ? OFFSET ?",
                [$role, $limit, $offset]
            );
        }
        return db_rows(
            "SELECT * FROM users WHERE is_active = 1 ORDER BY created_at DESC LIMIT ? OFFSET ?",
            [$limit, $offset]
        );
    }

    /** মোট user count (admin dashboard) */
    public static function countByRole(string $role): int {
        return (int) db_value("SELECT COUNT(*) FROM users WHERE role = ? AND is_active = 1", [$role]);
    }

    // --------------------------------------------------------
    //  UPDATE
    // --------------------------------------------------------

    /** Profile update করা */
    public static function updateProfile(int $id, array $data): bool {
        $fields = [];
        $params = [];

        $allowed = ['name', 'phone', 'gender', 'date_of_birth', 'blood_group', 'address', 'avatar'];
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($fields)) return false;

        $params[] = $id;
        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        return db_run($sql, $params) > 0;
    }

    /** Password change করা */
    public static function updatePassword(int $id, string $newPassword): bool {
        $hashed = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        return db_run("UPDATE users SET password = ? WHERE id = ?", [$hashed, $id]) > 0;
    }

    /** Avatar update করা */
    public static function updateAvatar(int $id, string $filename): bool {
        return db_run("UPDATE users SET avatar = ? WHERE id = ?", [$filename, $id]) > 0;
    }

    /** Last login time update */
    public static function updateLastLogin(int $id): void {
        db_run("UPDATE users SET last_login = NOW() WHERE id = ?", [$id]);
    }

    /** Account verify করা */
    public static function verify(int $id): bool {
        return db_run(
            "UPDATE users SET is_verified = 1, otp = NULL, otp_expires_at = NULL WHERE id = ?",
            [$id]
        ) > 0;
    }

    /** OTP set করা */
    public static function setOtp(int $id, string $otp): bool {
        $expires = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRE_MINS . ' minutes'));
        return db_run(
            "UPDATE users SET otp = ?, otp_expires_at = ? WHERE id = ?",
            [$otp, $expires, $id]
        ) > 0;
    }

    /** OTP clear করা */
    public static function clearOtp(int $id): void {
        db_run("UPDATE users SET otp = NULL, otp_expires_at = NULL WHERE id = ?", [$id]);
    }

    /** User deactivate করা (soft delete) */
    public static function deactivate(int $id): bool {
        return db_run("UPDATE users SET is_active = 0 WHERE id = ?", [$id]) > 0;
    }

    // --------------------------------------------------------
    //  AUTH HELPERS
    // --------------------------------------------------------

    /**
     * Login verify করা
     * @return array|false  user array অথবা false
     */
    public static function authenticate(string $email, string $password): array|false {
        $user = self::findByEmail($email);
        if (!$user) return false;
        if (!$user['is_active']) return false;
        if (!password_verify($password, $user['password'])) return false;
        return $user;
    }

    /** OTP valid কিনা চেক করা */
    public static function verifyOtp(int $id, string $otp): bool {
        $user = db_row(
            "SELECT otp, otp_expires_at FROM users WHERE id = ?",
            [$id]
        );
        if (!$user) return false;
        if ($user['otp'] !== $otp) return false;
        if (strtotime($user['otp_expires_at']) < time()) return false;
        return true;
    }

    /** Email already exists কিনা */
    public static function emailExists(string $email): bool {
        return db_exists("SELECT id FROM users WHERE email = ?", [$email]);
    }

    /** Phone already exists কিনা */
    public static function phoneExists(string $phone): bool {
        return db_exists("SELECT id FROM users WHERE phone = ?", [$phone]);
    }

    // --------------------------------------------------------
    //  SESSION HELPERS
    // --------------------------------------------------------

    /** Session এ user data set করা */
    public static function setSession(array $user): void {
        $_SESSION['user_id']    = $user['id'];
        $_SESSION['user_name']  = $user['name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role']  = $user['role'];
        $_SESSION['user_avatar']= $user['avatar'] ?? 'default-avatar.png';
    }

    /** Session থেকে current user ID */
    public static function currentId(): ?int {
        return $_SESSION['user_id'] ?? null;
    }

    /** Session থেকে current user role */
    public static function currentRole(): ?string {
        return $_SESSION['user_role'] ?? null;
    }
}