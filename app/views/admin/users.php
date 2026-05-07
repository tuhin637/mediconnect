<?php
// ============================================================
//  MediConnect BD — Admin User Management (Redesigned v2)
//  File : app/views/admin/users.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_ADMIN);

$tab      = in_array($_GET['tab'] ?? '', ['patients','doctors']) ? $_GET['tab'] : 'patients';
$search   = trim($_GET['q'] ?? '');
$verified = $_GET['verified'] ?? '';
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 15;
$offset   = ($page - 1) * $perPage;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);
    $did    = (int)($_POST['doctor_id'] ?? 0);

    if ($action === 'toggle_ban' && $uid) {
        $current = (int) db_value("SELECT is_active FROM users WHERE id = ?", [$uid]);
        db_run("UPDATE users SET is_active = ? WHERE id = ?", [$current ? 0 : 1, $uid]);
        set_flash('success', $current ? 'User সক্রিয় করা হয়েছে।' : 'User নিষিদ্ধ করা হয়েছে।');
    }
    if ($action === 'verify_doctor' && $did) {
        db_run("UPDATE doctors SET is_verified = 1 WHERE id = ?", [$did]);
        $docUserId = db_value("SELECT user_id FROM doctors WHERE id = ?", [$did]);
        if ($docUserId) {
            db_run(
                "INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'system')",
                [$docUserId, 'Profile Verified!', 'আপনার ডাক্তার profile সফলভাবে যাচাই হয়েছে। আপনি এখন appointment নিতে পারবেন।']
            );
        }
        set_flash('success', 'ডাক্তার যাচাই সম্পন্ন হয়েছে।');
    }
    if ($action === 'reject_doctor' && $did) {
        $docUserId = db_value("SELECT user_id FROM doctors WHERE id = ?", [$did]);
        db_run("DELETE FROM doctors WHERE id = ?", [$did]);
        if ($docUserId) db_run("DELETE FROM users WHERE id = ?", [$docUserId]);
        set_flash('success', 'ডাক্তারের আবেদন বাতিল করা হয়েছে।');
    }

    header('Location: ' . $_SERVER['PHP_SELF'] . "?tab=$tab");
    exit;
}

if ($tab === 'patients') {
    $where  = "WHERE role = 'patient'";
    $params = [];
    if ($search) { $where .= " AND (name LIKE ? OR email LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
    $total = (int) db_value("SELECT COUNT(*) FROM users $where", $params);
    $users = db_rows("SELECT * FROM users $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset", $params);
} else {
    $join   = "JOIN users u ON d.user_id = u.id";
    $where  = "WHERE 1=1";
    $params = [];
    if ($search)   { $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR d.bmdc_reg_number LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
    if ($verified !== '') { $where .= " AND d.is_verified = ?"; $params[] = (int)$verified; }
    $total = (int) db_value("SELECT COUNT(*) FROM doctors d $join $where", $params);
    $users = db_rows(
        "SELECT d.*, d.bmdc_reg_number AS bmdc_reg, d.consultation_fee AS fee, u.name, u.email, u.phone, u.created_at, u.id AS user_id,
                COALESCE((SELECT SUM(amount) FROM payments WHERE doctor_id = d.id AND status='paid'),0) AS total_earned
         FROM doctors d $join $where ORDER BY u.created_at DESC LIMIT $perPage OFFSET $offset",
        $params
    );
}

$totalPages  = ceil($total / $perPage);
// get_flash() returns HTML string in this project; store raw session data for custom UI
$flash = null;
if (!empty($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
}
$pendingCnt  = (int) db_value("SELECT COUNT(*) FROM doctors WHERE is_verified = 0");
$totalPat    = (int) db_value("SELECT COUNT(*) FROM users WHERE role = 'patient'");
$totalDoc    = (int) db_value("SELECT COUNT(*) FROM doctors WHERE is_verified = 1");
$bannedCount = (int) db_value("SELECT COUNT(*) FROM users WHERE is_active = 0");
$pageTitle   = 'ব্যবহারকারী ব্যবস্থাপনা';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Sora:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
<style>
:root {
  --ink:#0b1120; --ink-2:#2d3a52; --muted:#64748b; --muted-l:#94a3b8;
  --blue:#1a56db; --blue-d:#1341a3; --blue-xs:#eef3ff; --blue-s:#dbeafe;
  --teal:#0891b2; --teal-s:#cffafe;
  --green:#059669; --green-s:#d1fae5;
  --rose:#e11d48; --rose-s:#ffe4e6;
  --amber:#d97706; --amber-s:#fef3c7;
  --bg:#f0f4fa; --surf:#ffffff; --border:#e2e8f0; --border-l:#f1f5f9;
  --r:16px; --r-lg:24px;
  --sh:0 2px 12px rgba(15,23,42,.07);
  --sh-md:0 6px 28px rgba(15,23,42,.10);
  --tr:all .22s cubic-bezier(.4,0,.2,1);
  --font-bn:'Hind Siliguri',sans-serif;
  --font-en:'Sora',sans-serif;
}
*,*::before,*::after{box-sizing:border-box;}
body{font-family:var(--font-bn);background:var(--bg);color:var(--ink);}

/* Wrapper */
.um-wrap{max-width:1280px;margin:0 auto;padding:28px 20px 60px;}

/* Hero */
.um-hero{
  background:linear-gradient(135deg,#1a56db 0%,#0891b2 100%);
  border-radius:var(--r-lg);padding:32px 36px;
  display:flex;align-items:center;justify-content:space-between;
  gap:20px;flex-wrap:wrap;margin-bottom:28px;
  position:relative;overflow:hidden;box-shadow:var(--sh-md);
  animation:fadeUp .4s ease;
}
.um-hero::before{
  content:'';position:absolute;inset:0;
  background:radial-gradient(ellipse at top right,rgba(255,255,255,.12) 0%,transparent 60%);
  pointer-events:none;
}
.um-hero-icon{
  width:54px;height:54px;background:rgba(255,255,255,.15);
  border-radius:16px;display:flex;align-items:center;justify-content:center;
  backdrop-filter:blur(8px);border:1.5px solid rgba(255,255,255,.2);
  margin-right:16px;flex-shrink:0;
}
.um-hero-icon i{color:#fff;font-size:1.4rem;}
.um-hero-title{font-family:var(--font-bn);font-size:1.65rem;font-weight:700;color:#fff;margin:0 0 4px;line-height:1.2;}
.um-hero-sub{color:rgba(255,255,255,.75);font-size:.9rem;font-weight:400;}
.btn-back{
  background:rgba(255,255,255,.15);backdrop-filter:blur(8px);
  border:1.5px solid rgba(255,255,255,.3);color:#fff;border-radius:50px;
  padding:10px 22px;font-size:.875rem;font-weight:600;font-family:var(--font-bn);
  display:inline-flex;align-items:center;gap:8px;transition:var(--tr);
  text-decoration:none;white-space:nowrap;
}
.btn-back:hover{background:rgba(255,255,255,.25);color:#fff;transform:translateX(-3px);}

/* Stat Cards */
.um-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:28px;}
@media(max-width:768px){.um-stats{grid-template-columns:repeat(2,1fr);}}
@media(max-width:480px){.um-stats{grid-template-columns:1fr 1fr;gap:12px;}}
.stat-card{
  background:var(--surf);border-radius:var(--r);padding:20px 22px;
  box-shadow:var(--sh);border:1.5px solid var(--border-l);
  display:flex;align-items:center;gap:16px;transition:var(--tr);
  animation:fadeUp .4s ease both;
}
.stat-card:hover{transform:translateY(-3px);box-shadow:var(--sh-md);}
.stat-card:nth-child(1){animation-delay:.05s}
.stat-card:nth-child(2){animation-delay:.10s}
.stat-card:nth-child(3){animation-delay:.15s}
.stat-card:nth-child(4){animation-delay:.20s}
.stat-icon{width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.15rem;flex-shrink:0;}
.stat-icon.blue{background:var(--blue-xs);color:var(--blue);}
.stat-icon.teal{background:var(--teal-s);color:var(--teal);}
.stat-icon.amber{background:var(--amber-s);color:var(--amber);}
.stat-icon.rose{background:var(--rose-s);color:var(--rose);}
.stat-num{font-family:var(--font-en);font-size:1.6rem;font-weight:800;color:var(--ink);line-height:1;margin-bottom:3px;}
.stat-label{font-size:.78rem;color:var(--muted);font-family:var(--font-bn);font-weight:500;}

/* Flash */
.um-alert{
  border-radius:var(--r);padding:14px 20px;margin-bottom:20px;
  display:flex;align-items:center;gap:12px;font-size:.9rem;
  font-family:var(--font-bn);font-weight:500;animation:slideDown .3s ease;border:none;
}
.um-alert.success{background:var(--green-s);color:#065f46;}
.um-alert.error{background:var(--rose-s);color:#9f1239;}

/* Tabs */
.um-tabs{display:flex;gap:8px;margin-bottom:24px;flex-wrap:wrap;}
.tab-pill{
  display:inline-flex;align-items:center;gap:8px;padding:11px 24px;border-radius:50px;
  font-size:.9rem;font-family:var(--font-bn);font-weight:600;text-decoration:none;
  transition:var(--tr);border:2px solid transparent;
}
.tab-pill.inactive{background:var(--surf);color:var(--muted);border-color:var(--border);box-shadow:var(--sh);}
.tab-pill.inactive:hover{background:var(--blue-xs);color:var(--blue);border-color:var(--blue-s);}
.tab-pill.active{background:linear-gradient(135deg,var(--blue),var(--teal));color:#fff;box-shadow:0 6px 20px rgba(26,86,219,.3);}
.tab-pill i{font-size:.85rem;}
.badge-tab{
  font-size:.7rem;padding:2px 8px;border-radius:50px;
  font-family:var(--font-en);font-weight:700;
}
.tab-pill.active .badge-tab{background:rgba(255,255,255,.25);color:#fff;}
.tab-pill.inactive .badge-tab{background:var(--rose-s);color:var(--rose);}

/* Filter Card */
.filter-card{
  background:var(--surf);border-radius:var(--r);padding:20px 24px;
  box-shadow:var(--sh);border:1.5px solid var(--border-l);margin-bottom:24px;
}
.filter-label{font-family:var(--font-bn);font-size:.8rem;font-weight:600;color:var(--muted);margin-bottom:6px;display:block;}
.input-wrap{position:relative;}
.input-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--muted-l);font-size:.85rem;pointer-events:none;}
.input-fancy{
  border:1.5px solid var(--border);border-radius:12px;
  padding:10px 16px 10px 44px;font-family:var(--font-bn);font-size:.9rem;
  color:var(--ink);background:var(--bg);width:100%;transition:var(--tr);outline:none;
}
.input-fancy:focus{border-color:var(--blue);background:#fff;box-shadow:0 0 0 4px rgba(26,86,219,.1);}
.input-fancy::placeholder{color:var(--muted-l);}
.select-fancy{
  border:1.5px solid var(--border);border-radius:12px;padding:10px 16px;
  font-family:var(--font-bn);font-size:.9rem;color:var(--ink);background:var(--bg);
  width:100%;transition:var(--tr);outline:none;appearance:none;
  background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='%2394a3b8'%3E%3Cpath fill-rule='evenodd' d='M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z' clip-rule='evenodd'/%3E%3C/svg%3E");
  background-repeat:no-repeat;background-position:right 12px center;background-size:18px;
}
.select-fancy:focus{border-color:var(--blue);background-color:#fff;box-shadow:0 0 0 4px rgba(26,86,219,.1);}
.btn-filter{
  background:linear-gradient(135deg,var(--blue),var(--teal));color:#fff;border:none;
  border-radius:12px;padding:10px 24px;font-family:var(--font-bn);font-size:.9rem;
  font-weight:600;cursor:pointer;transition:var(--tr);
  display:inline-flex;align-items:center;gap:8px;width:100%;justify-content:center;
  box-shadow:0 4px 12px rgba(26,86,219,.25);
}
.btn-filter:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(26,86,219,.35);}
.btn-reset{
  background:var(--surf);color:var(--muted);border:1.5px solid var(--border);border-radius:12px;
  padding:10px 24px;font-family:var(--font-bn);font-size:.9rem;font-weight:600;cursor:pointer;
  transition:var(--tr);display:inline-flex;align-items:center;gap:8px;
  width:100%;justify-content:center;text-decoration:none;
}
.btn-reset:hover{background:var(--bg);color:var(--ink);}

/* Table Card */
.table-card{background:var(--surf);border-radius:var(--r);box-shadow:var(--sh);border:1.5px solid var(--border-l);overflow:hidden;}
.table-card-header{
  padding:20px 24px 16px;border-bottom:1.5px solid var(--border-l);
  display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
}
.table-card-title{font-family:var(--font-bn);font-size:1rem;font-weight:700;color:var(--ink);display:flex;align-items:center;gap:10px;}
.table-card-title .dot{width:8px;height:8px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--teal));}
.count-pill{background:var(--blue-xs);color:var(--blue);font-family:var(--font-en);font-size:.75rem;font-weight:700;padding:4px 12px;border-radius:50px;}

/* Table */
.um-table{width:100%;border-collapse:collapse;}
.um-table thead tr{background:var(--bg);}
.um-table th{
  font-family:var(--font-bn);font-size:.78rem;font-weight:700;color:var(--muted);
  text-transform:uppercase;letter-spacing:.6px;padding:12px 20px;
  border-bottom:1.5px solid var(--border);white-space:nowrap;
}
.um-table td{padding:14px 20px;border-bottom:1px solid var(--border-l);vertical-align:middle;}
.um-table tbody tr{transition:var(--tr);animation:rowIn .3s ease both;}
.um-table tbody tr:hover{background:var(--blue-xs);}
.um-table tbody tr:last-child td{border-bottom:none;}

/* User cell */
.user-cell{display:flex;align-items:center;gap:12px;}
.user-avatar{width:42px;height:42px;border-radius:14px;object-fit:cover;flex-shrink:0;border:2px solid var(--border);box-shadow:var(--sh);}
.user-initials{
  width:42px;height:42px;border-radius:14px;
  background:linear-gradient(135deg,var(--blue),var(--teal));
  display:flex;align-items:center;justify-content:center;
  color:#fff;font-family:var(--font-en);font-size:.9rem;font-weight:700;flex-shrink:0;
}
.user-name{font-family:var(--font-bn);font-weight:600;font-size:.9rem;color:var(--ink);line-height:1.2;}
.user-email{font-family:var(--font-en);font-size:.75rem;color:var(--muted);margin-top:2px;}
.user-phone{font-family:var(--font-en);font-size:.85rem;color:var(--ink-2);}
.user-date{font-family:var(--font-en);font-size:.82rem;color:var(--muted);}

/* Badges */
.badge-bn{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:50px;font-family:var(--font-bn);font-size:.78rem;font-weight:600;}
.badge-bn.active{background:var(--green-s);color:#065f46;}
.badge-bn.banned{background:var(--rose-s);color:#9f1239;}
.badge-bn.verified{background:var(--teal-s);color:#155e75;}
.badge-bn.pending{background:var(--amber-s);color:#92400e;}
.badge-bn i{font-size:.72rem;}

/* Action Buttons */
.btn-ban{
  display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:50px;
  font-size:.82rem;font-family:var(--font-bn);font-weight:600;cursor:pointer;
  transition:var(--tr);border:1.5px solid;background:transparent;white-space:nowrap;
}
.btn-ban.danger{color:var(--rose);border-color:#fecdd3;background:var(--rose-s);}
.btn-ban.danger:hover{background:var(--rose);color:#fff;border-color:var(--rose);box-shadow:0 4px 12px rgba(225,29,72,.3);}
.btn-ban.success{color:var(--green);border-color:#a7f3d0;background:var(--green-s);}
.btn-ban.success:hover{background:var(--green);color:#fff;border-color:var(--green);box-shadow:0 4px 12px rgba(5,150,105,.3);}
.btn-verify{
  display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:50px;
  font-size:.82rem;font-family:var(--font-bn);font-weight:600;cursor:pointer;
  transition:var(--tr);border:none;white-space:nowrap;
}
.btn-verify.approve{background:linear-gradient(135deg,var(--teal),var(--green));color:#fff;box-shadow:0 4px 12px rgba(8,145,178,.25);}
.btn-verify.approve:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(8,145,178,.35);}
.btn-verify.reject{background:linear-gradient(135deg,#f97316,var(--rose));color:#fff;box-shadow:0 4px 12px rgba(249,115,22,.25);}
.btn-verify.reject:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(249,115,22,.35);}

.spec-name{font-family:var(--font-bn);font-size:.88rem;font-weight:600;color:var(--ink);}
.spec-bmdc{font-family:var(--font-en);font-size:.74rem;color:var(--muted);margin-top:2px;}
.fee-text{font-family:var(--font-en);font-weight:700;font-size:.9rem;color:var(--ink);}
.earn-text{font-family:var(--font-en);font-weight:700;font-size:.9rem;color:var(--green);}

/* Empty state */
.empty-state{text-align:center;padding:64px 24px;color:var(--muted);}
.empty-icon{width:80px;height:80px;background:var(--bg);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:1.8rem;color:var(--muted-l);}
.empty-title{font-family:var(--font-bn);font-size:1.05rem;font-weight:700;color:var(--ink-2);margin-bottom:6px;}
.empty-sub{font-family:var(--font-bn);font-size:.85rem;color:var(--muted);}

/* Pagination */
.um-pagination{
  padding:20px 24px;display:flex;align-items:center;justify-content:space-between;
  gap:12px;border-top:1.5px solid var(--border-l);flex-wrap:wrap;
}
.page-info{font-family:var(--font-bn);font-size:.83rem;color:var(--muted);}
.page-btns{display:flex;gap:6px;flex-wrap:wrap;}
.page-btn{
  width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;
  font-family:var(--font-en);font-size:.85rem;font-weight:600;text-decoration:none;
  border:1.5px solid var(--border);background:var(--surf);color:var(--muted);transition:var(--tr);
}
.page-btn:hover{background:var(--blue-xs);border-color:var(--blue-s);color:var(--blue);}
.page-btn.active{background:linear-gradient(135deg,var(--blue),var(--teal));border-color:transparent;color:#fff;box-shadow:0 4px 12px rgba(26,86,219,.3);}

/* Mobile cards */
@media(max-width:640px){
  .um-hero{padding:24px 20px;}
  .um-hero-title{font-size:1.3rem;}
  .um-wrap{padding:20px 16px 60px;}
  .um-table{display:none;}
  .mobile-cards{display:block;}
}
@media(min-width:641px){.mobile-cards{display:none;}}
.m-card{
  background:var(--surf);border-radius:var(--r);border:1.5px solid var(--border-l);
  padding:16px;margin:0 16px 12px;animation:rowIn .3s ease both;transition:var(--tr);
}
.m-card:hover{border-color:var(--blue-s);box-shadow:var(--sh);}
.m-card-top{display:flex;align-items:center;gap:12px;margin-bottom:12px;}
.m-card-row{display:flex;justify-content:space-between;padding:6px 0;border-top:1px solid var(--border-l);font-size:.82rem;}
.m-card-key{color:var(--muted);font-family:var(--font-bn);font-weight:600;}
.m-card-val{color:var(--ink);font-family:var(--font-en);font-weight:500;}
.m-card-val.bn{font-family:var(--font-bn);}
.m-card-actions{margin-top:12px;display:flex;gap:8px;}

.table-responsive-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
@keyframes slideDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
@keyframes rowIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
</style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<div class="um-wrap">

  <!-- Hero -->
  <div class="um-hero">
    <div class="d-flex align-items-center">
      <div class="um-hero-icon me-3"><i class="fa-solid fa-users-gear"></i></div>
      <div>
        <h1 class="um-hero-title">ব্যবহারকারী ব্যবস্থাপনা</h1>
        <p class="um-hero-sub">সকল রোগী ও ডাক্তারদের পরিচালনা করুন</p>
      </div>
    </div>
    <a href="<?= APP_URL ?>/app/views/admin/dashboard.php" class="btn-back">
      <i class="fa-solid fa-arrow-left"></i> ড্যাশবোর্ড
    </a>
  </div>

  <!-- Flash -->
  <?php if ($flash): ?>
    <div class="um-alert <?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
      <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'circle-xmark' : 'circle-check' ?>"></i>
      <?= h($flash['message']) ?>
      <button onclick="this.parentElement.remove()" style="margin-left:auto;background:none;border:none;font-size:1rem;cursor:pointer;opacity:.6;"><i class="fa-solid fa-xmark"></i></button>
    </div>
  <?php endif; ?>

  <!-- Stat Cards -->
  <div class="um-stats">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="fa-solid fa-user"></i></div>
      <div><div class="stat-num"><?= number_format($totalPat) ?></div><div class="stat-label">মোট রোগী</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon teal"><i class="fa-solid fa-user-doctor"></i></div>
      <div><div class="stat-num"><?= number_format($totalDoc) ?></div><div class="stat-label">যাচাইকৃত ডাক্তার</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon amber"><i class="fa-solid fa-clock"></i></div>
      <div><div class="stat-num"><?= number_format($pendingCnt) ?></div><div class="stat-label">অপেক্ষমাণ আবেদন</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon rose"><i class="fa-solid fa-ban"></i></div>
      <div><div class="stat-num"><?= number_format($bannedCount) ?></div><div class="stat-label">নিষিদ্ধ ব্যবহারকারী</div></div>
    </div>
  </div>

  <!-- Tabs -->
  <div class="um-tabs">
    <a href="?tab=patients" class="tab-pill <?= $tab === 'patients' ? 'active' : 'inactive' ?>">
      <i class="fa-solid fa-user"></i> রোগী
      <span class="badge-tab"><?= number_format($totalPat) ?></span>
    </a>
    <a href="?tab=doctors" class="tab-pill <?= $tab === 'doctors' ? 'active' : 'inactive' ?>">
      <i class="fa-solid fa-user-doctor"></i> ডাক্তার
      <?php if ($pendingCnt > 0): ?><span class="badge-tab"><?= $pendingCnt ?> pending</span><?php endif; ?>
    </a>
  </div>

  <!-- Filters -->
  <div class="filter-card">
    <form method="GET">
      <input type="hidden" name="tab" value="<?= $tab ?>">
      <div class="row g-3 align-items-end">
        <div class="col-12 col-md-<?= $tab === 'doctors' ? '5' : '7' ?>">
          <label class="filter-label"><i class="fa-solid fa-magnifying-glass me-1"></i> অনুসন্ধান</label>
          <div class="input-wrap">
            <i class="input-icon fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" class="input-fancy"
                   placeholder="নাম বা ইমেইল দিয়ে খুঁজুন..." value="<?= h($search) ?>">
          </div>
        </div>
        <?php if ($tab === 'doctors'): ?>
        <div class="col-12 col-md-3">
          <label class="filter-label"><i class="fa-solid fa-filter me-1"></i> স্ট্যাটাস</label>
          <select name="verified" class="select-fancy">
            <option value="">সব ডাক্তার</option>
            <option value="1" <?= $verified === '1' ? 'selected' : '' ?>>✓ যাচাইকৃত</option>
            <option value="0" <?= $verified === '0' ? 'selected' : '' ?>>⏳ অযাচাইকৃত</option>
          </select>
        </div>
        <?php endif; ?>
        <div class="col-6 col-md-2">
          <button type="submit" class="btn-filter"><i class="fa-solid fa-filter"></i> ফিল্টার</button>
        </div>
        <div class="col-6 col-md-2">
          <a href="?tab=<?= $tab ?>" class="btn-reset"><i class="fa-solid fa-rotate-left"></i> রিসেট</a>
        </div>
      </div>
    </form>
  </div>

  <!-- Table Card -->
  <div class="table-card">
    <div class="table-card-header">
      <div class="table-card-title">
        <span class="dot"></span>
        <?= $tab === 'patients' ? 'রোগীর তালিকা' : 'ডাক্তারের তালিকা' ?>
      </div>
      <span class="count-pill"><?= number_format($total) ?> জন</span>
    </div>

    <?php if (empty($users)): ?>
      <div class="empty-state">
        <div class="empty-icon"><i class="fa-solid fa-users-slash"></i></div>
        <div class="empty-title">কোনো <?= $tab === 'patients' ? 'রোগী' : 'ডাক্তার' ?> পাওয়া যায়নি</div>
        <div class="empty-sub">অনুসন্ধানের শর্ত পরিবর্তন করে আবার চেষ্টা করুন</div>
      </div>

    <?php elseif ($tab === 'patients'): ?>

      <!-- Desktop: Patients -->
      <div class="table-responsive-wrap">
        <table class="um-table">
          <thead>
            <tr>
              <th style="padding-left:24px;">ব্যবহারকারী</th>
              <th>ফোন নম্বর</th>
              <th>যোগদানের তারিখ</th>
              <th>অবস্থা</th>
              <th style="text-align:right;padding-right:24px;">কার্যক্রম</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($users as $i => $u): ?>
            <tr style="animation-delay:<?= $i*.04 ?>s">
              <td style="padding-left:24px;">
                <div class="user-cell">
                  <?php if (!empty($u['avatar'])): ?>
                    <img src="<?= AVATAR_URL ?>/<?= h($u['avatar']) ?>" class="user-avatar"
                         onerror="this.style.display='none';this.nextSibling.style.display='flex'">
                    <div class="user-initials" style="display:none"><?= mb_strtoupper(mb_substr($u['name'],0,1)) ?></div>
                  <?php else: ?>
                    <div class="user-initials"><?= mb_strtoupper(mb_substr($u['name'],0,1)) ?></div>
                  <?php endif; ?>
                  <div>
                    <div class="user-name"><?= h($u['name']) ?></div>
                    <div class="user-email"><?= h($u['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><span class="user-phone"><?= h($u['phone'] ?? '—') ?></span></td>
              <td><span class="user-date"><?= date('d M Y', strtotime($u['created_at'])) ?></span></td>
              <td>
                <?php if (!($u['is_active'] ?? 1)): ?>
                  <span class="badge-bn banned"><i class="fa-solid fa-ban"></i> নিষিদ্ধ</span>
                <?php else: ?>
                  <span class="badge-bn active"><i class="fa-solid fa-circle-check"></i> সক্রিয়</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;padding-right:24px;">
                <form method="POST" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="action" value="toggle_ban">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <button type="submit"
                          class="btn-ban <?= !($u['is_active'] ?? 1) ? 'success' : 'danger' ?>"
                          onclick="return confirm('নিশ্চিত করুন?')">
                    <i class="fa-solid fa-<?= !($u['is_active'] ?? 1) ? 'user-check' : 'ban' ?>"></i>
                    <?= !($u['is_active'] ?? 1) ? 'সক্রিয় করুন' : 'নিষিদ্ধ করুন' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Mobile: Patients -->
      <div class="mobile-cards" style="padding-top:12px">
        <?php foreach ($users as $i => $u): ?>
        <div class="m-card" style="animation-delay:<?= $i*.05 ?>s">
          <div class="m-card-top">
            <?php if (!empty($u['avatar'])): ?>
              <img src="<?= AVATAR_URL ?>/<?= h($u['avatar']) ?>" class="user-avatar">
            <?php else: ?>
              <div class="user-initials"><?= mb_strtoupper(mb_substr($u['name'],0,1)) ?></div>
            <?php endif; ?>
            <div>
              <div class="user-name"><?= h($u['name']) ?></div>
              <div class="user-email"><?= h($u['email']) ?></div>
            </div>
            <div class="ms-auto">
              <?php if (!($u['is_active'] ?? 1)): ?>
                <span class="badge-bn banned"><i class="fa-solid fa-ban"></i> নিষিদ্ধ</span>
              <?php else: ?>
                <span class="badge-bn active"><i class="fa-solid fa-circle-check"></i> সক্রিয়</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="m-card-row"><span class="m-card-key">ফোন</span><span class="m-card-val"><?= h($u['phone'] ?? '—') ?></span></div>
          <div class="m-card-row"><span class="m-card-key">যোগদান</span><span class="m-card-val"><?= date('d M Y', strtotime($u['created_at'])) ?></span></div>
          <div class="m-card-actions">
            <form method="POST" style="flex:1">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <input type="hidden" name="action" value="toggle_ban">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <button type="submit" class="btn-ban <?= !($u['is_active'] ?? 1) ? 'success' : 'danger' ?>"
                      onclick="return confirm('নিশ্চিত করুন?')" style="width:100%;justify-content:center;">
                <i class="fa-solid fa-<?= !($u['is_active'] ?? 1) ? 'user-check' : 'ban' ?>"></i>
                <?= !($u['is_active'] ?? 1) ? 'সক্রিয় করুন' : 'নিষিদ্ধ করুন' ?>
              </button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

    <?php else: // doctors ?>

      <!-- Desktop: Doctors -->
      <div class="table-responsive-wrap">
        <table class="um-table">
          <thead>
            <tr>
              <th style="padding-left:24px;">ডাক্তার</th>
              <th>বিশেষত্ব / BMDC</th>
              <th>পরামর্শ ফি</th>
              <th>মোট আয়</th>
              <th>যাচাই অবস্থা</th>
              <th style="text-align:right;padding-right:24px;">কার্যক্রম</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($users as $i => $doc): ?>
            <tr style="animation-delay:<?= $i*.04 ?>s">
              <td style="padding-left:24px;">
                <div class="user-cell">
                  <div class="user-initials" style="background:linear-gradient(135deg,#0891b2,#059669)">
                    <?= mb_strtoupper(mb_substr($doc['name'],0,1)) ?>
                  </div>
                  <div>
                    <div class="user-name">ডা. <?= h($doc['name']) ?></div>
                    <div class="user-email"><?= h($doc['email']) ?></div>
                  </div>
                </div>
              </td>
              <td>
                <div class="spec-name"><?= h($doc['speciality']) ?></div>
                <div class="spec-bmdc"><?= h($doc['bmdc_reg']) ?></div>
              </td>
              <td><span class="fee-text">৳<?= number_format($doc['fee']) ?></span></td>
              <td><span class="earn-text">৳<?= number_format($doc['total_earned']) ?></span></td>
              <td>
                <?php if ($doc['is_verified']): ?>
                  <span class="badge-bn verified"><i class="fa-solid fa-circle-check"></i> যাচাইকৃত</span>
                <?php else: ?>
                  <span class="badge-bn pending"><i class="fa-solid fa-clock"></i> অপেক্ষমাণ</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;padding-right:24px;">
                <?php if (!$doc['is_verified']): ?>
                  <div style="display:flex;gap:8px;justify-content:flex-end">
                    <form method="POST" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                      <input type="hidden" name="action" value="verify_doctor">
                      <input type="hidden" name="doctor_id" value="<?= $doc['id'] ?>">
                      <button type="submit" class="btn-verify approve" onclick="return confirm('এই ডাক্তারকে verify করবেন?')">
                        <i class="fa-solid fa-check"></i> অনুমোদন
                      </button>
                    </form>
                    <form method="POST" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                      <input type="hidden" name="action" value="reject_doctor">
                      <input type="hidden" name="doctor_id" value="<?= $doc['id'] ?>">
                      <button type="submit" class="btn-verify reject" onclick="return confirm('আবেদন বাতিল করবেন?')">
                        <i class="fa-solid fa-xmark"></i> প্রত্যাখ্যান
                      </button>
                    </form>
                  </div>
                <?php else: ?>
                  <span style="color:var(--muted-l);font-size:.85rem;">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Mobile: Doctors -->
      <div class="mobile-cards" style="padding-top:12px">
        <?php foreach ($users as $i => $doc): ?>
        <div class="m-card" style="animation-delay:<?= $i*.05 ?>s">
          <div class="m-card-top">
            <div class="user-initials" style="background:linear-gradient(135deg,#0891b2,#059669)">
              <?= mb_strtoupper(mb_substr($doc['name'],0,1)) ?>
            </div>
            <div>
              <div class="user-name">ডা. <?= h($doc['name']) ?></div>
              <div class="user-email"><?= h($doc['email']) ?></div>
            </div>
            <div class="ms-auto">
              <?php if ($doc['is_verified']): ?>
                <span class="badge-bn verified"><i class="fa-solid fa-circle-check"></i> যাচাইকৃত</span>
              <?php else: ?>
                <span class="badge-bn pending"><i class="fa-solid fa-clock"></i> অপেক্ষমাণ</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="m-card-row"><span class="m-card-key">বিশেষত্ব</span><span class="m-card-val bn"><?= h($doc['speciality']) ?></span></div>
          <div class="m-card-row"><span class="m-card-key">BMDC</span><span class="m-card-val"><?= h($doc['bmdc_reg']) ?></span></div>
          <div class="m-card-row"><span class="m-card-key">পরামর্শ ফি</span><span class="m-card-val">৳<?= number_format($doc['fee']) ?></span></div>
          <div class="m-card-row"><span class="m-card-key">মোট আয়</span><span class="m-card-val" style="color:var(--green)">৳<?= number_format($doc['total_earned']) ?></span></div>
          <?php if (!$doc['is_verified']): ?>
          <div class="m-card-actions">
            <form method="POST" style="flex:1">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <input type="hidden" name="action" value="verify_doctor">
              <input type="hidden" name="doctor_id" value="<?= $doc['id'] ?>">
              <button type="submit" class="btn-verify approve" style="width:100%;justify-content:center;" onclick="return confirm('Verify করবেন?')">
                <i class="fa-solid fa-check"></i> অনুমোদন
              </button>
            </form>
            <form method="POST" style="flex:1">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <input type="hidden" name="action" value="reject_doctor">
              <input type="hidden" name="doctor_id" value="<?= $doc['id'] ?>">
              <button type="submit" class="btn-verify reject" style="width:100%;justify-content:center;" onclick="return confirm('বাতিল করবেন?')">
                <i class="fa-solid fa-xmark"></i> প্রত্যাখ্যান
              </button>
            </form>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>

    <?php endif; ?>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
      <div class="um-pagination">
        <span class="page-info"><?= (($page-1)*$perPage)+1 ?>–<?= min($page*$perPage,$total) ?> / মোট <?= $total ?> জন</span>
        <div class="page-btns">
          <?php if ($page > 1): ?>
            <a class="page-btn" href="?<?= http_build_query(array_merge($_GET,['page'=>$page-1])) ?>">
              <i class="fa-solid fa-chevron-left" style="font-size:.7rem"></i>
            </a>
          <?php endif; ?>
          <?php for($i=max(1,$page-2);$i<=min($totalPages,$page+2);$i++): ?>
            <a class="page-btn <?= $i===$page?'active':'' ?>" href="?<?= http_build_query(array_merge($_GET,['page'=>$i])) ?>"><?= $i ?></a>
          <?php endfor; ?>
          <?php if ($page < $totalPages): ?>
            <a class="page-btn" href="?<?= http_build_query(array_merge($_GET,['page'=>$page+1])) ?>">
              <i class="fa-solid fa-chevron-right" style="font-size:.7rem"></i>
            </a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div><!-- /.table-card -->

</div><!-- /.um-wrap -->

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.um-alert').forEach(el => {
  setTimeout(() => {
    el.style.transition = 'all .4s ease';
    el.style.opacity = '0';
    el.style.transform = 'translateY(-8px)';
    setTimeout(() => el.remove(), 400);
  }, 4000);
});
const sq = document.querySelector('input[name="q"]');
if (sq) { let t; sq.addEventListener('input', ()=>{ clearTimeout(t); t=setTimeout(()=>sq.closest('form').submit(),600); }); }
</script>
</body>
</html>