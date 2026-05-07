<?php
// ============================================================
//  MediConnect BD — Notification Click Handler
//  File : api/notif-click.php
//  Info : Notification কে read mark করে এবং সঠিক page-এ redirect করে
// ============================================================
require_once dirname(__DIR__) . '/config/constants.php';
require_once dirname(__DIR__) . '/config/database.php';

// Login check
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

$notifId  = (int)($_GET['id']   ?? 0);
$gotoUrl  = $_GET['goto'] ?? '';

// Notification টা এই user-এর কিনা verify করে read mark করো
if ($notifId > 0) {
    db_run(
        "UPDATE notifications SET is_read = 1
         WHERE id = ? AND user_id = ?",
        [$notifId, (int)$_SESSION['user_id']]
    );
}

// Redirect — goto valid না হলে dashboard-এ পাঠাও
$role = $_SESSION['user_role'] ?? '';
$fallback = match($role) {
    ROLE_DOCTOR  => APP_URL . '/app/views/doctor/dashboard.php',
    ROLE_ADMIN   => APP_URL . '/app/views/admin/dashboard.php',
    default      => APP_URL . '/app/views/patient/dashboard.php',
};

// goto URL টা আমাদের APP_URL দিয়েই শুরু হওয়া দরকার (security)
if (!empty($gotoUrl) && str_starts_with($gotoUrl, APP_URL)) {
    header('Location: ' . $gotoUrl);
} else {
    header('Location: ' . $fallback);
}
exit;