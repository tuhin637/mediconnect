<?php
// ============================================================
//  MediConnect BD — Payment Gateway Simulator (DEV ONLY)
//  File : api/payment-simulator.php
//  Updated: Proper brand icons, Rocket support, responsive
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';
require_once '../app/controllers/PaymentController.php';

$method  = $_GET['method'] ?? '';
$payId   = (int)($_GET['pay_id'] ?? 0);
$amount  = $_GET['amount'] ?? '0.00';
$phone   = $_GET['phone'] ?? '';   // pre-filled phone passed from payment.php

if (!$payId || !in_array($method, ['bkash', 'nagad', 'card', 'rocket'])) {
    die('Invalid request.');
}

// Simulator শুধু dev mode-এ চলে
$isDevMode = match($method) {
    'bkash'  => BKASH_APP_KEY     === 'your_bkash_app_key',
    'nagad'  => NAGAD_MERCHANT_ID === 'your_nagad_merchant_id',
    'card'   => SSL_STORE_ID      === 'your_store_id',
    'rocket' => BKASH_APP_KEY     === 'your_bkash_app_key',
    default  => false,
};

if (!$isDevMode) {
    http_response_code(403);
    die('Simulator is only available in development mode.');
}

$pay = db_row(
    "SELECT p.*, a.id AS appt_id FROM payments p
     JOIN appointments a ON a.id = p.appointment_id
     WHERE p.id = ?",
    [$payId]
);
if (!$pay) die('Payment record পাওয়া যায়নি।');

// ── Handle POST action ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $apptId = $pay['appt_id'];

    if ($action === 'success') {
        $fakeTxId = strtoupper($method) . '-SIM-' . strtoupper(substr(md5($payId . time()), 0, 10));
        $result   = PaymentController::nagadCallback($payId, [
            'status'          => 'success',
            'merchantOrderId' => $fakeTxId,
        ]);
        $redirect = $result['success']
            ? APP_URL . '/app/views/patient/payment.php?appt=' . $apptId . '&paid=1'
            : APP_URL . '/app/views/patient/payment.php?appt=' . $apptId . '&error=1';

    } elseif ($action === 'cancel') {
        db_run("UPDATE payments SET status = 'failed', updated_at = NOW() WHERE id = ?", [$payId]);
        $redirect = APP_URL . '/app/views/patient/payment.php?appt=' . $pay['appt_id'] . '&cancelled=1';
    } else {
        $redirect = APP_URL . '/app/views/patient/payment.php?appt=' . $pay['appt_id'];
    }

    header('Location: ' . $redirect);
    exit;
}

// ── Gateway UI config ─────────────────────────────────────────
$gateways = [
    'bkash' => [
        'name'   => 'bKash',
        'color1' => '#e2136e',
        'color2' => '#b8105a',
        'label'  => 'bKash নম্বর',
        'hint'   => '01XXXXXXXXX',
        'btn'    => 'Pay করুন',
    ],
    'nagad' => [
        'name'   => 'Nagad',
        'color1' => '#f05a28',
        'color2' => '#d44820',
        'label'  => 'Nagad নম্বর',
        'hint'   => '01XXXXXXXXX',
        'btn'    => 'পেমেন্ট করুন',
    ],
    'rocket' => [
        'name'   => 'Rocket',
        'color1' => '#8b2fc9',
        'color2' => '#6d1fa0',
        'label'  => 'Rocket নম্বর',
        'hint'   => '01XXXXXXXXX',
        'btn'    => 'পেমেন্ট করুন',
    ],
    'card'  => [
        'name'   => 'Card Payment',
        'color1' => '#1e3a8a',
        'color2' => '#1e40af',
        'label'  => 'Card Number',
        'hint'   => '**** **** **** ****',
        'btn'    => 'Pay Now',
    ],
];

$gw = $gateways[$method];
$c1 = $gw['color1'];
$c2 = $gw['color2'];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $gw['name'] ?> Simulator — MediConnect Dev</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: 'Hind Siliguri', 'Poppins', sans-serif;
    background: #f0f4f8;
    min-height: 100vh;
    display: flex; justify-content: center; align-items: center;
    padding: 20px;
    -webkit-font-smoothing: antialiased;
  }
  .card {
    background: #fff;
    border-radius: 24px;
    padding: 28px 24px 24px;
    max-width: 420px;
    width: 100%;
    box-shadow: 0 12px 48px rgba(0,0,0,0.13);
  }
  .dev-badge {
    background: #fffbeb;
    color: #92400e;
    border: 1.5px solid #fde68a;
    border-radius: 10px;
    padding: 7px 14px;
    font-size: 11px;
    font-weight: 700;
    display: flex; align-items: center; justify-content: center; gap: 6px;
    margin-bottom: 22px;
  }
  .gw-header { display: flex; align-items: center; gap: 14px; margin-bottom: 20px; }
  .gw-logo { width: 56px; height: 56px; border-radius: 16px; overflow: hidden; flex-shrink: 0; }
  .gw-logo svg { width: 56px; height: 56px; display: block; }
  .gw-info h2 { font-size: 21px; font-weight: 800; color: #1a1a1a; font-family: 'Poppins', sans-serif; }
  .gw-info p  { font-size: 12px; color: #aaa; margin-top: 2px; }
  .amount-box {
    background: linear-gradient(135deg, <?= $c1 ?>, <?= $c2 ?>);
    border-radius: 16px; padding: 22px 20px;
    text-align: center; margin-bottom: 20px; color: #fff;
    position: relative; overflow: hidden;
  }
  .amount-box::before {
    content: ''; position: absolute; top: -20px; right: -20px;
    width: 100px; height: 100px; border-radius: 50%;
    background: rgba(255,255,255,0.08);
  }
  .amount-box .lbl { font-size: 12px; opacity: .85; margin-bottom: 6px; }
  .amount-box .val { font-size: 38px; font-weight: 800; letter-spacing: -1px; font-family: 'Poppins', sans-serif; }
  .info-grid {
    background: #f8fafc; border-radius: 12px;
    padding: 14px 16px; margin-bottom: 20px;
    display: grid; gap: 10px; border: 1px solid #e9ecef;
  }
  .info-row { display: flex; justify-content: space-between; align-items: center; font-size: 13px; color: #6b7280; }
  .info-row span:last-child { font-weight: 700; color: #1f2937; }
  .field-label { font-size: 13px; color: #374151; margin-bottom: 8px; font-weight: 700; display: block; }
  .input-wrap {
    display: flex; align-items: center; gap: 10px;
    background: #f8fafc; border: 2px solid #e2e8f0;
    border-radius: 12px; padding: 13px 16px; margin-bottom: 20px;
    transition: border-color .2s, background .2s;
  }
  .input-wrap:focus-within { border-color: <?= $c1 ?>; background: #fff; }
  .input-icon { font-size: 18px; flex-shrink: 0; }
  .input-wrap input {
    flex: 1; border: none; background: transparent;
    font-size: 15px; outline: none; color: #1f2937;
    font-weight: 600; font-family: 'Poppins', sans-serif;
  }
  .input-wrap input::placeholder { color: #cbd5e1; font-weight: 400; }
  .input-hint { font-size: 10px; color: #bbb; font-weight: 600; }
  .btn-pay {
    width: 100%; padding: 15px;
    background: linear-gradient(135deg, <?= $c1 ?>, <?= $c2 ?>);
    color: #fff; border: none; border-radius: 14px;
    font-size: 16px; font-weight: 700; cursor: pointer; margin-bottom: 10px;
    transition: opacity .2s, transform .15s, box-shadow .2s;
    font-family: 'Hind Siliguri', sans-serif;
    display: flex; align-items: center; justify-content: center; gap: 8px;
  }
  .btn-pay:hover { opacity: .92; transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.18); }
  .btn-pay:active { transform: translateY(0); }
  .btn-cancel {
    width: 100%; padding: 13px;
    background: #fff; color: #6b7280;
    border: 1.5px solid #e5e7eb; border-radius: 14px;
    font-size: 14px; cursor: pointer;
    transition: background .2s, border-color .2s;
    font-family: 'Hind Siliguri', sans-serif; font-weight: 600;
    display: flex; align-items: center; justify-content: center; gap: 7px;
  }
  .btn-cancel:hover { background: #f9fafb; border-color: #d1d5db; color: #374151; }
  .secure-row {
    display: flex; align-items: center; justify-content: center;
    gap: 6px; font-size: 11px; color: #9ca3af; margin-top: 16px;
  }
  .sim-note { margin-top: 8px; font-size: 10px; color: #cbd5e1; text-align: center; line-height: 1.7; }
  @keyframes spin { to { transform: rotate(360deg); } }
  .spinner { display: inline-block; width: 16px; height: 16px; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 50%; animation: spin .7s linear infinite; }
  @media (max-width: 420px) {
    body { padding: 12px; }
    .card { padding: 20px 16px 18px; border-radius: 18px; }
    .amount-box .val { font-size: 32px; }
    .gw-logo { width: 48px; height: 48px; border-radius: 13px; }
    .gw-logo svg { width: 48px; height: 48px; }
  }
</style>
</head>
<body>
<div class="card">
  <div class="dev-badge">⚠️ DEV SIMULATOR — Production-এ দেখা যাবে না</div>

  <div class="gw-header">
    <div class="gw-logo">
      <?php if ($method === 'bkash'): ?>
      <svg viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg">
        <rect width="56" height="56" fill="#e2136e"/>
        <text x="28" y="22" text-anchor="middle" font-family="Arial,sans-serif" font-size="13" font-weight="900" fill="white">bKash</text>
        <rect x="10" y="28" width="36" height="2.5" rx="1.25" fill="rgba(255,255,255,0.5)"/>
        <text x="28" y="42" text-anchor="middle" font-family="Arial,sans-serif" font-size="9" fill="rgba(255,255,255,0.8)">MOBILE BANKING</text>
      </svg>

      <?php elseif ($method === 'nagad'): ?>
      <svg viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg">
        <defs><linearGradient id="ng" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#f97316"/><stop offset="100%" stop-color="#ef4444"/></linearGradient></defs>
        <rect width="56" height="56" fill="url(#ng)"/>
        <polyline points="14,38 14,18 28,36 42,18 42,38" fill="none" stroke="white" stroke-width="4" stroke-linejoin="round" stroke-linecap="round"/>
      </svg>

      <?php elseif ($method === 'rocket'): ?>
      <svg viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg">
        <defs><linearGradient id="rg" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#9333ea"/><stop offset="100%" stop-color="#6d28d9"/></linearGradient></defs>
        <rect width="56" height="56" fill="url(#rg)"/>
        <path d="M28 10 C28 10 20 17 20 27 L20 35 L28 39 L36 35 L36 27 C36 17 28 10 28 10Z" fill="white" opacity="0.95"/>
        <circle cx="28" cy="25" r="4" fill="#6d28d9"/>
        <path d="M20 32 L14 42 L20 38Z" fill="rgba(255,255,255,0.7)"/>
        <path d="M36 32 L42 42 L36 38Z" fill="rgba(255,255,255,0.7)"/>
        <ellipse cx="28" cy="41" rx="4" ry="3" fill="#fbbf24" opacity="0.9"/>
      </svg>

      <?php elseif ($method === 'card'): ?>
      <svg viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg">
        <defs><linearGradient id="cg" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#1e3a8a"/><stop offset="100%" stop-color="#1d4ed8"/></linearGradient></defs>
        <rect width="56" height="56" fill="url(#cg)"/>
        <rect x="8" y="16" width="40" height="26" rx="5" fill="none" stroke="white" stroke-width="2" opacity="0.8"/>
        <rect x="8" y="22" width="40" height="7" fill="rgba(255,255,255,0.15)"/>
        <rect x="12" y="31" width="9" height="6" rx="2" fill="#fbbf24" opacity="0.95"/>
        <circle cx="38" cy="34" r="5" fill="rgba(255,255,255,0.2)"/>
        <circle cx="43" cy="34" r="5" fill="rgba(251,191,36,0.3)"/>
      </svg>
      <?php endif; ?>
    </div>
    <div class="gw-info">
      <h2><?= htmlspecialchars($gw['name']) ?></h2>
      <p>Payment Gateway Simulator</p>
    </div>
  </div>

  <div class="amount-box">
    <div class="lbl">পেমেন্টের পরিমাণ</div>
    <div class="val">৳<?= number_format((float)$amount, 2) ?></div>
  </div>

  <div class="info-grid">
    <div class="info-row"><span>Pay ID</span><span>#<?= $payId ?></span></div>
    <div class="info-row"><span>Gateway</span><span><?= strtoupper($method) ?></span></div>
    <div class="info-row"><span>Merchant</span><span>MediConnect BD</span></div>
    <div class="info-row"><span>Currency</span><span>BDT</span></div>
  </div>

  <label class="field-label"><?= htmlspecialchars($gw['label']) ?></label>
  <div class="input-wrap">
    <span class="input-icon">📱</span>
    <input type="text"
           placeholder="<?= htmlspecialchars($gw['hint']) ?>"
           value="<?= htmlspecialchars($phone) ?>"
           id="simInput"
           <?= $method === 'card' ? 'maxlength="19"' : 'maxlength="11" inputmode="numeric"' ?>>
    <span class="input-hint">Sim</span>
  </div>

  <form method="POST" id="simForm">
    <button type="submit" name="action" value="success" class="btn-pay" id="payBtn" onclick="handlePay(this)">
      ✅ <?= htmlspecialchars($gw['btn']) ?> — সফল করুন
    </button>
    <button type="submit" name="action" value="cancel" class="btn-cancel">
      ✖ বাতিল করুন
    </button>
  </form>

  <div class="secure-row">🔒 256-bit SSL Encrypted (Simulated)</div>
  <p class="sim-note">এটি একটি local development simulator।<br>Real credentials দিলে এই page আর দেখাবে না।</p>
</div>
<script>
function handlePay(btn) {
  setTimeout(() => {
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> প্রক্রিয়া চলছে…';
  }, 0);
}
<?php if ($method === 'card'): ?>
document.getElementById('simInput')?.addEventListener('input', function(e) {
  let v = e.target.value.replace(/\D/g,'').slice(0,16);
  e.target.value = v.replace(/(.{4})/g,'$1  ').trim();
});
<?php else: ?>
document.getElementById('simInput')?.addEventListener('input', function(e) {
  e.target.value = e.target.value.replace(/\D/g,'').slice(0,11);
});
<?php endif; ?>
</script>
</body>
</html>