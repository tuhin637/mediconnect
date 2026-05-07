<?php
// ============================================================
//  MediConnect BD — Patient Booking View
//  File : app/views/patient/booking.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_PATIENT);

$patientId = (int)$_SESSION['user_id'];
$doctorId  = (int)($_GET['doctor'] ?? 0);

if (!$doctorId) {
    redirect(APP_URL . '/public/doctors.php');
}

// Doctor info
$doctor = db_row(
    "SELECT d.*, u.name, u.email, u.phone, u.avatar
     FROM doctors d
     JOIN users u ON d.user_id = u.id
     WHERE d.id = ? AND d.is_verified = 1",
    [$doctorId]
);

if (!$doctor) {
    set_flash('error', 'ডাক্তার পাওয়া যায়নি।');
    redirect(APP_URL . '/public/doctors.php');
}

// Doctor schedules
$schedules = db_rows(
    "SELECT * FROM doctor_schedules WHERE doctor_id = ? ORDER BY FIELD(day_of_week,'Sat','Sun','Mon','Tue','Wed','Thu','Fri')",
    [$doctorId]
);

$dayMap = [
    'Sat' => 'শনিবার', 'Sun' => 'রবিবার', 'Mon' => 'সোমবার',
    'Tue' => 'মঙ্গলবার', 'Wed' => 'বুধবার', 'Thu' => 'বৃহস্পতিবার', 'Fri' => 'শুক্রবার'
];

// Success/error flash
$flash = get_flash();
$pageTitle = 'Appointment Booking';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
</head>
<body class="bg-light">

<?php include '../partials/navbar.php'; ?>

<div class="container py-4">

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>/public/index.php">হোম</a></li>
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>/public/doctors.php">ডাক্তার</a></li>
            <li class="breadcrumb-item active">Booking</li>
        </ol>
    </nav>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> alert-dismissible fade show rounded-4" role="alert">
            <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'circle-xmark' : 'circle-check' ?> me-2"></i>
            <?= h($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Doctor Card -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 sticky-top" style="top:80px;">
                <div class="card-body p-4">

                    <!-- Doctor Info -->
                    <div class="text-center mb-4">
                        <img src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>"
                             class="rounded-circle mb-3 border border-3 border-primary-subtle"
                             width="90" height="90" style="object-fit:cover;"
                             onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                        <h5 class="fw-bold mb-1">Dr. <?= h($doctor['name']) ?></h5>
                        <p class="text-primary small mb-1"><?= h($doctor['speciality']) ?></p>
                        <p class="text-muted small mb-2">
                            <i class="fa-solid fa-briefcase me-1"></i>
                            <?= $doctor['experience_years'] ?> বছরের অভিজ্ঞতা
                        </p>
                        <div class="d-flex justify-content-center gap-1 mb-3">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fa-solid fa-star <?= $i <= round($doctor['rating']) ? 'text-warning' : 'text-muted opacity-25' ?>" style="font-size:.8rem;"></i>
                            <?php endfor; ?>
                            <span class="text-muted small ms-1">(<?= number_format($doctor['rating'], 1) ?>)</span>
                        </div>
                    </div>

                    <!-- Fee -->
                    <div class="bg-primary-subtle rounded-3 p-3 mb-3 text-center">
                        <div class="text-muted small">Consultation Fee</div>
                        <div class="fw-bold fs-4 text-primary">৳<?= number_format($doctor['fee']) ?></div>
                    </div>

                    <!-- Schedule -->
                    <div class="mb-3">
                        <div class="fw-medium small text-muted mb-2">
                            <i class="fa-solid fa-clock me-1"></i> সাপ্তাহিক সময়সূচি
                        </div>
                        <?php if (empty($schedules)): ?>
                            <p class="text-muted small">কোনো সময়সূচি নেই।</p>
                        <?php else: ?>
                            <?php foreach ($schedules as $sch): ?>
                                <div class="d-flex justify-content-between align-items-center py-1 border-bottom small">
                                    <span class="fw-medium"><?= $dayMap[$sch['day_of_week']] ?? $sch['day_of_week'] ?></span>
                                    <span class="text-muted">
                                        <?= date('h:i A', strtotime($sch['start_time'])) ?> –
                                        <?= date('h:i A', strtotime($sch['end_time'])) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Contact -->
                    <div class="d-flex flex-column gap-1 small text-muted">
                        <div><i class="fa-solid fa-envelope me-2 text-primary"></i><?= h($doctor['email']) ?></div>
                        <div><i class="fa-solid fa-phone me-2 text-success"></i><?= h($doctor['phone'] ?? 'N/A') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Booking Form -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h5 class="fw-bold mb-0">
                        <i class="fa-solid fa-calendar-plus text-primary me-2"></i>
                        Appointment বুক করুন
                    </h5>
                    <p class="text-muted small mb-0">নিচের ফর্মটি পূরণ করুন</p>
                </div>
                <div class="card-body p-4">

                    <form action="<?= APP_URL ?>/api/book.php" method="POST" id="bookingForm">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="doctor_id" value="<?= $doctorId ?>">

                        <!-- Appointment Type -->
                        <div class="mb-4">
                            <label class="form-label fw-medium">Appointment ধরন <span class="text-danger">*</span></label>
                            <div class="row g-3">
                                <div class="col-6">
                                    <input type="radio" class="btn-check" name="appt_type" id="typeOnline" value="online" checked>
                                    <label class="btn btn-outline-primary w-100 rounded-3 py-3" for="typeOnline">
                                        <i class="fa-solid fa-video d-block fs-4 mb-1"></i>
                                        <span class="fw-medium">অনলাইন</span>
                                        <small class="d-block text-muted mt-1">Video Call</small>
                                    </label>
                                </div>
                                <div class="col-6">
                                    <input type="radio" class="btn-check" name="appt_type" id="typeInPerson" value="in-person">
                                    <label class="btn btn-outline-success w-100 rounded-3 py-3" for="typeInPerson">
                                        <i class="fa-solid fa-hospital-user d-block fs-4 mb-1"></i>
                                        <span class="fw-medium">সরাসরি</span>
                                        <small class="d-block text-muted mt-1">In-Person</small>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Date -->
                        <div class="mb-3">
                            <label for="apptDate" class="form-label fw-medium">তারিখ <span class="text-danger">*</span></label>
                            <input type="text" class="form-control rounded-3" id="apptDate" name="appt_date"
                                   placeholder="তারিখ বেছে নিন" required readonly>
                        </div>

                        <!-- Time Slot -->
                        <div class="mb-3">
                            <label class="form-label fw-medium">সময় <span class="text-danger">*</span></label>
                            <div id="timeSlotContainer" class="p-3 bg-light rounded-3 text-center text-muted small">
                                <i class="fa-solid fa-calendar me-1"></i> আগে তারিখ বেছে নিন
                            </div>
                            <input type="hidden" name="appt_time" id="apptTime" required>
                        </div>

                        <!-- Chief Complaint -->
                        <div class="mb-3">
                            <label for="complaint" class="form-label fw-medium">সমস্যার বিবরণ <span class="text-danger">*</span></label>
                            <textarea class="form-control rounded-3" id="complaint" name="complaint"
                                      rows="3" placeholder="আপনার সমস্যা সংক্ষেপে লিখুন..." required></textarea>
                        </div>

                        <!-- Payment Method -->
                        <div class="mb-4">
                            <label class="form-label fw-medium">Payment পদ্ধতি <span class="text-danger">*</span></label>
                            <div class="row g-2">
                                <?php
                                $payMethods = [
                                    'bkash'  => ['label' => 'bKash',  'icon' => 'fa-mobile-screen', 'color' => 'danger'],
                                    'nagad'  => ['label' => 'Nagad',  'icon' => 'fa-mobile-screen', 'color' => 'warning'],
                                    'card'   => ['label' => 'Card',   'icon' => 'fa-credit-card',   'color' => 'info'],
                                    'cash'   => ['label' => 'Cash',   'icon' => 'fa-money-bill',    'color' => 'success'],
                                ];
                                foreach ($payMethods as $val => $pm):
                                ?>
                                <div class="col-6 col-md-3">
                                    <input type="radio" class="btn-check" name="payment_method"
                                           id="pay_<?= $val ?>" value="<?= $val ?>" <?= $val === 'bkash' ? 'checked' : '' ?>>
                                    <label class="btn btn-outline-<?= $pm['color'] ?> w-100 rounded-3 py-2" for="pay_<?= $val ?>">
                                        <i class="fa-solid <?= $pm['icon'] ?> d-block mb-1"></i>
                                        <small class="fw-medium"><?= $pm['label'] ?></small>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Summary -->
                        <div class="bg-primary-subtle rounded-3 p-3 mb-4 small" id="bookingSummary">
                            <div class="fw-bold mb-2"><i class="fa-solid fa-receipt me-1"></i> Booking Summary</div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">ডাক্তার</span>
                                <span class="fw-medium">Dr. <?= h($doctor['name']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">তারিখ</span>
                                <span class="fw-medium" id="summaryDate">—</span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">সময়</span>
                                <span class="fw-medium" id="summaryTime">—</span>
                            </div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold">মোট ফি</span>
                                <span class="fw-bold text-primary">৳<?= number_format($doctor['fee']) ?></span>
                            </div>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg rounded-pill fw-medium" id="submitBtn">
                                <i class="fa-solid fa-calendar-check me-2"></i> Appointment নিশ্চিত করুন
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
const DOCTOR_ID  = <?= $doctorId ?>;
const SLOTS_URL  = '<?= APP_URL ?>/api/slots.php';

// Date picker
flatpickr('#apptDate', {
    minDate: 'today',
    maxDate: new Date().fp_incr(30),
    dateFormat: 'Y-m-d',
    locale: { firstDayOfWeek: 6 },
    onChange: function(selectedDates, dateStr) {
        document.getElementById('summaryDate').textContent = dateStr;
        loadSlots(dateStr);
        document.getElementById('apptTime').value = '';
        document.getElementById('summaryTime').textContent = '—';
    }
});

function loadSlots(date) {
    const container = document.getElementById('timeSlotContainer');
    container.innerHTML = '<div class="spinner-border spinner-border-sm text-primary"></div> লোড হচ্ছে...';

    fetch(`${SLOTS_URL}?doctor_id=${DOCTOR_ID}&date=${date}`)
        .then(r => r.json())
        .then(data => {
            if (!data.slots || data.slots.length === 0) {
                container.innerHTML = '<span class="text-danger"><i class="fa-solid fa-circle-xmark me-1"></i>এই দিনে কোনো স্লট নেই।</span>';
                return;
            }
            container.innerHTML = '<div class="d-flex flex-wrap gap-2">' +
                data.slots.map(slot =>
                    `<button type="button" class="btn btn-outline-primary btn-sm rounded-pill slot-btn ${slot.booked ? 'disabled opacity-50' : ''}"
                             data-time="${slot.time}" ${slot.booked ? 'disabled' : ''}>
                        <i class="fa-solid fa-clock me-1"></i>${slot.label}
                     </button>`
                ).join('') + '</div>';

            container.querySelectorAll('.slot-btn:not(:disabled)').forEach(btn => {
                btn.addEventListener('click', () => {
                    container.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('btn-primary', 'text-white'));
                    btn.classList.add('btn-primary', 'text-white');
                    btn.classList.remove('btn-outline-primary');
                    document.getElementById('apptTime').value = btn.dataset.time;
                    document.getElementById('summaryTime').textContent = btn.textContent.trim();
                });
            });
        })
        .catch(() => {
            container.innerHTML = '<span class="text-danger">স্লট লোড করতে সমস্যা হয়েছে।</span>';
        });
}

// Form submit
document.getElementById('bookingForm').addEventListener('submit', function(e) {
    if (!document.getElementById('apptTime').value) {
        e.preventDefault();
        alert('অনুগ্রহ করে একটি সময় বেছে নিন।');
    } else {
        document.getElementById('submitBtn').disabled = true;
        document.getElementById('submitBtn').innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>প্রক্রিয়া চলছে...';
    }
});
</script>
</body>
</html>