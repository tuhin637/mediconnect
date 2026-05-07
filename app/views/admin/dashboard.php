<?php
// ============================================================
//  MediConnect BD — Admin Dashboard (Redesigned)
//  File : app/views/admin/dashboard.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_ADMIN);

$stats = [
    'users'        => (int) db_value("SELECT COUNT(*) FROM users WHERE role = 'patient'"),
    'doctors'      => (int) db_value("SELECT COUNT(*) FROM doctors WHERE is_verified = 1"),
    'pending_docs' => (int) db_value("SELECT COUNT(*) FROM doctors WHERE is_verified = 0"),
    'appointments' => (int) db_value("SELECT COUNT(*) FROM appointments"),
    'today_appts'  => (int) db_value("SELECT COUNT(*) FROM appointments WHERE appt_date = CURDATE()"),
    'revenue'      => (float) db_value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'"),
    'this_month'   => (float) db_value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND MONTH(paid_at)=MONTH(NOW()) AND YEAR(paid_at)=YEAR(NOW())"),
];

$pendingDoctors = db_rows(
    "SELECT d.*, u.name, u.email, u.phone, u.created_at AS reg_date
     FROM doctors d JOIN users u ON d.user_id = u.id
     WHERE d.is_verified = 0
     ORDER BY u.created_at DESC LIMIT 5"
);

$recentAppts = db_rows(
    "SELECT a.*, pu.name AS patient_name, du.name AS doctor_name, d.speciality
     FROM appointments a
     JOIN users pu ON a.patient_id = pu.id
     JOIN doctors d ON a.doctor_id = d.id
     JOIN users du ON d.user_id = du.id
     ORDER BY a.created_at DESC LIMIT 8"
);

$revenueData = db_rows(
    "SELECT DATE(paid_at) AS d, SUM(amount) AS total
     FROM payments WHERE status='paid' AND paid_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     GROUP BY DATE(paid_at) ORDER BY d ASC"
);

$newUsers = (int) db_value("SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
$pageTitle = 'Admin Dashboard';
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?> — <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a56db;--blue-d:#1341a3;--blue-s:#e8f0fe;
  --green:#059669;--green-s:#d1fae5;
  --amber:#d97706;--amber-s:#fef3c7;
  --violet:#7c3aed;--violet-s:#ede9fe;
  --rose:#e11d48;--rose-s:#ffe4e6;
  --bg:#f0f4f8;--surf:#fff;--border:#e2e8f0;
  --text:#0f172a;--muted:#64748b;--muted-l:#94a3b8;
  --nav-h:68px;
  --font:'Hind Siliguri','Plus Jakarta Sans',sans-serif;
  --font-en:'Plus Jakarta Sans',sans-serif;
  --r:14px;--rl:20px;
  --sh:0 2px 12px rgba(15,23,42,.07);
  --sh-md:0 4px 24px rgba(15,23,42,.10);
  --tr:all .2s ease;
}
body{font-family:var(--font);background:var(--bg);color:var(--text);min-height:100vh;}

/* ── NAVBAR ── */
.mc-nav{height:var(--nav-h);background:var(--surf);border-bottom:1.5px solid var(--border);
  display:flex;align-items:center;padding:0 28px;gap:20px;
  position:sticky;top:0;z-index:1000;box-shadow:0 1px 8px rgba(15,23,42,.06);}
.mc-brand{display:flex;align-items:center;gap:10px;text-decoration:none;margin-right:8px;}
.mc-brand-icon{width:40px;height:40px;background:linear-gradient(135deg,var(--blue),#4f8ef7);
  border-radius:12px;display:flex;align-items:center;justify-content:center;
  box-shadow:0 4px 12px rgba(26,86,219,.3);flex-shrink:0;}
.mc-brand-icon i{color:#fff;font-size:1rem;}
.mc-brand-text{font-family:var(--font-en);font-weight:800;font-size:1.15rem;
  color:var(--blue);letter-spacing:-.4px;}
.mc-links{display:flex;align-items:center;gap:4px;list-style:none;flex:1;}
.mc-links a{display:flex;align-items:center;gap:7px;padding:8px 16px;border-radius:50px;
  font-size:.875rem;font-weight:500;color:var(--muted);text-decoration:none;
  transition:var(--tr);white-space:nowrap;font-family:var(--font-en);}
.mc-links a:hover{background:var(--bg);color:var(--blue);}
.mc-links a.active{background:var(--blue-s);color:var(--blue);font-weight:600;}
.mc-links a i{font-size:.82rem;}
.mc-right{display:flex;align-items:center;gap:10px;margin-left:auto;}
.notif-btn{position:relative;width:40px;height:40px;background:var(--bg);
  border:1.5px solid var(--border);border-radius:50%;display:flex;align-items:center;
  justify-content:center;color:var(--muted);font-size:1rem;cursor:pointer;
  transition:var(--tr);text-decoration:none;}
.notif-btn:hover{background:var(--blue-s);border-color:var(--blue);color:var(--blue);}
.notif-dot{position:absolute;top:6px;right:6px;width:9px;height:9px;
  background:var(--rose);border-radius:50%;border:2px solid var(--surf);}
.user-chip{display:flex;align-items:center;gap:9px;padding:5px 14px 5px 5px;
  background:var(--bg);border:1.5px solid var(--border);border-radius:50px;
  cursor:pointer;transition:var(--tr);text-decoration:none;}
.user-chip:hover{border-color:var(--blue);background:var(--blue-s);}
.user-chip img{width:30px;height:30px;border-radius:50%;object-fit:cover;border:2px solid var(--border);}
.user-chip span{font-size:.85rem;font-weight:600;color:var(--text);font-family:var(--font-en);}
.user-chip i{font-size:.65rem;color:var(--muted);}

/* ── WRAPPER ── */
.pw{padding:28px 32px;max-width:1400px;margin:0 auto;}

/* ── PAGE HEADER ── */
.ph{display:flex;align-items:flex-end;justify-content:space-between;
  flex-wrap:wrap;gap:16px;margin-bottom:28px;}
.ph h1{font-family:var(--font-en);font-size:1.7rem;font-weight:800;color:var(--text);
  letter-spacing:-.5px;margin-bottom:4px;display:flex;align-items:center;gap:10px;}
.ph h1 .ti{width:38px;height:38px;background:linear-gradient(135deg,var(--blue),#4f8ef7);
  border-radius:10px;display:inline-flex;align-items:center;justify-content:center;
  box-shadow:0 4px 12px rgba(26,86,219,.25);}
.ph h1 .ti i{color:#fff;font-size:.95rem;}
.ph p{font-size:.875rem;color:var(--muted);}
.ph p strong{color:var(--text);font-weight:600;}
.ha{display:flex;gap:10px;flex-wrap:wrap;}
.btn-ol{display:inline-flex;align-items:center;gap:7px;padding:9px 20px;
  border:1.5px solid var(--border);border-radius:50px;font-size:.85rem;font-weight:600;
  color:var(--text);background:var(--surf);text-decoration:none;transition:var(--tr);
  font-family:var(--font-en);}
.btn-ol:hover{border-color:var(--blue);color:var(--blue);background:var(--blue-s);}
.btn-pr{display:inline-flex;align-items:center;gap:7px;padding:9px 20px;
  border:none;border-radius:50px;font-size:.85rem;font-weight:600;color:#fff;
  background:linear-gradient(135deg,var(--blue),#4f8ef7);text-decoration:none;
  transition:var(--tr);font-family:var(--font-en);box-shadow:0 4px 12px rgba(26,86,219,.25);}
.btn-pr:hover{color:#fff;transform:translateY(-1px);box-shadow:0 6px 18px rgba(26,86,219,.35);}

/* ── STAT CARDS ── */
.sg{display:grid;grid-template-columns:repeat(4,1fr);gap:18px;margin-bottom:26px;}
.sc{background:var(--surf);border-radius:var(--rl);padding:22px 22px 18px;
  border:1.5px solid var(--border);box-shadow:var(--sh);position:relative;
  overflow:hidden;transition:var(--tr);}
.sc:hover{transform:translateY(-3px);box-shadow:var(--sh-md);}
.sc::after{content:'';position:absolute;bottom:0;left:0;right:0;height:3px;
  border-radius:0 0 var(--rl) var(--rl);}
.sc.b::after{background:linear-gradient(90deg,var(--blue),#60a5fa);}
.sc.g::after{background:linear-gradient(90deg,var(--green),#34d399);}
.sc.a::after{background:linear-gradient(90deg,var(--amber),#fbbf24);}
.sc.v::after{background:linear-gradient(90deg,var(--violet),#a78bfa);}
.st{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:16px;}
.si{width:48px;height:48px;border-radius:14px;display:flex;align-items:center;
  justify-content:center;font-size:1.2rem;flex-shrink:0;}
.sc.b .si{background:linear-gradient(135deg,var(--blue-s),#c7d7f8);color:var(--blue);}
.sc.g .si{background:linear-gradient(135deg,var(--green-s),#a7f3d0);color:var(--green);}
.sc.a .si{background:linear-gradient(135deg,var(--amber-s),#fde68a);color:var(--amber);}
.sc.v .si{background:linear-gradient(135deg,var(--violet-s),#ddd6fe);color:var(--violet);}
.strd{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;
  border-radius:20px;font-size:.72rem;font-weight:700;font-family:var(--font-en);}
.strd.up{background:var(--green-s);color:var(--green);}
.strd.neu{background:#f1f5f9;color:var(--muted);}
.strd.dn{background:var(--rose-s);color:var(--rose);}
.sv{font-family:var(--font-en);font-size:2rem;font-weight:800;color:var(--text);
  line-height:1;margin-bottom:5px;letter-spacing:-.5px;}
.sl{font-size:.875rem;color:var(--muted);font-weight:500;}
.ss{font-size:.78rem;color:var(--muted-l);margin-top:4px;}

/* ── MAIN GRID ── */
.mg{display:grid;grid-template-columns:1fr 1.6fr;gap:20px;margin-bottom:20px;}

/* ── CARDS ── */
.mcc{background:var(--surf);border-radius:var(--rl);border:1.5px solid var(--border);
  box-shadow:var(--sh);overflow:hidden;}
.mcch{display:flex;align-items:center;justify-content:space-between;
  padding:18px 22px;border-bottom:1px solid var(--border);}
.mcct{display:flex;align-items:center;gap:10px;font-family:var(--font-en);
  font-size:.95rem;font-weight:700;color:var(--text);}
.ci{width:32px;height:32px;border-radius:9px;display:flex;align-items:center;
  justify-content:center;font-size:.85rem;}
.ci.warn{background:var(--amber-s);color:var(--amber);}
.ci.succ{background:var(--green-s);color:var(--green);}
.ci.prim{background:var(--blue-s);color:var(--blue);}
.mcl{font-size:.82rem;color:var(--blue);font-weight:600;text-decoration:none;
  padding:5px 12px;border-radius:20px;transition:var(--tr);}
.mcl:hover{background:var(--blue-s);}
.mccb{padding:18px 22px;}
.pbd{display:inline-flex;align-items:center;justify-content:center;
  width:18px;height:18px;background:var(--rose);color:#fff;
  font-size:.65rem;font-weight:700;border-radius:50%;font-family:var(--font-en);}

/* ── EMPTY STATE ── */
.es{text-align:center;padding:32px 20px;}
.es .ei{width:60px;height:60px;background:var(--green-s);border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  margin:0 auto 14px;font-size:1.5rem;color:var(--green);}
.es p{font-size:.9rem;color:var(--muted);}

/* ── DOCTOR ITEMS ── */
.di{display:flex;align-items:center;gap:14px;padding:14px 0;
  border-bottom:1px solid #f1f5f9;transition:var(--tr);}
.di:last-child{border-bottom:none;padding-bottom:0;}
.di:first-child{padding-top:0;}
.da{width:44px;height:44px;border-radius:12px;
  background:linear-gradient(135deg,var(--amber-s),#fde68a);
  display:flex;align-items:center;justify-content:center;
  color:var(--amber);font-size:1.1rem;flex-shrink:0;border:1.5px solid #fde68a;}
.dinfo{flex:1;min-width:0;}
.dn{font-weight:700;font-size:.875rem;color:var(--text);margin-bottom:2px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-family:var(--font-en);}
.dm{font-size:.775rem;color:var(--muted);}
.dm span{color:var(--muted-l);}
.dact{display:flex;gap:6px;flex-shrink:0;}
.bv,.br{width:32px;height:32px;border-radius:9px;border:none;
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;font-size:.8rem;transition:var(--tr);}
.bv{background:var(--green-s);color:var(--green);}
.bv:hover{background:var(--green);color:#fff;transform:scale(1.1);}
.br{background:var(--rose-s);color:var(--rose);}
.br:hover{background:var(--rose);color:#fff;transform:scale(1.1);}

/* ── CHART ── */
.cr{display:flex;align-items:center;gap:12px;margin-bottom:10px;}
.cr:last-child{margin-bottom:0;}
.cd{font-size:.775rem;color:var(--muted);width:52px;flex-shrink:0;
  font-family:var(--font-en);font-weight:500;}
.cbw{flex:1;height:10px;background:#f1f5f9;border-radius:10px;overflow:hidden;}
.cbf{height:100%;border-radius:10px;
  background:linear-gradient(90deg,var(--green),#34d399);transition:width .8s ease;}
.ca{font-size:.775rem;font-weight:700;color:var(--green);
  width:72px;text-align:right;flex-shrink:0;font-family:var(--font-en);}

/* ── TABLE ── */
.at{width:100%;border-collapse:separate;border-spacing:0;}
.at thead th{font-size:.72rem;font-weight:700;text-transform:uppercase;
  letter-spacing:.8px;color:var(--muted);padding:0 16px 10px;
  border-bottom:1.5px solid var(--border);font-family:var(--font-en);background:transparent;}
.at thead th:first-child{padding-left:0;}
.at tbody td{padding:12px 16px;border-bottom:1px solid #f8fafc;
  font-size:.875rem;vertical-align:middle;}
.at tbody td:first-child{padding-left:0;}
.at tbody tr:last-child td{border-bottom:none;}
.at tbody tr:hover td{background:#f8fafc;}
.pnc{display:flex;align-items:center;gap:10px;}
.pav{width:32px;height:32px;border-radius:9px;background:var(--blue-s);
  display:flex;align-items:center;justify-content:center;font-size:.8rem;
  font-weight:700;color:var(--blue);flex-shrink:0;font-family:var(--font-en);}
.pnt{font-weight:600;color:var(--text);}
.doc-cell{color:var(--muted);font-size:.85rem;}
.dt-cell{color:var(--muted);font-size:.83rem;font-family:var(--font-en);white-space:nowrap;}
.sp{display:inline-flex;align-items:center;gap:5px;padding:4px 11px;
  border-radius:20px;font-size:.75rem;font-weight:600;}
.sp::before{content:'';width:5px;height:5px;border-radius:50%;flex-shrink:0;}
.sp.confirmed{background:var(--green-s);color:#065f46;}
.sp.confirmed::before{background:var(--green);}
.sp.pending{background:var(--amber-s);color:#78350f;}
.sp.pending::before{background:var(--amber);}
.sp.done{background:#f1f5f9;color:var(--muted);}
.sp.done::before{background:var(--muted-l);}
.sp.cancelled{background:var(--rose-s);color:#9f1239;}
.sp.cancelled::before{background:var(--rose);}

/* ── QUICK LINKS ── */
.qg{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:20px;}
.qc{background:var(--surf);border-radius:var(--rl);border:1.5px solid var(--border);
  padding:20px;text-decoration:none;display:flex;align-items:center;
  gap:14px;transition:var(--tr);box-shadow:var(--sh);}
.qc:hover{transform:translateY(-3px);box-shadow:var(--sh-md);border-color:transparent;}
.qc.qb:hover{border-color:#bfdbfe;background:linear-gradient(135deg,#fff,#eff6ff);}
.qc.qg2:hover{border-color:#a7f3d0;background:linear-gradient(135deg,#fff,#f0fdf4);}
.qc.qgr:hover{border-color:#e2e8f0;background:linear-gradient(135deg,#fff,#f8fafc);}
.qc.qt:hover{border-color:#99f6e4;background:linear-gradient(135deg,#fff,#f0fdfa);}
.qi{width:46px;height:46px;border-radius:13px;display:flex;align-items:center;
  justify-content:center;font-size:1.15rem;flex-shrink:0;}
.qi.qb{background:var(--blue-s);color:var(--blue);}
.qi.qg2{background:var(--green-s);color:var(--green);}
.qi.qgr{background:#f1f5f9;color:var(--muted);}
.qi.qt{background:#ccfbf1;color:#0d9488;}
.qt-title{font-family:var(--font-en);font-size:.875rem;font-weight:700;
  color:var(--text);margin-bottom:2px;}
.qt-sub{font-size:.775rem;color:var(--muted);}

/* ── RESPONSIVE ── */
@media(max-width:1200px){.sg{grid-template-columns:repeat(2,1fr)}.qg{grid-template-columns:repeat(2,1fr)}}
@media(max-width:900px){.mg{grid-template-columns:1fr}}
@media(max-width:640px){
  .pw{padding:20px 16px}.mc-nav{padding:0 16px}
  .sg{grid-template-columns:1fr 1fr;gap:12px}.qg{grid-template-columns:1fr 1fr}
  .ph{flex-direction:column;align-items:flex-start}.mc-links{display:none}
  .sv{font-size:1.6rem}
}
@media(max-width:420px){.sg{grid-template-columns:1fr}.qg{grid-template-columns:1fr}}
</style>
</head>
<body>

<!-- NAVBAR -->
<nav class="mc-nav">
  <a href="<?= APP_URL ?>/public/index.php" class="mc-brand">
    <div class="mc-brand-icon"><i class="fa-solid fa-stethoscope"></i></div>
    <span class="mc-brand-text">MediConnect BD</span>
  </a>
  <ul class="mc-links">
    <li><a href="<?= APP_URL ?>/app/views/admin/dashboard.php" class="active">
      <i class="fa-solid fa-gauge-high"></i> Dashboard</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/users.php">
      <i class="fa-solid fa-users"></i> Users</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/reports.php">
      <i class="fa-solid fa-chart-bar"></i> Reports</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/settings.php">
      <i class="fa-solid fa-gear"></i> Settings</a></li>
    <li><a href="<?= APP_URL ?>/app/views/admin/profile.php">
      <i class="fa-solid fa-user-shield"></i> Profile</a></li>
  </ul>
  <div class="mc-right">
    <div class="dropdown">
      <a class="notif-btn" data-bs-toggle="dropdown" href="#">
        <i class="fa-solid fa-bell"></i>
        <span class="notif-dot"></span>
      </a>
      <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0 rounded-4" style="width:300px;">
        <div class="p-3 border-bottom fw-bold small" style="font-family:var(--font-en);">
          <i class="fa-solid fa-bell me-2" style="color:var(--blue)"></i> Notifications
        </div>
        <div class="text-center py-4 small" style="color:var(--muted);">
          <i class="fa-solid fa-bell-slash d-block fs-3 mb-2 opacity-25"></i>
          <span style="font-family:'Hind Siliguri',sans-serif;">কোনো notification নেই</span>
        </div>
      </div>
    </div>
    <div class="dropdown">
      <a class="user-chip" data-bs-toggle="dropdown" href="#">
        <img src="<?= AVATAR_URL ?>/<?= h($_SESSION['user_avatar'] ?? 'default-avatar.png') ?>"
             alt="avatar" onerror="this.src='<?= DEFAULT_AVATAR ?>'">
        <span><?= h(explode(' ', $_SESSION['user_name'])[0]) ?></span>
        <i class="fa-solid fa-chevron-down"></i>
      </a>
      <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 py-2" style="min-width:200px;">
        <li class="px-3 py-1 mb-1">
          <div class="fw-bold small" style="font-family:var(--font-en);"><?= h($_SESSION['user_name']) ?></div>
          <div class="text-muted" style="font-size:.75rem;"><?= h($_SESSION['user_email'] ?? '') ?></div>
          <span class="badge mt-1" style="font-size:.65rem;background:var(--blue-s);color:var(--blue);">Admin</span>
        </li>
        <li><hr class="dropdown-divider my-1"></li>
        <li><a class="dropdown-item py-2" href="<?= APP_URL ?>/app/views/admin/profile.php">
          <i class="fa-solid fa-user-shield me-2 text-primary"></i> My Profile</a></li>
        <li><a class="dropdown-item py-2" href="<?= APP_URL ?>/app/views/admin/users.php">
          <i class="fa-solid fa-users me-2 text-primary"></i> Manage Users</a></li>
        <li><a class="dropdown-item py-2" href="<?= APP_URL ?>/app/views/admin/reports.php">
          <i class="fa-solid fa-chart-bar me-2 text-info"></i> Reports</a></li>
        <li><a class="dropdown-item py-2" href="<?= APP_URL ?>/app/views/admin/settings.php">
          <i class="fa-solid fa-gear me-2 text-secondary"></i> Settings</a></li>
        <li><hr class="dropdown-divider my-1"></li>
        <li><a class="dropdown-item py-2 text-danger" href="<?= APP_URL ?>/auth/logout.php">
          <i class="fa-solid fa-right-from-bracket me-2"></i> Logout</a></li>
      </ul>
    </div>
  </div>
</nav>

<!-- PAGE CONTENT -->
<div class="pw">

  <!-- Header -->
  <div class="ph">
    <div>
      <h1>
        <span class="ti"><i class="fa-solid fa-shield-halved"></i></span>
        Admin Dashboard
      </h1>
      <p style="font-family:'Hind Siliguri',sans-serif;">
        স্বাগতম, <strong><?= h($_SESSION['user_name']) ?></strong>
        &bull; আজ <?= bangla_date(date('Y-m-d')) ?>
      </p>
    </div>
    <div class="ha">
      <a href="<?= APP_URL ?>/app/views/admin/reports.php" class="btn-ol">
        <i class="fa-solid fa-chart-bar"></i> Reports
      </a>
      <a href="<?= APP_URL ?>/app/views/admin/users.php" class="btn-pr">
        <i class="fa-solid fa-users"></i> Users
      </a>
    </div>
  </div>

  <!-- Stats Grid -->
  <div class="sg">
    <div class="sc b" style="opacity:0;transform:translateY(16px)">
      <div class="st">
        <div class="si"><i class="fa-solid fa-users"></i></div>
        <span class="strd up"><i class="fa-solid fa-arrow-up"></i> +<?= $newUsers ?></span>
      </div>
      <div class="sv"><?= number_format($stats['users']) ?></div>
      <div class="sl" style="font-family:'Hind Siliguri',sans-serif;">মোট রোগী</div>
      <div class="ss" style="font-family:'Hind Siliguri',sans-serif;">এই সপ্তাহে <?= $newUsers ?> জন নতুন</div>
    </div>
    <div class="sc g" style="opacity:0;transform:translateY(16px)">
      <div class="st">
        <div class="si"><i class="fa-solid fa-user-doctor"></i></div>
        <?php if($stats['pending_docs']>0): ?>
          <span class="strd dn"><i class="fa-solid fa-clock"></i> <?= $stats['pending_docs'] ?> pending</span>
        <?php else: ?>
          <span class="strd up"><i class="fa-solid fa-check"></i> সব ঠিক</span>
        <?php endif; ?>
      </div>
      <div class="sv"><?= number_format($stats['doctors']) ?></div>
      <div class="sl" style="font-family:'Hind Siliguri',sans-serif;">যাচাইকৃত ডাক্তার</div>
      <div class="ss" style="font-family:'Hind Siliguri',sans-serif;"><?= $stats['pending_docs'] ?> জন অপেক্ষায়</div>
    </div>
    <div class="sc a" style="opacity:0;transform:translateY(16px)">
      <div class="st">
        <div class="si"><i class="fa-solid fa-calendar-days"></i></div>
        <span class="strd up"><i class="fa-solid fa-calendar-check"></i> আজ <?= $stats['today_appts'] ?>টি</span>
      </div>
      <div class="sv"><?= number_format($stats['appointments']) ?></div>
      <div class="sl" style="font-family:'Hind Siliguri',sans-serif;">মোট অ্যাপয়েন্টমেন্ট</div>
      <div class="ss" style="font-family:'Hind Siliguri',sans-serif;">আজ <?= $stats['today_appts'] ?>টি নির্ধারিত</div>
    </div>
    <div class="sc v" style="opacity:0;transform:translateY(16px)">
      <div class="st">
        <div class="si"><i class="fa-solid fa-bangladeshi-taka-sign"></i></div>
        <span class="strd up"><i class="fa-solid fa-arrow-trend-up"></i> এই মাস</span>
      </div>
      <div class="sv">৳<?= number_format($stats['this_month']) ?></div>
      <div class="sl" style="font-family:'Hind Siliguri',sans-serif;">এই মাসের আয়</div>
      <div class="ss" style="font-family:'Hind Siliguri',sans-serif;">সর্বমোট ৳<?= number_format($stats['revenue']) ?></div>
    </div>
  </div>

  <!-- Main Grid -->
  <div class="mg">

    <!-- Pending Doctors -->
    <div class="mcc">
      <div class="mcch">
        <div class="mcct">
          <span class="ci warn"><i class="fa-solid fa-user-clock"></i></span>
          <span style="font-family:'Hind Siliguri',sans-serif;font-weight:700;">যাচাই বাকি ডাক্তার</span>
          <?php if($stats['pending_docs']>0): ?>
            <span class="pbd"><?= $stats['pending_docs'] ?></span>
          <?php endif; ?>
        </div>
        <a href="<?= APP_URL ?>/app/views/admin/users.php?tab=doctors&verified=0"
           class="mcl" style="font-family:'Hind Siliguri',sans-serif;">সব দেখুন →</a>
      </div>
      <div class="mccb">
        <?php if(empty($pendingDoctors)): ?>
          <div class="es">
            <div class="ei"><i class="fa-solid fa-circle-check"></i></div>
            <p style="font-family:'Hind Siliguri',sans-serif;">সব ডাক্তার যাচাই করা হয়েছে!</p>
          </div>
        <?php else: ?>
          <?php foreach($pendingDoctors as $doc): ?>
          <div class="di">
            <div class="da"><i class="fa-solid fa-user-doctor"></i></div>
            <div class="dinfo">
              <div class="dn"><?= h($doc['name']) ?></div>
              <div class="dm" style="font-family:'Hind Siliguri',sans-serif;">
                <?= h($doc['speciality']) ?> <span>&bull; BMDC: <?= h($doc['bmdc_reg_number'] ?? 'N/A') ?></span>
              </div>
              <div class="dm" style="font-size:.7rem;margin-top:2px;font-family:'Hind Siliguri',sans-serif;">
                রেজিস্ট্রেশন: <?= date('d M Y', strtotime($doc['reg_date'])) ?>
              </div>
            </div>
            <div class="dact">
              <form method="POST" action="<?= APP_URL ?>/app/controllers/admin_doctor_action.php">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="verify">
                <input type="hidden" name="doctor_id" value="<?= $doc['id'] ?>">
                <button type="submit" class="bv" title="Verify করুন"><i class="fa-solid fa-check"></i></button>
              </form>
              <form method="POST" action="<?= APP_URL ?>/app/controllers/admin_doctor_action.php"
                    onsubmit="return confirm('এই ডাক্তারকে reject করবেন?')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="doctor_id" value="<?= $doc['id'] ?>">
                <button type="submit" class="br" title="Reject করুন"><i class="fa-solid fa-xmark"></i></button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Right Column -->
    <div style="display:flex;flex-direction:column;gap:18px;">

      <!-- Revenue Chart -->
      <div class="mcc">
        <div class="mcch">
          <div class="mcct">
            <span class="ci succ"><i class="fa-solid fa-chart-column"></i></span>
            <span style="font-family:'Hind Siliguri',sans-serif;font-weight:700;">গত ৭ দিনের আয়</span>
          </div>
        </div>
        <div class="mccb">
          <?php if(empty($revenueData)): ?>
            <p class="text-center" style="color:var(--muted);font-size:.875rem;padding:16px 0;
               font-family:'Hind Siliguri',sans-serif;">কোনো আয়ের তথ্য নেই।</p>
          <?php else: ?>
            <?php $mx=max(array_column($revenueData,'total'));
            foreach($revenueData as $rd):
              $p=$mx>0?($rd['total']/$mx*100):0; ?>
            <div class="cr">
              <div class="cd"><?= date('d M',strtotime($rd['d'])) ?></div>
              <div class="cbw"><div class="cbf" style="width:0%" data-w="<?= $p ?>%"></div></div>
              <div class="ca">৳<?= number_format($rd['total']) ?></div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Recent Appointments -->
      <div class="mcc">
        <div class="mcch">
          <div class="mcct">
            <span class="ci prim"><i class="fa-solid fa-calendar-days"></i></span>
            <span style="font-family:'Hind Siliguri',sans-serif;font-weight:700;">সাম্প্রতিক অ্যাপয়েন্টমেন্ট</span>
          </div>
          <a href="<?= APP_URL ?>/app/views/admin/reports.php"
             class="mcl" style="font-family:'Hind Siliguri',sans-serif;">সব দেখুন →</a>
        </div>
        <div class="mccb" style="padding-top:12px;">
          <div style="overflow-x:auto;">
          <table class="at">
            <thead>
              <tr>
                <th style="font-family:'Hind Siliguri',sans-serif;">রোগী</th>
                <th style="font-family:'Hind Siliguri',sans-serif;">ডাক্তার</th>
                <th style="font-family:'Hind Siliguri',sans-serif;">তারিখ</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
            <?php
            $sm=['pending'=>['pending','অপেক্ষায়'],'confirmed'=>['confirmed','নিশ্চিত'],
                 'done'=>['done','সম্পন্ন'],'cancelled'=>['cancelled','বাতিল']];
            foreach($recentAppts as $ra):
              $s=$sm[$ra['status']]??['done',$ra['status']];
              $ini=strtoupper(mb_substr($ra['patient_name'],0,1));
            ?>
            <tr>
              <td><div class="pnc">
                <div class="pav"><?= $ini ?></div>
                <span class="pnt" style="font-family:'Hind Siliguri',sans-serif;"><?= h($ra['patient_name']) ?></span>
              </div></td>
              <td class="doc-cell" style="font-family:'Hind Siliguri',sans-serif;">Dr. <?= h($ra['doctor_name']) ?></td>
              <td class="dt-cell"><?= date('d M',strtotime($ra['appt_date'])) ?></td>
              <td><span class="sp <?= $s[0] ?>" style="font-family:'Hind Siliguri',sans-serif;"><?= $s[1] ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
      </div>

    </div><!-- end right -->
  </div><!-- end main grid -->

  <!-- Quick Links -->
  <div class="qg">
    <?php
    $ql=[
      ['users.php',             'fa-users',       'qb',  'qb',  'User Management',    'সব ব্যবহারকারী'],
      ['reports.php',           'fa-chart-pie',   'qg2', 'qg2', 'Revenue Reports',    'আয় ও পরিসংখ্যান'],
      ['settings.php',          'fa-gear',        'qgr', 'qgr', 'Settings',           'সিস্টেম সেটিংস'],
      ['users.php?tab=doctors', 'fa-user-doctor', 'qt',  'qt',  'Doctor Verification','নতুন ডাক্তার যাচাই'],
    ];
    foreach($ql as $q): ?>
    <a href="<?= APP_URL ?>/app/views/admin/<?= $q[0] ?>" class="qc <?= $q[2] ?>" style="opacity:0;transform:translateY(12px)">
      <div class="qi <?= $q[3] ?>"><i class="fa-solid <?= $q[1] ?>"></i></div>
      <div>
        <div class="qt-title"><?= $q[4] ?></div>
        <div class="qt-sub" style="font-family:'Hind Siliguri',sans-serif;"><?= $q[5] ?></div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>

</div><!-- end pw -->

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',()=>{
  // Animate stat cards
  document.querySelectorAll('.sc').forEach((c,i)=>{
    setTimeout(()=>{
      c.style.transition='opacity .4s ease,transform .4s ease';
      c.style.opacity='1';c.style.transform='translateY(0)';
    },80+i*80);
  });
  // Animate chart bars
  document.querySelectorAll('.cbf').forEach((b,i)=>{
    const w=b.dataset.w||'0%';
    setTimeout(()=>{b.style.width=w;},200+i*100);
  });
  // Animate quick cards
  document.querySelectorAll('.qc').forEach((c,i)=>{
    setTimeout(()=>{
      c.style.transition='opacity .35s ease,transform .35s ease,box-shadow .2s ease,border-color .2s ease,background .2s ease';
      c.style.opacity='1';c.style.transform='translateY(0)';
    },350+i*60);
  });
});
</script>
</body>
</html>