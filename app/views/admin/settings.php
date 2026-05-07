<?php
// ============================================================
//  MediConnect BD — Admin Settings (Redesigned v3)
//  File : app/views/admin/settings.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_ADMIN);

$tab    = in_array($_GET['tab'] ?? '', ['general','payment','notification','security','maintenance']) ? $_GET['tab'] : 'general';
$flash  = null;
$errors = [];

db_run("CREATE TABLE IF NOT EXISTS app_settings (
    `key`        VARCHAR(100) PRIMARY KEY,
    `value`      TEXT,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function get_setting(string $key, string $default = ''): string {
    $v = db_value("SELECT `value` FROM app_settings WHERE `key` = ?", [$key]);
    return $v !== null ? $v : $default;
}
function save_settings(array $data): void {
    foreach ($data as $k => $v) {
        db_run("INSERT INTO app_settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)", [$k, $v]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'save_general') {
        $appName     = trim($_POST['app_name'] ?? '');
        $appUrl      = trim($_POST['app_url'] ?? '');
        $timezone    = trim($_POST['timezone'] ?? 'Asia/Dhaka');
        $platformFee = (int)($_POST['platform_fee'] ?? 10);
        $cancelMins  = (int)($_POST['cancel_before_mins'] ?? 60);
        $advanceDays = (int)($_POST['advance_book_days'] ?? 30);
        $slotMins    = (int)($_POST['default_slot_mins'] ?? 15);
        $mainMode    = isset($_POST['maintenance_mode']) ? '1' : '0';
        if (!$appName) $errors[] = 'App name খালি রাখা যাবে না।';
        if ($platformFee < 0 || $platformFee > 50) $errors[] = 'Platform fee ০–৫০% এর মধ্যে হতে হবে।';
        if (empty($errors)) {
            save_settings(['app_name'=>$appName,'app_url'=>$appUrl,'timezone'=>$timezone,'platform_fee'=>$platformFee,'cancel_before_mins'=>$cancelMins,'advance_book_days'=>$advanceDays,'default_slot_mins'=>$slotMins,'maintenance_mode'=>$mainMode]);
            set_flash('success', 'সাধারণ সেটিংস সফলভাবে সংরক্ষিত হয়েছে।');
            header('Location: settings.php?tab=general'); exit;
        }
    }
    if ($action === 'save_payment') {
        save_settings(['bkash_app_key'=>trim($_POST['bkash_app_key']??''),'bkash_app_secret'=>trim($_POST['bkash_app_secret']??''),'bkash_username'=>trim($_POST['bkash_username']??''),'bkash_password'=>trim($_POST['bkash_password']??''),'bkash_sandbox'=>isset($_POST['bkash_sandbox'])?'1':'0','nagad_merchant_id'=>trim($_POST['nagad_merchant_id']??''),'nagad_sandbox'=>isset($_POST['nagad_sandbox'])?'1':'0','ssl_store_id'=>trim($_POST['ssl_store_id']??''),'ssl_store_pass'=>trim($_POST['ssl_store_pass']??''),'ssl_sandbox'=>isset($_POST['ssl_sandbox'])?'1':'0']);
        set_flash('success', 'পেমেন্ট গেটওয়ে সেটিংস সংরক্ষিত হয়েছে।');
        header('Location: settings.php?tab=payment'); exit;
    }
    if ($action === 'save_notification') {
        save_settings(['mail_host'=>trim($_POST['mail_host']??''),'mail_port'=>(int)($_POST['mail_port']??587),'mail_username'=>trim($_POST['mail_username']??''),'mail_password'=>trim($_POST['mail_password']??''),'mail_from_name'=>trim($_POST['mail_from_name']??APP_NAME),'sms_api_key'=>trim($_POST['sms_api_key']??''),'sms_sender_id'=>trim($_POST['sms_sender_id']??''),'notif_appt_confirm'=>isset($_POST['notif_appt_confirm'])?'1':'0','notif_appt_remind'=>isset($_POST['notif_appt_remind'])?'1':'0','notif_payment'=>isset($_POST['notif_payment'])?'1':'0','notif_doctor_verify'=>isset($_POST['notif_doctor_verify'])?'1':'0']);
        set_flash('success', 'নোটিফিকেশন সেটিংস সংরক্ষিত হয়েছে।');
        header('Location: settings.php?tab=notification'); exit;
    }
    if ($action === 'save_security') {
        save_settings(['otp_expiry_mins'=>(int)($_POST['otp_expiry_mins']??10),'max_login_attempts'=>(int)($_POST['max_login_attempts']??5),'lockout_mins'=>(int)($_POST['lockout_mins']??15),'session_lifetime'=>(int)($_POST['session_lifetime']??120),'force_https'=>isset($_POST['force_https'])?'1':'0','two_factor_admin'=>isset($_POST['two_factor_admin'])?'1':'0']);
        set_flash('success', 'নিরাপত্তা সেটিংস সংরক্ষিত হয়েছে।');
        header('Location: settings.php?tab=security'); exit;
    }
    if ($action === 'clear_cache') {
        $tempDir = UPLOAD_PATH . '/temp';
        if (is_dir($tempDir)) { foreach (glob("$tempDir/*") as $f) { if (is_file($f)) @unlink($f); } }
        set_flash('success', 'ক্যাশ সফলভাবে পরিষ্কার করা হয়েছে।');
        header('Location: settings.php?tab=maintenance'); exit;
    }
    if ($action === 'clear_notifications') {
        $days = (int)($_POST['older_than_days'] ?? 30);
        db_run("DELETE FROM notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY) AND is_read = 1", [$days]);
        set_flash('success', "$days দিনের পুরনো পঠিত নোটিফিকেশন মুছে ফেলা হয়েছে।");
        header('Location: settings.php?tab=maintenance'); exit;
    }
}

if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

$s = [
    'app_name'=>get_setting('app_name',APP_NAME),'app_url'=>get_setting('app_url',APP_URL),
    'timezone'=>get_setting('timezone',APP_TIMEZONE),'platform_fee'=>get_setting('platform_fee',PLATFORM_FEE_PERCENT),
    'cancel_before_mins'=>get_setting('cancel_before_mins',CANCEL_BEFORE_MINS),
    'advance_book_days'=>get_setting('advance_book_days',ADVANCE_BOOK_DAYS),
    'default_slot_mins'=>get_setting('default_slot_mins',DEFAULT_SLOT_MINS),
    'maintenance_mode'=>get_setting('maintenance_mode','0'),
    'bkash_app_key'=>get_setting('bkash_app_key'),'bkash_app_secret'=>get_setting('bkash_app_secret'),
    'bkash_username'=>get_setting('bkash_username'),'bkash_password'=>get_setting('bkash_password'),
    'bkash_sandbox'=>get_setting('bkash_sandbox','1'),
    'nagad_merchant_id'=>get_setting('nagad_merchant_id'),'nagad_sandbox'=>get_setting('nagad_sandbox','1'),
    'ssl_store_id'=>get_setting('ssl_store_id'),'ssl_store_pass'=>get_setting('ssl_store_pass'),
    'ssl_sandbox'=>get_setting('ssl_sandbox','1'),
    'mail_host'=>get_setting('mail_host',MAIL_HOST),'mail_port'=>get_setting('mail_port',MAIL_PORT),
    'mail_username'=>get_setting('mail_username',MAIL_USERNAME),'mail_password'=>get_setting('mail_password'),
    'mail_from_name'=>get_setting('mail_from_name',APP_NAME),
    'sms_api_key'=>get_setting('sms_api_key'),'sms_sender_id'=>get_setting('sms_sender_id'),
    'notif_appt_confirm'=>get_setting('notif_appt_confirm','1'),'notif_appt_remind'=>get_setting('notif_appt_remind','1'),
    'notif_payment'=>get_setting('notif_payment','1'),'notif_doctor_verify'=>get_setting('notif_doctor_verify','1'),
    'otp_expiry_mins'=>get_setting('otp_expiry_mins','10'),'max_login_attempts'=>get_setting('max_login_attempts','5'),
    'lockout_mins'=>get_setting('lockout_mins','15'),'session_lifetime'=>get_setting('session_lifetime','120'),
    'force_https'=>get_setting('force_https','0'),'two_factor_admin'=>get_setting('two_factor_admin','0'),
];

$totalNotifs = (int) db_value("SELECT COUNT(*) FROM notifications");
$readNotifs  = (int) db_value("SELECT COUNT(*) FROM notifications WHERE is_read=1");
$totalFiles  = 0;
if (is_dir(UPLOAD_PATH)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_PATH, FilesystemIterator::SKIP_DOTS)) as $f) $totalFiles++;
}
$csrf      = csrf_token();
$timezones = DateTimeZone::listIdentifiers(DateTimeZone::ASIA);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>সিস্টেম সেটিংস — <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
<link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
<style>
/* ════════════════════════════════════════
   DESIGN TOKENS
════════════════════════════════════════ */
:root {
  --bg:       #eef2fa;
  --surf:     #ffffff;
  --surf-2:   #f7f9ff;
  --border:   #e2e8f5;
  --border-l: #eef2fb;

  --ink:      #0b1424;
  --ink-2:    #2c3d5b;
  --muted:    #64748b;
  --muted-l:  #9bb0cc;

  --blue:     #1a56db;
  --blue-d:   #1341a3;
  --blue-xs:  #eef3ff;
  --blue-s:   #dbeafe;
  --teal:     #0891b2;
  --teal-s:   #e0f7fb;
  --green:    #059669;
  --green-s:  #d1fae5;
  --amber:    #d97706;
  --amber-s:  #fef3c7;
  --rose:     #e11d48;
  --rose-s:   #ffe4e6;
  --violet:   #7c3aed;
  --violet-s: #ede9fe;
  --slate:    #475569;

  --r:        14px;
  --r-lg:     20px;
  --r-xl:     26px;
  --sh:       0 2px 12px rgba(11,20,36,.06);
  --sh-md:    0 6px 28px rgba(11,20,36,.10);
  --tr:       all .2s cubic-bezier(.4,0,.2,1);

  --font-bn:  'Hind Siliguri', sans-serif;
  --font-en:  'Plus Jakarta Sans', sans-serif;
  --font-mono:'JetBrains Mono', monospace;
}

*, *::before, *::after { box-sizing: border-box; }
body { font-family: var(--font-bn); background: var(--bg); color: var(--ink); -webkit-font-smoothing: antialiased; }

/* ════════════════════════════════════════
   LAYOUT
════════════════════════════════════════ */
.st-wrap {
  max-width: 1320px;
  margin: 0 auto;
  padding: 28px 20px 64px;
  display: grid;
  grid-template-columns: 260px 1fr;
  gap: 24px;
  align-items: start;
}
@media (max-width: 991px) {
  .st-wrap { grid-template-columns: 1fr; }
}

/* ════════════════════════════════════════
   PAGE HEADER (full-width above grid)
════════════════════════════════════════ */
.st-header {
  max-width: 1320px;
  margin: 0 auto 20px;
  padding: 0 20px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  animation: fadeUp .4s ease;
}
.st-title {
  font-family: var(--font-en);
  font-size: 1.55rem;
  font-weight: 800;
  color: var(--ink);
  letter-spacing: -.5px;
  display: flex; align-items: center; gap: 12px;
  margin: 0;
}
.st-title-icon {
  width: 42px; height: 42px;
  background: linear-gradient(135deg, var(--blue), var(--teal));
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: .95rem;
  box-shadow: 0 6px 18px rgba(26,86,219,.28);
}
.st-subtitle { font-family: var(--font-bn); color: var(--muted); font-size: .88rem; margin: 3px 0 0; }

/* ════════════════════════════════════════
   SIDEBAR NAV
════════════════════════════════════════ */
.st-sidenav {
  background: var(--surf);
  border-radius: var(--r-lg);
  border: 1.5px solid var(--border-l);
  box-shadow: var(--sh);
  overflow: hidden;
  position: sticky;
  top: 24px;
  animation: fadeUp .4s ease .05s both;
}
.st-nav-group {
  padding: 10px 0 4px;
}
.st-nav-group + .st-nav-group { border-top: 1.5px solid var(--border-l); }
.st-nav-label {
  padding: 6px 20px 4px;
  font-family: var(--font-bn);
  font-size: .7rem;
  font-weight: 700;
  letter-spacing: 1.1px;
  text-transform: uppercase;
  color: var(--muted-l);
}
.st-nav-link {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 20px;
  text-decoration: none;
  color: var(--muted);
  font-family: var(--font-bn);
  font-size: .88rem;
  font-weight: 500;
  transition: var(--tr);
  border-left: 3px solid transparent;
  position: relative;
}
.st-nav-link:hover { background: var(--surf-2); color: var(--blue); }
.st-nav-link.active {
  background: var(--blue-xs);
  color: var(--blue);
  border-left-color: var(--blue);
  font-weight: 700;
}
.st-nav-link i { width: 18px; text-align: center; font-size: .85rem; }
.st-nav-link .nav-badge {
  margin-left: auto;
  background: var(--rose-s); color: var(--rose);
  font-size: .68rem; font-weight: 700;
  padding: 2px 7px; border-radius: 50px;
  font-family: var(--font-en);
}

/* ════════════════════════════════════════
   MAIN PANEL
════════════════════════════════════════ */
.st-panel {
  background: var(--surf);
  border-radius: var(--r-lg);
  border: 1.5px solid var(--border-l);
  box-shadow: var(--sh);
  overflow: hidden;
  animation: fadeUp .4s ease .08s both;
}
.st-panel-head {
  padding: 24px 28px 18px;
  border-bottom: 1.5px solid var(--border-l);
  background: linear-gradient(135deg, var(--blue-xs) 0%, var(--surf) 60%);
}
.st-panel-title {
  font-family: var(--font-bn);
  font-size: 1.1rem;
  font-weight: 700;
  color: var(--ink);
  display: flex; align-items: center; gap: 10px;
  margin: 0 0 4px;
}
.st-panel-title .pt-icon {
  width: 34px; height: 34px;
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  font-size: .85rem; color: #fff;
}
.st-panel-desc {
  font-family: var(--font-bn);
  color: var(--muted);
  font-size: .85rem;
  margin: 0;
  padding-left: 44px;
}
.st-panel-body { padding: 28px 28px 20px; }

/* ════════════════════════════════════════
   FORM SECTIONS
════════════════════════════════════════ */
.form-section { margin-bottom: 28px; }
.form-section:last-of-type { margin-bottom: 0; }

.section-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 14px;
  background: var(--surf-2);
  border: 1.5px solid var(--border);
  border-radius: 10px;
  margin-bottom: 18px;
}
.section-head-icon {
  width: 30px; height: 30px;
  border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  font-size: .78rem; color: #fff; flex-shrink: 0;
}
.section-head-text .sh-title {
  font-family: var(--font-bn);
  font-size: .82rem;
  font-weight: 700;
  letter-spacing: .5px;
  text-transform: uppercase;
  color: var(--ink-2);
  line-height: 1.2;
}
.section-head-text .sh-desc {
  font-family: var(--font-bn);
  font-size: .76rem;
  color: var(--muted);
  margin-top: 2px;
}

.form-row-2 {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 18px;
  margin-bottom: 18px;
}
.form-row-1 { margin-bottom: 18px; }
@media (max-width: 640px) { .form-row-2 { grid-template-columns: 1fr; } }

.fg { display: flex; flex-direction: column; gap: 5px; }
.fg label {
  font-family: var(--font-bn);
  font-size: .82rem;
  font-weight: 700;
  color: var(--ink-2);
}
.fg label .req { color: var(--rose); margin-left: 2px; }
.fg .hint {
  font-family: var(--font-bn);
  font-size: .75rem;
  color: var(--muted-l);
  line-height: 1.4;
}

/* ── Inputs ── */
.st-input, .st-select {
  border: 1.5px solid var(--border);
  border-radius: 10px;
  padding: 9px 14px;
  font-family: var(--font-bn);
  font-size: .88rem;
  color: var(--ink);
  background: var(--bg);
  width: 100%;
  transition: var(--tr);
  outline: none;
}
.st-select {
  appearance: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='%2394a3b8'%3E%3Cpath fill-rule='evenodd' d='M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 12px center;
  background-size: 18px;
  padding-right: 36px;
}
.st-input:focus, .st-select:focus {
  border-color: var(--blue);
  background: var(--surf);
  box-shadow: 0 0 0 4px rgba(26,86,219,.1);
}
.st-input::placeholder { color: var(--muted-l); }
.st-input.compact { max-width: 160px; }

/* ── Toggle Switch ── */
.toggle-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 14px 16px;
  border: 1.5px solid var(--border);
  border-radius: 12px;
  margin-bottom: 10px;
  transition: var(--tr);
  background: var(--surf);
}
.toggle-row:hover { background: var(--surf-2); border-color: var(--blue-s); }
.toggle-row:last-child { margin-bottom: 0; }
.tr-info .tr-name {
  font-family: var(--font-bn);
  font-size: .9rem;
  font-weight: 700;
  color: var(--ink);
}
.tr-info .tr-desc {
  font-family: var(--font-bn);
  font-size: .78rem;
  color: var(--muted);
  margin-top: 3px;
}
.toggle-sw { position: relative; width: 48px; height: 27px; flex-shrink: 0; }
.toggle-sw input { opacity: 0; width: 0; height: 0; }
.toggle-track {
  position: absolute; inset: 0;
  background: #d1d5db;
  border-radius: 99px;
  cursor: pointer;
  transition: background .3s;
}
.toggle-track::before {
  content: '';
  position: absolute;
  width: 21px; height: 21px;
  left: 3px; bottom: 3px;
  background: #fff;
  border-radius: 50%;
  transition: transform .3s;
  box-shadow: 0 1px 4px rgba(0,0,0,.18);
}
.toggle-sw input:checked + .toggle-track { background: var(--blue); }
.toggle-sw input:checked + .toggle-track::before { transform: translateX(21px); }
.danger-sw .toggle-sw input:checked + .toggle-track { background: var(--rose); }

/* ── Warning Box ── */
.warn-box {
  background: #fffbeb;
  border: 1.5px solid #fde68a;
  border-radius: 12px;
  padding: 12px 16px;
  display: flex; align-items: flex-start; gap: 10px;
  margin-bottom: 14px;
}
.warn-box i { color: var(--amber); margin-top: 2px; flex-shrink: 0; }
.warn-box p { font-family: var(--font-bn); font-size: .83rem; color: #92400e; margin: 0; line-height: 1.5; }

/* ── Save Bar ── */
.save-bar {
  display: flex; justify-content: flex-end; align-items: center;
  gap: 10px;
  padding: 18px 28px;
  border-top: 1.5px solid var(--border-l);
  background: var(--surf-2);
  margin-top: 8px;
}
.btn-save {
  background: linear-gradient(135deg, var(--blue), var(--teal));
  color: #fff; border: none;
  border-radius: 50px; padding: 10px 28px;
  font-family: var(--font-bn); font-size: .9rem; font-weight: 700;
  cursor: pointer; transition: var(--tr);
  display: inline-flex; align-items: center; gap: 8px;
  box-shadow: 0 4px 14px rgba(26,86,219,.3);
}
.btn-save:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(26,86,219,.4); }
.btn-save:active { transform: scale(.98); }
.save-note { font-family: var(--font-bn); font-size: .78rem; color: var(--muted); }

/* ════════════════════════════════════════
   MAINTENANCE
════════════════════════════════════════ */
.maint-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}
.maint-stat {
  background: var(--surf-2);
  border: 1.5px solid var(--border);
  border-radius: var(--r);
  padding: 18px 20px;
  transition: var(--tr);
}
.maint-stat:hover { border-color: var(--blue-s); box-shadow: var(--sh); }
.maint-stat .ms-val {
  font-family: var(--font-en); font-size: 1.8rem; font-weight: 800;
  color: var(--ink); line-height: 1; margin-bottom: 4px;
}
.maint-stat .ms-label { font-family: var(--font-bn); font-size: .8rem; color: var(--muted); font-weight: 600; }
.maint-stat .ms-sub   { font-family: var(--font-bn); font-size: .75rem; color: var(--muted-l); margin-top: 3px; }

.action-card {
  border: 1.5px solid var(--border);
  border-radius: var(--r);
  padding: 20px 22px;
  margin-bottom: 14px;
  transition: var(--tr);
}
.action-card:hover { border-color: var(--blue-s); box-shadow: var(--sh); }
.action-card.warn-card { border-color: #fde68a; background: #fffbeb; }
.action-card .ac-title {
  font-family: var(--font-bn); font-size: .92rem; font-weight: 700;
  color: var(--ink); margin-bottom: 4px;
  display: flex; align-items: center; gap: 8px;
}
.action-card .ac-desc { font-family: var(--font-bn); font-size: .82rem; color: var(--muted); margin-bottom: 14px; line-height: 1.5; }

.btn-teal {
  background: linear-gradient(135deg, var(--teal), var(--green));
  color: #fff; border: none;
  border-radius: 50px; padding: 9px 22px;
  font-family: var(--font-bn); font-size: .85rem; font-weight: 700;
  cursor: pointer; transition: var(--tr);
  display: inline-flex; align-items: center; gap: 7px;
  box-shadow: 0 4px 12px rgba(8,145,178,.25);
}
.btn-teal:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(8,145,178,.35); }

.btn-danger {
  background: linear-gradient(135deg, #f97316, var(--rose));
  color: #fff; border: none;
  border-radius: 50px; padding: 9px 22px;
  font-family: var(--font-bn); font-size: .85rem; font-weight: 700;
  cursor: pointer; transition: var(--tr);
  display: inline-flex; align-items: center; gap: 7px;
  box-shadow: 0 4px 12px rgba(225,29,72,.25);
}
.btn-danger:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(225,29,72,.35); }

.sys-info-table { width: 100%; border-collapse: collapse; }
.sys-info-table tr { border-bottom: 1px solid var(--border-l); }
.sys-info-table tr:last-child { border-bottom: none; }
.sys-info-table td { padding: 10px 0; font-size: .85rem; }
.sys-info-table td:first-child { font-family: var(--font-bn); color: var(--muted); font-weight: 600; }
.sys-info-table td:last-child  { font-family: var(--font-mono); font-weight: 600; color: var(--ink); text-align: right; }

/* ════════════════════════════════════════
   FLASH ALERT
════════════════════════════════════════ */
.st-flash {
  max-width: 1320px; margin: 0 auto 16px; padding: 0 20px;
}
.flash-inner {
  display: flex; align-items: center; gap: 12px;
  padding: 13px 18px; border-radius: var(--r);
  font-family: var(--font-bn); font-size: .9rem; font-weight: 600;
  animation: slideDown .3s ease;
}
.flash-inner.success { background: var(--green-s); color: #065f46; border: 1.5px solid #a7f3d0; }
.flash-inner.danger  { background: var(--rose-s);  color: #9f1239; border: 1.5px solid #fecdd3; }
.flash-inner.error   { background: var(--rose-s);  color: #9f1239; border: 1.5px solid #fecdd3; }

/* ════════════════════════════════════════
   MOBILE NAV
════════════════════════════════════════ */
.mobile-nav-scroll {
  display: none;
  overflow-x: auto; -webkit-overflow-scrolling: touch;
  padding: 0 20px 12px;
  max-width: 1320px; margin: 0 auto;
  gap: 8px;
  scrollbar-width: none;
}
.mobile-nav-scroll::-webkit-scrollbar { display: none; }
.mob-pill {
  display: inline-flex; align-items: center; gap: 7px;
  padding: 9px 18px; border-radius: 50px; white-space: nowrap;
  text-decoration: none; font-family: var(--font-bn); font-size: .83rem; font-weight: 600;
  border: 1.5px solid var(--border); background: var(--surf); color: var(--muted);
  transition: var(--tr); flex-shrink: 0;
}
.mob-pill:hover { color: var(--blue); border-color: var(--blue-s); background: var(--blue-xs); }
.mob-pill.active { background: linear-gradient(135deg, var(--blue), var(--teal)); border-color: transparent; color: #fff; box-shadow: 0 4px 14px rgba(26,86,219,.3); }
@media (max-width: 991px) {
  .mobile-nav-scroll { display: flex; }
  .st-sidenav { display: none; }
  .st-wrap { gap: 0; }
}

/* ════════════════════════════════════════
   ANIMATIONS
════════════════════════════════════════ */
@keyframes fadeUp    { from { opacity:0; transform:translateY(16px) } to { opacity:1; transform:translateY(0) } }
@keyframes slideDown { from { opacity:0; transform:translateY(-8px) } to { opacity:1; transform:translateY(0) } }
</style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<!-- Page Header -->
<div class="st-header" style="margin-top:24px">
  <div>
    <h1 class="st-title">
      <div class="st-title-icon"><i class="fa-solid fa-gear"></i></div>
      সিস্টেম সেটিংস
    </h1>
    <p class="st-subtitle">প্ল্যাটফর্ম কনফিগারেশন, পেমেন্ট গেটওয়ে ও নিরাপত্তা</p>
  </div>
  <?php if ($s['maintenance_mode'] === '1'): ?>
    <div style="display:flex;align-items:center;gap:8px;padding:8px 18px;background:#fee2e2;border:1.5px solid #fecaca;border-radius:50px;font-family:var(--font-bn);font-size:.82rem;font-weight:700;color:#dc2626">
      <i class="fa-solid fa-triangle-exclamation"></i> মেইনটেন্যান্স মোড চালু
    </div>
  <?php endif; ?>
</div>

<!-- Flash -->
<?php if ($flash): ?>
  <div class="st-flash">
    <div class="flash-inner <?= $flash['type'] === 'error' ? 'danger' : h($flash['type']) ?>">
      <i class="fa-solid fa-<?= $flash['type'] === 'success' ? 'circle-check' : 'circle-exclamation' ?>"></i>
      <?= h($flash['message']) ?>
      <button onclick="this.parentElement.parentElement.remove()" style="margin-left:auto;background:none;border:none;cursor:pointer;opacity:.5;font-size:1rem"><i class="fa-solid fa-xmark"></i></button>
    </div>
  </div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="st-flash">
    <div class="flash-inner danger">
      <i class="fa-solid fa-circle-exclamation"></i>
      <?= implode(' ', array_map('h', $errors)) ?>
    </div>
  </div>
<?php endif; ?>

<!-- Mobile Nav Pills -->
<div class="mobile-nav-scroll">
  <?php
  $navItems = [
    'general'      => ['icon'=>'fa-sliders',       'label'=>'সাধারণ'],
    'payment'      => ['icon'=>'fa-credit-card',    'label'=>'পেমেন্ট'],
    'notification' => ['icon'=>'fa-bell',           'label'=>'নোটিফিকেশন'],
    'security'     => ['icon'=>'fa-shield-halved',  'label'=>'নিরাপত্তা'],
    'maintenance'  => ['icon'=>'fa-wrench',         'label'=>'রক্ষণাবেক্ষণ'],
  ];
  foreach ($navItems as $key => $item): ?>
    <a href="?tab=<?= $key ?>" class="mob-pill <?= $tab === $key ? 'active' : '' ?>">
      <i class="fa-solid <?= $item['icon'] ?>"></i> <?= $item['label'] ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Main Layout -->
<div class="st-wrap">

  <!-- Sidebar Nav -->
  <aside class="st-sidenav">
    <div class="st-nav-group">
      <div class="st-nav-label">কনফিগারেশন</div>
      <a href="?tab=general"      class="st-nav-link <?= $tab==='general'      ? 'active' : '' ?>"><i class="fa-solid fa-sliders"></i> সাধারণ সেটিংস</a>
      <a href="?tab=payment"      class="st-nav-link <?= $tab==='payment'      ? 'active' : '' ?>"><i class="fa-solid fa-credit-card"></i> পেমেন্ট গেটওয়ে</a>
      <a href="?tab=notification" class="st-nav-link <?= $tab==='notification' ? 'active' : '' ?>"><i class="fa-solid fa-bell"></i> নোটিফিকেশন</a>
    </div>
    <div class="st-nav-group">
      <div class="st-nav-label">সিস্টেম</div>
      <a href="?tab=security"     class="st-nav-link <?= $tab==='security'     ? 'active' : '' ?>"><i class="fa-solid fa-shield-halved"></i> নিরাপত্তা</a>
      <a href="?tab=maintenance"  class="st-nav-link <?= $tab==='maintenance'  ? 'active' : '' ?>"><i class="fa-solid fa-wrench"></i> রক্ষণাবেক্ষণ</a>
    </div>
    <div class="st-nav-group" style="padding:12px 20px">
      <div style="background:var(--surf-2);border:1.5px solid var(--border);border-radius:10px;padding:12px 14px">
        <div style="font-family:var(--font-mono);font-size:.72rem;color:var(--muted-l);margin-bottom:4px">VERSION</div>
        <div style="font-family:var(--font-en);font-size:.95rem;font-weight:700;color:var(--ink)"><?= APP_VERSION ?></div>
        <div style="font-family:var(--font-bn);font-size:.74rem;color:var(--muted);margin-top:2px">PHP <?= PHP_MAJOR_VERSION ?>.<?= PHP_MINOR_VERSION ?></div>
      </div>
    </div>
  </aside>

  <!-- Panel -->
  <div class="st-panel">

    <?php /* ══════════ GENERAL ══════════ */ if ($tab === 'general'): ?>
    <div class="st-panel-head">
      <div class="st-panel-title">
        <div class="pt-icon" style="background:linear-gradient(135deg,var(--blue),var(--teal))"><i class="fa-solid fa-sliders"></i></div>
        সাধারণ সেটিংস
      </div>
      <p class="st-panel-desc">প্ল্যাটফর্মের মূল তথ্য ও বুকিং সংক্রান্ত কনফিগারেশন</p>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="save_general">
      <div class="st-panel-body">

        <!-- App Info -->
        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,var(--blue),#6366f1)"><i class="fa-solid fa-circle-info"></i></div>
            <div class="section-head-text">
              <div class="sh-title">অ্যাপ তথ্য</div>
              <div class="sh-desc">নাম, URL ও টাইমজোন</div>
            </div>
          </div>
          <div class="form-row-2">
            <div class="fg">
              <label>অ্যাপ নাম <span class="req">*</span></label>
              <input type="text" name="app_name" class="st-input" value="<?= h($s['app_name']) ?>" required placeholder="MediConnect BD">
            </div>
            <div class="fg">
              <label>অ্যাপ URL</label>
              <input type="url" name="app_url" class="st-input" value="<?= h($s['app_url']) ?>" placeholder="https://yourdomain.com">
            </div>
          </div>
          <div class="form-row-2">
            <div class="fg">
              <label>টাইমজোন</label>
              <select name="timezone" class="st-select">
                <?php foreach ($timezones as $tz): ?>
                  <option value="<?= h($tz) ?>" <?= $s['timezone']===$tz ? 'selected' : '' ?>><?= h($tz) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="fg">
              <label>প্ল্যাটফর্ম কমিশন (%)</label>
              <input type="number" name="platform_fee" class="st-input compact" value="<?= h($s['platform_fee']) ?>" min="0" max="50" step="1">
              <span class="hint">প্রতিটি অ্যাপয়েন্টমেন্টে প্ল্যাটফর্মের কমিশনের শতকরা হার</span>
            </div>
          </div>
        </div>

        <!-- Booking Config -->
        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,var(--teal),var(--green))"><i class="fa-solid fa-calendar-days"></i></div>
            <div class="section-head-text">
              <div class="sh-title">বুকিং কনফিগারেশন</div>
              <div class="sh-desc">স্লট, সময় ও বাতিলের নিয়ম</div>
            </div>
          </div>
          <div class="form-row-2">
            <div class="fg">
              <label>ডিফল্ট স্লট সময় (মিনিট)</label>
              <input type="number" name="default_slot_mins" class="st-input compact" value="<?= h($s['default_slot_mins']) ?>" min="5" max="120" step="5">
            </div>
            <div class="fg">
              <label>অগ্রিম বুকিং দিন</label>
              <input type="number" name="advance_book_days" class="st-input compact" value="<?= h($s['advance_book_days']) ?>" min="1" max="90">
              <span class="hint">কত দিন আগে অ্যাপয়েন্টমেন্ট নেওয়া যাবে</span>
            </div>
          </div>
          <div class="form-row-2">
            <div class="fg">
              <label>বাতিলের সময়সীমা (মিনিট)</label>
              <input type="number" name="cancel_before_mins" class="st-input compact" value="<?= h($s['cancel_before_mins']) ?>" min="0" max="1440">
              <span class="hint">অ্যাপয়েন্টমেন্টের কত মিনিট আগে পর্যন্ত বাতিল করা যাবে</span>
            </div>
          </div>
        </div>

        <!-- Maintenance Mode -->
        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,#f97316,var(--rose))"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div class="section-head-text">
              <div class="sh-title">মেইনটেন্যান্স মোড</div>
              <div class="sh-desc">সাইট সাময়িক বন্ধ রাখুন</div>
            </div>
          </div>
          <div class="warn-box">
            <i class="fa-solid fa-circle-exclamation"></i>
            <p>মেইনটেন্যান্স মোড চালু করলে সাধারণ ব্যবহারকারীরা সাইটে প্রবেশ করতে পারবেন না। শুধুমাত্র অ্যাডমিন দেখতে পারবেন।</p>
          </div>
          <div class="toggle-row danger-sw">
            <div class="tr-info">
              <div class="tr-name">মেইনটেন্যান্স মোড</div>
              <div class="tr-desc">চালু করলে সকল ব্যবহারকারীর জন্য সাইট বন্ধ থাকবে</div>
            </div>
            <label class="toggle-sw">
              <input type="checkbox" name="maintenance_mode" <?= $s['maintenance_mode']==='1' ? 'checked' : '' ?>>
              <span class="toggle-track"></span>
            </label>
          </div>
        </div>

        <!-- Version Info -->
        <div style="background:var(--surf-2);border:1.5px solid var(--border);border-radius:12px;padding:16px 18px;margin-top:4px">
          <div style="font-family:var(--font-bn);font-size:.75rem;font-weight:700;color:var(--muted-l);letter-spacing:.8px;text-transform:uppercase;margin-bottom:10px">সিস্টেম তথ্য</div>
          <table class="sys-info-table">
            <tr><td>App Version</td><td><?= APP_VERSION ?></td></tr>
            <tr><td>PHP Version</td><td><?= PHP_VERSION ?></td></tr>
            <tr><td>Web Server</td><td><?= $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown' ?></td></tr>
            <tr><td>Database</td><td>MySQL / MariaDB</td></tr>
          </table>
        </div>

      </div>
      <div class="save-bar">
        <span class="save-note"><i class="fa-solid fa-lock" style="color:var(--green)"></i> সব পরিবর্তন নিরাপদে সংরক্ষিত হবে</span>
        <button type="submit" class="btn-save"><i class="fa-solid fa-floppy-disk"></i> সেটিংস সংরক্ষণ করুন</button>
      </div>
    </form>

    <?php /* ══════════ PAYMENT ══════════ */ elseif ($tab === 'payment'): ?>
    <div class="st-panel-head">
      <div class="st-panel-title">
        <div class="pt-icon" style="background:linear-gradient(135deg,var(--violet),#a855f7)"><i class="fa-solid fa-credit-card"></i></div>
        পেমেন্ট গেটওয়ে
      </div>
      <p class="st-panel-desc">bKash, Nagad ও SSLCommerz-এর API credentials</p>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="save_payment">
      <div class="st-panel-body">

        <!-- bKash -->
        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,#e31d1c,#f87171)"><i class="fa-solid fa-mobile-screen-button"></i></div>
            <div class="section-head-text"><div class="sh-title">bKash Tokenized</div><div class="sh-desc">bKash পেমেন্ট গেটওয়ে API</div></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>App Key</label><input type="text" name="bkash_app_key" class="st-input" value="<?= h($s['bkash_app_key']) ?>" placeholder="bkash_app_key"></div>
            <div class="fg"><label>App Secret</label><input type="password" name="bkash_app_secret" class="st-input" value="<?= h($s['bkash_app_secret']) ?>" placeholder="••••••••"></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>Username</label><input type="text" name="bkash_username" class="st-input" value="<?= h($s['bkash_username']) ?>" placeholder="bkash_username"></div>
            <div class="fg"><label>Password</label><input type="password" name="bkash_password" class="st-input" value="<?= h($s['bkash_password']) ?>" placeholder="••••••••"></div>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">Sandbox মোড</div><div class="tr-desc">চালু থাকলে টেস্ট পেমেন্ট হবে, আসল টাকা কাটবে না</div></div>
            <label class="toggle-sw"><input type="checkbox" name="bkash_sandbox" <?= $s['bkash_sandbox']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
        </div>

        <!-- Nagad -->
        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,#f06322,#fbbf24)"><i class="fa-solid fa-wallet"></i></div>
            <div class="section-head-text"><div class="sh-title">Nagad</div><div class="sh-desc">Nagad পেমেন্ট গেটওয়ে API</div></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>Merchant ID</label><input type="text" name="nagad_merchant_id" class="st-input" value="<?= h($s['nagad_merchant_id']) ?>" placeholder="nagad_merchant_id"></div>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">Sandbox মোড</div><div class="tr-desc">Nagad টেস্ট এনভায়রনমেন্ট ব্যবহার করুন</div></div>
            <label class="toggle-sw"><input type="checkbox" name="nagad_sandbox" <?= $s['nagad_sandbox']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
        </div>

        <!-- SSLCommerz -->
        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,#1a6bbf,var(--teal))"><i class="fa-solid fa-shield-check"></i></div>
            <div class="section-head-text"><div class="sh-title">SSLCommerz (কার্ড পেমেন্ট)</div><div class="sh-desc">ডেবিট / ক্রেডিট কার্ড গেটওয়ে</div></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>Store ID</label><input type="text" name="ssl_store_id" class="st-input" value="<?= h($s['ssl_store_id']) ?>" placeholder="ssl_store_id"></div>
            <div class="fg"><label>Store Password</label><input type="password" name="ssl_store_pass" class="st-input" value="<?= h($s['ssl_store_pass']) ?>" placeholder="••••••••"></div>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">Sandbox মোড</div><div class="tr-desc">SSLCommerz টেস্ট এনভায়রনমেন্ট ব্যবহার করুন</div></div>
            <label class="toggle-sw"><input type="checkbox" name="ssl_sandbox" <?= $s['ssl_sandbox']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
        </div>

      </div>
      <div class="save-bar">
        <span class="save-note"><i class="fa-solid fa-lock" style="color:var(--green)"></i> API credentials এনক্রিপ্টেড সংরক্ষিত হবে</span>
        <button type="submit" class="btn-save"><i class="fa-solid fa-floppy-disk"></i> পেমেন্ট সেটিংস সংরক্ষণ</button>
      </div>
    </form>

    <?php /* ══════════ NOTIFICATION ══════════ */ elseif ($tab === 'notification'): ?>
    <div class="st-panel-head">
      <div class="st-panel-title">
        <div class="pt-icon" style="background:linear-gradient(135deg,var(--amber),#f59e0b)"><i class="fa-solid fa-bell"></i></div>
        নোটিফিকেশন সেটিংস
      </div>
      <p class="st-panel-desc">ইমেইল (SMTP) ও SMS নোটিফিকেশন কনফিগারেশন</p>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="save_notification">
      <div class="st-panel-body">

        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,#0ea5e9,var(--blue))"><i class="fa-solid fa-envelope"></i></div>
            <div class="section-head-text"><div class="sh-title">ইমেইল (SMTP) কনফিগারেশন</div><div class="sh-desc">ইমেইল পাঠানোর সার্ভার তথ্য</div></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>SMTP Host</label><input type="text" name="mail_host" class="st-input" value="<?= h($s['mail_host']) ?>" placeholder="smtp.gmail.com"></div>
            <div class="fg"><label>SMTP Port</label><input type="number" name="mail_port" class="st-input compact" value="<?= h($s['mail_port']) ?>" placeholder="587"></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>ইমেইল / Username</label><input type="email" name="mail_username" class="st-input" value="<?= h($s['mail_username']) ?>" placeholder="your@gmail.com"></div>
            <div class="fg"><label>App Password</label><input type="password" name="mail_password" class="st-input" value="<?= h($s['mail_password']) ?>" placeholder="Gmail App Password"><span class="hint">Gmail: Google Account → Security → App Passwords থেকে তৈরি করুন</span></div>
          </div>
          <div class="form-row-1">
            <div class="fg"><label>প্রেরকের নাম</label><input type="text" name="mail_from_name" class="st-input" value="<?= h($s['mail_from_name']) ?>" placeholder="MediConnect BD" style="max-width:320px"></div>
          </div>
        </div>

        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,var(--green),#10b981)"><i class="fa-solid fa-mobile-screen"></i></div>
            <div class="section-head-text"><div class="sh-title">SMS কনফিগারেশন</div><div class="sh-desc">SMS পাঠানোর API তথ্য</div></div>
          </div>
          <div class="form-row-2">
            <div class="fg"><label>SMS API Key</label><input type="text" name="sms_api_key" class="st-input" value="<?= h($s['sms_api_key']) ?>" placeholder="BulkSMS / SSL API Key"></div>
            <div class="fg"><label>Sender ID</label><input type="text" name="sms_sender_id" class="st-input" value="<?= h($s['sms_sender_id']) ?>" placeholder="MediCon"></div>
          </div>
        </div>

        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,var(--violet),#a855f7)"><i class="fa-solid fa-toggle-on"></i></div>
            <div class="section-head-text"><div class="sh-title">নোটিফিকেশন ট্রিগার</div><div class="sh-desc">কোন ইভেন্টে নোটিফিকেশন পাঠাবে</div></div>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">অ্যাপয়েন্টমেন্ট নিশ্চিতকরণ</div><div class="tr-desc">বুকিং নিশ্চিত হলে রোগী ও ডাক্তারকে ইমেইল/SMS পাঠাবে</div></div>
            <label class="toggle-sw"><input type="checkbox" name="notif_appt_confirm" <?= $s['notif_appt_confirm']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">অ্যাপয়েন্টমেন্ট রিমাইন্ডার</div><div class="tr-desc">অ্যাপয়েন্টমেন্টের ৩০ মিনিট আগে রিমাইন্ডার পাঠাবে</div></div>
            <label class="toggle-sw"><input type="checkbox" name="notif_appt_remind" <?= $s['notif_appt_remind']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">পেমেন্ট নোটিফিকেশন</div><div class="tr-desc">সফল পেমেন্টের পর রসিদ ইমেইল পাঠাবে</div></div>
            <label class="toggle-sw"><input type="checkbox" name="notif_payment" <?= $s['notif_payment']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">ডাক্তার যাচাই সতর্কতা</div><div class="tr-desc">নতুন ডাক্তার নিবন্ধন হলে অ্যাডমিনকে জানাবে</div></div>
            <label class="toggle-sw"><input type="checkbox" name="notif_doctor_verify" <?= $s['notif_doctor_verify']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
        </div>

      </div>
      <div class="save-bar">
        <button type="submit" class="btn-save"><i class="fa-solid fa-floppy-disk"></i> নোটিফিকেশন সেটিংস সংরক্ষণ</button>
      </div>
    </form>

    <?php /* ══════════ SECURITY ══════════ */ elseif ($tab === 'security'): ?>
    <div class="st-panel-head">
      <div class="st-panel-title">
        <div class="pt-icon" style="background:linear-gradient(135deg,var(--green),#10b981)"><i class="fa-solid fa-shield-halved"></i></div>
        নিরাপত্তা সেটিংস
      </div>
      <p class="st-panel-desc">OTP, লগইন সুরক্ষা ও সেশন কনফিগারেশন</p>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="save_security">
      <div class="st-panel-body">

        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,#6366f1,var(--violet))"><i class="fa-solid fa-key"></i></div>
            <div class="section-head-text"><div class="sh-title">OTP ও লগইন সুরক্ষা</div><div class="sh-desc">ব্যর্থ লগইন ও অ্যাকাউন্ট লক</div></div>
          </div>
          <div class="form-row-2">
            <div class="fg">
              <label>OTP মেয়াদ (মিনিট)</label>
              <input type="number" name="otp_expiry_mins" class="st-input compact" value="<?= h($s['otp_expiry_mins']) ?>" min="1" max="60">
              <span class="hint">OTP কত মিনিট পর্যন্ত কার্যকর থাকবে</span>
            </div>
            <div class="fg">
              <label>সর্বোচ্চ লগইন চেষ্টা</label>
              <input type="number" name="max_login_attempts" class="st-input compact" value="<?= h($s['max_login_attempts']) ?>" min="1" max="20">
              <span class="hint">কতবার ব্যর্থ হলে অ্যাকাউন্ট লক হবে</span>
            </div>
          </div>
          <div class="form-row-2">
            <div class="fg">
              <label>লক সময়কাল (মিনিট)</label>
              <input type="number" name="lockout_mins" class="st-input compact" value="<?= h($s['lockout_mins']) ?>" min="1" max="1440">
              <span class="hint">লক হলে কতক্ষণ পর আবার চেষ্টা করা যাবে</span>
            </div>
            <div class="fg">
              <label>সেশন মেয়াদ (মিনিট)</label>
              <input type="number" name="session_lifetime" class="st-input compact" value="<?= h($s['session_lifetime']) ?>" min="5" max="1440">
              <span class="hint">নিষ্ক্রিয় সেশন কতক্ষণ পর মুছে যাবে</span>
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="section-head">
            <div class="section-head-icon" style="background:linear-gradient(135deg,var(--teal),var(--blue))"><i class="fa-solid fa-lock"></i></div>
            <div class="section-head-text"><div class="sh-title">উন্নত নিরাপত্তা</div><div class="sh-desc">HTTPS ও দুই-স্তর যাচাইকরণ</div></div>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">HTTPS বাধ্যতামূলক করুন</div><div class="tr-desc">HTTP অনুরোধ স্বয়ংক্রিয়ভাবে HTTPS-এ redirect হবে</div></div>
            <label class="toggle-sw"><input type="checkbox" name="force_https" <?= $s['force_https']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
          <div class="toggle-row">
            <div class="tr-info"><div class="tr-name">অ্যাডমিন দ্বি-স্তর যাচাইকরণ (2FA)</div><div class="tr-desc">অ্যাডমিন লগইনে OTP যাচাই বাধ্যতামূলক করুন</div></div>
            <label class="toggle-sw"><input type="checkbox" name="two_factor_admin" <?= $s['two_factor_admin']==='1' ? 'checked' : '' ?>><span class="toggle-track"></span></label>
          </div>
        </div>

      </div>
      <div class="save-bar">
        <button type="submit" class="btn-save"><i class="fa-solid fa-floppy-disk"></i> নিরাপত্তা সেটিংস সংরক্ষণ</button>
      </div>
    </form>

    <?php /* ══════════ MAINTENANCE ══════════ */ elseif ($tab === 'maintenance'): ?>
    <div class="st-panel-head">
      <div class="st-panel-title">
        <div class="pt-icon" style="background:linear-gradient(135deg,var(--slate),#64748b)"><i class="fa-solid fa-wrench"></i></div>
        রক্ষণাবেক্ষণ
      </div>
      <p class="st-panel-desc">ক্যাশ পরিষ্কার, পুরনো ডেটা মুছা ও সিস্টেম তথ্য</p>
    </div>
    <div class="st-panel-body">

      <!-- Stats -->
      <div class="maint-grid" style="margin-bottom:24px">
        <div class="maint-stat">
          <div class="ms-val"><?= number_format($totalNotifs) ?></div>
          <div class="ms-label">মোট নোটিফিকেশন</div>
          <div class="ms-sub">পঠিত: <?= number_format($readNotifs) ?> টি</div>
        </div>
        <div class="maint-stat">
          <div class="ms-val"><?= number_format($totalFiles) ?></div>
          <div class="ms-label">আপলোডকৃত ফাইল</div>
          <div class="ms-sub">uploads ফোল্ডারে</div>
        </div>
        <div class="maint-stat">
          <div class="ms-val"><?= ini_get('memory_limit') ?></div>
          <div class="ms-label">মেমোরি লিমিট</div>
          <div class="ms-sub">PHP সার্ভার</div>
        </div>
        <div class="maint-stat">
          <div class="ms-val"><?= ini_get('upload_max_filesize') ?></div>
          <div class="ms-label">সর্বোচ্চ আপলোড</div>
          <div class="ms-sub">ফাইল সাইজ লিমিট</div>
        </div>
      </div>

      <!-- Clear Cache -->
      <div class="action-card">
        <div class="ac-title"><i class="fa-solid fa-broom" style="color:var(--teal)"></i> ক্যাশ পরিষ্কার করুন</div>
        <div class="ac-desc">Temporary ফাইল ও ক্যাশ পরিষ্কার করুন। কোনো আসল ডেটা মুছবে না।</div>
        <form method="POST" onsubmit="return confirm('ক্যাশ পরিষ্কার করবেন?')">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
          <input type="hidden" name="action" value="clear_cache">
          <button type="submit" class="btn-teal"><i class="fa-solid fa-broom"></i> ক্যাশ পরিষ্কার করুন</button>
        </form>
      </div>

      <!-- Clear Old Notifications -->
      <div class="action-card warn-card">
        <div class="ac-title"><i class="fa-solid fa-bell-slash" style="color:var(--amber)"></i> পুরনো নোটিফিকেশন মুছুন</div>
        <div class="ac-desc">নির্দিষ্ট দিনের বেশি পুরনো ও পঠিত নোটিফিকেশন ডেটাবেস থেকে স্থায়ীভাবে মুছে ফেলুন।</div>
        <form method="POST" onsubmit="return confirm('পুরনো নোটিফিকেশন মুছবেন?')" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
          <input type="hidden" name="action" value="clear_notifications">
          <select name="older_than_days" class="st-select" style="width:auto;min-width:200px">
            <option value="7">৭ দিনের বেশি পুরনো</option>
            <option value="30" selected>৩০ দিনের বেশি পুরনো</option>
            <option value="60">৬০ দিনের বেশি পুরনো</option>
            <option value="90">৯০ দিনের বেশি পুরনো</option>
          </select>
          <button type="submit" class="btn-danger"><i class="fa-solid fa-trash"></i> মুছে ফেলুন</button>
        </form>
      </div>

      <!-- System Info -->
      <div class="action-card" style="margin-bottom:0">
        <div class="ac-title"><i class="fa-solid fa-server" style="color:var(--blue)"></i> সিস্টেম তথ্য</div>
        <div class="ac-desc" style="margin-bottom:0">সার্ভার ও পিএইচপি পরিবেশের বিস্তারিত</div>
        <table class="sys-info-table" style="margin-top:14px">
          <tr><td>PHP সংস্করণ</td><td><?= PHP_VERSION ?></td></tr>
          <tr><td>অপারেটিং সিস্টেম</td><td><?= PHP_OS_FAMILY ?></td></tr>
          <tr><td>সর্বোচ্চ আপলোড সাইজ</td><td><?= ini_get('upload_max_filesize') ?></td></tr>
          <tr><td>মেমোরি লিমিট</td><td><?= ini_get('memory_limit') ?></td></tr>
          <tr><td>অ্যাপ সংস্করণ</td><td><?= APP_VERSION ?></td></tr>
          <tr><td>সার্ভারের সময়</td><td><?= date('d M Y, h:i A') ?></td></tr>
        </table>
      </div>

    </div>
    <?php endif; ?>

  </div><!-- /.st-panel -->
</div><!-- /.st-wrap -->

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Flash auto-hide
document.querySelectorAll('.flash-inner').forEach(el => {
  setTimeout(() => {
    el.style.transition = 'all .4s ease';
    el.style.opacity = '0';
    el.style.transform = 'translateY(-8px)';
    setTimeout(() => el.closest('.st-flash')?.remove(), 400);
  }, 5000);
});
</script>
</body>
</html>