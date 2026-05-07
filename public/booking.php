<?php
// ============================================================
//  MediConnect BD — Appointment Booking Page  (Redesigned)
//  File : public/booking.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

require_login();

$doctorId = (int)($_GET['doctor'] ?? 0);
if (!$doctorId) {
    set_flash(FLASH_ERROR, 'ডাক্তার নির্বাচন করুন।');
    redirect('/public/doctors.php');
}

// Doctor info
$doctor = db_row(
    "SELECT d.id, u.name, u.avatar, u.phone,
            d.speciality, d.qualification, d.experience_years,
            d.consultation_fee, d.chamber_fee, d.hospital_name,
            d.rating, d.total_reviews, d.is_available, d.bio
     FROM doctors d
     JOIN users u ON d.user_id = u.id
     WHERE d.id = ? AND d.is_verified = 1 AND u.is_active = 1",
    [$doctorId]
);

if (!$doctor) {
    set_flash(FLASH_ERROR, 'ডাক্তার পাওয়া যায়নি।');
    redirect('/public/doctors.php');
}

// Doctor schedules
$schedules = db_rows(
    "SELECT * FROM doctor_schedules WHERE doctor_id = ? AND is_active = 1
     ORDER BY FIELD(day_of_week,'Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday')",
    [$doctorId]
);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Invalid request.';
    } else {
        $apptDate  = $_POST['appt_date']  ?? '';
        $apptTime  = $_POST['appt_time']  ?? '';
        $apptType  = $_POST['appt_type']  ?? 'online';
        $complaint = trim($_POST['complaint'] ?? '');

        if (empty($apptDate) || strtotime($apptDate) < strtotime('today')) {
            $errors['date'] = 'সঠিক তারিখ দাও (আজ বা পরে)।';
        }
        if (empty($apptTime)) {
            $errors['time'] = 'সময় নির্বাচন করো।';
        }
        if (!in_array($apptType, ['online', 'in_person'])) {
            $errors['type'] = 'ধরন নির্বাচন করো।';
        }

        if (empty($errors)) {
            $slotTaken = db_exists(
                "SELECT id FROM appointments WHERE doctor_id = ? AND appt_date = ? AND appt_time = ? AND status NOT IN ('cancelled','no_show')",
                [$doctorId, $apptDate, $apptTime]
            );
            if ($slotTaken) {
                $errors['time'] = 'এই slot টি আগেই book হয়ে গেছে। অন্য সময় বেছে নাও।';
            }
        }

        if (empty($errors)) {
            $roomId = ($apptType === 'online') ? create_room_id_simple($doctorId) : null;
            $fee    = ($apptType === 'online') ? $doctor['consultation_fee'] : $doctor['chamber_fee'];

            $apptId = db_insert(
                "INSERT INTO appointments (patient_id, doctor_id, appt_date, appt_time, appt_type, chief_complaint, room_id, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
                [$_SESSION['user_id'], $doctorId, $apptDate, $apptTime, $apptType, $complaint, $roomId]
            );

            $platformFee    = round($fee * PLATFORM_FEE_PERCENT / 100, 2);
            $doctorEarnings = $fee - $platformFee;
            db_insert(
                "INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, platform_fee, doctor_earnings, payment_method, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'bkash', 'pending')",
                [$apptId, $_SESSION['user_id'], $doctorId, $fee, $platformFee, $doctorEarnings]
            );

            db_insert(
                "INSERT INTO notifications (user_id, title, message, type, link)
                 VALUES (?, ?, ?, 'appointment', ?)",
                [$_SESSION['user_id'],
                 'Appointment নেওয়া হয়েছে',
                 'Dr. ' . $doctor['name'] . ' এর সাথে ' . $apptDate . ' তারিখে appointment নেওয়া হয়েছে।',
                 '/app/views/patient/dashboard.php']
            );

            set_flash(FLASH_SUCCESS, '✅ Appointment সফলভাবে নেওয়া হয়েছে! Payment পেজে যাচ্ছো...');
            redirect('/app/views/patient/payment.php?appt=' . $apptId);
        }
    }
}

function create_room_id_simple(int $doctorId): string {
    return WEBRTC_ROOM_PREFIX . $doctorId . '_' . bin2hex(random_bytes(6));
}

// Available dates (next ADVANCE_BOOK_DAYS)
$scheduleDayNames = array_column($schedules, 'day_of_week');
$availableDates   = [];
for ($i = 0; $i < ADVANCE_BOOK_DAYS; $i++) {
    $ts      = strtotime("+$i days");
    $dayName = date('l', $ts);
    if (in_array($dayName, $scheduleDayNames)) {
        $availableDates[] = date('Y-m-d', $ts);
    }
}

// Day‑name short map for Bengali display
$bnDay = [
    'Sat' => 'শনি', 'Sun' => 'রবি', 'Mon' => 'সোম',
    'Tue' => 'মঙ্গল', 'Wed' => 'বুধ', 'Thu' => 'বৃহঃ', 'Fri' => 'শুক্র'
];
$bnMonth = [
    'Jan'=>'জানু','Feb'=>'ফেব','Mar'=>'মার্চ','Apr'=>'এপ্রিল',
    'May'=>'মে','Jun'=>'জুন','Jul'=>'জুলাই','Aug'=>'আগ',
    'Sep'=>'সেপ','Oct'=>'অক্টো','Nov'=>'নভে','Dec'=>'ডিসে'
];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment বুক করুন — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css">
    <style>
    /* ══════════════════════════════════════════
       BOOKING PAGE — CUSTOM STYLES
    ══════════════════════════════════════════ */

    /* ── Page background ── */
    .booking-page {
        background: linear-gradient(135deg, #f0f4ff 0%, #f8fbff 60%, #f0faf8 100%);
        min-height: 100vh;
        padding: 32px 0 60px;
    }

    /* ── Breadcrumb ── */
    .booking-breadcrumb {
        font-size: 0.85rem;
        color: var(--text-muted);
        margin-bottom: 20px;
    }
    .booking-breadcrumb a { color: var(--primary); font-weight: 500; }
    .booking-breadcrumb span { margin: 0 6px; }

    /* ══ DOCTOR CARD (left sidebar) ══ */
    .doctor-sidebar {
        background: var(--white);
        border-radius: 20px;
        box-shadow: 0 4px 30px rgba(13,110,253,0.07);
        border: 1px solid rgba(13,110,253,0.08);
        overflow: hidden;
        position: sticky;
        top: 82px;
    }
    .doctor-sidebar-header {
        background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
        padding: 28px 24px;
        text-align: center;
        position: relative;
    }
    .doctor-sidebar-header::after {
        content: '';
        position: absolute;
        bottom: -18px; left: 50%; transform: translateX(-50%);
        width: 40px; height: 40px;
        background: var(--white);
        border-radius: 50%;
        box-shadow: 0 0 0 6px rgba(255,255,255,0.25);
    }
    .doctor-avatar-wrap {
        position: relative;
        display: inline-block;
        margin-bottom: 14px;
    }
    .doctor-avatar-wrap img {
        width: 90px; height: 90px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid rgba(255,255,255,0.8);
        box-shadow: 0 4px 16px rgba(0,0,0,0.2);
    }
    .availability-dot {
        position: absolute;
        bottom: 4px; right: 4px;
        width: 16px; height: 16px;
        border-radius: 50%;
        background: #22c55e;
        border: 2px solid var(--white);
    }
    .doctor-sidebar-header .doc-name {
        color: #fff;
        font-size: 1.05rem;
        font-weight: 700;
        margin-bottom: 6px;
    }
    .doc-spec-badge {
        display: inline-block;
        background: rgba(255,255,255,0.22);
        color: #fff;
        font-size: 0.78rem;
        font-weight: 600;
        padding: 4px 14px;
        border-radius: 20px;
        border: 1px solid rgba(255,255,255,0.3);
        backdrop-filter: blur(4px);
    }
    .doctor-sidebar-body { padding: 28px 20px 20px; }
    .doc-qualification {
        font-size: 0.82rem;
        color: var(--text-muted);
        text-align: center;
        margin-bottom: 12px;
    }
    .doc-hospital {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 0.82rem;
        color: var(--text-muted);
        background: #f8faff;
        border-radius: 10px;
        padding: 8px 12px;
        margin-bottom: 16px;
    }
    .doc-hospital i { color: var(--primary); font-size: 1rem; flex-shrink: 0; }

    .doc-stats {
        display: flex;
        gap: 0;
        border: 1px solid var(--border);
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 16px;
    }
    .doc-stat {
        flex: 1;
        text-align: center;
        padding: 12px 8px;
        border-right: 1px solid var(--border);
    }
    .doc-stat:last-child { border-right: none; }
    .doc-stat .val {
        font-size: 1rem;
        font-weight: 700;
        color: var(--dark);
        display: block;
        line-height: 1.2;
    }
    .doc-stat .lbl {
        font-size: 0.7rem;
        color: var(--text-muted);
        display: block;
        margin-top: 2px;
    }
    .doc-stat .val.text-warning i { font-size: 0.85rem; }

    .fee-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 9px 12px;
        border-radius: 10px;
        background: #f8faff;
        margin-bottom: 8px;
        font-size: 0.875rem;
    }
    .fee-row .fee-label { color: var(--text-muted); font-weight: 500; }
    .fee-row .fee-val { font-weight: 700; font-size: 1rem; color: var(--primary); }
    .fee-row .fee-val.in-person { color: #059669; }

    /* ══ BOOKING FORM CARD ══ */
    .booking-card {
        background: var(--white);
        border-radius: 20px;
        box-shadow: 0 4px 30px rgba(13,110,253,0.07);
        border: 1px solid rgba(13,110,253,0.08);
        overflow: hidden;
    }
    .booking-card-header {
        background: linear-gradient(90deg, #f8faff 0%, #eef4ff 100%);
        padding: 22px 28px;
        border-bottom: 1px solid rgba(13,110,253,0.08);
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .booking-card-header .icon-wrap {
        width: 44px; height: 44px;
        background: linear-gradient(135deg, var(--primary), #0a58ca);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 1.1rem;
        flex-shrink: 0;
    }
    .booking-card-header h5 {
        font-size: 1.1rem;
        font-weight: 700;
        margin: 0;
        color: var(--dark);
    }
    .booking-card-header p {
        font-size: 0.82rem;
        color: var(--text-muted);
        margin: 2px 0 0;
    }
    .booking-card-body { padding: 28px; }

    /* ── Step indicator ── */
    .booking-steps {
        display: flex;
        align-items: center;
        gap: 0;
        margin-bottom: 30px;
        overflow-x: auto;
        padding-bottom: 4px;
    }
    .booking-steps::-webkit-scrollbar { height: 0; }
    .b-step {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 5px;
        flex: 1;
        min-width: 70px;
        position: relative;
    }
    .b-step:not(:last-child)::after {
        content: '';
        position: absolute;
        top: 14px; left: calc(50% + 14px);
        width: calc(100% - 28px);
        height: 2px;
        background: var(--border);
        z-index: 0;
    }
    .b-step.done:not(:last-child)::after,
    .b-step.active:not(:last-child)::after {
        background: var(--primary);
    }
    .b-step-num {
        width: 28px; height: 28px;
        border-radius: 50%;
        background: var(--border);
        color: var(--text-muted);
        font-size: 0.8rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 1;
        transition: all 0.3s;
    }
    .b-step.active .b-step-num {
        background: var(--primary);
        color: #fff;
        box-shadow: 0 0 0 4px rgba(13,110,253,0.18);
    }
    .b-step.done .b-step-num {
        background: #22c55e;
        color: #fff;
    }
    .b-step-label {
        font-size: 0.72rem;
        color: var(--text-muted);
        font-weight: 500;
        white-space: nowrap;
        text-align: center;
    }
    .b-step.active .b-step-label { color: var(--primary); font-weight: 600; }
    .b-step.done .b-step-label { color: #22c55e; }

    /* ── Section label ── */
    .section-label {
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.7px;
        color: var(--primary);
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 7px;
    }
    .section-label::after {
        content: '';
        flex: 1;
        height: 1px;
        background: var(--border);
    }

    /* ── Appointment type cards ── */
    .appt-type-wrap { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .appt-type-label {
        position: relative;
        cursor: pointer;
    }
    .appt-type-label input[type="radio"] {
        position: absolute; opacity: 0; width: 0; height: 0;
    }
    .appt-type-card {
        border: 2px solid var(--border);
        border-radius: 14px;
        padding: 18px 14px;
        text-align: center;
        transition: all 0.25s;
        background: #fafbff;
        height: 100%;
    }
    .appt-type-card:hover { border-color: var(--primary); background: var(--primary-light); }
    .appt-type-label input:checked ~ .appt-type-card {
        border-color: var(--primary);
        background: var(--primary-light);
        box-shadow: 0 0 0 4px rgba(13,110,253,0.1);
    }
    .appt-type-label input:checked ~ .appt-type-card.in-person-card {
        border-color: #059669;
        background: #f0fdf4;
        box-shadow: 0 0 0 4px rgba(5,150,105,0.1);
    }
    .appt-icon {
        width: 48px; height: 48px;
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.35rem;
        margin: 0 auto 10px;
    }
    .appt-icon.online { background: rgba(13,110,253,0.12); color: var(--primary); }
    .appt-icon.in-person { background: rgba(5,150,105,0.12); color: #059669; }
    .appt-type-card .type-name {
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--dark);
        margin-bottom: 4px;
    }
    .appt-type-card .type-fee {
        font-size: 0.82rem;
        color: var(--text-muted);
        font-weight: 500;
    }
    .appt-type-card .type-fee strong {
        display: block;
        font-size: 1rem;
        font-weight: 700;
        color: var(--primary);
        margin-top: 2px;
    }
    .appt-type-card.in-person-card .type-fee strong { color: #059669; }
    .selected-check {
        position: absolute;
        top: 10px; right: 12px;
        width: 20px; height: 20px;
        background: var(--primary);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        color: #fff;
        font-size: 0.65rem;
        opacity: 0;
        transition: opacity 0.2s;
    }
    .appt-type-label input:checked ~ .selected-check { opacity: 1; }
    .appt-type-label input:checked ~ .in-person-card ~ .selected-check { background: #059669; }

    /* ── Date chips ── */
    .date-scroll-wrap {
        overflow-x: auto;
        padding-bottom: 8px;
        margin: 0 -4px;
        padding: 4px;
        scrollbar-width: thin;
        scrollbar-color: var(--primary) transparent;
    }
    .date-scroll-wrap::-webkit-scrollbar { height: 4px; }
    .date-scroll-wrap::-webkit-scrollbar-track { background: var(--border); border-radius: 4px; }
    .date-scroll-wrap::-webkit-scrollbar-thumb { background: var(--primary); border-radius: 4px; }
    .date-scroll-inner { display: flex; gap: 10px; }
    .date-chip {
        flex-shrink: 0;
        min-width: 64px;
        text-align: center;
        border: 2px solid var(--border);
        border-radius: 14px;
        padding: 10px 8px;
        cursor: pointer;
        transition: all 0.22s;
        background: #fafbff;
        user-select: none;
    }
    .date-chip:hover {
        border-color: var(--primary);
        background: var(--primary-light);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(13,110,253,0.15);
    }
    .date-chip.active {
        border-color: var(--primary);
        background: linear-gradient(135deg, var(--primary), #0a58ca);
        color: #fff !important;
        box-shadow: 0 6px 18px rgba(13,110,253,0.3);
        transform: translateY(-3px);
    }
    .date-chip .dc-day {
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--text-muted);
        display: block;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .date-chip.active .dc-day { color: rgba(255,255,255,0.8); }
    .date-chip .dc-num {
        font-size: 1.2rem;
        font-weight: 800;
        display: block;
        color: var(--dark);
        line-height: 1.2;
    }
    .date-chip.active .dc-num { color: #fff; }
    .date-chip .dc-month {
        font-size: 0.7rem;
        color: var(--text-muted);
        display: block;
    }
    .date-chip.active .dc-month { color: rgba(255,255,255,0.75); }

    /* ── Time slots ── */
    #timeSlotSection {
        transition: all 0.3s;
    }
    .time-slots-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }
    .slot-btn {
        border: 1.5px solid var(--border);
        background: #fafbff;
        color: var(--text-main);
        font-size: 0.82rem;
        font-weight: 600;
        padding: 7px 14px;
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.2s;
        font-family: var(--font-main);
    }
    .slot-btn:hover:not(:disabled) {
        border-color: var(--primary);
        background: var(--primary-light);
        color: var(--primary);
    }
    .slot-btn.active {
        background: var(--primary);
        border-color: var(--primary);
        color: #fff;
        box-shadow: 0 3px 10px rgba(13,110,253,0.25);
    }
    .slot-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
        text-decoration: line-through;
    }
    .slots-loading {
        display: flex; align-items: center; gap: 8px;
        color: var(--text-muted); font-size: 0.85rem;
    }
    .slots-empty {
        background: #fff8f0;
        border: 1px solid #fde8c8;
        border-radius: 10px;
        padding: 12px 16px;
        color: #b45309;
        font-size: 0.85rem;
        display: flex; align-items: center; gap: 8px;
    }

    /* ── Complaint textarea ── */
    .complaint-input {
        border: 2px solid var(--border);
        border-radius: 14px;
        padding: 14px 16px;
        font-size: 0.9rem;
        font-family: var(--font-main);
        resize: vertical;
        min-height: 90px;
        transition: border-color 0.2s;
        width: 100%;
        background: #fafbff;
    }
    .complaint-input:focus {
        border-color: var(--primary);
        outline: none;
        background: #fff;
        box-shadow: 0 0 0 4px rgba(13,110,253,0.08);
    }
    .char-counter {
        font-size: 0.75rem;
        color: var(--text-muted);
        text-align: right;
        margin-top: 4px;
    }

    /* ── Booking Summary ── */
    .booking-summary-card {
        background: linear-gradient(135deg, #f0f6ff 0%, #f8faff 100%);
        border: 1.5px solid rgba(13,110,253,0.15);
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .booking-summary-card .summary-title {
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: var(--primary);
        margin-bottom: 14px;
        display: flex; align-items: center; gap: 7px;
    }
    .summary-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 6px 0;
        font-size: 0.875rem;
        border-bottom: 1px dashed var(--border);
    }
    .summary-row:last-of-type { border-bottom: none; }
    .summary-row .sr-label { color: var(--text-muted); }
    .summary-row .sr-val { font-weight: 600; color: var(--dark); }
    .summary-total-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 10px;
        margin-top: 4px;
        border-top: 2px solid rgba(13,110,253,0.15);
    }
    .summary-total-row .st-label { font-weight: 700; font-size: 0.9rem; }
    .summary-total-row .st-amount {
        font-size: 1.2rem;
        font-weight: 800;
        color: var(--primary);
    }

    /* ── Submit button ── */
    .btn-book-now {
        background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
        color: #fff;
        border: none;
        border-radius: 14px;
        padding: 14px 28px;
        font-size: 1rem;
        font-weight: 700;
        width: 100%;
        display: flex; align-items: center; justify-content: center; gap: 10px;
        transition: all 0.3s;
        font-family: var(--font-main);
        letter-spacing: 0.2px;
        position: relative;
        overflow: hidden;
    }
    .btn-book-now::before {
        content: '';
        position: absolute;
        top: 0; left: -100%;
        width: 100%; height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.15), transparent);
        transition: left 0.5s;
    }
    .btn-book-now:hover:not(:disabled)::before { left: 100%; }
    .btn-book-now:hover:not(:disabled) {
        transform: translateY(-2px);
        box-shadow: 0 8px 28px rgba(13,110,253,0.38);
    }
    .btn-book-now:disabled {
        opacity: 0.55;
        cursor: not-allowed;
        transform: none;
        box-shadow: none;
    }

    /* ── Error messages ── */
    .field-error {
        color: var(--danger);
        font-size: 0.78rem;
        margin-top: 5px;
        display: flex; align-items: center; gap: 5px;
    }

    /* ── Flash messages ── */
    .alert { border-radius: 12px; font-size: 0.9rem; }

    /* ── No schedule warning ── */
    .no-schedule-alert {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 12px;
        padding: 14px 18px;
        color: #92400e;
        font-size: 0.875rem;
        display: flex; align-items: center; gap: 10px;
    }

    /* ══ RESPONSIVE ══ */
    @media (max-width: 991px) {
        .doctor-sidebar { position: static; margin-bottom: 20px; }
    }
    @media (max-width: 767px) {
        .booking-page { padding: 16px 0 50px; }
        .booking-card-body { padding: 20px 16px; }
        .appt-type-wrap { gap: 10px; }
        .appt-type-card { padding: 14px 10px; }
        .appt-icon { width: 40px; height: 40px; font-size: 1.1rem; }
        .booking-steps { margin-bottom: 20px; }
        .b-step-label { font-size: 0.65rem; }
        .date-chip { min-width: 56px; }
    }
    @media (max-width: 480px) {
        .appt-type-card .type-name { font-size: 0.82rem; }
        .booking-card-header { padding: 16px; }
        .booking-card-header h5 { font-size: 1rem; }
    }
    </style>
</head>
<body>
<?php include '../app/views/partials/navbar.php'; ?>

<div class="booking-page">
<div class="container">

    <!-- Breadcrumb -->
    <nav class="booking-breadcrumb d-none d-md-flex align-items-center">
        <a href="/public/index.php"><i class="fa-solid fa-house me-1"></i>হোম</a>
        <span>›</span>
        <a href="/public/doctors.php">ডাক্তার</a>
        <span>›</span>
        <a href="/public/doctor-profile.php?id=<?= $doctorId ?>">Dr. <?= h($doctor['name']) ?></a>
        <span>›</span>
        <span style="color:var(--dark);font-weight:600;">Appointment</span>
    </nav>

    <div class="row g-4">

        <!-- ══ LEFT — Doctor Sidebar ══ -->
        <div class="col-lg-4 col-md-5">
            <div class="doctor-sidebar">

                <!-- Gradient header -->
                <div class="doctor-sidebar-header">
                    <div class="doctor-avatar-wrap">
                        <img src="<?= AVATAR_URL ?>/<?= h($doctor['avatar'] ?? 'default-avatar.png') ?>"
                             alt="Dr. <?= h($doctor['name']) ?>">
                        <?php if ($doctor['is_available']): ?>
                        <span class="availability-dot" title="এখন উপলব্ধ"></span>
                        <?php endif; ?>
                    </div>
                    <div class="doc-name">Dr. <?= h($doctor['name']) ?></div>
                    <span class="doc-spec-badge">
                        <i class="fa-solid fa-stethoscope me-1"></i><?= h($doctor['speciality']) ?>
                    </span>
                </div>

                <div class="doctor-sidebar-body">
                    <p class="doc-qualification"><?= h($doctor['qualification']) ?></p>

                    <?php if ($doctor['hospital_name']): ?>
                    <div class="doc-hospital">
                        <i class="fa-solid fa-hospital"></i>
                        <span><?= h($doctor['hospital_name']) ?></span>
                    </div>
                    <?php endif; ?>

                    <!-- Stats row -->
                    <div class="doc-stats">
                        <div class="doc-stat">
                            <span class="val text-warning"><i class="fa-solid fa-star"></i> <?= number_format($doctor['rating'],1) ?></span>
                            <span class="lbl"><?= $doctor['total_reviews'] ?> রিভিউ</span>
                        </div>
                        <div class="doc-stat">
                            <span class="val text-primary"><?= $doctor['experience_years'] ?></span>
                            <span class="lbl">বছর অভিজ্ঞতা</span>
                        </div>
                        <div class="doc-stat">
                            <span class="val text-success"><i class="fa-solid fa-check-circle" style="font-size:.85rem"></i></span>
                            <span class="lbl">যাচাইকৃত</span>
                        </div>
                    </div>

                    <!-- Fees -->
                    <div class="fee-row">
                        <span class="fee-label"><i class="fa-solid fa-video me-1 text-primary"></i> অনলাইন ফি</span>
                        <span class="fee-val">৳<?= number_format($doctor['consultation_fee']) ?></span>
                    </div>
                    <?php if ($doctor['chamber_fee'] > 0): ?>
                    <div class="fee-row">
                        <span class="fee-label"><i class="fa-solid fa-hospital-user me-1" style="color:#059669"></i> সরাসরি ফি</span>
                        <span class="fee-val in-person">৳<?= number_format($doctor['chamber_fee']) ?></span>
                    </div>
                    <?php endif; ?>

                    <!-- Bio preview -->
                    <?php if (!empty($doctor['bio'])): ?>
                    <div style="margin-top:12px;padding:12px;background:#f8faff;border-radius:10px;font-size:0.8rem;color:var(--text-muted);line-height:1.6;">
                        <?= nl2br(h(mb_substr($doctor['bio'], 0, 140))) ?><?= mb_strlen($doctor['bio']) > 140 ? '…' : '' ?>
                    </div>
                    <?php endif; ?>

                    <!-- Back link -->
                    <a href="/public/doctor-profile.php?id=<?= $doctorId ?>"
                       class="d-flex align-items-center gap-2 mt-3 text-muted"
                       style="font-size:0.82rem;">
                        <i class="fa-solid fa-arrow-left"></i> প্রোফাইল দেখুন
                    </a>
                </div>
            </div>
        </div>

        <!-- ══ RIGHT — Booking Form ══ -->
        <div class="col-lg-8 col-md-7">
            <div class="booking-card">

                <!-- Card header -->
                <div class="booking-card-header">
                    <div class="icon-wrap">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>
                    <div>
                        <h5>Appointment নিন</h5>
                        <p>সুবিধাজনক তারিখ ও সময় বেছে নিন</p>
                    </div>
                </div>

                <div class="booking-card-body">

                    <!-- Progress steps -->
                    <div class="booking-steps" id="bookingSteps">
                        <div class="b-step active" id="step1">
                            <div class="b-step-num">1</div>
                            <div class="b-step-label">ধরন</div>
                        </div>
                        <div class="b-step" id="step2">
                            <div class="b-step-num">2</div>
                            <div class="b-step-label">তারিখ</div>
                        </div>
                        <div class="b-step" id="step3">
                            <div class="b-step-num">3</div>
                            <div class="b-step-label">সময়</div>
                        </div>
                        <div class="b-step" id="step4">
                            <div class="b-step-num">4</div>
                            <div class="b-step-label">নিশ্চিত</div>
                        </div>
                    </div>

                    <?= get_flash() ?>

                    <form method="POST" action="" id="bookingForm" novalidate>
                        <?= csrf_field() ?>

                        <!-- ── STEP 1: Appointment Type ── -->
                        <div class="section-label">
                            <i class="fa-solid fa-circle-dot"></i> Appointment ধরন <span class="text-danger">*</span>
                        </div>
                        <div class="appt-type-wrap mb-4">
                            <!-- Video Call -->
                            <label class="appt-type-label">
                                <input type="radio" name="appt_type" id="type_online" value="online"
                                       <?= ($_POST['appt_type'] ?? 'online') === 'online' ? 'checked' : '' ?>>
                                <div class="appt-type-card">
                                    <div class="appt-icon online">
                                        <i class="fa-solid fa-video"></i>
                                    </div>
                                    <div class="type-name">Video Call</div>
                                    <div class="type-fee">
                                        অনলাইন পরামর্শ
                                        <strong>৳<?= number_format($doctor['consultation_fee']) ?></strong>
                                    </div>
                                </div>
                                <div class="selected-check"><i class="fa-solid fa-check"></i></div>
                            </label>

                            <?php if ($doctor['chamber_fee'] > 0): ?>
                            <!-- In-person -->
                            <label class="appt-type-label">
                                <input type="radio" name="appt_type" id="type_inperson" value="in_person"
                                       <?= ($_POST['appt_type'] ?? '') === 'in_person' ? 'checked' : '' ?>>
                                <div class="appt-type-card in-person-card">
                                    <div class="appt-icon in-person">
                                        <i class="fa-solid fa-hospital-user"></i>
                                    </div>
                                    <div class="type-name">সরাসরি</div>
                                    <div class="type-fee">
                                        চেম্বারে দেখান
                                        <strong style="color:#059669">৳<?= number_format($doctor['chamber_fee']) ?></strong>
                                    </div>
                                </div>
                                <div class="selected-check" style="background:#059669"><i class="fa-solid fa-check"></i></div>
                            </label>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($errors['type'])): ?>
                        <div class="field-error mb-3"><i class="fa-solid fa-circle-exclamation"></i> <?= h($errors['type']) ?></div>
                        <?php endif; ?>

                        <!-- ── STEP 2: Date ── -->
                        <div class="section-label">
                            <i class="fa-regular fa-calendar"></i> তারিখ বেছে নিন <span class="text-danger">*</span>
                        </div>
                        <div class="mb-4">
                            <?php if (empty($availableDates)): ?>
                                <div class="no-schedule-alert">
                                    <i class="fa-solid fa-triangle-exclamation fa-lg"></i>
                                    <span>এই ডাক্তারের এখন কোনো সক্রিয় schedule নেই।</span>
                                </div>
                            <?php else: ?>
                            <div class="date-scroll-wrap">
                                <div class="date-scroll-inner">
                                    <?php foreach (array_slice($availableDates, 0, 14) as $idx => $date):
                                        $dayEn  = date('D', strtotime($date));
                                        $monthEn = date('M', strtotime($date));
                                        $isSelected = ($_POST['appt_date'] ?? '') === $date;
                                    ?>
                                    <div class="date-chip <?= $isSelected ? 'active' : '' ?>"
                                         data-date="<?= $date ?>">
                                        <span class="dc-day"><?= $bnDay[$dayEn] ?? $dayEn ?></span>
                                        <span class="dc-num"><?= date('d', strtotime($date)) ?></span>
                                        <span class="dc-month"><?= $bnMonth[$monthEn] ?? $monthEn ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="appt_date" id="selectedDate"
                                   value="<?= h($_POST['appt_date'] ?? '') ?>" required>
                            <?php if (!empty($errors['date'])): ?>
                            <div class="field-error mt-2">
                                <i class="fa-solid fa-circle-exclamation"></i> <?= h($errors['date']) ?>
                            </div>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        <!-- ── STEP 3: Time Slots ── -->
                        <div id="timeSlotSection" style="display:none;" class="mb-4">
                            <div class="section-label">
                                <i class="fa-regular fa-clock"></i> সময় বেছে নিন <span class="text-danger">*</span>
                            </div>
                            <div id="timeSlots" class="time-slots-grid">
                                <div class="slots-loading">
                                    <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                    <span>Slot লোড হচ্ছে…</span>
                                </div>
                            </div>
                            <input type="hidden" name="appt_time" id="selectedTime"
                                   value="<?= h($_POST['appt_time'] ?? '') ?>" required>
                            <?php if (!empty($errors['time'])): ?>
                            <div class="field-error mt-2">
                                <i class="fa-solid fa-circle-exclamation"></i> <?= h($errors['time']) ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- ── Chief Complaint ── -->
                        <div class="mb-4">
                            <div class="section-label">
                                <i class="fa-regular fa-note-sticky"></i> আপনার সমস্যা লিখুন
                                <span style="font-size:0.7rem;font-weight:500;color:var(--text-muted);text-transform:none;letter-spacing:0;">(ঐচ্ছিক)</span>
                            </div>
                            <textarea name="complaint" id="complaintText"
                                      class="complaint-input" rows="3" maxlength="500"
                                      placeholder="কোন সমস্যার জন্য দেখাতে চান সংক্ষেপে লিখুন…"><?= h($_POST['complaint'] ?? '') ?></textarea>
                            <div class="char-counter"><span id="charCount">0</span>/500</div>
                        </div>

                        <!-- ── STEP 4: Summary ── -->
                        <div id="bookingSummary" class="booking-summary-card d-none">
                            <div class="summary-title">
                                <i class="fa-solid fa-clipboard-list"></i> Booking Summary
                            </div>
                            <div class="summary-row">
                                <span class="sr-label">ডাক্তার</span>
                                <span class="sr-val">Dr. <?= h($doctor['name']) ?></span>
                            </div>
                            <div class="summary-row">
                                <span class="sr-label">বিশেষজ্ঞতা</span>
                                <span class="sr-val"><?= h($doctor['speciality']) ?></span>
                            </div>
                            <div class="summary-row">
                                <span class="sr-label">ধরন</span>
                                <span class="sr-val" id="summaryType">Video Call</span>
                            </div>
                            <div class="summary-row">
                                <span class="sr-label">তারিখ</span>
                                <span class="sr-val" id="summaryDate">—</span>
                            </div>
                            <div class="summary-row">
                                <span class="sr-label">সময়</span>
                                <span class="sr-val" id="summaryTime">—</span>
                            </div>
                            <div class="summary-total-row">
                                <span class="st-label">মোট ফি</span>
                                <span class="st-amount" id="summaryFee">৳<?= number_format($doctor['consultation_fee']) ?></span>
                            </div>
                        </div>

                        <!-- Submit -->
                        <button type="submit" class="btn-book-now" id="bookBtn" disabled>
                            <i class="fa-solid fa-calendar-check"></i>
                            Appointment নিশ্চিত করুন
                            <i class="fa-solid fa-arrow-right ms-auto"></i>
                        </button>

                        <p class="text-center text-muted mt-3" style="font-size:0.78rem;">
                            <i class="fa-solid fa-shield-halved me-1 text-success"></i>
                            আপনার তথ্য সম্পূর্ণ নিরাপদ। Payment পরের ধাপে করতে হবে।
                        </p>
                    </form>
                </div><!-- /card-body -->
            </div><!-- /booking-card -->
        </div>

    </div><!-- /row -->
</div><!-- /container -->
</div><!-- /booking-page -->

<?php include '../app/views/partials/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
/* ============================================================
   BOOKING PAGE — JAVASCRIPT
   ============================================================ */

const schedules  = <?= json_encode($schedules) ?>;
const onlineFee  = <?= (int)$doctor['consultation_fee'] ?>;
const chamberFee = <?= (int)$doctor['chamber_fee'] ?>;

/* ── Step helpers ── */
function setStep(num) {
    for (let i = 1; i <= 4; i++) {
        const el = document.getElementById('step' + i);
        el.classList.remove('active','done');
        if (i < num)  el.classList.add('done');
        if (i === num) el.classList.add('active');
    }
}

/* ── Date chip selection ── */
document.querySelectorAll('.date-chip').forEach(chip => {
    chip.addEventListener('click', () => {
        document.querySelectorAll('.date-chip').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        const date = chip.dataset.date;
        document.getElementById('selectedDate').value = date;
        document.getElementById('summaryDate').textContent = formatBnDate(date);
        document.getElementById('selectedTime').value = '';
        document.getElementById('summaryTime').textContent = '—';
        loadSlots(date);
        setStep(3);
        updateSummary();
    });
});

/* ── Date formatter ── */
function formatBnDate(dateStr) {
    const d = new Date(dateStr + 'T00:00:00');
    const days   = ['রবি','সোম','মঙ্গল','বুধ','বৃহঃ','শুক্র','শনি'];
    const months = ['জানু','ফেব','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগ','সেপ','অক্টো','নভে','ডিসে'];
    return `${days[d.getDay()]}, ${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}`;
}

/* ── Load time slots ── */
function loadSlots(date) {
    const dayName  = new Date(date + 'T00:00:00').toLocaleDateString('en-US', {weekday:'long'});
    const sched    = schedules.find(s => s.day_of_week === dayName);
    const container = document.getElementById('timeSlots');
    const section  = document.getElementById('timeSlotSection');

    section.style.display = 'block';
    container.innerHTML   = '<div class="slots-loading"><div class="spinner-border spinner-border-sm text-primary" role="status"></div><span>Slot লোড হচ্ছে…</span></div>';

    setTimeout(() => {
        container.innerHTML = '';
        if (!sched) {
            container.innerHTML = '<div class="slots-empty"><i class="fa-solid fa-calendar-xmark"></i> এই দিনে কোনো slot নেই।</div>';
            return;
        }

        const slots   = generateSlots(sched);
        const morning = slots.filter(s => parseInt(s) < 12);
        const noon    = slots.filter(s => { const h = parseInt(s); return h >= 12 && h < 17; });
        const evening = slots.filter(s => parseInt(s) >= 17);

        if (slots.length === 0) {
            container.innerHTML = '<div class="slots-empty"><i class="fa-solid fa-calendar-xmark"></i> কোনো slot পাওয়া যায়নি।</div>';
            return;
        }

        const groups = [
            { label:'🌅 সকাল', slots: morning },
            { label:'☀️ দুপুর', slots: noon },
            { label:'🌆 বিকেল/সন্ধ্যা', slots: evening }
        ];

        groups.forEach(group => {
            if (group.slots.length === 0) return;
            const groupWrap = document.createElement('div');
            groupWrap.style.cssText = 'width:100%;';
            const groupLabel = document.createElement('div');
            groupLabel.style.cssText = 'font-size:0.72rem;font-weight:600;color:var(--text-muted);margin-bottom:6px;margin-top:8px;text-transform:uppercase;letter-spacing:0.5px;';
            groupLabel.textContent = group.label;
            groupWrap.appendChild(groupLabel);

            const btnRow = document.createElement('div');
            btnRow.className = 'time-slots-grid';
            group.slots.forEach(slot => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'slot-btn';
                btn.dataset.time = slot + ':00';
                const h = parseInt(slot), m = slot.split(':')[1];
                btn.textContent = h > 12 ? `${h-12}:${m} PM` : (h === 12 ? `12:${m} PM` : `${h}:${m} AM`);
                btn.addEventListener('click', () => {
                    document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('active'));
                    btn.classList.add('active');
                    document.getElementById('selectedTime').value = btn.dataset.time;
                    document.getElementById('summaryTime').textContent = btn.textContent;
                    setStep(4);
                    updateSummary();
                });
                btnRow.appendChild(btn);
            });
            groupWrap.appendChild(btnRow);
            container.appendChild(groupWrap);
        });
    }, 200);
}

function generateSlots(sched) {
    const slots = [];
    let [sh, sm] = sched.start_time.split(':').map(Number);
    const [eh, em] = sched.end_time.split(':').map(Number);
    const endMins  = eh * 60 + em;
    while (sh * 60 + sm < endMins) {
        slots.push(`${String(sh).padStart(2,'0')}:${String(sm).padStart(2,'0')}`);
        sm += parseInt(sched.slot_duration);
        if (sm >= 60) { sh += Math.floor(sm / 60); sm = sm % 60; }
    }
    return slots;
}

/* ── Appointment type change ── */
document.querySelectorAll('input[name="appt_type"]').forEach(r => {
    r.addEventListener('change', () => {
        const t = r.value;
        const fee = t === 'online' ? onlineFee : chamberFee;
        document.getElementById('summaryType').textContent = t === 'online' ? 'Video Call' : 'সরাসরি';
        document.getElementById('summaryFee').textContent  = '৳' + fee.toLocaleString('en');
        updateSummary();
    });
});

/* ── Update summary & submit btn ── */
function updateSummary() {
    const date = document.getElementById('selectedDate').value;
    const time = document.getElementById('selectedTime').value;
    const summary = document.getElementById('bookingSummary');
    const btn     = document.getElementById('bookBtn');
    if (date && time) {
        summary.classList.remove('d-none');
        btn.disabled = false;
    } else {
        btn.disabled = true;
    }
}

/* ── Char counter ── */
const complaintEl = document.getElementById('complaintText');
const charCountEl = document.getElementById('charCount');
complaintEl.addEventListener('input', () => {
    charCountEl.textContent = complaintEl.value.length;
});
charCountEl.textContent = complaintEl.value.length;

/* ── Init: if date was already POST'd, show slots ── */
const preDate = document.getElementById('selectedDate').value;
if (preDate) {
    loadSlots(preDate);
    document.querySelectorAll('.date-chip').forEach(c => {
        if (c.dataset.date === preDate) c.classList.add('active');
    });
    setStep(3);
    updateSummary();
}

/* ── On page load: set active step ── */
setStep(1);
</script>
</body>
</html>