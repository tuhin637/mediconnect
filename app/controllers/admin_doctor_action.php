<?php
// ============================================================
//  MediConnect BD — Admin: Doctor Verify / Reject Handler
//  File : app/controllers/admin_doctor_action.php
// ============================================================
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../config/database.php';

// Login ও Admin role check
require_login();
require_role(ROLE_ADMIN);

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/app/views/admin/dashboard.php');
}

// CSRF check
if (!verify_csrf()) {
    set_flash(FLASH_ERROR, 'Invalid request. Please try again.');
    redirect('/app/views/admin/dashboard.php');
}

$action    = $_POST['action']    ?? '';
$doctor_id = (int)($_POST['doctor_id'] ?? 0);

if ($doctor_id <= 0) {
    set_flash(FLASH_ERROR, 'Invalid doctor ID.');
    redirect('/app/views/admin/dashboard.php');
}

if ($action === 'verify') {
    // Doctor কে verified করো
    db_run("UPDATE doctors SET is_verified = 1 WHERE id = ?", [$doctor_id]);

    // Doctor এর user_id বের করো notification এর জন্য
    $userId = db_value("SELECT user_id FROM doctors WHERE id = ?", [$doctor_id]);
    if ($userId) {
        db_run(
            "INSERT INTO notifications (user_id, title, message, type)
             VALUES (?, 'Account Verified ✅', 'আপনার ডাক্তার account verify হয়েছে। এখন থেকে patient রা আপনার profile দেখতে পাবে।', 'system')",
            [$userId]
        );
    }

    set_flash(FLASH_SUCCESS, '✅ ডাক্তার সফলভাবে verify করা হয়েছে।');

} elseif ($action === 'reject') {
    // Doctor এর user_id বের করো
    $userId = db_value("SELECT user_id FROM doctors WHERE id = ?", [$doctor_id]);

    // Doctor record ও user delete করো
    db_run("DELETE FROM doctors WHERE id = ?", [$doctor_id]);
    if ($userId) {
        db_run("DELETE FROM users WHERE id = ?", [$userId]);
    }

    set_flash(FLASH_ERROR, '❌ ডাক্তারের account reject ও delete করা হয়েছে।');

} else {
    set_flash(FLASH_ERROR, 'অজানা action।');
}

redirect('/app/views/admin/dashboard.php');