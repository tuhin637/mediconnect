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
if (!$doctor) redirect(APP_URL . '/auth/login.php');

$doctorId = (int)$doctor['id'];

// Handle POST: save schedule
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'save_schedule') {
        $days = $_POST['days'] ?? [];

        // Duplicate দিন বাদ দাও
        $days = array_unique($days);

        // Valid day keys
        $validDays = ['Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday'];

        // যেসব দিন form-এ চেক করা নেই সেগুলো delete করো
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

            // INSERT or UPDATE — duplicate error হবে না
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

$flash    = get_flash();   // returns HTML string or ''
$pageTitle = 'Schedule Management';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <!-- Preconnect to speed up CDN fetches -->
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Font Awesome deferred for non-critical icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"></noscript>
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
    <style>
        /* ── Schedule page specific ─────────────────────────── */
        .day-block { transition: box-shadow .15s; }
        .day-block:hover { box-shadow: 0 2px 8px rgba(0,0,0,.08); }
        .day-config { background: #fafbff; border-top: 1px solid #e9ecef; }
        .form-check-input:checked { background-color: #0d6efd; border-color: #0d6efd; }
        /* Prevent layout shift while FA loads */
        .fa-solid, .fa-brands { font-style: normal; }
    </style>
</head>
<body class="bg-light">

<?php include '../partials/navbar.php'; ?>

<div class="container py-4">

    <!-- Header -->
    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
        <div>
            <h5 class="fw-bold mb-0"><i class="fa-solid fa-calendar-alt text-primary me-2"></i>Schedule Management</h5>
            <p class="text-muted small mb-0">আপনার সাপ্তাহিক সময়সূচি নির্ধারণ করুন</p>
        </div>
        <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Dashboard
        </a>
    </div>

    <?php if ($flash): ?>
        <?= $flash ?>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Current Schedule -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h6 class="fw-bold mb-0">
                        <i class="fa-solid fa-clock text-success me-2"></i>বর্তমান সময়সূচি
                    </h6>
                </div>
                <div class="card-body px-4 pb-4 pt-2">
                    <?php if (empty($schedules)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fa-solid fa-calendar-xmark fs-1 opacity-25 d-block mb-2"></i>
                            <p class="small">কোনো সময়সূচি নেই।<br>নতুন সময়সূচি যোগ করুন।</p>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                        <?php foreach ($schedules as $sch): ?>
                            <div class="p-3 rounded-3 border d-flex align-items-start justify-content-between gap-2">
                                <div>
                                    <div class="fw-medium">
                                        <span class="badge bg-primary-subtle text-primary me-1">
                                            <?= $allDays[$sch['day_of_week']] ?? $sch['day_of_week'] ?>
                                        </span>
                                    </div>
                                    <div class="text-muted small mt-1">
                                        <i class="fa-solid fa-clock me-1"></i>
                                        <?= date('h:i A', strtotime($sch['start_time'])) ?> –
                                        <?= date('h:i A', strtotime($sch['end_time'])) ?>
                                    </div>
                                    <div class="text-muted small">
                                        <i class="fa-solid fa-hourglass-half me-1"></i>
                                        <?= $sch['slot_duration'] ?> মিনিট/স্লট &bull;
                                        <i class="fa-solid fa-users me-1"></i>
                                        সর্বোচ্চ <?= $sch['max_patients'] ?> জন
                                    </div>
                                </div>
                                <form method="POST" onsubmit="return confirm('এই সময়সূচি মুছে ফেলবেন?')">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_schedule">
                                    <input type="hidden" name="schedule_id" value="<?= $sch['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-circle p-1"
                                            style="width:30px;height:30px;font-size:.7rem;" title="মুছুন">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="card border-0 shadow-sm rounded-4 mt-4">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-chart-bar text-info me-2"></i>Slot Overview</h6>
                    <?php
                    $totalSlots = 0;
                    foreach ($schedules as $sch) {
                        $startMin = (int)date('H', strtotime($sch['start_time'])) * 60 + (int)date('i', strtotime($sch['start_time']));
                        $endMin   = (int)date('H', strtotime($sch['end_time'])) * 60 + (int)date('i', strtotime($sch['end_time']));
                        $totalSlots += floor(($endMin - $startMin) / $sch['slot_duration']);
                    }
                    ?>
                    <div class="row g-2 text-center">
                        <div class="col-6">
                            <div class="bg-primary-subtle rounded-3 p-3">
                                <div class="fw-bold text-primary fs-5"><?= count($schedules) ?></div>
                                <div class="text-muted" style="font-size:.72rem;">কার্যদিবস</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="bg-success-subtle rounded-3 p-3">
                                <div class="fw-bold text-success fs-5"><?= $totalSlots ?></div>
                                <div class="text-muted" style="font-size:.72rem;">সাপ্তাহিক স্লট</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add/Edit Schedule Form -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h6 class="fw-bold mb-0">
                        <i class="fa-solid fa-plus-circle text-primary me-2"></i>সময়সূচি নির্ধারণ করুন
                    </h6>
                    <p class="text-muted small mb-0">একসাথে একাধিক দিন সেট করুন</p>
                </div>
                <div class="card-body px-4 pb-4 pt-2">
                    <form method="POST" id="scheduleForm">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="save_schedule">

                        <?php foreach ($allDays as $dayKey => $dayLabel): ?>
                            <?php
                            $existing = null;
                            foreach ($schedules as $sch) {
                                if ($sch['day_of_week'] === $dayKey) { $existing = $sch; break; }
                            }
                            $isChecked = $existing !== null;
                            ?>
                            <div class="day-block border rounded-3 mb-3 overflow-hidden">
                                <div class="d-flex align-items-center p-3 bg-light">
                                    <div class="form-check mb-0 flex-grow-1">
                                        <input class="form-check-input day-toggle" type="checkbox"
                                               name="days[]" value="<?= $dayKey ?>"
                                               id="day_<?= $dayKey ?>"
                                               <?= $isChecked ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-medium" for="day_<?= $dayKey ?>">
                                            <?= $dayLabel ?>
                                            <?php if ($isChecked): ?>
                                                <span class="badge bg-success-subtle text-success ms-1" style="font-size:.65rem;">সক্রিয়</span>
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                </div>
                                <div class="day-config p-3 <?= $isChecked ? '' : 'd-none' ?>">
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="form-label small fw-medium mb-1">শুরুর সময়</label>
                                            <input type="time" class="form-control form-control-sm rounded-3"
                                                   name="start_<?= $dayKey ?>"
                                                   value="<?= $existing ? $existing['start_time'] : '09:00' ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-medium mb-1">শেষের সময়</label>
                                            <input type="time" class="form-control form-control-sm rounded-3"
                                                   name="end_<?= $dayKey ?>"
                                                   value="<?= $existing ? $existing['end_time'] : '17:00' ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-medium mb-1">স্লট সময় (মিনিট)</label>
                                            <select class="form-select form-select-sm rounded-3" name="duration_<?= $dayKey ?>">
                                                <?php foreach ([15,20,30,45,60] as $dur): ?>
                                                    <option value="<?= $dur ?>" <?= ($existing['slot_duration'] ?? 30) == $dur ? 'selected' : '' ?>>
                                                        <?= $dur ?> মিনিট
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-medium mb-1">সর্বোচ্চ রোগী</label>
                                            <input type="number" class="form-control form-control-sm rounded-3"
                                                   name="max_<?= $dayKey ?>" min="1" max="50"
                                                   value="<?= $existing['max_patients'] ?? 10 ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <div class="d-grid mt-3">
                            <button type="submit" class="btn btn-primary rounded-pill fw-medium">
                                <i class="fa-solid fa-save me-2"></i> সময়সূচি সংরক্ষণ করুন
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
// Toggle day config visibility
document.querySelectorAll('.day-toggle').forEach(cb => {
    cb.addEventListener('change', function () {
        const config = this.closest('.day-block').querySelector('.day-config');
        config.classList.toggle('d-none', !this.checked);
    });
});
</script>
</body>
</html>