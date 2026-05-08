<?php
// ============================================================
//  MediConnect BD — Patient Prescription View (Redesigned)
//  File : app/views/patient/prescription-view.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';
require_once '../../models/Prescription.php';

require_login();
require_role(ROLE_PATIENT);

$patientId = (int)$_SESSION['user_id'];

$prescId = (int)($_GET['id']   ?? 0);
$apptId  = (int)($_GET['appt'] ?? 0);

if ($apptId && !$prescId) {
    $row = db_row("SELECT id FROM prescriptions WHERE appointment_id = ? AND patient_id = ?", [$apptId, $patientId]);
    if ($row) $prescId = (int)$row['id'];
}

if (!$prescId) {
    set_flash('error', 'Prescription পাওয়া যায়নি।');
    redirect('/app/views/patient/history.php');
}

if (!Prescription::canAccess($prescId, $patientId, ROLE_PATIENT)) {
    set_flash('error', 'এই prescription দেখার অনুমতি নেই।');
    redirect('/app/views/patient/history.php');
}

$presc = Prescription::findById($prescId);
if (!$presc) {
    set_flash('error', 'Prescription পাওয়া যায়নি।');
    redirect('/app/views/patient/history.php');
}

$medicines  = is_array($presc['medicines']) ? $presc['medicines'] : [];
$lab_tests  = is_array($presc['lab_tests']) ? $presc['lab_tests'] : [];

$age = '';
if (!empty($presc['patient_dob'])) {
    $dob = new DateTime($presc['patient_dob']);
    $age = $dob->diff(new DateTime())->y . ' বছর';
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>প্রেসক্রিপশন — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Noto+Serif+Bengali:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">

<style>
/* ══════════════════════════════════════════
   ROOT VARIABLES & RESET
══════════════════════════════════════════ */
:root {
  --blue-deep:    #0f3460;
  --blue-mid:     #1a6bff;
  --blue-light:   #e8f0fe;
  --teal:         #00b4a0;
  --teal-light:   #e6faf8;
  --amber:        #f59e0b;
  --amber-light:  #fffbeb;
  --red:          #ef4444;
  --green:        #10b981;
  --green-light:  #ecfdf5;
  --purple:       #7c3aed;
  --purple-light: #f3f0ff;

  --bg:           #eef2f9;
  --surface:      #ffffff;
  --surface-2:    #f7f9fc;
  --border:       #dde4ee;
  --border-soft:  #edf0f5;

  --txt-primary:  #0c1a2e;
  --txt-mid:      #374151;
  --txt-soft:     #6b7280;
  --txt-muted:    #9ca3af;

  --shadow-xs:    0 1px 3px rgba(0,0,0,.06);
  --shadow-sm:    0 4px 12px rgba(0,0,0,.07);
  --shadow-md:    0 8px 32px rgba(0,0,0,.10);
  --shadow-blue:  0 8px 28px rgba(26,107,255,.22);
  --shadow-card:  0 20px 60px rgba(15,52,96,.12);

  --r-sm: 10px;
  --r-md: 16px;
  --r-lg: 22px;
  --r-xl: 30px;

  --bn: 'Hind Siliguri', 'Noto Serif Bengali', sans-serif;
  --en: 'Plus Jakarta Sans', sans-serif;
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

body {
  font-family: var(--bn);
  background: var(--bg);
  color: var(--txt-primary);
  min-height: 100vh;
}

/* ══════════════════════════════════════════
   PAGE SHELL
══════════════════════════════════════════ */
.presc-page {
  max-width: 900px;
  margin: 0 auto;
  padding: 32px 16px 80px;
  animation: pageIn .4s ease both;
}
@keyframes pageIn {
  from { opacity: 0; transform: translateY(18px); }
  to   { opacity: 1; transform: translateY(0); }
}

/* ══════════════════════════════════════════
   BACK BUTTON
══════════════════════════════════════════ */
.btn-back {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  padding: 10px 22px;
  border-radius: 50px;
  background: var(--surface);
  color: var(--txt-mid);
  font-size: .88rem;
  font-weight: 600;
  border: 1.5px solid var(--border);
  text-decoration: none;
  transition: all .22s cubic-bezier(.4,0,.2,1);
  margin-bottom: 28px;
  box-shadow: var(--shadow-xs);
}
.btn-back i {
  font-size: .8rem;
  transition: transform .22s;
}
.btn-back:hover {
  border-color: var(--blue-mid);
  color: var(--blue-mid);
  box-shadow: var(--shadow-sm);
}
.btn-back:hover i { transform: translateX(-3px); }

/* ══════════════════════════════════════════
   MAIN PRESCRIPTION CARD
══════════════════════════════════════════ */
.rx-card {
  background: var(--surface);
  border-radius: var(--r-xl);
  box-shadow: var(--shadow-card);
  overflow: hidden;
  border: 1px solid var(--border-soft);
}

/* ══════════════════════════════════════════
   HEADER — Gradient Banner
══════════════════════════════════════════ */
.rx-header {
  background: linear-gradient(135deg, #0f3460 0%, #1a5dc9 55%, #1a6bff 100%);
  padding: 32px 36px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 20px;
  position: relative;
  overflow: hidden;
}
/* Decorative circles in header */
.rx-header::before,
.rx-header::after {
  content: '';
  position: absolute;
  border-radius: 50%;
  background: rgba(255,255,255,.06);
}
.rx-header::before { width: 260px; height: 260px; top: -100px; right: -60px; }
.rx-header::after  { width: 140px; height: 140px; bottom: -50px; left: 40px; }

.rx-header-brand {
  display: flex;
  align-items: center;
  gap: 18px;
  z-index: 1;
}
.rx-logo-wrap {
  width: 58px; height: 58px;
  border-radius: 16px;
  background: rgba(255,255,255,.15);
  border: 1.5px solid rgba(255,255,255,.25);
  display: flex;
  align-items: center;
  justify-content: center;
  backdrop-filter: blur(6px);
  flex-shrink: 0;
}
.rx-logo-wrap i { color: #fff; font-size: 24px; }
.rx-brand-name {
  font-family: var(--en);
  color: #fff;
  font-size: 1.45rem;
  font-weight: 800;
  letter-spacing: -.3px;
  margin-bottom: 2px;
}
.rx-brand-sub {
  color: rgba(255,255,255,.7);
  font-size: .82rem;
  font-family: var(--bn);
  font-weight: 400;
  display: flex;
  align-items: center;
  gap: 6px;
}
.rx-brand-sub::before {
  content: '';
  display: inline-block;
  width: 18px;
  height: 1.5px;
  background: rgba(255,255,255,.4);
}
.rx-date-pill {
  z-index: 1;
  background: rgba(255,255,255,.15);
  border: 1.5px solid rgba(255,255,255,.28);
  color: #fff;
  padding: 8px 20px;
  border-radius: 50px;
  font-size: .84rem;
  font-weight: 600;
  backdrop-filter: blur(6px);
  display: flex;
  align-items: center;
  gap: 8px;
  white-space: nowrap;
}
.rx-date-pill i { font-size: .8rem; opacity: .8; }

/* ══════════════════════════════════════════
   DOCTOR STRIP
══════════════════════════════════════════ */
.rx-doctor-strip {
  padding: 24px 36px;
  display: flex;
  align-items: center;
  gap: 20px;
  background: var(--surface-2);
  border-bottom: 1px solid var(--border);
  flex-wrap: wrap;
  position: relative;
}
.rx-doctor-strip::before {
  content: '';
  position: absolute;
  left: 0; top: 0; bottom: 0;
  width: 4px;
  background: linear-gradient(to bottom, var(--blue-mid), var(--teal));
  border-radius: 0 4px 4px 0;
}

.rx-doc-avatar-wrap {
  position: relative;
  flex-shrink: 0;
}
.rx-doc-avatar {
  width: 68px;
  height: 68px;
  border-radius: 50%;
  object-fit: cover;
  border: 3px solid #fff;
  box-shadow: 0 0 0 2px var(--blue-mid), var(--shadow-sm);
}
.rx-online-dot {
  width: 13px; height: 13px;
  background: var(--green);
  border: 2px solid #fff;
  border-radius: 50%;
  position: absolute;
  bottom: 2px; right: 2px;
}

.rx-doc-info { flex: 1; min-width: 0; }
.rx-doc-name {
  font-family: var(--en);
  font-size: 1.15rem;
  font-weight: 700;
  color: var(--txt-primary);
  margin-bottom: 3px;
}
.rx-doc-spec {
  font-size: .84rem;
  color: var(--blue-mid);
  font-weight: 600;
  margin-bottom: 2px;
}
.rx-doc-qual {
  font-size: .8rem;
  color: var(--txt-soft);
  margin-bottom: 3px;
}
.rx-doc-tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: .76rem;
  color: var(--txt-soft);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 50px;
  padding: 3px 10px;
  margin-top: 4px;
}

.rx-appt-meta {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 6px;
  flex-shrink: 0;
}
.rx-appt-type {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 14px;
  border-radius: 50px;
  font-size: .8rem;
  font-weight: 600;
}
.rx-appt-type.online {
  background: #dbeafe;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
}
.rx-appt-type.in-person {
  background: var(--teal-light);
  color: #0f766e;
  border: 1px solid #99f6e4;
}
.rx-appt-time {
  font-family: var(--en);
  font-size: 1rem;
  font-weight: 700;
  color: var(--txt-primary);
}
.rx-appt-time-label {
  font-size: .72rem;
  color: var(--txt-muted);
  text-align: right;
}

/* ══════════════════════════════════════════
   BODY
══════════════════════════════════════════ */
.rx-body {
  padding: 32px 36px;
}

/* ══════════════════════════════════════════
   PATIENT INFO BAR
══════════════════════════════════════════ */
.rx-patient-bar {
  background: linear-gradient(135deg, var(--blue-light) 0%, #f0f4ff 100%);
  border: 1px solid #c7d7f5;
  border-radius: var(--r-md);
  padding: 18px 24px;
  display: flex;
  flex-wrap: wrap;
  gap: 8px 24px;
  margin-bottom: 30px;
}
.rx-patient-bar-title {
  width: 100%;
  font-size: .7rem;
  font-weight: 700;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: var(--blue-mid);
  margin-bottom: 8px;
  display: flex;
  align-items: center;
  gap: 6px;
}
.rx-patient-bar-title::after {
  content: '';
  flex: 1;
  height: 1px;
  background: #c7d7f5;
}
.rx-pt-item {
  display: flex;
  align-items: center;
  gap: 8px;
}
.rx-pt-icon {
  width: 30px; height: 30px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: .78rem;
  flex-shrink: 0;
}
.rx-pt-icon.blue   { background: var(--blue-mid);   color: #fff; }
.rx-pt-icon.teal   { background: var(--teal);        color: #fff; }
.rx-pt-icon.purple { background: var(--purple);      color: #fff; }
.rx-pt-icon.red    { background: var(--red);         color: #fff; }

.rx-pt-label {
  font-size: .75rem;
  color: var(--txt-soft);
  margin-bottom: 1px;
}
.rx-pt-val {
  font-size: .92rem;
  font-weight: 700;
  color: var(--txt-primary);
}

/* ══════════════════════════════════════════
   SECTION HEADERS
══════════════════════════════════════════ */
.rx-section {
  margin-bottom: 28px;
}
.rx-section-head {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 14px;
}
.rx-section-icon {
  width: 34px; height: 34px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: .85rem;
  flex-shrink: 0;
}
.rx-section-icon.amber  { background: var(--amber-light);  color: var(--amber); }
.rx-section-icon.blue   { background: var(--blue-light);   color: var(--blue-mid); }
.rx-section-icon.teal   { background: var(--teal-light);   color: var(--teal); }
.rx-section-icon.green  { background: var(--green-light);  color: var(--green); }
.rx-section-icon.purple { background: var(--purple-light); color: var(--purple); }

.rx-section-title-text {
  font-size: .72rem;
  font-weight: 800;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--txt-mid);
}
.rx-section-title-bn {
  font-size: .88rem;
  font-weight: 700;
  color: var(--txt-primary);
  font-family: var(--bn);
}
.rx-section-head::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--border);
}

/* ══════════════════════════════════════════
   DIAGNOSIS
══════════════════════════════════════════ */
.rx-diagnosis {
  background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
  border: 1.5px solid #fde68a;
  border-radius: var(--r-md);
  padding: 18px 22px;
  position: relative;
  overflow: hidden;
}
.rx-diagnosis::before {
  content: '';
  position: absolute;
  left: 0; top: 0; bottom: 0;
  width: 4px;
  background: linear-gradient(to bottom, #f59e0b, #d97706);
}
.rx-diagnosis-label {
  font-size: .7rem;
  font-weight: 700;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: #b45309;
  margin-bottom: 6px;
}
.rx-diagnosis-text {
  font-size: 1.05rem;
  font-weight: 600;
  color: #78350f;
  line-height: 1.65;
  font-family: var(--bn);
}

/* ══════════════════════════════════════════
   MEDICINE TABLE
══════════════════════════════════════════ */
.rx-med-table-wrap {
  border: 1px solid var(--border);
  border-radius: var(--r-md);
  overflow: hidden;
  overflow-x: auto;
}
.rx-med-table {
  width: 100%;
  border-collapse: collapse;
  min-width: 560px;
}
.rx-med-table thead tr {
  background: linear-gradient(90deg, var(--blue-deep) 0%, #1a5dc9 100%);
}
.rx-med-table th {
  padding: 12px 16px;
  font-family: var(--en);
  font-size: .72rem;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
  color: rgba(255,255,255,.85);
  text-align: left;
  white-space: nowrap;
}
.rx-med-table th:first-child { width: 50px; text-align: center; }
.rx-med-table td {
  padding: 13px 16px;
  font-size: .9rem;
  border-bottom: 1px solid var(--border-soft);
  vertical-align: middle;
}
.rx-med-table tr:last-child td { border-bottom: none; }
.rx-med-table tbody tr { transition: background .15s; }
.rx-med-table tbody tr:hover td { background: #f5f8ff; }
.rx-med-table tbody tr:nth-child(even) td { background: var(--surface-2); }
.rx-med-table tbody tr:nth-child(even):hover td { background: #f5f8ff; }

.med-num {
  width: 28px; height: 28px;
  border-radius: 8px;
  background: linear-gradient(135deg, var(--blue-mid), #0a58ca);
  color: #fff;
  font-size: .75rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-family: var(--en);
  margin: auto;
}
.med-name {
  font-weight: 700;
  color: var(--txt-primary);
  font-family: var(--en);
}
.med-generic {
  font-size: .75rem;
  color: var(--txt-soft);
  font-weight: 400;
  font-family: var(--bn);
}
.dose-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: #dbeafe;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  padding: 4px 12px;
  border-radius: 50px;
  font-size: .78rem;
  font-weight: 700;
  white-space: nowrap;
}
.duration-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: var(--green-light);
  color: #065f46;
  border: 1px solid #a7f3d0;
  padding: 4px 12px;
  border-radius: 50px;
  font-size: .78rem;
  font-weight: 600;
  white-space: nowrap;
}
.instr-text {
  font-size: .84rem;
  color: var(--txt-soft);
  font-family: var(--bn);
}

/* ══════════════════════════════════════════
   LAB TESTS
══════════════════════════════════════════ */
.rx-lab-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 10px;
}
.rx-lab-item {
  display: flex;
  align-items: center;
  gap: 10px;
  background: var(--teal-light);
  border: 1.5px solid #a7f3e8;
  border-radius: var(--r-sm);
  padding: 10px 14px;
  transition: all .18s;
}
.rx-lab-item:hover {
  border-color: var(--teal);
  box-shadow: var(--shadow-xs);
  transform: translateY(-1px);
}
.rx-lab-dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  background: var(--teal);
  flex-shrink: 0;
}
.rx-lab-name {
  font-size: .86rem;
  font-weight: 600;
  color: #0f766e;
  font-family: var(--bn);
}

/* ══════════════════════════════════════════
   ADVICE BOX
══════════════════════════════════════════ */
.rx-advice {
  background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 60%, #f0fdf4 100%);
  border: 1.5px solid #bbf7d0;
  border-radius: var(--r-md);
  padding: 20px 24px;
  position: relative;
  overflow: hidden;
}
.rx-advice::before {
  content: '';
  position: absolute;
  left: 0; top: 0; bottom: 0;
  width: 4px;
  background: linear-gradient(to bottom, var(--green), #059669);
}
.rx-advice-text {
  font-size: .92rem;
  color: #065f46;
  line-height: 1.8;
  font-family: var(--bn);
}

/* ══════════════════════════════════════════
   FOLLOW-UP
══════════════════════════════════════════ */
.rx-followup {
  background: var(--amber-light);
  border: 1.5px solid #fde68a;
  border-radius: var(--r-md);
  padding: 18px 24px;
  display: inline-flex;
  align-items: center;
  gap: 16px;
}
.rx-followup-icon-wrap {
  width: 52px; height: 52px;
  border-radius: 14px;
  background: #fef3c7;
  border: 1.5px solid #fde68a;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  font-size: 1.5rem;
}
.rx-followup-label {
  font-size: .72rem;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
  color: #b45309;
  margin-bottom: 4px;
}
.rx-followup-date {
  font-family: var(--en);
  font-size: 1.15rem;
  font-weight: 800;
  color: #78350f;
}
.rx-followup-sub {
  font-size: .78rem;
  color: #b45309;
  margin-top: 2px;
  font-family: var(--bn);
}

/* ══════════════════════════════════════════
   FOOTER / SIGNATURE
══════════════════════════════════════════ */
.rx-footer-divider {
  margin: 32px 0 24px;
  display: flex;
  align-items: center;
  gap: 16px;
}
.rx-footer-divider::before,
.rx-footer-divider::after {
  content: '';
  flex: 1;
  height: 1.5px;
  background: repeating-linear-gradient(90deg, var(--border) 0, var(--border) 6px, transparent 6px, transparent 12px);
}
.rx-footer-divider-icon {
  width: 32px; height: 32px;
  border-radius: 50%;
  background: var(--surface-2);
  border: 1.5px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: .75rem;
  color: var(--txt-soft);
}

.rx-footer-row {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 16px;
}
.rx-verified-badge {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--blue-light);
  border: 1px solid #c7d7f5;
  border-radius: 50px;
  padding: 8px 16px;
  font-size: .78rem;
  color: var(--blue-mid);
  font-weight: 600;
}
.rx-verified-badge i { color: var(--blue-mid); }

.rx-signature {
  text-align: right;
}
.rx-sig-line {
  width: 180px;
  height: 2px;
  background: linear-gradient(90deg, transparent, var(--txt-primary) 30%, var(--txt-primary));
  margin-left: auto;
  margin-bottom: 6px;
}
.rx-sig-name {
  font-family: var(--en);
  font-size: .95rem;
  font-weight: 700;
  color: var(--txt-primary);
}
.rx-sig-spec {
  font-size: .78rem;
  color: var(--txt-soft);
  margin-top: 2px;
}

/* ══════════════════════════════════════════
   ACTION BUTTONS
══════════════════════════════════════════ */
.rx-actions {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 28px;
  padding-top: 24px;
  border-top: 1px solid var(--border-soft);
  justify-content: flex-end;
}
.btn-action {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  padding: 12px 26px;
  border-radius: 50px;
  font-size: .88rem;
  font-weight: 700;
  text-decoration: none;
  border: none;
  cursor: pointer;
  transition: all .22s cubic-bezier(.4,0,.2,1);
  font-family: var(--bn);
}
.btn-action-primary {
  background: linear-gradient(135deg, var(--blue-mid), #0a58ca);
  color: #fff;
  box-shadow: var(--shadow-blue);
}
.btn-action-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 32px rgba(26,107,255,.35);
  color: #fff;
}
.btn-action-secondary {
  background: var(--surface);
  color: #0f766e;
  border: 1.5px solid #99f6e4;
  box-shadow: var(--shadow-xs);
}
.btn-action-secondary:hover {
  background: var(--teal-light);
  transform: translateY(-2px);
  box-shadow: var(--shadow-sm);
  color: #0f766e;
}

/* ══════════════════════════════════════════
   EMPTY STATES
══════════════════════════════════════════ */
.rx-empty {
  text-align: center;
  padding: 24px;
  color: var(--txt-muted);
  font-size: .88rem;
  background: var(--surface-2);
  border-radius: var(--r-md);
  border: 1.5px dashed var(--border);
}

/* ══════════════════════════════════════════
   RESPONSIVE
══════════════════════════════════════════ */
@media (max-width: 768px) {
  .presc-page { padding: 20px 12px 60px; }

  .rx-header { padding: 24px 20px; gap: 16px; }
  .rx-brand-name { font-size: 1.2rem; }
  .rx-date-pill { font-size: .78rem; padding: 6px 14px; }

  .rx-doctor-strip { padding: 20px; }
  .rx-doc-avatar { width: 56px; height: 56px; }
  .rx-appt-meta { align-items: flex-start; margin-top: 8px; width: 100%; flex-direction: row; justify-content: space-between; }

  .rx-body { padding: 24px 20px; }

  .rx-patient-bar { padding: 14px 18px; }
  .rx-pt-item { width: calc(50% - 12px); }

  .rx-med-table th,
  .rx-med-table td { padding: 10px 12px; }

  .rx-footer-row { flex-direction: column; align-items: flex-start; }
  .rx-signature { text-align: left; width: 100%; }
  .rx-sig-line { margin-left: 0; }

  .rx-actions { justify-content: stretch; }
  .btn-action { flex: 1; justify-content: center; padding: 12px 18px; }

  .rx-followup { display: flex; }
}
@media (max-width: 480px) {
  .rx-brand-name { font-size: 1.05rem; }
  .rx-logo-wrap { width: 46px; height: 46px; }
  .rx-logo-wrap i { font-size: 18px; }
  .rx-pt-item { width: 100%; }
  .rx-lab-grid { grid-template-columns: 1fr 1fr; }
}

/* ══════════════════════════════════════════
   PRINT STYLES
══════════════════════════════════════════ */
@media print {
  .btn-back, .rx-actions, nav, .navbar, header { display: none !important; }
  body { background: #fff; }
  .presc-page { padding: 0; max-width: 100%; }
  .rx-card { box-shadow: none; border: 1px solid #ccc; border-radius: 0; }
  .rx-header { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  .rx-med-table thead tr { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  .rx-patient-bar { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
}
</style>
</head>
<body>
<?php require_once '../partials/navbar.php'; ?>

<div class="presc-page">

  <!-- Back Button -->
  <a href="<?= APP_URL ?>/app/views/patient/history.php" class="btn-back">
    <i class="fa-solid fa-arrow-left"></i> Medical History-তে ফিরুন
  </a>

  <div class="rx-card">

    <!-- ══════════ HEADER ══════════ -->
    <div class="rx-header">
      <div class="rx-header-brand">
        <div class="rx-logo-wrap">
          <i class="fa-solid fa-stethoscope"></i>
        </div>
        <div>
          <div class="rx-brand-name"><?= APP_NAME ?></div>
          <div class="rx-brand-sub">মেডিকেল প্রেসক্রিপশন</div>
        </div>
      </div>
      <div class="rx-date-pill">
        <i class="fa-regular fa-calendar-days"></i>
        <?= htmlspecialchars(date('d M Y', strtotime($presc['appt_date']))) ?>
      </div>
    </div>

    <!-- ══════════ DOCTOR INFO ══════════ -->
    <div class="rx-doctor-strip">
      <?php
        $docAvatar = !empty($presc['doctor_avatar'])
          ? AVATAR_URL . '/' . htmlspecialchars($presc['doctor_avatar'])
          : DEFAULT_DOC_IMG;
        $apptType = $presc['appt_type'] ?? 'online';
      ?>
      <div class="rx-doc-avatar-wrap">
        <img src="<?= $docAvatar ?>" alt="Doctor" class="rx-doc-avatar"
             onerror="this.src='<?= DEFAULT_DOC_IMG ?>'">
        <div class="rx-online-dot"></div>
      </div>

      <div class="rx-doc-info">
        <div class="rx-doc-name">Dr. <?= htmlspecialchars($presc['doctor_name']) ?></div>
        <?php if (!empty($presc['speciality'])): ?>
          <div class="rx-doc-spec"><?= htmlspecialchars($presc['speciality']) ?></div>
        <?php endif; ?>
        <?php if (!empty($presc['qualification'])): ?>
          <div class="rx-doc-qual"><?= htmlspecialchars($presc['qualification']) ?></div>
        <?php endif; ?>
        <?php if (!empty($presc['hospital_name'])): ?>
          <span class="rx-doc-tag">
            <i class="fa-solid fa-hospital" style="color:var(--blue-mid);"></i>
            <?= htmlspecialchars($presc['hospital_name']) ?>
          </span>
        <?php endif; ?>
        <?php if (!empty($presc['bmdc_reg_number'])): ?>
          <span class="rx-doc-tag" style="margin-left:6px;">
            <i class="fa-solid fa-id-card" style="color:var(--teal);"></i>
            BMDC: <?= htmlspecialchars($presc['bmdc_reg_number']) ?>
          </span>
        <?php endif; ?>
      </div>

      <div class="rx-appt-meta">
        <?php if ($apptType === 'online'): ?>
          <div class="rx-appt-type online">
            <i class="fa-solid fa-video"></i> অনলাইন
          </div>
        <?php else: ?>
          <div class="rx-appt-type in-person">
            <i class="fa-solid fa-hospital-user"></i> সরাসরি
          </div>
        <?php endif; ?>
        <div class="rx-appt-time"><?= date('h:i A', strtotime($presc['appt_time'] ?? '00:00:00')) ?></div>
        <div class="rx-appt-time-label">অ্যাপয়েন্টমেন্ট সময়</div>
      </div>
    </div>

    <!-- ══════════ BODY ══════════ -->
    <div class="rx-body">

      <!-- Patient Info Bar -->
      <div class="rx-patient-bar">
        <div class="rx-patient-bar-title">
          <i class="fa-solid fa-user-circle" style="color:var(--blue-mid);"></i>
          রোগীর তথ্য
        </div>

        <div class="rx-pt-item">
          <div class="rx-pt-icon blue"><i class="fa-solid fa-user"></i></div>
          <div>
            <div class="rx-pt-label">রোগীর নাম</div>
            <div class="rx-pt-val"><?= htmlspecialchars($presc['patient_name']) ?></div>
          </div>
        </div>

        <?php if ($age): ?>
        <div class="rx-pt-item">
          <div class="rx-pt-icon teal"><i class="fa-solid fa-cake-candles"></i></div>
          <div>
            <div class="rx-pt-label">বয়স</div>
            <div class="rx-pt-val"><?= $age ?></div>
          </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($presc['patient_gender'])): ?>
        <div class="rx-pt-item">
          <div class="rx-pt-icon purple"><i class="fa-solid fa-venus-mars"></i></div>
          <div>
            <div class="rx-pt-label">লিঙ্গ</div>
            <div class="rx-pt-val"><?= htmlspecialchars(ucfirst($presc['patient_gender'])) ?></div>
          </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($presc['patient_blood_group'])): ?>
        <div class="rx-pt-item">
          <div class="rx-pt-icon red"><i class="fa-solid fa-droplet"></i></div>
          <div>
            <div class="rx-pt-label">রক্তের গ্রুপ</div>
            <div class="rx-pt-val"><?= htmlspecialchars($presc['patient_blood_group']) ?></div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- ── Diagnosis ── -->
      <?php if (!empty($presc['diagnosis'])): ?>
      <div class="rx-section">
        <div class="rx-section-head">
          <div class="rx-section-icon amber"><i class="fa-solid fa-notes-medical"></i></div>
          <div>
            <div class="rx-section-title-bn">রোগ নির্ণয়</div>
            <div class="rx-section-title-text">Diagnosis</div>
          </div>
        </div>
        <div class="rx-diagnosis">
          <div class="rx-diagnosis-label"><i class="fa-solid fa-circle-dot" style="margin-right:5px;"></i>নির্ণীত রোগ</div>
          <div class="rx-diagnosis-text"><?= nl2br(htmlspecialchars($presc['diagnosis'])) ?></div>
        </div>
      </div>
      <?php endif; ?>

      <!-- ── Medicines ── -->
      <?php if (!empty($medicines)): ?>
      <div class="rx-section">
        <div class="rx-section-head">
          <div class="rx-section-icon blue"><i class="fa-solid fa-pills"></i></div>
          <div>
            <div class="rx-section-title-bn">ওষুধের তালিকা</div>
            <div class="rx-section-title-text">Medicines</div>
          </div>
        </div>
        <div class="rx-med-table-wrap">
          <table class="rx-med-table">
            <thead>
              <tr>
                <th style="text-align:center;">#</th>
                <th>ওষুধের নাম</th>
                <th>মাত্রা <span style="font-weight:400;opacity:.7;">(Dose)</span></th>
                <th>মেয়াদ <span style="font-weight:400;opacity:.7;">(Duration)</span></th>
                <th>নির্দেশনা</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($medicines as $i => $med): ?>
              <?php if (empty($med['name'])) continue; ?>
              <tr>
                <td style="text-align:center;">
                  <div class="med-num"><?= $i + 1 ?></div>
                </td>
                <td>
                  <div class="med-name"><?= htmlspecialchars($med['name']) ?></div>
                  <?php if (!empty($med['type'])): ?>
                    <div class="med-generic"><?= htmlspecialchars($med['type']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($med['dose'])): ?>
                    <span class="dose-chip">
                      <i class="fa-solid fa-capsules" style="font-size:.7rem;"></i>
                      <?= htmlspecialchars($med['dose']) ?>
                    </span>
                  <?php else: ?><span style="color:var(--txt-muted);">—</span><?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($med['duration'])): ?>
                    <span class="duration-chip">
                      <i class="fa-regular fa-clock" style="font-size:.7rem;"></i>
                      <?= htmlspecialchars($med['duration']) ?>
                    </span>
                  <?php else: ?><span style="color:var(--txt-muted);">—</span><?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($med['instruction'])): ?>
                    <span class="instr-text"><?= htmlspecialchars($med['instruction']) ?></span>
                  <?php else: ?><span style="color:var(--txt-muted);">—</span><?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

      <!-- ── Lab Tests ── -->
      <?php if (!empty($lab_tests)): ?>
      <div class="rx-section">
        <div class="rx-section-head">
          <div class="rx-section-icon teal"><i class="fa-solid fa-flask-vial"></i></div>
          <div>
            <div class="rx-section-title-bn">পরীক্ষা-নিরীক্ষা</div>
            <div class="rx-section-title-text">Lab Tests</div>
          </div>
        </div>
        <div class="rx-lab-grid">
          <?php foreach ($lab_tests as $test): ?>
          <?php if (empty($test)) continue; ?>
          <div class="rx-lab-item">
            <div class="rx-lab-dot"></div>
            <span class="rx-lab-name"><?= htmlspecialchars(is_array($test) ? ($test['name'] ?? '') : $test) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- ── Advice ── -->
      <?php if (!empty($presc['advice'])): ?>
      <div class="rx-section">
        <div class="rx-section-head">
          <div class="rx-section-icon green"><i class="fa-solid fa-lightbulb"></i></div>
          <div>
            <div class="rx-section-title-bn">পরামর্শ</div>
            <div class="rx-section-title-text">Doctor's Advice</div>
          </div>
        </div>
        <div class="rx-advice">
          <div class="rx-advice-text"><?= nl2br(htmlspecialchars($presc['advice'])) ?></div>
        </div>
      </div>
      <?php endif; ?>

      <!-- ── Follow-up ── -->
      <?php if (!empty($presc['follow_up_date'])): ?>
      <div class="rx-section">
        <div class="rx-section-head">
          <div class="rx-section-icon purple"><i class="fa-regular fa-calendar-check"></i></div>
          <div>
            <div class="rx-section-title-bn">ফলো-আপ তারিখ</div>
            <div class="rx-section-title-text">Follow-up Date</div>
          </div>
        </div>
        <div class="rx-followup">
          <div class="rx-followup-icon-wrap">🗓️</div>
          <div>
            <div class="rx-followup-label">পরবর্তী ভিজিট</div>
            <div class="rx-followup-date"><?= date('d M Y', strtotime($presc['follow_up_date'])) ?></div>
            <div class="rx-followup-sub">এই তারিখে ডাক্তারের কাছে আসুন</div>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <!-- ── Footer / Signature ── -->
      <div class="rx-footer-divider">
        <div class="rx-footer-divider-icon"><i class="fa-solid fa-ellipsis"></i></div>
      </div>

      <div class="rx-footer-row">
        <div class="rx-verified-badge">
          <i class="fa-solid fa-shield-check"></i>
          <?= APP_NAME ?> কর্তৃক যাচাইকৃত প্রেসক্রিপশন
        </div>
        <div class="rx-signature">
          <div class="rx-sig-line"></div>
          <div class="rx-sig-name">Dr. <?= htmlspecialchars($presc['doctor_name']) ?></div>
          <div class="rx-sig-spec"><?= htmlspecialchars($presc['speciality'] ?? '') ?></div>
        </div>
      </div>

      <!-- ── Action Buttons ── -->
      <div class="rx-actions">
        <?php if (!empty($presc['pdf_path'])): ?>
        <a href="<?= APP_URL ?>/<?= htmlspecialchars($presc['pdf_path']) ?>"
           class="btn-action btn-action-secondary" download>
          <i class="fa-solid fa-file-pdf"></i> PDF ডাউনলোড
        </a>
        <?php endif; ?>
        <button class="btn-action btn-action-primary" onclick="window.print()">
          <i class="fa-solid fa-print"></i> প্রিন্ট করুন
        </button>
      </div>

    </div><!-- /.rx-body -->
  </div><!-- /.rx-card -->
</div><!-- /.presc-page -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>