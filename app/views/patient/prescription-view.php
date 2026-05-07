<?php
// ============================================================
//  MediConnect BD — Patient Prescription View
//  File : app/views/patient/prescription-view.php
// ============================================================
require_once '../../../config/constants.php';
require_once '../../../config/database.php';
require_once '../../models/Prescription.php';

require_login();
require_role(ROLE_PATIENT);

$patientId = (int)$_SESSION['user_id'];

// Support both ?id=X (from prescriptions tab) and ?appt=X (from appointments tab)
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

// Security: patient শুধু নিজের prescription দেখতে পারবে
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

// Age calculation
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
    <title>Prescription — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/dashboard.css">

<style>
:root {
  --brand-blue:   #1a6bff;
  --brand-teal:   #00c2a8;
  --brand-purple: #7c3aed;
  --bg-canvas:    #f0f4ff;
  --card-white:   #ffffff;
  --text-dark:    #0f172a;
  --text-mid:     #334155;
  --text-soft:    #64748b;
  --border-line:  #e2e8f0;
  --shadow-sm:    0 4px 12px rgba(0,0,0,0.06);
  --shadow-md:    0 8px 24px rgba(0,0,0,0.09);
  --shadow-blue:  0 8px 24px rgba(26,107,255,0.20);
  --r-md: 14px;
  --r-lg: 20px;
}

* { box-sizing: border-box; }

body {
  font-family: 'Hind Siliguri', sans-serif;
  background: var(--bg-canvas);
  color: var(--text-dark);
  min-height: 100vh;
}

/* ── Page wrapper ── */
.presc-page { max-width: 860px; margin: 0 auto; padding: 28px 16px 60px; }

/* ── Back button ── */
.btn-back {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 9px 20px; border-radius: 50px;
  background: var(--card-white); color: var(--text-mid);
  font-size: .93rem; font-weight: 500;
  border: 1.5px solid var(--border-line);
  text-decoration: none; transition: all .2s;
  margin-bottom: 24px;
}
.btn-back:hover { border-color: var(--brand-blue); color: var(--brand-blue); box-shadow: var(--shadow-sm); }

/* ── Prescription Card ── */
.rx-card {
  background: var(--card-white);
  border-radius: var(--r-lg);
  box-shadow: var(--shadow-md);
  overflow: hidden;
}

/* ── Header strip ── */
.rx-header {
  background: linear-gradient(135deg, #1a3c8f 0%, #1a6bff 100%);
  padding: 28px 32px;
  display: flex; align-items: flex-start; justify-content: space-between;
  flex-wrap: wrap; gap: 16px;
}
.rx-header-left { display: flex; align-items: center; gap: 16px; }
.rx-logo-box {
  width: 52px; height: 52px; border-radius: 12px;
  background: rgba(255,255,255,.15); backdrop-filter: blur(4px);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.rx-logo-box i { color: #fff; font-size: 22px; }
.rx-clinic-name { color: #fff; font-size: 1.3rem; font-weight: 700; margin: 0 0 2px; }
.rx-clinic-sub  { color: rgba(255,255,255,.75); font-size: .85rem; margin: 0; }
.rx-date-badge {
  background: rgba(255,255,255,.15); color: #fff;
  padding: 6px 16px; border-radius: 50px; font-size: .85rem;
  border: 1px solid rgba(255,255,255,.25); white-space: nowrap;
}

/* ── Doctor info strip ── */
.rx-doctor-strip {
  background: #f8faff;
  padding: 18px 32px;
  display: flex; align-items: center; gap: 16px;
  border-bottom: 2px solid var(--border-line);
  flex-wrap: wrap;
}
.rx-doc-avatar {
  width: 54px; height: 54px; border-radius: 50%;
  object-fit: cover; border: 2px solid var(--brand-blue);
  flex-shrink: 0;
}
.rx-doc-name  { font-size: 1.08rem; font-weight: 700; color: var(--text-dark); margin: 0 0 2px; }
.rx-doc-spec  { font-size: .85rem; color: var(--text-soft); margin: 0; }
.rx-doc-bmdc  { font-size: .8rem; color: var(--brand-blue); margin: 4px 0 0; }
.rx-doc-hospital { font-size: .82rem; color: var(--text-soft); margin: 2px 0 0; }

/* ── Body ── */
.rx-body { padding: 28px 32px; }

/* ── Patient meta ── */
.rx-patient-meta {
  display: flex; flex-wrap: wrap; gap: 10px;
  margin-bottom: 24px;
  background: #f0f7ff; border-radius: var(--r-md);
  padding: 14px 20px;
}
.rx-meta-item { display: flex; align-items: center; gap: 7px; font-size: .88rem; }
.rx-meta-item span.label { color: var(--text-soft); }
.rx-meta-item span.val   { font-weight: 600; color: var(--text-dark); }

/* ── Section ── */
.rx-section { margin-bottom: 24px; }
.rx-section-title {
  font-size: .78rem; font-weight: 700; letter-spacing: .1em;
  text-transform: uppercase; color: var(--brand-blue);
  margin: 0 0 10px; padding-bottom: 6px;
  border-bottom: 2px solid #e8f0ff;
  display: flex; align-items: center; gap: 7px;
}
.rx-section-title i { font-size: .9rem; }

/* ── Diagnosis ── */
.rx-diagnosis-text {
  font-size: 1.05rem; font-weight: 600; color: var(--text-dark);
  background: #fff8f0; border-left: 4px solid #f59e0b;
  padding: 12px 16px; border-radius: 0 var(--r-md) var(--r-md) 0;
}

/* ── Medicine table ── */
.rx-med-table { width: 100%; border-collapse: collapse; }
.rx-med-table th {
  background: #f0f7ff; color: var(--text-soft);
  font-size: .8rem; font-weight: 600; letter-spacing: .04em;
  text-transform: uppercase; padding: 10px 14px;
  text-align: left; border-bottom: 2px solid var(--border-line);
}
.rx-med-table td { padding: 11px 14px; border-bottom: 1px solid var(--border-line); font-size: .93rem; vertical-align: middle; }
.rx-med-table tr:last-child td { border-bottom: none; }
.rx-med-table tr:hover td { background: #f8fbff; }
.med-num {
  width: 26px; height: 26px; border-radius: 50%;
  background: var(--brand-blue); color: #fff;
  font-size: .78rem; font-weight: 700;
  display: inline-flex; align-items: center; justify-content: center;
}
.med-name   { font-weight: 600; color: var(--text-dark); }
.dose-badge {
  display: inline-flex; align-items: center; gap: 4px;
  background: #eff6ff; color: #1d4ed8;
  padding: 3px 10px; border-radius: 50px; font-size: .82rem; font-weight: 600;
}

/* ── Lab tests ── */
.rx-lab-list { list-style: none; padding: 0; margin: 0; display: flex; flex-wrap: wrap; gap: 10px; }
.rx-lab-item {
  display: flex; align-items: center; gap: 7px;
  background: #f0fdfb; border: 1.5px solid #99f6e4;
  color: #0f766e; padding: 6px 14px; border-radius: 50px;
  font-size: .88rem; font-weight: 500;
}
.rx-lab-item i { font-size: .8rem; }

/* ── Advice ── */
.rx-advice-box {
  background: #fafff4; border: 1.5px solid #bbf7d0;
  border-radius: var(--r-md); padding: 14px 18px;
  font-size: .93rem; color: var(--text-mid); line-height: 1.7;
}

/* ── Follow-up ── */
.rx-followup-box {
  display: inline-flex; align-items: center; gap: 12px;
  background: #fffbeb; border: 1.5px solid #fde68a;
  border-radius: var(--r-md); padding: 12px 20px;
}
.rx-followup-date { font-size: 1.1rem; font-weight: 700; color: #92400e; }
.rx-followup-label { font-size: .82rem; color: #b45309; margin-top: 2px; }

/* ── Footer ── */
.rx-footer {
  margin-top: 32px; padding-top: 18px;
  border-top: 2px dashed var(--border-line);
  display: flex; align-items: center; justify-content: space-between;
  flex-wrap: wrap; gap: 12px;
}
.rx-sig { text-align: right; }
.rx-sig-line { border-top: 2px solid var(--text-dark); width: 160px; margin-bottom: 4px; }
.rx-sig-name { font-size: .9rem; font-weight: 700; }
.rx-sig-sub  { font-size: .8rem; color: var(--text-soft); }

/* ── Action buttons ── */
.rx-actions { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 24px; justify-content: flex-end; }
.btn-print {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 10px 24px; border-radius: 50px;
  background: var(--brand-blue); color: #fff;
  font-size: .93rem; font-weight: 600;
  border: none; cursor: pointer; text-decoration: none;
  transition: all .2s; box-shadow: var(--shadow-blue);
}
.btn-print:hover { background: #0a58ca; color: #fff; transform: translateY(-1px); }
.btn-dl {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 10px 24px; border-radius: 50px;
  background: var(--card-white); color: #0f766e;
  font-size: .93rem; font-weight: 600;
  border: 1.5px solid #99f6e4; text-decoration: none;
  transition: all .2s;
}
.btn-dl:hover { background: #f0fdfb; transform: translateY(-1px); }

/* ── Print styles ── */
@media print {
  .btn-back, .rx-actions, nav, .navbar { display: none !important; }
  body { background: #fff; }
  .presc-page { padding: 0; max-width: 100%; }
  .rx-card { box-shadow: none; border: 1px solid #ccc; }
}
</style>
</head>
<body>
<?php require_once '../partials/navbar.php'; ?>

<div class="presc-page">

  <a href="<?= APP_URL ?>/app/views/patient/history.php" class="btn-back">
    <i class="fa-solid fa-arrow-left"></i> Medical History-তে ফিরুন
  </a>

  <div class="rx-card">

    <!-- ══ Header ══ -->
    <div class="rx-header">
      <div class="rx-header-left">
        <div class="rx-logo-box"><i class="fa-solid fa-stethoscope"></i></div>
        <div>
          <p class="rx-clinic-name"><?= APP_NAME ?></p>
          <p class="rx-clinic-sub">Medical Prescription</p>
        </div>
      </div>
      <div class="rx-date-badge">
        <i class="fa-regular fa-calendar" style="margin-right:5px;"></i>
        <?= htmlspecialchars(date('d M Y', strtotime($presc['appt_date']))) ?>
      </div>
    </div>

    <!-- ══ Doctor Info ══ -->
    <div class="rx-doctor-strip">
      <?php
        $docAvatar = !empty($presc['doctor_avatar'])
          ? AVATAR_URL . '/' . htmlspecialchars($presc['doctor_avatar'])
          : DEFAULT_DOC_IMG;
      ?>
      <img src="<?= $docAvatar ?>" alt="Doctor" class="rx-doc-avatar"
           onerror="this.src='<?= DEFAULT_DOC_IMG ?>'">
      <div>
        <p class="rx-doc-name">Dr. <?= htmlspecialchars($presc['doctor_name']) ?></p>
        <p class="rx-doc-spec"><?= htmlspecialchars($presc['speciality'] ?? '') ?></p>
        <?php if (!empty($presc['qualification'])): ?>
          <p class="rx-doc-spec"><?= htmlspecialchars($presc['qualification']) ?></p>
        <?php endif; ?>
        <?php if (!empty($presc['bmdc_reg_number'])): ?>
          <p class="rx-doc-bmdc"><i class="fa-solid fa-id-card" style="margin-right:4px;"></i>BMDC Reg: <?= htmlspecialchars($presc['bmdc_reg_number']) ?></p>
        <?php endif; ?>
        <?php if (!empty($presc['hospital_name'])): ?>
          <p class="rx-doc-hospital"><i class="fa-solid fa-hospital" style="margin-right:4px;"></i><?= htmlspecialchars($presc['hospital_name']) ?></p>
        <?php endif; ?>
      </div>
      <div class="ms-auto text-end" style="font-size:.82rem; color:var(--text-soft);">
        <?php
          $apptType = $presc['appt_type'] ?? '';
          $typeLabel = $apptType === 'online' ? '<i class="fa-solid fa-video" style="color:var(--brand-blue);"></i> অনলাইন' : '<i class="fa-solid fa-hospital-user" style="color:var(--brand-teal);"></i> সরাসরি';
        ?>
        <div><?= $typeLabel ?></div>
        <div style="margin-top:4px; color:var(--text-dark); font-weight:600;">
          <?= date('h:i A', strtotime($presc['appt_time'] ?? '00:00:00')) ?>
        </div>
      </div>
    </div>

    <!-- ══ Body ══ -->
    <div class="rx-body">

      <!-- Patient meta row -->
      <div class="rx-patient-meta">
        <div class="rx-meta-item">
          <i class="fa-solid fa-user" style="color:var(--brand-blue);"></i>
          <span class="label">রোগীর নাম:</span>
          <span class="val"><?= htmlspecialchars($presc['patient_name']) ?></span>
        </div>
        <?php if ($age): ?>
        <div class="rx-meta-item" style="margin-left:16px;">
          <i class="fa-solid fa-cake-candles" style="color:var(--brand-teal);"></i>
          <span class="label">বয়স:</span>
          <span class="val"><?= $age ?></span>
        </div>
        <?php endif; ?>
        <?php if (!empty($presc['patient_gender'])): ?>
        <div class="rx-meta-item" style="margin-left:16px;">
          <i class="fa-solid fa-venus-mars" style="color:var(--brand-purple);"></i>
          <span class="label">লিঙ্গ:</span>
          <span class="val"><?= htmlspecialchars(ucfirst($presc['patient_gender'])) ?></span>
        </div>
        <?php endif; ?>
        <?php if (!empty($presc['patient_blood_group'])): ?>
        <div class="rx-meta-item" style="margin-left:16px;">
          <i class="fa-solid fa-droplet" style="color:#ef4444;"></i>
          <span class="label">রক্তের গ্রুপ:</span>
          <span class="val"><?= htmlspecialchars($presc['patient_blood_group']) ?></span>
        </div>
        <?php endif; ?>
      </div>

      <!-- Diagnosis -->
      <?php if (!empty($presc['diagnosis'])): ?>
      <div class="rx-section">
        <div class="rx-section-title"><i class="fa-solid fa-notes-medical"></i> রোগ নির্ণয় (Diagnosis)</div>
        <div class="rx-diagnosis-text"><?= nl2br(htmlspecialchars($presc['diagnosis'])) ?></div>
      </div>
      <?php endif; ?>

      <!-- Medicines -->
      <?php if (!empty($medicines)): ?>
      <div class="rx-section">
        <div class="rx-section-title"><i class="fa-solid fa-pills"></i> ওষুধ (Medicines)</div>
        <div style="overflow-x:auto;">
          <table class="rx-med-table">
            <thead>
              <tr>
                <th>#</th>
                <th>ওষুধের নাম</th>
                <th>মাত্রা (Dose)</th>
                <th>মেয়াদ (Duration)</th>
                <th>নির্দেশনা</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($medicines as $i => $med): ?>
              <?php if (empty($med['name'])) continue; ?>
              <tr>
                <td><span class="med-num"><?= $i + 1 ?></span></td>
                <td><span class="med-name"><?= htmlspecialchars($med['name']) ?></span></td>
                <td>
                  <?php if (!empty($med['dose'])): ?>
                  <span class="dose-badge"><i class="fa-solid fa-syringe"></i> <?= htmlspecialchars($med['dose']) ?></span>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td><?= !empty($med['duration']) ? htmlspecialchars($med['duration']) : '—' ?></td>
                <td style="color:var(--text-soft); font-size:.87rem;"><?= !empty($med['instruction']) ? htmlspecialchars($med['instruction']) : '—' ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

      <!-- Lab Tests -->
      <?php if (!empty($lab_tests)): ?>
      <div class="rx-section">
        <div class="rx-section-title"><i class="fa-solid fa-flask"></i> পরীক্ষা-নিরীক্ষা (Lab Tests)</div>
        <ul class="rx-lab-list">
          <?php foreach ($lab_tests as $test): ?>
          <?php if (empty($test)) continue; ?>
          <li class="rx-lab-item">
            <i class="fa-solid fa-circle-check"></i>
            <?= htmlspecialchars(is_array($test) ? ($test['name'] ?? '') : $test) ?>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>

      <!-- Advice -->
      <?php if (!empty($presc['advice'])): ?>
      <div class="rx-section">
        <div class="rx-section-title"><i class="fa-solid fa-lightbulb"></i> পরামর্শ (Advice)</div>
        <div class="rx-advice-box"><?= nl2br(htmlspecialchars($presc['advice'])) ?></div>
      </div>
      <?php endif; ?>

      <!-- Follow-up -->
      <?php if (!empty($presc['follow_up_date'])): ?>
      <div class="rx-section">
        <div class="rx-section-title"><i class="fa-regular fa-calendar-check"></i> ফলো-আপ তারিখ</div>
        <div class="rx-followup-box">
          <i class="fa-solid fa-calendar-days" style="font-size:1.6rem; color:#f59e0b;"></i>
          <div>
            <div class="rx-followup-date"><?= date('d M Y', strtotime($presc['follow_up_date'])) ?></div>
            <div class="rx-followup-label">পরবর্তী ডাক্তার ভিজিট</div>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Footer / Signature -->
      <div class="rx-footer">
        <div style="font-size:.82rem; color:var(--text-soft);">
          <i class="fa-solid fa-shield-halved" style="color:var(--brand-blue); margin-right:5px;"></i>
          এই prescription টি <?= APP_NAME ?> দ্বারা যাচাইকৃত
        </div>
        <div class="rx-sig">
          <div class="rx-sig-line ms-auto"></div>
          <div class="rx-sig-name">Dr. <?= htmlspecialchars($presc['doctor_name']) ?></div>
          <div class="rx-sig-sub"><?= htmlspecialchars($presc['speciality'] ?? '') ?></div>
        </div>
      </div>

      <!-- Action Buttons -->
      <div class="rx-actions">
        <?php if (!empty($presc['pdf_path'])): ?>
        <a href="<?= APP_URL ?>/<?= htmlspecialchars($presc['pdf_path']) ?>"
           class="btn-dl" download>
          <i class="fa-solid fa-file-pdf"></i> PDF ডাউনলোড
        </a>
        <?php endif; ?>
        <button class="btn-print" onclick="window.print()">
          <i class="fa-solid fa-print"></i> Print করুন
        </button>
      </div>

    </div><!-- /.rx-body -->
  </div><!-- /.rx-card -->
</div><!-- /.presc-page -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>