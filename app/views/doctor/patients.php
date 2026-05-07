<?php
// ============================================================
//  MediConnect BD — Doctor Patients List (Redesigned)
//  File : app/views/doctor/patients.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId   = (int)$_SESSION['user_id'];
$doctor   = db_row("SELECT d.* FROM doctors d WHERE d.user_id = ?", [$userId]);
if (!$doctor) redirect('/auth/login.php');
$doctorId = (int)$doctor['id'];

// Filters
$statusFilter = in_array($_GET['status'] ?? '', ['pending','confirmed','done','cancelled']) ? $_GET['status'] : '';
$dateFilter   = $_GET['date'] ?? '';
$typeFilter   = in_array($_GET['type'] ?? '', ['online','in-person']) ? $_GET['type'] : '';
$search       = trim($_GET['q'] ?? '');
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 10;
$offset       = ($page - 1) * $perPage;

// Build query
$where  = "WHERE a.doctor_id = ?";
$params = [$doctorId];

if ($statusFilter) { $where .= " AND a.status = ?";      $params[] = $statusFilter; }
if ($dateFilter)   { $where .= " AND a.appt_date = ?";   $params[] = $dateFilter;   }
if ($typeFilter)   { $where .= " AND a.appt_type = ?";   $params[] = $typeFilter;   }
if ($search)       { $where .= " AND u.name LIKE ?";     $params[] = "%$search%";   }

$total = (int) db_value(
    "SELECT COUNT(*) FROM appointments a JOIN users u ON a.patient_id = u.id $where",
    $params
);

$appointments = db_rows(
    "SELECT a.*, u.name AS patient_name, u.email AS patient_email,
            u.phone AS patient_phone, u.avatar AS patient_avatar,
            p.status AS pay_status, p.amount AS pay_amount, p.payment_method,
            pr.id AS presc_id
     FROM appointments a
     JOIN users u ON a.patient_id = u.id
     LEFT JOIN payments p ON p.appointment_id = a.id
     LEFT JOIN prescriptions pr ON pr.appointment_id = a.id
     $where
     ORDER BY a.appt_date DESC, a.appt_time DESC
     LIMIT $perPage OFFSET $offset",
    $params
);

$totalPages = ceil($total / $perPage);

$statusMap = [
    'pending'   => ['warning',   'অপেক্ষমান', 'fa-clock',         'status-pending'],
    'confirmed' => ['success',   'নিশ্চিত',   'fa-circle-check',  'status-confirmed'],
    'ongoing'   => ['info',      'চলছে',      'fa-circle-play',   'status-ongoing'],
    'done'      => ['secondary', 'সম্পন্ন',   'fa-check-double',  'status-done'],
    'cancelled' => ['danger',    'বাতিল',     'fa-circle-xmark',  'status-cancelled'],
];

// Stats
$stats = [
    'total'     => $total,
    'pending'   => (int) db_value("SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = ? AND a.status='pending'",   [$doctorId]),
    'confirmed' => (int) db_value("SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = ? AND a.status='confirmed'", [$doctorId]),
    'done'      => (int) db_value("SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = ? AND a.status='done'",      [$doctorId]),
];

$pageTitle = 'রোগীর তালিকা';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Noto+Serif+Bengali:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Libs -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">

<style>
/* ──────────────────────────────────────────────
   CSS Variables & Root
────────────────────────────────────────────── */
:root {
    --primary:       #1a6ef5;
    --primary-light: #e8f0fe;
    --primary-dark:  #1354c4;
    --accent:        #06c98c;
    --accent-light:  #e6faf4;
    --warning-c:     #f59e0b;
    --warning-light: #fef3c7;
    --danger-c:      #ef4444;
    --danger-light:  #fee2e2;
    --surface:       #ffffff;
    --surface-2:     #f8fafc;
    --surface-3:     #f1f5f9;
    --border:        #e2e8f0;
    --text-main:     #0f172a;
    --text-sub:      #64748b;
    --text-muted:    #94a3b8;
    --shadow-sm:     0 1px 3px rgba(0,0,0,.06), 0 1px 2px rgba(0,0,0,.04);
    --shadow-md:     0 4px 16px rgba(0,0,0,.08), 0 2px 6px rgba(0,0,0,.05);
    --shadow-lg:     0 10px 40px rgba(0,0,0,.10), 0 4px 12px rgba(0,0,0,.06);
    --radius-sm:     8px;
    --radius-md:     14px;
    --radius-lg:     20px;
    --radius-xl:     28px;
    --font-bn:       'Hind Siliguri', 'Noto Serif Bengali', sans-serif;
    --font-en:       'Plus Jakarta Sans', sans-serif;
    --transition:    .22s cubic-bezier(.4,0,.2,1);
}

/* ──────────────────────────────────────────────
   Base
────────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; }

body {
    background: var(--surface-2);
    font-family: var(--font-bn);
    color: var(--text-main);
    -webkit-font-smoothing: antialiased;
}

/* ──────────────────────────────────────────────
   Page Hero / Header Strip
────────────────────────────────────────────── */
.page-hero {
    background: linear-gradient(135deg, #1a6ef5 0%, #0f4cc4 60%, #083fa3 100%);
    padding: 2rem 0 4.5rem;
    position: relative;
    overflow: hidden;
}
.page-hero::before {
    content: '';
    position: absolute;
    top: -60px; right: -80px;
    width: 340px; height: 340px;
    border-radius: 50%;
    background: rgba(255,255,255,.06);
}
.page-hero::after {
    content: '';
    position: absolute;
    bottom: -100px; left: -60px;
    width: 260px; height: 260px;
    border-radius: 50%;
    background: rgba(255,255,255,.04);
}
.page-hero .container { position: relative; z-index: 2; }

.hero-title {
    font-family: var(--font-bn);
    font-weight: 700;
    font-size: clamp(1.4rem, 3vw, 2rem);
    color: #fff;
    letter-spacing: -0.3px;
    margin-bottom: 2px;
}
.hero-subtitle {
    font-family: var(--font-en);
    font-size: .82rem;
    color: rgba(255,255,255,.72);
    font-weight: 400;
}

.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 18px;
    background: rgba(255,255,255,.15);
    border: 1px solid rgba(255,255,255,.25);
    border-radius: 50px;
    color: #fff;
    font-size: .82rem;
    font-family: var(--font-en);
    font-weight: 500;
    text-decoration: none;
    backdrop-filter: blur(6px);
    transition: var(--transition);
}
.btn-back:hover {
    background: rgba(255,255,255,.25);
    color: #fff;
    transform: translateX(-2px);
}

/* ──────────────────────────────────────────────
   Stat Cards (float over hero)
────────────────────────────────────────────── */
.stats-row {
    margin-top: -56px;
    position: relative;
    z-index: 10;
}

.stat-card {
    background: var(--surface);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-md);
    padding: 1.2rem 1.4rem;
    border: 1px solid var(--border);
    transition: var(--transition);
    cursor: default;
    overflow: hidden;
    position: relative;
}
.stat-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    border-radius: var(--radius-lg) var(--radius-lg) 0 0;
}
.stat-card.sc-total::before  { background: var(--primary); }
.stat-card.sc-pending::before { background: var(--warning-c); }
.stat-card.sc-confirm::before { background: var(--accent); }
.stat-card.sc-done::before    { background: var(--text-sub); }

.stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-lg); }

.stat-icon {
    width: 44px; height: 44px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.sc-total  .stat-icon { background: var(--primary-light);  color: var(--primary); }
.sc-pending .stat-icon { background: var(--warning-light); color: var(--warning-c); }
.sc-confirm .stat-icon { background: var(--accent-light);  color: var(--accent); }
.sc-done   .stat-icon { background: var(--surface-3);      color: var(--text-sub); }

.stat-num {
    font-family: var(--font-en);
    font-size: 1.8rem;
    font-weight: 800;
    line-height: 1;
    color: var(--text-main);
}
.stat-label {
    font-size: .78rem;
    color: var(--text-sub);
    margin-top: 3px;
    font-family: var(--font-bn);
}

/* ──────────────────────────────────────────────
   Filter Card
────────────────────────────────────────────── */
.filter-card {
    background: var(--surface);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border);
    padding: 1.25rem 1.5rem;
}

.filter-label {
    font-size: .73rem;
    font-weight: 600;
    color: var(--text-sub);
    text-transform: uppercase;
    letter-spacing: .6px;
    margin-bottom: 6px;
    font-family: var(--font-en);
    display: block;
}

.form-control, .form-select {
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm) !important;
    font-size: .85rem;
    padding: .5rem .8rem;
    color: var(--text-main);
    background: var(--surface-2);
    transition: var(--transition);
    font-family: var(--font-bn);
}
.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(26,110,245,.12);
    background: var(--surface);
    outline: none;
}

.search-wrap {
    position: relative;
}
.search-wrap .search-icon {
    position: absolute;
    left: 11px; top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    font-size: .85rem;
    pointer-events: none;
}
.search-wrap .form-control { padding-left: 2.2rem; }

.btn-filter {
    background: var(--primary);
    color: #fff;
    border: none;
    border-radius: 50px;
    padding: .52rem 1.4rem;
    font-size: .83rem;
    font-weight: 600;
    font-family: var(--font-bn);
    display: inline-flex; align-items: center; gap: 6px;
    transition: var(--transition);
    white-space: nowrap;
}
.btn-filter:hover { background: var(--primary-dark); color: #fff; transform: translateY(-1px); }

.btn-reset {
    background: var(--surface-3);
    color: var(--text-sub);
    border: 1.5px solid var(--border);
    border-radius: 50px;
    padding: .52rem .9rem;
    font-size: .83rem;
    transition: var(--transition);
    display: inline-flex; align-items: center; justify-content: center;
}
.btn-reset:hover { background: var(--danger-light); border-color: var(--danger-c); color: var(--danger-c); }

/* Active filter badge */
.active-filters {
    display: flex; flex-wrap: wrap; gap: 6px;
    align-items: center;
    margin-top: .6rem;
}
.filter-chip {
    display: inline-flex; align-items: center; gap: 5px;
    background: var(--primary-light);
    color: var(--primary-dark);
    border-radius: 50px;
    padding: 3px 10px;
    font-size: .73rem;
    font-weight: 600;
    font-family: var(--font-en);
}
.filter-chip a { color: inherit; margin-left: 2px; text-decoration: none; opacity: .6; }
.filter-chip a:hover { opacity: 1; }

/* ──────────────────────────────────────────────
   Table Card
────────────────────────────────────────────── */
.table-card {
    background: var(--surface);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border);
    overflow: hidden;
}

/* Table header */
.table-card thead th {
    background: var(--surface-2);
    color: var(--text-sub);
    font-family: var(--font-en);
    font-size: .72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .7px;
    padding: .9rem 1rem;
    border-bottom: 1.5px solid var(--border);
    white-space: nowrap;
}

/* Rows */
.patient-row {
    border-bottom: 1px solid var(--border);
    transition: background var(--transition);
    animation: rowIn .3s ease both;
}
.patient-row:last-child { border-bottom: none; }
.patient-row:hover { background: #f8fbff; }

@keyframes rowIn {
    from { opacity: 0; transform: translateY(6px); }
    to   { opacity: 1; transform: translateY(0); }
}

.patient-row td {
    padding: 1rem;
    vertical-align: middle;
    font-size: .85rem;
}

/* Avatar */
.patient-avatar {
    width: 42px; height: 42px;
    border-radius: 12px;
    object-fit: cover;
    border: 2px solid var(--border);
    flex-shrink: 0;
    background: var(--surface-3);
}
.patient-name {
    font-weight: 600;
    color: var(--text-main);
    font-family: var(--font-bn);
    font-size: .88rem;
    line-height: 1.3;
}
.patient-phone {
    font-size: .73rem;
    color: var(--text-muted);
    font-family: var(--font-en);
    margin-top: 1px;
}

/* Date/time */
.appt-date {
    font-family: var(--font-bn);
    font-weight: 600;
    font-size: .83rem;
    color: var(--text-main);
}
.appt-time {
    font-family: var(--font-en);
    font-size: .72rem;
    color: var(--text-muted);
    margin-top: 2px;
}

/* Type badge */
.type-badge {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 4px 10px;
    border-radius: 50px;
    font-size: .73rem;
    font-weight: 600;
    font-family: var(--font-en);
}
.type-online  { background: var(--primary-light); color: var(--primary); }
.type-person  { background: var(--accent-light);  color: #059669; }

/* Status badges */
.status-badge {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 4px 11px;
    border-radius: 50px;
    font-size: .73rem;
    font-weight: 600;
    font-family: var(--font-bn);
    white-space: nowrap;
}
.status-pending   { background: var(--warning-light); color: #b45309; }
.status-confirmed { background: var(--accent-light);  color: #059669; }
.status-ongoing   { background: #dbeafe;              color: #1e40af; }
.status-done      { background: var(--surface-3);     color: var(--text-sub); }
.status-cancelled { background: var(--danger-light);  color: #b91c1c; }

/* Payment */
.pay-amount {
    font-family: var(--font-en);
    font-weight: 700;
    color: #059669;
    font-size: .88rem;
}
.pay-method {
    font-family: var(--font-en);
    font-size: .7rem;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: .5px;
}

/* Action buttons */
.action-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 34px; height: 34px;
    border-radius: 10px;
    border: 1.5px solid var(--border);
    background: var(--surface);
    color: var(--text-sub);
    font-size: .82rem;
    text-decoration: none;
    transition: var(--transition);
    cursor: pointer;
}
.action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(0,0,0,.1);
}
.action-btn.view-btn:hover  { background: var(--primary); color: #fff; border-color: var(--primary); }
.action-btn.presc-btn:hover { background: #06b6d4; color: #fff; border-color: #06b6d4; }
.action-btn.call-btn:hover  { background: var(--primary); color: #fff; border-color: var(--primary); }

/* ──────────────────────────────────────────────
   Empty state
────────────────────────────────────────────── */
.empty-state {
    padding: 5rem 1rem;
    text-align: center;
}
.empty-icon {
    width: 80px; height: 80px;
    border-radius: 50%;
    background: var(--surface-3);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.8rem;
    color: var(--text-muted);
    margin: 0 auto 1.2rem;
}
.empty-title {
    font-family: var(--font-bn);
    font-size: 1rem;
    font-weight: 600;
    color: var(--text-main);
    margin-bottom: 4px;
}
.empty-sub {
    font-size: .82rem;
    color: var(--text-muted);
    font-family: var(--font-bn);
}

/* ──────────────────────────────────────────────
   Pagination
────────────────────────────────────────────── */
.custom-pagination {
    display: flex; gap: 5px; flex-wrap: wrap;
    justify-content: center;
    padding: 1.2rem;
}
.page-pill {
    display: inline-flex; align-items: center; justify-content: center;
    width: 36px; height: 36px;
    border-radius: 10px;
    border: 1.5px solid var(--border);
    background: var(--surface);
    color: var(--text-sub);
    font-size: .82rem;
    font-family: var(--font-en);
    font-weight: 600;
    text-decoration: none;
    transition: var(--transition);
}
.page-pill:hover { border-color: var(--primary); color: var(--primary); }
.page-pill.active { background: var(--primary); color: #fff; border-color: var(--primary); }

/* ──────────────────────────────────────────────
   Modal redesign
────────────────────────────────────────────── */
.modal-content {
    border: none;
    border-radius: var(--radius-xl);
    box-shadow: var(--shadow-lg);
    overflow: hidden;
}
.modal-hero {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    padding: 1.6rem 1.6rem 1.2rem;
    position: relative;
}
.modal-hero::after {
    content: '';
    position: absolute;
    bottom: -20px; right: -20px;
    width: 120px; height: 120px;
    border-radius: 50%;
    background: rgba(255,255,255,.07);
}
.modal-patient-avatar {
    width: 62px; height: 62px;
    border-radius: 16px;
    object-fit: cover;
    border: 3px solid rgba(255,255,255,.3);
}
.modal-patient-name {
    font-family: var(--font-bn);
    font-size: 1.05rem;
    font-weight: 700;
    color: #fff;
    line-height: 1.3;
}
.modal-patient-meta {
    font-size: .78rem;
    color: rgba(255,255,255,.72);
    font-family: var(--font-en);
}
.modal-close-btn {
    position: absolute;
    top: 14px; right: 16px;
    width: 30px; height: 30px;
    border-radius: 8px;
    background: rgba(255,255,255,.15);
    border: none;
    color: #fff;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer;
    transition: var(--transition);
}
.modal-close-btn:hover { background: rgba(255,255,255,.28); }

.detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .75rem;
    padding: 1.4rem;
}
.detail-item {
    background: var(--surface-2);
    border-radius: var(--radius-sm);
    padding: .75rem 1rem;
    border: 1px solid var(--border);
}
.detail-item.full { grid-column: 1 / -1; }
.detail-lbl {
    font-size: .68rem;
    color: var(--text-muted);
    font-family: var(--font-en);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .6px;
    margin-bottom: 3px;
}
.detail-val {
    font-size: .88rem;
    color: var(--text-main);
    font-family: var(--font-bn);
    font-weight: 500;
}

.modal-actions {
    display: flex; gap: .6rem;
    padding: 0 1.4rem 1.4rem;
    flex-wrap: wrap;
}
.modal-action-btn {
    flex: 1;
    min-width: 120px;
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    padding: .62rem 1rem;
    border-radius: 10px;
    font-size: .82rem;
    font-weight: 600;
    font-family: var(--font-bn);
    text-decoration: none;
    border: 1.5px solid transparent;
    transition: var(--transition);
    cursor: pointer;
}
.mab-primary { background: var(--primary); color: #fff; }
.mab-primary:hover { background: var(--primary-dark); color: #fff; transform: translateY(-1px); }
.mab-teal { background: #0891b2; color: #fff; }
.mab-teal:hover { background: #0e7490; color: #fff; }
.mab-outline { background: transparent; border-color: var(--border); color: var(--text-sub); }
.mab-outline:hover { border-color: var(--primary); color: var(--primary); }

/* ──────────────────────────────────────────────
   Mobile Card View (< 768px)
────────────────────────────────────────────── */
.mobile-cards { display: none; }

@media (max-width: 767.98px) {
    .desktop-table { display: none; }
    .mobile-cards  { display: block; }

    .page-hero { padding: 1.4rem 0 3.8rem; }
    .hero-title { font-size: 1.25rem; }
    .stat-card { padding: 1rem; }
    .stat-num  { font-size: 1.5rem; }
    .filter-card { padding: 1rem; }
}

.appt-card {
    background: var(--surface);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    margin-bottom: .9rem;
    animation: rowIn .3s ease both;
    transition: var(--transition);
}
.appt-card:hover { box-shadow: var(--shadow-md); transform: translateY(-2px); }

.appt-card-top {
    padding: 1rem;
    display: flex; align-items: center; gap: .8rem;
    border-bottom: 1px solid var(--border);
}
.appt-card-body {
    padding: .85rem 1rem;
    display: grid; grid-template-columns: 1fr 1fr;
    gap: .5rem;
}
.appt-card-field { }
.acf-label {
    font-size: .68rem;
    color: var(--text-muted);
    font-family: var(--font-en);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
}
.acf-value {
    font-size: .82rem;
    color: var(--text-main);
    font-family: var(--font-bn);
    font-weight: 500;
    margin-top: 1px;
}
.appt-card-footer {
    padding: .65rem 1rem;
    background: var(--surface-2);
    display: flex; gap: .5rem; justify-content: flex-end;
    border-top: 1px solid var(--border);
}

/* ──────────────────────────────────────────────
   Misc
────────────────────────────────────────────── */
.section-gap { margin-bottom: 1.2rem; }

/* Staggered animation for stat cards */
.stat-card:nth-child(1) { animation-delay: .05s; }
.stat-card:nth-child(2) { animation-delay: .10s; }
.stat-card:nth-child(3) { animation-delay: .15s; }
.stat-card:nth-child(4) { animation-delay: .20s; }
@keyframes cardIn {
    from { opacity: 0; transform: translateY(12px); }
    to   { opacity: 1; transform: translateY(0); }
}
.stat-card { animation: cardIn .4s ease both; }

/* Responsive table */
@media (max-width: 991.98px) {
    .hide-md { display: none; }
}
@media (max-width: 575.98px) {
    .detail-grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<!-- ══════════════════════════════════════════
     PAGE HERO
══════════════════════════════════════════ -->
<div class="page-hero">
    <div class="container">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
            <div>
                <div class="hero-title">
                    <i class="fa-solid fa-users me-2 opacity-75"></i>রোগীর তালিকা
                </div>
                <div class="hero-subtitle mt-1">
                    মোট <strong class="text-white"><?= number_format($stats['total']) ?></strong> টি অ্যাপয়েন্টমেন্ট রেকর্ড করা আছে
                </div>
            </div>
            <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="btn-back">
                <i class="fa-solid fa-arrow-left"></i> ড্যাশবোর্ড
            </a>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════
     STAT CARDS
══════════════════════════════════════════ -->
<div class="container stats-row section-gap">
    <div class="row g-3">
        <div class="col-6 col-md-3">
            <div class="stat-card sc-total">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="fa-solid fa-calendar-days"></i></div>
                    <div>
                        <div class="stat-num"><?= number_format($stats['total']) ?></div>
                        <div class="stat-label">মোট অ্যাপয়েন্টমেন্ট</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card sc-pending">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="fa-solid fa-clock"></i></div>
                    <div>
                        <div class="stat-num"><?= $stats['pending'] ?></div>
                        <div class="stat-label">অপেক্ষমান</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card sc-confirm">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
                    <div>
                        <div class="stat-num"><?= $stats['confirmed'] ?></div>
                        <div class="stat-label">নিশ্চিত</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card sc-done">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="fa-solid fa-check-double"></i></div>
                    <div>
                        <div class="stat-num"><?= $stats['done'] ?></div>
                        <div class="stat-label">সম্পন্ন</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════
     MAIN CONTENT
══════════════════════════════════════════ -->
<div class="container pb-5">

    <!-- Filter Card -->
    <div class="filter-card section-gap">
        <form method="GET" id="filterForm">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-lg-3">
                    <label class="filter-label">রোগীর নাম খুঁজুন</label>
                    <div class="search-wrap">
                        <i class="fa-solid fa-magnifying-glass search-icon"></i>
                        <input type="text" class="form-control" name="q"
                               placeholder="নাম লিখুন..." value="<?= h($search) ?>"
                               autocomplete="off">
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <label class="filter-label">অবস্থা</label>
                    <select class="form-select" name="status">
                        <option value="">সব</option>
                        <option value="pending"   <?= $statusFilter === 'pending'   ? 'selected' : '' ?>>অপেক্ষমান</option>
                        <option value="confirmed" <?= $statusFilter === 'confirmed' ? 'selected' : '' ?>>নিশ্চিত</option>
                        <option value="done"      <?= $statusFilter === 'done'      ? 'selected' : '' ?>>সম্পন্ন</option>
                        <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>বাতিল</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="filter-label">ধরন</label>
                    <select class="form-select" name="type">
                        <option value="">সব</option>
                        <option value="online"    <?= $typeFilter === 'online'    ? 'selected' : '' ?>>অনলাইন</option>
                        <option value="in-person" <?= $typeFilter === 'in-person' ? 'selected' : '' ?>>সরাসরি</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="filter-label">তারিখ</label>
                    <input type="date" class="form-control" name="date" value="<?= h($dateFilter) ?>">
                </div>
                <div class="col-6 col-md d-flex gap-2 align-items-end">
                    <button type="submit" class="btn-filter flex-grow-1">
                        <i class="fa-solid fa-filter"></i> ফিল্টার
                    </button>
                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn-reset" title="রিসেট">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                </div>
            </div>
        </form>

        <?php
        $chips = [];
        if ($search)       $chips[] = ['label' => 'নাম: ' . h($search),          'key' => 'q'];
        if ($statusFilter) $chips[] = ['label' => 'অবস্থা: ' . ($statusMap[$statusFilter][1] ?? $statusFilter), 'key' => 'status'];
        if ($typeFilter)   $chips[] = ['label' => 'ধরন: ' . ($typeFilter === 'online' ? 'অনলাইন' : 'সরাসরি'), 'key' => 'type'];
        if ($dateFilter)   $chips[] = ['label' => 'তারিখ: ' . $dateFilter,        'key' => 'date'];
        if ($chips):
        ?>
        <div class="active-filters mt-2">
            <span style="font-size:.7rem;color:var(--text-muted);font-family:var(--font-en);">Active:</span>
            <?php foreach ($chips as $chip):
                $removeParams = $_GET;
                unset($removeParams[$chip['key']]);
            ?>
            <span class="filter-chip">
                <?= $chip['label'] ?>
                <a href="?<?= http_build_query($removeParams) ?>"><i class="fa-solid fa-xmark"></i></a>
            </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════
         DESKTOP TABLE
    ═══════════════════════════════ -->
    <div class="table-card desktop-table">
        <?php if (empty($appointments)): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-calendar-xmark"></i></div>
                <div class="empty-title">কোনো অ্যাপয়েন্টমেন্ট পাওয়া যায়নি</div>
                <div class="empty-sub">ফিল্টার পরিবর্তন করে আবার চেষ্টা করুন</div>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0" style="min-width:700px;">
                    <thead>
                        <tr>
                            <th style="padding-left:1.2rem;">রোগী</th>
                            <th>তারিখ ও সময়</th>
                            <th>ধরন</th>
                            <th>অবস্থা</th>
                            <th class="hide-md">পেমেন্ট</th>
                            <th class="text-end" style="padding-right:1.2rem;">অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($appointments as $i => $appt):
                        [$cls, $label, $icon, $statusClass] = $statusMap[$appt['status']] ?? ['secondary', $appt['status'], 'fa-circle', 'status-done'];
                    ?>
                        <tr class="patient-row" style="animation-delay: <?= $i * .04 ?>s;">
                            <!-- Patient -->
                            <td style="padding-left:1.2rem;">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                                         class="patient-avatar"
                                         onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                                    <div>
                                        <div class="patient-name"><?= h($appt['patient_name']) ?></div>
                                        <div class="patient-phone"><?= h($appt['patient_phone'] ?? '') ?></div>
                                    </div>
                                </div>
                            </td>

                            <!-- Date/Time -->
                            <td>
                                <div class="appt-date"><?= bangla_date($appt['appt_date']) ?></div>
                                <div class="appt-time"><?= date('h:i A', strtotime($appt['appt_time'])) ?></div>
                            </td>

                            <!-- Type -->
                            <td>
                                <?php if ($appt['appt_type'] === 'online'): ?>
                                    <span class="type-badge type-online">
                                        <i class="fa-solid fa-video"></i> অনলাইন
                                    </span>
                                <?php else: ?>
                                    <span class="type-badge type-person">
                                        <i class="fa-solid fa-hospital-user"></i> সরাসরি
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Status -->
                            <td>
                                <span class="status-badge <?= $statusClass ?>">
                                    <i class="fa-solid <?= $icon ?>" style="font-size:.6rem;"></i>
                                    <?= $label ?>
                                </span>
                            </td>

                            <!-- Payment -->
                            <td class="hide-md">
                                <?php if ($appt['pay_amount']): ?>
                                    <div class="pay-amount">৳<?= number_format($appt['pay_amount']) ?></div>
                                    <div class="pay-method"><?= strtoupper($appt['payment_method'] ?? '') ?></div>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);font-size:.8rem;">—</span>
                                <?php endif; ?>
                            </td>

                            <!-- Actions -->
                            <td class="text-end" style="padding-right:1.2rem;">
                                <div class="d-flex gap-1 justify-content-end">
                                    <?php if (in_array($appt['status'], ['confirmed','ongoing','done'])): ?>
                                        <a href="<?= APP_URL ?>/app/views/doctor/prescription.php?appt=<?= $appt['id'] ?>"
                                           class="action-btn presc-btn" title="প্রেসক্রিপশন">
                                            <i class="fa-solid fa-file-medical"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($appt['status'] === 'confirmed' && $appt['appt_type'] === 'online'): ?>
                                        <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>"
                                           class="action-btn call-btn" title="ভিডিও কল">
                                            <i class="fa-solid fa-video"></i>
                                        </a>
                                    <?php endif; ?>
                                    <button class="action-btn view-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#detailModal<?= $appt['id'] ?>"
                                            title="বিস্তারিত দেখুন">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="custom-pagination" style="border-top:1px solid var(--border);">
                    <?php if ($page > 1): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>"
                           class="page-pill" title="আগের পাতা">
                            <i class="fa-solid fa-chevron-left" style="font-size:.7rem;"></i>
                        </a>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
                           class="page-pill <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>"
                           class="page-pill" title="পরের পাতা">
                            <i class="fa-solid fa-chevron-right" style="font-size:.7rem;"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════
         MOBILE CARDS
    ═══════════════════════════════ -->
    <div class="mobile-cards">
        <?php if (empty($appointments)): ?>
            <div class="empty-state" style="background:var(--surface);border-radius:var(--radius-lg);border:1px solid var(--border);">
                <div class="empty-icon"><i class="fa-solid fa-calendar-xmark"></i></div>
                <div class="empty-title">কোনো অ্যাপয়েন্টমেন্ট পাওয়া যায়নি</div>
                <div class="empty-sub">ফিল্টার পরিবর্তন করে আবার চেষ্টা করুন</div>
            </div>
        <?php else: ?>
            <?php foreach ($appointments as $i => $appt):
                [$cls, $label, $icon, $statusClass] = $statusMap[$appt['status']] ?? ['secondary', $appt['status'], 'fa-circle', 'status-done'];
            ?>
            <div class="appt-card" style="animation-delay:<?= $i * .05 ?>s;">
                <div class="appt-card-top">
                    <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                         class="patient-avatar"
                         onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                    <div class="flex-grow-1 min-w-0">
                        <div class="patient-name"><?= h($appt['patient_name']) ?></div>
                        <div class="patient-phone"><?= h($appt['patient_phone'] ?? '') ?></div>
                    </div>
                    <span class="status-badge <?= $statusClass ?>" style="font-size:.68rem;">
                        <i class="fa-solid <?= $icon ?>" style="font-size:.55rem;"></i> <?= $label ?>
                    </span>
                </div>
                <div class="appt-card-body">
                    <div class="appt-card-field">
                        <div class="acf-label">তারিখ</div>
                        <div class="acf-value"><?= bangla_date($appt['appt_date']) ?></div>
                    </div>
                    <div class="appt-card-field">
                        <div class="acf-label">সময়</div>
                        <div class="acf-value"><?= date('h:i A', strtotime($appt['appt_time'])) ?></div>
                    </div>
                    <div class="appt-card-field">
                        <div class="acf-label">ধরন</div>
                        <div>
                            <?php if ($appt['appt_type'] === 'online'): ?>
                                <span class="type-badge type-online" style="font-size:.68rem;padding:3px 8px;">
                                    <i class="fa-solid fa-video"></i> অনলাইন
                                </span>
                            <?php else: ?>
                                <span class="type-badge type-person" style="font-size:.68rem;padding:3px 8px;">
                                    <i class="fa-solid fa-hospital-user"></i> সরাসরি
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="appt-card-field">
                        <div class="acf-label">পেমেন্ট</div>
                        <?php if ($appt['pay_amount']): ?>
                            <div class="pay-amount" style="font-size:.82rem;">৳<?= number_format($appt['pay_amount']) ?></div>
                        <?php else: ?>
                            <div class="acf-value">—</div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="appt-card-footer">
                    <?php if (in_array($appt['status'], ['confirmed','ongoing','done'])): ?>
                        <a href="<?= APP_URL ?>/app/views/doctor/prescription.php?appt=<?= $appt['id'] ?>"
                           class="action-btn presc-btn" title="প্রেসক্রিপশন">
                            <i class="fa-solid fa-file-medical"></i>
                        </a>
                    <?php endif; ?>
                    <?php if ($appt['status'] === 'confirmed' && $appt['appt_type'] === 'online'): ?>
                        <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>"
                           class="action-btn call-btn" title="ভিডিও কল">
                            <i class="fa-solid fa-video"></i>
                        </a>
                    <?php endif; ?>
                    <button class="action-btn view-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#detailModal<?= $appt['id'] ?>">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Mobile Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="custom-pagination">
                    <?php if ($page > 1): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-pill">
                            <i class="fa-solid fa-chevron-left" style="font-size:.7rem;"></i>
                        </a>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
                           class="page-pill <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-pill">
                            <i class="fa-solid fa-chevron-right" style="font-size:.7rem;"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

</div><!-- /container -->


<!-- ══════════════════════════════════════════
     DETAIL MODALS
══════════════════════════════════════════ -->
<?php foreach ($appointments as $appt):
    [$cls, $label, $icon, $statusClass] = $statusMap[$appt['status']] ?? ['secondary', $appt['status'], 'fa-circle', 'status-done'];
?>
<div class="modal fade" id="detailModal<?= $appt['id'] ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
        <div class="modal-content">

            <!-- Modal Hero -->
            <div class="modal-hero">
                <button class="modal-close-btn" data-bs-dismiss="modal">
                    <i class="fa-solid fa-xmark" style="font-size:.75rem;"></i>
                </button>
                <div class="d-flex align-items-center gap-3">
                    <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                         class="modal-patient-avatar"
                         onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                    <div>
                        <div class="modal-patient-name"><?= h($appt['patient_name']) ?></div>
                        <div class="modal-patient-meta"><?= h($appt['patient_email']) ?></div>
                        <div class="modal-patient-meta"><?= h($appt['patient_phone'] ?? '') ?></div>
                    </div>
                </div>
            </div>

            <!-- Detail Grid -->
            <div class="detail-grid">
                <div class="detail-item">
                    <div class="detail-lbl">তারিখ</div>
                    <div class="detail-val"><?= bangla_date($appt['appt_date']) ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-lbl">সময়</div>
                    <div class="detail-val"><?= date('h:i A', strtotime($appt['appt_time'])) ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-lbl">ধরন</div>
                    <div class="detail-val"><?= $appt['appt_type'] === 'online' ? 'অনলাইন' : 'সরাসরি' ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-lbl">অবস্থা</div>
                    <div>
                        <span class="status-badge <?= $statusClass ?>" style="font-size:.72rem;">
                            <i class="fa-solid <?= $icon ?>" style="font-size:.55rem;"></i> <?= $label ?>
                        </span>
                    </div>
                </div>
                <?php if ($appt['pay_amount']): ?>
                <div class="detail-item">
                    <div class="detail-lbl">পেমেন্ট</div>
                    <div class="pay-amount" style="font-size:.9rem;">৳<?= number_format($appt['pay_amount']) ?></div>
                    <div class="pay-method"><?= strtoupper($appt['payment_method'] ?? '') ?></div>
                </div>
                <?php endif; ?>
                <div class="detail-item full">
                    <div class="detail-lbl">সমস্যা / অভিযোগ</div>
                    <div class="detail-val"><?= h($appt['complaint'] ?? '—') ?></div>
                </div>
            </div>

            <!-- Actions -->
            <div class="modal-actions">
                <?php if (in_array($appt['status'], ['confirmed','ongoing','done'])): ?>
                    <a href="<?= APP_URL ?>/app/views/doctor/prescription.php?appt=<?= $appt['id'] ?>"
                       class="modal-action-btn mab-teal">
                        <i class="fa-solid fa-file-medical"></i> প্রেসক্রিপশন
                    </a>
                <?php endif; ?>
                <?php if ($appt['status'] === 'confirmed' && $appt['appt_type'] === 'online'): ?>
                    <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>"
                       class="modal-action-btn mab-primary">
                        <i class="fa-solid fa-video"></i> ভিডিও কল
                    </a>
                <?php endif; ?>
                <button class="modal-action-btn mab-outline" data-bs-dismiss="modal">
                    <i class="fa-solid fa-xmark"></i> বন্ধ করুন
                </button>
            </div>

        </div>
    </div>
</div>
<?php endforeach; ?>


<?php include '../partials/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto-submit filter on select change
document.querySelectorAll('#filterForm select').forEach(sel => {
    sel.addEventListener('change', () => document.getElementById('filterForm').submit());
});

// Live search debounce
(function() {
    const q = document.querySelector('#filterForm input[name="q"]');
    if (!q) return;
    let t;
    q.addEventListener('input', function() {
        clearTimeout(t);
        t = setTimeout(() => document.getElementById('filterForm').submit(), 500);
    });
})();

// Fade in rows with staggered delay
document.querySelectorAll('.patient-row, .appt-card').forEach((el, i) => {
    el.style.animationDelay = (i * 0.04) + 's';
});
</script>
</body>
</html>