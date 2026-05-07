<?php
// ============================================================
//  MediConnect BD — Patient Medical History (Redesigned)
//  File : app/views/patient/history.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';

require_login();
require_role(ROLE_PATIENT);

$patientId = (int)$_SESSION['user_id'];
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = PRESCRIPTIONS_PER_PAGE;
$offset    = ($page - 1) * $perPage;

// Prescriptions
$total = (int) db_value("SELECT COUNT(*) FROM prescriptions WHERE patient_id = ?", [$patientId]);
$totalPages = max(1, (int) ceil($total / $perPage));

$prescriptions = db_rows(
    "SELECT p.id, p.diagnosis, p.medicines, p.advice, p.follow_up_date,
            p.pdf_path, p.created_at,
            du.name AS doctor_name, du.avatar AS doctor_avatar,
            d.speciality, d.bmdc_reg_number,
            a.appt_date, a.appt_type
     FROM prescriptions p
     JOIN doctors d ON p.doctor_id = d.id
     JOIN users du ON d.user_id = du.id
     JOIN appointments a ON p.appointment_id = a.id
     WHERE p.patient_id = ?
     ORDER BY p.created_at DESC
     LIMIT ? OFFSET ?",
    [$patientId, $perPage, $offset]
);

// Past appointments
$pastAppts = db_rows(
    "SELECT a.id, a.appt_date, a.appt_time, a.appt_type, a.status, a.chief_complaint,
            du.name AS doctor_name, du.avatar AS doctor_avatar, d.speciality,
            py.amount, py.status AS pay_status,
            (SELECT COUNT(*) FROM prescriptions WHERE appointment_id = a.id) AS has_presc
     FROM appointments a
     JOIN doctors d ON a.doctor_id = d.id
     JOIN users du ON d.user_id = du.id
     LEFT JOIN payments py ON py.appointment_id = a.id
     WHERE a.patient_id = ? AND a.status IN ('completed','cancelled','no_show')
     ORDER BY a.appt_date DESC
     LIMIT 10",
    [$patientId]
);

// Patient health record
$record = db_row("SELECT * FROM patient_records WHERE patient_id = ?", [$patientId]);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medical History — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">

<style>
/* ================================================================
   HISTORY PAGE — PREMIUM REDESIGN
   ================================================================ */

:root {
  --brand-blue:    #1a6bff;
  --brand-teal:    #00c2a8;
  --brand-purple:  #7c3aed;
  --brand-rose:    #f43f5e;
  --brand-amber:   #f59e0b;

  --bg-canvas:     #f0f4ff;
  --card-white:    #ffffff;
  --card-surface:  #f8faff;
  --text-dark:     #0f172a;
  --text-mid:      #334155;
  --text-soft:     #64748b;
  --text-pale:     #94a3b8;
  --border-line:   #e2e8f0;
  --border-faint:  #f1f5f9;

  --shadow-xs:  0 1px 3px rgba(0,0,0,0.05);
  --shadow-sm:  0 4px 12px rgba(0,0,0,0.06);
  --shadow-md:  0 8px 24px rgba(0,0,0,0.09);
  --shadow-lg:  0 16px 48px rgba(0,0,0,0.12);
  --shadow-blue: 0 8px 24px rgba(26,107,255,0.20);

  --r-sm:  8px;
  --r-md:  14px;
  --r-lg:  20px;
  --r-xl:  28px;

  --ease: cubic-bezier(0.22, 0.61, 0.36, 1);
}

body { background: var(--bg-canvas); font-family: 'Hind Siliguri', 'Plus Jakarta Sans', sans-serif; }

/* ── PAGE HEADER ── */
.history-header {
  background: linear-gradient(135deg, #0f172a 0%, #1a337a 60%, #1a6bff 100%);
  position: relative;
  overflow: hidden;
  padding: 48px 0 56px;
  margin-bottom: -24px;
}
.history-header::before {
  content: '';
  position: absolute;
  inset: 0;
  background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
  pointer-events: none;
}
.history-header::after {
  content: '';
  position: absolute;
  bottom: -2px; left: 0; right: 0;
  height: 48px;
  background: var(--bg-canvas);
  clip-path: ellipse(55% 100% at 50% 100%);
}
.history-header .glow-orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(80px);
  pointer-events: none;
}
.history-header .orb-1 {
  width: 320px; height: 320px;
  background: rgba(26,107,255,0.35);
  top: -80px; right: -60px;
}
.history-header .orb-2 {
  width: 200px; height: 200px;
  background: rgba(0,194,168,0.25);
  bottom: -40px; left: 10%;
}
.history-header .container { position: relative; z-index: 2; }

.page-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: rgba(255,255,255,0.12);
  backdrop-filter: blur(8px);
  border: 1px solid rgba(255,255,255,0.2);
  color: rgba(255,255,255,0.9);
  font-size: 0.78rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  padding: 6px 14px;
  border-radius: 30px;
  margin-bottom: 16px;
}
.page-eyebrow i { color: var(--brand-teal); }

.page-title-main {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: clamp(1.8rem, 4vw, 2.6rem);
  font-weight: 800;
  color: #fff;
  line-height: 1.2;
  margin-bottom: 8px;
}
.page-title-main span { color: var(--brand-teal); }

.page-subtitle {
  font-size: 0.95rem;
  color: rgba(255,255,255,0.6);
  margin: 0;
}

.btn-back-header {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: rgba(255,255,255,0.12);
  backdrop-filter: blur(8px);
  border: 1px solid rgba(255,255,255,0.25);
  color: rgba(255,255,255,0.9);
  font-size: 0.875rem;
  font-weight: 600;
  padding: 9px 18px;
  border-radius: 30px;
  text-decoration: none;
  transition: all 0.25s var(--ease);
}
.btn-back-header:hover {
  background: rgba(255,255,255,0.22);
  color: #fff;
  transform: translateX(-3px);
}

/* ── STATS STRIP ── */
.stats-strip {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 28px;
}
.stat-pill {
  background: var(--card-white);
  border-radius: var(--r-lg);
  padding: 18px 20px;
  display: flex;
  align-items: center;
  gap: 14px;
  box-shadow: var(--shadow-sm);
  border: 1px solid var(--border-line);
  transition: transform 0.25s var(--ease), box-shadow 0.25s;
  animation: fadeUp 0.5s var(--ease) both;
}
.stat-pill:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
.stat-pill:nth-child(1) { animation-delay: 0.05s; }
.stat-pill:nth-child(2) { animation-delay: 0.10s; }
.stat-pill:nth-child(3) { animation-delay: 0.15s; }
.stat-pill:nth-child(4) { animation-delay: 0.20s; }

.stat-icon {
  width: 44px; height: 44px;
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  font-size: 1.1rem;
  flex-shrink: 0;
}
.stat-icon.blue   { background: #eff6ff; color: var(--brand-blue); }
.stat-icon.teal   { background: #f0fdfb; color: var(--brand-teal); }
.stat-icon.purple { background: #f5f3ff; color: var(--brand-purple); }
.stat-icon.rose   { background: #fff1f2; color: var(--brand-rose); }

.stat-value {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 1.4rem;
  font-weight: 800;
  color: var(--text-dark);
  line-height: 1;
  margin-bottom: 3px;
}
.stat-label {
  font-size: 0.75rem;
  color: var(--text-soft);
  font-weight: 500;
}

/* ── HEALTH CARD ── */
.health-card {
  background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%);
  border: 1px solid var(--border-line);
  border-radius: var(--r-xl);
  padding: 28px 32px;
  margin-bottom: 28px;
  box-shadow: var(--shadow-sm);
  position: relative;
  overflow: hidden;
  animation: fadeUp 0.5s var(--ease) 0.1s both;
}
.health-card::before {
  content: '';
  position: absolute;
  left: 0; top: 0; bottom: 0;
  width: 5px;
  background: linear-gradient(180deg, var(--brand-rose), var(--brand-purple));
  border-radius: 4px 0 0 4px;
}
.health-card-title {
  display: flex;
  align-items: center;
  gap: 10px;
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 700;
  font-size: 1.0rem;
  color: var(--text-dark);
  margin-bottom: 22px;
}
.health-card-title .badge-live {
  background: #fee2e2;
  color: var(--brand-rose);
  font-size: 0.65rem;
  font-weight: 700;
  padding: 3px 8px;
  border-radius: 20px;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.health-metric {
  background: var(--card-surface);
  border: 1px solid var(--border-faint);
  border-radius: var(--r-md);
  padding: 16px 20px;
  transition: all 0.2s;
}
.health-metric:hover { border-color: var(--brand-blue); box-shadow: 0 0 0 3px rgba(26,107,255,0.06); }
.health-metric .metric-icon {
  width: 36px; height: 36px;
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  font-size: 0.9rem;
  margin-bottom: 12px;
}
.health-metric .metric-label {
  font-size: 0.72rem;
  color: var(--text-soft);
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.07em;
  margin-bottom: 5px;
}
.health-metric .metric-value {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 700;
  font-size: 1.05rem;
  color: var(--text-dark);
}
.health-metric .metric-empty {
  font-weight: 400;
  font-size: 0.95rem;
  color: var(--text-pale);
}

/* ── TAB NAVIGATION ── */
.history-tabs {
  display: flex;
  gap: 6px;
  background: var(--card-white);
  border: 1px solid var(--border-line);
  border-radius: var(--r-lg);
  padding: 6px;
  margin-bottom: 24px;
  box-shadow: var(--shadow-xs);
  animation: fadeUp 0.5s var(--ease) 0.2s both;
}
.history-tab {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 11px 20px;
  border-radius: var(--r-md);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  border: none;
  background: transparent;
  color: var(--text-soft);
  transition: all 0.25s var(--ease);
}
.history-tab .tab-count {
  background: var(--border-line);
  color: var(--text-soft);
  font-size: 0.72rem;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 30px;
  transition: all 0.25s;
}
.history-tab.active {
  background: linear-gradient(135deg, var(--brand-blue), #3b82f6);
  color: #fff;
  box-shadow: var(--shadow-blue);
}
.history-tab.active .tab-count {
  background: rgba(255,255,255,0.25);
  color: #fff;
}
.history-tab:not(.active):hover { background: var(--card-surface); color: var(--text-dark); }

/* ── PRESCRIPTION CARDS ── */
.presc-card {
  background: var(--card-white);
  border: 1px solid var(--border-line);
  border-radius: var(--r-xl);
  overflow: hidden;
  margin-bottom: 16px;
  box-shadow: var(--shadow-sm);
  transition: all 0.3s var(--ease);
  animation: fadeUp 0.5s var(--ease) both;
}
.presc-card:hover { box-shadow: var(--shadow-md); transform: translateY(-2px); border-color: #c7d7ff; }

.presc-card-header {
  padding: 22px 26px 18px;
  border-bottom: 1px solid var(--border-faint);
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
}
.doctor-avatar-wrap {
  position: relative;
  flex-shrink: 0;
}
.doctor-avatar-wrap img {
  width: 52px; height: 52px;
  border-radius: 14px;
  object-fit: cover;
  border: 2px solid var(--border-line);
}
.avatar-badge {
  position: absolute;
  bottom: -4px; right: -4px;
  width: 20px; height: 20px;
  border-radius: 50%;
  background: var(--brand-teal);
  border: 2px solid #fff;
  display: flex; align-items: center; justify-content: center;
  font-size: 0.55rem;
  color: #fff;
}

.doctor-info .doctor-name {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 700;
  font-size: 1.0rem;
  color: var(--text-dark);
  margin-bottom: 3px;
}
.doctor-info .doctor-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  font-size: 0.78rem;
  color: var(--text-soft);
}
.doctor-info .meta-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  background: var(--card-surface);
  border: 1px solid var(--border-line);
  border-radius: 20px;
  padding: 2px 10px;
}
.doctor-info .meta-chip i { font-size: 0.65rem; color: var(--brand-blue); }

.presc-actions { display: flex; gap: 8px; flex-shrink: 0; }
.btn-view-presc {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--brand-blue);
  color: #fff;
  font-size: 0.82rem;
  font-weight: 600;
  padding: 8px 16px;
  border-radius: 30px;
  text-decoration: none;
  transition: all 0.2s;
  border: none;
}
.btn-view-presc:hover { background: #0a58ca; color: #fff; transform: translateY(-1px); box-shadow: var(--shadow-blue); }
.btn-dl-presc {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--card-surface);
  color: var(--brand-teal);
  font-size: 0.82rem;
  font-weight: 600;
  padding: 8px 16px;
  border-radius: 30px;
  text-decoration: none;
  transition: all 0.2s;
  border: 1px solid #b2f0e8;
}
.btn-dl-presc:hover { background: #f0fdfb; color: #008f78; }

.presc-card-body {
  padding: 22px 26px;
  display: grid;
  grid-template-columns: 1fr 1fr auto;
  gap: 16px;
}

.info-block {
  background: var(--card-surface);
  border: 1px solid var(--border-faint);
  border-radius: var(--r-md);
  padding: 16px 18px;
}
.info-block .info-label {
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--text-pale);
  margin-bottom: 10px;
  display: flex;
  align-items: center;
  gap: 6px;
}
.info-block .info-label i { font-size: 0.75rem; }
.info-block .info-text {
  font-size: 0.9rem;
  font-weight: 600;
  color: var(--text-dark);
}

.med-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 5px 0;
  font-size: 0.85rem;
}
.med-item + .med-item { border-top: 1px solid var(--border-faint); }
.med-dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  background: var(--brand-blue);
  flex-shrink: 0;
}
.med-name { font-weight: 600; color: var(--text-dark); }
.med-dose { font-size: 0.78rem; color: var(--text-soft); }

.followup-block {
  background: linear-gradient(135deg, #fffbeb, #fef3c7);
  border: 1px solid #fde68a;
  border-radius: var(--r-md);
  padding: 16px 18px;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  justify-content: center;
  min-width: 140px;
}
.followup-block .fu-label {
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #92400e;
  margin-bottom: 8px;
  display: flex; align-items: center; gap: 5px;
}
.followup-block .fu-date {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 0.95rem;
  font-weight: 700;
  color: #78350f;
  line-height: 1.3;
}

/* ── EMPTY STATE ── */
.empty-state {
  background: var(--card-white);
  border: 1px solid var(--border-line);
  border-radius: var(--r-xl);
  padding: 64px 32px;
  text-align: center;
  box-shadow: var(--shadow-sm);
  animation: fadeUp 0.5s var(--ease) both;
}
.empty-icon {
  width: 88px; height: 88px;
  border-radius: 24px;
  background: var(--card-surface);
  border: 1px dashed var(--border-line);
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 20px;
  font-size: 2rem;
  color: var(--text-pale);
}
.empty-title {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-weight: 700;
  font-size: 1.1rem;
  color: var(--text-dark);
  margin-bottom: 8px;
}
.empty-sub { font-size: 0.9rem; color: var(--text-soft); margin-bottom: 24px; }
.btn-cta-primary {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: linear-gradient(135deg, var(--brand-blue), #3b82f6);
  color: #fff;
  font-weight: 700;
  font-size: 0.9rem;
  padding: 12px 28px;
  border-radius: 30px;
  text-decoration: none;
  transition: all 0.25s;
  box-shadow: var(--shadow-blue);
}
.btn-cta-primary:hover { transform: translateY(-2px); box-shadow: 0 12px 32px rgba(26,107,255,0.28); color: #fff; }

/* ── APPOINTMENTS TABLE ── */
.appt-table-wrap {
  background: var(--card-white);
  border: 1px solid var(--border-line);
  border-radius: var(--r-xl);
  overflow: hidden;
  box-shadow: var(--shadow-sm);
  animation: fadeUp 0.5s var(--ease) both;
}
.appt-table {
  width: 100%;
  border-collapse: collapse;
  margin: 0;
}
.appt-table thead th {
  background: var(--card-surface);
  border-bottom: 1px solid var(--border-line);
  font-size: 0.72rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--text-soft);
  padding: 14px 20px;
  white-space: nowrap;
}
.appt-table tbody tr {
  border-bottom: 1px solid var(--border-faint);
  transition: background 0.15s;
}
.appt-table tbody tr:last-child { border-bottom: none; }
.appt-table tbody tr:hover { background: #f8faff; }
.appt-table td { padding: 16px 20px; vertical-align: middle; }

.doctor-cell {
  display: flex;
  align-items: center;
  gap: 12px;
}
.doctor-cell img {
  width: 40px; height: 40px;
  border-radius: 10px;
  object-fit: cover;
  border: 1px solid var(--border-line);
  flex-shrink: 0;
}
.doctor-cell .doc-name { font-weight: 700; font-size: 0.88rem; color: var(--text-dark); }
.doctor-cell .doc-spec { font-size: 0.75rem; color: var(--text-soft); }

.appt-type-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 4px 12px;
  border-radius: 20px;
}
.appt-type-badge.online  { background: #eff6ff; color: var(--brand-blue); }
.appt-type-badge.offline { background: #f5f3ff; color: var(--brand-purple); }

.status-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 4px 12px;
  border-radius: 20px;
}
.status-badge.completed { background: #f0fdf4; color: #15803d; }
.status-badge.cancelled { background: #fff1f2; color: #be123c; }
.status-badge.no_show   { background: #f8fafc; color: var(--text-soft); }
.status-dot {
  width: 6px; height: 6px;
  border-radius: 50%;
}
.completed .status-dot { background: #16a34a; }
.cancelled .status-dot { background: #e11d48; }
.no_show   .status-dot { background: #94a3b8; }

.fee-text { font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 700; font-size: 0.9rem; color: var(--text-dark); }

.btn-presc-view {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: var(--card-surface);
  color: var(--brand-blue);
  font-size: 0.78rem;
  font-weight: 600;
  padding: 6px 14px;
  border-radius: 20px;
  border: 1px solid #c7d7ff;
  text-decoration: none;
  transition: all 0.2s;
}
.btn-presc-view:hover { background: #eff6ff; color: #0a58ca; }

/* ── PAGINATION ── */
.history-pagination {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 6px;
  margin-top: 28px;
}
.page-btn {
  width: 38px; height: 38px;
  border-radius: 10px;
  border: 1px solid var(--border-line);
  background: var(--card-white);
  color: var(--text-mid);
  font-size: 0.875rem;
  font-weight: 600;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.2s;
}
.page-btn:hover { border-color: var(--brand-blue); color: var(--brand-blue); background: #eff6ff; }
.page-btn.active { background: var(--brand-blue); color: #fff; border-color: var(--brand-blue); box-shadow: var(--shadow-blue); }

/* ── NAVBAR BRAND FIX ── */
.navbar-brand {
  background: none !important;
  -webkit-background-clip: unset !important;
  -webkit-text-fill-color: unset !important;
  background-clip: unset !important;
  color: var(--brand-blue) !important;
  font-family: 'Plus Jakarta Sans', 'Poppins', sans-serif !important;
  font-weight: 800 !important;
  font-size: 1.2rem !important;
  display: flex !important;
  align-items: center !important;
  gap: 10px !important;
  text-decoration: none !important;
}
.navbar-brand .brand-icon {
  width: 38px !important;
  height: 38px !important;
  background: linear-gradient(135deg, #1a6bff, #0a58ca) !important;
  border-radius: 10px !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  flex-shrink: 0 !important;
  box-shadow: 0 4px 12px rgba(26,107,255,0.30) !important;
}
.navbar-brand .brand-icon i {
  font-size: 1rem !important;
  color: #ffffff !important;
  -webkit-text-fill-color: #ffffff !important;
}
.navbar-brand span {
  background: linear-gradient(135deg, #1a6bff, #0a58ca) !important;
  -webkit-background-clip: text !important;
  -webkit-text-fill-color: transparent !important;
  background-clip: text !important;
}

/* ── ANIMATIONS ── */
@keyframes fadeUp {
  from { opacity: 0; transform: translateY(16px); }
  to   { opacity: 1; transform: translateY(0); }
}

/* ── RESPONSIVE ── */
@media (max-width: 991px) {
  .stats-strip { grid-template-columns: repeat(2, 1fr); }
  .presc-card-body { grid-template-columns: 1fr 1fr; }
  .followup-block { grid-column: span 2; }
}

@media (max-width: 767px) {
  .history-header { padding: 36px 0 48px; }
  .page-title-main { font-size: 1.6rem; }
  .stats-strip { grid-template-columns: repeat(2, 1fr); gap: 8px; }
  .stat-pill { padding: 14px 16px; gap: 10px; }
  .stat-value { font-size: 1.2rem; }

  .health-card { padding: 20px 20px 20px 26px; }

  .history-tab { font-size: 0.82rem; padding: 10px 12px; }
  .history-tab span:not(.tab-count) { display: none; }

  .presc-card-header { flex-direction: column; gap: 14px; }
  .presc-card-header .presc-actions { width: 100%; }
  .presc-card-header .presc-actions a { flex: 1; justify-content: center; }
  .presc-card-body { grid-template-columns: 1fr; }
  .followup-block { grid-column: auto; }

  .appt-table thead th:nth-child(3),
  .appt-table thead th:nth-child(5) { display: none; }
  .appt-table tbody td:nth-child(3),
  .appt-table tbody td:nth-child(5) { display: none; }
  .appt-table td { padding: 12px 14px; }
}

@media (max-width: 480px) {
  .stats-strip { grid-template-columns: 1fr 1fr; }
  .presc-actions { flex-direction: column; }
  .page-title-main { font-size: 1.35rem; }
}
</style>
</head>
<body>

<?php include '../partials/navbar.php'; ?>

<!-- ── PAGE HEADER ── -->
<div class="history-header">
  <div class="glow-orb orb-1"></div>
  <div class="glow-orb orb-2"></div>
  <div class="container">
    <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
      <div>
        <div class="page-eyebrow">
          <i class="fa-solid fa-clock-rotate-left"></i>
          Medical Records
        </div>
        <h1 class="page-title-main">
          আপনার <span>স্বাস্থ্য ইতিহাস</span>
        </h1>
        <p class="page-subtitle">আপনার সকল prescription ও appointment এর সম্পূর্ণ তথ্য</p>
      </div>
      <a href="<?= APP_URL ?>/app/views/patient/dashboard.php" class="btn-back-header">
        <i class="fa-solid fa-arrow-left"></i> Dashboard
      </a>
    </div>
  </div>
</div>

<!-- ── MAIN CONTENT ── -->
<div class="container py-4" style="padding-top: 32px !important;">

  <!-- Stats Strip -->
  <div class="stats-strip">
    <div class="stat-pill">
      <div class="stat-icon blue"><i class="fa-solid fa-file-prescription"></i></div>
      <div>
        <div class="stat-value"><?= $total ?></div>
        <div class="stat-label">মোট Prescription</div>
      </div>
    </div>
    <div class="stat-pill">
      <div class="stat-icon teal"><i class="fa-solid fa-calendar-check"></i></div>
      <div>
        <div class="stat-value"><?= count($pastAppts) ?></div>
        <div class="stat-label">Past Appointments</div>
      </div>
    </div>
    <div class="stat-pill">
      <div class="stat-icon purple"><i class="fa-solid fa-user-doctor"></i></div>
      <div>
        <div class="stat-value"><?= count(array_unique(array_column($pastAppts, 'doctor_name'))) ?></div>
        <div class="stat-label">ডাক্তার দেখানো হয়েছে</div>
      </div>
    </div>
    <div class="stat-pill">
      <div class="stat-icon rose"><i class="fa-solid fa-heart-pulse"></i></div>
      <div>
        <div class="stat-value"><?= $record ? ($record['weight_kg'] ?? '—') : '—' ?></div>
        <div class="stat-label">ওজন (kg)</div>
      </div>
    </div>
  </div>

  <!-- Health Record Card -->
  <?php if ($record): ?>
  <div class="health-card">
    <div class="health-card-title">
      <i class="fa-solid fa-heart-pulse text-danger"></i>
      স্বাস্থ্য তথ্য
      <span class="badge-live">Live</span>
    </div>
    <div class="row g-3">
      <div class="col-6 col-md-2">
        <div class="health-metric">
          <div class="metric-icon" style="background:#eff6ff; color:#1a6bff;"><i class="fa-solid fa-weight-scale"></i></div>
          <div class="metric-label">ওজন</div>
          <div class="metric-value">
            <?= $record['weight_kg'] ? '<span>' . $record['weight_kg'] . '</span> <small style="font-weight:500;color:var(--text-soft);">kg</small>' : '<span class="metric-empty">—</span>' ?>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-2">
        <div class="health-metric">
          <div class="metric-icon" style="background:#f0fdfb; color:#00c2a8;"><i class="fa-solid fa-ruler-vertical"></i></div>
          <div class="metric-label">উচ্চতা</div>
          <div class="metric-value">
            <?= $record['height_cm'] ? '<span>' . $record['height_cm'] . '</span> <small style="font-weight:500;color:var(--text-soft);">cm</small>' : '<span class="metric-empty">—</span>' ?>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="health-metric">
          <div class="metric-icon" style="background:#fff1f2; color:#f43f5e;"><i class="fa-solid fa-triangle-exclamation"></i></div>
          <div class="metric-label">অ্যালার্জি</div>
          <div class="metric-value">
            <?= $record['allergies'] ? h($record['allergies']) : '<span class="metric-empty">তথ্য নেই</span>' ?>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="health-metric">
          <div class="metric-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="fa-solid fa-notes-medical"></i></div>
          <div class="metric-label">দীর্ঘমেয়াদী রোগ</div>
          <div class="metric-value">
            <?= $record['chronic_diseases'] ? h($record['chronic_diseases']) : '<span class="metric-empty">তথ্য নেই</span>' ?>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-2">
        <div class="health-metric">
          <div class="metric-icon" style="background:#fff7ed; color:#f59e0b;"><i class="fa-solid fa-pills"></i></div>
          <div class="metric-label">চলমান ওষুধ</div>
          <div class="metric-value" style="font-size:0.85rem;">
            <?= $record['current_meds'] ? h($record['current_meds']) : '<span class="metric-empty">তথ্য নেই</span>' ?>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Tab Navigation -->
  <div class="history-tabs" role="tablist">
    <button class="history-tab active" id="tab-presc-btn" onclick="switchTab('prescriptions')" role="tab">
      <i class="fa-solid fa-file-prescription"></i>
      <span>Prescriptions</span>
      <span class="tab-count"><?= $total ?></span>
    </button>
    <button class="history-tab" id="tab-appt-btn" onclick="switchTab('appointments')" role="tab">
      <i class="fa-solid fa-calendar-check"></i>
      <span>Past Appointments</span>
      <span class="tab-count"><?= count($pastAppts) ?></span>
    </button>
  </div>

  <!-- Prescriptions Tab -->
  <div id="tab-prescriptions">
    <?php if (empty($prescriptions)): ?>
      <div class="empty-state">
        <div class="empty-icon"><i class="fa-solid fa-file-medical"></i></div>
        <div class="empty-title">কোনো Prescription নেই</div>
        <p class="empty-sub">এখনো কোনো ডাক্তার Prescription দেননি।<br>Appointment নিন এবং চিকিৎসা শুরু করুন।</p>
        <a href="<?= APP_URL ?>/public/doctors.php" class="btn-cta-primary">
          <i class="fa-solid fa-calendar-plus"></i> Appointment নিন
        </a>
      </div>
    <?php else: ?>
      <?php foreach ($prescriptions as $i => $presc):
        $meds = json_decode($presc['medicines'], true) ?? [];
      ?>
      <div class="presc-card" style="animation-delay: <?= $i * 0.07 ?>s">
        <div class="presc-card-header">
          <div class="d-flex align-items-center gap-3">
            <div class="doctor-avatar-wrap">
              <img src="<?= AVATAR_URL ?>/<?= h($presc['doctor_avatar'] ?? 'default-avatar.png') ?>" alt="">
              <div class="avatar-badge"><i class="fa-solid fa-check"></i></div>
            </div>
            <div class="doctor-info">
              <div class="doctor-name">Dr. <?= h($presc['doctor_name']) ?></div>
              <div class="doctor-meta">
                <span class="meta-chip"><i class="fa-solid fa-stethoscope"></i> <?= h($presc['speciality']) ?></span>
                <span class="meta-chip"><i class="fa-solid fa-id-card"></i> <?= h($presc['bmdc_reg_number']) ?></span>
                <span class="meta-chip"><i class="fa-regular fa-calendar"></i> <?= date('d M Y', strtotime($presc['created_at'])) ?></span>
                <span class="meta-chip">
                  <i class="fa-solid fa-<?= $presc['appt_type'] === 'online' ? 'video' : 'hospital' ?>"></i>
                  <?= $presc['appt_type'] === 'online' ? 'Online' : 'সরাসরি' ?>
                </span>
              </div>
            </div>
          </div>
          <div class="presc-actions">
            <a href="<?= APP_URL ?>/app/views/patient/prescription-view.php?id=<?= $presc['id'] ?>" class="btn-view-presc">
              <i class="fa-solid fa-eye"></i> দেখুন
            </a>
            <?php if ($presc['pdf_path']): ?>
            <a href="<?= APP_URL ?>/<?= h($presc['pdf_path']) ?>" class="btn-dl-presc" download>
              <i class="fa-solid fa-download"></i> PDF
            </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="presc-card-body">
          <!-- Diagnosis -->
          <div class="info-block">
            <div class="info-label" style="color: #6d28d9;"><i class="fa-solid fa-stethoscope" style="color:#7c3aed;"></i> Diagnosis</div>
            <div class="info-text"><?= h($presc['diagnosis']) ?></div>
          </div>

          <!-- Medicines -->
          <div class="info-block">
            <div class="info-label" style="color: #0369a1;"><i class="fa-solid fa-pills" style="color:#0ea5e9;"></i> ওষুধ (<?= count($meds) ?>টি)</div>
            <?php foreach (array_slice($meds, 0, 3) as $med): ?>
            <div class="med-item">
              <div class="med-dot"></div>
              <div>
                <span class="med-name"><?= h($med['name']) ?></span>
                <?php if (!empty($med['dose'])): ?>
                  <span class="med-dose"> — <?= h($med['dose']) ?></span>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
            <?php if (count($meds) > 3): ?>
              <div style="font-size:0.75rem; color:var(--text-pale); margin-top:6px;">
                +<?= count($meds) - 3 ?>টি আরো ওষুধ আছে...
              </div>
            <?php endif; ?>
          </div>

          <!-- Follow-up -->
          <?php if ($presc['follow_up_date']): ?>
          <div class="followup-block">
            <div class="fu-label"><i class="fa-regular fa-calendar-check"></i> Follow-up</div>
            <div class="fu-date"><?= date('d M', strtotime($presc['follow_up_date'])) ?><br><?= date('Y', strtotime($presc['follow_up_date'])) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- Pagination -->
      <?php if ($totalPages > 1): ?>
      <div class="history-pagination">
        <?php if ($page > 1): ?>
          <a href="?page=<?= $page - 1 ?>" class="page-btn"><i class="fa-solid fa-chevron-left" style="font-size:0.75rem;"></i></a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <a href="?page=<?= $p ?>" class="page-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
          <a href="?page=<?= $page + 1 ?>" class="page-btn"><i class="fa-solid fa-chevron-right" style="font-size:0.75rem;"></i></a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- Appointments Tab -->
  <div id="tab-appointments" style="display:none;">
    <?php if (empty($pastAppts)): ?>
      <div class="empty-state">
        <div class="empty-icon"><i class="fa-solid fa-calendar-xmark"></i></div>
        <div class="empty-title">কোনো Appointment ইতিহাস নেই</div>
        <p class="empty-sub">এখনো কোনো appointment সম্পন্ন হয়নি।</p>
        <a href="<?= APP_URL ?>/public/doctors.php" class="btn-cta-primary">
          <i class="fa-solid fa-calendar-plus"></i> প্রথম Appointment নিন
        </a>
      </div>
    <?php else: ?>
      <div class="appt-table-wrap">
        <table class="appt-table">
          <thead>
            <tr>
              <th>ডাক্তার</th>
              <th>তারিখ ও সময়</th>
              <th>ধরন</th>
              <th>Status</th>
              <th>ফি</th>
              <th>Prescription</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($pastAppts as $appt): ?>
            <tr>
              <td>
                <div class="doctor-cell">
                  <img src="<?= AVATAR_URL ?>/<?= h($appt['doctor_avatar'] ?? 'default-avatar.png') ?>" alt="">
                  <div>
                    <div class="doc-name">Dr. <?= h($appt['doctor_name']) ?></div>
                    <div class="doc-spec"><?= h($appt['speciality']) ?></div>
                  </div>
                </div>
              </td>
              <td>
                <div style="font-weight:600; font-size:0.875rem; color:var(--text-dark);">
                  <?= date('d M Y', strtotime($appt['appt_date'])) ?>
                </div>
                <div style="font-size:0.75rem; color:var(--text-soft);">
                  <?= date('h:i A', strtotime($appt['appt_time'])) ?>
                </div>
              </td>
              <td>
                <span class="appt-type-badge <?= $appt['appt_type'] === 'online' ? 'online' : 'offline' ?>">
                  <i class="fa-solid fa-<?= $appt['appt_type'] === 'online' ? 'video' : 'hospital' ?>"></i>
                  <?= $appt['appt_type'] === 'online' ? 'Online' : 'সরাসরি' ?>
                </span>
              </td>
              <td>
                <?php
                $statusMap = [
                  'completed' => ['label' => 'সম্পন্ন',    'class' => 'completed'],
                  'cancelled'  => ['label' => 'বাতিল',      'class' => 'cancelled'],
                  'no_show'    => ['label' => 'অনুপস্থিত', 'class' => 'no_show'],
                ];
                $s = $statusMap[$appt['status']] ?? ['label' => $appt['status'], 'class' => 'no_show'];
                ?>
                <span class="status-badge <?= $s['class'] ?>">
                  <div class="status-dot"></div>
                  <?= $s['label'] ?>
                </span>
              </td>
              <td>
                <span class="fee-text">
                  <?= $appt['amount'] ? '৳ ' . number_format($appt['amount']) : '—' ?>
                </span>
              </td>
              <td>
                <?php if ($appt['has_presc']): ?>
                  <a href="<?= APP_URL ?>/app/views/patient/prescription-view.php?appt=<?= $appt['id'] ?>" class="btn-presc-view">
                    <i class="fa-solid fa-file-medical"></i> দেখুন
                  </a>
                <?php else: ?>
                  <span style="color:var(--text-pale); font-size:0.85rem;">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

</div><!-- /container -->

<?php include '../partials/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function switchTab(tab) {
  const prescDiv = document.getElementById('tab-prescriptions');
  const apptDiv  = document.getElementById('tab-appointments');
  const prescBtn = document.getElementById('tab-presc-btn');
  const apptBtn  = document.getElementById('tab-appt-btn');

  if (tab === 'prescriptions') {
    prescDiv.style.display = 'block';
    apptDiv.style.display  = 'none';
    prescBtn.classList.add('active');
    apptBtn.classList.remove('active');
  } else {
    prescDiv.style.display = 'none';
    apptDiv.style.display  = 'block';
    apptBtn.classList.add('active');
    prescBtn.classList.remove('active');
  }
}

// Staggered animation on prescription cards
document.querySelectorAll('.presc-card').forEach((card, i) => {
  card.style.animationDelay = (i * 0.07) + 's';
});
</script>
</body>
</html>