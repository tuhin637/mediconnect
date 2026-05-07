<?php
// ============================================================
//  MediConnect BD — Admin Reports & Analytics (Redesigned v3)
//  File : app/views/admin/reports.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_ADMIN);

// Date range filter
$range    = in_array($_GET['range'] ?? '', ['7','30','90','365']) ? (int)$_GET['range'] : 30;
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime("-{$range} days"));
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    verify_csrf($_GET['csrf_token'] ?? '');
    $rows = db_rows(
        "SELECT a.id, u_p.name AS patient, u_d.name AS doctor, d.speciality,
                a.appt_date, a.appt_time, a.appt_type, a.status,
                COALESCE(p.amount,0) AS fee, p.payment_method AS method, p.status AS pay_status
         FROM appointments a
         JOIN users u_p ON a.patient_id = u_p.id
         JOIN doctors d  ON a.doctor_id  = d.id
         JOIN users u_d  ON d.user_id    = u_d.id
         LEFT JOIN payments p ON p.appointment_id = a.id
         WHERE a.appt_date BETWEEN ? AND ?
         ORDER BY a.appt_date DESC",
        [$dateFrom, $dateTo]
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mediconnect_report_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['ID','Patient','Doctor','Speciality','Date','Time','Type','Status','Fee (BDT)','Pay Method','Pay Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['patient'], $r['doctor'], $r['speciality'],
            $r['appt_date'], $r['appt_time'], $r['appt_type'], $r['status'],
            number_format($r['fee'], 2), $r['method'] ?? '-', $r['pay_status'] ?? '-'
        ]);
    }
    fclose($out);
    exit;
}

// ── Revenue Stats ─────────────────────────────────────────────
$totalRevenue  = (float) db_value(
    "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE(paid_at) BETWEEN ? AND ?",
    [$dateFrom, $dateTo]
);
$prevRevenue = (float) db_value(
    "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'
     AND DATE(paid_at) BETWEEN ? AND ?",
    [date('Y-m-d', strtotime($dateFrom) - ($range * 86400)), date('Y-m-d', strtotime($dateFrom) - 86400)]
);
$revenueChange = $prevRevenue > 0 ? round((($totalRevenue - $prevRevenue) / $prevRevenue) * 100, 1) : 0;

// ── Appointment Stats ─────────────────────────────────────────
$totalAppts  = (int) db_value("SELECT COUNT(*) FROM appointments WHERE appt_date BETWEEN ? AND ?", [$dateFrom, $dateTo]);
$doneAppts   = (int) db_value("SELECT COUNT(*) FROM appointments WHERE status='completed' AND appt_date BETWEEN ? AND ?", [$dateFrom, $dateTo]);
$cancelAppts = (int) db_value("SELECT COUNT(*) FROM appointments WHERE status='cancelled' AND appt_date BETWEEN ? AND ?", [$dateFrom, $dateTo]);
$onlineAppts = (int) db_value("SELECT COUNT(*) FROM appointments WHERE appt_type='online' AND appt_date BETWEEN ? AND ?", [$dateFrom, $dateTo]);

// ── New Users ─────────────────────────────────────────────────
$newPatients = (int) db_value("SELECT COUNT(*) FROM users WHERE role='patient' AND DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo]);
$newDoctors  = (int) db_value("SELECT COUNT(*) FROM users WHERE role='doctor' AND DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo]);

// ── Chart Data ────────────────────────────────────────────────
$dailyRevenue = db_rows("SELECT DATE(paid_at) AS d, SUM(amount) AS total FROM payments WHERE status='paid' AND DATE(paid_at) BETWEEN ? AND ? GROUP BY DATE(paid_at) ORDER BY d ASC", [$dateFrom, $dateTo]);
$dailyAppts   = db_rows("SELECT appt_date AS d, COUNT(*) AS total FROM appointments WHERE appt_date BETWEEN ? AND ? GROUP BY appt_date ORDER BY appt_date ASC", [$dateFrom, $dateTo]);
$topDoctors   = db_rows("SELECT u.name, d.speciality, d.consultation_fee AS fee, COUNT(a.id) AS appt_count, COALESCE(SUM(p.amount),0) AS earned FROM doctors d JOIN users u ON d.user_id = u.id LEFT JOIN appointments a ON a.doctor_id = d.id AND a.appt_date BETWEEN ? AND ? LEFT JOIN payments p ON p.appointment_id = a.id AND p.status = 'paid' WHERE d.is_verified = 1 GROUP BY d.id ORDER BY earned DESC LIMIT 10", [$dateFrom, $dateTo]);
$bySpeciality = db_rows("SELECT d.speciality, COUNT(a.id) AS appt_count, COALESCE(SUM(p.amount),0) AS revenue FROM appointments a JOIN doctors d ON a.doctor_id = d.id LEFT JOIN payments p ON p.appointment_id = a.id AND p.status = 'paid' WHERE a.appt_date BETWEEN ? AND ? GROUP BY d.speciality ORDER BY revenue DESC LIMIT 8", [$dateFrom, $dateTo]);
$payMethods   = db_rows("SELECT payment_method AS method, COUNT(*) AS cnt, SUM(amount) AS total FROM payments WHERE status='paid' AND DATE(paid_at) BETWEEN ? AND ? GROUP BY payment_method", [$dateFrom, $dateTo]);
$recentTxn    = db_rows("SELECT p.*, u.name AS patient_name, du.name AS doctor_name, d.speciality FROM payments p JOIN appointments a ON p.appointment_id = a.id JOIN users u ON a.patient_id = u.id JOIN doctors d ON a.doctor_id = d.id JOIN users du ON d.user_id = du.id WHERE DATE(p.paid_at) BETWEEN ? AND ? ORDER BY p.paid_at DESC LIMIT 15", [$dateFrom, $dateTo]);

// Flash
$flash = null;
if (!empty($_SESSION['flash'])) { $flash = $_SESSION['flash']; unset($_SESSION['flash']); }

// Chart JSON
$chartDates    = json_encode(array_column($dailyRevenue, 'd'));
$chartRevenue  = json_encode(array_column($dailyRevenue, 'total'));
$chartApptDates= json_encode(array_column($dailyAppts, 'd'));
$chartApptCnt  = json_encode(array_column($dailyAppts, 'total'));
$specLabels    = json_encode(array_column($bySpeciality, 'speciality'));
$specRevenue   = json_encode(array_column($bySpeciality, 'revenue'));
$payLabels     = json_encode(array_column($payMethods, 'method'));
$payCounts     = json_encode(array_column($payMethods, 'cnt'));

$completionRate = $totalAppts > 0 ? round(($doneAppts / $totalAppts) * 100, 1) : 0;
$onlineRate     = $totalAppts > 0 ? round(($onlineAppts / $totalAppts) * 100, 1) : 0;
$avgPerDay      = $range > 0 ? number_format($totalRevenue / $range) : 0;
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>রিপোর্ট ও বিশ্লেষণ — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
/* ── Design Tokens ── */
:root {
  --bg:        #f0f4fa;
  --surf:      #ffffff;
  --surf-2:    #f8faff;
  --border:    #e4eaf5;
  --border-l:  #f0f4fb;

  --ink:       #0c1527;
  --ink-2:     #2d3f5e;
  --muted:     #64748b;
  --muted-l:   #9bacc4;

  --blue:      #1a56db;
  --blue-d:    #1341a3;
  --blue-xs:   #eef3ff;
  --teal:      #0891b2;
  --teal-s:    #e0f7fb;
  --green:     #059669;
  --green-s:   #d1fae5;
  --amber:     #d97706;
  --amber-s:   #fef3c7;
  --rose:      #e11d48;
  --rose-s:    #ffe4e6;
  --violet:    #7c3aed;
  --violet-s:  #ede9fe;

  --r:         14px;
  --r-lg:      22px;
  --r-xl:      28px;
  --sh:        0 2px 12px rgba(12,21,39,.06);
  --sh-md:     0 8px 32px rgba(12,21,39,.10);
  --sh-lg:     0 16px 48px rgba(12,21,39,.14);
  --tr:        all .22s cubic-bezier(.4,0,.2,1);

  --font-bn:   'Hind Siliguri', sans-serif;
  --font-en:   'Plus Jakarta Sans', sans-serif;
  --font-mono: 'JetBrains Mono', monospace;
}

*, *::before, *::after { box-sizing: border-box; }

body {
  font-family: var(--font-bn);
  background: var(--bg);
  color: var(--ink);
  -webkit-font-smoothing: antialiased;
}

/* ── Page Wrapper ── */
.rp-wrap {
  max-width: 1380px;
  margin: 0 auto;
  padding: 28px 20px 60px;
}

/* ── Page Header ── */
.rp-header {
  margin-bottom: 28px;
  animation: fadeUp .45s ease;
}
.rp-title {
  font-family: var(--font-en);
  font-size: 1.7rem;
  font-weight: 800;
  color: var(--ink);
  letter-spacing: -.5px;
  display: flex;
  align-items: center;
  gap: 12px;
}
.rp-title-icon {
  width: 44px; height: 44px;
  background: linear-gradient(135deg, var(--blue), var(--teal));
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 1rem;
  box-shadow: 0 6px 20px rgba(26,86,219,.3);
}
.rp-subtitle {
  font-family: var(--font-bn);
  color: var(--muted);
  font-size: .9rem;
  margin-top: 4px;
  font-weight: 400;
}

/* ── Filter Bar ── */
.filter-bar {
  background: var(--surf);
  border: 1.5px solid var(--border-l);
  border-radius: var(--r-lg);
  padding: 16px 20px;
  box-shadow: var(--sh);
  margin-bottom: 28px;
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  animation: fadeUp .45s ease .05s both;
}
.range-pills { display: flex; gap: 6px; flex-wrap: wrap; }
.range-pill {
  padding: 7px 18px;
  border-radius: 50px;
  font-size: .82rem;
  font-family: var(--font-bn);
  font-weight: 600;
  text-decoration: none;
  border: 2px solid var(--border);
  background: var(--surf);
  color: var(--muted);
  transition: var(--tr);
  white-space: nowrap;
}
.range-pill:hover { border-color: var(--blue); color: var(--blue); background: var(--blue-xs); }
.range-pill.active {
  background: linear-gradient(135deg, var(--blue), var(--teal));
  border-color: transparent;
  color: #fff;
  box-shadow: 0 4px 14px rgba(26,86,219,.3);
}
.filter-divider { width: 1px; height: 32px; background: var(--border); }
.date-input {
  border: 1.5px solid var(--border);
  border-radius: 10px;
  padding: 7px 12px;
  font-family: var(--font-en);
  font-size: .82rem;
  color: var(--ink);
  background: var(--bg);
  outline: none;
  transition: var(--tr);
}
.date-input:focus { border-color: var(--blue); background: #fff; box-shadow: 0 0 0 3px rgba(26,86,219,.1); }
.date-sep { color: var(--muted); font-weight: 600; }
.btn-filter {
  background: linear-gradient(135deg, var(--blue), var(--teal));
  color: #fff; border: none;
  border-radius: 50px; padding: 8px 20px;
  font-family: var(--font-bn); font-size: .85rem; font-weight: 600;
  cursor: pointer; transition: var(--tr);
  display: inline-flex; align-items: center; gap: 6px;
  box-shadow: 0 4px 14px rgba(26,86,219,.25);
}
.btn-filter:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(26,86,219,.4); }
.btn-export {
  background: var(--surf); color: var(--blue);
  border: 2px solid var(--blue);
  border-radius: 50px; padding: 7px 20px;
  font-family: var(--font-bn); font-size: .85rem; font-weight: 600;
  text-decoration: none; transition: var(--tr);
  display: inline-flex; align-items: center; gap: 6px;
  white-space: nowrap;
}
.btn-export:hover { background: var(--blue); color: #fff; box-shadow: 0 4px 14px rgba(26,86,219,.3); }

/* ── Stat Cards Grid ── */
.stat-grid {
  display: grid;
  grid-template-columns: repeat(6, 1fr);
  gap: 16px;
  margin-bottom: 28px;
}
@media (max-width: 1200px) { .stat-grid { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px)  { .stat-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; } }

.stat-card {
  background: var(--surf);
  border: 1.5px solid var(--border-l);
  border-radius: var(--r-lg);
  padding: 22px 20px;
  box-shadow: var(--sh);
  transition: var(--tr);
  position: relative;
  overflow: hidden;
  animation: fadeUp .45s ease both;
}
.stat-card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
  border-radius: var(--r-lg) var(--r-lg) 0 0;
}
.stat-card.c-blue::before   { background: linear-gradient(90deg, var(--blue), var(--teal)); }
.stat-card.c-green::before  { background: linear-gradient(90deg, var(--green), #34d399); }
.stat-card.c-teal::before   { background: linear-gradient(90deg, var(--teal), #22d3ee); }
.stat-card.c-amber::before  { background: linear-gradient(90deg, var(--amber), #fbbf24); }
.stat-card.c-rose::before   { background: linear-gradient(90deg, var(--rose), #fb7185); }
.stat-card.c-violet::before { background: linear-gradient(90deg, var(--violet), #a78bfa); }

.stat-card:hover { transform: translateY(-4px); box-shadow: var(--sh-md); }
.stat-card:nth-child(1) { animation-delay: .06s }
.stat-card:nth-child(2) { animation-delay: .10s }
.stat-card:nth-child(3) { animation-delay: .14s }
.stat-card:nth-child(4) { animation-delay: .18s }
.stat-card:nth-child(5) { animation-delay: .22s }
.stat-card:nth-child(6) { animation-delay: .26s }

.stat-icon-wrap {
  width: 44px; height: 44px;
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  font-size: 1rem;
  margin-bottom: 14px;
}
.stat-card.c-blue   .stat-icon-wrap { background: var(--blue-xs);   color: var(--blue); }
.stat-card.c-green  .stat-icon-wrap { background: var(--green-s);  color: var(--green); }
.stat-card.c-teal   .stat-icon-wrap { background: var(--teal-s);   color: var(--teal); }
.stat-card.c-amber  .stat-icon-wrap { background: var(--amber-s);  color: var(--amber); }
.stat-card.c-rose   .stat-icon-wrap { background: var(--rose-s);   color: var(--rose); }
.stat-card.c-violet .stat-icon-wrap { background: var(--violet-s); color: var(--violet); }

.stat-value {
  font-family: var(--font-en);
  font-size: 1.7rem;
  font-weight: 800;
  color: var(--ink);
  line-height: 1;
  margin-bottom: 5px;
  letter-spacing: -.5px;
}
.stat-label {
  font-family: var(--font-bn);
  font-size: .8rem;
  color: var(--muted);
  font-weight: 500;
  margin-bottom: 6px;
}
.stat-sub {
  font-family: var(--font-bn);
  font-size: .76rem;
  color: var(--muted-l);
}
.stat-sub .up   { color: var(--green); font-weight: 700; }
.stat-sub .down { color: var(--rose);  font-weight: 700; }

/* ── Section Label ── */
.section-label {
  font-family: var(--font-bn);
  font-size: .72rem;
  font-weight: 700;
  letter-spacing: 1.2px;
  text-transform: uppercase;
  color: var(--muted);
  margin-bottom: 14px;
  display: flex;
  align-items: center;
  gap: 8px;
}
.section-label::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--border);
}

/* ── Chart Cards ── */
.chart-card {
  background: var(--surf);
  border: 1.5px solid var(--border-l);
  border-radius: var(--r-lg);
  box-shadow: var(--sh);
  overflow: hidden;
  animation: fadeUp .5s ease both;
}
.chart-card-head {
  padding: 20px 24px 14px;
  border-bottom: 1.5px solid var(--border-l);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.chart-title {
  font-family: var(--font-bn);
  font-size: .95rem;
  font-weight: 700;
  color: var(--ink);
  display: flex;
  align-items: center;
  gap: 10px;
}
.chart-title .dot {
  width: 8px; height: 8px;
  border-radius: 50%;
}
.chart-body { padding: 20px 24px; }

/* ── Pay Method Legend ── */
.pay-list { margin-top: 16px; }
.pay-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 0;
  border-bottom: 1px solid var(--border-l);
  font-size: .84rem;
}
.pay-item:last-child { border-bottom: none; }
.pay-method-name {
  font-family: var(--font-en);
  font-weight: 600;
  color: var(--ink-2);
  text-transform: capitalize;
  display: flex;
  align-items: center;
  gap: 8px;
}
.pay-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.pay-val {
  font-family: var(--font-mono);
  font-size: .78rem;
  font-weight: 600;
  color: var(--muted);
}
.pay-amt {
  font-family: var(--font-mono);
  font-size: .82rem;
  font-weight: 700;
  color: var(--green);
}
.empty-chart {
  text-align: center;
  padding: 40px 20px;
  color: var(--muted);
  font-family: var(--font-bn);
  font-size: .9rem;
}
.empty-chart i { font-size: 2rem; opacity: .2; display: block; margin-bottom: 10px; }

/* ── Top Doctors Table ── */
.rank-card {
  background: var(--surf);
  border: 1.5px solid var(--border-l);
  border-radius: var(--r-lg);
  box-shadow: var(--sh);
  overflow: hidden;
  animation: fadeUp .5s ease .2s both;
  margin-bottom: 24px;
}
.rank-card-head {
  padding: 20px 24px 16px;
  border-bottom: 1.5px solid var(--border-l);
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.rank-title {
  font-family: var(--font-bn);
  font-size: .95rem;
  font-weight: 700;
  color: var(--ink);
  display: flex;
  align-items: center;
  gap: 10px;
}
.rp-table { width: 100%; border-collapse: collapse; }
.rp-table thead tr { background: var(--surf-2); }
.rp-table th {
  font-family: var(--font-bn);
  font-size: .75rem;
  font-weight: 700;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: .7px;
  padding: 11px 20px;
  border-bottom: 1.5px solid var(--border);
  white-space: nowrap;
}
.rp-table td {
  padding: 13px 20px;
  border-bottom: 1px solid var(--border-l);
  vertical-align: middle;
  font-size: .87rem;
}
.rp-table tbody tr:last-child td { border-bottom: none; }
.rp-table tbody tr { transition: var(--tr); animation: rowIn .3s ease both; }
.rp-table tbody tr:hover { background: var(--blue-xs); }

.doc-cell { display: flex; align-items: center; gap: 12px; }
.doc-init {
  width: 38px; height: 38px;
  border-radius: 10px;
  background: linear-gradient(135deg, var(--teal), var(--green));
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-family: var(--font-en); font-weight: 700; font-size: .9rem;
  flex-shrink: 0;
}
.doc-name { font-family: var(--font-bn); font-weight: 600; color: var(--ink); font-size: .9rem; }
.doc-spec { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 50px; font-family: var(--font-bn); font-size: .74rem; font-weight: 600; background: var(--blue-xs); color: var(--blue); }
.earned-val { font-family: var(--font-mono); font-weight: 700; color: var(--green); }
.fee-val { font-family: var(--font-mono); font-size: .82rem; color: var(--ink-2); }
.medal-1 { font-size: 1.2rem; }
.appt-num { font-family: var(--font-mono); font-weight: 600; color: var(--ink-2); }

/* ── Recent Transactions ── */
.txn-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.badge-status {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 4px 12px; border-radius: 50px;
  font-family: var(--font-bn); font-size: .75rem; font-weight: 600;
}
.badge-status.paid    { background: var(--green-s);  color: #065f46; }
.badge-status.pending { background: var(--amber-s);  color: #92400e; }
.badge-status.failed  { background: var(--rose-s);   color: #9f1239; }
.badge-status.refunded{ background: var(--violet-s); color: #5b21b6; }

.method-badge {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 3px 10px; border-radius: 50px;
  font-family: var(--font-en); font-size: .73rem; font-weight: 600;
  background: var(--surf-2); color: var(--ink-2);
  border: 1.5px solid var(--border);
  text-transform: capitalize;
}
.spec-badge {
  display: inline-flex; align-items: center;
  padding: 3px 10px; border-radius: 50px;
  font-family: var(--font-bn); font-size: .74rem; font-weight: 600;
  background: var(--teal-s); color: #155e75;
}
.txn-id {
  font-family: var(--font-mono);
  font-size: .78rem;
  color: var(--muted);
}
.txn-amt { font-family: var(--font-mono); font-weight: 700; color: var(--ink); }
.txn-date { font-family: var(--font-en); font-size: .8rem; color: var(--muted); white-space: nowrap; }

/* ── Flash ── */
.rp-flash {
  border-radius: var(--r);
  padding: 14px 20px;
  margin-bottom: 20px;
  display: flex; align-items: center; gap: 12px;
  font-family: var(--font-bn); font-size: .9rem; font-weight: 500;
  animation: slideDown .3s ease;
  border: none;
}
.rp-flash.success { background: var(--green-s); color: #065f46; }
.rp-flash.danger  { background: var(--rose-s);  color: #9f1239; }

/* ── Empty State ── */
.empty-state {
  text-align: center;
  padding: 60px 24px;
  color: var(--muted);
}
.empty-state i { font-size: 2.4rem; opacity: .15; display: block; margin-bottom: 14px; }
.empty-state p { font-family: var(--font-bn); font-size: .9rem; }

/* ── Progress Bar ── */
.prog-wrap { height: 6px; background: var(--border); border-radius: 99px; overflow: hidden; margin-top: 4px; }
.prog-fill { height: 100%; border-radius: 99px; background: linear-gradient(90deg, var(--blue), var(--teal)); transition: width .8s cubic-bezier(.4,0,.2,1); }

/* ── Date Range Tag ── */
.date-tag {
  font-family: var(--font-mono);
  font-size: .74rem;
  color: var(--muted);
  background: var(--bg);
  border: 1.5px solid var(--border);
  border-radius: 8px;
  padding: 3px 10px;
}

/* ── Responsive ── */
@media (max-width: 991px) {
  .filter-divider { display: none; }
  .filter-bar { flex-direction: column; align-items: stretch; gap: 12px; }
  .range-pills { justify-content: center; }
  .filter-actions { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; }
}
@media (max-width: 640px) {
  .rp-title { font-size: 1.3rem; }
  .stat-value { font-size: 1.4rem; }
  .chart-card-head, .rank-card-head { padding: 16px 16px 12px; }
  .chart-body { padding: 14px 16px; }
  .rp-table th, .rp-table td { padding: 10px 14px; }
}

/* ── Animations ── */
@keyframes fadeUp   { from { opacity:0; transform:translateY(18px) } to { opacity:1; transform:translateY(0) } }
@keyframes slideDown{ from { opacity:0; transform:translateY(-8px) } to { opacity:1; transform:translateY(0) } }
@keyframes rowIn    { from { opacity:0; transform:translateY(6px)  } to { opacity:1; transform:translateY(0) } }
</style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<div class="rp-wrap">

  <!-- Flash -->
  <?php if ($flash): ?>
    <div class="rp-flash <?= $flash['type'] === 'error' ? 'danger' : 'success' ?>">
      <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'circle-xmark' : 'circle-check' ?>"></i>
      <?= h($flash['message']) ?>
      <button onclick="this.parentElement.remove()" style="margin-left:auto;background:none;border:none;font-size:1rem;cursor:pointer;opacity:.6;"><i class="fa-solid fa-xmark"></i></button>
    </div>
  <?php endif; ?>

  <!-- Header -->
  <div class="rp-header">
    <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
      <div>
        <div class="rp-title">
          <div class="rp-title-icon"><i class="fa-solid fa-chart-mixed"></i></div>
          রিপোর্ট ও বিশ্লেষণ
        </div>
        <p class="rp-subtitle">রেভিনিউ, অ্যাপয়েন্টমেন্ট ও ব্যবহারকারীদের বিস্তারিত পরিসংখ্যান</p>
      </div>
      <a href="?export=csv&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>&csrf_token=<?= csrf_token() ?>" class="btn-export">
        <i class="fa-solid fa-file-arrow-down"></i> CSV এক্সপোর্ট
      </a>
    </div>
  </div>

  <!-- Filter Bar -->
  <div class="filter-bar">
    <div class="range-pills">
      <?php foreach (['7'=>'৭ দিন','30'=>'৩০ দিন','90'=>'৯০ দিন','365'=>'১ বছর'] as $days => $label): ?>
        <a href="?range=<?= $days ?>" class="range-pill <?= ($range == $days && !isset($_GET['date_from'])) ? 'active' : '' ?>">
          <?= $label ?>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="filter-divider"></div>
    <form method="GET" class="d-flex align-items-center gap-2 flex-wrap filter-actions">
      <input type="date" name="date_from" class="date-input" value="<?= h($dateFrom) ?>" max="<?= date('Y-m-d') ?>">
      <span class="date-sep">—</span>
      <input type="date" name="date_to"   class="date-input" value="<?= h($dateTo) ?>"   max="<?= date('Y-m-d') ?>">
      <button type="submit" class="btn-filter">
        <i class="fa-solid fa-magnifying-glass"></i> ফিল্টার
      </button>
    </form>
  </div>

  <!-- Stat Cards -->
  <div class="section-label">মূল পরিসংখ্যান</div>
  <div class="stat-grid">
    <!-- Revenue -->
    <div class="stat-card c-blue">
      <div class="stat-icon-wrap"><i class="fa-solid fa-bangladeshi-taka-sign"></i></div>
      <div class="stat-value">৳<?= number_format($totalRevenue) ?></div>
      <div class="stat-label">মোট রেভিনিউ</div>
      <div class="stat-sub">
        <?php if ($revenueChange >= 0): ?>
          <span class="up">↑ <?= $revenueChange ?>%</span> আগের পিরিয়ড থেকে
        <?php else: ?>
          <span class="down">↓ <?= abs($revenueChange) ?>%</span> আগের পিরিয়ড থেকে
        <?php endif; ?>
      </div>
    </div>

    <!-- Appointments -->
    <div class="stat-card c-green">
      <div class="stat-icon-wrap"><i class="fa-solid fa-calendar-check"></i></div>
      <div class="stat-value"><?= number_format($totalAppts) ?></div>
      <div class="stat-label">মোট অ্যাপয়েন্টমেন্ট</div>
      <div class="stat-sub">সম্পন্ন: <?= $doneAppts ?> &nbsp;|&nbsp; বাতিল: <?= $cancelAppts ?></div>
      <?php if ($totalAppts > 0): ?>
        <div class="prog-wrap mt-2"><div class="prog-fill" style="width:<?= $completionRate ?>%"></div></div>
      <?php endif; ?>
    </div>

    <!-- Online -->
    <div class="stat-card c-teal">
      <div class="stat-icon-wrap"><i class="fa-solid fa-video"></i></div>
      <div class="stat-value"><?= number_format($onlineAppts) ?></div>
      <div class="stat-label">অনলাইন পরামর্শ</div>
      <div class="stat-sub"><?= $onlineRate ?>% মোট অ্যাপয়েন্টমেন্টের</div>
    </div>

    <!-- Patients -->
    <div class="stat-card c-amber">
      <div class="stat-icon-wrap"><i class="fa-solid fa-user-plus"></i></div>
      <div class="stat-value"><?= number_format($newPatients) ?></div>
      <div class="stat-label">নতুন রোগী</div>
      <div class="stat-sub">নতুন ডাক্তার: <?= $newDoctors ?> জন</div>
    </div>

    <!-- Avg/Day -->
    <div class="stat-card c-rose">
      <div class="stat-icon-wrap"><i class="fa-solid fa-chart-line"></i></div>
      <div class="stat-value">৳<?= $avgPerDay ?></div>
      <div class="stat-label">গড় রেভিনিউ/দিন</div>
      <div class="stat-sub"><?= $range ?> দিনের গড়</div>
    </div>

    <!-- Completion -->
    <div class="stat-card c-violet">
      <div class="stat-icon-wrap"><i class="fa-solid fa-circle-check"></i></div>
      <div class="stat-value"><?= $completionRate ?>%</div>
      <div class="stat-label">সম্পন্নের হার</div>
      <div class="stat-sub">সম্পন্ন হওয়া অ্যাপয়েন্টমেন্ট</div>
    </div>
  </div>

  <!-- Charts Row 1 -->
  <div class="section-label" style="animation-delay:.3s">রেভিনিউ চার্ট</div>
  <div class="row g-3 mb-4">
    <div class="col-lg-8">
      <div class="chart-card" style="animation-delay:.15s">
        <div class="chart-card-head">
          <div class="chart-title">
            <span class="dot" style="background:linear-gradient(135deg,var(--blue),var(--teal))"></span>
            দৈনিক রেভিনিউ (৳)
          </div>
          <span class="date-tag"><?= $dateFrom ?> — <?= $dateTo ?></span>
        </div>
        <div class="chart-body">
          <canvas id="revenueChart" height="85"></canvas>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="chart-card h-100" style="animation-delay:.20s">
        <div class="chart-card-head">
          <div class="chart-title">
            <span class="dot" style="background:var(--violet)"></span>
            পেমেন্ট পদ্ধতি
          </div>
        </div>
        <div class="chart-body">
          <?php if (empty($payMethods)): ?>
            <div class="empty-chart"><i class="fa-solid fa-credit-card"></i>কোনো পেমেন্ট ডেটা নেই</div>
          <?php else: ?>
            <canvas id="payChart" height="140"></canvas>
            <div class="pay-list">
              <?php
              $payColors = ['#fbbf24','#1a56db','#7c3aed','#059669','#e11d48','#0891b2'];
              foreach ($payMethods as $i => $pm):
              ?>
                <div class="pay-item">
                  <span class="pay-method-name">
                    <span class="pay-dot" style="background:<?= $payColors[$i % count($payColors)] ?>"></span>
                    <?= h($pm['method']) ?>
                  </span>
                  <span class="pay-val"><?= $pm['cnt'] ?> টি</span>
                  <span class="pay-amt">৳<?= number_format($pm['total']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Charts Row 2 -->
  <div class="section-label" style="animation-delay:.35s">অ্যাপয়েন্টমেন্ট ও বিশেষত্ব</div>
  <div class="row g-3 mb-4">
    <div class="col-lg-6">
      <div class="chart-card" style="animation-delay:.25s">
        <div class="chart-card-head">
          <div class="chart-title">
            <span class="dot" style="background:var(--green)"></span>
            দৈনিক অ্যাপয়েন্টমেন্ট
          </div>
        </div>
        <div class="chart-body">
          <?php if (empty($dailyAppts)): ?>
            <div class="empty-chart"><i class="fa-solid fa-calendar"></i>এই সময়ে কোনো অ্যাপয়েন্টমেন্ট নেই</div>
          <?php else: ?>
            <canvas id="apptChart" height="115"></canvas>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="chart-card" style="animation-delay:.30s">
        <div class="chart-card-head">
          <div class="chart-title">
            <span class="dot" style="background:var(--amber)"></span>
            বিশেষত্ব অনুযায়ী রেভিনিউ
          </div>
        </div>
        <div class="chart-body">
          <?php if (empty($bySpeciality)): ?>
            <div class="empty-chart"><i class="fa-solid fa-stethoscope"></i>এই সময়ে কোনো ডেটা নেই</div>
          <?php else: ?>
            <canvas id="specChart" height="115"></canvas>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Top Doctors -->
  <div class="section-label" style="animation-delay:.4s">শীর্ষ উপার্জনকারী ডাক্তার</div>
  <div class="rank-card">
    <div class="rank-card-head">
      <div class="rank-title">
        <i class="fa-solid fa-trophy" style="color:var(--amber)"></i>
        শীর্ষ ডাক্তার তালিকা
      </div>
      <span class="date-tag"><?= $dateFrom ?> — <?= $dateTo ?></span>
    </div>
    <div class="txn-table-wrap">
      <table class="rp-table">
        <thead>
          <tr>
            <th style="padding-left:24px">#</th>
            <th>ডাক্তার</th>
            <th>বিশেষত্ব</th>
            <th>পরামর্শ ফি</th>
            <th>অ্যাপয়েন্টমেন্ট</th>
            <th>মোট উপার্জন</th>
            <th style="padding-right:24px">গড়/অ্যাপয়েন্টমেন্ট</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($topDoctors)): ?>
            <tr>
              <td colspan="7">
                <div class="empty-state">
                  <i class="fa-solid fa-user-doctor"></i>
                  <p>এই সময়ে কোনো ডেটা নেই</p>
                </div>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($topDoctors as $i => $doc): ?>
            <tr style="animation-delay:<?= $i * .04 ?>s">
              <td style="padding-left:24px">
                <?php if ($i === 0) echo '<span class="medal-1">🥇</span>';
                elseif ($i === 1) echo '🥈';
                elseif ($i === 2) echo '🥉';
                else echo '<span style="font-family:var(--font-mono);color:var(--muted)">' . ($i+1) . '</span>'; ?>
              </td>
              <td>
                <div class="doc-cell">
                  <div class="doc-init"><?= mb_strtoupper(mb_substr($doc['name'],0,1)) ?></div>
                  <div class="doc-name"><?= h($doc['name']) ?></div>
                </div>
              </td>
              <td><span class="doc-spec"><?= h($doc['speciality']) ?></span></td>
              <td><span class="fee-val">৳<?= number_format($doc['fee']) ?></span></td>
              <td><span class="appt-num"><?= $doc['appt_count'] ?></span></td>
              <td><span class="earned-val">৳<?= number_format($doc['earned']) ?></span></td>
              <td style="padding-right:24px">
                <span class="fee-val">৳<?= $doc['appt_count'] > 0 ? number_format($doc['earned'] / $doc['appt_count']) : 0 ?></span>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Recent Transactions -->
  <div class="section-label" style="animation-delay:.45s">সাম্প্রতিক লেনদেন</div>
  <div class="rank-card" style="animation-delay:.3s">
    <div class="rank-card-head">
      <div class="rank-title">
        <i class="fa-solid fa-receipt" style="color:var(--blue)"></i>
        সর্বশেষ ট্রানজেকশন
      </div>
      <a href="?export=csv&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>&csrf_token=<?= csrf_token() ?>" class="btn-export" style="font-size:.8rem;padding:6px 16px;">
        <i class="fa-solid fa-download"></i> সব এক্সপোর্ট
      </a>
    </div>
    <div class="txn-table-wrap">
      <table class="rp-table">
        <thead>
          <tr>
            <th style="padding-left:24px">Txn ID</th>
            <th>রোগী</th>
            <th>ডাক্তার</th>
            <th>বিশেষত্ব</th>
            <th>পরিমাণ</th>
            <th>পদ্ধতি</th>
            <th>স্ট্যাটাস</th>
            <th style="padding-right:24px">তারিখ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentTxn)): ?>
            <tr>
              <td colspan="8">
                <div class="empty-state">
                  <i class="fa-solid fa-receipt"></i>
                  <p>এই সময়ে কোনো ট্রানজেকশন নেই</p>
                </div>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($recentTxn as $i => $txn): ?>
            <tr style="animation-delay:<?= $i * .03 ?>s">
              <td style="padding-left:24px">
                <span class="txn-id"><?= h(substr($txn['transaction_id'] ?? 'N/A', 0, 12)) ?>…</span>
              </td>
              <td><span style="font-family:var(--font-bn);font-weight:600;font-size:.88rem"><?= h($txn['patient_name']) ?></span></td>
              <td><span style="font-family:var(--font-bn);font-size:.88rem">ডা. <?= h($txn['doctor_name']) ?></span></td>
              <td><span class="spec-badge"><?= h($txn['speciality']) ?></span></td>
              <td><span class="txn-amt">৳<?= number_format($txn['amount'], 2) ?></span></td>
              <td><span class="method-badge"><?= h($txn['method'] ?? '—') ?></span></td>
              <td>
                <?php
                $st = $txn['status'] ?? '';
                $stLabel = match($st) {
                  'paid'     => 'পরিশোধিত',
                  'pending'  => 'অপেক্ষমাণ',
                  'failed'   => 'ব্যর্থ',
                  'refunded' => 'ফেরত',
                  default    => $st
                };
                ?>
                <span class="badge-status <?= $st ?>"><?= $stLabel ?></span>
              </td>
              <td style="padding-right:24px">
                <span class="txn-date"><?= $txn['paid_at'] ? date('d M Y', strtotime($txn['paid_at'])) : '—' ?></span>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div><!-- /rp-wrap -->

<?php include '../partials/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ── Chart.js Global Defaults ──
Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
Chart.defaults.color = '#64748b';

const gridColor = '#f0f4fb';
const tickFont  = { size: 11, weight: '500' };

// ── Revenue Line Chart ──
<?php if (!empty($dailyRevenue)): ?>
new Chart(document.getElementById('revenueChart'), {
  type: 'line',
  data: {
    labels: <?= $chartDates ?>,
    datasets: [{
      data: <?= $chartRevenue ?>,
      borderColor: '#1a56db',
      backgroundColor: (ctx) => {
        const gradient = ctx.chart.ctx.createLinearGradient(0, 0, 0, 280);
        gradient.addColorStop(0, 'rgba(26,86,219,.18)');
        gradient.addColorStop(1, 'rgba(26,86,219,.01)');
        return gradient;
      },
      fill: true,
      tension: 0.45,
      pointRadius: 4,
      pointBackgroundColor: '#fff',
      pointBorderColor: '#1a56db',
      pointBorderWidth: 2,
      pointHoverRadius: 7,
      borderWidth: 2.5
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false }, tooltip: {
      backgroundColor: '#0c1527',
      titleColor: '#94a3b8',
      bodyColor: '#fff',
      padding: 12,
      cornerRadius: 10,
      callbacks: { label: ctx => ' ৳' + ctx.parsed.y.toLocaleString() }
    }},
    scales: {
      x: { grid: { display: false }, ticks: { font: tickFont } },
      y: { grid: { color: gridColor }, ticks: { font: tickFont, callback: v => '৳' + v.toLocaleString() } }
    }
  }
});
<?php endif; ?>

// ── Appointments Bar Chart ──
<?php if (!empty($dailyAppts)): ?>
new Chart(document.getElementById('apptChart'), {
  type: 'bar',
  data: {
    labels: <?= $chartApptDates ?>,
    datasets: [{
      data: <?= $chartApptCnt ?>,
      backgroundColor: (ctx) => {
        const g = ctx.chart.ctx.createLinearGradient(0,0,0,160);
        g.addColorStop(0, 'rgba(5,150,105,.85)');
        g.addColorStop(1, 'rgba(5,150,105,.4)');
        return g;
      },
      borderRadius: 8,
      borderSkipped: false
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false }, tooltip: {
      backgroundColor: '#0c1527',
      bodyColor: '#fff',
      padding: 10, cornerRadius: 10,
      callbacks: { label: ctx => ' ' + ctx.parsed.y + ' টি' }
    }},
    scales: {
      x: { grid: { display: false }, ticks: { font: tickFont } },
      y: { grid: { color: gridColor }, ticks: { font: tickFont, stepSize: 1 } }
    }
  }
});
<?php endif; ?>

// ── Speciality Horizontal Bar ──
<?php if (!empty($bySpeciality)): ?>
new Chart(document.getElementById('specChart'), {
  type: 'bar',
  data: {
    labels: <?= $specLabels ?>,
    datasets: [{
      data: <?= $specRevenue ?>,
      backgroundColor: ['#1a56db','#059669','#7c3aed','#d97706','#e11d48','#0891b2','#db2777','#16a34a'],
      borderRadius: 7,
      borderSkipped: false
    }]
  },
  options: {
    indexAxis: 'y',
    responsive: true,
    plugins: { legend: { display: false }, tooltip: {
      backgroundColor: '#0c1527',
      bodyColor: '#fff',
      padding: 10, cornerRadius: 10,
      callbacks: { label: ctx => ' ৳' + ctx.parsed.x.toLocaleString() }
    }},
    scales: {
      x: { grid: { color: gridColor }, ticks: { font: tickFont, callback: v => '৳' + v.toLocaleString() } },
      y: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } }
    }
  }
});
<?php endif; ?>

// ── Payment Doughnut ──
<?php if (!empty($payMethods)): ?>
new Chart(document.getElementById('payChart'), {
  type: 'doughnut',
  data: {
    labels: <?= $payLabels ?>,
    datasets: [{
      data: <?= $payCounts ?>,
      backgroundColor: ['#fbbf24','#1a56db','#7c3aed','#059669','#e11d48','#0891b2'],
      borderWidth: 3,
      borderColor: '#ffffff',
      hoverOffset: 6
    }]
  },
  options: {
    responsive: true,
    cutout: '65%',
    plugins: {
      legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' }, padding: 14, usePointStyle: true, pointStyleWidth: 10 }},
      tooltip: {
        backgroundColor: '#0c1527',
        bodyColor: '#fff',
        padding: 10, cornerRadius: 10,
        callbacks: { label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + ' টি' }
      }
    }
  }
});
<?php endif; ?>

// Flash auto-hide
document.querySelectorAll('.rp-flash').forEach(el => {
  setTimeout(() => {
    el.style.transition = 'all .4s ease';
    el.style.opacity = '0';
    el.style.transform = 'translateY(-8px)';
    setTimeout(() => el.remove(), 400);
  }, 4000);
});

// Progress bars animate on load
window.addEventListener('load', () => {
  document.querySelectorAll('.prog-fill').forEach(el => {
    const w = el.style.width;
    el.style.width = '0%';
    requestAnimationFrame(() => { el.style.width = w; });
  });
});
</script>
</body>
</html>