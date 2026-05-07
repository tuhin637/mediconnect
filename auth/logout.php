<?php
// ============================================================
//  MediConnect BD — Logout
//  File : auth/logout.php
// ============================================================
require_once '../config/constants.php';

// Remember token cookie মুছে দাও
if (isset($_COOKIE['remember_token'])) {
    // DB থেকেও মুছো
    require_once '../config/database.php';
    if (is_logged_in()) {
        db_run("UPDATE users SET remember_token = NULL WHERE id = ?", [$_SESSION['user_id']]);
    }
    setcookie('remember_token', '', time() - 3600, '/');
}

// Session ধ্বংস করো
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}
session_destroy();

// Login page এ পাঠাও
header('Location: ' . APP_URL . '/auth/login.php');
exit;