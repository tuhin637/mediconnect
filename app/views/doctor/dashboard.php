<?php
// ============================================================
//  MediConnect BD — Doctor Dashboard (Redesigned)
//  File : app/views/doctor/dashboard.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId   = (int)$_SESSION['user_id'];

// Get doctor record
$doctor = db_row(
    "SELECT d.*, u.name, u.email, u.phone, u.avatar
     FROM doctors d JOIN users u ON d.user_id = u.id
     WHERE d.user_id = ?",
    [$userId]
);

if (!$doctor) {
    set_flash(FLASH_ERROR, 'Doctor profile পাওয়া যায়নি।');
    redirect('/auth/login.php');
}

$doctorId = (int)$doctor['id'];

// Stats
$stats = [
    'today'      => (int) db_value("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appt_date = CURDATE()", [$doctorId]),
    'pending'    => (int) db_value("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status IN ('pending','confirmed') AND appt_date >= CURDATE()", [$doctorId]),
    'total'      => (int) db_value("SELECT COUNT(*) FROM appointments WHERE doctor_id = ?", [$doctorId]),
    'earnings'   => (float) db_value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE doctor_id = ? AND status='paid'", [$doctorId]),
    'this_month' => (float) db_value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE doctor_id = ? AND status='paid' AND MONTH(paid_at)=MONTH(NOW()) AND YEAR(paid_at)=YEAR(NOW())", [$doctorId]),
    'patients'   => (int) db_value("SELECT COUNT(DISTINCT patient_id) FROM appointments WHERE doctor_id = ?", [$doctorId]),
];

// Today's appointments
$todayAppts = db_rows(
    "SELECT a.*, u.name AS patient_name, u.avatar AS patient_avatar, u.phone AS patient_phone,
            p.status AS pay_status
     FROM appointments a
     JOIN users u ON a.patient_id = u.id
     LEFT JOIN payments p ON p.appointment_id = a.id
     WHERE a.doctor_id = ? AND a.appt_date = CURDATE()
     ORDER BY a.appt_time ASC",
    [$doctorId]
);

// Pending appointments
$pendingAppts = db_rows(
    "SELECT a.*, u.name AS patient_name, u.avatar AS patient_avatar
     FROM appointments a
     JOIN users u ON a.patient_id = u.id
     WHERE a.doctor_id = ? AND a.status = 'pending'
     ORDER BY a.appt_date ASC, a.appt_time ASC
     LIMIT 5",
    [$doctorId]
);

// Upcoming confirmed appointments
$upcomingAppts = db_rows(
    "SELECT a.*, u.name AS patient_name, u.avatar AS patient_avatar, u.phone AS patient_phone,
            p.status AS pay_status
     FROM appointments a
     JOIN users u ON a.patient_id = u.id
     LEFT JOIN payments p ON p.appointment_id = a.id
     WHERE a.doctor_id = ? AND a.status IN ('confirmed','pending')
       AND a.appt_date > CURDATE()
     ORDER BY a.appt_date ASC, a.appt_time ASC
     LIMIT 10",
    [$doctorId]
);

// Recent earnings (last 7 days)
$recentEarnings = db_rows(
    "SELECT DATE(paid_at) AS earn_date, SUM(amount) AS daily_total
     FROM payments
     WHERE doctor_id = ? AND status = 'paid'
       AND paid_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     GROUP BY DATE(paid_at)
     ORDER BY earn_date ASC",
    [$doctorId]
);

// Notifications
$unreadNotif = (int) db_value(
    "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
    [$userId]
);
$notifs = db_rows(
    "SELECT * FROM notifications WHERE user_id = ?
     ORDER BY created_at DESC LIMIT 8",
    [$userId]
);

$pageTitle = 'Doctor Dashboard';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Sora:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <style>
    /* =============================================
       MediConnect BD — Doctor Dashboard v2.0
       Redesigned with premium aesthetics
    ============================================= */

    :root {
        --brand:         #1a56db;
        --brand-dark:    #1341a8;
        --brand-light:   #ebf1fd;
        --brand-glow:    rgba(26, 86, 219, 0.18);

        --teal:          #0d9488;
        --teal-light:    #ccfbf1;
        --emerald:       #059669;
        --emerald-light: #d1fae5;
        --amber:         #d97706;
        --amber-light:   #fef3c7;
        --rose:          #e11d48;
        --rose-light:    #ffe4e6;
        --violet:        #7c3aed;
        --violet-light:  #ede9fe;

        --bg:            #f0f4ff;
        --surface:       #ffffff;
        --surface-2:     #f8faff;
        --border:        #e3e8f4;
        --border-soft:   #eef1f8;

        --text:          #0f1b3d;
        --text-2:        #4a5680;
        --text-3:        #8895b3;

        --shadow-xs:     0 1px 3px rgba(15,27,61,0.06);
        --shadow-sm:     0 2px 10px rgba(15,27,61,0.07);
        --shadow:        0 6px 24px rgba(15,27,61,0.09);
        --shadow-lg:     0 16px 48px rgba(15,27,61,0.13);

        --r:             14px;
        --r-lg:          20px;
        --r-xl:          28px;

        --font-bn:       'Hind Siliguri', sans-serif;
        --font-en:       'Sora', sans-serif;
        --nav-h:         68px;
        --ease:          cubic-bezier(.4,0,.2,1);
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
        font-family: var(--font-bn);
        background: var(--bg);
        color: var(--text);
        min-height: 100vh;
        overflow-x: hidden;
    }

    /* ── NAVBAR ── */
    .mc-navbar {
        position: sticky;
        top: 0;
        z-index: 1040;
        height: var(--nav-h);
        background: var(--surface);
        border-bottom: 1px solid var(--border);
        box-shadow: var(--shadow-xs);
        display: flex;
        align-items: center;
        padding: 0 28px;
        gap: 20px;
    }

    .mc-brand {
        display: flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
        flex-shrink: 0;
    }
    .mc-brand-icon {
        width: 40px; height: 40px;
        background: linear-gradient(135deg, var(--brand), var(--teal));
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        color: white;
        font-size: 1rem;
        box-shadow: 0 4px 12px var(--brand-glow);
    }
    .mc-brand-name {
        font-family: var(--font-en);
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--text);
        letter-spacing: -0.3px;
    }
    .mc-brand-name span { color: var(--brand); }

    .mc-nav-links {
        display: flex;
        align-items: center;
        gap: 4px;
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .mc-nav-links a {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 8px 16px;
        border-radius: 10px;
        text-decoration: none;
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--text-2);
        transition: all 0.2s var(--ease);
    }
    .mc-nav-links a:hover { background: var(--brand-light); color: var(--brand); }
    .mc-nav-links a.active {
        background: var(--brand);
        color: white;
        box-shadow: 0 4px 12px var(--brand-glow);
    }

    .mc-nav-spacer { flex: 1; }

    .mc-nav-right {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .mc-icon-btn {
        width: 40px; height: 40px;
        background: var(--surface-2);
        border: 1px solid var(--border-soft);
        border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        color: var(--text-2);
        font-size: 1rem;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.2s var(--ease);
        position: relative;
    }
    .mc-icon-btn:hover { background: var(--brand-light); color: var(--brand); border-color: var(--brand-light); }

    .notif-badge {
        position: absolute;
        top: -3px; right: -3px;
        width: 18px; height: 18px;
        background: var(--rose);
        color: white;
        font-size: 0.6rem;
        font-weight: 700;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid var(--surface);
        font-family: var(--font-en);
    }

    .mc-user-btn {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 6px 12px 6px 6px;
        background: var(--surface-2);
        border: 1px solid var(--border-soft);
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.2s var(--ease);
    }
    .mc-user-btn:hover { border-color: var(--brand-light); background: var(--brand-light); }
    .mc-user-btn img {
        width: 32px; height: 32px;
        border-radius: 8px;
        object-fit: cover;
    }
    .mc-user-btn .u-name {
        font-size: 0.825rem;
        font-weight: 600;
        color: var(--text);
    }
    .mc-user-btn .u-role {
        font-size: 0.7rem;
        color: var(--text-3);
    }

    /* ── MAIN LAYOUT ── */
    .mc-page { padding: 28px; max-width: 1400px; margin: 0 auto; }

    /* ── HERO HEADER ── */
    .dash-hero {
        background: linear-gradient(135deg, #1341a8 0%, #1a56db 45%, #0d9488 100%);
        border-radius: var(--r-xl);
        padding: 28px 32px;
        margin-bottom: 24px;
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 20px;
    }
    .dash-hero::before {
        content: '';
        position: absolute;
        top: -40px; right: -40px;
        width: 220px; height: 220px;
        background: rgba(255,255,255,0.06);
        border-radius: 50%;
    }
    .dash-hero::after {
        content: '';
        position: absolute;
        bottom: -60px; right: 120px;
        width: 160px; height: 160px;
        background: rgba(255,255,255,0.04);
        border-radius: 50%;
    }

    .hero-left {
        display: flex;
        align-items: center;
        gap: 18px;
        position: relative;
        z-index: 2;
    }
    .hero-avatar {
        width: 68px; height: 68px;
        border-radius: 18px;
        object-fit: cover;
        border: 3px solid rgba(255,255,255,0.3);
        box-shadow: 0 8px 24px rgba(0,0,0,0.2);
    }
    .hero-greeting {
        color: rgba(255,255,255,0.75);
        font-size: 0.85rem;
        font-weight: 400;
        margin-bottom: 2px;
    }
    .hero-name {
        color: white;
        font-family: var(--font-en);
        font-size: 1.4rem;
        font-weight: 700;
        margin-bottom: 4px;
        letter-spacing: -0.5px;
    }
    .hero-meta {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .hero-meta-item {
        display: flex;
        align-items: center;
        gap: 5px;
        color: rgba(255,255,255,0.7);
        font-size: 0.8rem;
    }
    .hero-meta-item i { font-size: 0.75rem; }

    .hero-verified-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: rgba(255,255,255,0.15);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255,255,255,0.25);
        color: white;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 4px 12px;
        border-radius: 20px;
    }
    .hero-verified-badge.pending { background: rgba(251,191,36,0.2); border-color: rgba(251,191,36,0.4); }

    .hero-right {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        position: relative;
        z-index: 2;
    }

    .hero-btn {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        border-radius: 12px;
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s var(--ease);
        cursor: pointer;
        border: none;
    }
    .hero-btn-outline {
        background: rgba(255,255,255,0.12);
        border: 1.5px solid rgba(255,255,255,0.3);
        color: white;
    }
    .hero-btn-outline:hover {
        background: rgba(255,255,255,0.2);
        color: white;
        transform: translateY(-1px);
    }
    .hero-btn-solid {
        background: white;
        color: var(--brand);
        box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    }
    .hero-btn-solid:hover { transform: translateY(-1px); box-shadow: 0 8px 24px rgba(0,0,0,0.2); color: var(--brand); }

    /* ── STAT CARDS ── */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
        margin-bottom: 24px;
    }
    @media (max-width: 1024px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 480px) { .stats-grid { grid-template-columns: 1fr; } }

    .stat-card {
        background: var(--surface);
        border: 1px solid var(--border-soft);
        border-radius: var(--r-lg);
        padding: 22px;
        box-shadow: var(--shadow-xs);
        transition: all 0.25s var(--ease);
        position: relative;
        overflow: hidden;
    }
    .stat-card:hover {
        box-shadow: var(--shadow);
        transform: translateY(-3px);
        border-color: var(--border);
    }
    .stat-card::after {
        content: '';
        position: absolute;
        bottom: 0; left: 0; right: 0;
        height: 3px;
        border-radius: 0 0 var(--r-lg) var(--r-lg);
    }
    .stat-card.s-blue::after   { background: linear-gradient(90deg, var(--brand), #60a5fa); }
    .stat-card.s-teal::after   { background: linear-gradient(90deg, var(--teal), #34d399); }
    .stat-card.s-amber::after  { background: linear-gradient(90deg, var(--amber), #fbbf24); }
    .stat-card.s-violet::after { background: linear-gradient(90deg, var(--violet), #a78bfa); }

    .stat-icon-wrap {
        width: 52px; height: 52px;
        border-radius: 14px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.25rem;
        margin-bottom: 16px;
    }
    .s-blue  .stat-icon-wrap { background: #dbeafe; color: var(--brand); }
    .s-teal  .stat-icon-wrap { background: var(--teal-light); color: var(--teal); }
    .s-amber .stat-icon-wrap { background: var(--amber-light); color: var(--amber); }
    .s-violet .stat-icon-wrap { background: var(--violet-light); color: var(--violet); }

    .stat-number {
        font-family: var(--font-en);
        font-size: 1.9rem;
        font-weight: 800;
        color: var(--text);
        line-height: 1;
        margin-bottom: 6px;
        letter-spacing: -1px;
    }
    .stat-label {
        font-size: 0.82rem;
        color: var(--text-2);
        font-weight: 500;
    }
    /* Bangla label styling */
    .bn-label {
        font-family: var(--font-bn);
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--text-2);
        letter-spacing: 0;
    }

    /* ── MAIN GRID ── */
    .dash-grid {
        display: grid;
        grid-template-columns: 1fr 400px;
        gap: 20px;
    }
    @media (max-width: 1100px) { .dash-grid { grid-template-columns: 1fr; } }

    /* ── CARDS ── */
    .mc-card {
        background: var(--surface);
        border: 1px solid var(--border-soft);
        border-radius: var(--r-lg);
        box-shadow: var(--shadow-xs);
        overflow: hidden;
    }

    .mc-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 18px 22px 14px;
        border-bottom: 1px solid var(--border-soft);
    }
    .mc-card-title {
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 700;
        font-size: 0.95rem;
        color: var(--text);
    }
    .mc-card-title .title-icon {
        width: 32px; height: 32px;
        border-radius: 9px;
        display: flex; align-items: center; justify-content: center;
        font-size: 0.85rem;
    }
    .mc-card-title .cnt-badge {
        background: var(--brand);
        color: white;
        font-family: var(--font-en);
        font-size: 0.7rem;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 20px;
    }

    .mc-card-link {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--brand);
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 4px;
        transition: gap 0.2s;
    }
    .mc-card-link:hover { gap: 7px; color: var(--brand-dark); }

    .mc-card-body { padding: 18px 22px; }

    /* ── EMPTY STATE ── */
    .mc-empty {
        text-align: center;
        padding: 40px 20px;
        color: var(--text-3);
    }
    .mc-empty-icon {
        width: 64px; height: 64px;
        background: var(--surface-2);
        border: 2px dashed var(--border);
        border-radius: 18px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.5rem;
        margin: 0 auto 14px;
        color: var(--text-3);
    }
    .mc-empty p {
        font-size: 0.875rem;
        margin: 0;
        color: var(--text-2);
    }

    /* ── APPOINTMENT ITEM ── */
    .appt-row {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 13px 0;
        border-bottom: 1px solid var(--border-soft);
        transition: all 0.15s var(--ease);
    }
    .appt-row:last-child { border-bottom: none; padding-bottom: 0; }
    .appt-row:first-child { padding-top: 0; }

    .appt-avatar {
        width: 46px; height: 46px;
        border-radius: 12px;
        object-fit: cover;
        flex-shrink: 0;
        border: 2px solid var(--border-soft);
    }
    .appt-info { flex: 1; min-width: 0; }
    .appt-name {
        font-weight: 600;
        font-size: 0.9rem;
        color: var(--text);
        margin-bottom: 3px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .appt-meta {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .appt-meta-item {
        display: flex;
        align-items: center;
        gap: 4px;
        font-size: 0.75rem;
        color: var(--text-3);
    }
    .appt-meta-item i { font-size: 0.7rem; }
    .appt-meta-item.online { color: var(--brand); }
    .appt-meta-item.inperson { color: var(--emerald); }

    .appt-actions {
        display: flex;
        flex-direction: column;
        gap: 6px;
        align-items: flex-end;
        flex-shrink: 0;
    }

    /* ── STATUS BADGES ── */
    .st-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.72rem;
        font-weight: 700;
        padding: 3px 10px;
        border-radius: 20px;
        font-family: var(--font-bn);
    }
    .st-badge::before {
        content: '';
        width: 5px; height: 5px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .st-pending   { background: var(--amber-light);   color: #92400e; }
    .st-pending::before   { background: var(--amber); }
    .st-confirmed { background: var(--emerald-light); color: #065f46; }
    .st-confirmed::before { background: var(--emerald); }
    .st-ongoing   { background: #dbeafe;               color: #1e40af; }
    .st-ongoing::before   { background: #3b82f6; }
    .st-done      { background: #f1f5f9;               color: var(--text-2); }
    .st-done::before      { background: var(--text-3); }
    .st-cancelled { background: var(--rose-light);    color: #9f1239; }
    .st-cancelled::before { background: var(--rose); }

    /* ── ACTION BUTTONS ── */
    .act-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 12px;
        border-radius: 8px;
        font-size: 0.75rem;
        font-weight: 600;
        text-decoration: none;
        border: none;
        cursor: pointer;
        transition: all 0.15s var(--ease);
        font-family: var(--font-bn);
    }
    .act-join  { background: var(--brand); color: white; }
    .act-join:hover { background: var(--brand-dark); color: white; transform: scale(1.03); }
    .act-confirm { background: var(--emerald-light); color: var(--emerald); border: 1px solid #a7f3d0; }
    .act-confirm:hover { background: var(--emerald); color: white; }
    .act-rx    { background: var(--violet-light); color: var(--violet); border: 1px solid #ddd6fe; }
    .act-rx:hover { background: var(--violet); color: white; }
    .act-cancel { background: var(--rose-light); color: var(--rose); border: 1px solid #fecdd3; }
    .act-cancel:hover { background: var(--rose); color: white; }

    /* ── ICON BUTTONS (circular) ── */
    .icon-btn {
        width: 30px; height: 30px;
        border-radius: 8px;
        border: none;
        display: flex; align-items: center; justify-content: center;
        font-size: 0.75rem;
        cursor: pointer;
        transition: all 0.15s var(--ease);
    }
    .icon-btn-ok  { background: var(--emerald-light); color: var(--emerald); }
    .icon-btn-ok:hover  { background: var(--emerald); color: white; }
    .icon-btn-no  { background: var(--rose-light); color: var(--rose); }
    .icon-btn-no:hover  { background: var(--rose); color: white; }

    /* ── RIGHT COLUMN ── */
    .right-col { display: flex; flex-direction: column; gap: 20px; }

    /* ── EARNINGS SUMMARY ── */
    .earn-summary {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-bottom: 18px;
    }
    .earn-box {
        border-radius: var(--r);
        padding: 16px;
        text-align: center;
    }
    .earn-box.monthly { background: linear-gradient(135deg, #d1fae5, #a7f3d0); }
    .earn-box.total   { background: linear-gradient(135deg, #dbeafe, #bfdbfe); }

    .earn-box-amount {
        font-family: var(--font-en);
        font-size: 1.35rem;
        font-weight: 800;
        margin-bottom: 4px;
        letter-spacing: -0.5px;
    }
    .earn-box.monthly .earn-box-amount { color: #065f46; }
    .earn-box.total   .earn-box-amount { color: var(--brand-dark); }

    .earn-box-label {
        font-size: 0.75rem;
        font-weight: 600;
    }
    .earn-box.monthly .earn-box-label { color: #047857; }
    .earn-box.total   .earn-box-label { color: #1e40af; }

    .earn-bar-row {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 8px;
    }
    .earn-bar-date {
        font-size: 0.72rem;
        color: var(--text-3);
        width: 54px;
        flex-shrink: 0;
        font-family: var(--font-en);
    }
    .earn-bar-track {
        flex: 1;
        background: var(--surface-2);
        border-radius: 20px;
        height: 7px;
        overflow: hidden;
        border: 1px solid var(--border-soft);
    }
    .earn-bar-fill {
        height: 100%;
        background: linear-gradient(90deg, var(--teal), var(--emerald));
        border-radius: 20px;
        transition: width 0.6s var(--ease);
    }
    .earn-bar-val {
        font-size: 0.72rem;
        color: var(--emerald);
        font-weight: 700;
        width: 56px;
        text-align: right;
        font-family: var(--font-en);
        flex-shrink: 0;
    }

    /* ── UPCOMING APPT (compact) ── */
    .upcoming-row {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 0;
        border-bottom: 1px solid var(--border-soft);
    }
    .upcoming-row:last-child { border-bottom: none; padding-bottom: 0; }
    .upcoming-row:first-child { padding-top: 0; }

    .upcoming-avatar {
        width: 38px; height: 38px;
        border-radius: 10px;
        object-fit: cover;
        border: 2px solid var(--border-soft);
        flex-shrink: 0;
    }
    .upcoming-info { flex: 1; min-width: 0; }
    .upcoming-name {
        font-weight: 600;
        font-size: 0.85rem;
        color: var(--text);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        margin-bottom: 2px;
    }
    .upcoming-date {
        font-size: 0.72rem;
        color: var(--text-3);
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* ── PENDING APPROVALS ── */
    .pending-row {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 0;
        border-bottom: 1px solid var(--border-soft);
    }
    .pending-row:last-child { border-bottom: none; }
    .pending-row:first-child { padding-top: 0; }

    /* ── MODAL ── */
    .mc-modal .modal-content {
        border-radius: var(--r-lg);
        border: none;
        box-shadow: var(--shadow-lg);
        overflow: hidden;
    }
    .mc-modal .modal-body { padding: 36px 28px; text-align: center; }
    .modal-icon {
        width: 64px; height: 64px;
        border-radius: 18px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.6rem;
        margin: 0 auto 16px;
        background: var(--amber-light);
        color: var(--amber);
    }
    .modal-icon.danger {
        background: var(--rose-light);
        color: var(--rose);
    }

    /* ── RESPONSIVE NAVBAR ── */
    @media (max-width: 768px) {
        .mc-navbar { padding: 0 16px; }
        .mc-brand-name { display: none; }
        .mc-nav-links { display: none; }
        .mc-user-btn .u-name, .mc-user-btn .u-role { display: none; }
        .mc-user-btn { padding: 4px; }

        .mc-page { padding: 16px; }

        .dash-hero { padding: 20px; border-radius: var(--r-lg); }
        .hero-name { font-size: 1.15rem; }
        .hero-avatar { width: 54px; height: 54px; }

        .hero-btn { padding: 9px 14px; font-size: 0.8rem; }

        .stat-number { font-size: 1.6rem; }

        .dash-grid { grid-template-columns: 1fr; }
    }

    @media (max-width: 480px) {
        .hero-left { gap: 12px; }
        .hero-right { width: 100%; }
        .hero-btn { flex: 1; justify-content: center; }
        .earn-summary { grid-template-columns: 1fr; }
    }

    /* ── ANIMATIONS ── */
    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .anim-up { animation: fadeUp 0.4s var(--ease) both; }
    .anim-up:nth-child(1) { animation-delay: 0s; }
    .anim-up:nth-child(2) { animation-delay: 0.06s; }
    .anim-up:nth-child(3) { animation-delay: 0.12s; }
    .anim-up:nth-child(4) { animation-delay: 0.18s; }

    /* ── SECTION LABEL ── */
    .section-label {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: var(--text-3);
        margin-bottom: 10px;
        padding: 0 4px;
        font-family: var(--font-en);
    }

    /* ── DROPDOWN OVERRIDES ── */
    .dropdown-menu {
        border-radius: var(--r);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-lg);
        padding: 8px;
        font-size: 0.875rem;
    }
    .dropdown-item {
        border-radius: 8px;
        padding: 8px 12px;
        color: var(--text-2);
    }
    .dropdown-item:hover { background: var(--brand-light); color: var(--brand); }
    .dropdown-divider { border-color: var(--border-soft); }
    </style>
</head>
<body>

<!-- ======= NAVBAR ======= -->
<nav class="mc-navbar">
    <a href="<?= APP_URL ?>/public/index.php" class="mc-brand">
        <div class="mc-brand-icon">
            <i class="fa-solid fa-stethoscope"></i>
        </div>
        <span class="mc-brand-name">Medi<span>Connect</span> BD</span>
    </a>

    <ul class="mc-nav-links ms-4">
        <li>
            <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="active">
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
        <!-- Notifications -->
        <div class="dropdown">
            <button class="mc-icon-btn" data-bs-toggle="dropdown">
                <i class="fa-regular fa-bell"></i>
                <?php if ($unreadNotif > 0): ?>
                <span class="notif-badge"><?= $unreadNotif ?></span>
                <?php endif; ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0" style="width:340px;border-radius:var(--r);overflow:hidden;">
                <div style="padding:14px 18px;border-bottom:1px solid var(--border-soft);display:flex;align-items:center;justify-content:space-between;">
                    <span style="font-weight:700;font-size:.9rem;">বিজ্ঞপ্তি</span>
                    <?php if ($unreadNotif > 0): ?>
                        <a href="<?= APP_URL ?>/api/notify.php?mark_read=1" style="font-size:.78rem;color:var(--brand);text-decoration:none;font-weight:600;">সব পড়া হয়েছে</a>
                    <?php endif; ?>
                </div>
                <?php if (empty($notifs)): ?>
                    <div style="text-align:center;padding:28px;color:var(--text-3);font-size:.85rem;">
                        <i class="fa-solid fa-bell-slash d-block mb-2" style="font-size:1.5rem;opacity:.3;"></i>
                        কোনো বিজ্ঞপ্তি নেই
                    </div>
                <?php else:
                    $iconMap = [
                        'appointment'  => ['fa-calendar-check', '#dbeafe', '#2563eb'],
                        'payment'      => ['fa-money-bill',     '#d1fae5', '#059669'],
                        'prescription' => ['fa-file-medical',   '#ccfbf1', '#0d9488'],
                        'system'       => ['fa-bell',           '#fef3c7', '#d97706'],
                    ];
                    foreach ($notifs as $n):
                        $notifHref = !empty($n['link'])
                            ? APP_URL . '/api/notif-click.php?id=' . $n['id'] . '&goto=' . urlencode(APP_URL . $n['link'])
                            : '#';
                        [$ic, $bg, $clr] = $iconMap[$n['type']] ?? ['fa-bell', '#f3f4f6', '#64748b'];
                ?>
                <a href="<?= $notifHref ?>"
                   style="display:flex;gap:12px;padding:12px 18px;border-bottom:1px solid var(--border-soft);text-decoration:none;color:inherit;transition:background .15s;<?= $n['is_read'] ? '' : 'background:var(--brand-light);' ?>"
                   onmouseover="this.style.background='var(--surface-2)'" onmouseout="this.style.background='<?= $n['is_read'] ? 'transparent' : 'var(--brand-light)' ?>'">
                    <div style="width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.85rem;flex-shrink:0;margin-top:2px;background:<?= $bg ?>;color:<?= $clr ?>;">
                        <i class="fa-solid <?= $ic ?>"></i>
                    </div>
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:.84rem;font-weight:600;color:var(--text);"><?= h($n['title']) ?></div>
                        <div style="font-size:.75rem;color:var(--text-2);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= h(mb_substr($n['message'], 0, 55)) ?>...</div>
                        <div style="font-size:.7rem;color:var(--text-3);margin-top:3px;"><?= date('d M, h:i A', strtotime($n['created_at'])) ?></div>
                    </div>
                </a>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- User menu -->
        <div class="dropdown">
            <div class="mc-user-btn" data-bs-toggle="dropdown">
                <img src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>"
                     onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                     alt="avatar">
                <div>
                    <div class="u-name">Dr. <?= h(explode(' ', $doctor['name'])[0]) ?></div>
                    <div class="u-role"><?= h($doctor['speciality']) ?></div>
                </div>
                <i class="fa-solid fa-chevron-down ms-2" style="font-size:.65rem; color:var(--text-3);"></i>
            </div>
            <ul class="dropdown-menu dropdown-menu-end">
                <li>
                    <a class="dropdown-item" href="<?= APP_URL ?>/app/views/doctor/profile.php">
                        <i class="fa-regular fa-user me-2"></i> প্রোফাইল সম্পাদনা
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="<?= APP_URL ?>/auth/logout.php">
                        <i class="fa-solid fa-arrow-right-from-bracket me-2"></i> লগআউট
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ======= PAGE ======= -->
<div class="mc-page">

    <!-- HERO HEADER -->
    <div class="dash-hero anim-up">
        <div class="hero-left">
            <img src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>"
                 class="hero-avatar"
                 onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                 alt="Dr. Avatar">
            <div>
                <div class="hero-greeting">স্বাগত জানাই আপনাকে 👋</div>
                <div class="hero-name">Dr. <?= h($doctor['name']) ?> 👨‍⚕️</div>
                <div class="hero-meta">
                    <div class="hero-meta-item">
                        <i class="fa-solid fa-briefcase-medical"></i>
                        <?= h($doctor['speciality']) ?>
                    </div>
                    <div class="hero-meta-item">
                        <i class="fa-regular fa-calendar"></i>
                        আজ <?= bangla_date(date('Y-m-d')) ?>
                    </div>
                    <?php if (!$doctor['is_verified']): ?>
                    <span class="hero-verified-badge pending">
                        <i class="fa-solid fa-clock"></i> যাচাই বাকি
                    </span>
                    <?php else: ?>
                    <span class="hero-verified-badge">
                        <i class="fa-solid fa-circle-check"></i> যাচাইকৃত
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="hero-right">
            <a href="<?= APP_URL ?>/app/views/doctor/profile.php" class="hero-btn hero-btn-outline">
                <i class="fa-solid fa-user-pen"></i> প্রোফাইল
            </a>
            <a href="<?= APP_URL ?>/app/views/doctor/schedule.php" class="hero-btn hero-btn-solid">
                <i class="fa-solid fa-calendar-plus"></i> সময়সূচী
            </a>
        </div>
    </div>

    <!-- STATS GRID -->
    <div class="stats-grid">
        <div class="stat-card s-blue anim-up">
            <div class="stat-icon-wrap">
                <i class="fa-solid fa-calendar-day"></i>
            </div>
            <div class="stat-number"><?= $stats['today'] ?></div>
            <div class="bn-label">আজকের অ্যাপয়েন্টমেন্ট</div>
        </div>
        <div class="stat-card s-teal anim-up">
            <div class="stat-icon-wrap">
                <i class="fa-solid fa-calendar-check"></i>
            </div>
            <div class="stat-number"><?= $stats['pending'] ?></div>
            <div class="bn-label">আসন্ন অ্যাপয়েন্টমেন্ট</div>
        </div>
        <div class="stat-card s-amber anim-up">
            <div class="stat-icon-wrap">
                <i class="fa-solid fa-users"></i>
            </div>
            <div class="stat-number"><?= $stats['patients'] ?></div>
            <div class="bn-label">মোট রোগী</div>
        </div>
        <div class="stat-card s-violet anim-up">
            <div class="stat-icon-wrap">
                <i class="fa-solid fa-bangladeshi-taka-sign"></i>
            </div>
            <div class="stat-number">৳<?= number_format($stats['this_month']) ?></div>
            <div class="bn-label">এই মাসের আয়</div>
        </div>
    </div>

    <!-- MAIN GRID -->
    <div class="dash-grid">

        <!-- LEFT: Today's Appointments -->
        <div>
            <div class="mc-card">
                <div class="mc-card-head">
                    <div class="mc-card-title">
                        <div class="title-icon" style="background:#dbeafe; color:var(--brand);">
                            <i class="fa-solid fa-calendar-day"></i>
                        </div>
                        আজকের অ্যাপয়েন্টমেন্ট
                        <span class="cnt-badge"><?= count($todayAppts) ?></span>
                    </div>
                    <a href="<?= APP_URL ?>/app/views/doctor/patients.php" class="mc-card-link">
                        সব দেখুন <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
                <div class="mc-card-body">
                    <?php if (empty($todayAppts)): ?>
                    <div class="mc-empty">
                        <div class="mc-empty-icon">
                            <i class="fa-solid fa-calendar-xmark"></i>
                        </div>
                        <p>আজকে কোনো অ্যাপয়েন্টমেন্ট নেই।<br>
                        <span style="font-size:.8rem; color:var(--text-3);">নতুন রোগীর অপেক্ষায় থাকুন!</span></p>
                    </div>
                    <?php else: ?>
                    <?php
                    $sClass = ['pending'=>'st-pending','confirmed'=>'st-confirmed','ongoing'=>'st-ongoing','done'=>'st-done','cancelled'=>'st-cancelled'];
                    $sLabel = ['pending'=>'অপেক্ষায়','confirmed'=>'নিশ্চিত','ongoing'=>'চলছে','done'=>'সম্পন্ন','cancelled'=>'বাতিল'];
                    ?>
                    <?php foreach ($todayAppts as $appt): ?>
                    <div class="appt-row">
                        <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                             class="appt-avatar"
                             onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                             alt="">
                        <div class="appt-info">
                            <div class="appt-name"><?= h($appt['patient_name']) ?></div>
                            <div class="appt-meta">
                                <div class="appt-meta-item">
                                    <i class="fa-regular fa-clock"></i>
                                    <?= date('h:i A', strtotime($appt['appt_time'])) ?>
                                </div>
                                <div class="appt-meta-item <?= $appt['appt_type'] === 'online' ? 'online' : 'inperson' ?>">
                                    <i class="fa-solid <?= $appt['appt_type'] === 'online' ? 'fa-video' : 'fa-hospital-user' ?>"></i>
                                    <?= $appt['appt_type'] === 'online' ? 'ভিডিও কল' : 'সরাসরি' ?>
                                </div>
                                <?php if (!empty($appt['complaint'])): ?>
                                <div class="appt-meta-item" style="max-width:140px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                                    <i class="fa-regular fa-message"></i>
                                    <?= h($appt['complaint']) ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="appt-actions">
                            <span class="st-badge <?= $sClass[$appt['status']] ?? 'st-done' ?>">
                                <?= $sLabel[$appt['status']] ?? $appt['status'] ?>
                            </span>
                            <?php if ($appt['status'] === 'confirmed' && $appt['appt_type'] === 'online' && $appt['room_id']): ?>
                            <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>" class="act-btn act-join">
                                <i class="fa-solid fa-video"></i> যোগ দিন
                            </a>
                            <?php elseif ($appt['status'] === 'pending'): ?>
                            <button class="act-btn act-confirm" onclick="confirmAppt(<?= $appt['id'] ?>)">
                                <i class="fa-solid fa-check"></i> নিশ্চিত করুন
                            </button>
                            <?php endif; ?>
                            <?php if (in_array($appt['status'], ['confirmed','ongoing','done'])): ?>
                            <a href="<?= APP_URL ?>/app/views/doctor/prescription.php?appt=<?= $appt['id'] ?>" class="act-btn act-rx">
                                <i class="fa-solid fa-file-pen"></i> প্রেসক্রিপশন
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pending Approvals (below today) -->
            <?php if (!empty($pendingAppts)): ?>
            <div class="mc-card mt-4">
                <div class="mc-card-head">
                    <div class="mc-card-title">
                        <div class="title-icon" style="background:var(--amber-light); color:var(--amber);">
                            <i class="fa-solid fa-bell"></i>
                        </div>
                        অনুমোদন প্রয়োজন
                        <span class="cnt-badge" style="background:var(--amber);"><?= count($pendingAppts) ?></span>
                    </div>
                </div>
                <div class="mc-card-body">
                    <?php foreach ($pendingAppts as $appt): ?>
                    <div class="pending-row">
                        <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                             class="upcoming-avatar"
                             onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                             alt="">
                        <div class="upcoming-info flex-grow-1">
                            <div class="upcoming-name"><?= h($appt['patient_name']) ?></div>
                            <div class="upcoming-date">
                                <i class="fa-regular fa-calendar"></i>
                                <?= bangla_date($appt['appt_date']) ?>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="icon-btn icon-btn-ok" onclick="confirmAppt(<?= $appt['id'] ?>)" title="নিশ্চিত করুন">
                                <i class="fa-solid fa-check"></i>
                            </button>
                            <button class="icon-btn icon-btn-no" onclick="cancelAppt(<?= $appt['id'] ?>)" title="বাতিল করুন">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- RIGHT COLUMN -->
        <div class="right-col">

            <!-- Upcoming Appointments -->
            <?php if (!empty($upcomingAppts)): ?>
            <div class="mc-card">
                <div class="mc-card-head">
                    <div class="mc-card-title">
                        <div class="title-icon" style="background:var(--teal-light); color:var(--teal);">
                            <i class="fa-solid fa-calendar-check"></i>
                        </div>
                        আসন্ন অ্যাপয়েন্টমেন্ট
                        <span class="cnt-badge" style="background:var(--teal);"><?= count($upcomingAppts) ?></span>
                    </div>
                </div>
                <div class="mc-card-body">
                    <?php
                    $sClass = ['pending'=>'st-pending','confirmed'=>'st-confirmed','ongoing'=>'st-ongoing','done'=>'st-done','cancelled'=>'st-cancelled'];
                    $sLabel = ['pending'=>'অপেক্ষায়','confirmed'=>'নিশ্চিত','ongoing'=>'চলছে','done'=>'সম্পন্ন','cancelled'=>'বাতিল'];
                    foreach ($upcomingAppts as $appt): ?>
                    <div class="upcoming-row">
                        <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                             class="upcoming-avatar"
                             onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                             alt="">
                        <div class="upcoming-info">
                            <div class="upcoming-name"><?= h($appt['patient_name']) ?></div>
                            <div class="upcoming-date">
                                <i class="fa-regular fa-calendar"></i>
                                <?= bangla_date($appt['appt_date']) ?>
                                &bull;
                                <i class="fa-regular fa-clock"></i>
                                <?= date('h:i A', strtotime($appt['appt_time'])) ?>
                            </div>
                        </div>
                        <div class="d-flex flex-column align-items-end gap-1">
                            <span class="st-badge <?= $sClass[$appt['status']] ?? 'st-done' ?>">
                                <?= $sLabel[$appt['status']] ?? $appt['status'] ?>
                            </span>
                            <?php if ($appt['status'] === 'pending'): ?>
                            <button class="icon-btn icon-btn-ok" onclick="confirmAppt(<?= $appt['id'] ?>)" title="নিশ্চিত করুন">
                                <i class="fa-solid fa-check"></i>
                            </button>
                            <?php elseif ($appt['status'] === 'confirmed' && $appt['appt_type'] === 'online' && $appt['room_id']): ?>
                            <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>" class="act-btn act-join" style="font-size:.7rem; padding:4px 10px;">
                                <i class="fa-solid fa-video"></i> যোগ দিন
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Earnings Summary -->
            <div class="mc-card">
                <div class="mc-card-head">
                    <div class="mc-card-title">
                        <div class="title-icon" style="background:var(--emerald-light); color:var(--emerald);">
                            <i class="fa-solid fa-chart-line"></i>
                        </div>
                        আয়ের সারসংক্ষেপ
                    </div>
                </div>
                <div class="mc-card-body">
                    <div class="earn-summary">
                        <div class="earn-box monthly">
                            <div class="earn-box-amount">৳<?= number_format($stats['this_month']) ?></div>
                            <div class="earn-box-label">এই মাসের আয়</div>
                        </div>
                        <div class="earn-box total">
                            <div class="earn-box-amount">৳<?= number_format($stats['earnings']) ?></div>
                            <div class="earn-box-label">মোট আয়</div>
                        </div>
                    </div>

                    <?php if (!empty($recentEarnings)): ?>
                    <div class="section-label">গত ৭ দিন</div>
                    <?php
                    $maxEarn = max(array_column($recentEarnings, 'daily_total'));
                    foreach ($recentEarnings as $earn):
                        $pct = $maxEarn > 0 ? ($earn['daily_total'] / $maxEarn * 100) : 0;
                    ?>
                    <div class="earn-bar-row">
                        <div class="earn-bar-date"><?= date('d M', strtotime($earn['earn_date'])) ?></div>
                        <div class="earn-bar-track">
                            <div class="earn-bar-fill" style="width:<?= $pct ?>%;"></div>
                        </div>
                        <div class="earn-bar-val">৳<?= number_format($earn['daily_total']) ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <div class="mc-empty" style="padding:20px 0 0;">
                        <p style="font-size:.82rem;">এখনো কোনো আয়ের তথ্য নেই।</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- CONFIRM MODAL -->
<div class="modal fade mc-modal" id="confirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body">
                <div class="modal-icon" id="modalIcon">
                    <i class="fa-solid fa-circle-question"></i>
                </div>
                <h6 class="fw-bold mb-2" id="confirmModalMsg" style="font-family:var(--font-bn);">নিশ্চিত করতে চান?</h6>
                <p class="text-muted mb-4" style="font-size:.825rem;" id="confirmModalSub">এই অ্যাপয়েন্টমেন্টটি নিশ্চিত করা হবে।</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal" style="font-family:var(--font-bn);">না</button>
                    <button class="btn btn-primary rounded-pill px-4" id="confirmModalBtn" style="font-family:var(--font-bn);">হ্যাঁ, নিশ্চিত করুন</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const modal = new bootstrap.Modal(document.getElementById('confirmModal'));
const modalIcon = document.getElementById('modalIcon');
const modalBtn  = document.getElementById('confirmModalBtn');

function confirmAppt(id) {
    document.getElementById('confirmModalMsg').textContent = 'অ্যাপয়েন্টমেন্ট নিশ্চিত করবেন?';
    document.getElementById('confirmModalSub').textContent = 'রোগীকে নিশ্চিতকরণ বার্তা পাঠানো হবে।';
    modalIcon.className = 'modal-icon';
    modalIcon.innerHTML = '<i class="fa-solid fa-circle-check" style="color:var(--emerald);"></i>';
    modalIcon.style.background = 'var(--emerald-light)';
    modalBtn.className = 'btn btn-primary rounded-pill px-4';
    modalBtn.textContent = 'হ্যাঁ, নিশ্চিত করুন';
    modalBtn.onclick = () => apptAction(id, 'confirm');
    modal.show();
}

function cancelAppt(id) {
    document.getElementById('confirmModalMsg').textContent = 'অ্যাপয়েন্টমেন্ট বাতিল করবেন?';
    document.getElementById('confirmModalSub').textContent = 'এই কার্যক্রমটি পূর্বাবস্থায় ফেরানো যাবে না।';
    modalIcon.className = 'modal-icon danger';
    modalIcon.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i>';
    modalBtn.className = 'btn btn-danger rounded-pill px-4';
    modalBtn.textContent = 'হ্যাঁ, বাতিল করুন';
    modalBtn.onclick = () => apptAction(id, 'cancel');
    modal.show();
}

function apptAction(id, action) {
    fetch('<?= APP_URL ?>/api/book.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action, appointment_id: id, csrf_token: '<?= csrf_token() ?>'})
    })
    .then(r => r.json())
    .then(data => {
        modal.hide();
        if (data.success) location.reload();
        else alert(data.message || 'একটি সমস্যা হয়েছে।');
    })
    .catch(() => { modal.hide(); alert('সংযোগ সমস্যা। আবার চেষ্টা করুন।'); });
}

// ============================================================
//  Incoming Video Call — Doctor Dashboard Polling
// ============================================================
(function() {
    const API_BASE = <?= json_encode(APP_URL) ?>;
    let incomingShown = false;
    let ringtoneInterval = null;

    // Incoming call popup HTML inject করো
    const popup = document.createElement('div');
    popup.id = 'incomingCallPopup';
    popup.style.cssText = `
        display: none;
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
        width: 320px;
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 8px 40px rgba(0,0,0,0.22);
        overflow: hidden;
        animation: slideInRight .4s ease;
    `;
    popup.innerHTML = `
        <style>
            @keyframes slideInRight {
                from { transform: translateX(120%); opacity: 0; }
                to   { transform: translateX(0);    opacity: 1; }
            }
            @keyframes ringPulse {
                0%,100% { transform: scale(1); }
                50%      { transform: scale(1.12); }
            }
            #incomingCallPopup .ic-header {
                background: linear-gradient(135deg, #1a73e8, #0d9488);
                padding: 18px 20px 14px;
                color: #fff;
            }
            #incomingCallPopup .ic-ring-icon {
                width: 56px; height: 56px;
                background: rgba(255,255,255,.2);
                border-radius: 50%;
                display: flex; align-items: center; justify-content: center;
                font-size: 1.5rem;
                animation: ringPulse 1s infinite;
                margin: 0 auto 10px;
            }
            #incomingCallPopup .ic-name {
                font-size: 1rem; font-weight: 700; text-align: center;
            }
            #incomingCallPopup .ic-sub {
                font-size: .75rem; opacity: .85; text-align: center; margin-top: 2px;
            }
            #incomingCallPopup .ic-actions {
                display: flex; padding: 14px 16px; gap: 10px;
                background: #f8fafc;
            }
            #incomingCallPopup .ic-btn-decline {
                flex: 1; padding: 10px;
                background: #fee2e2; color: #dc2626;
                border: none; border-radius: 10px;
                font-weight: 600; cursor: pointer;
                font-size: .875rem; transition: background .2s;
            }
            #incomingCallPopup .ic-btn-accept {
                flex: 1; padding: 10px;
                background: #1a73e8; color: #fff;
                border: none; border-radius: 10px;
                font-weight: 600; cursor: pointer;
                font-size: .875rem; transition: background .2s;
            }
            #incomingCallPopup .ic-btn-decline:hover { background: #fca5a5; }
            #incomingCallPopup .ic-btn-accept:hover  { background: #1557b0; }
        </style>
        <div class="ic-header">
            <div class="ic-ring-icon">📞</div>
            <div class="ic-name" id="ic-patient-name">Patient</div>
            <div class="ic-sub" id="ic-appt-time">Video call এ অপেক্ষা করছেন</div>
        </div>
        <div class="ic-actions">
            <button class="ic-btn-decline" onclick="dismissIncomingCall()">
                ✕ পরে করব
            </button>
            <button class="ic-btn-accept" id="ic-accept-btn" onclick="acceptIncomingCall()">
                📹 যোগ দিন
            </button>
        </div>
    `;
    document.body.appendChild(popup);

    let callUrl = '';
    let dismissedAppts = new Set();

    window.acceptIncomingCall = function() {
        clearInterval(ringtoneInterval);
        popup.style.display = 'none';
        if (callUrl) window.location.href = callUrl;
    };

    window.dismissIncomingCall = function() {
        clearInterval(ringtoneInterval);
        popup.style.display = 'none';
        incomingShown = false;
        // 2 মিনিটের জন্য এই call dismiss করা
        if (callUrl) {
            const id = new URLSearchParams(callUrl.split('?')[1]).get('appt');
            if (id) dismissedAppts.add(id);
        }
    };

    // প্রতি 5 সেকেন্ডে check করো
    setInterval(async function() {
        try {
            const res  = await fetch(API_BASE + '/api/check-incoming.php');
            const data = await res.json();

            if (data.incoming && !incomingShown) {
                const apptIdStr = String(data.appt_id);
                if (dismissedAppts.has(apptIdStr)) return;

                callUrl = data.call_url;
                document.getElementById('ic-patient-name').textContent = data.patient_name;
                document.getElementById('ic-appt-time').textContent    = data.appt_time + ' — video call এ অপেক্ষা করছেন';

                popup.style.display = 'block';
                incomingShown = true;

                // 30 সেকেন্ড পর auto-dismiss
                setTimeout(() => {
                    if (incomingShown) {
                        popup.style.display = 'none';
                        incomingShown = false;
                    }
                }, 30000);
            } else if (!data.incoming) {
                incomingShown = false;
            }
        } catch(e) { /* silent */ }
    }, 5000);
})();
</script>
</body>
</html>