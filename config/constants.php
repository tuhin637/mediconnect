<?php
// ============================================================
//  MediConnect BD — App Constants & Global Settings
//  File    : config/constants.php
//  Fixed   : PRESCRIPTIONS_PER_PAGE যোগ করা হয়েছে
//            NAGAD constants যোগ করা হয়েছে
// ============================================================


// ============================================================
//  APP SETTINGS
// ============================================================
define('APP_NAME',        'MediConnect BD');
define('APP_VERSION',     '1.0.0');
define('APP_URL',         'http://localhost/mediconnect');   // production এ domain দাও
define('APP_DEBUG',       true);                             // production এ false করো!
define('APP_TIMEZONE',    'Asia/Dhaka');
define('APP_LANG',        'bn');

date_default_timezone_set(APP_TIMEZONE);


// ============================================================
//  DIRECTORY PATHS
// ============================================================
define('ROOT_PATH',       dirname(__DIR__));                 // project root
define('APP_PATH',        ROOT_PATH . '/app');
define('PUBLIC_PATH',     ROOT_PATH . '/public');
define('CONFIG_PATH',     ROOT_PATH . '/config');
define('UPLOAD_PATH',     PUBLIC_PATH . '/assets/uploads');

define('AVATAR_PATH',     UPLOAD_PATH . '/avatars');
define('PRESC_PATH',      UPLOAD_PATH . '/prescriptions');
define('REPORT_PATH',     UPLOAD_PATH . '/reports');
define('CERT_PATH',       UPLOAD_PATH . '/certificates');


// ============================================================
//  URL PATHS
// ============================================================
define('ASSET_URL',       APP_URL . '/public/assets');
define('AVATAR_URL',      ASSET_URL . '/uploads/avatars');
define('PRESC_URL',       ASSET_URL . '/uploads/prescriptions');

define('DEFAULT_AVATAR',  ASSET_URL . '/img/default-avatar.svg');
define('DEFAULT_DOC_IMG', ASSET_URL . '/img/default-avatar.svg');


// ============================================================
//  SESSION SETTINGS
// ============================================================
define('SESSION_NAME',        'mediconnect_session');
define('SESSION_LIFETIME',    7200);
define('REMEMBER_ME_DAYS',    30);

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => false,
        'httponly' => true,
        'samesite' => 'Lax'              // Strict→Lax: redirect-এ cookie পাঠায়
    ]);
    session_start();
}


// ============================================================
//  FILE UPLOAD SETTINGS
// ============================================================
define('MAX_FILE_SIZE',       5 * 1024 * 1024);
define('ALLOWED_IMG_TYPES',   ['image/jpeg', 'image/png', 'image/webp']);
define('ALLOWED_DOC_TYPES',   ['application/pdf', 'image/jpeg', 'image/png']);


// ============================================================
//  PAGINATION
// ============================================================
define('DOCTORS_PER_PAGE',       12);
define('APPTS_PER_PAGE',         10);
define('NOTIF_PER_PAGE',         20);
define('PRESCRIPTIONS_PER_PAGE', 10);   // ✅ FIX: আগে ছিল না — PrescriptionController এ দরকার


// ============================================================
//  APPOINTMENT SETTINGS
// ============================================================
define('DEFAULT_SLOT_MINS',    15);
define('ADVANCE_BOOK_DAYS',    30);
define('CANCEL_BEFORE_MINS',   60);
define('REMINDER_BEFORE_MINS', 30);


// ============================================================
//  PAYMENT SETTINGS
// ============================================================
define('PLATFORM_FEE_PERCENT', 10);

// bKash
define('BKASH_APP_KEY',    getenv('BKASH_APP_KEY')    ?: 'your_bkash_app_key');
define('BKASH_APP_SECRET', getenv('BKASH_APP_SECRET') ?: 'your_bkash_app_secret');
define('BKASH_USERNAME',   getenv('BKASH_USERNAME')   ?: 'your_bkash_username');
define('BKASH_PASSWORD',   getenv('BKASH_PASSWORD')   ?: 'your_bkash_password');
define('BKASH_BASE_URL',   'https://tokenized.sandbox.bka.sh/v1.2.0-beta');

// ✅ FIX: Nagad constants আগে একদম ছিল না — PaymentController এ use হয়
define('NAGAD_MERCHANT_ID', getenv('NAGAD_MERCHANT_ID') ?: 'your_nagad_merchant_id');
define('NAGAD_BASE_URL',    getenv('NAGAD_BASE_URL')    ?: 'https://api.mynagad.com');
define('NAGAD_SANDBOX',     true);   // production এ false

// SSLCommerz
define('SSL_STORE_ID',   getenv('SSL_STORE_ID')   ?: 'your_store_id');
define('SSL_STORE_PASS', getenv('SSL_STORE_PASS') ?: 'your_store_pass');
define('SSL_SANDBOX',    true);


// ============================================================
//  EMAIL SETTINGS
// ============================================================
define('MAIL_HOST',       getenv('MAIL_HOST') ?: 'smtp.gmail.com');
define('MAIL_PORT',       587);
define('MAIL_USERNAME',   getenv('MAIL_USER') ?: 'your@gmail.com');
define('MAIL_PASSWORD',   getenv('MAIL_PASS') ?: 'your_app_password');
define('MAIL_FROM_NAME',  APP_NAME);
define('MAIL_ENCRYPTION', 'tls');


// ============================================================
//  SMS SETTINGS
// ============================================================
define('SMS_ENABLED',   false);
define('SMS_SENDER_ID', 'MediConnectBD');
define('SMS_API_KEY',   getenv('SMS_API_KEY') ?: '');
define('SMS_API_URL',   getenv('SMS_API_URL') ?: 'https://api.sslwireless.com/api/v3/send-sms');
define('TWILIO_SID',    getenv('TWILIO_SID')   ?: '');
define('TWILIO_TOKEN',  getenv('TWILIO_TOKEN') ?: '');
define('TWILIO_PHONE',  getenv('TWILIO_PHONE') ?: '');


// ============================================================
//  WEBRTC / VIDEO CALL
// ============================================================
define('WEBRTC_ROOM_PREFIX', 'mc_room_');
define('TURN_SERVER_URL',    getenv('TURN_URL')  ?: 'turn:your-turn-server.com:3478');
define('TURN_USERNAME',      getenv('TURN_USER') ?: 'turnuser');
define('TURN_CREDENTIAL',    getenv('TURN_PASS') ?: 'turnpassword');
define('STUN_SERVER',        'stun:stun.l.google.com:19302');


// ============================================================
//  SECURITY SETTINGS
// ============================================================
define('BCRYPT_COST',        12);
define('OTP_LENGTH',         6);
define('OTP_EXPIRE_MINS',    10);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_MINS',       15);


// ============================================================
//  USER ROLES
// ============================================================
define('ROLE_PATIENT', 'patient');
define('ROLE_DOCTOR',  'doctor');
define('ROLE_ADMIN',   'admin');


// ============================================================
//  APPOINTMENT STATUS
// ============================================================
define('APPT_PENDING',   'pending');
define('APPT_CONFIRMED', 'confirmed');
define('APPT_ONGOING',   'ongoing');
define('APPT_COMPLETED', 'completed');
define('APPT_CANCELLED', 'cancelled');
define('APPT_NO_SHOW',   'no_show');


// ============================================================
//  PAYMENT STATUS
// ============================================================
define('PAY_PENDING',  'pending');
define('PAY_PAID',     'paid');
define('PAY_FAILED',   'failed');
define('PAY_REFUNDED', 'refunded');


// ============================================================
//  NOTIFICATION TYPES
// ============================================================
define('NOTIF_APPOINTMENT',  'appointment');
define('NOTIF_PAYMENT',      'payment');
define('NOTIF_PRESCRIPTION', 'prescription');
define('NOTIF_SYSTEM',       'system');
define('NOTIF_REMINDER',     'reminder');


// ============================================================
//  FLASH MESSAGE TYPES
// ============================================================
define('FLASH_SUCCESS', 'success');
define('FLASH_ERROR',   'danger');
define('FLASH_WARNING', 'warning');
define('FLASH_INFO',    'info');


// ============================================================
//  HELPER FUNCTIONS
// ============================================================

function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Get flash message as HTML string.
 * Returns '' if no flash set.
 */
function get_flash(): string {
    if (empty($_SESSION['flash'])) return '';
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);

    // Normalise type: 'error' → 'danger' for Bootstrap
    $bsType = $f['type'] === 'error' ? 'danger' : htmlspecialchars($f['type']);
    $icon   = $f['type'] === 'success' ? 'circle-check' : 'circle-exclamation';

    return sprintf(
        '<div class="alert alert-%s alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-%s me-2"></i>%s
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>',
        $bsType,
        $icon,
        htmlspecialchars($f['message'])
    );
}

function is_logged_in(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function is_role(string $role): bool {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

function require_login(string $redirect = '/auth/login.php'): void {
    if (!is_logged_in()) {
        set_flash(FLASH_WARNING, 'Login করো।');
        if (strpos($_SERVER['REQUEST_URI'] ?? '', '/auth/login.php') === false) {
            header('Location: ' . APP_URL . $redirect);
            exit;
        }
        return;
    }
}

function require_role(string $role): void {
    require_login();
    if (!is_role($role)) {
        // Wrong role হলে সেই role-এর নিজের dashboard-এ পাঠাও
        $userRole = $_SESSION['user_role'] ?? null;
        $currentUri = $_SERVER['REQUEST_URI'] ?? '';

        if ($userRole) {
            $targetPath = '/app/views/' . $userRole . '/dashboard.php';
            // Loop ঠেকাতে: যদি ইতোমধ্যে সেই dashboard-এ থাকি তাহলে redirect করব না
            if (strpos($currentUri, $targetPath) === false) {
                header('Location: ' . APP_URL . $targetPath);
                exit;
            }
        } else {
            if (strpos($currentUri, '/auth/login.php') === false) {
                header('Location: ' . APP_URL . '/auth/login.php');
                exit;
            }
        }
    }
}

function h(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never {
    header('Location: ' . APP_URL . $path);
    exit;
}

function generate_token(int $length = 32): string {
    return bin2hex(random_bytes((int)($length / 2)));
}

function generate_otp(): string {
    return str_pad((string)random_int(0, 10 ** OTP_LENGTH - 1), OTP_LENGTH, '0', STR_PAD_LEFT);
}

function format_size(int $bytes): string {
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

function bangla_date(string $date): string {
    $en     = ['0','1','2','3','4','5','6','7','8','9'];
    $bn     = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
    $months = [
        1=>'জানুয়ারি', 2=>'ফেব্রুয়ারি', 3=>'মার্চ',    4=>'এপ্রিল',
        5=>'মে',        6=>'জুন',         7=>'জুলাই',    8=>'আগস্ট',
        9=>'সেপ্টেম্বর',10=>'অক্টোবর',  11=>'নভেম্বর', 12=>'ডিসেম্বর'
    ];
    $ts    = strtotime($date);
    $day   = str_replace($en, $bn, date('d', $ts));
    $month = $months[(int)date('m', $ts)];
    $year  = str_replace($en, $bn, date('Y', $ts));
    return "{$day} {$month}, {$year}";
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = generate_token(32);
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(string $token = ''): bool {
    // যদি token argument না দেওয়া হয়, POST থেকে নাও
    if ($token === '') {
        $token = $_POST['csrf_token'] ?? '';
    }
    if (empty($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        die('<div class="alert alert-danger">Invalid CSRF token. Please go back and try again.</div>');
    }
    return true;
}