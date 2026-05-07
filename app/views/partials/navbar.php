<?php
// ============================================================
//  MediConnect BD — Navbar Partial
//  File : app/views/partials/navbar.php
//  Include: require_once '../config/constants.php' আগে করতে হবে
// ============================================================

// Unread notification count
$unreadNotif = 0;
if (is_logged_in()) {
    $unreadNotif = (int) db_value(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
        [$_SESSION['user_id']]
    );
}

// Dashboard URL role অনুযায়ী
$dashUrl = '/app/views/' . ($_SESSION['user_role'] ?? 'patient') . '/dashboard.php';
?>
<nav class="navbar navbar-expand-lg bg-white shadow-sm sticky-top" style="z-index:1040;">
    <div class="container">

        <!-- Brand -->
        <a class="navbar-brand d-flex align-items-center gap-2 text-decoration-none" href="<?= APP_URL ?>/public/index.php">
            <img src="<?= ASSET_URL ?>/img/logo-icon.svg"
                 alt="MediConnect BD Logo"
                 width="38" height="38"
                 style="border-radius:10px;flex-shrink:0;"
                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
            <div class="brand-icon d-flex align-items-center justify-content-center rounded-3"
                 style="width:38px;height:38px;background:linear-gradient(135deg,#0d6efd,#0a58ca);display:none!important;">
                <i class="fa-solid fa-stethoscope text-white" style="font-size:.9rem;"></i>
            </div>
            <span class="fw-bold text-primary fs-5" style="font-family:'Hind Siliguri','Poppins',sans-serif;letter-spacing:-0.3px;"><?= APP_NAME ?></span>
        </a>

        <!-- Toggler -->
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarMain">

            <!-- Center Links -->
            <ul class="navbar-nav mx-auto gap-1">
                <?php if (is_logged_in() && ($_SESSION['user_role'] ?? '') === 'admin'): ?>
                    <?php
                    $self = $_SERVER['PHP_SELF'] ?? '';
                    function navActive(string $needle): string {
                        global $self;
                        return str_contains($self, $needle) ? 'active fw-medium bg-primary-subtle text-primary' : 'text-secondary';
                    }
                    ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= navActive('admin/dashboard') ?>"
                           href="<?= APP_URL ?>/app/views/admin/dashboard.php">
                            <i class="fa-solid fa-gauge me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= navActive('admin/users') ?>"
                           href="<?= APP_URL ?>/app/views/admin/users.php">
                            <i class="fa-solid fa-users me-1"></i> Users
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= navActive('admin/reports') ?>"
                           href="<?= APP_URL ?>/app/views/admin/reports.php">
                            <i class="fa-solid fa-chart-bar me-1"></i> Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= navActive('admin/settings') ?>"
                           href="<?= APP_URL ?>/app/views/admin/settings.php">
                            <i class="fa-solid fa-gear me-1"></i> Settings
                        </a>
                    </li>
                <?php elseif (is_logged_in() && ($_SESSION['user_role'] ?? '') === 'doctor'): ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= str_contains($_SERVER['PHP_SELF']??'', 'doctor/dashboard') ? 'active fw-medium bg-primary-subtle text-primary' : 'text-secondary' ?>"
                           href="<?= APP_URL ?>/app/views/doctor/dashboard.php">
                            <i class="fa-solid fa-gauge me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= str_contains($_SERVER['PHP_SELF']??'', 'schedule') ? 'active fw-medium bg-primary-subtle text-primary' : 'text-secondary' ?>"
                           href="<?= APP_URL ?>/app/views/doctor/schedule.php">
                            <i class="fa-solid fa-calendar-days me-1"></i> Schedule
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill <?= str_contains($_SERVER['PHP_SELF']??'', 'doctors') ? 'active fw-medium bg-primary-subtle text-primary' : 'text-secondary' ?>"
                           href="<?= APP_URL ?>/public/doctors.php">
                            <i class="fa-solid fa-user-doctor me-1"></i> ডাক্তার খুঁজুন
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill text-secondary"
                           href="<?= APP_URL ?>/public/doctors.php#specialities">
                            <i class="fa-solid fa-list-ul me-1"></i> বিভাগসমূহ
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 rounded-pill text-secondary"
                           href="<?= APP_URL ?>/public/index.php#how-it-works">
                            <i class="fa-solid fa-circle-info me-1"></i> কিভাবে কাজ করে
                        </a>
                    </li>
                <?php endif; ?>
            </ul>

            <!-- Right Side -->
            <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">

                <?php if (is_logged_in()): ?>

                    <!-- Notification Bell -->
                    <div class="dropdown">
                        <button class="btn btn-light position-relative rounded-circle p-2"
                                data-bs-toggle="dropdown" aria-expanded="false" style="width:40px;height:40px;">
                            <i class="fa-solid fa-bell text-secondary"></i>
                            <?php if ($unreadNotif > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
                                      style="font-size:.6rem;">
                                    <?= $unreadNotif > 9 ? '9+' : $unreadNotif ?>
                                </span>
                            <?php endif; ?>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0 rounded-4"
                             style="width:320px;max-height:400px;overflow-y:auto;">
                            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                                <span class="fw-bold small">Notifications</span>
                                <?php if ($unreadNotif > 0): ?>
                                    <a href="<?= APP_URL ?>/api/notify.php?mark_read=1"
                                       class="text-primary small text-decoration-none">সব পড়া হয়েছে</a>
                                <?php endif; ?>
                            </div>
                            <?php
                            $notifs = db_rows(
                                "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8",
                                [$_SESSION['user_id']]
                            );
                            if (empty($notifs)): ?>
                                <div class="text-center text-muted py-4 small">
                                    <i class="fa-solid fa-bell-slash d-block fs-3 mb-2 opacity-25"></i>
                                    কোনো notification নেই
                                </div>
                            <?php else: ?>
                                <?php foreach ($notifs as $n): ?>
                                <?php
                                $notifHref = '#';
                                if (!empty($n['link'])) {
                                    $notifHref = APP_URL . '/api/notif-click.php?id=' . $n['id'] . '&goto=' . urlencode(APP_URL . $n['link']);
                                }
                                ?>
                                <a href="<?= $notifHref ?>"
                                   class="dropdown-item px-3 py-2 border-bottom <?= $n['is_read'] ? '' : 'bg-primary-subtle' ?>"
                                   style="white-space:normal;">
                                    <div class="d-flex gap-2">
                                        <div class="flex-shrink-0 mt-1">
                                            <?php
                                            $icons = [
                                                'appointment'  => 'fa-calendar-check text-primary',
                                                'payment'      => 'fa-money-bill text-success',
                                                'prescription' => 'fa-file-medical text-info',
                                                'system'       => 'fa-bell text-warning',
                                            ];
                                            $ic = $icons[$n['type']] ?? 'fa-bell text-secondary';
                                            ?>
                                            <i class="fa-solid <?= $ic ?> small"></i>
                                        </div>
                                        <div>
                                            <div class="fw-medium small"><?= h($n['title']) ?></div>
                                            <div class="text-muted" style="font-size:.75rem;">
                                                <?= h(mb_substr($n['message'], 0, 60)) ?>...
                                            </div>
                                            <div class="text-muted" style="font-size:.7rem;">
                                                <?= date('d M, h:i A', strtotime($n['created_at'])) ?>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- User Dropdown -->
                    <div class="dropdown">
                        <button class="btn d-flex align-items-center gap-2 rounded-pill border px-3 py-1"
                                data-bs-toggle="dropdown">
                            <img src="<?= AVATAR_URL ?>/<?= h($_SESSION['user_avatar'] ?? 'default-avatar.png') ?>"
                                 class="rounded-circle" width="28" height="28" style="object-fit:cover;"
                                 onerror="this.src='<?= DEFAULT_AVATAR ?>'">
                            <span class="small fw-medium d-none d-md-inline">
                                <?= h(explode(' ', $_SESSION['user_name'])[0]) ?>
                            </span>
                            <i class="fa-solid fa-chevron-down text-muted" style="font-size:.7rem;"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 py-2" style="min-width:200px;">
                            <li class="px-3 py-1 mb-1">
                                <div class="fw-bold small"><?= h($_SESSION['user_name']) ?></div>
                                <div class="text-muted" style="font-size:.75rem;">
                                    <?= h($_SESSION['user_email'] ?? '') ?>
                                </div>
                                <span class="badge bg-primary-subtle text-primary mt-1" style="font-size:.65rem;">
                                    <?= ucfirst($_SESSION['user_role']) ?>
                                </span>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item rounded-2 py-2" href="<?= APP_URL . $dashUrl ?>">
                                    <i class="fa-solid fa-gauge me-2 text-primary"></i> Dashboard
                                </a>
                            </li>
                            <?php if ($_SESSION['user_role'] === 'patient'): ?>
                            <li>
                                <a class="dropdown-item rounded-2 py-2"
                                   href="<?= APP_URL ?>/app/views/patient/profile.php">
                                    <i class="fa-solid fa-user me-2 text-secondary"></i> Profile
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item rounded-2 py-2"
                                   href="<?= APP_URL ?>/app/views/patient/history.php">
                                    <i class="fa-solid fa-file-medical me-2 text-info"></i> Medical History
                                </a>
                            </li>
                            <?php elseif ($_SESSION['user_role'] === 'doctor'): ?>
                            <li>
                                <a class="dropdown-item rounded-2 py-2"
                                   href="<?= APP_URL ?>/app/views/doctor/schedule.php">
                                    <i class="fa-solid fa-calendar me-2 text-success"></i> Schedule
                                </a>
                            </li>
                            <?php elseif ($_SESSION['user_role'] === 'admin'): ?>
                            <li>
                                <a class="dropdown-item rounded-2 py-2"
                                   href="<?= APP_URL ?>/app/views/admin/users.php">
                                    <i class="fa-solid fa-users me-2 text-primary"></i> Manage Users
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item rounded-2 py-2"
                                   href="<?= APP_URL ?>/app/views/admin/reports.php">
                                    <i class="fa-solid fa-chart-bar me-2 text-info"></i> Reports
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item rounded-2 py-2"
                                   href="<?= APP_URL ?>/app/views/admin/settings.php">
                                    <i class="fa-solid fa-gear me-2 text-secondary"></i> Settings
                                </a>
                            </li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item rounded-2 py-2 text-danger"
                                   href="<?= APP_URL ?>/auth/logout.php">
                                    <i class="fa-solid fa-right-from-bracket me-2"></i> Logout
                                </a>
                            </li>
                        </ul>
                    </div>

                <?php else: ?>
                    <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-outline-primary btn-sm px-4 rounded-pill">
                        Login
                    </a>
                    <a href="<?= APP_URL ?>/auth/register.php" class="btn btn-primary btn-sm px-4 rounded-pill">
                        Register
                    </a>
                <?php endif; ?>

            </div>
        </div>
    </div>
</nav>

<?php
// Mark notifications as read on visit
if (is_logged_in() && $unreadNotif > 0 && isset($_GET['mark_read'])) {
    db_run("UPDATE notifications SET is_read = 1 WHERE user_id = ?", [$_SESSION['user_id']]);
}
?>