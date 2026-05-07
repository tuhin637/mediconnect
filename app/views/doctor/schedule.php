<?php
// ============================================================
//  MediConnect BD — Doctor Schedule Management
//  File : app/views/doctor/schedule.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId = (int)$_SESSION['user_id'];

$doctor = db_row(
    "SELECT d.*, u.name FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.user_id = ?",
    [$userId]
);
if (!$doctor) redirect('/auth/login.php');

$doctorId = (int)$doctor['id'];

// Handle POST: save schedule
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'save_schedule') {
        $days = $_POST['days'] ?? [];
        $days = array_unique($days);
        $validDays = ['Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday'];

        if (!empty($days)) {
            $placeholders = implode(',', array_fill(0, count($days), '?'));
            db_run(
                "DELETE FROM doctor_schedules WHERE doctor_id = ? AND day_of_week NOT IN ($placeholders)",
                array_merge([$doctorId], $days)
            );
        } else {
            db_run("DELETE FROM doctor_schedules WHERE doctor_id = ?", [$doctorId]);
        }

        $errors = [];
        foreach ($days as $day) {
            if (!in_array($day, $validDays)) continue;

            $start = $_POST["start_$day"] ?? '';
            $end   = $_POST["end_$day"]   ?? '';
            $dur   = (int)($_POST["duration_$day"] ?? 30);
            $max   = (int)($_POST["max_$day"]      ?? 10);

            if (!$start || !$end) {
                $errors[] = "$day: শুরু ও শেষের সময় দিন।";
                continue;
            }
            if ($start >= $end) {
                $errors[] = "$day: শেষের সময় শুরুর সময়ের পরে হতে হবে।";
                continue;
            }

            db_run(
                "INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time, slot_duration, max_patients)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                     start_time    = VALUES(start_time),
                     end_time      = VALUES(end_time),
                     slot_duration = VALUES(slot_duration),
                     max_patients  = VALUES(max_patients)",
                [$doctorId, $day, $start, $end, $dur, $max]
            );
        }

        if (!empty($errors)) {
            set_flash('error', implode(' | ', $errors));
        } else {
            set_flash('success', 'সময়সূচি সফলভাবে সংরক্ষিত হয়েছে!');
        }
        redirect('/app/views/doctor/schedule.php');
    }

    if ($action === 'delete_schedule') {
        $schId = (int)($_POST['schedule_id'] ?? 0);
        db_run("DELETE FROM doctor_schedules WHERE id = ? AND doctor_id = ?", [$schId, $doctorId]);
        set_flash('success', 'সময়সূচি মুছে ফেলা হয়েছে।');
        redirect('/app/views/doctor/schedule.php');
    }
}

// Existing schedules
$schedules = db_rows(
    "SELECT * FROM doctor_schedules WHERE doctor_id = ? ORDER BY FIELD(day_of_week,'Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday')",
    [$doctorId]
);

$scheduledDays = array_column($schedules, 'day_of_week');

$allDays = [
    'Saturday'  => 'শনিবার',
    'Sunday'    => 'রবিবার',
    'Monday'    => 'সোমবার',
    'Tuesday'   => 'মঙ্গলবার',
    'Wednesday' => 'বুধবার',
    'Thursday'  => 'বৃহস্পতিবার',
    'Friday'    => 'শুক্রবার',
];

// Day color mapping
$dayColors = [
    'Saturday'  => '#6366f1',
    'Sunday'    => '#0ea5e9',
    'Monday'    => '#10b981',
    'Tuesday'   => '#f59e0b',
    'Wednesday' => '#ef4444',
    'Thursday'  => '#8b5cf6',
    'Friday'    => '#ec4899',
];

$flash    = get_flash();
$pageTitle = 'সময়সূচি ব্যবস্থাপনা';

// Compute stats
$totalSlots = 0;
$totalPatients = 0;
foreach ($schedules as $sch) {
    $startMin = (int)date('H', strtotime($sch['start_time'])) * 60 + (int)date('i', strtotime($sch['start_time']));
    $endMin   = (int)date('H', strtotime($sch['end_time'])) * 60 + (int)date('i', strtotime($sch['end_time']));
    $totalSlots   += floor(($endMin - $startMin) / $sch['slot_duration']);
    $totalPatients += $sch['max_patients'];
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Noto+Serif+Bengali:wght@400;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">

    <style>
        /* ═══════════════════════════════════════════════
           SCHEDULE PAGE — Premium Redesign
           ═══════════════════════════════════════════════ */

        :root {
            --sched-primary:   #1a56db;
            --sched-indigo:    #4f46e5;
            --sched-teal:      #0891b2;
            --sched-emerald:   #059669;
            --sched-bg:        #f0f4ff;
            --sched-card:      #ffffff;
            --sched-border:    #e2e8f0;
            --sched-text:      #1e293b;
            --sched-muted:     #64748b;
            --sched-shadow:    0 4px 24px rgba(79,70,229,.10);
            --sched-radius:    16px;
            --sched-radius-sm: 10px;
            --bn-font:         'Hind Siliguri', 'Noto Serif Bengali', sans-serif;
        }

        body {
            background: var(--sched-bg);
            font-family: var(--bn-font);
        }

        /* ── Page Hero Header ── */
        .sched-hero {
            background: linear-gradient(135deg, #1a56db 0%, #4f46e5 50%, #7c3aed 100%);
            border-radius: 0 0 32px 32px;
            padding: 36px 0 48px;
            margin-bottom: -28px;
            position: relative;
            overflow: hidden;
        }
        .sched-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Ccircle cx='30' cy='30' r='20'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .sched-hero::after {
            content: '';
            position: absolute;
            top: -60px; right: -60px;
            width: 240px; height: 240px;
            border-radius: 50%;
            background: rgba(255,255,255,0.06);
        }
        .sched-hero .hero-title {
            font-family: var(--bn-font);
            font-size: 1.8rem;
            font-weight: 700;
            color: #fff;
            letter-spacing: -0.3px;
            line-height: 1.3;
        }
        .sched-hero .hero-sub {
            font-family: var(--bn-font);
            color: rgba(255,255,255,0.78);
            font-size: 0.95rem;
            font-weight: 400;
        }
        .btn-hero-back {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(10px);
            color: #fff;
            border: 1.5px solid rgba(255,255,255,0.3);
            border-radius: 50px;
            font-family: var(--bn-font);
            font-size: 0.88rem;
            font-weight: 500;
            padding: 8px 20px;
            transition: all .2s ease;
        }
        .btn-hero-back:hover {
            background: rgba(255,255,255,0.25);
            color: #fff;
            transform: translateX(-3px);
        }

        /* ── Stat Pills ── */
        .stat-pill {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 50px;
            padding: 10px 22px;
            color: #fff;
            text-align: center;
            min-width: 110px;
        }
        .stat-pill .stat-num {
            font-family: 'Inter', sans-serif;
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1;
        }
        .stat-pill .stat-label {
            font-family: var(--bn-font);
            font-size: 0.72rem;
            opacity: 0.85;
            margin-top: 2px;
        }

        /* ── Flash Alerts ── */
        .sched-alert {
            border: none;
            border-radius: var(--sched-radius-sm);
            font-family: var(--bn-font);
            font-weight: 500;
            padding: 14px 20px;
        }
        .sched-alert-success {
            background: #ecfdf5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }
        .sched-alert-error {
            background: #fef2f2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        /* ── Section Cards ── */
        .sched-card {
            background: var(--sched-card);
            border-radius: var(--sched-radius);
            box-shadow: var(--sched-shadow);
            border: 1px solid var(--sched-border);
            overflow: hidden;
            transition: box-shadow .25s ease;
        }
        .sched-card:hover {
            box-shadow: 0 8px 40px rgba(79,70,229,.13);
        }
        .sched-card-header {
            padding: 22px 24px 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        .sched-card-header .card-title-bn {
            font-family: var(--bn-font);
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--sched-text);
            margin: 0;
        }
        .sched-card-header .card-sub-bn {
            font-family: var(--bn-font);
            font-size: 0.8rem;
            color: var(--sched-muted);
            margin-top: 2px;
        }

        /* ── Current Schedule Items ── */
        .sch-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px 18px;
            border-radius: var(--sched-radius-sm);
            border: 1.5px solid #f1f5f9;
            background: #fafbff;
            transition: all .2s ease;
            position: relative;
            overflow: hidden;
        }
        .sch-item::before {
            content: '';
            position: absolute;
            left: 0; top: 0; bottom: 0;
            width: 4px;
            border-radius: 4px 0 0 4px;
            background: var(--day-color, #1a56db);
        }
        .sch-item:hover {
            border-color: rgba(79,70,229,.25);
            background: #fff;
            transform: translateX(2px);
            box-shadow: 0 3px 16px rgba(79,70,229,.08);
        }
        .sch-day-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border-radius: 12px;
            font-family: var(--bn-font);
            font-size: 0.7rem;
            font-weight: 700;
            color: #fff;
            flex-shrink: 0;
            background: var(--day-color, #1a56db);
        }
        .sch-info {
            flex: 1;
            min-width: 0;
        }
        .sch-day-name {
            font-family: var(--bn-font);
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--sched-text);
            line-height: 1.2;
        }
        .sch-meta {
            font-family: var(--bn-font);
            font-size: 0.78rem;
            color: var(--sched-muted);
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 3px;
        }
        .sch-meta span {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .sch-meta i { font-size: 0.7rem; opacity: .7; }
        .sch-delete-btn {
            width: 34px; height: 34px;
            border-radius: 50%;
            background: #fff0f0;
            color: #ef4444;
            border: 1.5px solid #fecaca;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.75rem;
            flex-shrink: 0;
            transition: all .2s ease;
            cursor: pointer;
        }
        .sch-delete-btn:hover {
            background: #ef4444;
            color: #fff;
            border-color: #ef4444;
            transform: scale(1.1);
        }

        .empty-state {
            padding: 40px 20px;
            text-align: center;
        }
        .empty-state-icon {
            width: 72px; height: 72px;
            background: linear-gradient(135deg, #eff6ff, #e0e7ff);
            border-radius: 20px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.6rem;
            color: #6366f1;
            margin: 0 auto 16px;
        }
        .empty-state p {
            font-family: var(--bn-font);
            color: var(--sched-muted);
            font-size: 0.88rem;
            line-height: 1.6;
            margin: 0;
        }

        /* ── Slot Overview Mini Stats ── */
        .mini-stat {
            border-radius: 12px;
            padding: 16px;
            text-align: center;
        }
        .mini-stat .mini-num {
            font-family: 'Inter', var(--bn-font);
            font-size: 1.8rem;
            font-weight: 800;
            line-height: 1;
        }
        .mini-stat .mini-label {
            font-family: var(--bn-font);
            font-size: 0.75rem;
            margin-top: 4px;
            font-weight: 500;
        }
        .mini-stat-blue  { background: #eff6ff; }
        .mini-stat-blue .mini-num   { color: #1d4ed8; }
        .mini-stat-blue .mini-label { color: #3b82f6; }
        .mini-stat-green { background: #f0fdf4; }
        .mini-stat-green .mini-num  { color: #15803d; }
        .mini-stat-green .mini-label{ color: #22c55e; }
        .mini-stat-violet{ background: #f5f3ff; }
        .mini-stat-violet .mini-num { color: #6d28d9; }
        .mini-stat-violet .mini-label{ color: #8b5cf6; }

        /* ── Day Toggle Blocks (Form) ── */
        .day-block {
            border-radius: var(--sched-radius-sm);
            border: 2px solid var(--sched-border);
            overflow: hidden;
            transition: all .25s ease;
            margin-bottom: 12px;
        }
        .day-block.is-checked {
            border-color: var(--day-block-color, #4f46e5);
            box-shadow: 0 2px 16px rgba(79,70,229,.1);
        }
        .day-block-header {
            display: flex;
            align-items: center;
            padding: 14px 18px;
            cursor: pointer;
            background: #fafbff;
            transition: background .2s ease;
        }
        .day-block-header:hover {
            background: #f5f7ff;
        }
        .day-block.is-checked .day-block-header {
            background: linear-gradient(135deg, color-mix(in srgb, var(--day-block-color, #4f46e5) 8%, white), color-mix(in srgb, var(--day-block-color, #4f46e5) 4%, white));
        }

        /* Custom checkbox toggle */
        .day-toggle-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
        }
        .custom-toggle {
            position: relative;
            width: 42px;
            height: 24px;
            flex-shrink: 0;
        }
        .custom-toggle input {
            opacity: 0;
            width: 0; height: 0;
            position: absolute;
        }
        .toggle-track {
            position: absolute;
            inset: 0;
            border-radius: 50px;
            background: #cbd5e1;
            transition: background .25s ease;
            cursor: pointer;
        }
        .toggle-track::after {
            content: '';
            position: absolute;
            top: 3px; left: 3px;
            width: 18px; height: 18px;
            border-radius: 50%;
            background: white;
            transition: transform .25s ease;
            box-shadow: 0 1px 4px rgba(0,0,0,.2);
        }
        .custom-toggle input:checked + .toggle-track {
            background: var(--day-block-color, #4f46e5);
        }
        .custom-toggle input:checked + .toggle-track::after {
            transform: translateX(18px);
        }

        .day-label-bn {
            font-family: var(--bn-font);
            font-size: 1rem;
            font-weight: 600;
            color: var(--sched-text);
        }
        .day-active-badge {
            font-family: var(--bn-font);
            font-size: 0.68rem;
            font-weight: 600;
            padding: 3px 10px;
            border-radius: 50px;
            background: #dcfce7;
            color: #15803d;
            letter-spacing: 0.2px;
        }
        .day-abbr-pill {
            margin-left: auto;
            width: 34px; height: 34px;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Inter', sans-serif;
            font-size: 0.7rem;
            font-weight: 700;
            color: #fff;
            background: var(--day-block-color, #6366f1);
            opacity: 0.5;
            transition: opacity .2s;
        }
        .day-block.is-checked .day-abbr-pill { opacity: 1; }

        /* ── Day Config Panel ── */
        .day-config {
            background: #fff;
            padding: 18px 18px 20px;
            border-top: 1px solid #f1f5f9;
            animation: slideDown .22s ease-out;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .form-label-bn {
            font-family: var(--bn-font);
            font-size: 0.8rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .form-label-bn i { opacity: .6; font-size: 0.72rem; }

        .form-control-sched,
        .form-select-sched {
            font-family: var(--bn-font);
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            padding: 9px 14px;
            font-size: 0.88rem;
            color: var(--sched-text);
            transition: border-color .2s, box-shadow .2s;
            background: #fafbff;
        }
        .form-control-sched:focus,
        .form-select-sched:focus {
            border-color: var(--day-block-color, #4f46e5);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--day-block-color, #4f46e5) 15%, transparent);
            outline: none;
            background: #fff;
        }
        .form-select-sched {
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2364748b' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 14px;
            padding-right: 36px;
        }

        /* ── Duration Preset Chips ── */
        .duration-chips {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
        }
        .chip {
            font-family: var(--bn-font);
            font-size: 0.78rem;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 50px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
            color: #64748b;
            cursor: pointer;
            transition: all .18s ease;
            user-select: none;
        }
        .chip:hover  { border-color: var(--day-block-color, #4f46e5); color: var(--day-block-color, #4f46e5); }
        .chip.active {
            background: var(--day-block-color, #4f46e5);
            border-color: var(--day-block-color, #4f46e5);
            color: #fff;
        }

        /* ── Save Button ── */
        .btn-save-sched {
            background: linear-gradient(135deg, #1a56db, #4f46e5);
            color: #fff;
            border: none;
            border-radius: 50px;
            font-family: var(--bn-font);
            font-size: 1rem;
            font-weight: 700;
            padding: 14px 32px;
            width: 100%;
            transition: all .25s ease;
            box-shadow: 0 4px 18px rgba(79,70,229,.35);
            letter-spacing: 0.3px;
        }
        .btn-save-sched:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 28px rgba(79,70,229,.45);
            color: #fff;
        }
        .btn-save-sched:active {
            transform: translateY(0);
        }
        .btn-save-sched i { margin-right: 8px; }

        /* ── Responsive ── */
        @media (max-width: 991.98px) {
            .sched-hero { padding: 28px 0 44px; border-radius: 0 0 24px 24px; }
            .sched-hero .hero-title { font-size: 1.45rem; }
            .stat-pill { min-width: 90px; padding: 8px 16px; }
            .stat-pill .stat-num { font-size: 1.25rem; }
        }
        @media (max-width: 575.98px) {
            .sched-hero { padding: 20px 0 40px; border-radius: 0 0 20px 20px; }
            .sched-hero .hero-title { font-size: 1.3rem; }
            .stat-pills-wrap { gap: 8px !important; }
            .stat-pill { min-width: 80px; }
            .day-block-header { padding: 12px 14px; }
            .day-config { padding: 14px; }
            .sch-item { padding: 12px 14px; }
        }

        /* ── Scrollbar ── */
        .schedule-list::-webkit-scrollbar { width: 4px; }
        .schedule-list::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
        .schedule-list::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    </style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<!-- ═══ HERO HEADER ═══ -->
<div class="sched-hero">
    <div class="container">
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
            <div>
                <div class="d-flex align-items-center gap-3 mb-2">
                    <div style="width:48px;height:48px;background:rgba(255,255,255,.18);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;color:#fff;backdrop-filter:blur(8px);">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>
                    <div>
                        <h1 class="hero-title mb-0">সময়সূচি ব্যবস্থাপনা</h1>
                        <p class="hero-sub mb-0">আপনার সাপ্তাহিক চেম্বার সময় নির্ধারণ করুন</p>
                    </div>
                </div>
                <!-- Quick Stats Pills -->
                <div class="d-flex gap-3 mt-3 flex-wrap stat-pills-wrap">
                    <div class="stat-pill">
                        <div class="stat-num"><?= count($schedules) ?></div>
                        <div class="stat-label">কার্যদিবস</div>
                    </div>
                    <div class="stat-pill">
                        <div class="stat-num"><?= $totalSlots ?></div>
                        <div class="stat-label">সাপ্তাহিক স্লট</div>
                    </div>
                    <div class="stat-pill">
                        <div class="stat-num"><?= $totalPatients ?></div>
                        <div class="stat-label">সর্বোচ্চ রোগী</div>
                    </div>
                </div>
            </div>
            <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="btn-hero-back">
                <i class="fa-solid fa-arrow-left me-2"></i>ড্যাশবোর্ড
            </a>
        </div>
    </div>
</div>

<!-- ═══ MAIN CONTENT ═══ -->
<div class="container py-4" style="padding-top:40px!important;">

    <?php if ($flash): ?>
        <div class="sched-alert <?= str_contains($flash, 'success') ? 'sched-alert-success' : 'sched-alert-error' ?> mb-4 d-flex align-items-center gap-2">
            <i class="fa-solid <?= str_contains($flash, 'success') ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= $flash ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- ═══ LEFT: Current Schedule ═══ -->
        <div class="col-lg-5 col-xl-4">

            <!-- Current Schedule Card -->
            <div class="sched-card mb-4">
                <div class="sched-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width:36px;height:36px;background:linear-gradient(135deg,#f0fdf4,#dcfce7);border-radius:10px;display:flex;align-items:center;justify-content:center;color:#059669;font-size:.9rem;">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </div>
                        <div>
                            <h2 class="card-title-bn">বর্তমান সময়সূচি</h2>
                            <p class="card-sub-bn mb-0">সক্রিয় দিন ও সময় তালিকা</p>
                        </div>
                    </div>
                </div>
                <div class="card-body p-3">
                    <?php if (empty($schedules)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="fa-solid fa-calendar-xmark"></i>
                            </div>
                            <p>এখনো কোনো সময়সূচি নেই।<br>ডানদিক থেকে নতুন সময়সূচি যোগ করুন।</p>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2 schedule-list" style="max-height:420px;overflow-y:auto;padding-right:2px;">
                        <?php foreach ($schedules as $sch):
                            $color = $dayColors[$sch['day_of_week']] ?? '#1a56db';
                            $dayShort = mb_substr($allDays[$sch['day_of_week']] ?? $sch['day_of_week'], 0, 2);
                        ?>
                            <div class="sch-item" style="--day-color:<?= $color ?>;">
                                <div class="sch-day-badge" style="background:<?= $color ?>;">
                                    <?= $dayShort ?>
                                </div>
                                <div class="sch-info">
                                    <div class="sch-day-name"><?= $allDays[$sch['day_of_week']] ?? $sch['day_of_week'] ?></div>
                                    <div class="sch-meta">
                                        <span>
                                            <i class="fa-solid fa-clock"></i>
                                            <?= date('h:i A', strtotime($sch['start_time'])) ?> – <?= date('h:i A', strtotime($sch['end_time'])) ?>
                                        </span>
                                        <span>
                                            <i class="fa-solid fa-hourglass-half"></i>
                                            <?= $sch['slot_duration'] ?> মিনিট
                                        </span>
                                        <span>
                                            <i class="fa-solid fa-user-group"></i>
                                            <?= $sch['max_patients'] ?> জন
                                        </span>
                                    </div>
                                </div>
                                <form method="POST" onsubmit="return confirmDelete(event, '<?= htmlspecialchars($allDays[$sch['day_of_week']] ?? $sch['day_of_week']) ?>')">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_schedule">
                                    <input type="hidden" name="schedule_id" value="<?= $sch['id'] ?>">
                                    <button type="submit" class="sch-delete-btn" title="মুছুন">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Stats Overview Card -->
            <?php if (!empty($schedules)): ?>
            <div class="sched-card">
                <div class="sched-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width:36px;height:36px;background:linear-gradient(135deg,#eff6ff,#dbeafe);border-radius:10px;display:flex;align-items:center;justify-content:center;color:#1d4ed8;font-size:.9rem;">
                            <i class="fa-solid fa-chart-pie"></i>
                        </div>
                        <div>
                            <h2 class="card-title-bn">সাপ্তাহিক পরিসংখ্যান</h2>
                        </div>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-2">
                        <div class="col-4">
                            <div class="mini-stat mini-stat-blue">
                                <div class="mini-num"><?= count($schedules) ?></div>
                                <div class="mini-label">কার্যদিবস</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="mini-stat mini-stat-green">
                                <div class="mini-num"><?= $totalSlots ?></div>
                                <div class="mini-label">স্লট</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="mini-stat mini-stat-violet">
                                <div class="mini-num"><?= $totalPatients ?></div>
                                <div class="mini-label">রোগী/সপ্তাহ</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- ═══ RIGHT: Add/Edit Schedule Form ═══ -->
        <div class="col-lg-7 col-xl-8">
            <div class="sched-card">
                <div class="sched-card-header">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width:36px;height:36px;background:linear-gradient(135deg,#eff6ff,#e0e7ff);border-radius:10px;display:flex;align-items:center;justify-content:center;color:#4f46e5;font-size:.9rem;">
                            <i class="fa-solid fa-calendar-plus"></i>
                        </div>
                        <div>
                            <h2 class="card-title-bn">সময়সূচি নির্ধারণ করুন</h2>
                            <p class="card-sub-bn mb-0">একসাথে একাধিক দিন সেট করুন — টগল চালু করে সময় দিন</p>
                        </div>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    <form method="POST" id="scheduleForm">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="save_schedule">

                        <?php foreach ($allDays as $dayKey => $dayLabel):
                            $existing  = null;
                            foreach ($schedules as $sch) {
                                if ($sch['day_of_week'] === $dayKey) { $existing = $sch; break; }
                            }
                            $isChecked = $existing !== null;
                            $color     = $dayColors[$dayKey] ?? '#4f46e5';
                            // Short Bengali abbreviations
                            $abbrMap = [
                                'Saturday'=>'শনি','Sunday'=>'রবি','Monday'=>'সোম',
                                'Tuesday'=>'মঙ্গ','Wednesday'=>'বুধ','Thursday'=>'বৃহ','Friday'=>'শুক্র'
                            ];
                            $abbr = $abbrMap[$dayKey] ?? mb_substr($dayLabel,0,2);
                        ?>
                        <div class="day-block <?= $isChecked ? 'is-checked' : '' ?>"
                             data-day="<?= $dayKey ?>"
                             style="--day-block-color:<?= $color ?>;">
                            <div class="day-block-header" onclick="toggleDay('<?= $dayKey ?>')">
                                <div class="day-toggle-wrap">
                                    <label class="custom-toggle" onclick="event.stopPropagation()">
                                        <input class="day-toggle-input" type="checkbox"
                                               name="days[]" value="<?= $dayKey ?>"
                                               id="day_<?= $dayKey ?>"
                                               <?= $isChecked ? 'checked' : '' ?>
                                               onchange="onToggleChange(this)">
                                        <span class="toggle-track"></span>
                                    </label>
                                    <span class="day-label-bn"><?= $dayLabel ?></span>
                                    <?php if ($isChecked): ?>
                                        <span class="day-active-badge ms-2">সক্রিয়</span>
                                    <?php endif; ?>
                                </div>
                                <div class="day-abbr-pill"><?= $abbr ?></div>
                            </div>

                            <div class="day-config <?= $isChecked ? '' : 'd-none' ?>">
                                <div class="row g-3">
                                    <div class="col-6">
                                        <label class="form-label-bn" for="start_<?= $dayKey ?>">
                                            <i class="fa-solid fa-play"></i> শুরুর সময়
                                        </label>
                                        <input type="time" class="form-control form-control-sched"
                                               id="start_<?= $dayKey ?>"
                                               name="start_<?= $dayKey ?>"
                                               value="<?= $existing ? substr($existing['start_time'],0,5) : '09:00' ?>"
                                               style="--day-block-color:<?= $color ?>;">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label-bn" for="end_<?= $dayKey ?>">
                                            <i class="fa-solid fa-stop"></i> শেষের সময়
                                        </label>
                                        <input type="time" class="form-control form-control-sched"
                                               id="end_<?= $dayKey ?>"
                                               name="end_<?= $dayKey ?>"
                                               value="<?= $existing ? substr($existing['end_time'],0,5) : '17:00' ?>"
                                               style="--day-block-color:<?= $color ?>;">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label-bn">
                                            <i class="fa-solid fa-hourglass-half"></i> প্রতি স্লটের সময় (মিনিট)
                                        </label>
                                        <div class="duration-chips" id="chips_<?= $dayKey ?>">
                                            <?php
                                            $currentDur = (int)($existing['slot_duration'] ?? 30);
                                            foreach ([15,20,30,45,60] as $dur):
                                                $durLabels = [15=>'১৫ মিনিট',20=>'২০ মিনিট',30=>'৩০ মিনিট',45=>'৪৫ মিনিট',60=>'১ ঘণ্টা'];
                                            ?>
                                            <span class="chip <?= $currentDur == $dur ? 'active' : '' ?>"
                                                  style="<?= $currentDur == $dur ? "--day-block-color:$color;" : '' ?>"
                                                  onclick="selectDuration('<?= $dayKey ?>', <?= $dur ?>, '<?= $color ?>', this)">
                                                <?= $durLabels[$dur] ?>
                                            </span>
                                            <?php endforeach; ?>
                                        </div>
                                        <input type="hidden" name="duration_<?= $dayKey ?>" id="dur_<?= $dayKey ?>" value="<?= $currentDur ?>">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label-bn" for="max_<?= $dayKey ?>">
                                            <i class="fa-solid fa-user-group"></i> সর্বোচ্চ রোগী
                                        </label>
                                        <input type="number" class="form-control form-control-sched"
                                               id="max_<?= $dayKey ?>"
                                               name="max_<?= $dayKey ?>"
                                               min="1" max="100"
                                               value="<?= $existing['max_patients'] ?? 10 ?>"
                                               style="--day-block-color:<?= $color ?>;">
                                    </div>
                                    <div class="col-6 d-flex align-items-end">
                                        <div class="w-100 p-2 rounded-3 text-center"
                                             style="background:color-mix(in srgb, <?= $color ?> 8%, white); border:1.5px dashed color-mix(in srgb, <?= $color ?> 30%, transparent);">
                                            <div id="slot_preview_<?= $dayKey ?>"
                                                 style="font-family:'Inter',sans-serif;font-size:1.3rem;font-weight:800;color:<?= $color ?>;">—</div>
                                            <div style="font-family:var(--bn-font);font-size:0.72rem;color:#64748b;">আনুমানিক স্লট</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <div class="mt-4">
                            <button type="submit" class="btn-save-sched" id="saveBtn">
                                <i class="fa-solid fa-floppy-disk"></i>সময়সূচি সংরক্ষণ করুন
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../partials/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script>
// ═══════════════════════════════════════════════
//  Schedule Page — Dynamic Interactions
// ═══════════════════════════════════════════════

function toggleDay(dayKey) {
    const block  = document.querySelector(`.day-block[data-day="${dayKey}"]`);
    const input  = block.querySelector('.day-toggle-input');
    input.checked = !input.checked;
    updateBlock(block, input);
}

function onToggleChange(input) {
    const block = input.closest('.day-block');
    updateBlock(block, input);
}

function updateBlock(block, input) {
    const config = block.querySelector('.day-config');
    const badge  = block.querySelector('.day-active-badge');
    const label  = block.querySelector('.day-label-bn');

    if (input.checked) {
        block.classList.add('is-checked');
        config.classList.remove('d-none');
        // Add active badge if not present
        if (!block.querySelector('.day-active-badge')) {
            const badgeEl = document.createElement('span');
            badgeEl.className = 'day-active-badge ms-2';
            badgeEl.textContent = 'সক্রিয়';
            label.insertAdjacentElement('afterend', badgeEl);
        }
        updateSlotPreview(block.dataset.day);
    } else {
        block.classList.remove('is-checked');
        config.classList.add('d-none');
        const b = block.querySelector('.day-active-badge');
        if (b) b.remove();
    }
}

function selectDuration(dayKey, dur, color, chipEl) {
    // Update hidden input
    document.getElementById(`dur_${dayKey}`).value = dur;
    // Update chip styles
    document.querySelectorAll(`#chips_${dayKey} .chip`).forEach(c => {
        c.classList.remove('active');
        c.style.removeProperty('--day-block-color');
    });
    chipEl.classList.add('active');
    chipEl.style.setProperty('--day-block-color', color);
    updateSlotPreview(dayKey);
}

function updateSlotPreview(dayKey) {
    const startEl = document.getElementById(`start_${dayKey}`);
    const endEl   = document.getElementById(`end_${dayKey}`);
    const durEl   = document.getElementById(`dur_${dayKey}`);
    const preview = document.getElementById(`slot_preview_${dayKey}`);
    if (!startEl || !endEl || !durEl || !preview) return;

    const start = startEl.value, end = endEl.value, dur = parseInt(durEl.value) || 30;
    if (!start || !end) { preview.textContent = '—'; return; }

    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    const totalMins = (eh*60 + em) - (sh*60 + sm);

    if (totalMins <= 0) { preview.textContent = '—'; return; }
    const slots = Math.floor(totalMins / dur);
    preview.textContent = slots > 0 ? slots : '—';
}

// Live slot preview on time change
document.querySelectorAll('[id^="start_"], [id^="end_"]').forEach(el => {
    const dayKey = el.id.replace(/^(start|end)_/, '');
    el.addEventListener('change', () => updateSlotPreview(dayKey));
});

// Initialize previews on load
document.querySelectorAll('.day-block.is-checked').forEach(block => {
    updateSlotPreview(block.dataset.day);
});

// Delete confirmation
function confirmDelete(event, dayName) {
    event.preventDefault();
    const form = event.target;
    if (confirm(`"${dayName}"-এর সময়সূচি মুছে ফেলতে চান?`)) {
        form.submit();
    }
    return false;
}

// Save button loading state
document.getElementById('scheduleForm').addEventListener('submit', function() {
    const btn = document.getElementById('saveBtn');
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>সংরক্ষণ হচ্ছে...';
    btn.disabled = true;
});
</script>
</body>
</html>