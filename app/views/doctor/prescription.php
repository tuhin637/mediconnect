<?php
// ============================================================
//  MediConnect BD — Doctor Prescription Writer
//  File : app/views/doctor/prescription.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId = (int)$_SESSION['user_id'];
$doctor = db_row("SELECT d.*, u.name AS doctor_name FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.user_id = ?", [$userId]);
if (!$doctor) redirect(APP_URL . '/auth/login.php');
$doctorId = (int)$doctor['id'];

$apptId = (int)($_GET['appt'] ?? 0);
if (!$apptId) redirect(APP_URL . '/app/views/doctor/patients.php');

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
    redirect(APP_URL . '/app/views/doctor/patients.php');
}

// Existing prescription for this appointment
$existing = db_row("SELECT * FROM prescriptions WHERE appointment_id = ?", [$apptId]);

// Previous prescriptions of this patient (history)
$history = db_rows(
    "SELECT p.*, a.appt_date FROM prescriptions p
     JOIN appointments a ON p.appointment_id = a.id
     WHERE p.patient_id = ? AND p.appointment_id != ?
     ORDER BY p.created_at DESC LIMIT 5",
    [$appt['patient_id'], $apptId]
);

$flash = get_flash();
$pageTitle = 'Prescription লিখুন';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
    <style>
        .medicine-row { background:#f8f9ff; border-radius:10px; padding:12px; margin-bottom:10px; }
        .medicine-row:hover { background:#f0f4ff; }
        @media print {
            .no-print { display:none!important; }
            body { background:white!important; }
            .card { box-shadow:none!important; border:1px solid #ddd!important; }
        }
    </style>
</head>
<body class="bg-light">

<?php include '../partials/navbar.php'; ?>

<div class="container py-4">

    <!-- Header -->
    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2 no-print">
        <div>
            <h5 class="fw-bold mb-0"><i class="fa-solid fa-file-prescription text-info me-2"></i>Prescription লিখুন</h5>
            <p class="text-muted small mb-0">Appointment #<?= $apptId ?></p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($existing): ?>
                <button onclick="window.print()" class="btn btn-outline-secondary rounded-pill">
                    <i class="fa-solid fa-print me-1"></i> Print
                </button>
                <a href="<?= APP_URL ?>/app/controllers/PrescriptionController.php?action=pdf&id=<?= $existing['id'] ?>"
                   class="btn btn-outline-info rounded-pill">
                    <i class="fa-solid fa-file-pdf me-1"></i> PDF
                </a>
            <?php endif; ?>
            <a href="<?= APP_URL ?>/app/views/doctor/patients.php" class="btn btn-outline-secondary rounded-pill">
                <i class="fa-solid fa-arrow-left me-1"></i> ফিরে যান
            </a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> alert-dismissible fade show rounded-4 no-print">
            <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'circle-xmark' : 'circle-check' ?> me-2"></i>
            <?= h($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Prescription Form -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">

                <!-- Prescription Header (Printable) -->
                <div class="card-body p-4 border-bottom">
                    <div class="d-flex align-items-start justify-content-between">
                        <div>
                            <h5 class="fw-bold text-primary mb-0"><?= APP_NAME ?></h5>
                            <div class="text-muted small">Digital Prescription System</div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold">Dr. <?= h($doctor['doctor_name']) ?></div>
                            <div class="text-muted small"><?= h($doctor['speciality']) ?></div>
                            <div class="text-muted small">BMDC Reg: <?= h($doctor['bmdc_reg']) ?></div>
                        </div>
                    </div>
                </div>

                <!-- Patient Info -->
                <div class="card-body px-4 pb-3 pt-3 bg-primary-subtle">
                    <div class="row g-2 small">
                        <div class="col-md-4">
                            <span class="text-muted">রোগী:</span>
                            <strong class="ms-1"><?= h($appt['patient_name']) ?></strong>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted">ফোন:</span>
                            <strong class="ms-1"><?= h($appt['patient_phone'] ?? '—') ?></strong>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted">তারিখ:</span>
                            <strong class="ms-1"><?= bangla_date($appt['appt_date']) ?></strong>
                        </div>
                    </div>
                </div>

                <!-- Prescription Form / View -->
                <div class="card-body p-4">
                    <form action="<?= APP_URL ?>/app/controllers/PrescriptionController.php" method="POST" id="prescForm">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="<?= $existing ? 'update' : 'create' ?>">
                        <input type="hidden" name="appointment_id" value="<?= $apptId ?>">
                        <input type="hidden" name="patient_id" value="<?= $appt['patient_id'] ?>">
                        <?php if ($existing): ?>
                            <input type="hidden" name="prescription_id" value="<?= $existing['id'] ?>">
                        <?php endif; ?>

                        <!-- Diagnosis -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">
                                <i class="fa-solid fa-stethoscope text-primary me-1"></i> রোগ নির্ণয় (Diagnosis)
                            </label>
                            <textarea class="form-control rounded-3" name="diagnosis" rows="3"
                                      placeholder="রোগীর রোগ নির্ণয় লিখুন..." required><?= h($existing['diagnosis'] ?? '') ?></textarea>
                        </div>

                        <!-- Medicines -->
                        <div class="mb-4">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <label class="form-label fw-bold mb-0">
                                    <i class="fa-solid fa-pills text-info me-1"></i> ওষুধ
                                </label>
                                <button type="button" class="btn btn-outline-primary btn-sm rounded-pill no-print"
                                        onclick="addMedicine()">
                                    <i class="fa-solid fa-plus me-1"></i> ওষুধ যোগ করুন
                                </button>
                            </div>

                            <div id="medicineContainer">
                                <?php
                                $medicines = [];
                                if ($existing && $existing['medicines']) {
                                    $medicines = json_decode($existing['medicines'], true) ?: [];
                                }
                                if (empty($medicines)) $medicines = [['name'=>'','dose'=>'','duration'=>'','instruction'=>'']];
                                foreach ($medicines as $idx => $med):
                                ?>
                                <div class="medicine-row" id="med_<?= $idx ?>">
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-medium mb-1">ওষুধের নাম</label>
                                            <input type="text" class="form-control form-control-sm rounded-3"
                                                   name="medicines[<?= $idx ?>][name]"
                                                   placeholder="e.g., Napa 500mg"
                                                   value="<?= h($med['name'] ?? '') ?>" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small fw-medium mb-1">ডোজ</label>
                                            <input type="text" class="form-control form-control-sm rounded-3"
                                                   name="medicines[<?= $idx ?>][dose]"
                                                   placeholder="e.g., ১+০+১"
                                                   value="<?= h($med['dose'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small fw-medium mb-1">মেয়াদ</label>
                                            <input type="text" class="form-control form-control-sm rounded-3"
                                                   name="medicines[<?= $idx ?>][duration]"
                                                   placeholder="e.g., ৫ দিন"
                                                   value="<?= h($med['duration'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-2 d-flex align-items-end no-print">
                                            <button type="button" class="btn btn-outline-danger btn-sm rounded-3 w-100"
                                                    onclick="removeMedicine(<?= $idx ?>)">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label small fw-medium mb-1">নির্দেশনা</label>
                                            <input type="text" class="form-control form-control-sm rounded-3"
                                                   name="medicines[<?= $idx ?>][instruction]"
                                                   placeholder="e.g., খাবারের পরে খাবেন"
                                                   value="<?= h($med['instruction'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Advice -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">
                                <i class="fa-solid fa-comment-medical text-success me-1"></i> পরামর্শ / Advice
                            </label>
                            <textarea class="form-control rounded-3" name="advice" rows="3"
                                      placeholder="রোগীর জন্য পরামর্শ..."><?= h($existing['advice'] ?? '') ?></textarea>
                        </div>

                        <!-- Follow-up -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">
                                <i class="fa-solid fa-calendar-check text-warning me-1"></i> পরবর্তী দেখার তারিখ
                            </label>
                            <input type="date" class="form-control rounded-3" name="follow_up_date"
                                   value="<?= h($existing['follow_up_date'] ?? '') ?>">
                        </div>

                        <!-- Doctor signature line -->
                        <div class="border-top pt-3 mt-4">
                            <div class="text-end">
                                <div class="text-muted small">স্বাক্ষর</div>
                                <div class="fw-bold">Dr. <?= h($doctor['doctor_name']) ?></div>
                                <div class="text-muted small"><?= h($doctor['speciality']) ?></div>
                            </div>
                        </div>

                        <div class="d-grid mt-3 no-print">
                            <button type="submit" class="btn btn-primary btn-lg rounded-pill fw-medium">
                                <i class="fa-solid fa-save me-2"></i>
                                <?= $existing ? 'Prescription আপডেট করুন' : 'Prescription সংরক্ষণ করুন' ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Sidebar: Patient History -->
        <div class="col-lg-4 no-print">

            <!-- Patient Info Card -->
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-body p-4 text-center">
                    <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                         class="rounded-circle mb-2 border border-2 border-primary-subtle"
                         width="72" height="72" style="object-fit:cover;"
                         onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                    <h6 class="fw-bold mb-0"><?= h($appt['patient_name']) ?></h6>
                    <p class="text-muted small"><?= h($appt['patient_email']) ?></p>
                    <p class="text-muted small"><?= h($appt['patient_phone'] ?? '') ?></p>

                    <?php if ($appt['complaint']): ?>
                        <div class="bg-warning-subtle rounded-3 p-2 mt-2 text-start">
                            <div class="small fw-medium text-warning-emphasis">সমস্যা:</div>
                            <div class="small"><?= h($appt['complaint']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Previous Prescriptions -->
            <?php if (!empty($history)): ?>
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent border-0 pt-3 px-4">
                    <h6 class="fw-bold mb-0">
                        <i class="fa-solid fa-history text-info me-2"></i>আগের Prescription
                    </h6>
                </div>
                <div class="card-body px-4 pb-4 pt-2">
                    <div class="d-flex flex-column gap-2">
                    <?php foreach ($history as $h_presc): ?>
                        <a href="<?= APP_URL ?>/app/controllers/PrescriptionController.php?action=view&id=<?= $h_presc['id'] ?>"
                           class="d-flex align-items-center gap-2 p-2 rounded-3 border text-decoration-none hover-bg" target="_blank">
                            <div class="rounded-3 p-2 bg-info-subtle flex-shrink-0">
                                <i class="fa-solid fa-file-medical text-info small"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="small fw-medium text-dark text-truncate"><?= h($h_presc['diagnosis']) ?></div>
                                <div class="text-muted" style="font-size:.72rem;">
                                    <?= date('d M Y', strtotime($h_presc['appt_date'])) ?>
                                </div>
                            </div>
                            <i class="fa-solid fa-external-link text-muted ms-auto small flex-shrink-0"></i>
                        </a>
                    <?php endforeach; ?>
                    </div>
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
    const html = `
        <div class="medicine-row" id="med_${idx}">
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label small fw-medium mb-1">ওষুধের নাম</label>
                    <input type="text" class="form-control form-control-sm rounded-3"
                           name="medicines[${idx}][name]" placeholder="e.g., Napa 500mg" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-medium mb-1">ডোজ</label>
                    <input type="text" class="form-control form-control-sm rounded-3"
                           name="medicines[${idx}][dose]" placeholder="e.g., ১+০+১">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-medium mb-1">মেয়াদ</label>
                    <input type="text" class="form-control form-control-sm rounded-3"
                           name="medicines[${idx}][duration]" placeholder="e.g., ৫ দিন">
                </div>
                <div class="col-md-2 d-flex align-items-end no-print">
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-3 w-100"
                            onclick="removeMedicine(${idx})">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-medium mb-1">নির্দেশনা</label>
                    <input type="text" class="form-control form-control-sm rounded-3"
                           name="medicines[${idx}][instruction]" placeholder="e.g., খাবারের পরে খাবেন">
                </div>
            </div>
        </div>`;
    container.insertAdjacentHTML('beforeend', html);
}

function removeMedicine(idx) {
    const el = document.getElementById('med_' + idx);
    if (el && document.querySelectorAll('.medicine-row').length > 1) {
        el.remove();
    } else {
        alert('অন্তত একটি ওষুধ থাকতে হবে।');
    }
}
</script>
</body>
</html>