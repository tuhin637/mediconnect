<?php
// ============================================================
//  MediConnect BD — Patient Dashboard (Redesigned)
//  File : app/views/patient/dashboard.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_PATIENT);

$patientId = (int)$_SESSION['user_id'];

// Stats
$stats = [
    'upcoming'  => (int) db_value("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND appt_date >= CURDATE() AND status IN ('pending','confirmed')", [$patientId]),
    'completed' => (int) db_value("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'completed'", [$patientId]),
    'prescriptions' => (int) db_value("SELECT COUNT(*) FROM prescriptions WHERE patient_id = ?", [$patientId]),
    'total_spent'   => (float) db_value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE patient_id = ? AND status='paid'", [$patientId]),
];

// Upcoming appointments
$upcomingAppts = db_rows(
    "SELECT a.*, du.name AS doctor_name, du.avatar AS doctor_avatar,
            d.speciality, d.consultation_fee,
            p.status AS pay_status
     FROM appointments a
     JOIN doctors d ON a.doctor_id = d.id
     JOIN users du ON d.user_id = du.id
     LEFT JOIN payments p ON p.appointment_id = a.id
     WHERE a.patient_id = ? AND a.appt_date >= CURDATE()
     AND a.status IN ('pending','confirmed')
     ORDER BY a.appt_date ASC, a.appt_time ASC
     LIMIT 5",
    [$patientId]
);

// Recent prescriptions
$recentPrescriptions = db_rows(
    "SELECT p.id, p.diagnosis, p.created_at, p.follow_up_date,
            du.name AS doctor_name, d.speciality, a.appt_date
     FROM prescriptions p
     JOIN doctors d ON p.doctor_id = d.id
     JOIN users du ON d.user_id = du.id
     JOIN appointments a ON p.appointment_id = a.id
     WHERE p.patient_id = ?
     ORDER BY p.created_at DESC
     LIMIT 3",
    [$patientId]
);

// Recent payments
$recentPayments = db_rows(
    "SELECT py.amount, py.payment_method, py.status, py.paid_at,
            du.name AS doctor_name, a.appt_date
     FROM payments py
     JOIN appointments a ON py.appointment_id = a.id
     JOIN doctors d ON py.doctor_id = d.id
     JOIN users du ON d.user_id = du.id
     WHERE py.patient_id = ?
     ORDER BY py.created_at DESC
     LIMIT 5",
    [$patientId]
);

$pageTitle = 'Patient Dashboard';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">

    <style>
    /* ── RESET & BASE ── */
    *, *::before, *::after { box-sizing: border-box; }

    :root {
        --primary: #2563eb;
        --primary-light: #eff6ff;
        --primary-dark: #1d4ed8;
        --teal: #0d9488;
        --teal-light: #f0fdfa;
        --amber: #d97706;
        --amber-light: #fffbeb;
        --violet: #7c3aed;
        --violet-light: #f5f3ff;
        --rose: #e11d48;
        --rose-light: #fff1f2;
        --success: #059669;
        --success-light: #ecfdf5;
        --text: #0f172a;
        --text-muted: #64748b;
        --text-light: #94a3b8;
        --border: #e2e8f0;
        --border-light: #f1f5f9;
        --bg: #f8fafc;
        --card: #ffffff;
        --radius: 16px;
        --radius-sm: 10px;
        --shadow: 0 1px 3px rgba(0,0,0,0.06), 0 4px 16px rgba(0,0,0,0.04);
        --shadow-hover: 0 4px 12px rgba(0,0,0,0.08), 0 16px 40px rgba(0,0,0,0.06);
        --font: 'Hind Siliguri', 'Plus Jakarta Sans', sans-serif;
        --font-heading: 'Plus Jakarta Sans', sans-serif;
        --navbar-h: 68px;
        --transition: all 0.22s cubic-bezier(0.4,0,0.2,1);
    }

    body {
        font-family: var(--font);
        background: var(--bg);
        color: var(--text);
        min-height: 100vh;
        font-size: 0.95rem;
    }

    /* ── NAVBAR ── */
    .mc-navbar {
        height: var(--navbar-h);
        background: #fff;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        padding: 0 28px;
        position: sticky;
        top: 0;
        z-index: 200;
        box-shadow: 0 1px 0 var(--border), 0 2px 8px rgba(0,0,0,0.04);
    }
    .mc-navbar .brand {
        display: flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
        margin-right: auto;
    }
    .brand-logo {
        width: 38px; height: 38px;
        background: linear-gradient(135deg, var(--primary), #60a5fa);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        color: #fff;
        box-shadow: 0 4px 12px rgba(37,99,235,0.25);
    }
    .brand-name {
        font-family: var(--font-heading);
        font-weight: 800;
        font-size: 1.1rem;
        color: var(--primary);
        letter-spacing: -0.3px;
    }
    .mc-navbar .nav-links {
        display: flex;
        align-items: center;
        gap: 4px;
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .nav-links .nav-link {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 8px 16px;
        border-radius: 50px;
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        transition: var(--transition);
    }
    .nav-links .nav-link:hover { background: var(--bg); color: var(--text); }
    .nav-links .nav-link.active { background: var(--primary-light); color: var(--primary); font-weight: 600; }

    .mc-navbar .nav-right { display: flex; align-items: center; gap: 8px; margin-left: 20px; }

    .icon-btn {
        width: 40px; height: 40px;
        border: none;
        background: var(--bg);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: var(--text-muted);
        font-size: 1rem;
        transition: var(--transition);
        position: relative;
    }
    .icon-btn:hover { background: var(--primary-light); color: var(--primary); }
    .icon-btn .badge-dot {
        position: absolute;
        top: 8px; right: 8px;
        width: 8px; height: 8px;
        background: var(--rose);
        border-radius: 50%;
        border: 2px solid #fff;
    }
    .icon-btn .badge-count {
        position: absolute;
        top: 4px; right: 4px;
        background: var(--rose);
        color: #fff;
        font-size: 0.6rem;
        font-weight: 700;
        width: 16px; height: 16px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid #fff;
    }

    .user-pill {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 5px 12px 5px 5px;
        border: 1px solid var(--border);
        border-radius: 50px;
        background: #fff;
        cursor: pointer;
        transition: var(--transition);
        text-decoration: none;
        color: var(--text);
    }
    .user-pill:hover { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.08); color: var(--text); }
    .user-pill img {
        width: 30px; height: 30px;
        border-radius: 50%;
        object-fit: cover;
    }
    .user-pill .user-name {
        font-size: 0.85rem;
        font-weight: 600;
        font-family: var(--font-heading);
    }
    .user-pill .chevron { font-size: 0.7rem; color: var(--text-light); }

    /* Mobile nav toggle */
    .navbar-toggler-mc {
        display: none;
        border: none;
        background: var(--bg);
        padding: 8px;
        border-radius: 10px;
        cursor: pointer;
        color: var(--text-muted);
        font-size: 1.2rem;
    }

    /* ── LAYOUT ── */
    .dash-wrap {
        max-width: 1340px;
        margin: 0 auto;
        padding: 32px 24px 60px;
    }

    /* ── WELCOME HERO ── */
    .welcome-hero {
        background: linear-gradient(135deg, #1e40af 0%, #2563eb 50%, #0ea5e9 100%);
        border-radius: var(--radius);
        padding: 32px;
        margin-bottom: 28px;
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        box-shadow: 0 8px 32px rgba(37,99,235,0.25);
    }
    .welcome-hero::before {
        content: '';
        position: absolute;
        top: -40%; right: -10%;
        width: 380px; height: 380px;
        background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
        border-radius: 50%;
        pointer-events: none;
    }
    .welcome-hero::after {
        content: '';
        position: absolute;
        bottom: -50%; left: 30%;
        width: 280px; height: 280px;
        background: radial-gradient(circle, rgba(255,255,255,0.06) 0%, transparent 70%);
        border-radius: 50%;
        pointer-events: none;
    }
    .welcome-text { position: relative; z-index: 1; }
    .welcome-text .greeting {
        font-family: var(--font-heading);
        font-size: 1.8rem;
        font-weight: 800;
        color: #fff;
        margin-bottom: 6px;
        letter-spacing: -0.5px;
    }
    .welcome-text .subline {
        color: rgba(255,255,255,0.75);
        font-size: 0.9rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .welcome-text .subline span {
        background: rgba(255,255,255,0.15);
        padding: 2px 10px;
        border-radius: 20px;
        font-size: 0.8rem;
    }
    .welcome-actions { position: relative; z-index: 1; display: flex; gap: 10px; flex-shrink: 0; }
    .btn-hero {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 22px;
        background: #fff;
        color: var(--primary);
        border: none;
        border-radius: 50px;
        font-family: var(--font-heading);
        font-weight: 700;
        font-size: 0.9rem;
        text-decoration: none;
        transition: var(--transition);
        box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    }
    .btn-hero:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.2); color: var(--primary); }
    .btn-hero-outline {
        background: rgba(255,255,255,0.15);
        color: #fff;
        border: 1px solid rgba(255,255,255,0.3);
        backdrop-filter: blur(8px);
    }
    .btn-hero-outline:hover { background: rgba(255,255,255,0.25); color: #fff; }

    /* ── STAT CARDS ── */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
        margin-bottom: 28px;
    }
    .stat-card {
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        padding: 22px;
        box-shadow: var(--shadow);
        position: relative;
        overflow: hidden;
        transition: var(--transition);
        cursor: default;
    }
    .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); }
    .stat-card .bar {
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        border-radius: var(--radius) var(--radius) 0 0;
    }
    .stat-card.blue .bar   { background: linear-gradient(90deg, #3b82f6, #93c5fd); }
    .stat-card.teal .bar   { background: linear-gradient(90deg, #0d9488, #5eead4); }
    .stat-card.violet .bar { background: linear-gradient(90deg, #7c3aed, #c4b5fd); }
    .stat-card.amber .bar  { background: linear-gradient(90deg, #d97706, #fcd34d); }

    .stat-icon-wrap {
        width: 48px; height: 48px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        margin-bottom: 18px;
    }
    .stat-card.blue   .stat-icon-wrap { background: #dbeafe; color: #2563eb; }
    .stat-card.teal   .stat-icon-wrap { background: #ccfbf1; color: #0d9488; }
    .stat-card.violet .stat-icon-wrap { background: #ede9fe; color: #7c3aed; }
    .stat-card.amber  .stat-icon-wrap { background: #fef3c7; color: #d97706; }

    .stat-val {
        font-family: var(--font-heading);
        font-size: 2.1rem;
        font-weight: 800;
        color: var(--text);
        line-height: 1;
        margin-bottom: 5px;
        letter-spacing: -1px;
    }
    .stat-label {
        font-size: 0.82rem;
        color: var(--text-muted);
        font-weight: 500;
    }
    .stat-card .stat-bg-icon {
        position: absolute;
        bottom: -10px;
        right: -8px;
        font-size: 5rem;
        opacity: 0.04;
        pointer-events: none;
        line-height: 1;
    }
    .stat-card.blue   .stat-bg-icon { color: #2563eb; }
    .stat-card.teal   .stat-bg-icon { color: #0d9488; }
    .stat-card.violet .stat-bg-icon { color: #7c3aed; }
    .stat-card.amber  .stat-bg-icon { color: #d97706; }

    /* ── MAIN GRID ── */
    .main-grid {
        display: grid;
        grid-template-columns: 1fr 400px;
        gap: 20px;
    }

    /* ── PANEL CARD ── */
    .panel {
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        overflow: hidden;
    }
    .panel-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 20px 24px 16px;
        border-bottom: 1px solid var(--border-light);
    }
    .panel-title {
        display: flex;
        align-items: center;
        gap: 10px;
        font-family: var(--font-heading);
        font-size: 1rem;
        font-weight: 700;
        color: var(--text);
    }
    .panel-title .icon {
        width: 32px; height: 32px;
        border-radius: 9px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
    }
    .icon-blue   { background: #dbeafe; color: #2563eb; }
    .icon-teal   { background: #ccfbf1; color: #0d9488; }
    .icon-violet { background: #ede9fe; color: #7c3aed; }
    .icon-amber  { background: #fef3c7; color: #d97706; }
    .icon-rose   { background: #ffe4e6; color: #e11d48; }
    .icon-green  { background: #d1fae5; color: #059669; }

    .panel-link {
        font-size: 0.82rem;
        font-weight: 600;
        color: var(--primary);
        text-decoration: none;
        transition: var(--transition);
        display: flex;
        align-items: center;
        gap: 4px;
    }
    .panel-link:hover { color: var(--primary-dark); }
    .panel-body { padding: 16px 24px 20px; }

    /* ── APPOINTMENT ITEM ── */
    .appt-item {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 14px 0;
        border-bottom: 1px solid var(--border-light);
        transition: var(--transition);
        position: relative;
    }
    .appt-item:last-child { border-bottom: none; }
    .appt-item:hover { background: transparent; }

    .appt-avatar-wrap { position: relative; flex-shrink: 0; }
    .appt-avatar {
        width: 50px; height: 50px;
        border-radius: 14px;
        object-fit: cover;
        background: var(--bg);
        border: 2px solid var(--border);
    }
    .appt-type-dot {
        position: absolute;
        bottom: -2px; right: -2px;
        width: 16px; height: 16px;
        border-radius: 50%;
        border: 2px solid #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.45rem;
    }
    .dot-online { background: #2563eb; color: #fff; }
    .dot-offline { background: #0d9488; color: #fff; }

    .appt-info { flex: 1; min-width: 0; }
    .appt-name {
        font-family: var(--font-heading);
        font-size: 0.92rem;
        font-weight: 700;
        color: var(--text);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .appt-specialty {
        font-size: 0.78rem;
        color: var(--text-muted);
        margin-top: 2px;
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .appt-time-row {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 5px;
        font-size: 0.78rem;
        color: var(--primary);
        font-weight: 600;
    }
    .appt-actions { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex-shrink: 0; }

    .badge-status {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 50px;
        font-size: 0.72rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .badge-status::before {
        content: '';
        width: 5px; height: 5px;
        border-radius: 50%;
    }
    .badge-pending  { background: #fef9c3; color: #854d0e; }
    .badge-pending::before { background: #d97706; }
    .badge-confirmed { background: #dbeafe; color: #1e40af; }
    .badge-confirmed::before { background: #3b82f6; }
    .badge-completed { background: #d1fae5; color: #065f46; }
    .badge-completed::before { background: #059669; }
    .badge-cancelled { background: #ffe4e6; color: #9f1239; }
    .badge-cancelled::before { background: #e11d48; }
    .badge-paid    { background: #d1fae5; color: #065f46; }
    .badge-refund  { background: #f3f4f6; color: #374151; }
    .badge-failed  { background: #ffe4e6; color: #9f1239; }

    .action-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.75rem;
        font-weight: 700;
        text-decoration: none;
        transition: var(--transition);
        border: none;
        cursor: pointer;
    }
    .btn-join { background: var(--primary); color: #fff; }
    .btn-join:hover { background: var(--primary-dark); color: #fff; transform: scale(1.05); }
    .btn-pay  { background: #fef3c7; color: #92400e; }
    .btn-pay:hover  { background: #fde68a; color: #78350f; transform: scale(1.05); }

    /* Empty state */
    .empty-state {
        text-align: center;
        padding: 36px 20px;
        color: var(--text-muted);
    }
    .empty-state .empty-icon {
        width: 64px; height: 64px;
        background: var(--bg);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.6rem;
        color: var(--text-light);
        margin: 0 auto 16px;
    }
    .empty-state h6 {
        font-family: var(--font-heading);
        font-weight: 700;
        font-size: 0.95rem;
        margin-bottom: 6px;
        color: var(--text);
    }
    .empty-state p { font-size: 0.85rem; margin-bottom: 16px; }

    /* ── RIGHT COLUMN ── */
    .right-col { display: flex; flex-direction: column; gap: 20px; }

    /* ── PRESCRIPTION ITEM ── */
    .presc-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid var(--border-light);
        text-decoration: none;
        color: inherit;
        transition: var(--transition);
    }
    .presc-item:last-child { border-bottom: none; }
    .presc-item:hover .presc-diagnosis { color: var(--primary); }
    .presc-item-icon {
        width: 40px; height: 40px;
        background: #f0fdfa;
        color: #0d9488;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 0.95rem;
    }
    .presc-info { flex: 1; min-width: 0; }
    .presc-diagnosis {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--text);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: var(--transition);
    }
    .presc-meta { font-size: 0.75rem; color: var(--text-muted); margin-top: 2px; }
    .presc-arrow { color: var(--text-light); font-size: 0.75rem; }

    /* ── PAYMENT ITEM ── */
    .pay-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid var(--border-light);
    }
    .pay-item:last-child { border-bottom: none; }
    .pay-method-icon {
        width: 38px; height: 38px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        flex-shrink: 0;
        font-weight: 800;
        font-family: var(--font-heading);
        font-size: 0.65rem;
        letter-spacing: 0.5px;
    }
    .method-nagad  { background: #fff0f0; color: #e11d48; }
    .method-bkash  { background: #fff0f8; color: #9d174d; }
    .method-card   { background: #eff6ff; color: #2563eb; }
    .method-other  { background: var(--bg); color: var(--text-muted); }
    .pay-info { flex: 1; min-width: 0; }
    .pay-name { font-size: 0.875rem; font-weight: 600; color: var(--text); }
    .pay-meta { font-size: 0.75rem; color: var(--text-muted); margin-top: 2px; }
    .pay-right { text-align: right; flex-shrink: 0; }
    .pay-amount { font-family: var(--font-heading); font-size: 0.95rem; font-weight: 800; color: var(--text); }
    .pay-amount.paid   { color: var(--success); }
    .pay-amount.pending { color: var(--amber); }
    .pay-amount.failed { color: var(--rose); }

    /* ── QUICK ACTIONS ── */
    .quick-actions {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
        margin-bottom: 20px;
    }
    .qa-btn {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        padding: 16px 10px;
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        text-decoration: none;
        color: var(--text);
        transition: var(--transition);
        text-align: center;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
    }
    .qa-btn:hover { transform: translateY(-2px); box-shadow: var(--shadow-hover); color: var(--text); }
    .qa-btn .qa-icon {
        width: 40px; height: 40px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        transition: var(--transition);
    }
    .qa-btn:hover .qa-icon { transform: scale(1.1); }

    /* ── NOTIFICATION DROPDOWN ── */
    .notif-dropdown {
        width: 340px;
        padding: 0;
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: 0 20px 60px rgba(0,0,0,0.12);
        overflow: hidden;
    }
    .notif-head {
        padding: 14px 18px;
        font-family: var(--font-heading);
        font-weight: 700;
        font-size: 0.9rem;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .notif-entry {
        display: flex;
        gap: 12px;
        padding: 12px 18px;
        border-bottom: 1px solid var(--border-light);
        text-decoration: none;
        color: inherit;
        transition: var(--transition);
    }
    .notif-entry:last-child { border-bottom: none; }
    .notif-entry:hover { background: var(--bg); }
    .notif-entry.unread { background: var(--primary-light); }
    .notif-dot-type {
        width: 34px; height: 34px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        flex-shrink: 0;
        margin-top: 2px;
    }

    /* ── USER DROPDOWN ── */
    .user-dropdown {
        min-width: 220px;
        padding: 8px;
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: 0 20px 60px rgba(0,0,0,0.12);
    }
    .user-dropdown .user-head {
        padding: 10px 10px 12px;
        border-bottom: 1px solid var(--border-light);
        margin-bottom: 6px;
    }
    .user-dropdown .uname { font-family: var(--font-heading); font-weight: 700; font-size: 0.9rem; }
    .user-dropdown .uemail { font-size: 0.76rem; color: var(--text-muted); }
    .user-dropdown .drp-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 10px;
        border-radius: 9px;
        text-decoration: none;
        color: var(--text);
        font-size: 0.875rem;
        font-weight: 500;
        transition: var(--transition);
    }
    .user-dropdown .drp-item:hover { background: var(--bg); }
    .user-dropdown .drp-item.danger { color: var(--rose); }
    .user-dropdown .drp-item.danger:hover { background: var(--rose-light); }
    .drp-icon { width: 28px; height: 28px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; }

    /* ── FOOTER ── */
    .dash-footer {
        margin-top: 48px;
        padding-top: 20px;
        border-top: 1px solid var(--border);
        text-align: center;
        font-size: 0.8rem;
        color: var(--text-light);
    }

    /* ── ANIMATIONS ── */
    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .anim-1 { animation: fadeUp 0.4s ease 0.05s both; }
    .anim-2 { animation: fadeUp 0.4s ease 0.1s both; }
    .anim-3 { animation: fadeUp 0.4s ease 0.15s both; }
    .anim-4 { animation: fadeUp 0.4s ease 0.2s both; }
    .anim-5 { animation: fadeUp 0.4s ease 0.25s both; }
    .anim-6 { animation: fadeUp 0.4s ease 0.3s both; }

    /* ── RESPONSIVE ── */
    @media (max-width: 1100px) {
        .main-grid { grid-template-columns: 1fr; }
        .right-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    }
    @media (max-width: 900px) {
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 768px) {
        .mc-navbar { padding: 0 16px; }
        .nav-links { display: none; }
        .navbar-toggler-mc { display: flex; }
        .dash-wrap { padding: 20px 16px 40px; }
        .welcome-hero { flex-direction: column; align-items: flex-start; padding: 24px; }
        .welcome-text .greeting { font-size: 1.4rem; }
        .welcome-actions { width: 100%; }
        .btn-hero { flex: 1; justify-content: center; }
        .right-col { grid-template-columns: 1fr; }
        .quick-actions { grid-template-columns: repeat(3, 1fr); }
        .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .stat-val { font-size: 1.7rem; }
        .user-name { display: none; }
    }
    @media (max-width: 480px) {
        .stats-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
        .stat-card { padding: 16px; }
        .stat-val { font-size: 1.5rem; }
        .appt-avatar { width: 42px; height: 42px; }
        .panel-body { padding: 12px 16px 16px; }
        .panel-header { padding: 16px 16px 12px; }
    }

    /* Mobile Nav Menu */
    .mobile-nav {
        display: none;
        position: fixed;
        top: var(--navbar-h);
        left: 0; right: 0;
        background: #fff;
        border-bottom: 1px solid var(--border);
        z-index: 199;
        padding: 12px;
        box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        flex-direction: column;
        gap: 4px;
    }
    .mobile-nav.open { display: flex; }
    .mobile-nav .nav-link {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 16px;
        border-radius: 10px;
        font-size: 0.9rem;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        transition: var(--transition);
    }
    .mobile-nav .nav-link:hover { background: var(--bg); color: var(--text); }
    .mobile-nav .nav-link.active { background: var(--primary-light); color: var(--primary); font-weight: 600; }
    </style>
</head>
<body>

<!-- ── NAVBAR ── -->
<nav class="mc-navbar">
    <a class="brand" href="<?= APP_URL ?>/public/index.php">
        <div class="brand-logo">
            <i class="fa-solid fa-stethoscope"></i>
        </div>
        <span class="brand-name"><?= APP_NAME ?></span>
    </a>

    <ul class="nav-links">
        <li>
            <a class="nav-link" href="<?= APP_URL ?>/public/doctors.php">
                <i class="fa-solid fa-user-doctor"></i> ডাক্তার খুঁজুন
            </a>
        </li>
        <li>
            <a class="nav-link" href="<?= APP_URL ?>/public/doctors.php#specialities">
                <i class="fa-solid fa-list-ul"></i> বিভাগসমূহ
            </a>
        </li>
        <li>
            <a class="nav-link" href="<?= APP_URL ?>/public/index.php#how-it-works">
                <i class="fa-solid fa-circle-info"></i> কিভাবে কাজ করে
            </a>
        </li>
    </ul>

    <div class="nav-right">
        <!-- Notifications -->
        <?php
        $unreadNotif = is_logged_in() ? (int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0", [$_SESSION['user_id']]) : 0;
        $notifs = is_logged_in() ? db_rows("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8", [$_SESSION['user_id']]) : [];
        ?>
        <div class="dropdown">
            <button class="icon-btn" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-bell"></i>
                <?php if ($unreadNotif > 0): ?>
                    <span class="badge-count"><?= $unreadNotif > 9 ? '9+' : $unreadNotif ?></span>
                <?php endif; ?>
            </button>
            <div class="dropdown-menu notif-dropdown dropdown-menu-end">
                <div class="notif-head">
                    <span>Notifications <?php if ($unreadNotif > 0): ?><span style="background:#dbeafe;color:#2563eb;font-size:.65rem;padding:2px 8px;border-radius:50px;margin-left:6px;"><?= $unreadNotif ?> নতুন</span><?php endif; ?></span>
                    <?php if ($unreadNotif > 0): ?>
                        <a href="<?= APP_URL ?>/api/notify.php?mark_read=1" class="panel-link" style="font-size:.78rem;">সব পড়া হয়েছে</a>
                    <?php endif; ?>
                </div>
                <?php if (empty($notifs)): ?>
                    <div class="empty-state" style="padding:28px 20px;">
                        <div class="empty-icon"><i class="fa-solid fa-bell-slash"></i></div>
                        <p style="margin:0;font-size:.85rem;">কোনো notification নেই</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($notifs as $n): ?>
                    <?php
                    $notifHref = '#';
                    if (!empty($n['link'])) {
                        $notifHref = APP_URL . '/api/notif-click.php?id=' . $n['id'] . '&goto=' . urlencode(APP_URL . $n['link']);
                    }
                    $iconMap = [
                        'appointment'  => ['fa-calendar-check', '#dbeafe', '#2563eb'],
                        'payment'      => ['fa-money-bill', '#d1fae5', '#059669'],
                        'prescription' => ['fa-file-medical', '#ccfbf1', '#0d9488'],
                        'system'       => ['fa-bell', '#fef3c7', '#d97706'],
                    ];
                    [$ic, $bg, $clr] = $iconMap[$n['type']] ?? ['fa-bell', '#f3f4f6', '#64748b'];
                    ?>
                    <a href="<?= $notifHref ?>" class="notif-entry <?= $n['is_read'] ? '' : 'unread' ?>">
                        <div class="notif-dot-type" style="background:<?= $bg ?>;color:<?= $clr ?>;">
                            <i class="fa-solid <?= $ic ?>"></i>
                        </div>
                        <div style="flex:1;min-width:0;">
                            <div style="font-size:.84rem;font-weight:600;color:var(--text);"><?= h($n['title']) ?></div>
                            <div style="font-size:.75rem;color:var(--text-muted);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= h(mb_substr($n['message'], 0, 55)) ?>...</div>
                            <div style="font-size:.7rem;color:var(--text-light);margin-top:3px;"><?= date('d M, h:i A', strtotime($n['created_at'])) ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- User Menu -->
        <div class="dropdown">
            <a class="user-pill" data-bs-toggle="dropdown" href="#">
                <img src="<?= AVATAR_URL ?>/<?= h($_SESSION['user_avatar'] ?? 'default-avatar.png') ?>"
                     onerror="this.src='<?= DEFAULT_AVATAR ?>'" alt="">
                <span class="user-name"><?= h(explode(' ', $_SESSION['user_name'])[0]) ?></span>
                <i class="fa-solid fa-chevron-down chevron"></i>
            </a>
            <div class="dropdown-menu user-dropdown dropdown-menu-end">
                <div class="user-head">
                    <div class="uname"><?= h($_SESSION['user_name']) ?></div>
                    <div class="uemail"><?= h($_SESSION['user_email'] ?? '') ?></div>
                    <span style="display:inline-block;margin-top:5px;background:var(--primary-light);color:var(--primary);font-size:.68rem;font-weight:700;padding:2px 9px;border-radius:20px;"><?= ucfirst($_SESSION['user_role']) ?></span>
                </div>
                <a class="drp-item" href="<?= APP_URL ?>/app/views/patient/profile.php">
                    <span class="drp-icon" style="background:#eff6ff;color:#2563eb;"><i class="fa-solid fa-user"></i></span> Profile
                </a>
                <a class="drp-item" href="<?= APP_URL ?>/app/views/patient/history.php">
                    <span class="drp-icon" style="background:#ccfbf1;color:#0d9488;"><i class="fa-solid fa-file-medical"></i></span> Medical History
                </a>
                <a class="drp-item" href="<?= APP_URL ?>/app/views/patient/payment.php">
                    <span class="drp-icon" style="background:#fef3c7;color:#d97706;"><i class="fa-solid fa-receipt"></i></span> Payments
                </a>
                <div style="border-top:1px solid var(--border-light);margin:6px 0;"></div>
                <a class="drp-item danger" href="<?= APP_URL ?>/auth/logout.php">
                    <span class="drp-icon" style="background:#fff1f2;color:#e11d48;"><i class="fa-solid fa-right-from-bracket"></i></span> Logout
                </a>
            </div>
        </div>

        <button class="navbar-toggler-mc" id="mobileToggle">
            <i class="fa-solid fa-bars"></i>
        </button>
    </div>
</nav>

<!-- Mobile Nav -->
<div class="mobile-nav" id="mobileNav">
    <a class="nav-link" href="<?= APP_URL ?>/public/doctors.php">
        <i class="fa-solid fa-user-doctor"></i> ডাক্তার খুঁজুন
    </a>
    <a class="nav-link" href="<?= APP_URL ?>/public/doctors.php#specialities">
        <i class="fa-solid fa-list-ul"></i> বিভাগসমূহ
    </a>
    <a class="nav-link" href="<?= APP_URL ?>/public/index.php#how-it-works">
        <i class="fa-solid fa-circle-info"></i> কিভাবে কাজ করে
    </a>
    <a class="nav-link" href="<?= APP_URL ?>/app/views/patient/profile.php">
        <i class="fa-solid fa-user"></i> Profile
    </a>
    <a class="nav-link" href="<?= APP_URL ?>/app/views/patient/history.php">
        <i class="fa-solid fa-file-medical"></i> Medical History
    </a>
    <div style="border-top:1px solid var(--border);margin:6px 0;"></div>
    <a class="nav-link" href="<?= APP_URL ?>/auth/logout.php" style="color:var(--rose);">
        <i class="fa-solid fa-right-from-bracket"></i> Logout
    </a>
</div>

<!-- ── CONTENT ── -->
<div class="dash-wrap">

    <!-- Welcome Hero -->
    <div class="welcome-hero anim-1">
        <div class="welcome-text">
            <div class="greeting">
                স্বাগতম, <?= h(explode(' ', $_SESSION['user_name'])[0]) ?> 👋
            </div>
            <div class="subline">
                <i class="fa-solid fa-calendar-day"></i>
                আজ <?= bangla_date(date('Y-m-d')) ?>
                <?php if ($stats['upcoming'] > 0): ?>
                    <span><i class="fa-solid fa-bell me-1"></i><?= $stats['upcoming'] ?>টি upcoming appointment</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="welcome-actions">
            <a href="<?= APP_URL ?>/public/doctors.php" class="btn-hero">
                <i class="fa-solid fa-plus"></i> নতুন Appointment
            </a>
            <a href="<?= APP_URL ?>/app/views/patient/history.php" class="btn-hero btn-hero-outline">
                <i class="fa-solid fa-clock-rotate-left"></i> History
            </a>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions anim-2">
        <a href="<?= APP_URL ?>/public/doctors.php" class="qa-btn">
            <div class="qa-icon" style="background:#dbeafe;color:#2563eb;"><i class="fa-solid fa-user-doctor"></i></div>
            ডাক্তার খুঁজুন
        </a>
        <a href="<?= APP_URL ?>/app/views/patient/history.php" class="qa-btn">
            <div class="qa-icon" style="background:#ccfbf1;color:#0d9488;"><i class="fa-solid fa-file-medical"></i></div>
            Prescriptions
        </a>
        <a href="<?= APP_URL ?>/app/views/patient/payment.php" class="qa-btn">
            <div class="qa-icon" style="background:#fef3c7;color:#d97706;"><i class="fa-solid fa-receipt"></i></div>
            Payments
        </a>
        <a href="<?= APP_URL ?>/app/views/patient/profile.php" class="qa-btn">
            <div class="qa-icon" style="background:#ede9fe;color:#7c3aed;"><i class="fa-solid fa-user-pen"></i></div>
            Profile
        </a>
        <a href="<?= APP_URL ?>/public/doctors.php#specialities" class="qa-btn">
            <div class="qa-icon" style="background:#fff0f0;color:#e11d48;"><i class="fa-solid fa-heart-pulse"></i></div>
            বিভাগ
        </a>
        <a href="<?= APP_URL ?>/public/index.php#how-it-works" class="qa-btn">
            <div class="qa-icon" style="background:#f0fdf4;color:#059669;"><i class="fa-solid fa-circle-question"></i></div>
            সাহায্য
        </a>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid anim-3">
        <div class="stat-card blue">
            <div class="bar"></div>
            <div class="stat-icon-wrap"><i class="fa-solid fa-calendar-check"></i></div>
            <div class="stat-val"><?= $stats['upcoming'] ?></div>
            <div class="stat-label">আসন্ন Appointment</div>
            <div class="stat-bg-icon"><i class="fa-solid fa-calendar"></i></div>
        </div>
        <div class="stat-card teal">
            <div class="bar"></div>
            <div class="stat-icon-wrap"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-val"><?= $stats['completed'] ?></div>
            <div class="stat-label">সম্পন্ন</div>
            <div class="stat-bg-icon"><i class="fa-solid fa-check-double"></i></div>
        </div>
        <div class="stat-card violet">
            <div class="bar"></div>
            <div class="stat-icon-wrap"><i class="fa-solid fa-file-medical"></i></div>
            <div class="stat-val"><?= $stats['prescriptions'] ?></div>
            <div class="stat-label">Prescription</div>
            <div class="stat-bg-icon"><i class="fa-solid fa-file-waveform"></i></div>
        </div>
        <div class="stat-card amber">
            <div class="bar"></div>
            <div class="stat-icon-wrap"><i class="fa-solid fa-wallet"></i></div>
            <div class="stat-val" style="font-size:1.55rem;">৳<?= number_format($stats['total_spent']) ?></div>
            <div class="stat-label">মোট খরচ</div>
            <div class="stat-bg-icon"><i class="fa-solid fa-coins"></i></div>
        </div>
    </div>

    <!-- Main Grid -->
    <div class="main-grid">

        <!-- Left: Appointments -->
        <div class="anim-4">
            <div class="panel">
                <div class="panel-header">
                    <div class="panel-title">
                        <span class="icon icon-blue"><i class="fa-solid fa-calendar-days"></i></span>
                        আসন্ন Appointment
                    </div>
                    <a href="<?= APP_URL ?>/app/views/patient/appointments.php" class="panel-link">
                        সব দেখুন <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
                <div class="panel-body">
                    <?php if (empty($upcomingAppts)): ?>
                        <div class="empty-state">
                            <div class="empty-icon"><i class="fa-solid fa-calendar-xmark"></i></div>
                            <h6>কোনো appointment নেই</h6>
                            <p>এখনই একটি appointment বুক করুন</p>
                            <a href="<?= APP_URL ?>/public/doctors.php" class="action-btn btn-join" style="display:inline-flex;">
                                <i class="fa-solid fa-plus"></i> Appointment নিন
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcomingAppts as $appt): ?>
                        <div class="appt-item">
                            <div class="appt-avatar-wrap">
                                <img class="appt-avatar"
                                     src="<?= AVATAR_URL ?>/<?= h($appt['doctor_avatar'] ?? 'default-avatar.png') ?>"
                                     onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                                     alt="<?= h($appt['doctor_name']) ?>">
                                <div class="appt-type-dot <?= $appt['appt_type'] === 'online' ? 'dot-online' : 'dot-offline' ?>">
                                    <i class="fa-solid <?= $appt['appt_type'] === 'online' ? 'fa-video' : 'fa-hospital' ?>"></i>
                                </div>
                            </div>
                            <div class="appt-info">
                                <div class="appt-name">Dr. <?= h($appt['doctor_name']) ?></div>
                                <div class="appt-specialty">
                                    <i class="fa-solid fa-stethoscope" style="font-size:.65rem;"></i>
                                    <?= h($appt['speciality']) ?>
                                </div>
                                <div class="appt-time-row">
                                    <i class="fa-solid fa-calendar" style="font-size:.7rem;"></i>
                                    <?= bangla_date($appt['appt_date']) ?>
                                    &nbsp;·&nbsp;
                                    <i class="fa-solid fa-clock" style="font-size:.7rem;"></i>
                                    <?= date('h:i A', strtotime($appt['appt_time'])) ?>
                                </div>
                            </div>
                            <div class="appt-actions">
                                <?php
                                $statusMap = [
                                    'pending'   => ['badge-pending', 'অপেক্ষমান'],
                                    'confirmed' => ['badge-confirmed', 'নিশ্চিত'],
                                ];
                                [$cls, $label] = $statusMap[$appt['status']] ?? ['badge-status', $appt['status']];
                                ?>
                                <span class="badge-status <?= $cls ?>"><?= $label ?></span>
                                <?php if ($appt['appt_type'] === 'online' && $appt['status'] === 'confirmed' && $appt['room_id']): ?>
                                    <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>"
                                       class="action-btn btn-join">
                                        <i class="fa-solid fa-video"></i> Join
                                    </a>
                                <?php elseif ($appt['pay_status'] === 'pending'): ?>
                                    <a href="<?= APP_URL ?>/app/views/patient/payment.php?appt=<?= $appt['id'] ?>"
                                       class="action-btn btn-pay">
                                        <i class="fa-solid fa-money-bill"></i> Pay
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div class="right-col anim-5">

            <!-- Prescriptions -->
            <div class="panel">
                <div class="panel-header">
                    <div class="panel-title">
                        <span class="icon icon-teal"><i class="fa-solid fa-file-prescription"></i></span>
                        Prescription
                    </div>
                    <a href="<?= APP_URL ?>/app/views/patient/history.php" class="panel-link">
                        সব দেখুন <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
                <div class="panel-body">
                    <?php if (empty($recentPrescriptions)): ?>
                        <div class="empty-state" style="padding:24px 10px;">
                            <div class="empty-icon" style="width:50px;height:50px;font-size:1.2rem;"><i class="fa-solid fa-file-circle-xmark"></i></div>
                            <p style="margin:0;font-size:.85rem;color:var(--text-muted);">কোনো prescription নেই।</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentPrescriptions as $presc): ?>
                        <a href="<?= APP_URL ?>/app/views/patient/prescription-view.php?id=<?= $presc['id'] ?>"
                           class="presc-item">
                            <div class="presc-item-icon"><i class="fa-solid fa-file-medical"></i></div>
                            <div class="presc-info">
                                <div class="presc-diagnosis"><?= h($presc['diagnosis']) ?></div>
                                <div class="presc-meta">
                                    Dr. <?= h($presc['doctor_name']) ?> &bull;
                                    <?= date('d M Y', strtotime($presc['created_at'])) ?>
                                </div>
                            </div>
                            <i class="fa-solid fa-chevron-right presc-arrow"></i>
                        </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payments -->
            <div class="panel anim-6">
                <div class="panel-header">
                    <div class="panel-title">
                        <span class="icon icon-green"><i class="fa-solid fa-receipt"></i></span>
                        সাম্প্রতিক Payment
                    </div>
                    <a href="<?= APP_URL ?>/app/views/patient/payment.php" class="panel-link">
                        সব দেখুন <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
                <div class="panel-body">
                    <?php if (empty($recentPayments)): ?>
                        <div class="empty-state" style="padding:24px 10px;">
                            <div class="empty-icon" style="width:50px;height:50px;font-size:1.2rem;"><i class="fa-solid fa-receipt"></i></div>
                            <p style="margin:0;font-size:.85rem;color:var(--text-muted);">কোনো payment নেই।</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentPayments as $pay): ?>
                        <?php
                        $methodLabel = strtoupper($pay['payment_method']);
                        $methodClass = match(strtolower($pay['payment_method'])) {
                            'nagad' => 'method-nagad',
                            'bkash' => 'method-bkash',
                            'card'  => 'method-card',
                            default => 'method-other',
                        };
                        $pCls = match($pay['status']) {
                            'paid'     => 'badge-paid paid',
                            'pending'  => 'badge-pending pending',
                            'failed'   => 'badge-failed failed',
                            'refunded' => 'badge-refund',
                            default    => ''
                        };
                        $pLabel = ['paid'=>'পেইড','pending'=>'পেন্ডিং','failed'=>'ব্যর্থ','refunded'=>'রিফান্ড'];
                        $amtCls = match($pay['status']) {
                            'paid' => 'paid', 'pending' => 'pending', 'failed' => 'failed', default => ''
                        };
                        ?>
                        <div class="pay-item">
                            <div class="pay-method-icon <?= $methodClass ?>"><?= $methodLabel ?></div>
                            <div class="pay-info">
                                <div class="pay-name">Dr. <?= h($pay['doctor_name']) ?></div>
                                <div class="pay-meta">
                                    <?= $pay['paid_at'] ? date('d M Y', strtotime($pay['paid_at'])) : 'Pending' ?>
                                </div>
                            </div>
                            <div class="pay-right">
                                <div class="pay-amount <?= $amtCls ?>">৳<?= number_format($pay['amount']) ?></div>
                                <span class="badge-status <?= $pCls ?>" style="margin-top:4px;display:inline-flex;">
                                    <?= $pLabel[$pay['status']] ?? $pay['status'] ?>
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

    <!-- Footer -->
    <div class="dash-footer">
        &copy; <?= date('Y') ?> <?= APP_NAME ?> &mdash; সকল অধিকার সংরক্ষিত
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Mobile nav toggle
const mobileToggle = document.getElementById('mobileToggle');
const mobileNav = document.getElementById('mobileNav');
if (mobileToggle && mobileNav) {
    mobileToggle.addEventListener('click', () => {
        mobileNav.classList.toggle('open');
        const icon = mobileToggle.querySelector('i');
        icon.classList.toggle('fa-bars');
        icon.classList.toggle('fa-xmark');
    });
    // Close on outside click
    document.addEventListener('click', (e) => {
        if (!mobileToggle.contains(e.target) && !mobileNav.contains(e.target)) {
            mobileNav.classList.remove('open');
            const icon = mobileToggle.querySelector('i');
            icon.classList.add('fa-bars');
            icon.classList.remove('fa-xmark');
        }
    });
}

// Stat counter animation
document.querySelectorAll('.stat-val').forEach(el => {
    const text = el.textContent.trim();
    const num = parseInt(text.replace(/[^\d]/g, ''));
    if (!num || num > 99999) return;
    const prefix = text.includes('৳') ? '৳' : '';
    let start = 0;
    const duration = 900;
    const step = (timestamp) => {
        if (!start) start = timestamp;
        const progress = Math.min((timestamp - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        el.textContent = prefix + Math.floor(eased * num).toLocaleString('bn-BD');
        if (progress < 1) requestAnimationFrame(step);
        else el.textContent = text;
    };
    requestAnimationFrame(step);
});
</script>
</body>
</html>