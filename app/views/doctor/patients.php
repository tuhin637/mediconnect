<?php
// ============================================================
//  MediConnect BD — Doctor Patients List
//  File : app/views/doctor/patients.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_DOCTOR);

$userId = (int)$_SESSION['user_id'];
$doctor = db_row("SELECT d.* FROM doctors d WHERE d.user_id = ?", [$userId]);
if (!$doctor) redirect(APP_URL . '/auth/login.php');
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

if ($statusFilter) { $where .= " AND a.status = ?"; $params[] = $statusFilter; }
if ($dateFilter)   { $where .= " AND a.appt_date = ?"; $params[] = $dateFilter; }
if ($typeFilter)   { $where .= " AND a.appt_type = ?"; $params[] = $typeFilter; }
if ($search)       { $where .= " AND u.name LIKE ?"; $params[] = "%$search%"; }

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
    'pending'   => ['warning',  'অপেক্ষমান'],
    'confirmed' => ['success',  'নিশ্চিত'],
    'done'      => ['secondary','সম্পন্ন'],
    'cancelled' => ['danger',   'বাতিল'],
];

$pageTitle = 'রোগীর তালিকা';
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
</head>
<body class="bg-light">

<?php include '../partials/navbar.php'; ?>

<div class="container py-4">

    <!-- Header -->
    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
        <div>
            <h5 class="fw-bold mb-0"><i class="fa-solid fa-users text-primary me-2"></i>রোগীর তালিকা</h5>
            <p class="text-muted small mb-0">মোট <?= $total ?> টি Appointment</p>
        </div>
        <a href="<?= APP_URL ?>/app/views/doctor/dashboard.php" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Dashboard
        </a>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-medium mb-1">রোগীর নাম</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fa-solid fa-search"></i></span>
                        <input type="text" class="form-control rounded-end-3" name="q"
                               placeholder="খুঁজুন..." value="<?= h($search) ?>">
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-medium mb-1">Status</label>
                    <select class="form-select form-select-sm rounded-3" name="status">
                        <option value="">সব</option>
                        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>অপেক্ষমান</option>
                        <option value="confirmed" <?= $statusFilter === 'confirmed' ? 'selected' : '' ?>>নিশ্চিত</option>
                        <option value="done" <?= $statusFilter === 'done' ? 'selected' : '' ?>>সম্পন্ন</option>
                        <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>বাতিল</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-medium mb-1">ধরন</label>
                    <select class="form-select form-select-sm rounded-3" name="type">
                        <option value="">সব</option>
                        <option value="online" <?= $typeFilter === 'online' ? 'selected' : '' ?>>অনলাইন</option>
                        <option value="in-person" <?= $typeFilter === 'in-person' ? 'selected' : '' ?>>সরাসরি</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-medium mb-1">তারিখ</label>
                    <input type="date" class="form-control form-control-sm rounded-3" name="date"
                           value="<?= h($dateFilter) ?>">
                </div>
                <div class="col-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill flex-grow-1">
                        <i class="fa-solid fa-filter me-1"></i> ফিল্টার
                    </button>
                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-outline-secondary btn-sm rounded-pill">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Appointments Table -->
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-0">
            <?php if (empty($appointments)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="fa-solid fa-calendar-xmark fs-1 opacity-25 d-block mb-2"></i>
                    <p>কোনো appointment পাওয়া যায়নি।</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="px-4 py-3 border-0">রোগী</th>
                                <th class="py-3 border-0">তারিখ ও সময়</th>
                                <th class="py-3 border-0">ধরন</th>
                                <th class="py-3 border-0">Status</th>
                                <th class="py-3 border-0">Payment</th>
                                <th class="py-3 border-0 text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($appointments as $appt): ?>
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                                             class="rounded-circle flex-shrink-0"
                                             width="38" height="38" style="object-fit:cover;"
                                             onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                                        <div>
                                            <div class="fw-medium small"><?= h($appt['patient_name']) ?></div>
                                            <div class="text-muted" style="font-size:.72rem;"><?= h($appt['patient_phone'] ?? '') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3">
                                    <div class="small fw-medium"><?= bangla_date($appt['appt_date']) ?></div>
                                    <div class="text-muted" style="font-size:.72rem;">
                                        <?= date('h:i A', strtotime($appt['appt_time'])) ?>
                                    </div>
                                </td>
                                <td class="py-3">
                                    <?php if ($appt['appt_type'] === 'online'): ?>
                                        <span class="badge bg-primary-subtle text-primary">
                                            <i class="fa-solid fa-video me-1"></i> Online
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success">
                                            <i class="fa-solid fa-hospital-user me-1"></i> In-Person
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3">
                                    <?php [$cls, $label] = $statusMap[$appt['status']] ?? ['secondary', $appt['status']]; ?>
                                    <span class="badge bg-<?= $cls ?>-subtle text-<?= $cls ?>"><?= $label ?></span>
                                </td>
                                <td class="py-3">
                                    <?php if ($appt['pay_amount']): ?>
                                        <div class="small fw-medium text-success">৳<?= number_format($appt['pay_amount']) ?></div>
                                        <div class="text-muted" style="font-size:.7rem;"><?= strtoupper($appt['payment_method'] ?? '') ?></div>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 pe-4 text-end">
                                    <div class="d-flex gap-1 justify-content-end">
                                        <?php if (in_array($appt['status'], ['confirmed','done'])): ?>
                                            <a href="<?= APP_URL ?>/app/views/doctor/prescription.php?appt=<?= $appt['id'] ?>"
                                               class="btn btn-info btn-sm rounded-pill px-2 text-white" title="Prescription">
                                                <i class="fa-solid fa-file-medical"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($appt['status'] === 'confirmed' && $appt['appt_type'] === 'online'): ?>
                                            <a href="<?= APP_URL ?>/public/video-call.php?appt=<?= $appt['id'] ?>"
                                               class="btn btn-primary btn-sm rounded-pill px-2" title="Video Call">
                                                <i class="fa-solid fa-video"></i>
                                            </a>
                                        <?php endif; ?>
                                        <button class="btn btn-outline-secondary btn-sm rounded-pill px-2"
                                                data-bs-toggle="modal"
                                                data-bs-target="#detailModal<?= $appt['id'] ?>"
                                                title="বিস্তারিত">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Detail Modal -->
                            <div class="modal fade" id="detailModal<?= $appt['id'] ?>" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content rounded-4 border-0 shadow">
                                        <div class="modal-header border-0 pb-0">
                                            <h6 class="modal-title fw-bold">Appointment বিস্তারিত</h6>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body px-4 pb-4">
                                            <div class="d-flex align-items-center gap-3 mb-3 p-3 bg-light rounded-3">
                                                <img src="<?= AVATAR_URL ?>/<?= h($appt['patient_avatar'] ?? 'default-avatar.png') ?>"
                                                     class="rounded-circle" width="52" height="52" style="object-fit:cover;"
                                                     onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                                                <div>
                                                    <div class="fw-bold"><?= h($appt['patient_name']) ?></div>
                                                    <div class="text-muted small"><?= h($appt['patient_email']) ?></div>
                                                    <div class="text-muted small"><?= h($appt['patient_phone'] ?? '') ?></div>
                                                </div>
                                            </div>
                                            <table class="table table-sm small">
                                                <tr><th>তারিখ</th><td><?= bangla_date($appt['appt_date']) ?></td></tr>
                                                <tr><th>সময়</th><td><?= date('h:i A', strtotime($appt['appt_time'])) ?></td></tr>
                                                <tr><th>ধরন</th><td><?= $appt['appt_type'] === 'online' ? 'অনলাইন' : 'সরাসরি' ?></td></tr>
                                                <tr><th>সমস্যা</th><td><?= h($appt['complaint'] ?? '—') ?></td></tr>
                                                <tr><th>Status</th><td><?= $label ?></td></tr>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="d-flex justify-content-center py-3">
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                        <a class="page-link rounded-pill mx-1"
                                           href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                            <?= $i ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>