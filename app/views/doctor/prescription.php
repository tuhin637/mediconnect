<?php
// ============================================================
//  MediConnect BD — Doctor Prescription Writer (Redesigned)
//  File : app/views/doctor/prescription.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId = (int)$_SESSION['user_id'];
$doctor = db_row("SELECT d.*, u.name AS doctor_name FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.user_id = ?", [$userId]);
if (!$doctor) redirect('/auth/login.php');
$doctorId = (int)$doctor['id'];

$apptId = (int)($_GET['appt'] ?? 0);
if (!$apptId) redirect('/app/views/doctor/patients.php');

// Appointment details
$appt = db_row(
    "SELECT a.*, u.name AS patient_name, u.email AS patient_email,
            u.phone AS patient_phone, u.avatar AS patient_avatar,
            u.id AS patient_user_id
     FROM appointments a
     JOIN users u ON a.patient_id = u.id
     WHERE a.id = ? AND a.doctor_id = ?",
    [$apptId, $doctorId]
);

if (!$appt) {
    set_flash('error', 'Appointment পাওয়া যায়নি।');
    redirect('/app/views/doctor/patients.php');
}

$existing = db_row("SELECT * FROM prescriptions WHERE appointment_id = ?", [$apptId]);
$history = db_rows(
    "SELECT p.*, a.appt_date FROM prescriptions p
     JOIN appointments a ON p.appointment_id = a.id
     WHERE p.patient_id = ? AND p.appointment_id != ?
     ORDER BY p.created_at DESC LIMIT 5",
    [$appt['patient_id'], $apptId]
);

$flash = get_flash();
$pageTitle = 'Prescription লিখুন';

$medicines = [];
if ($existing && $existing['medicines']) {
    $medicines = json_decode($existing['medicines'], true) ?: [];
}
if (empty($medicines)) $medicines = [['name'=>'','dose'=>'','duration'=>'','instruction'=>'']];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>

    <!-- Fonts: Hind Siliguri for Bangla, DM Serif Display for headers -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=DM+Serif+Display:ital@0;1&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">

    <style>
    /* ===== CSS VARIABLES ===== */
    :root {
        --mc-primary:    #1a5f7a;
        --mc-primary-lt: #e8f4f8;
        --mc-accent:     #0ea5e9;
        --mc-teal:       #0d9488;
        --mc-teal-lt:    #f0fdfa;
        --mc-amber:      #f59e0b;
        --mc-amber-lt:   #fffbeb;
        --mc-red:        #ef4444;
        --mc-red-lt:     #fef2f2;
        --mc-bg:         #f0f6fa;
        --mc-card:       #ffffff;
        --mc-border:     #dde8ef;
        --mc-text:       #1e3a4a;
        --mc-muted:      #6a8fa0;
        --mc-divider:    #e2edf3;
        --font-bn:       'Hind Siliguri', sans-serif;
        --font-display:  'DM Serif Display', serif;
        --font-mono:     'JetBrains Mono', monospace;
        --radius-sm:     8px;
        --radius-md:     14px;
        --radius-lg:     20px;
        --shadow-card:   0 2px 12px rgba(26,95,122,.08), 0 1px 3px rgba(26,95,122,.05);
        --shadow-hover:  0 6px 24px rgba(26,95,122,.14), 0 2px 6px rgba(26,95,122,.08);
        --transition:    all .22s cubic-bezier(.4,0,.2,1);
    }

    /* ===== BASE ===== */
    *, *::before, *::after { box-sizing: border-box; }

    body {
        font-family: var(--font-bn);
        background: var(--mc-bg);
        color: var(--mc-text);
        font-size: 15px;
        line-height: 1.6;
        -webkit-font-smoothing: antialiased;
    }

    /* ===== PAGE WRAPPER ===== */
    .rx-page { max-width: 1180px; margin: 0 auto; padding: 28px 16px 60px; }

    /* ===== PAGE HEADER ===== */
    .page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 28px;
    }
    .page-header-title {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .header-icon {
        width: 46px; height: 46px;
        background: linear-gradient(135deg, var(--mc-primary), var(--mc-accent));
        border-radius: var(--radius-sm);
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 12px rgba(14,165,233,.3);
        flex-shrink: 0;
    }
    .header-icon i { color: #fff; font-size: 20px; }
    .page-header h1 {
        font-family: var(--font-display);
        font-size: 1.55rem;
        color: var(--mc-primary);
        margin: 0;
        line-height: 1.2;
    }
    .page-header .appt-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: var(--mc-primary-lt);
        color: var(--mc-primary);
        font-size: 0.78rem;
        font-weight: 600;
        padding: 3px 10px;
        border-radius: 20px;
        margin-top: 4px;
        font-family: var(--font-mono);
        letter-spacing: .03em;
    }
    .header-actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .btn-rx {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 18px;
        border-radius: 30px;
        font-family: var(--font-bn);
        font-size: 0.88rem;
        font-weight: 500;
        cursor: pointer;
        text-decoration: none;
        transition: var(--transition);
        border: 1.5px solid transparent;
        white-space: nowrap;
    }
    .btn-rx-back {
        background: var(--mc-card);
        border-color: var(--mc-border);
        color: var(--mc-text);
        box-shadow: var(--shadow-card);
    }
    .btn-rx-back:hover { background: var(--mc-primary-lt); border-color: var(--mc-accent); color: var(--mc-primary); }
    .btn-rx-print {
        background: var(--mc-card);
        border-color: var(--mc-border);
        color: var(--mc-muted);
        box-shadow: var(--shadow-card);
    }
    .btn-rx-print:hover { border-color: var(--mc-muted); color: var(--mc-text); }
    .btn-rx-pdf {
        background: var(--mc-primary-lt);
        border-color: var(--mc-accent);
        color: var(--mc-primary);
    }
    .btn-rx-pdf:hover { background: var(--mc-accent); color: #fff; }

    /* ===== CARD ===== */
    .rx-card {
        background: var(--mc-card);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-card);
        overflow: hidden;
        border: 1px solid var(--mc-border);
        transition: var(--transition);
    }
    .rx-card:hover { box-shadow: var(--shadow-hover); }

    /* ===== PRESCRIPTION HEADER (printable letterhead) ===== */
    .rx-letterhead {
        background: linear-gradient(135deg, var(--mc-primary) 0%, #1e7a9c 60%, var(--mc-accent) 100%);
        padding: 22px 28px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        position: relative;
        overflow: hidden;
    }
    .rx-letterhead::before {
        content: '';
        position: absolute;
        right: -40px; top: -40px;
        width: 160px; height: 160px;
        border-radius: 50%;
        background: rgba(255,255,255,.06);
    }
    .rx-letterhead::after {
        content: '';
        position: absolute;
        right: 40px; bottom: -60px;
        width: 200px; height: 200px;
        border-radius: 50%;
        background: rgba(255,255,255,.04);
    }
    .rx-brand { position: relative; z-index: 1; }
    .rx-brand-name {
        font-family: var(--font-display);
        font-size: 1.45rem;
        color: #fff;
        margin: 0;
        line-height: 1.1;
        letter-spacing: -.01em;
    }
    .rx-brand-sub {
        color: rgba(255,255,255,.72);
        font-size: 0.8rem;
        margin-top: 3px;
        font-weight: 300;
    }
    .rx-doctor-info { text-align: right; position: relative; z-index: 1; }
    .rx-doctor-name {
        color: #fff;
        font-size: 1.08rem;
        font-weight: 700;
        margin: 0;
        line-height: 1.3;
    }
    .rx-doctor-spec {
        color: rgba(255,255,255,.8);
        font-size: 0.83rem;
        margin-top: 2px;
    }
    .rx-doctor-bmdc {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: rgba(255,255,255,.15);
        color: rgba(255,255,255,.9);
        font-size: 0.75rem;
        font-family: var(--font-mono);
        padding: 3px 9px;
        border-radius: 20px;
        margin-top: 5px;
    }

    /* ===== PATIENT STRIP ===== */
    .rx-patient-strip {
        background: linear-gradient(90deg, var(--mc-primary-lt), #f5fafe);
        border-bottom: 1px solid var(--mc-divider);
        padding: 14px 28px;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0;
    }
    .rx-patient-item {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 4px 20px 4px 0;
        flex: 1;
        min-width: 160px;
    }
    .rx-patient-item:not(:last-child) {
        border-right: 1px solid var(--mc-divider);
        margin-right: 20px;
    }
    .rx-patient-icon {
        width: 30px; height: 30px;
        background: var(--mc-primary-lt);
        border-radius: 8px;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
    }
    .rx-patient-icon i { color: var(--mc-primary); font-size: 12px; }
    .rx-patient-label { font-size: 0.72rem; color: var(--mc-muted); font-weight: 500; line-height: 1; margin-bottom: 2px; }
    .rx-patient-val { font-size: 0.88rem; font-weight: 600; color: var(--mc-text); line-height: 1.2; }

    /* ===== FORM BODY ===== */
    .rx-form-body { padding: 28px; }

    /* ===== SECTION LABELS ===== */
    .rx-section-label {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 14px;
    }
    .rx-section-icon {
        width: 34px; height: 34px;
        border-radius: 9px;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
    }
    .icon-blue  { background: #e0f2fe; } .icon-blue  i { color: #0284c7; }
    .icon-teal  { background: var(--mc-teal-lt); } .icon-teal  i { color: var(--mc-teal); }
    .icon-green { background: #f0fdf4; } .icon-green i { color: #16a34a; }
    .icon-amber { background: var(--mc-amber-lt); } .icon-amber i { color: var(--mc-amber); }

    .rx-section-title { font-size: 1rem; font-weight: 700; color: var(--mc-text); margin: 0; }
    .rx-section-title small { font-size: 0.75rem; color: var(--mc-muted); font-weight: 400; margin-left: 6px; }
    .rx-divider { height: 1px; background: var(--mc-divider); margin: 24px 0; }

    /* ===== FORM CONTROLS ===== */
    .rx-control {
        width: 100%;
        padding: 10px 14px;
        background: #f7fafc;
        border: 1.5px solid var(--mc-border);
        border-radius: var(--radius-sm);
        font-family: var(--font-bn);
        font-size: 0.9rem;
        color: var(--mc-text);
        transition: var(--transition);
        outline: none;
        resize: vertical;
    }
    .rx-control:focus {
        border-color: var(--mc-accent);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(14,165,233,.12);
    }
    .rx-control::placeholder { color: #a8c3d0; }

    /* ===== MEDICINE CARD ===== */
    .med-card {
        background: #f8fbfd;
        border: 1.5px solid var(--mc-border);
        border-radius: var(--radius-md);
        padding: 16px 18px;
        margin-bottom: 12px;
        position: relative;
        transition: var(--transition);
        animation: medSlideIn .25s ease;
    }
    @keyframes medSlideIn {
        from { opacity: 0; transform: translateY(-10px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .med-card:hover {
        background: #f0f8fc;
        border-color: var(--mc-accent);
        box-shadow: 0 2px 10px rgba(14,165,233,.1);
    }
    .med-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 12px;
    }
    .med-serial {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 24px; height: 24px;
        background: var(--mc-primary);
        color: #fff;
        font-size: 0.72rem;
        font-weight: 700;
        border-radius: 50%;
        font-family: var(--font-mono);
    }
    .med-tag {
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--mc-muted);
        text-transform: uppercase;
        letter-spacing: .05em;
    }
    .btn-remove-med {
        width: 30px; height: 30px;
        border-radius: 8px;
        border: 1.5px solid #fecaca;
        background: var(--mc-red-lt);
        color: var(--mc-red);
        display: flex; align-items: center; justify-content: center;
        cursor: pointer;
        transition: var(--transition);
        font-size: 13px;
    }
    .btn-remove-med:hover { background: var(--mc-red); color: #fff; border-color: var(--mc-red); }

    .med-grid {
        display: grid;
        grid-template-columns: 2fr 1fr 1fr;
        gap: 10px;
    }
    .med-grid-full { grid-column: 1 / -1; }

    .med-field-label {
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--mc-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
        margin-bottom: 5px;
        display: block;
    }

    /* ===== ADD MEDICINE BUTTON ===== */
    .btn-add-med {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        padding: 12px;
        border: 2px dashed var(--mc-accent);
        border-radius: var(--radius-md);
        background: transparent;
        color: var(--mc-accent);
        font-family: var(--font-bn);
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        transition: var(--transition);
        margin-top: 4px;
    }
    .btn-add-med:hover {
        background: var(--mc-primary-lt);
        border-color: var(--mc-primary);
        color: var(--mc-primary);
    }

    /* ===== SIGNATURE LINE ===== */
    .rx-signature {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        padding-top: 16px;
        border-top: 1px solid var(--mc-divider);
        margin-top: 4px;
    }
    .rx-signature-line {
        width: 140px;
        height: 1.5px;
        background: var(--mc-text);
        margin-bottom: 6px;
    }
    .rx-signature-name { font-weight: 700; font-size: 0.92rem; color: var(--mc-text); }
    .rx-signature-spec { font-size: 0.78rem; color: var(--mc-muted); }

    /* ===== SUBMIT BUTTON ===== */
    .btn-rx-submit {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        width: 100%;
        padding: 15px;
        background: linear-gradient(135deg, var(--mc-primary), var(--mc-accent));
        color: #fff;
        border: none;
        border-radius: var(--radius-md);
        font-family: var(--font-bn);
        font-size: 1.05rem;
        font-weight: 700;
        cursor: pointer;
        transition: var(--transition);
        box-shadow: 0 4px 14px rgba(14,165,233,.3);
        margin-top: 22px;
        letter-spacing: .02em;
    }
    .btn-rx-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(14,165,233,.4);
    }
    .btn-rx-submit:active { transform: translateY(0); }

    /* ===== SIDEBAR ===== */
    .sidebar-card {
        background: var(--mc-card);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-card);
        border: 1px solid var(--mc-border);
        overflow: hidden;
        margin-bottom: 18px;
    }
    .sidebar-card-header {
        padding: 16px 20px 0;
    }
    .sidebar-card-title {
        font-size: 0.82rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--mc-muted);
        margin: 0 0 14px;
        display: flex;
        align-items: center;
        gap: 7px;
    }
    .sidebar-card-title i { color: var(--mc-accent); }
    .sidebar-card-body { padding: 0 20px 20px; }

    /* ===== PATIENT PROFILE ===== */
    .patient-profile {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        padding: 22px 20px 0;
    }
    .patient-avatar-wrap {
        position: relative;
        margin-bottom: 14px;
    }
    .patient-avatar {
        width: 80px; height: 80px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid var(--mc-primary-lt);
        box-shadow: 0 4px 14px rgba(26,95,122,.18);
    }
    .patient-online {
        position: absolute;
        right: 4px; bottom: 4px;
        width: 14px; height: 14px;
        background: #22c55e;
        border-radius: 50%;
        border: 2px solid #fff;
    }
    .patient-name { font-size: 1.05rem; font-weight: 700; color: var(--mc-text); margin: 0; }
    .patient-email { font-size: 0.8rem; color: var(--mc-muted); margin: 3px 0 5px; }
    .patient-phone {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.8rem;
        color: var(--mc-primary);
        font-family: var(--font-mono);
        background: var(--mc-primary-lt);
        padding: 3px 10px;
        border-radius: 20px;
        margin-bottom: 14px;
    }
    .complaint-box {
        background: var(--mc-amber-lt);
        border: 1px solid #fde68a;
        border-radius: var(--radius-sm);
        padding: 10px 14px;
        text-align: left;
        width: 100%;
        margin-bottom: 18px;
    }
    .complaint-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: #92400e;
        margin-bottom: 4px;
        display: flex; align-items: center; gap: 5px;
    }
    .complaint-text { font-size: 0.85rem; color: #78350f; line-height: 1.5; }

    /* ===== HISTORY ITEMS ===== */
    .history-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 12px;
        border-radius: var(--radius-sm);
        border: 1.5px solid var(--mc-border);
        text-decoration: none;
        transition: var(--transition);
        margin-bottom: 8px;
        background: #fafcfd;
    }
    .history-item:hover {
        border-color: var(--mc-accent);
        background: var(--mc-primary-lt);
        transform: translateX(3px);
    }
    .history-icon {
        width: 36px; height: 36px;
        background: var(--mc-teal-lt);
        border-radius: 9px;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
    }
    .history-icon i { color: var(--mc-teal); font-size: 14px; }
    .history-diag { font-size: 0.83rem; font-weight: 600; color: var(--mc-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 140px; }
    .history-date { font-size: 0.72rem; color: var(--mc-muted); font-family: var(--font-mono); margin-top: 2px; }
    .history-arrow { color: var(--mc-muted); font-size: 11px; margin-left: auto; flex-shrink: 0; transition: var(--transition); }
    .history-item:hover .history-arrow { color: var(--mc-accent); transform: translateX(2px); }

    /* ===== FLASH ===== */
    .rx-flash {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 18px;
        border-radius: var(--radius-md);
        margin-bottom: 20px;
        font-weight: 500;
        animation: fadeIn .3s ease;
    }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
    .rx-flash-success { background: #f0fdf4; border: 1px solid #86efac; color: #15803d; }
    .rx-flash-error   { background: var(--mc-red-lt); border: 1px solid #fca5a5; color: #dc2626; }
    .rx-flash-close {
        margin-left: auto;
        background: none;
        border: none;
        cursor: pointer;
        color: inherit;
        opacity: .6;
        font-size: 16px;
        padding: 0;
    }
    .rx-flash-close:hover { opacity: 1; }

    /* ===== RESPONSIVE ===== */
    @media (max-width: 991px) {
        .rx-page { padding: 16px 12px 50px; }
        .rx-letterhead { padding: 18px 18px; }
        .rx-form-body { padding: 20px 18px; }
        .rx-patient-item:not(:last-child) { border-right: none; margin-right: 0; padding-right: 0; }
        .rx-patient-item { border-bottom: 1px solid var(--mc-divider); padding-bottom: 8px; min-width: 100%; }
        .rx-patient-strip { flex-direction: column; padding: 14px 18px; gap: 0; }
    }

    @media (max-width: 767px) {
        .page-header h1 { font-size: 1.25rem; }
        .btn-rx { padding: 8px 14px; font-size: 0.82rem; }
        .med-grid { grid-template-columns: 1fr 1fr; }
        .med-grid .med-grid-wide { grid-column: 1 / -1; }
        .rx-doctor-info { text-align: left; }
        .rx-letterhead { flex-direction: column; }
    }

    @media (max-width: 575px) {
        .med-grid { grid-template-columns: 1fr; }
        .header-actions .btn-rx { padding: 8px 12px; font-size: 0.8rem; }
    }

    /* ===== PRINT STYLES ===== */
    @media print {
        .no-print { display: none !important; }
        body { background: #fff !important; }
        .rx-card, .rx-page { box-shadow: none !important; }
        .rx-letterhead { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .rx-patient-strip { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .rx-form-body { padding: 16px !important; }
        .med-card { break-inside: avoid; }
    }
    </style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<div class="rx-page">

    <!-- ── Page Header ── -->
    <div class="page-header no-print">
        <div class="page-header-title">
            <div class="header-icon">
                <i class="fa-solid fa-file-prescription"></i>
            </div>
            <div>
                <h1>Prescription লিখুন</h1>
                <span class="appt-badge">
                    <i class="fa-solid fa-hashtag" style="font-size:9px;"></i>
                    Appointment <?= $apptId ?>
                </span>
            </div>
        </div>
        <div class="header-actions">
            <?php if ($existing): ?>
                <button onclick="window.print()" class="btn-rx btn-rx-print">
                    <i class="fa-solid fa-print"></i> প্রিন্ট
                </button>
                <a href="<?= APP_URL ?>/app/controllers/PrescriptionController.php?action=pdf&id=<?= $existing['id'] ?>"
                   class="btn-rx btn-rx-pdf">
                    <i class="fa-solid fa-file-pdf"></i> PDF
                </a>
            <?php endif; ?>
            <a href="<?= APP_URL ?>/app/views/doctor/patients.php" class="btn-rx btn-rx-back">
                <i class="fa-solid fa-arrow-left"></i> ফিরে যান
            </a>
        </div>
    </div>

    <!-- ── Flash Message ── -->
    <?php if ($flash): ?>
        <div class="rx-flash rx-flash-<?= $flash['type'] === 'error' ? 'error' : 'success' ?> no-print">
            <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'circle-xmark' : 'circle-check' ?>"></i>
            <?= h($flash['message']) ?>
            <button class="rx-flash-close" onclick="this.closest('.rx-flash').remove()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- ════ Main Prescription ════ -->
        <div class="col-lg-8">
            <div class="rx-card">

                <!-- Letterhead -->
                <div class="rx-letterhead">
                    <div class="rx-brand">
                        <div class="rx-brand-name"><?= APP_NAME ?></div>
                        <div class="rx-brand-sub">Digital Prescription System</div>
                    </div>
                    <div class="rx-doctor-info">
                        <div class="rx-doctor-name">Dr. <?= h($doctor['doctor_name']) ?></div>
                        <div class="rx-doctor-spec"><?= h($doctor['speciality']) ?></div>
                        <?php if (!empty($doctor['bmdc_reg'])): ?>
                        <div class="rx-doctor-bmdc">
                            <i class="fa-solid fa-id-card" style="font-size:10px;"></i>
                            BMDC: <?= h($doctor['bmdc_reg']) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Patient Strip -->
                <div class="rx-patient-strip">
                    <div class="rx-patient-item">
                        <div class="rx-patient-icon"><i class="fa-solid fa-user"></i></div>
                        <div>
                            <div class="rx-patient-label">রোগী</div>
                            <div class="rx-patient-val"><?= h($appt['patient_name']) ?></div>
                        </div>
                    </div>
                    <div class="rx-patient-item">
                        <div class="rx-patient-icon"><i class="fa-solid fa-phone"></i></div>
                        <div>
                            <div class="rx-patient-label">ফোন</div>
                            <div class="rx-patient-val" style="font-family:var(--font-mono);"><?= h($appt['patient_phone'] ?? '—') ?></div>
                        </div>
                    </div>
                    <div class="rx-patient-item">
                        <div class="rx-patient-icon"><i class="fa-solid fa-calendar"></i></div>
                        <div>
                            <div class="rx-patient-label">তারিখ</div>
                            <div class="rx-patient-val"><?= bangla_date($appt['appt_date']) ?></div>
                        </div>
                    </div>
                </div>

                <!-- Form Body -->
                <div class="rx-form-body">
                    <form action="<?= APP_URL ?>/app/controllers/PrescriptionController.php" method="POST" id="prescForm">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="<?= $existing ? 'update' : 'create' ?>">
                        <input type="hidden" name="appointment_id" value="<?= $apptId ?>">
                        <input type="hidden" name="patient_id" value="<?= $appt['patient_id'] ?>">
                        <?php if ($existing): ?>
                            <input type="hidden" name="prescription_id" value="<?= $existing['id'] ?>">
                        <?php endif; ?>

                        <!-- ── Diagnosis ── -->
                        <div class="mb-4">
                            <div class="rx-section-label">
                                <div class="rx-section-icon icon-blue">
                                    <i class="fa-solid fa-stethoscope"></i>
                                </div>
                                <div>
                                    <div class="rx-section-title">রোগ নির্ণয় <small>Diagnosis</small></div>
                                </div>
                            </div>
                            <textarea class="rx-control" name="diagnosis" rows="3"
                                      placeholder="রোগীর রোগ নির্ণয় লিখুন..." required><?= h($existing['diagnosis'] ?? '') ?></textarea>
                        </div>

                        <div class="rx-divider"></div>

                        <!-- ── Medicines ── -->
                        <div class="mb-4">
                            <div class="rx-section-label" style="justify-content:space-between;">
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div class="rx-section-icon icon-teal">
                                        <i class="fa-solid fa-pills"></i>
                                    </div>
                                    <div class="rx-section-title">ওষুধ <small>Medicines</small></div>
                                </div>
                            </div>

                            <div id="medicineContainer">
                                <?php foreach ($medicines as $idx => $med): ?>
                                <div class="med-card" id="med_<?= $idx ?>">
                                    <div class="med-card-header">
                                        <div style="display:flex;align-items:center;gap:8px;">
                                            <span class="med-serial"><?= $idx + 1 ?></span>
                                            <span class="med-tag">ওষুধ</span>
                                        </div>
                                        <button type="button" class="btn-remove-med no-print"
                                                onclick="removeMedicine(<?= $idx ?>)" title="সরিয়ে দিন">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </div>
                                    <div class="med-grid">
                                        <div class="med-grid-wide">
                                            <label class="med-field-label">ওষুধের নাম</label>
                                            <input type="text" class="rx-control"
                                                   name="medicines[<?= $idx ?>][name]"
                                                   placeholder="যেমন: Napa 500mg"
                                                   value="<?= h($med['name'] ?? '') ?>" required>
                                        </div>
                                        <div>
                                            <label class="med-field-label">ডোজ</label>
                                            <input type="text" class="rx-control"
                                                   name="medicines[<?= $idx ?>][dose]"
                                                   placeholder="যেমন: ১+০+১"
                                                   value="<?= h($med['dose'] ?? '') ?>">
                                        </div>
                                        <div>
                                            <label class="med-field-label">মেয়াদ</label>
                                            <input type="text" class="rx-control"
                                                   name="medicines[<?= $idx ?>][duration]"
                                                   placeholder="যেমন: ৫ দিন"
                                                   value="<?= h($med['duration'] ?? '') ?>">
                                        </div>
                                        <div class="med-grid-full">
                                            <label class="med-field-label">নির্দেশনা</label>
                                            <input type="text" class="rx-control"
                                                   name="medicines[<?= $idx ?>][instruction]"
                                                   placeholder="যেমন: খাবারের পরে খাবেন"
                                                   value="<?= h($med['instruction'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <button type="button" class="btn-add-med no-print" onclick="addMedicine()">
                                <i class="fa-solid fa-circle-plus"></i>
                                নতুন ওষুধ যোগ করুন
                            </button>
                        </div>

                        <div class="rx-divider"></div>

                        <!-- ── Advice ── -->
                        <div class="mb-4">
                            <div class="rx-section-label">
                                <div class="rx-section-icon icon-green">
                                    <i class="fa-solid fa-comment-medical"></i>
                                </div>
                                <div class="rx-section-title">পরামর্শ <small>Advice</small></div>
                            </div>
                            <textarea class="rx-control" name="advice" rows="3"
                                      placeholder="রোগীর জন্য পরামর্শ লিখুন..."><?= h($existing['advice'] ?? '') ?></textarea>
                        </div>

                        <!-- ── Follow-up ── -->
                        <div class="mb-2">
                            <div class="rx-section-label">
                                <div class="rx-section-icon icon-amber">
                                    <i class="fa-solid fa-calendar-check"></i>
                                </div>
                                <div class="rx-section-title">পরবর্তী দেখার তারিখ <small>Follow-up</small></div>
                            </div>
                            <input type="date" class="rx-control" name="follow_up_date"
                                   value="<?= h($existing['follow_up_date'] ?? '') ?>"
                                   style="max-width:240px;">
                        </div>

                        <!-- Signature -->
                        <div class="rx-signature">
                            <div class="rx-signature-line"></div>
                            <div class="rx-signature-name">Dr. <?= h($doctor['doctor_name']) ?></div>
                            <div class="rx-signature-spec"><?= h($doctor['speciality']) ?></div>
                        </div>

                        <!-- Submit -->
                        <button type="submit" class="btn-rx-submit no-print">
                            <i class="fa-solid fa-floppy-disk"></i>
                            <?= $existing ? 'Prescription আপডেট করুন' : 'Prescription সংরক্ষণ করুন' ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ════ Sidebar ════ -->
        <div class="col-lg-4 no-print">

            <!-- Patient Profile Card -->
            <div class="sidebar-card">
                <div class="patient-profile">
                    <div class="patient-avatar-wrap">
                        <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                             class="patient-avatar"
                             onerror="this.src='<?= DEFAULT_AVATAR ?>'"
                             alt="<?= h($appt['patient_name']) ?>">
                        <div class="patient-online" title="অ্যাপয়েন্টমেন্ট সক্রিয়"></div>
                    </div>
                    <div class="patient-name"><?= h($appt['patient_name']) ?></div>
                    <div class="patient-email"><?= h($appt['patient_email']) ?></div>
                    <div class="patient-phone">
                        <i class="fa-solid fa-phone" style="font-size:10px;"></i>
                        <?= h($appt['patient_phone'] ?? 'N/A') ?>
                    </div>

                    <?php if (!empty($appt['complaint'])): ?>
                        <div class="complaint-box">
                            <div class="complaint-label">
                                <i class="fa-solid fa-notes-medical"></i> সমস্যা
                            </div>
                            <div class="complaint-text"><?= h($appt['complaint']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Previous Prescriptions -->
            <?php if (!empty($history)): ?>
            <div class="sidebar-card">
                <div class="sidebar-card-header">
                    <div class="sidebar-card-title">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        আগের Prescription
                    </div>
                </div>
                <div class="sidebar-card-body">
                    <?php foreach ($history as $h_presc): ?>
                        <a href="<?= APP_URL ?>/app/controllers/PrescriptionController.php?action=view&id=<?= $h_presc['id'] ?>"
                           class="history-item" target="_blank">
                            <div class="history-icon">
                                <i class="fa-solid fa-file-medical"></i>
                            </div>
                            <div style="min-width:0;flex:1;">
                                <div class="history-diag"><?= h($h_presc['diagnosis']) ?></div>
                                <div class="history-date"><?= date('d M Y', strtotime($h_presc['appt_date'])) ?></div>
                            </div>
                            <i class="fa-solid fa-chevron-right history-arrow"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let medIndex = <?= count($medicines) ?>;

function addMedicine() {
    const container = document.getElementById('medicineContainer');
    const idx = medIndex++;
    const serial = container.querySelectorAll('.med-card').length + 1;

    const html = `
    <div class="med-card" id="med_${idx}">
        <div class="med-card-header">
            <div style="display:flex;align-items:center;gap:8px;">
                <span class="med-serial">${serial}</span>
                <span class="med-tag">ওষুধ</span>
            </div>
            <button type="button" class="btn-remove-med no-print"
                    onclick="removeMedicine(${idx})" title="সরিয়ে দিন">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </div>
        <div class="med-grid">
            <div class="med-grid-wide">
                <label class="med-field-label">ওষুধের নাম</label>
                <input type="text" class="rx-control"
                       name="medicines[${idx}][name]"
                       placeholder="যেমন: Napa 500mg" required>
            </div>
            <div>
                <label class="med-field-label">ডোজ</label>
                <input type="text" class="rx-control"
                       name="medicines[${idx}][dose]"
                       placeholder="যেমন: ১+০+১">
            </div>
            <div>
                <label class="med-field-label">মেয়াদ</label>
                <input type="text" class="rx-control"
                       name="medicines[${idx}][duration]"
                       placeholder="যেমন: ৫ দিন">
            </div>
            <div class="med-grid-full">
                <label class="med-field-label">নির্দেশনা</label>
                <input type="text" class="rx-control"
                       name="medicines[${idx}][instruction]"
                       placeholder="যেমন: খাবারের পরে খাবেন">
            </div>
        </div>
    </div>`;

    container.insertAdjacentHTML('beforeend', html);
    // scroll to new card
    document.getElementById('med_' + idx).scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function removeMedicine(idx) {
    const cards = document.querySelectorAll('.med-card');
    if (cards.length <= 1) {
        // shake the last card instead of removing
        const card = document.getElementById('med_' + idx);
        card.style.transition = 'transform .1s';
        card.style.transform = 'translateX(-6px)';
        setTimeout(() => card.style.transform = 'translateX(6px)', 100);
        setTimeout(() => card.style.transform = 'translateX(0)', 200);
        return;
    }
    const el = document.getElementById('med_' + idx);
    if (el) {
        el.style.opacity = '0';
        el.style.transform = 'scale(.96)';
        el.style.transition = 'all .2s ease';
        setTimeout(() => {
            el.remove();
            updateSerials();
        }, 200);
    }
}

function updateSerials() {
    document.querySelectorAll('.med-card .med-serial').forEach((el, i) => {
        el.textContent = i + 1;
    });
}
</script>
</body>
</html>