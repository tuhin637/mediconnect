<?php
// ============================================================
//  MediConnect BD — Public Doctor Profile Page
//  File : public/doctor-profile.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

$doctorId = (int)($_GET['id'] ?? 0);
if (!$doctorId) {
    header('Location: ' . APP_URL . '/public/doctors.php');
    exit;
}

// Fetch doctor full info
$doctor = db_row(
    "SELECT d.*, u.name, u.email, u.avatar, u.gender, u.date_of_birth
     FROM doctors d
     JOIN users u ON d.user_id = u.id
     WHERE d.id = ? AND d.is_verified = 1 AND u.is_active = 1",
    [$doctorId]
);

if (!$doctor) {
    header('Location: ' . APP_URL . '/public/doctors.php');
    exit;
}

// Fetch recent reviews
$reviews = db_rows(
    "SELECT r.rating, r.comment, r.created_at,
            u.name AS patient_name, u.avatar AS patient_avatar
     FROM reviews r
     JOIN users u ON r.patient_id = u.id
     WHERE r.doctor_id = ? AND r.is_approved = 1
     ORDER BY r.created_at DESC
     LIMIT 6",
    [$doctorId]
);

// Fetch available schedule slots (next 7 days)
$schedule = db_rows(
    "SELECT DISTINCT appt_date, appt_time, appt_type
     FROM appointments
     WHERE doctor_id = ? AND appt_date >= CURDATE() AND status = 'confirmed'
     ORDER BY appt_date, appt_time
     LIMIT 20",
    [$doctorId]
);

$rating    = (float)$doctor['rating'];
$fullStars = (int)floor($rating);
$halfStar  = ($rating - $fullStars) >= 0.5;
$emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);

$langs = array_map('trim', explode(',', $doctor['languages'] ?? 'Bangla, English'));
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dr. <?= h($doctor['name']) ?> — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">

<style>
:root {
    --blue:        #1a6bff;
    --blue-dark:   #0a4fcf;
    --blue-light:  #eff6ff;
    --teal:        #0ea5e9;
    --green:       #059669;
    --green-light: #ecfdf5;
    --amber:       #f59e0b;
    --rose:        #f43f5e;
    --purple:      #7c3aed;

    --text-dark:   #0f172a;
    --text-mid:    #334155;
    --text-soft:   #64748b;
    --text-pale:   #94a3b8;
    --border:      #e2e8f0;
    --bg:          #f0f4ff;
    --card:        #ffffff;

    --shadow-sm:  0 2px 8px rgba(0,0,0,0.06);
    --shadow-md:  0 8px 24px rgba(0,0,0,0.09);
    --r-md: 14px;
    --r-lg: 20px;
    --r-xl: 28px;
    --ease: cubic-bezier(0.22,0.61,0.36,1);
    --font: 'Hind Siliguri', 'Plus Jakarta Sans', sans-serif;
    --font-h: 'Plus Jakarta Sans', sans-serif;
}

*, *::before, *::after { box-sizing: border-box; }
body { font-family: var(--font); background: var(--bg); color: var(--text-dark); }

/* ── HERO BANNER ── */
.profile-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1a337a 55%, #1a6bff 100%);
    padding: 40px 0 80px;
    position: relative;
    overflow: hidden;
}
.profile-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/svg%3E");
}
.profile-hero::after {
    content: '';
    position: absolute;
    bottom: -2px; left: 0; right: 0;
    height: 56px;
    background: var(--bg);
    clip-path: ellipse(55% 100% at 50% 100%);
}
.profile-hero .orb {
    position: absolute;
    border-radius: 50%;
    filter: blur(80px);
    pointer-events: none;
}
.orb-1 { width: 300px; height: 300px; background: rgba(26,107,255,0.35); top: -80px; right: -40px; }
.orb-2 { width: 180px; height: 180px; background: rgba(0,194,168,0.2); bottom: -30px; left: 15%; }

.hero-inner { position: relative; z-index: 2; }

/* breadcrumb */
.breadcrumb-bar {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.8rem;
    color: rgba(255,255,255,0.55);
    margin-bottom: 28px;
}
.breadcrumb-bar a { color: rgba(255,255,255,0.7); text-decoration: none; }
.breadcrumb-bar a:hover { color: #fff; }
.breadcrumb-bar i { font-size: 0.65rem; }

/* doctor hero card */
.hero-doc-card {
    display: flex;
    align-items: flex-end;
    gap: 28px;
    flex-wrap: wrap;
}
.hero-avatar-wrap {
    position: relative;
    flex-shrink: 0;
}
.hero-avatar {
    width: 110px; height: 110px;
    border-radius: 24px;
    object-fit: cover;
    border: 3px solid rgba(255,255,255,0.3);
    box-shadow: 0 8px 32px rgba(0,0,0,0.25);
}
.hero-avail-dot {
    position: absolute;
    bottom: -5px; right: -5px;
    display: flex;
    align-items: center;
    gap: 5px;
    background: #d1fae5;
    color: #065f46;
    font-size: 0.65rem;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 20px;
    border: 2px solid #fff;
    white-space: nowrap;
}
.hero-avail-dot .dot { width: 6px; height: 6px; border-radius: 50%; background: #059669; }
.hero-avail-off { background: #f1f5f9; color: var(--text-soft); }
.hero-avail-off .dot { background: var(--text-pale); }

.hero-doc-info { flex: 1; min-width: 200px; }
.hero-doc-name {
    font-family: var(--font-h);
    font-size: clamp(1.4rem, 3vw, 1.9rem);
    font-weight: 800;
    color: #fff;
    margin-bottom: 6px;
}
.hero-doc-spec {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(255,255,255,0.15);
    backdrop-filter: blur(6px);
    border: 1px solid rgba(255,255,255,0.2);
    color: rgba(255,255,255,0.95);
    font-size: 0.82rem;
    font-weight: 600;
    padding: 5px 14px;
    border-radius: 30px;
    margin-bottom: 14px;
}
.hero-doc-spec i { font-size: 0.75rem; color: #5eead4; }
.hero-meta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 14px;
}
.hero-meta-chip {
    display: flex;
    align-items: center;
    gap: 6px;
    background: rgba(255,255,255,0.1);
    color: rgba(255,255,255,0.85);
    font-size: 0.78rem;
    padding: 4px 12px;
    border-radius: 20px;
}
.hero-meta-chip i { font-size: 0.7rem; }

.hero-stars {
    display: flex;
    align-items: center;
    gap: 6px;
}
.hero-stars .stars i { font-size: 0.78rem; }
.hero-stars .rating-num { font-family: var(--font-h); font-weight: 800; font-size: 1.05rem; color: #fff; }
.hero-stars .review-cnt { font-size: 0.78rem; color: rgba(255,255,255,0.65); }

/* hero action buttons */
.hero-actions {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
    flex-shrink: 0;
}
.hero-fee-box { text-align: right; }
.hero-fee-val {
    font-family: var(--font-h);
    font-size: 2rem;
    font-weight: 800;
    color: #fff;
    line-height: 1;
}
.hero-fee-label { font-size: 0.72rem; color: rgba(255,255,255,0.6); margin-top: 2px; }
.hero-chamber-fee { font-size: 0.76rem; color: rgba(255,255,255,0.55); margin-top: 3px; }

.btn-book-hero {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #fff;
    color: var(--blue);
    font-family: var(--font-h);
    font-weight: 700;
    font-size: 0.9rem;
    padding: 13px 28px;
    border-radius: 30px;
    text-decoration: none;
    transition: all 0.25s var(--ease);
    box-shadow: 0 8px 24px rgba(0,0,0,0.2);
    white-space: nowrap;
}
.btn-book-hero:hover {
    background: var(--blue);
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 12px 32px rgba(26,107,255,0.35);
}

/* ── MAIN LAYOUT ── */
.profile-body {
    max-width: 1100px;
    margin: -36px auto 60px;
    padding: 0 20px;
    display: grid;
    grid-template-columns: 1fr 320px;
    gap: 24px;
    position: relative;
    z-index: 3;
}

/* ── CARDS ── */
.info-card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--r-xl);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    margin-bottom: 20px;
    animation: fadeUp 0.5s var(--ease) both;
}
.info-card-head {
    padding: 18px 24px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: var(--font-h);
    font-weight: 700;
    font-size: 0.95rem;
    color: var(--text-dark);
}
.head-icon {
    width: 34px; height: 34px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.85rem;
    flex-shrink: 0;
}
.info-card-body { padding: 22px 24px; }

/* about */
.bio-text {
    font-size: 0.92rem;
    line-height: 1.75;
    color: var(--text-mid);
}

/* qualifications */
.qual-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 12px;
}
.qual-item {
    background: #f8faff;
    border: 1px solid #e8eeff;
    border-radius: var(--r-md);
    padding: 14px 16px;
    display: flex;
    align-items: flex-start;
    gap: 10px;
}
.qual-item .qi-icon {
    width: 32px; height: 32px;
    border-radius: 8px;
    background: var(--blue-light);
    color: var(--blue);
    display: flex; align-items: center; justify-content: center;
    font-size: 0.8rem;
    flex-shrink: 0;
    margin-top: 1px;
}
.qual-item .qi-label { font-size: 0.7rem; color: var(--text-pale); font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; }
.qual-item .qi-val   { font-size: 0.87rem; font-weight: 600; color: var(--text-dark); margin-top: 2px; }

/* stats bar */
.stats-bar {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0;
    border-radius: var(--r-xl);
    overflow: hidden;
    border: 1px solid var(--border);
    box-shadow: var(--shadow-sm);
    margin-bottom: 20px;
    animation: fadeUp 0.5s var(--ease) 0.05s both;
}
.stat-cell {
    background: var(--card);
    padding: 20px 16px;
    text-align: center;
    border-right: 1px solid var(--border);
    transition: background 0.2s;
}
.stat-cell:last-child { border-right: none; }
.stat-cell:hover { background: #f8faff; }
.stat-cell .sc-icon {
    width: 40px; height: 40px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem;
    margin: 0 auto 10px;
}
.stat-cell .sc-val {
    font-family: var(--font-h);
    font-size: 1.35rem;
    font-weight: 800;
    color: var(--text-dark);
    line-height: 1;
    margin-bottom: 4px;
}
.stat-cell .sc-label { font-size: 0.72rem; color: var(--text-soft); }

/* reviews */
.review-card {
    background: #f8faff;
    border: 1px solid #e8eeff;
    border-radius: var(--r-md);
    padding: 16px 18px;
    margin-bottom: 12px;
}
.review-card:last-child { margin-bottom: 0; }
.review-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}
.review-avatar {
    width: 36px; height: 36px;
    border-radius: 10px;
    object-fit: cover;
    border: 1px solid var(--border);
}
.review-name { font-weight: 700; font-size: 0.87rem; color: var(--text-dark); }
.review-date { font-size: 0.72rem; color: var(--text-pale); }
.review-stars { display: flex; gap: 2px; }
.review-stars i { font-size: 0.65rem; color: var(--amber); }
.review-text { font-size: 0.855rem; color: var(--text-mid); line-height: 1.6; }

.no-reviews {
    text-align: center;
    padding: 32px;
    color: var(--text-pale);
    font-size: 0.9rem;
}
.no-reviews i { font-size: 1.8rem; display: block; margin-bottom: 10px; opacity: 0.4; }

/* ── SIDEBAR ── */
.sidebar-card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--r-xl);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    margin-bottom: 20px;
    animation: fadeUp 0.5s var(--ease) 0.1s both;
}
.sidebar-card-head {
    padding: 16px 20px;
    border-bottom: 1px solid #f1f5f9;
    font-family: var(--font-h);
    font-weight: 700;
    font-size: 0.9rem;
    color: var(--text-dark);
    display: flex;
    align-items: center;
    gap: 8px;
}
.sidebar-card-body { padding: 18px 20px; }

/* booking CTA */
.book-cta-card {
    background: linear-gradient(135deg, var(--blue), var(--blue-dark));
    border-radius: var(--r-xl);
    padding: 24px 20px;
    margin-bottom: 20px;
    text-align: center;
    animation: fadeUp 0.5s var(--ease) both;
    box-shadow: 0 8px 24px rgba(26,107,255,0.25);
}
.book-cta-card .fee-big {
    font-family: var(--font-h);
    font-size: 2.2rem;
    font-weight: 800;
    color: #fff;
    line-height: 1;
    margin-bottom: 4px;
}
.book-cta-card .fee-sub { font-size: 0.78rem; color: rgba(255,255,255,0.65); margin-bottom: 16px; }
.book-cta-card .fee-divider { border-color: rgba(255,255,255,0.2); margin: 14px 0; }
.book-cta-card .chamber-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.82rem;
    color: rgba(255,255,255,0.75);
    margin-bottom: 16px;
}
.book-cta-card .chamber-row .val { color: #fff; font-weight: 700; }

.btn-book-cta {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #fff;
    color: var(--blue);
    font-family: var(--font-h);
    font-weight: 700;
    font-size: 0.9rem;
    padding: 13px;
    border-radius: 16px;
    text-decoration: none;
    transition: all 0.25s var(--ease);
    box-shadow: 0 4px 12px rgba(0,0,0,0.12);
    width: 100%;
}
.btn-book-cta:hover { background: #f0f7ff; color: var(--blue-dark); transform: translateY(-1px); }

/* info rows */
.info-row {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.87rem;
}
.info-row:last-child { border-bottom: none; padding-bottom: 0; }
.info-row .ir-icon {
    width: 32px; height: 32px;
    border-radius: 9px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.78rem;
    flex-shrink: 0;
    margin-top: 1px;
}
.info-row .ir-label { font-size: 0.7rem; color: var(--text-pale); font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 2px; }
.info-row .ir-val   { font-weight: 600; color: var(--text-dark); }

/* lang pills */
.lang-pills { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.lang-pill {
    display: inline-flex; align-items: center; gap: 5px;
    background: var(--blue-light);
    color: var(--blue);
    font-size: 0.76rem; font-weight: 600;
    padding: 4px 10px; border-radius: 20px;
}

/* verified badge */
.verified-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: var(--green-light);
    color: var(--green);
    font-size: 0.75rem;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 20px;
}

@keyframes fadeUp {
    from { opacity: 0; transform: translateY(16px); }
    to   { opacity: 1; transform: translateY(0); }
}

/* ── RESPONSIVE ── */
@media (max-width: 900px) {
    .profile-body { grid-template-columns: 1fr; }
    .hero-actions { flex-direction: row; align-items: center; width: 100%; justify-content: space-between; }
    .hero-fee-box { text-align: left; }
    .stats-bar { grid-template-columns: repeat(2, 1fr); }
    .stats-bar .stat-cell:nth-child(2) { border-right: none; }
    .stats-bar .stat-cell:nth-child(3) { border-top: 1px solid var(--border); }
    .stats-bar .stat-cell:nth-child(4) { border-top: 1px solid var(--border); }
}
@media (max-width: 600px) {
    .profile-hero { padding: 28px 0 72px; }
    .hero-avatar { width: 88px; height: 88px; border-radius: 18px; }
    .hero-doc-name { font-size: 1.35rem; }
    .hero-actions { flex-direction: column; align-items: flex-start; }
    .btn-book-hero { width: 100%; justify-content: center; }
    .qual-grid { grid-template-columns: 1fr; }
    .stats-bar { grid-template-columns: repeat(2, 1fr); }
}
</style>
</head>
<body>

<?php include '../app/views/partials/navbar.php'; ?>

<!-- ── HERO ── -->
<div class="profile-hero">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="hero-inner container">

        <!-- Breadcrumb -->
        <div class="breadcrumb-bar">
            <a href="<?= APP_URL ?>/public/index.php"><i class="fa-solid fa-house"></i> Home</a>
            <i class="fa-solid fa-chevron-right"></i>
            <a href="<?= APP_URL ?>/public/doctors.php">ডাক্তার</a>
            <i class="fa-solid fa-chevron-right"></i>
            <span>Dr. <?= h($doctor['name']) ?></span>
        </div>

        <!-- Doctor Card -->
        <div class="hero-doc-card">
            <div class="hero-avatar-wrap">
                <img class="hero-avatar"
                     src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>"
                     onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                     alt="Dr. <?= h($doctor['name']) ?>">
                <div class="hero-avail-dot <?= $doctor['is_available'] ? '' : 'hero-avail-off' ?>">
                    <div class="dot"></div>
                    <?= $doctor['is_available'] ? 'উপলব্ধ' : 'অনুপলব্ধ' ?>
                </div>
            </div>

            <div class="hero-doc-info">
                <h1 class="hero-doc-name">Dr. <?= h($doctor['name']) ?></h1>
                <div class="hero-doc-spec">
                    <i class="fa-solid fa-stethoscope"></i>
                    <?= h($doctor['speciality']) ?>
                    <?php if ($doctor['sub_speciality']): ?>
                        &mdash; <?= h($doctor['sub_speciality']) ?>
                    <?php endif; ?>
                </div>
                <div class="hero-meta-row">
                    <?php if ($doctor['hospital_name']): ?>
                    <span class="hero-meta-chip">
                        <i class="fa-solid fa-hospital" style="color:#5eead4;"></i>
                        <?= h($doctor['hospital_name']) ?>
                    </span>
                    <?php endif; ?>
                    <span class="hero-meta-chip">
                        <i class="fa-solid fa-id-card" style="color:#a5b4fc;"></i>
                        BMDC: <?= h($doctor['bmdc_reg_number']) ?>
                    </span>
                    <span class="hero-meta-chip">
                        <i class="fa-solid fa-briefcase-medical" style="color:#fde68a;"></i>
                        <?= (int)$doctor['experience_years'] ?> বছর অভিজ্ঞতা
                    </span>
                </div>
                <div class="hero-stars">
                    <div class="stars">
                        <?php for ($s = 0; $s < $fullStars; $s++): ?><i class="fa-solid fa-star" style="color:#fbbf24;"></i><?php endfor; ?>
                        <?php if ($halfStar): ?><i class="fa-solid fa-star-half-stroke" style="color:#fbbf24;"></i><?php endif; ?>
                        <?php for ($s = 0; $s < $emptyStars; $s++): ?><i class="fa-regular fa-star" style="color:#4b5563;"></i><?php endfor; ?>
                    </div>
                    <span class="rating-num"><?= number_format($rating, 1) ?></span>
                    <span class="review-cnt">(<?= number_format($doctor['total_reviews']) ?> রিভিউ)</span>
                </div>
            </div>

            <div class="hero-actions">
                <div class="hero-fee-box">
                    <div class="hero-fee-val">৳<?= number_format($doctor['consultation_fee']) ?></div>
                    <div class="hero-fee-label"><i class="fa-solid fa-video" style="font-size:.6rem;"></i> Online Consultation</div>
                    <?php if ($doctor['chamber_fee']): ?>
                    <div class="hero-chamber-fee">
                        <i class="fa-solid fa-hospital" style="font-size:.6rem;"></i>
                        Chamber: ৳<?= number_format($doctor['chamber_fee']) ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($doctor['is_available']): ?>
                <a href="<?= APP_URL ?>/public/booking.php?doctor=<?= $doctorId ?>" class="btn-book-hero">
                    <i class="fa-solid fa-calendar-check"></i> Appointment নিন
                </a>
                <?php else: ?>
                <span class="btn-book-hero" style="opacity:0.5; pointer-events:none; cursor:not-allowed;">
                    <i class="fa-solid fa-ban"></i> এখন অনুপলব্ধ
                </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ── MAIN BODY ── -->
<div class="profile-body">

    <!-- LEFT COLUMN -->
    <div>

        <!-- Stats Bar -->
        <div class="stats-bar">
            <div class="stat-cell">
                <div class="sc-icon" style="background:#eff6ff; color:#1a6bff;">
                    <i class="fa-solid fa-briefcase-medical"></i>
                </div>
                <div class="sc-val"><?= (int)$doctor['experience_years'] ?></div>
                <div class="sc-label">বছর অভিজ্ঞতা</div>
            </div>
            <div class="stat-cell">
                <div class="sc-icon" style="background:#ecfdf5; color:#059669;">
                    <i class="fa-solid fa-users"></i>
                </div>
                <div class="sc-val"><?= number_format($doctor['total_patients']) ?>+</div>
                <div class="sc-label">মোট রোগী</div>
            </div>
            <div class="stat-cell">
                <div class="sc-icon" style="background:#fff7ed; color:#f59e0b;">
                    <i class="fa-solid fa-star"></i>
                </div>
                <div class="sc-val"><?= number_format($rating, 1) ?></div>
                <div class="sc-label">রেটিং</div>
            </div>
            <div class="stat-cell">
                <div class="sc-icon" style="background:#f5f3ff; color:#7c3aed;">
                    <i class="fa-solid fa-comment-medical"></i>
                </div>
                <div class="sc-val"><?= number_format($doctor['total_reviews']) ?></div>
                <div class="sc-label">রিভিউ</div>
            </div>
        </div>

        <!-- About -->
        <?php if ($doctor['bio']): ?>
        <div class="info-card" style="animation-delay:0.1s">
            <div class="info-card-head">
                <div class="head-icon" style="background:#eff6ff; color:#1a6bff;">
                    <i class="fa-solid fa-circle-info"></i>
                </div>
                সম্পর্কে
            </div>
            <div class="info-card-body">
                <p class="bio-text"><?= nl2br(h($doctor['bio'])) ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Qualifications & Info -->
        <div class="info-card" style="animation-delay:0.15s">
            <div class="info-card-head">
                <div class="head-icon" style="background:#f0fdf4; color:#059669;">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                শিক্ষা ও পেশাদার তথ্য
            </div>
            <div class="info-card-body">
                <div class="qual-grid">
                    <div class="qual-item">
                        <div class="qi-icon"><i class="fa-solid fa-certificate"></i></div>
                        <div>
                            <div class="qi-label">যোগ্যতা</div>
                            <div class="qi-val"><?= h($doctor['qualification']) ?></div>
                        </div>
                    </div>
                    <div class="qual-item">
                        <div class="qi-icon" style="background:#f0fdf4;color:#059669;"><i class="fa-solid fa-stethoscope"></i></div>
                        <div>
                            <div class="qi-label">বিশেষজ্ঞতা</div>
                            <div class="qi-val"><?= h($doctor['speciality']) ?></div>
                        </div>
                    </div>
                    <?php if ($doctor['sub_speciality']): ?>
                    <div class="qual-item">
                        <div class="qi-icon" style="background:#fef3c7;color:#d97706;"><i class="fa-solid fa-microscope"></i></div>
                        <div>
                            <div class="qi-label">উপ-বিশেষজ্ঞতা</div>
                            <div class="qi-val"><?= h($doctor['sub_speciality']) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($doctor['hospital_name']): ?>
                    <div class="qual-item">
                        <div class="qi-icon" style="background:#fff7ed;color:#ea580c;"><i class="fa-solid fa-hospital"></i></div>
                        <div>
                            <div class="qi-label">হাসপাতাল</div>
                            <div class="qi-val"><?= h($doctor['hospital_name']) ?></div>
                            <?php if ($doctor['hospital_address']): ?>
                            <div style="font-size:0.76rem; color:var(--text-soft); margin-top:2px;"><?= h($doctor['hospital_address']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Reviews -->
        <div class="info-card" style="animation-delay:0.2s">
            <div class="info-card-head">
                <div class="head-icon" style="background:#fff7ed; color:#f59e0b;">
                    <i class="fa-solid fa-star"></i>
                </div>
                রোগীদের রিভিউ
                <span style="margin-left:auto; background:#f8faff; border:1px solid var(--border); font-size:0.75rem; padding:3px 10px; border-radius:20px; color:var(--text-soft);">
                    <?= $doctor['total_reviews'] ?>টি রিভিউ
                </span>
            </div>
            <div class="info-card-body">
                <?php if (empty($reviews)): ?>
                    <div class="no-reviews">
                        <i class="fa-regular fa-comment-dots"></i>
                        এখনো কোনো রিভিউ নেই।
                    </div>
                <?php else: ?>
                    <?php foreach ($reviews as $rev): ?>
                    <div class="review-card">
                        <div class="review-header">
                            <img class="review-avatar"
                                 src="<?= AVATAR_URL ?>/<?= h($rev['patient_avatar'] ?? 'default-avatar.png') ?>"
                                 onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                                 alt="">
                            <div style="flex:1;">
                                <div class="review-name"><?= h($rev['patient_name']) ?></div>
                                <div style="display:flex; align-items:center; gap:8px; margin-top:2px;">
                                    <div class="review-stars">
                                        <?php for ($s = 0; $s < (int)$rev['rating']; $s++): ?>
                                            <i class="fa-solid fa-star"></i>
                                        <?php endfor; ?>
                                        <?php for ($s = (int)$rev['rating']; $s < 5; $s++): ?>
                                            <i class="fa-regular fa-star" style="color:#d1d5db;"></i>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="review-date"><?= date('d M Y', strtotime($rev['created_at'])) ?></span>
                                </div>
                            </div>
                        </div>
                        <?php if ($rev['comment']): ?>
                        <p class="review-text"><?= h($rev['comment']) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div><!-- /left col -->

    <!-- RIGHT SIDEBAR -->
    <div>

        <!-- Booking CTA -->
        <div class="book-cta-card">
            <div class="fee-big">৳<?= number_format($doctor['consultation_fee']) ?></div>
            <div class="fee-sub"><i class="fa-solid fa-video" style="font-size:0.65rem;"></i> Online Consultation ফি</div>
            <?php if ($doctor['chamber_fee']): ?>
            <hr class="fee-divider">
            <div class="chamber-row">
                <span><i class="fa-solid fa-hospital" style="font-size:0.65rem; margin-right:4px;"></i> Chamber Visit</span>
                <span class="val">৳<?= number_format($doctor['chamber_fee']) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($doctor['is_available']): ?>
            <a href="<?= APP_URL ?>/public/booking.php?doctor=<?= $doctorId ?>" class="btn-book-cta">
                <i class="fa-solid fa-calendar-check"></i> এখনই Appointment নিন
            </a>
            <?php else: ?>
            <div class="btn-book-cta" style="opacity:0.5; pointer-events:none;">
                <i class="fa-solid fa-ban"></i> এখন অনুপলব্ধ
            </div>
            <?php endif; ?>
        </div>

        <!-- Doctor Info -->
        <div class="sidebar-card">
            <div class="sidebar-card-head">
                <i class="fa-solid fa-circle-info" style="color:var(--blue); font-size:0.85rem;"></i>
                ডাক্তারের তথ্য
            </div>
            <div class="sidebar-card-body">

                <div class="info-row">
                    <div class="ir-icon" style="background:#eff6ff; color:#1a6bff;">
                        <i class="fa-solid fa-id-card"></i>
                    </div>
                    <div>
                        <div class="ir-label">BMDC নম্বর</div>
                        <div class="ir-val"><?= h($doctor['bmdc_reg_number']) ?></div>
                    </div>
                </div>

                <div class="info-row">
                    <div class="ir-icon" style="background:#ecfdf5; color:#059669;">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <div>
                        <div class="ir-label">যাচাইকরণ</div>
                        <div class="ir-val">
                            <span class="verified-badge">
                                <i class="fa-solid fa-circle-check"></i> Verified Doctor
                            </span>
                        </div>
                    </div>
                </div>

                <?php if ($doctor['gender']): ?>
                <div class="info-row">
                    <div class="ir-icon" style="background:#fdf4ff; color:#a855f7;">
                        <i class="fa-solid fa-venus-mars"></i>
                    </div>
                    <div>
                        <div class="ir-label">লিঙ্গ</div>
                        <div class="ir-val">
                            <?= $doctor['gender'] === 'male' ? 'পুরুষ (Male)' : ($doctor['gender'] === 'female' ? 'মহিলা (Female)' : 'অন্যান্য') ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="info-row" style="border-bottom:none;">
                    <div class="ir-icon" style="background:#fffbeb; color:#f59e0b;">
                        <i class="fa-solid fa-language"></i>
                    </div>
                    <div>
                        <div class="ir-label">ভাষা</div>
                        <div class="lang-pills">
                            <?php foreach ($langs as $lang): ?>
                            <span class="lang-pill">
                                <i class="fa-solid fa-check" style="font-size:0.6rem;"></i>
                                <?= h(trim($lang)) ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Back to list -->
        <div style="text-align:center; margin-top: 4px;">
            <a href="<?= APP_URL ?>/public/doctors.php"
               style="display:inline-flex; align-items:center; gap:6px; font-size:0.85rem; font-weight:600; color:var(--text-soft); text-decoration:none; padding:10px 20px; border:1px solid var(--border); border-radius:30px; background:#fff; transition:all 0.2s;"
               onmouseover="this.style.borderColor='#1a6bff'; this.style.color='#1a6bff';"
               onmouseout="this.style.borderColor='var(--border)'; this.style.color='var(--text-soft)';">
                <i class="fa-solid fa-arrow-left"></i> সব ডাক্তার দেখুন
            </a>
        </div>

    </div><!-- /sidebar -->

</div><!-- /profile-body -->

<?php include '../app/views/partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>