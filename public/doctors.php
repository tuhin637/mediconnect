<?php
// ============================================================
//  MediConnect BD — Doctor List / Search Page (Redesigned)
//  File : public/doctors.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

// Filters from GET
$search     = trim($_GET['search']     ?? '');
$speciality = trim($_GET['speciality'] ?? '');
$min_fee    = isset($_GET['min_fee'])  && $_GET['min_fee']  !== '' ? (int)$_GET['min_fee']  : 0;
$max_fee    = isset($_GET['max_fee'])  && $_GET['max_fee']  !== '' ? (int)$_GET['max_fee']  : 9999;
$sort       = $_GET['sort']            ?? 'rating';
$available  = isset($_GET['available']);
$page       = max(1, (int)($_GET['page'] ?? 1));
$offset     = ($page - 1) * DOCTORS_PER_PAGE;

// Build WHERE
$where  = ["d.is_verified = 1", "u.is_active = 1"];
$params = [];

if ($search) {
    $where[]  = "(u.name LIKE ? OR d.speciality LIKE ? OR d.hospital_name LIKE ?)";
    $like     = "%$search%";
    $params   = array_merge($params, [$like, $like, $like]);
}
if ($speciality) {
    $where[]  = "d.speciality = ?";
    $params[] = $speciality;
}
if ($min_fee > 0) {
    $where[]  = "d.consultation_fee >= ?";
    $params[] = $min_fee;
}
if ($max_fee < 9999) {
    $where[]  = "d.consultation_fee <= ?";
    $params[] = $max_fee;
}
if ($available) {
    $where[] = "d.is_available = 1";
}

$whereSQL = "WHERE " . implode(" AND ", $where);

$sortMap = [
    'rating'     => 'd.rating DESC, d.total_reviews DESC',
    'fee_low'    => 'd.consultation_fee ASC',
    'fee_high'   => 'd.consultation_fee DESC',
    'experience' => 'd.experience_years DESC',
    'newest'     => 'd.id DESC',
];
$orderSQL = "ORDER BY " . ($sortMap[$sort] ?? $sortMap['rating']);

$totalDoctors = (int) db_value(
    "SELECT COUNT(*) FROM doctors d JOIN users u ON d.user_id = u.id $whereSQL",
    $params
);
$totalPages = max(1, (int) ceil($totalDoctors / DOCTORS_PER_PAGE));

// Hero stats: সবসময় সব verified doctor এর count দেখাবে (filter ছাড়া)
$totalDoctorsAll = (int) db_value(
    "SELECT COUNT(*) FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.is_verified = 1 AND u.is_active = 1"
);

$doctors = db_rows(
    "SELECT d.id, u.name, u.avatar, u.gender,
            d.speciality, d.qualification, d.experience_years,
            d.consultation_fee, d.chamber_fee, d.hospital_name,
            d.rating, d.total_reviews, d.total_patients, d.is_available, d.bio
     FROM doctors d
     JOIN users u ON d.user_id = u.id
     $whereSQL
     $orderSQL
     LIMIT ? OFFSET ?",
    array_merge($params, [DOCTORS_PER_PAGE, $offset])
);

$specialities = db_rows("SELECT name FROM specialities ORDER BY name");

// Speciality icon map
$specIcons = [
    'হৃদরোগ'          => ['fa-heart-pulse',    '#fee2e2', '#e11d48'],
    'শিশু'            => ['fa-baby',           '#fef3c7', '#d97706'],
    'গাইনোকোলজি'     => ['fa-venus',          '#fce7f3', '#db2777'],
    'নিউরোলজি'       => ['fa-brain',          '#ede9fe', '#7c3aed'],
    'অর্থোপেডিক'     => ['fa-bone',           '#dbeafe', '#2563eb'],
    'চর্মরোগ'         => ['fa-hand-dots',      '#dcfce7', '#16a34a'],
    'চক্ষু'           => ['fa-eye',            '#cffafe', '#0891b2'],
    'দন্ত'            => ['fa-tooth',          '#f0fdf4', '#15803d'],
    'কিডনি'           => ['fa-kidneys',        '#fffbeb', '#b45309'],
];

$hasFilters = $search || $speciality || $min_fee > 0 || $max_fee < 9999 || $available;
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ডাক্তার খুঁজুন — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">

    <style>
    *, *::before, *::after { box-sizing: border-box; }

    :root {
        --primary: #2563eb;
        --primary-light: #eff6ff;
        --primary-dark: #1d4ed8;
        --success: #059669;
        --success-light: #ecfdf5;
        --amber: #d97706;
        --rose: #e11d48;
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
        --shadow-hover: 0 8px 24px rgba(0,0,0,0.1), 0 2px 8px rgba(0,0,0,0.06);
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
    }

    /* ── NAVBAR (same as dashboard) ── */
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
    .mc-navbar .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; margin-right: auto; }
    .brand-logo {
        width: 38px; height: 38px;
        background: linear-gradient(135deg, var(--primary), #60a5fa);
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1rem; color: #fff;
        box-shadow: 0 4px 12px rgba(37,99,235,0.25);
    }
    .brand-name { font-family: var(--font-heading); font-weight: 800; font-size: 1.1rem; color: var(--primary); }
    .mc-navbar .nav-links { display: flex; align-items: center; gap: 4px; list-style: none; margin: 0; padding: 0; }
    .nav-links .nav-link {
        display: flex; align-items: center; gap: 7px;
        padding: 8px 16px; border-radius: 50px;
        font-size: .875rem; font-weight: 500;
        color: var(--text-muted); text-decoration: none;
        transition: var(--transition);
    }
    .nav-links .nav-link:hover { background: var(--bg); color: var(--text); }
    .nav-links .nav-link.active { background: var(--primary-light); color: var(--primary); font-weight: 600; }
    .mc-navbar .nav-right { display: flex; align-items: center; gap: 8px; margin-left: 20px; }
    .icon-btn {
        width: 40px; height: 40px; border: none; background: var(--bg);
        border-radius: 12px; display: flex; align-items: center; justify-content: center;
        cursor: pointer; color: var(--text-muted); font-size: 1rem;
        transition: var(--transition); position: relative;
    }
    .icon-btn:hover { background: var(--primary-light); color: var(--primary); }
    .icon-btn .badge-count {
        position: absolute; top: 4px; right: 4px;
        background: var(--rose); color: #fff; font-size: .6rem; font-weight: 700;
        width: 16px; height: 16px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid #fff;
    }
    .user-pill {
        display: flex; align-items: center; gap: 8px;
        padding: 5px 12px 5px 5px;
        border: 1px solid var(--border); border-radius: 50px;
        background: #fff; cursor: pointer;
        transition: var(--transition); text-decoration: none; color: var(--text);
    }
    .user-pill:hover { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,.08); color: var(--text); }
    .user-pill img { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; }
    .user-pill .user-name { font-size: .85rem; font-weight: 600; font-family: var(--font-heading); }
    .user-pill .chevron { font-size: .7rem; color: var(--text-light); }
    .navbar-toggler-mc { display: none; border: none; background: var(--bg); padding: 8px; border-radius: 10px; cursor: pointer; color: var(--text-muted); font-size: 1.2rem; }

    /* ── HERO SEARCH ── */
    .search-hero {
        background: linear-gradient(135deg, #1e40af 0%, #2563eb 60%, #0ea5e9 100%);
        padding: 48px 0 64px;
        position: relative;
        overflow: hidden;
    }
    .search-hero::before {
        content: '';
        position: absolute; top: -60%; right: -5%;
        width: 500px; height: 500px;
        background: radial-gradient(circle, rgba(255,255,255,.08) 0%, transparent 70%);
        border-radius: 50%;
    }
    .search-hero::after {
        content: '';
        position: absolute; bottom: -60%; left: 20%;
        width: 400px; height: 400px;
        background: radial-gradient(circle, rgba(255,255,255,.05) 0%, transparent 70%);
        border-radius: 50%;
    }
    .search-hero .hero-inner { position: relative; z-index: 1; }
    .search-hero h1 {
        font-family: var(--font-heading);
        font-size: 2.2rem; font-weight: 800;
        color: #fff; margin-bottom: 10px;
        letter-spacing: -.5px;
    }
    .search-hero p { color: rgba(255,255,255,.8); font-size: .95rem; margin-bottom: 28px; }

    .hero-search-bar {
        display: flex; gap: 10px;
        background: #fff; border-radius: 14px;
        padding: 8px 8px 8px 20px;
        box-shadow: 0 8px 40px rgba(0,0,0,.2);
        max-width: 680px;
    }
    .hero-search-bar input {
        border: none; outline: none; flex: 1;
        font-family: var(--font); font-size: .95rem;
        color: var(--text); background: transparent;
    }
    .hero-search-bar input::placeholder { color: var(--text-light); }
    .hero-search-bar select {
        border: none; outline: none;
        border-left: 1px solid var(--border);
        padding: 0 14px;
        font-family: var(--font); font-size: .875rem;
        color: var(--text); background: transparent;
        cursor: pointer;
    }
    .btn-search-hero {
        background: var(--primary); color: #fff;
        border: none; border-radius: 10px;
        padding: 12px 24px;
        font-family: var(--font-heading); font-weight: 700;
        font-size: .9rem; cursor: pointer;
        transition: var(--transition);
        display: flex; align-items: center; gap: 8px;
        white-space: nowrap;
    }
    .btn-search-hero:hover { background: var(--primary-dark); transform: scale(1.02); }

    .hero-stats {
        display: flex; gap: 28px; margin-top: 24px; flex-wrap: wrap;
    }
    .hero-stat { display: flex; align-items: center; gap: 8px; color: rgba(255,255,255,.9); }
    .hero-stat .num { font-family: var(--font-heading); font-weight: 800; font-size: 1.3rem; color: #fff; }
    .hero-stat .lbl { font-size: .8rem; opacity: .8; }

    /* ── SPECIALTY PILLS ── */
    .spec-pills {
        display: flex; gap: 8px; flex-wrap: wrap;
        padding: 20px 0 8px;
    }
    .spec-pill {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 7px 14px;
        background: #fff; border: 1.5px solid var(--border);
        border-radius: 50px; font-size: .82rem; font-weight: 600;
        color: var(--text-muted); text-decoration: none;
        transition: var(--transition); cursor: pointer;
        white-space: nowrap;
    }
    .spec-pill:hover, .spec-pill.active {
        border-color: var(--primary); color: var(--primary);
        background: var(--primary-light); box-shadow: 0 2px 8px rgba(37,99,235,.12);
    }
    .spec-pill i { font-size: .75rem; }

    /* ── LAYOUT ── */
    .page-wrap { max-width: 1340px; margin: 0 auto; padding: 0 20px; }
    .doctors-layout { display: grid; grid-template-columns: 280px 1fr; gap: 24px; padding: 28px 0 60px; }

    /* ── FILTER SIDEBAR ── */
    .filter-sidebar {
        position: sticky; top: calc(var(--navbar-h) + 16px);
        height: fit-content;
    }
    .filter-panel {
        background: var(--card); border: 1px solid var(--border);
        border-radius: var(--radius); box-shadow: var(--shadow);
        overflow: hidden;
    }
    .filter-head {
        padding: 18px 20px 14px;
        border-bottom: 1px solid var(--border-light);
        display: flex; align-items: center; justify-content: space-between;
    }
    .filter-head h6 {
        font-family: var(--font-heading); font-size: .95rem;
        font-weight: 700; margin: 0;
        display: flex; align-items: center; gap: 8px;
    }
    .filter-head .clear-link {
        font-size: .78rem; color: var(--rose);
        text-decoration: none; font-weight: 600;
        transition: var(--transition);
    }
    .filter-head .clear-link:hover { opacity: .7; }
    .filter-body { padding: 16px 20px 20px; }
    .filter-group { margin-bottom: 18px; }
    .filter-label {
        font-size: .78rem; font-weight: 700;
        color: var(--text-muted); text-transform: uppercase;
        letter-spacing: .6px; margin-bottom: 8px; display: block;
    }
    .f-input {
        width: 100%; padding: 9px 13px;
        border: 1.5px solid var(--border); border-radius: var(--radius-sm);
        font-family: var(--font); font-size: .875rem; color: var(--text);
        background: var(--bg); transition: var(--transition); outline: none;
    }
    .f-input:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,.08); }
    .f-row { display: flex; gap: 8px; }
    .f-row .f-input { text-align: center; }
    .f-select {
        width: 100%; padding: 9px 13px;
        border: 1.5px solid var(--border); border-radius: var(--radius-sm);
        font-family: var(--font); font-size: .875rem; color: var(--text);
        background: var(--bg); cursor: pointer; outline: none;
        transition: var(--transition); appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2364748b' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 12px center;
        padding-right: 32px;
    }
    .f-select:focus { border-color: var(--primary); background-color: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,.08); }

    .f-check-wrap {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 14px;
        background: var(--bg); border-radius: var(--radius-sm);
        border: 1.5px solid var(--border); cursor: pointer;
        transition: var(--transition);
    }
    .f-check-wrap:has(input:checked) { background: var(--primary-light); border-color: var(--primary); }
    .f-check-wrap input[type="checkbox"] { accent-color: var(--primary); width: 16px; height: 16px; cursor: pointer; }
    .f-check-wrap label { font-size: .875rem; font-weight: 600; color: var(--text); cursor: pointer; margin: 0; }

    .btn-filter {
        width: 100%; padding: 12px;
        background: var(--primary); color: #fff;
        border: none; border-radius: var(--radius-sm);
        font-family: var(--font-heading); font-weight: 700; font-size: .9rem;
        cursor: pointer; transition: var(--transition);
        display: flex; align-items: center; justify-content: center; gap: 8px;
        margin-top: 4px;
    }
    .btn-filter:hover { background: var(--primary-dark); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(37,99,235,.3); }

    /* Mobile filter toggle */
    .filter-toggle-btn {
        display: none;
        align-items: center; gap: 8px;
        padding: 10px 16px;
        background: #fff; border: 1.5px solid var(--border);
        border-radius: 50px; font-size: .875rem; font-weight: 600;
        cursor: pointer; transition: var(--transition);
        color: var(--text);
    }
    .filter-toggle-btn:hover { border-color: var(--primary); color: var(--primary); }

    /* ── RESULTS AREA ── */
    .results-top {
        display: flex; align-items: center; justify-content: space-between;
        gap: 12px; margin-bottom: 16px; flex-wrap: wrap;
    }
    .results-count {
        font-family: var(--font-heading); font-size: 1.05rem; font-weight: 700;
    }
    .results-count span { color: var(--primary); }
    .sort-bar { display: flex; align-items: center; gap: 8px; }
    .sort-bar label { font-size: .82rem; color: var(--text-muted); font-weight: 500; white-space: nowrap; }
    .sort-bar select {
        padding: 7px 32px 7px 12px;
        border: 1.5px solid var(--border); border-radius: 9px;
        font-family: var(--font); font-size: .82rem; color: var(--text);
        background: #fff; cursor: pointer; outline: none;
        transition: var(--transition); appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2364748b' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 10px center;
    }
    .sort-bar select:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,.08); }

    /* active filter chips */
    .filter-chips { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
    .fchip {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 10px;
        background: var(--primary-light); color: var(--primary);
        border-radius: 50px; font-size: .76rem; font-weight: 600;
        text-decoration: none;
    }
    .fchip i { font-size: .65rem; cursor: pointer; }
    .fchip:hover { background: #dbeafe; color: var(--primary); }

    /* ── DOCTOR CARD ── */
    .doctor-card {
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        overflow: hidden;
        transition: var(--transition);
        margin-bottom: 16px;
        display: flex;
        position: relative;
    }
    .doctor-card:hover {
        box-shadow: var(--shadow-hover);
        transform: translateY(-2px);
        border-color: rgba(37,99,235,.15);
    }
    .doctor-card .card-accent {
        width: 4px; flex-shrink: 0;
        background: linear-gradient(180deg, var(--primary), #60a5fa);
    }
    .doctor-card .card-inner {
        flex: 1; padding: 22px 22px 22px 20px;
        display: flex; gap: 18px; align-items: flex-start;
    }

    /* Avatar */
    .doc-avatar-wrap { position: relative; flex-shrink: 0; }
    .doc-avatar {
        width: 82px; height: 82px;
        border-radius: 18px;
        object-fit: cover;
        border: 2px solid var(--border);
        background: var(--bg);
    }
    .avail-badge {
        position: absolute; bottom: -4px; right: -4px;
        display: flex; align-items: center; gap: 4px;
        padding: 2px 7px;
        border-radius: 20px; font-size: .62rem; font-weight: 700;
        border: 2px solid #fff;
        white-space: nowrap;
    }
    .avail-badge.on  { background: #d1fae5; color: #065f46; }
    .avail-badge.off { background: #f1f5f9; color: var(--text-muted); }
    .avail-badge .dot { width: 5px; height: 5px; border-radius: 50%; }
    .avail-badge.on .dot  { background: #059669; }
    .avail-badge.off .dot { background: var(--text-light); }

    /* Info */
    .doc-info { flex: 1; min-width: 0; }
    .doc-name {
        font-family: var(--font-heading); font-size: 1.1rem; font-weight: 800;
        color: var(--text); margin-bottom: 5px; line-height: 1.2;
    }
    .doc-tags { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
    .spec-tag {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 4px 12px; border-radius: 50px;
        font-size: .75rem; font-weight: 700;
        background: var(--primary-light); color: var(--primary);
    }
    .qual-text { font-size: .78rem; color: var(--text-muted); }
    .doc-meta { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 10px; }
    .meta-item {
        display: flex; align-items: center; gap: 5px;
        font-size: .8rem; color: var(--text-muted);
    }
    .meta-item i { font-size: .75rem; }
    .meta-item .val { font-weight: 600; color: var(--text); }
    .doc-bio {
        font-size: .82rem; color: var(--text-muted);
        line-height: 1.5;
        display: -webkit-box; -webkit-line-clamp: 2;
        -webkit-box-orient: vertical; overflow: hidden;
    }

    /* Rating stars */
    .star-row { display: flex; align-items: center; gap: 4px; }
    .stars { display: flex; gap: 2px; }
    .stars i { font-size: .7rem; }
    .star-val { font-size: .82rem; font-weight: 700; color: var(--text); }
    .star-cnt { font-size: .78rem; color: var(--text-muted); }

    /* Right section */
    .doc-right {
        display: flex; flex-direction: column;
        align-items: flex-end; justify-content: space-between;
        gap: 12px; flex-shrink: 0;
        min-width: 160px;
    }
    .fee-box { text-align: right; }
    .fee-val {
        font-family: var(--font-heading); font-size: 1.6rem; font-weight: 800;
        color: var(--success); line-height: 1;
    }
    .fee-label { font-size: .72rem; color: var(--text-muted); margin-top: 2px; }
    .chamber-fee { font-size: .75rem; color: var(--text-muted); margin-top: 4px; }

    .card-actions { display: flex; flex-direction: column; gap: 8px; width: 100%; }
    .btn-book {
        display: flex; align-items: center; justify-content: center; gap: 7px;
        padding: 11px 18px;
        background: var(--primary); color: #fff;
        border: none; border-radius: var(--radius-sm);
        font-family: var(--font-heading); font-weight: 700; font-size: .875rem;
        text-decoration: none; cursor: pointer;
        transition: var(--transition);
    }
    .btn-book:hover { background: var(--primary-dark); color: #fff; transform: scale(1.02); box-shadow: 0 4px 12px rgba(37,99,235,.3); }
    .btn-profile {
        display: flex; align-items: center; justify-content: center; gap: 7px;
        padding: 10px 18px;
        background: #fff; color: var(--text);
        border: 1.5px solid var(--border); border-radius: var(--radius-sm);
        font-family: var(--font-heading); font-weight: 600; font-size: .85rem;
        text-decoration: none; cursor: pointer;
        transition: var(--transition);
    }
    .btn-profile:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }

    /* ── EMPTY STATE ── */
    .empty-state {
        text-align: center; padding: 60px 20px;
        background: var(--card); border: 1px solid var(--border);
        border-radius: var(--radius); box-shadow: var(--shadow);
    }
    .empty-icon {
        width: 80px; height: 80px; border-radius: 50%;
        background: var(--bg); display: flex; align-items: center; justify-content: center;
        font-size: 2rem; color: var(--text-light); margin: 0 auto 20px;
    }
    .empty-state h5 { font-family: var(--font-heading); font-weight: 700; margin-bottom: 8px; }
    .empty-state p { color: var(--text-muted); font-size: .9rem; }

    /* ── PAGINATION ── */
    .pag-wrap { display: flex; justify-content: center; gap: 6px; margin-top: 24px; flex-wrap: wrap; }
    .pag-btn {
        width: 38px; height: 38px; border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        background: #fff; border: 1.5px solid var(--border);
        font-family: var(--font-heading); font-size: .875rem; font-weight: 600;
        color: var(--text); text-decoration: none;
        transition: var(--transition); cursor: pointer;
    }
    .pag-btn:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-light); }
    .pag-btn.active { background: var(--primary); border-color: var(--primary); color: #fff; }
    .pag-btn.disabled { opacity: .4; pointer-events: none; }

    /* ── SKELETON LOADING ── */
    @keyframes shimmer {
        0%   { background-position: -600px 0; }
        100% { background-position: 600px 0; }
    }
    .skeleton {
        background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
        background-size: 600px 100%;
        animation: shimmer 1.5s infinite;
        border-radius: 8px;
    }

    /* Dropdown */
    .notif-dropdown {
        width: 340px; padding: 0;
        border: 1px solid var(--border); border-radius: var(--radius);
        box-shadow: 0 20px 60px rgba(0,0,0,.12); overflow: hidden;
    }
    .notif-head { padding: 14px 18px; font-family: var(--font-heading); font-weight: 700; font-size: .9rem; border-bottom: 1px solid var(--border-light); display: flex; align-items: center; justify-content: space-between; }
    .notif-entry { display: flex; gap: 12px; padding: 12px 18px; border-bottom: 1px solid var(--border-light); text-decoration: none; color: inherit; transition: var(--transition); }
    .notif-entry:last-child { border-bottom: none; }
    .notif-entry:hover { background: var(--bg); }
    .notif-entry.unread { background: var(--primary-light); }
    .notif-dot-type { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: .85rem; flex-shrink: 0; margin-top: 2px; }
    .user-dropdown { min-width: 220px; padding: 8px; border: 1px solid var(--border); border-radius: var(--radius); box-shadow: 0 20px 60px rgba(0,0,0,.12); }
    .user-dropdown .user-head { padding: 10px 10px 12px; border-bottom: 1px solid var(--border-light); margin-bottom: 6px; }
    .user-dropdown .uname { font-family: var(--font-heading); font-weight: 700; font-size: .9rem; }
    .user-dropdown .uemail { font-size: .76rem; color: var(--text-muted); }
    .user-dropdown .drp-item { display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 9px; text-decoration: none; color: var(--text); font-size: .875rem; font-weight: 500; transition: var(--transition); }
    .user-dropdown .drp-item:hover { background: var(--bg); }
    .user-dropdown .drp-item.danger { color: var(--rose); }
    .user-dropdown .drp-item.danger:hover { background: #fff1f2; }
    .drp-icon { width: 28px; height: 28px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: .8rem; }

    /* ── ANIMATIONS ── */
    @keyframes fadeUp { from { opacity:0; transform:translateY(20px); } to { opacity:1; transform:translateY(0); } }
    .doctor-card { animation: fadeUp .35s ease both; }

    /* Mobile nav */
    .mobile-nav { display: none; position: fixed; top: var(--navbar-h); left: 0; right: 0; background: #fff; border-bottom: 1px solid var(--border); z-index: 199; padding: 12px; box-shadow: 0 8px 24px rgba(0,0,0,.1); flex-direction: column; gap: 4px; }
    .mobile-nav.open { display: flex; }
    .mobile-nav .nav-link { display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 10px; font-size: .9rem; font-weight: 500; color: var(--text-muted); text-decoration: none; transition: var(--transition); }
    .mobile-nav .nav-link:hover { background: var(--bg); color: var(--text); }
    .mobile-nav .nav-link.active { background: var(--primary-light); color: var(--primary); font-weight: 600; }

    /* Mobile filter drawer */
    .filter-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.4); z-index: 299; }
    .filter-overlay.open { display: block; }
    .filter-drawer {
        position: fixed; left: 0; top: 0; bottom: 0;
        width: 300px; background: #fff; z-index: 300;
        transform: translateX(-100%); transition: transform .3s ease;
        overflow-y: auto;
        display: flex; flex-direction: column;
    }
    .filter-drawer.open { transform: translateX(0); }
    .filter-drawer .drawer-head { padding: 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
    .filter-drawer .drawer-head h6 { font-family: var(--font-heading); font-weight: 700; margin: 0; }
    .close-drawer { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: var(--text-muted); }
    .filter-drawer .filter-body { flex: 1; padding: 16px 20px; }

    /* ── RESPONSIVE ── */
    @media (max-width: 1024px) {
        .doctors-layout { grid-template-columns: 240px 1fr; }
    }
    @media (max-width: 900px) {
        .filter-sidebar { display: none; }
        .filter-toggle-btn { display: flex; }
        .doctors-layout { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
        .mc-navbar { padding: 0 16px; }
        .nav-links { display: none; }
        .navbar-toggler-mc { display: flex; }
        .search-hero h1 { font-size: 1.6rem; }
        .hero-search-bar { flex-wrap: wrap; padding: 12px; }
        .hero-search-bar select { border-left: none; border-top: 1px solid var(--border); padding: 8px 0; width: 100%; }
        .hero-stats { gap: 16px; }
        .doctor-card .card-inner { flex-wrap: wrap; gap: 14px; }
        .doc-right { flex-direction: row; align-items: center; width: 100%; min-width: unset; }
        .card-actions { flex-direction: row; }
        .fee-box { text-align: left; }
        .user-name { display: none; }
    }
    @media (max-width: 500px) {
        .search-hero { padding: 32px 0 48px; }
        .hero-search-bar input { min-width: 0; }
        .spec-pills { gap: 6px; }
        .spec-pill { font-size: .75rem; padding: 6px 10px; }
        .doc-avatar { width: 64px; height: 64px; border-radius: 14px; }
        .doc-name { font-size: .95rem; }
        .fee-val { font-size: 1.3rem; }
        .card-actions .btn-book, .card-actions .btn-profile { font-size: .78rem; padding: 9px 12px; }
    }
    </style>
</head>
<body>

<!-- ── NAVBAR ── -->
<nav class="mc-navbar">
    <a class="brand" href="<?= APP_URL ?>/public/index.php">
        <div class="brand-logo"><i class="fa-solid fa-stethoscope"></i></div>
        <span class="brand-name"><?= APP_NAME ?></span>
    </a>
    <ul class="nav-links">
        <li><a class="nav-link active" href="<?= APP_URL ?>/public/doctors.php"><i class="fa-solid fa-user-doctor"></i> ডাক্তার খুঁজুন</a></li>
        <li><a class="nav-link" href="<?= APP_URL ?>/public/doctors.php#specialities"><i class="fa-solid fa-list-ul"></i> বিভাগসমূহ</a></li>
        <li><a class="nav-link" href="<?= APP_URL ?>/public/index.php#how-it-works"><i class="fa-solid fa-circle-info"></i> কিভাবে কাজ করে</a></li>
    </ul>
    <div class="nav-right">
        <?php
        $unreadNotif = is_logged_in() ? (int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0", [$_SESSION['user_id']]) : 0;
        $notifs = is_logged_in() ? db_rows("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8", [$_SESSION['user_id']]) : [];
        ?>
        <?php if (is_logged_in()): ?>
        <div class="dropdown">
            <button class="icon-btn" data-bs-toggle="dropdown">
                <i class="fa-solid fa-bell"></i>
                <?php if ($unreadNotif > 0): ?><span class="badge-count"><?= $unreadNotif > 9 ? '9+' : $unreadNotif ?></span><?php endif; ?>
            </button>
            <div class="dropdown-menu notif-dropdown dropdown-menu-end">
                <div class="notif-head">
                    <span>Notifications</span>
                    <?php if ($unreadNotif > 0): ?><a href="<?= APP_URL ?>/api/notify.php?mark_read=1" style="font-size:.78rem;color:var(--primary);text-decoration:none;font-weight:600;">সব পড়া হয়েছে</a><?php endif; ?>
                </div>
                <?php if (empty($notifs)): ?>
                    <div style="text-align:center;padding:28px;color:var(--text-muted);font-size:.85rem;"><i class="fa-solid fa-bell-slash d-block mb-2" style="font-size:1.5rem;opacity:.3;"></i>কোনো notification নেই</div>
                <?php else: foreach ($notifs as $n):
                    $notifHref = !empty($n['link']) ? APP_URL . '/api/notif-click.php?id=' . $n['id'] . '&goto=' . urlencode(APP_URL . $n['link']) : '#';
                    $iconMap = ['appointment'=>['fa-calendar-check','#dbeafe','#2563eb'],'payment'=>['fa-money-bill','#d1fae5','#059669'],'prescription'=>['fa-file-medical','#ccfbf1','#0d9488'],'system'=>['fa-bell','#fef3c7','#d97706']];
                    [$ic,$bg,$clr] = $iconMap[$n['type']] ?? ['fa-bell','#f3f4f6','#64748b'];
                ?>
                <a href="<?= $notifHref ?>" class="notif-entry <?= $n['is_read'] ? '' : 'unread' ?>">
                    <div class="notif-dot-type" style="background:<?= $bg ?>;color:<?= $clr ?>;"><i class="fa-solid <?= $ic ?>"></i></div>
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:.84rem;font-weight:600;"><?= h($n['title']) ?></div>
                        <div style="font-size:.75rem;color:var(--text-muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= h(mb_substr($n['message'],0,55)) ?>...</div>
                        <div style="font-size:.7rem;color:var(--text-light);margin-top:3px;"><?= date('d M, h:i A', strtotime($n['created_at'])) ?></div>
                    </div>
                </a>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <div class="dropdown">
            <a class="user-pill" data-bs-toggle="dropdown" href="#">
                <img src="<?= AVATAR_URL ?>/<?= h($_SESSION['user_avatar'] ?? 'default-avatar.png') ?>" onerror="this.src='<?= DEFAULT_AVATAR ?>'" alt="">
                <span class="user-name"><?= h(explode(' ', $_SESSION['user_name'])[0]) ?></span>
                <i class="fa-solid fa-chevron-down chevron"></i>
            </a>
            <div class="dropdown-menu user-dropdown dropdown-menu-end">
                <div class="user-head">
                    <div class="uname"><?= h($_SESSION['user_name']) ?></div>
                    <div class="uemail"><?= h($_SESSION['user_email'] ?? '') ?></div>
                    <span style="display:inline-block;margin-top:5px;background:var(--primary-light);color:var(--primary);font-size:.68rem;font-weight:700;padding:2px 9px;border-radius:20px;"><?= ucfirst($_SESSION['user_role']) ?></span>
                </div>
                <a class="drp-item" href="<?= APP_URL ?>/app/views/patient/dashboard.php"><span class="drp-icon" style="background:#eff6ff;color:#2563eb;"><i class="fa-solid fa-gauge"></i></span> Dashboard</a>
                <a class="drp-item" href="<?= APP_URL ?>/app/views/patient/profile.php"><span class="drp-icon" style="background:#f0fdf4;color:#059669;"><i class="fa-solid fa-user"></i></span> Profile</a>
                <a class="drp-item" href="<?= APP_URL ?>/app/views/patient/history.php"><span class="drp-icon" style="background:#ccfbf1;color:#0d9488;"><i class="fa-solid fa-file-medical"></i></span> Medical History</a>
                <div style="border-top:1px solid var(--border-light);margin:6px 0;"></div>
                <a class="drp-item danger" href="<?= APP_URL ?>/auth/logout.php"><span class="drp-icon" style="background:#fff1f2;color:#e11d48;"><i class="fa-solid fa-right-from-bracket"></i></span> Logout</a>
            </div>
        </div>
        <?php else: ?>
        <a href="<?= APP_URL ?>/auth/login.php" style="padding:8px 20px;border:1.5px solid var(--border);border-radius:50px;font-size:.875rem;font-weight:600;color:var(--text);text-decoration:none;transition:var(--transition);">Login</a>
        <a href="<?= APP_URL ?>/auth/register.php" style="padding:8px 20px;background:var(--primary);border-radius:50px;font-size:.875rem;font-weight:600;color:#fff;text-decoration:none;transition:var(--transition);">Register</a>
        <?php endif; ?>
        <button class="navbar-toggler-mc" id="mobileToggle"><i class="fa-solid fa-bars"></i></button>
    </div>
</nav>

<!-- Mobile Nav -->
<div class="mobile-nav" id="mobileNav">
    <a class="nav-link active" href="<?= APP_URL ?>/public/doctors.php"><i class="fa-solid fa-user-doctor"></i> ডাক্তার খুঁজুন</a>
    <a class="nav-link" href="<?= APP_URL ?>/public/doctors.php#specialities"><i class="fa-solid fa-list-ul"></i> বিভাগসমূহ</a>
    <a class="nav-link" href="<?= APP_URL ?>/public/index.php#how-it-works"><i class="fa-solid fa-circle-info"></i> কিভাবে কাজ করে</a>
    <?php if (is_logged_in()): ?>
    <div style="border-top:1px solid var(--border);margin:6px 0;"></div>
    <a class="nav-link" href="<?= APP_URL ?>/app/views/patient/dashboard.php"><i class="fa-solid fa-gauge"></i> Dashboard</a>
    <a class="nav-link" href="<?= APP_URL ?>/auth/logout.php" style="color:var(--rose);"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    <?php endif; ?>
</div>

<!-- Mobile Filter Overlay + Drawer -->
<div class="filter-overlay" id="filterOverlay"></div>
<div class="filter-drawer" id="filterDrawer">
    <div class="drawer-head">
        <h6><i class="fa-solid fa-sliders" style="color:var(--primary);margin-right:8px;"></i>ফিল্টার করুন</h6>
        <button class="close-drawer" id="closeDrawer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="filter-body">
        <form method="GET" action="" id="filterFormMobile">
            <div class="filter-group">
                <span class="filter-label">নাম / হাসপাতাল</span>
                <input type="text" name="search" class="f-input" placeholder="খুঁজুন..." value="<?= h($search) ?>">
            </div>
            <div class="filter-group">
                <span class="filter-label">বিভাগ</span>
                <select name="speciality" class="f-select">
                    <option value="">সব বিভাগ</option>
                    <?php foreach ($specialities as $sp): ?>
                        <option value="<?= h($sp['name']) ?>" <?= $speciality === $sp['name'] ? 'selected' : '' ?>><?= h($sp['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <span class="filter-label">ফি (টাকা)</span>
                <div class="f-row">
                    <input type="number" name="min_fee" class="f-input" placeholder="Min" value="<?= $min_fee ?: '' ?>" min="0">
                    <input type="number" name="max_fee" class="f-input" placeholder="Max" value="<?= $max_fee < 9999 ? $max_fee : '' ?>" min="0">
                </div>
            </div>
            <div class="filter-group">
                <span class="filter-label">সাজানো</span>
                <select name="sort" class="f-select">
                    <option value="rating"     <?= $sort==='rating'     ?'selected':'' ?>>রেটিং (সেরা আগে)</option>
                    <option value="fee_low"    <?= $sort==='fee_low'    ?'selected':'' ?>>ফি (কম থেকে বেশি)</option>
                    <option value="fee_high"   <?= $sort==='fee_high'   ?'selected':'' ?>>ফি (বেশি থেকে কম)</option>
                    <option value="experience" <?= $sort==='experience' ?'selected':'' ?>>অভিজ্ঞতা (বেশি)</option>
                    <option value="newest"     <?= $sort==='newest'     ?'selected':'' ?>>নতুন</option>
                </select>
            </div>
            <div class="filter-group">
                <div class="f-check-wrap">
                    <input type="checkbox" name="available" id="chkAvailMob" <?= $available ? 'checked' : '' ?>>
                    <label for="chkAvailMob"><i class="fa-solid fa-circle-check" style="color:var(--success);"></i> আজ উপলব্ধ</label>
                </div>
            </div>
            <button type="submit" class="btn-filter"><i class="fa-solid fa-search"></i> খুঁজুন</button>
            <?php if ($hasFilters): ?>
            <a href="doctors.php" style="display:flex;align-items:center;justify-content:center;gap:6px;padding:10px;margin-top:8px;background:var(--bg);border-radius:var(--radius-sm);font-size:.875rem;font-weight:600;color:var(--rose);text-decoration:none;">
                <i class="fa-solid fa-xmark"></i> ফিল্টার মুছুন
            </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── HERO SEARCH SECTION ── -->
<section class="search-hero" id="specialities">
    <div class="page-wrap">
        <div class="hero-inner">
            <h1>🩺 ডাক্তার খুঁজুন</h1>
            <p>বাংলাদেশের সেরা বিশেষজ্ঞ ডাক্তারদের সাথে অনলাইনে পরামর্শ নিন</p>

            <form method="GET" action="">
                <div class="hero-search-bar">
                    <i class="fa-solid fa-search" style="color:var(--text-light);font-size:.9rem;flex-shrink:0;"></i>
                    <input type="text" name="search" placeholder="ডাক্তার, বিশেষজ্ঞ বা হাসপাতাল খুঁজুন..." value="<?= h($search) ?>">
                    <select name="speciality">
                        <option value="">সব বিভাগ</option>
                        <?php foreach ($specialities as $sp): ?>
                            <option value="<?= h($sp['name']) ?>" <?= $speciality === $sp['name'] ? 'selected' : '' ?>><?= h($sp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="sort" value="<?= h($sort) ?>">
                    <?php if ($available): ?><input type="hidden" name="available" value="1"><?php endif; ?>
                    <button type="submit" class="btn-search-hero">
                        <i class="fa-solid fa-search"></i> খুঁজুন
                    </button>
                </div>
            </form>

            <div class="hero-stats">
                <div class="hero-stat">
                    <span class="num"><?= $totalDoctorsAll ?>+</span>
                    <span class="lbl">বিশেষজ্ঞ ডাক্তার</span>
                </div>
                <div class="hero-stat">
                    <span class="num"><?= count($specialities) ?>+</span>
                    <span class="lbl">বিভাগ</span>
                </div>
                <div class="hero-stat">
                    <span class="num">২৪/৭</span>
                    <span class="lbl">অনলাইন সেবা</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Specialty Pills Row -->
<div style="background:#fff;border-bottom:1px solid var(--border);box-shadow:0 1px 4px rgba(0,0,0,.04);">
    <div class="page-wrap">
        <div class="spec-pills">
            <a href="doctors.php" class="spec-pill <?= !$speciality ? 'active' : '' ?>">
                <i class="fa-solid fa-layer-group"></i> সব
            </a>
            <?php foreach ($specialities as $sp):
                $key = mb_substr($sp['name'], 0, 3);
                $found = false;
                foreach ($specIcons as $k => $v) {
                    if (mb_strpos($sp['name'], $k) !== false) { $found = true; $icon = $v[0]; break; }
                }
                if (!$found) $icon = 'fa-stethoscope';
            ?>
            <a href="?speciality=<?= urlencode($sp['name']) ?>&sort=<?= h($sort) ?>"
               class="spec-pill <?= $speciality === $sp['name'] ? 'active' : '' ?>">
                <i class="fa-solid <?= $icon ?>"></i>
                <?= h($sp['name']) ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ── MAIN CONTENT ── -->
<div class="page-wrap">
    <div class="doctors-layout">

        <!-- SIDEBAR FILTER (Desktop) -->
        <div class="filter-sidebar">
            <div class="filter-panel">
                <div class="filter-head">
                    <h6><i class="fa-solid fa-sliders" style="color:var(--primary);"></i> ফিল্টার করুন</h6>
                    <?php if ($hasFilters): ?>
                        <a href="doctors.php" class="clear-link"><i class="fa-solid fa-xmark"></i> মুছুন</a>
                    <?php endif; ?>
                </div>
                <div class="filter-body">
                    <form method="GET" action="" id="filterForm">
                        <div class="filter-group">
                            <span class="filter-label">নাম / হাসপাতাল</span>
                            <input type="text" name="search" class="f-input" placeholder="খুঁজুন..." value="<?= h($search) ?>">
                        </div>
                        <div class="filter-group">
                            <span class="filter-label">বিভাগ</span>
                            <select name="speciality" class="f-select">
                                <option value="">সব বিভাগ</option>
                                <?php foreach ($specialities as $sp): ?>
                                    <option value="<?= h($sp['name']) ?>" <?= $speciality === $sp['name'] ? 'selected' : '' ?>><?= h($sp['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <span class="filter-label">ফি (টাকা)</span>
                            <div class="f-row">
                                <input type="number" name="min_fee" class="f-input" placeholder="Min" value="<?= $min_fee ?: '' ?>" min="0">
                                <input type="number" name="max_fee" class="f-input" placeholder="Max" value="<?= $max_fee < 9999 ? $max_fee : '' ?>" min="0">
                            </div>
                        </div>
                        <div class="filter-group">
                            <span class="filter-label">সাজানো</span>
                            <select name="sort" class="f-select">
                                <option value="rating"     <?= $sort==='rating'     ?'selected':'' ?>>রেটিং (সেরা আগে)</option>
                                <option value="fee_low"    <?= $sort==='fee_low'    ?'selected':'' ?>>ফি (কম থেকে বেশি)</option>
                                <option value="fee_high"   <?= $sort==='fee_high'   ?'selected':'' ?>>ফি (বেশি থেকে কম)</option>
                                <option value="experience" <?= $sort==='experience' ?'selected':'' ?>>অভিজ্ঞতা (বেশি)</option>
                                <option value="newest"     <?= $sort==='newest'     ?'selected':'' ?>>নতুন</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <div class="f-check-wrap">
                                <input type="checkbox" name="available" id="chkAvail" <?= $available ? 'checked' : '' ?>>
                                <label for="chkAvail"><i class="fa-solid fa-circle-check" style="color:var(--success);margin-right:4px;"></i> আজ উপলব্ধ</label>
                            </div>
                        </div>
                        <button type="submit" class="btn-filter">
                            <i class="fa-solid fa-search"></i> খুঁজুন
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- RESULTS -->
        <div>
            <!-- Top bar -->
            <div class="results-top">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <button class="filter-toggle-btn" id="filterToggle">
                        <i class="fa-solid fa-sliders"></i> ফিল্টার
                        <?php if ($hasFilters): ?><span style="background:var(--primary);color:#fff;width:18px;height:18px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:.65rem;"><?= (int)!empty($search) + (int)!empty($speciality) + (int)($min_fee>0) + (int)($max_fee<9999) + (int)$available ?></span><?php endif; ?>
                    </button>
                    <div class="results-count">
                        মোট <span><?= $totalDoctors ?></span> জন ডাক্তার পাওয়া গেছে
                    </div>
                </div>
                <div class="sort-bar">
                    <label><i class="fa-solid fa-arrow-up-wide-short"></i> সাজানো:</label>
                    <select onchange="this.form && this.form.submit()" id="sortSelect">
                        <option value="rating"     <?= $sort==='rating'     ?'selected':'' ?>>রেটিং</option>
                        <option value="fee_low"    <?= $sort==='fee_low'    ?'selected':'' ?>>ফি (কম)</option>
                        <option value="fee_high"   <?= $sort==='fee_high'   ?'selected':'' ?>>ফি (বেশি)</option>
                        <option value="experience" <?= $sort==='experience' ?'selected':'' ?>>অভিজ্ঞতা</option>
                        <option value="newest"     <?= $sort==='newest'     ?'selected':'' ?>>নতুন</option>
                    </select>
                </div>
            </div>

            <!-- Active filter chips -->
            <?php if ($hasFilters): ?>
            <div class="filter-chips">
                <?php if ($search): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['search'=>'','page'=>1])) ?>" class="fchip">
                    "<?= h($search) ?>" <i class="fa-solid fa-xmark"></i>
                </a>
                <?php endif; ?>
                <?php if ($speciality): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['speciality'=>'','page'=>1])) ?>" class="fchip">
                    <?= h($speciality) ?> <i class="fa-solid fa-xmark"></i>
                </a>
                <?php endif; ?>
                <?php if ($min_fee > 0): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['min_fee'=>'','page'=>1])) ?>" class="fchip">
                    Min ৳<?= $min_fee ?> <i class="fa-solid fa-xmark"></i>
                </a>
                <?php endif; ?>
                <?php if ($max_fee < 9999): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['max_fee'=>'','page'=>1])) ?>" class="fchip">
                    Max ৳<?= $max_fee ?> <i class="fa-solid fa-xmark"></i>
                </a>
                <?php endif; ?>
                <?php if ($available): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['available'=>'','page'=>1])) ?>" class="fchip">
                    আজ উপলব্ধ <i class="fa-solid fa-xmark"></i>
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Doctor Cards -->
            <?php if (empty($doctors)): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-user-slash"></i></div>
                <h5>কোনো ডাক্তার পাওয়া যায়নি</h5>
                <p>ফিল্টার পরিবর্তন করুন বা নতুনভাবে খুঁজুন</p>
                <a href="doctors.php" style="display:inline-flex;align-items:center;gap:8px;padding:12px 24px;background:var(--primary);color:#fff;border-radius:50px;font-weight:700;text-decoration:none;font-size:.9rem;">
                    <i class="fa-solid fa-rotate-left"></i> সব ডাক্তার দেখুন
                </a>
            </div>
            <?php else: ?>
            <?php foreach ($doctors as $i => $doc):
                // Generate star rating display
                $rating = (float)$doc['rating'];
                $fullStars = (int)floor($rating);
                $halfStar  = ($rating - $fullStars) >= 0.5;
                $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);
            ?>
            <div class="doctor-card" style="animation-delay: <?= $i * 0.06 ?>s;">
                <div class="card-accent"></div>
                <div class="card-inner">
                    <!-- Avatar -->
                    <div class="doc-avatar-wrap">
                        <img class="doc-avatar"
                             src="<?= AVATAR_URL ?>/<?= h($doc['avatar'] ?? 'default-avatar.png') ?>"
                             onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                             alt="Dr. <?= h($doc['name']) ?>">
                        <div class="avail-badge <?= $doc['is_available'] ? 'on' : 'off' ?>">
                            <div class="dot"></div>
                            <?= $doc['is_available'] ? 'উপলব্ধ' : 'অনুপলব্ধ' ?>
                        </div>
                    </div>

                    <!-- Info -->
                    <div class="doc-info">
                        <div class="doc-name">Dr. <?= h($doc['name']) ?></div>
                        <div class="doc-tags">
                            <span class="spec-tag">
                                <i class="fa-solid fa-stethoscope" style="font-size:.65rem;"></i>
                                <?= h($doc['speciality']) ?>
                            </span>
                            <span class="qual-text"><?= h($doc['qualification']) ?></span>
                        </div>

                        <!-- Star rating -->
                        <div class="star-row" style="margin-bottom:8px;">
                            <div class="stars">
                                <?php for ($s = 0; $s < $fullStars; $s++): ?><i class="fa-solid fa-star" style="color:#f59e0b;"></i><?php endfor; ?>
                                <?php if ($halfStar): ?><i class="fa-solid fa-star-half-stroke" style="color:#f59e0b;"></i><?php endif; ?>
                                <?php for ($s = 0; $s < $emptyStars; $s++): ?><i class="fa-regular fa-star" style="color:#d1d5db;"></i><?php endfor; ?>
                            </div>
                            <span class="star-val"><?= number_format($rating, 1) ?></span>
                            <span class="star-cnt">(<?= number_format($doc['total_reviews']) ?> রিভিউ)</span>
                        </div>

                        <!-- Meta -->
                        <div class="doc-meta">
                            <div class="meta-item">
                                <i class="fa-solid fa-briefcase-medical" style="color:var(--primary);"></i>
                                <span class="val"><?= $doc['experience_years'] ?> বছর</span>
                                <span>অভিজ্ঞতা</span>
                            </div>
                            <div class="meta-item">
                                <i class="fa-solid fa-users" style="color:var(--success);"></i>
                                <span class="val"><?= number_format($doc['total_patients']) ?>+</span>
                                <span>রোগী</span>
                            </div>
                            <?php if ($doc['hospital_name']): ?>
                            <div class="meta-item">
                                <i class="fa-solid fa-hospital" style="color:#0891b2;"></i>
                                <span style="color:var(--text-muted);"><?= h($doc['hospital_name']) ?></span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($doc['bio']): ?>
                        <div class="doc-bio"><?= h($doc['bio']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Right: Fee + Buttons -->
                    <div class="doc-right">
                        <div class="fee-box">
                            <div class="fee-val">৳<?= number_format($doc['consultation_fee']) ?></div>
                            <div class="fee-label"><i class="fa-solid fa-video" style="font-size:.65rem;"></i> Online</div>
                            <?php if ($doc['chamber_fee']): ?>
                            <div class="chamber-fee"><i class="fa-solid fa-hospital" style="font-size:.6rem;"></i> Chamber: ৳<?= number_format($doc['chamber_fee']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="card-actions">
                            <a href="<?= APP_URL ?>/public/booking.php?doctor=<?= $doc['id'] ?>" class="btn-book">
                                <i class="fa-solid fa-calendar-check"></i> Book করুন
                            </a>
                            <a href="<?= APP_URL ?>/public/doctor-profile.php?id=<?= $doc['id'] ?>" class="btn-profile">
                                <i class="fa-solid fa-user"></i> Profile
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="pag-wrap">
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => max(1, $page-1)])) ?>"
                   class="pag-btn <?= $page === 1 ? 'disabled' : '' ?>">
                    <i class="fa-solid fa-chevron-left"></i>
                </a>
                <?php
                $range = 2;
                $start = max(1, $page - $range);
                $end   = min($totalPages, $page + $range);
                if ($start > 1): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>" class="pag-btn">1</a>
                    <?php if ($start > 2): ?><span class="pag-btn" style="pointer-events:none;">…</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($p = $start; $p <= $end; $p++): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
                       class="pag-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($end < $totalPages): ?>
                    <?php if ($end < $totalPages - 1): ?><span class="pag-btn" style="pointer-events:none;">…</span><?php endif; ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $totalPages])) ?>" class="pag-btn"><?= $totalPages ?></a>
                <?php endif; ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => min($totalPages, $page+1)])) ?>"
                   class="pag-btn <?= $page === $totalPages ? 'disabled' : '' ?>">
                    <i class="fa-solid fa-chevron-right"></i>
                </a>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../app/views/partials/footer.php'; ?>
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
    document.addEventListener('click', (e) => {
        if (!mobileToggle.contains(e.target) && !mobileNav.contains(e.target)) {
            mobileNav.classList.remove('open');
            const icon = mobileToggle.querySelector('i');
            icon.classList.add('fa-bars');
            icon.classList.remove('fa-xmark');
        }
    });
}

// Mobile filter drawer
const filterToggle = document.getElementById('filterToggle');
const filterDrawer = document.getElementById('filterDrawer');
const filterOverlay = document.getElementById('filterOverlay');
const closeDrawer = document.getElementById('closeDrawer');

function openDrawer() {
    filterDrawer.classList.add('open');
    filterOverlay.classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeDrawerFn() {
    filterDrawer.classList.remove('open');
    filterOverlay.classList.remove('open');
    document.body.style.overflow = '';
}
if (filterToggle) filterToggle.addEventListener('click', openDrawer);
if (closeDrawer) closeDrawer.addEventListener('click', closeDrawerFn);
if (filterOverlay) filterOverlay.addEventListener('click', closeDrawerFn);

// Sort select redirect
const sortSelect = document.getElementById('sortSelect');
if (sortSelect) {
    sortSelect.addEventListener('change', function() {
        const url = new URL(window.location.href);
        url.searchParams.set('sort', this.value);
        url.searchParams.set('page', '1');
        window.location.href = url.toString();
    });
}

// Stagger card animation
document.querySelectorAll('.doctor-card').forEach((card, i) => {
    card.style.animationDelay = (i * 0.06) + 's';
});

// Live search with debounce
const searchInputs = document.querySelectorAll('input[name="search"]');
let debTimer;
searchInputs.forEach(inp => {
    inp.addEventListener('input', () => {
        clearTimeout(debTimer);
        debTimer = setTimeout(() => {
            if (inp.value.length === 0 || inp.value.length >= 2) {
                inp.closest('form').submit();
            }
        }, 600);
    });
});
</script>
</body>
</html>