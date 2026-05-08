<?php
// ============================================================
//  MediConnect BD — Public Landing Page
//  File : public/index.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';

// Fetch some doctors for display
$featuredDoctors = [];
try {
    $featuredDoctors = db_rows(
        "SELECT d.id, u.name, u.avatar, d.speciality AS specialization, d.consultation_fee, d.experience_years, d.rating
         FROM doctors d JOIN users u ON d.user_id = u.id
         WHERE u.is_active = 1 AND d.is_verified = 1
         ORDER BY d.rating DESC LIMIT 6"
    );
} catch (Exception $e) { /* silently ignore if table doesn't exist yet */ }

// Stats
$totalDoctors = 0; $totalPatients = 0; $totalConsultations = 0;
try {
    $totalDoctors       = (int) db_value("SELECT COUNT(*) FROM doctors d JOIN users u ON d.user_id=u.id WHERE u.is_active=1");
    $totalPatients      = (int) db_value("SELECT COUNT(*) FROM users WHERE role='patient' AND is_active=1");
    $totalConsultations = (int) db_value("SELECT COUNT(*) FROM appointments WHERE status='completed'");
} catch (Exception $e) { /* silently ignore */ }
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= defined('APP_NAME') ? APP_NAME : 'MediConnect BD' ?> — ঘরে বসেই সেরা ডাক্তারের পরামর্শ</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- AOS Animations -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.css" rel="stylesheet">
    <!-- Swiper -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/Swiper/11.0.5/swiper-bundle.min.css" rel="stylesheet">

    <style>
        /* ============ CSS VARIABLES ============ */
        :root {
            --primary:       #0B6E4F;
            --primary-light: #128A63;
            --primary-dark:  #074D37;
            --accent:        #00C896;
            --accent2:       #1DE9B6;
            --success:       #1B8A4C;
            --warning:       #F59E0B;
            --danger:        #EF4444;
            --bg-soft:       #F0FAF6;
            --bg-white:      #FFFFFF;
            --text-dark:     #0A1F14;
            --text-mid:      #2D5040;
            --text-muted:    #5A8070;
            --radius-sm:     10px;
            --radius-md:     18px;
            --radius-lg:     28px;
            --shadow-sm:     0 2px 16px rgba(11,110,79,.07);
            --shadow-md:     0 8px 36px rgba(11,110,79,.13);
            --shadow-lg:     0 24px 64px rgba(11,110,79,.18);
            --transition:    .38s cubic-bezier(.4,0,.2,1);
        }

        /* ============ BASE ============ */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Hind Siliguri', 'Plus Jakarta Sans', sans-serif;
            color: var(--text-dark);
            background: var(--bg-white);
            overflow-x: hidden;
        }
        h1,h2,h3,h4,h5,h6 { font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif; }
        a { text-decoration: none; }

        /* ============ SCROLLBAR ============ */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #e8f5ef; }
        ::-webkit-scrollbar-thumb { background: var(--accent); border-radius: 3px; }

        /* ============ SELECTION ============ */
        ::selection { background: rgba(11,110,79,.18); color: var(--primary-dark); }

        /* ============ PAGE LOADER ============ */
        #page-loader {
            position: fixed; inset: 0; background: white; z-index: 99999;
            display: flex; align-items: center; justify-content: center;
            transition: opacity .5s ease, visibility .5s ease;
        }
        #page-loader.hidden { opacity: 0; visibility: hidden; }
        .loader-pulse {
            width: 52px; height: 52px; border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            animation: loader-pulse 1.2s ease-in-out infinite;
        }
        @keyframes loader-pulse {
            0%,100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.25); opacity: .7; }
        }

        /* ============ NAVBAR ============ */
        .mc-navbar {
            background: rgba(255,255,255,.95);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border-bottom: 1px solid rgba(11,110,79,.08);
            padding: 10px 0;
            transition: var(--transition);
            z-index: 1050;
        }
        .mc-navbar.scrolled {
            box-shadow: 0 4px 28px rgba(11,110,79,.12);
            padding: 6px 0;
            border-bottom-color: rgba(11,110,79,.12);
        }
        .mc-navbar .navbar-brand {
            display: flex; align-items: center; gap: 10px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-weight: 800; font-size: 1.25rem;
            color: var(--primary);
            letter-spacing: -.3px;
        }
        .mc-navbar .brand-icon {
            width: 42px; height: 42px; border-radius: 13px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 4px 14px rgba(11,110,79,.32);
            transition: var(--transition);
        }
        .mc-navbar .navbar-brand:hover .brand-icon {
            transform: rotate(-8deg) scale(1.06);
        }
        .mc-navbar .nav-link {
            color: var(--text-mid) !important;
            font-weight: 500; font-size: .92rem;
            padding: 8px 14px !important;
            border-radius: 50px;
            transition: var(--transition);
            position: relative;
        }
        .mc-navbar .nav-link::after {
            content: ''; position: absolute; bottom: 4px; left: 50%; right: 50%;
            height: 2px; background: var(--accent); border-radius: 2px;
            transition: var(--transition);
        }
        .mc-navbar .nav-link:hover::after { left: 14px; right: 14px; }
        .mc-navbar .nav-link:hover, .mc-navbar .nav-link.active {
            background: rgba(11,110,79,.07);
            color: var(--primary) !important;
        }
        .btn-nav-login {
            border: 2px solid var(--primary);
            color: var(--primary) !important;
            font-weight: 600; border-radius: 50px;
            padding: 7px 22px; font-size: .88rem;
            transition: var(--transition);
        }
        .btn-nav-login:hover { background: var(--primary); color: #fff !important; }
        .btn-nav-register {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: #fff !important; font-weight: 600;
            border-radius: 50px; padding: 8px 22px;
            font-size: .88rem; border: none;
            box-shadow: 0 4px 16px rgba(11,110,79,.35);
            transition: var(--transition);
        }
        .btn-nav-register:hover {
            background: linear-gradient(135deg, var(--primary-dark), var(--primary));
            box-shadow: 0 8px 22px rgba(11,110,79,.45);
            transform: translateY(-2px);
        }

        /* ============ HERO SLIDER ============ */
        .hero-section {
            position: relative; overflow: hidden;
            min-height: 100vh;
        }
        .hero-swiper { width: 100%; height: 100vh; }
        .hero-slide {
            position: relative; overflow: hidden;
            display: flex; align-items: center;
        }
        .hero-slide-1 {
            background: linear-gradient(145deg, #E8F8F1 0%, #C8EDD8 40%, #A3D9BC 100%);
        }
        .hero-slide-2 {
            background: linear-gradient(145deg, #EAF9F3 0%, #CCEEE0 40%, #A9DEC9 100%);
        }
        .hero-slide-3 {
            background: linear-gradient(145deg, #FFF8EC 0%, #FDEBD0 40%, #F8D5A3 100%);
        }

        /* Animated mesh grid background */
        .hero-slide::before {
            content: '';
            position: absolute; inset: 0;
            background-image:
                linear-gradient(rgba(11,110,79,.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(11,110,79,.04) 1px, transparent 1px);
            background-size: 50px 50px;
            pointer-events: none;
        }
        .hero-slide-3::before {
            background-image:
                linear-gradient(rgba(180,90,0,.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(180,90,0,.04) 1px, transparent 1px);
        }

        .hero-bg-blob {
            position: absolute; border-radius: 50%;
            filter: blur(90px); opacity: .35; pointer-events: none;
            animation: blob-drift 12s ease-in-out infinite;
        }
        .blob-1 { width: 560px; height: 560px; background: var(--primary); top: -200px; right: -80px; animation-delay: 0s; }
        .blob-2 { width: 380px; height: 380px; background: var(--accent); bottom: -100px; left: -80px; animation-delay: -4s; }
        @keyframes blob-drift {
            0%,100% { transform: translate(0,0) scale(1); }
            33% { transform: translate(20px,-20px) scale(1.05); }
            66% { transform: translate(-15px,15px) scale(.96); }
        }

        .hero-content { position: relative; z-index: 2; }
        .hero-badge {
            display: inline-flex; align-items: center; gap: 8px;
            background: rgba(255,255,255,.9);
            border: 1px solid rgba(11,110,79,.15);
            border-radius: 50px; padding: 6px 16px;
            font-size: .82rem; font-weight: 600;
            color: var(--primary); backdrop-filter: blur(12px);
            margin-bottom: 20px;
            box-shadow: 0 2px 12px rgba(11,110,79,.1);
            animation: badge-slide-in .7s ease both;
        }
        @keyframes badge-slide-in {
            from { opacity:0; transform: translateY(-16px); }
            to   { opacity:1; transform: translateY(0); }
        }
        .hero-badge .dot {
            width: 8px; height: 8px; border-radius: 50%;
            background: var(--accent); animation: pulse-dot 2s infinite;
        }
        @keyframes pulse-dot {
            0%,100% { transform: scale(1); opacity: 1; box-shadow: 0 0 0 0 rgba(0,200,150,.5); }
            50% { transform: scale(1.3); opacity: .8; box-shadow: 0 0 0 6px rgba(0,200,150,0); }
        }
        .hero-title {
            font-size: clamp(2.3rem, 5vw, 4rem);
            font-weight: 800; line-height: 1.18;
            color: var(--text-dark); margin-bottom: 16px;
            letter-spacing: -1px;
        }
        .hero-title .highlight {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            position: relative;
        }
        .hero-subtitle {
            font-size: 1.05rem; color: var(--text-mid);
            line-height: 1.85; max-width: 520px; margin-bottom: 32px;
        }
        .hero-search-box {
            background: white;
            border-radius: var(--radius-lg);
            box-shadow: 0 12px 40px rgba(11,110,79,.16), 0 2px 8px rgba(0,0,0,.06);
            padding: 8px 8px 8px 20px;
            display: flex; align-items: center; gap: 10px;
            max-width: 520px; margin-bottom: 28px;
            border: 2px solid transparent;
            transition: var(--transition);
        }
        .hero-search-box:focus-within {
            border-color: var(--accent);
            box-shadow: 0 12px 40px rgba(11,110,79,.2), 0 0 0 4px rgba(0,200,150,.1);
        }
        .hero-search-box input {
            flex: 1; border: none; outline: none;
            font-size: .95rem; color: var(--text-dark);
            background: transparent; font-family: 'Hind Siliguri', sans-serif;
        }
        .hero-search-box input::placeholder { color: var(--text-muted); }
        .btn-search {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white; border: none; border-radius: 16px;
            width: 48px; height: 48px; display: flex;
            align-items: center; justify-content: center;
            transition: var(--transition); flex-shrink: 0;
        }
        .btn-search:hover { transform: scale(1.08) rotate(10deg); box-shadow: 0 6px 18px rgba(11,110,79,.4); }
        .hero-cta-group { display: flex; gap: 12px; flex-wrap: wrap; }
        .btn-cta-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white; font-weight: 700; border-radius: 16px;
            padding: 14px 30px; font-size: .95rem; border: none;
            box-shadow: 0 8px 24px rgba(11,110,79,.35);
            transition: var(--transition); display: flex; align-items: center; gap: 8px;
            position: relative; overflow: hidden;
        }
        .btn-cta-primary::before {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,.15), transparent);
            opacity: 0; transition: opacity .3s;
        }
        .btn-cta-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 36px rgba(11,110,79,.45);
            color: white;
        }
        .btn-cta-primary:hover::before { opacity: 1; }
        .btn-cta-outline {
            border: 2.5px solid var(--primary); color: var(--primary);
            font-weight: 700; border-radius: 16px;
            padding: 12px 28px; font-size: .95rem;
            background: rgba(255,255,255,.8); transition: var(--transition);
            display: flex; align-items: center; gap: 8px;
            backdrop-filter: blur(8px);
        }
        .btn-cta-outline:hover {
            background: var(--primary); color: white;
            transform: translateY(-3px);
            box-shadow: 0 8px 24px rgba(11,110,79,.3);
        }

        /* Hero visual / illustration side */
        .hero-visual-wrap {
            position: relative; display: flex;
            align-items: center; justify-content: center;
            height: 480px;
        }
        .hero-doctor-card {
            background: white; border-radius: var(--radius-lg);
            box-shadow: var(--shadow-lg); padding: 24px;
            position: absolute; z-index: 3;
            animation: float-card 4.5s ease-in-out infinite;
        }
        @keyframes float-card {
            0%,100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-14px) rotate(.5deg); }
        }
        .hero-stat-badge {
            background: white; border-radius: var(--radius-md);
            box-shadow: var(--shadow-md); padding: 12px 20px;
            position: absolute; z-index: 4;
            display: flex; align-items: center; gap: 10px;
            border: 1px solid rgba(11,110,79,.08);
        }
        .hero-stat-badge.badge-top { top: 40px; right: 0; animation: float-badge 5s ease-in-out infinite; }
        .hero-stat-badge.badge-bottom { bottom: 60px; left: 0; animation: float-badge 5s 1.5s ease-in-out infinite; }
        @keyframes float-badge {
            0%,100% { transform: translateY(0) rotate(-2deg); }
            50% { transform: translateY(-12px) rotate(2deg); }
        }
        .hero-circle-bg {
            width: 400px; height: 400px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(11,110,79,.08), rgba(0,200,150,.1));
            position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%);
        }
        .hero-circle-ring {
            width: 460px; height: 460px; border-radius: 50%;
            border: 2px dashed rgba(11,110,79,.12);
            position: absolute; top: 50%; left: 50%;
            transform: translate(-50%,-50%);
            animation: spin-slow 22s linear infinite;
        }
        .hero-circle-ring-2 {
            width: 520px; height: 520px; border-radius: 50%;
            border: 1px solid rgba(0,200,150,.08);
            position: absolute; top: 50%; left: 50%;
            transform: translate(-50%,-50%);
            animation: spin-slow 35s linear infinite reverse;
        }
        @keyframes spin-slow { from { transform: translate(-50%,-50%) rotate(0); } to { transform: translate(-50%,-50%) rotate(360deg); } }

        /* Doctor illustration SVG image wrapper */
        .doctor-img-wrap {
            width: 280px; height: 320px; border-radius: var(--radius-lg);
            overflow: hidden; position: relative; z-index: 3;
            box-shadow: var(--shadow-lg);
            border: 3px solid rgba(255,255,255,.8);
        }
        .doctor-img-wrap svg { width: 100%; height: 100%; }

        /* Swiper pagination */
        .swiper-pagination-bullet { background: var(--primary) !important; opacity: .3; }
        .swiper-pagination-bullet-active { opacity: 1 !important; width: 28px !important; border-radius: 4px !important; transition: width .3s ease; }
        .swiper-button-next, .swiper-button-prev {
            color: var(--primary) !important;
            background: rgba(255,255,255,.9); border-radius: 50%;
            width: 48px !important; height: 48px !important;
            box-shadow: var(--shadow-sm);
            backdrop-filter: blur(8px);
            transition: var(--transition);
        }
        .swiper-button-next:hover, .swiper-button-prev:hover {
            background: var(--primary) !important; color: white !important;
            transform: scale(1.08);
        }
        .swiper-button-next::after, .swiper-button-prev::after { font-size: .85rem !important; font-weight: 900; }

        /* ============ STATS BAR ============ */
        .stats-bar {
            background: linear-gradient(135deg, var(--primary-dark), var(--primary) 50%, var(--primary-light));
            padding: 36px 0;
            position: relative; overflow: hidden;
        }
        .stats-bar::before {
            content: ''; position: absolute; inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='40' height='40' viewBox='0 0 40 40' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Ccircle cx='20' cy='20' r='2'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            pointer-events: none;
        }
        .stat-item { text-align: center; padding: 10px 0; position: relative; }
        .stat-number {
            font-size: 2.8rem; font-weight: 800;
            color: white; font-family: 'Plus Jakarta Sans', sans-serif;
            line-height: 1; letter-spacing: -1px;
        }
        .stat-label { color: rgba(255,255,255,.75); font-size: .88rem; margin-top: 6px; }
        .stat-divider {
            width: 1px; background: rgba(255,255,255,.2);
            height: 60px; align-self: center;
        }
            height: 60px; align-self: center;
        }

        /* ============ SECTION STYLES ============ */
        .section-pad { padding: 96px 0; }
        .section-pad-sm { padding: 64px 0; }
        .section-tag {
            display: inline-flex; align-items: center; gap: 8px;
            background: rgba(11,110,79,.08);
            border: 1px solid rgba(11,110,79,.12);
            border-radius: 50px; padding: 6px 16px;
            font-size: .8rem; font-weight: 700;
            color: var(--primary); margin-bottom: 14px;
            letter-spacing: .3px; text-transform: uppercase;
        }
        .section-title {
            font-size: clamp(1.9rem, 3.5vw, 2.8rem);
            font-weight: 800; color: var(--text-dark); line-height: 1.22;
            margin-bottom: 14px; letter-spacing: -.5px;
        }
        .section-sub {
            color: var(--text-mid); font-size: 1.02rem;
            line-height: 1.8; max-width: 560px;
        }
        .section-sub.center { margin: 0 auto; text-align: center; }

        /* ============ SPECIALTIES ============ */
        .specialties-section {
            background: var(--bg-soft);
            position: relative;
        }
        .specialties-section::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--accent), var(--primary));
        }
        .spec-card {
            background: white; border-radius: var(--radius-md);
            padding: 30px 20px; text-align: center;
            border: 2px solid transparent;
            box-shadow: 0 2px 16px rgba(11,110,79,.07);
            transition: var(--transition); cursor: pointer;
            height: 100%; position: relative; overflow: hidden;
        }
        .spec-card::before {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(135deg, rgba(11,110,79,.03), transparent);
            opacity: 0; transition: opacity .3s;
        }
        .spec-card:hover {
            border-color: var(--primary);
            transform: translateY(-8px);
            box-shadow: var(--shadow-md);
        }
        .spec-card:hover::before { opacity: 1; }
        .spec-icon {
            width: 68px; height: 68px; border-radius: var(--radius-md);
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 16px; font-size: 1.7rem;
            transition: var(--transition);
        }
        .spec-card:hover .spec-icon { transform: scale(1.12) rotate(-6deg); }
        .spec-name { font-weight: 700; color: var(--text-dark); font-size: .95rem; margin-bottom: 5px; }
        .spec-count { font-size: .78rem; color: var(--text-muted); font-weight: 500; }

        /* ============ HOW IT WORKS ============ */
        .how-section { background: white; }
        .step-card {
            background: var(--bg-soft);
            border-radius: var(--radius-lg);
            padding: 38px 28px;
            position: relative;
            height: 100%;
            border: 2px solid transparent;
            transition: var(--transition);
            overflow: hidden;
        }
        .step-card::after {
            content: attr(data-step);
            position: absolute; bottom: -10px; right: 10px;
            font-size: 6rem; font-weight: 900;
            color: rgba(11,110,79,.05); line-height: 1;
            font-family: 'Plus Jakarta Sans', sans-serif;
            pointer-events: none;
        }
        .step-card:hover { border-color: var(--primary); background: white; box-shadow: var(--shadow-md); }
        .step-number {
            width: 54px; height: 54px; border-radius: 16px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: white; font-weight: 800; font-size: 1.1rem;
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(11,110,79,.3);
            transition: var(--transition);
        }
        .step-card:hover .step-number { transform: rotate(-8deg) scale(1.1); }
        .step-icon { font-size: 2rem; margin-bottom: 16px; color: var(--primary); }
        .step-connector {
            position: absolute; top: 54px; right: -18px;
            width: 36px; height: 2px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            z-index: 1;
        }
        .step-connector::after {
            content: ''; position: absolute; right: -4px; top: -4px;
            width: 10px; height: 10px; border-radius: 50%;
            background: var(--accent);
        }
        @media (max-width: 768px) { .step-connector { display: none; } }

        /* ============ DOCTORS ============ */
        .doctors-section { background: var(--bg-soft); }
        .doctor-card {
            background: white; border-radius: var(--radius-lg);
            overflow: hidden; box-shadow: var(--shadow-sm);
            transition: var(--transition); height: 100%;
            border: 2px solid transparent;
        }
        .doctor-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-lg);
            border-color: rgba(11,110,79,.15);
        }
        .doctor-card-img {
            height: 210px; overflow: hidden; position: relative;
            background: linear-gradient(135deg, var(--bg-soft), #C8EDD8);
            display: flex; align-items: center; justify-content: center;
        }
        .doctor-card-img::after {
            content: ''; position: absolute; bottom: 0; left: 0; right: 0;
            height: 40px;
            background: linear-gradient(to top, white, transparent);
        }
        .doctor-card-img img {
            width: 100%; height: 100%; object-fit: cover;
            transition: transform .5s ease;
        }
        .doctor-card:hover .doctor-card-img img { transform: scale(1.07); }
        .doctor-avatar-fallback {
            width: 96px; height: 96px; border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            display: flex; align-items: center; justify-content: center;
            font-size: 2.2rem; color: white; font-weight: 700;
            box-shadow: 0 8px 24px rgba(11,110,79,.3);
        }
        .doctor-card-body { padding: 20px; }
        .doctor-name { font-weight: 800; color: var(--text-dark); font-size: 1rem; margin-bottom: 4px; }
        .doctor-spec {
            font-size: .82rem; color: var(--primary); font-weight: 700;
            background: rgba(11,110,79,.08); border-radius: 50px;
            padding: 3px 12px; display: inline-block; margin-bottom: 12px;
            border: 1px solid rgba(11,110,79,.1);
        }
        .doctor-meta { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .doctor-meta-item { font-size: .8rem; color: var(--text-muted); display: flex; align-items: center; gap: 4px; }
        .doctor-fee {
            font-size: 1.08rem; font-weight: 800; color: var(--success);
            margin-bottom: 14px;
        }
        .star-rating { color: #F59E0B; font-size: .8rem; }
        .btn-book-now {
            width: 100%; background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white; border: none; border-radius: var(--radius-sm);
            padding: 11px; font-weight: 700; font-size: .88rem;
            transition: var(--transition); position: relative; overflow: hidden;
        }
        .btn-book-now::before {
            content: ''; position: absolute; top: 0; left: -100%;
            width: 100%; height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.2), transparent);
            transition: left .4s ease;
        }
        .btn-book-now:hover::before { left: 100%; }
        .btn-book-now:hover { box-shadow: 0 6px 18px rgba(11,110,79,.35); transform: translateY(-1px); color: white; }

        /* ============ TESTIMONIALS ============ */
        .testimonials-section { background: white; }
        .testimonial-swiper { padding: 20px 0 60px; }
        .testi-card {
            background: var(--bg-soft); border-radius: var(--radius-lg);
            padding: 34px 28px; height: 100%;
            border: 2px solid transparent;
            transition: var(--transition);
            position: relative; overflow: hidden;
        }
        .testi-card::before {
            content: ''; position: absolute; top: 0; left: 0;
            width: 4px; height: 0;
            background: linear-gradient(to bottom, var(--primary), var(--accent));
            border-radius: 0 0 4px 4px;
            transition: height .4s ease;
        }
        .testi-card:hover::before { height: 100%; }
        .testi-card:hover { border-color: rgba(11,110,79,.18); background: white; box-shadow: var(--shadow-md); }
        .testi-quote {
            font-size: 3rem; color: var(--primary); line-height: 1;
            opacity: .2; font-family: serif; margin-bottom: 10px;
        }
        .testi-text { font-size: .95rem; color: var(--text-mid); line-height: 1.78; margin-bottom: 20px; }
        .testi-author { display: flex; align-items: center; gap: 12px; }
        .testi-avatar {
            width: 50px; height: 50px; border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: 700; font-size: 1.1rem;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(11,110,79,.25);
        }
        .testi-name { font-weight: 800; font-size: .9rem; color: var(--text-dark); }
        .testi-role { font-size: .78rem; color: var(--text-muted); }

        /* ============ CTA SECTION ============ */
        .cta-section {
            background: linear-gradient(145deg, var(--primary-dark) 0%, var(--primary) 50%, var(--primary-light) 100%);
            position: relative; overflow: hidden;
        }
        .cta-section::before {
            content: ''; position: absolute; inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .cta-section::after {
            content: ''; position: absolute;
            width: 500px; height: 500px; border-radius: 50%;
            background: rgba(255,255,255,.04);
            top: -250px; right: -100px;
            pointer-events: none;
        }
        .cta-title { color: white; font-size: clamp(1.9rem, 3.5vw, 3rem); font-weight: 800; margin-bottom: 14px; letter-spacing: -.5px; }
        .cta-sub { color: rgba(255,255,255,.8); font-size: 1.05rem; margin-bottom: 36px; }
        .btn-cta-white {
            background: white; color: var(--primary); font-weight: 700;
            border-radius: 16px; padding: 14px 32px; font-size: 1rem;
            border: none; transition: var(--transition);
            box-shadow: 0 8px 24px rgba(0,0,0,.2);
        }
        .btn-cta-white:hover { transform: translateY(-3px); box-shadow: 0 14px 36px rgba(0,0,0,.28); color: var(--primary); }

        /* ============ FOOTER ============ */
        .mc-footer {
            background: linear-gradient(160deg, #051209 0%, #0A1F14 60%, #0D2A1A 100%);
            color: rgba(255,255,255,.7);
            padding-top: 76px;
            position: relative;
        }
        .mc-footer::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary), var(--accent), var(--primary));
        }
        .footer-brand { font-weight: 800; font-size: 1.3rem; color: white; margin-bottom: 14px; letter-spacing: -.3px; }
        .footer-desc { font-size: .9rem; line-height: 1.8; margin-bottom: 22px; color: rgba(255,255,255,.55); }
        .footer-social-btn {
            width: 40px; height: 40px; border-radius: 12px;
            background: rgba(255,255,255,.07); color: rgba(255,255,255,.55);
            display: inline-flex; align-items: center; justify-content: center;
            font-size: .88rem; transition: var(--transition); margin-right: 8px;
            border: 1px solid rgba(255,255,255,.05);
        }
        .footer-social-btn:hover { background: var(--primary); color: white; transform: translateY(-3px); box-shadow: 0 6px 16px rgba(11,110,79,.4); }
        .footer-heading { color: white; font-weight: 700; font-size: .95rem; margin-bottom: 18px; letter-spacing: .5px; text-transform: uppercase; }
        .footer-link {
            display: block; color: rgba(255,255,255,.5); font-size: .87rem;
            margin-bottom: 10px; transition: var(--transition);
        }
        .footer-link:hover { color: var(--accent); padding-left: 6px; }
        .footer-contact-item {
            display: flex; gap: 10px; align-items: flex-start;
            margin-bottom: 12px; font-size: .87rem;
            color: rgba(255,255,255,.5);
        }
        .footer-contact-item i { color: var(--accent); margin-top: 3px; flex-shrink: 0; }
        .footer-bottom {
            border-top: 1px solid rgba(255,255,255,.07);
            padding: 22px 0; margin-top: 50px;
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 12px;
        }
        .footer-bottom-text { font-size: .82rem; color: rgba(255,255,255,.35); }
        .footer-bottom-links a { color: rgba(255,255,255,.35); font-size: .82rem; margin-left: 20px; transition: var(--transition); }
        .footer-bottom-links a:hover { color: var(--accent); }

        /* ============ BACK TO TOP ============ */
        #backToTop {
            position: fixed; bottom: 28px; right: 28px;
            width: 50px; height: 50px; border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: white; border: none; box-shadow: var(--shadow-md);
            display: flex; align-items: center; justify-content: center;
            font-size: .9rem; opacity: 0; pointer-events: none;
            transition: var(--transition); z-index: 9999;
        }
        #backToTop.visible { opacity: 1; pointer-events: all; }
        #backToTop:hover { transform: translateY(-4px) scale(1.08); }

        /* ============ SPECIALTY TAG FILTER ============ */
        .filter-pills { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 30px; }
        .filter-pill {
            border: 1.5px solid rgba(11,110,79,.18); background: white;
            color: var(--text-mid); border-radius: 50px;
            padding: 7px 18px; font-size: .85rem; font-weight: 500;
            cursor: pointer; transition: var(--transition);
        }
        .filter-pill:hover, .filter-pill.active {
            background: var(--primary); color: white;
            border-color: var(--primary);
            box-shadow: 0 4px 14px rgba(11,110,79,.28);
        }

        /* ============ RESPONSIVE ============ */
        @media (max-width: 991px) {
            .hero-swiper { height: auto; min-height: 100vh; }
            .hero-slide { padding: 100px 0 60px; }
            .hero-visual-wrap { height: 320px; margin-top: 40px; }
            .hero-circle-bg { width: 280px; height: 280px; }
            .hero-circle-ring { width: 320px; height: 320px; }
            .hero-doctor-card { transform: none !important; position: relative; top: auto; left: auto; }
        }
        @media (max-width: 575px) {
            .hero-title { font-size: 2rem; letter-spacing: -.3px; }
            .hero-visual-wrap { height: 240px; }
            .section-pad { padding: 64px 0; }
            .stat-number { font-size: 2rem; }
        }

        /* ============ ANIMATE ON LOAD ============ */
        .fade-up { opacity: 0; transform: translateY(32px); transition: opacity .7s ease, transform .7s ease; }
        .fade-up.visible { opacity: 1; transform: translateY(0); }

        /* ============ DOCTOR CARD SWIPER ============ */
        .doctors-swiper { padding: 10px 0 56px; }
        .doctors-swiper .swiper-slide { height: auto; }

        /* ============ RIPPLE EFFECT ============ */
        .btn-ripple {
            position: relative; overflow: hidden;
        }
        .btn-ripple::after {
            content: ''; position: absolute; border-radius: 50%;
            background: rgba(255,255,255,.3);
            width: 0; height: 0;
            top: 50%; left: 50%; transform: translate(-50%, -50%);
            transition: width .5s ease, height .5s ease, opacity .5s ease;
            opacity: 0;
        }
        .btn-ripple:active::after { width: 200px; height: 200px; opacity: 0; }

        /* ============ FLOATING PARTICLES ============ */
        .hero-particles { position: absolute; inset: 0; pointer-events: none; z-index: 1; overflow: hidden; }
        .particle {
            position: absolute; border-radius: 50%;
            background: radial-gradient(circle, var(--accent), transparent);
            opacity: .15; animation: particle-float linear infinite;
        }
        @keyframes particle-float {
            from { transform: translateY(100vh) rotate(0deg); opacity: 0; }
            10% { opacity: .15; }
            90% { opacity: .15; }
            to { transform: translateY(-100px) rotate(720deg); opacity: 0; }
        }
    </style>
</head>
<body>

<!-- ====== PAGE LOADER ====== -->
<div id="page-loader">
    <div class="loader-pulse"></div>
</div>

<!-- ====== NAVBAR ====== -->
<nav class="mc-navbar navbar navbar-expand-lg sticky-top" id="mainNav">
    <div class="container">
        <a class="navbar-brand" href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/index.php">
            <div class="brand-icon">
                <i class="fa-solid fa-stethoscope" style="color:white; font-size:.9rem;"></i>
            </div>
            <?= defined('APP_NAME') ? APP_NAME : 'MediConnect BD' ?>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavCollapse">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavCollapse">
            <ul class="navbar-nav mx-auto gap-1">
                <li class="nav-item">
                    <a class="nav-link active" href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php">
                        <i class="fa-solid fa-user-doctor me-1"></i> ডাক্তার খুঁজুন
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php#specialities">
                        <i class="fa-solid fa-list-ul me-1"></i> বিভাগসমূহ
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="#how-it-works">
                        <i class="fa-solid fa-circle-info me-1"></i> কিভাবে কাজ করে
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="#about">
                        <i class="fa-solid fa-heart-pulse me-1"></i> আমাদের সম্পর্কে
                    </a>
                </li>
            </ul>
            <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                <?php if (defined('APP_URL') && function_exists('is_logged_in') && is_logged_in()): ?>
                    <a href="<?= APP_URL ?>/app/views/<?= $_SESSION['user_role'] ?>/dashboard.php" class="btn-nav-register btn">
                        <i class="fa-solid fa-gauge me-1"></i> Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/login.php" class="btn-nav-login btn">Login</a>
                    <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/register.php" class="btn-nav-register btn">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>


<!-- ====== HERO SLIDER ====== -->
<section class="hero-section">
    <div class="swiper hero-swiper" id="heroSwiper">
        <div class="swiper-wrapper">

            <!-- Slide 1 -->
            <div class="swiper-slide hero-slide hero-slide-1">
                <div class="hero-particles" id="heroParticles"></div>
                <div class="hero-bg-blob blob-1"></div>
                <div class="hero-bg-blob blob-2"></div>
                <div class="container">
                    <div class="row align-items-center g-5">
                        <div class="col-lg-6 hero-content" data-swiper-parallax="-200">
                            <div class="hero-badge">
                                <span class="dot"></span>
                                🇧🇩 বাংলাদেশের #১ Telemedicine Platform
                            </div>
                            <h1 class="hero-title">
                                ঘরে বসেই পান<br>
                                <span class="highlight">সেরা ডাক্তারের পরামর্শ</span>
                            </h1>
                            <p class="hero-subtitle">
                                Video call-এ doctor দেখুন, prescription পান, bKash/card-এ payment করুন।
                                সহজে, দ্রুত, নিরাপদে।
                            </p>
                            <div class="hero-search-box">
                                <i class="fa-solid fa-search" style="color:var(--text-muted)"></i>
                                <input type="text" id="heroSearch" placeholder="ডাক্তার বা বিভাগ খুঁজুন..." autocomplete="off">
                                <button class="btn-search" onclick="doSearch()">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                </button>
                            </div>
                            <div class="hero-cta-group">
                                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/register.php" class="btn-cta-primary">
                                    <i class="fa-solid fa-calendar-check"></i> Appointment নিন
                                </a>
                                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="btn-cta-outline">
                                    <i class="fa-solid fa-user-doctor"></i> ডাক্তার দেখুন
                                </a>
                            </div>
                        </div>
                        <div class="col-lg-6 d-none d-lg-flex justify-content-center">
                            <div class="hero-visual-wrap">
                                <div class="hero-circle-bg"></div>
                                <div class="hero-circle-ring"></div>
                                <div class="hero-circle-ring-2"></div>
                                <!-- SVG Doctor Illustration -->
                                <div class="doctor-img-wrap">
                                    <svg viewBox="0 0 280 320" xmlns="http://www.w3.org/2000/svg" style="background:linear-gradient(160deg,#E8F8F1,#A3D9BC)">
                                        <!-- Doctor Body -->
                                        <circle cx="140" cy="90" r="52" fill="#FDDBC7"/>
                                        <rect x="80" y="135" width="120" height="130" rx="20" fill="#0B6E4F"/>
                                        <rect x="95" y="135" width="90" height="100" rx="10" fill="white" opacity=".12"/>
                                        <!-- Stethoscope -->
                                        <path d="M110 165 Q95 185 105 200 Q115 215 130 210" stroke="white" stroke-width="3" fill="none" stroke-linecap="round"/>
                                        <circle cx="130" cy="212" r="8" fill="white" opacity=".8"/>
                                        <!-- Lab Coat Details -->
                                        <rect x="118" y="148" width="12" height="20" rx="3" fill="white" opacity=".5"/>
                                        <rect x="152" y="148" width="12" height="20" rx="3" fill="white" opacity=".5"/>
                                        <!-- Face -->
                                        <circle cx="125" cy="85" r="6" fill="#333"/>
                                        <circle cx="155" cy="85" r="6" fill="#333"/>
                                        <path d="M128 105 Q140 115 152 105" stroke="#333" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                                        <!-- Hair -->
                                        <path d="M88 82 Q95 55 140 52 Q185 55 192 82 Q188 60 140 56 Q92 60 88 82Z" fill="#4A2C0A"/>
                                        <!-- Arms -->
                                        <rect x="50" y="135" width="35" height="80" rx="15" fill="#0B6E4F"/>
                                        <rect x="195" y="135" width="35" height="80" rx="15" fill="#0B6E4F"/>
                                        <circle cx="67" cy="218" r="15" fill="#FDDBC7"/>
                                        <circle cx="213" cy="218" r="15" fill="#FDDBC7"/>
                                        <!-- Clipboard in hand -->
                                        <rect x="195" y="175" width="28" height="36" rx="4" fill="#F5F5F5" transform="rotate(-10,209,193)"/>
                                        <line x1="200" y1="185" x2="220" y2="183" stroke="#ccc" stroke-width="1.5"/>
                                        <line x1="200" y1="191" x2="220" y2="189" stroke="#ccc" stroke-width="1.5"/>
                                        <line x1="200" y1="197" x2="215" y2="195" stroke="#ccc" stroke-width="1.5"/>
                                        <!-- Cross on coat -->
                                        <rect x="135" y="170" width="10" height="3" rx="1" fill="#00C896"/>
                                        <rect x="139" y="166" width="3" height="10" rx="1" fill="#00C896"/>
                                        <!-- Glasses -->
                                        <circle cx="125" cy="84" r="11" fill="none" stroke="#555" stroke-width="2"/>
                                        <circle cx="155" cy="84" r="11" fill="none" stroke="#555" stroke-width="2"/>
                                        <line x1="136" y1="84" x2="144" y2="84" stroke="#555" stroke-width="2"/>
                                        <!-- Background dots decoration -->
                                        <circle cx="30" cy="30" r="4" fill="rgba(11,110,79,.15)"/>
                                        <circle cx="250" cy="50" r="6" fill="rgba(0,200,150,.15)"/>
                                        <circle cx="20" cy="200" r="5" fill="rgba(11,110,79,.1)"/>
                                        <circle cx="260" cy="250" r="4" fill="rgba(0,200,150,.1)"/>
                                    </svg>
                                </div>
                                <!-- Floating badge: Online Now -->
                                <div class="hero-stat-badge badge-top">
                                    <div style="width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,#2E7D32,#43A047);display:flex;align-items:center;justify-content:center;">
                                        <i class="fa-solid fa-circle-check" style="color:white;font-size:.85rem;"></i>
                                    </div>
                                    <div>
                                        <div style="font-weight:700;font-size:.82rem;color:var(--text-dark);">Online Doctor</div>
                                        <div style="font-size:.72rem;color:var(--text-muted);">এখনই কথা বলুন</div>
                                    </div>
                                </div>
                                <!-- Floating badge: Consultation -->
                                <div class="hero-stat-badge badge-bottom">
                                    <div style="width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--primary),var(--accent));display:flex;align-items:center;justify-content:center;">
                                        <i class="fa-solid fa-video" style="color:white;font-size:.85rem;"></i>
                                    </div>
                                    <div>
                                        <div style="font-weight:700;font-size:.82rem;color:var(--text-dark);">Video Consultation</div>
                                        <div style="font-size:.72rem;color:var(--text-muted);">৳৩০০ থেকে শুরু</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slide 2 -->
            <div class="swiper-slide hero-slide hero-slide-2">
                <div class="container">
                    <div class="row align-items-center g-5">
                        <div class="col-lg-6 hero-content">
                            <div class="hero-badge" style="background:rgba(255,255,255,.9);border-color:rgba(11,110,79,.15);color:var(--primary);">
                                <span class="dot"></span>
                                ✅ ১০০% Verified Doctors
                            </div>
                            <h1 class="hero-title">
                                বিশ্বস্ত ডাক্তার,<br>
                                <span style="background:linear-gradient(135deg,#2E7D32,#26C6DA);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;">
                                    নিরাপদ স্বাস্থ্যসেবা
                                </span>
                            </h1>
                            <p class="hero-subtitle">
                                সকল ডাক্তার BMDC certified এবং অভিজ্ঞ। আপনার স্বাস্থ্য আমাদের কাছে সবচেয়ে গুরুত্বপূর্ণ।
                            </p>
                            <div class="hero-cta-group">
                                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="btn-cta-primary">
                                    <i class="fa-solid fa-user-doctor"></i> ডাক্তার দেখুন
                                </a>
                                <a href="#how-it-works" class="btn-cta-outline">
                                    <i class="fa-solid fa-play-circle"></i> কিভাবে কাজ করে
                                </a>
                            </div>
                        </div>
                        <div class="col-lg-6 d-none d-lg-flex justify-content-center">
                            <div class="hero-visual-wrap">
                                <div class="hero-circle-bg" style="background:linear-gradient(135deg,rgba(11,110,79,.1),rgba(0,200,150,.1));"></div>
                                <div class="hero-circle-ring"></div>
                                <div class="hero-circle-ring-2"></div>
                                <!-- Features visual -->
                                <div style="position:relative;z-index:3;display:grid;grid-template-columns:1fr 1fr;gap:14px;width:320px;">
                                    <?php
                                    $features = [
                                        ['icon'=>'fa-shield-halved','color'=>'#1565C0','bg'=>'#EBF5FB','title'=>'BMDC Certified','sub'=>'সকল ডাক্তার verified'],
                                        ['icon'=>'fa-clock','color'=>'#2E7D32','bg'=>'#E8F5E9','title'=>'২৪/৭ সেবা','sub'=>'যেকোনো সময়ে'],
                                        ['icon'=>'fa-file-medical','color'=>'#E65100','bg'=>'#FFF3E0','title'=>'Digital Rx','sub'=>'তাৎক্ষণিক prescription'],
                                        ['icon'=>'fa-lock','color'=>'#7B1FA2','bg'=>'#F3E5F5','title'=>'Privacy','sub'=>'সম্পূর্ণ গোপনীয়'],
                                    ];
                                    foreach($features as $f): ?>
                                    <div style="background:white;border-radius:16px;padding:20px;box-shadow:0 8px 24px rgba(0,0,0,.08);">
                                        <div style="width:44px;height:44px;border-radius:12px;background:<?=$f['bg']?>;display:flex;align-items:center;justify-content:center;margin-bottom:10px;">
                                            <i class="fa-solid <?=$f['icon']?>" style="color:<?=$f['color']?>;font-size:1.1rem;"></i>
                                        </div>
                                        <div style="font-weight:700;font-size:.88rem;color:#0D1B2A;margin-bottom:3px;"><?=$f['title']?></div>
                                        <div style="font-size:.75rem;color:#627D98;"><?=$f['sub']?></div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slide 3 -->
            <div class="swiper-slide hero-slide hero-slide-3">
                <div class="container">
                    <div class="row align-items-center g-5">
                        <div class="col-lg-6 hero-content">
                            <div class="hero-badge" style="background:rgba(245,127,23,.1);border-color:rgba(245,127,23,.2);color:#E65100;">
                                <span class="dot" style="background:#F57F17;"></span>
                                💳 bKash / Nagad / Card Payment
                            </div>
                            <h1 class="hero-title">
                                সহজ payment,<br>
                                <span style="background:linear-gradient(135deg,#E65100,#F57F17);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;">
                                    ঝামেলামুক্ত সেবা
                                </span>
                            </h1>
                            <p class="hero-subtitle">
                                bKash, Nagad, Rocket বা card দিয়ে সহজেই payment করুন।
                                কোনো লম্বা লাইন নেই, কোনো ঝামেলা নেই।
                            </p>
                            <div class="hero-cta-group">
                                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/register.php" class="btn-cta-primary" style="background:linear-gradient(135deg,#E65100,#F57F17);">
                                    <i class="fa-solid fa-mobile-alt"></i> এখনই শুরু করুন
                                </a>
                            </div>
                            <!-- Payment logos -->
                            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:24px;align-items:center;">
                                <span style="font-size:.8rem;color:var(--text-muted);margin-right:4px;">Accepted:</span>
                                <?php foreach(['bKash','Nagad','Rocket','Card'] as $pay): ?>
                                <span style="background:white;border:1.5px solid #eee;border-radius:8px;padding:5px 12px;font-size:.78rem;font-weight:700;color:var(--text-dark);box-shadow:0 2px 6px rgba(0,0,0,.05);"><?=$pay?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-lg-6 d-none d-lg-flex justify-content-center">
                            <div class="hero-visual-wrap">
                                <!-- Phone mockup -->
                                <div style="position:relative;z-index:3;width:220px;">
                                    <svg viewBox="0 0 220 440" xmlns="http://www.w3.org/2000/svg">
                                        <rect x="10" y="0" width="200" height="440" rx="36" fill="#1A1A2E"/>
                                        <rect x="20" y="10" width="180" height="420" rx="28" fill="#0D1B2A"/>
                                        <rect x="25" y="15" width="170" height="410" rx="24" fill="white"/>
                                        <!-- Screen content -->
                                        <rect x="25" y="15" width="170" height="60" rx="24" fill="linear-gradient"/>
                                        <defs><linearGradient id="g1" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#1565C0"/><stop offset="1" stop-color="#00BCD4"/></linearGradient></defs>
                                        <rect x="25" y="15" width="170" height="70" fill="url(#g1)" rx="24"/>
                                        <text x="110" y="52" text-anchor="middle" fill="white" font-size="11" font-weight="700" font-family="sans-serif">MediConnect BD</text>
                                        <text x="110" y="70" text-anchor="middle" fill="rgba(255,255,255,.7)" font-size="8" font-family="sans-serif">Payment Successful</text>
                                        <!-- Check mark -->
                                        <circle cx="110" cy="130" r="32" fill="#E8F5E9"/>
                                        <path d="M95 130 L106 141 L126 118" stroke="#2E7D32" stroke-width="4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                                        <!-- Amount -->
                                        <text x="110" y="188" text-anchor="middle" fill="#0D1B2A" font-size="22" font-weight="800" font-family="sans-serif">৳500</text>
                                        <text x="110" y="205" text-anchor="middle" fill="#627D98" font-size="9" font-family="sans-serif">Dr. Ahmed - Consultation Fee</text>
                                        <!-- Divider -->
                                        <line x1="45" y1="225" x2="175" y2="225" stroke="#F0F0F0" stroke-width="1"/>
                                        <!-- Details -->
                                        <text x="45" y="245" fill="#627D98" font-size="8" font-family="sans-serif">Payment Method</text>
                                        <text x="175" y="245" text-anchor="end" fill="#0D1B2A" font-size="8" font-weight="700" font-family="sans-serif">bKash</text>
                                        <text x="45" y="263" fill="#627D98" font-size="8" font-family="sans-serif">Transaction ID</text>
                                        <text x="175" y="263" text-anchor="end" fill="#0D1B2A" font-size="8" font-weight="700" font-family="sans-serif">TRX#8829341</text>
                                        <!-- Button -->
                                        <rect x="45" y="290" width="130" height="36" rx="12" fill="url(#g1)"/>
                                        <text x="110" y="313" text-anchor="middle" fill="white" font-size="10" font-weight="700" font-family="sans-serif">View Prescription</text>
                                        <!-- Home indicator -->
                                        <rect x="85" y="425" width="50" height="4" rx="2" fill="#ccc"/>
                                    </svg>
                                </div>
                                <!-- Floating amount -->
                                <div class="hero-stat-badge badge-top" style="right:-20px;">
                                    <div style="width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,#E65100,#F57F17);display:flex;align-items:center;justify-content:center;">
                                        <i class="fa-brands fa-google-pay" style="color:white;font-size:.85rem;"></i>
                                    </div>
                                    <div>
                                        <div style="font-weight:700;font-size:.82rem;color:var(--text-dark);">Instant Payment</div>
                                        <div style="font-size:.72rem;color:var(--text-muted);">30 seconds-এ পরিশোধ</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- Swiper pagination -->
        <div class="swiper-pagination" style="bottom:28px;"></div>
        <!-- Arrows -->
        <div class="swiper-button-next" style="color:var(--primary);"></div>
        <div class="swiper-button-prev" style="color:var(--primary);"></div>
    </div>
</section>


<!-- ====== STATS BAR ====== -->
<section class="stats-bar">
    <div class="container">
        <div class="row g-0 align-items-center justify-content-center">
            <div class="col-6 col-md-3 stat-item" data-aos="fade-up" data-aos-delay="0">
                <div class="stat-number" data-count="<?= max($totalDoctors, 6) ?>">0</div>
                <div class="stat-label">Verified ডাক্তার</div>
            </div>
            <div class="col-12 col-md-auto d-none d-md-block"><div class="stat-divider"></div></div>
            <div class="col-6 col-md-3 stat-item" data-aos="fade-up" data-aos-delay="100">
                <div class="stat-number" data-count="<?= max($totalPatients, 5) ?>">0</div>
                <div class="stat-label">সন্তুষ্ট রোগী</div>
            </div>
            <div class="col-12 col-md-auto d-none d-md-block"><div class="stat-divider"></div></div>
            <div class="col-6 col-md-3 stat-item" data-aos="fade-up" data-aos-delay="200">
                <div class="stat-number" data-count="<?= max($totalConsultations, 4) ?>">0</div>
                <div class="stat-label">সফল Consultation</div>
            </div>
            <div class="col-12 col-md-auto d-none d-md-block"><div class="stat-divider"></div></div>
            <div class="col-6 col-md-2 stat-item" data-aos="fade-up" data-aos-delay="300">
                <div class="stat-number">24/7</div>
                <div class="stat-label">সেবা উপলব্ধ</div>
            </div>
        </div>
    </div>
</section>


<!-- ====== SPECIALTIES ====== -->
<section class="section-pad specialties-section" id="specialities">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <div class="section-tag mx-auto"><i class="fa-solid fa-list-ul"></i> বিভাগসমূহ</div>
            <h2 class="section-title">সকল চিকিৎসা বিভাগ</h2>
            <p class="section-sub center">আপনার প্রয়োজন অনুযায়ী বিভাগ বেছে নিন এবং তাৎক্ষণিক ডাক্তারের পরামর্শ নিন।</p>
        </div>
        <div class="row g-3">
            <?php
            $specialties = [
                ['icon'=>'fa-brain','name'=>'মনোরোগ বিশেষজ্ঞ','count'=>'Psychiatrist','color'=>'#7C3AED','bg'=>'#EDE9FE'],
                ['icon'=>'fa-heart-pulse','name'=>'হৃদরোগ বিশেষজ্ঞ','count'=>'Cardiologist','color'=>'#DC2626','bg'=>'#FEE2E2'],
                ['icon'=>'fa-bone','name'=>'হাড় ও জয়েন্ট','count'=>'Orthopedic','color'=>'#D97706','bg'=>'#FEF3C7'],
                ['icon'=>'fa-eye','name'=>'চোখের ডাক্তার','count'=>'Eye Specialist','color'=>'#0891B2','bg'=>'#ECFEFF'],
                ['icon'=>'fa-child','name'=>'শিশু বিশেষজ্ঞ','count'=>'Pediatrician','color'=>'#059669','bg'=>'#D1FAE5'],
                ['icon'=>'fa-tooth','name'=>'দন্ত বিশেষজ্ঞ','count'=>'Dentist','color'=>'#7C3AED','bg'=>'#EDE9FE'],
                ['icon'=>'fa-lungs','name'=>'বক্ষব্যাধি বিশেষজ্ঞ','count'=>'Pulmonologist','color'=>'#1565C0','bg'=>'#E3F2FD'],
                ['icon'=>'fa-venus','name'=>'স্ত্রীরোগ বিশেষজ্ঞ','count'=>'Gynecologist','color'=>'#BE185D','bg'=>'#FCE7F3'],
            ];
            foreach($specialties as $i => $s): ?>
            <div class="col-6 col-sm-4 col-md-3 col-lg-3" data-aos="fade-up" data-aos-delay="<?= ($i % 4) * 80 ?>">
                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php?specialty=<?= urlencode($s['count']) ?>" style="text-decoration:none;">
                    <div class="spec-card">
                        <div class="spec-icon" style="background:<?=$s['bg']?>;">
                            <i class="fa-solid <?=$s['icon']?>" style="color:<?=$s['color']?>;"></i>
                        </div>
                        <div class="spec-name"><?=$s['name']?></div>
                        <div class="spec-count"><?=$s['count']?></div>
                    </div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-5" data-aos="fade-up">
            <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="btn-cta-outline" style="display:inline-flex;">
                সব বিভাগ দেখুন <i class="fa-solid fa-arrow-right ms-2"></i>
            </a>
        </div>
    </div>
</section>


<!-- ====== HOW IT WORKS ====== -->
<section class="section-pad how-section" id="how-it-works">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <div class="section-tag mx-auto"><i class="fa-solid fa-circle-info"></i> পদ্ধতি</div>
            <h2 class="section-title">কিভাবে কাজ করে?</h2>
            <p class="section-sub center">মাত্র ৪টি সহজ ধাপে আপনার ডাক্তারের পরামর্শ নিন</p>
        </div>
        <div class="row g-4">
            <?php
            $steps = [
                ['num'=>'01','icon'=>'fa-user-plus','title'=>'Register করুন','desc'=>'আপনার নাম, ফোন নম্বর ও email দিয়ে বিনামূল্যে account খুলুন। মাত্র ২ মিনিট লাগবে।','color'=>'var(--primary)'],
                ['num'=>'02','icon'=>'fa-magnifying-glass','title'=>'ডাক্তার খুঁজুন','desc'=>'বিভাগ, নাম বা এলাকা দিয়ে আপনার পছন্দের বিশেষজ্ঞ ডাক্তার খুঁজুন।','color'=>'#7C3AED'],
                ['num'=>'03','icon'=>'fa-calendar-check','title'=>'Appointment নিন','desc'=>'আপনার সুবিধামতো সময় বেছে নিন এবং appointment book করুন।','color'=>'#059669'],
                ['num'=>'04','icon'=>'fa-video','title'=>'Consultation নিন','desc'=>'Video call-এ ডাক্তারের সাথে কথা বলুন এবং digital prescription পান।','color'=>'#DC2626'],
            ];
            foreach($steps as $i => $step): ?>
            <div class="col-sm-6 col-lg-3" data-aos="fade-up" data-aos-delay="<?= $i * 100 ?>">
                <div class="step-card" style="position:relative;">
                    <?php if($i < 3): ?>
                    <div class="step-connector" style="background:linear-gradient(90deg,<?=$step['color']?>,<?=$steps[$i+1]['color']?>);"></div>
                    <?php endif; ?>
                    <div class="step-number" style="background:linear-gradient(135deg,<?=$step['color']?>,<?=$step['color']?>cc);">
                        <?=$step['num']?>
                    </div>
                    <div class="step-icon">
                        <i class="fa-solid <?=$step['icon']?>" style="color:<?=$step['color']?>;"></i>
                    </div>
                    <h5 style="font-weight:700;color:var(--text-dark);margin-bottom:10px;"><?=$step['title']?></h5>
                    <p style="font-size:.9rem;color:var(--text-mid);line-height:1.7;margin:0;"><?=$step['desc']?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>


<!-- ====== FEATURED DOCTORS ====== -->
<section class="section-pad doctors-section" id="doctors">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <div class="section-tag mx-auto"><i class="fa-solid fa-user-doctor"></i> আমাদের ডাক্তার</div>
            <h2 class="section-title">বিশেষজ্ঞ ডাক্তারগণ</h2>
            <p class="section-sub center">আমাদের সকল ডাক্তার অভিজ্ঞ, BMDC certified এবং আপনার সেবায় সর্বদা প্রস্তুত।</p>
        </div>

        <?php if (!empty($featuredDoctors)): ?>
        <div class="swiper doctors-swiper" data-aos="fade-up">
            <div class="swiper-wrapper">
                <?php foreach($featuredDoctors as $doc): ?>
                <div class="swiper-slide">
                    <div class="doctor-card">
                        <div class="doctor-card-img">
                            <?php if (!empty($doc['avatar']) && $doc['avatar'] !== 'default-avatar.png'): ?>
                            <img src="<?= defined('AVATAR_URL') ? AVATAR_URL : '' ?>/<?= htmlspecialchars($doc['avatar']) ?>"
                                 alt="<?= htmlspecialchars($doc['name']) ?>"
                                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                            <div class="doctor-avatar-fallback" style="display:none;"><?= strtoupper(substr($doc['name'],0,1)) ?></div>
                            <?php else: ?>
                            <div class="doctor-avatar-fallback"><?= strtoupper(substr($doc['name'],0,1)) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="doctor-card-body">
                            <div class="doctor-name"><?= htmlspecialchars($doc['name']) ?></div>
                            <div class="doctor-spec"><?= htmlspecialchars($doc['specialization'] ?? 'General') ?></div>
                            <div class="doctor-meta">
                                <?php if (!empty($doc['experience_years'])): ?>
                                <span class="doctor-meta-item"><i class="fa-solid fa-briefcase text-primary"></i> <?= $doc['experience_years'] ?> বছর</span>
                                <?php endif; ?>
                                <?php if (!empty($doc['rating'])): ?>
                                <span class="doctor-meta-item">
                                    <span class="star-rating"><?= str_repeat('★', round($doc['rating'])) ?></span>
                                    <?= number_format($doc['rating'], 1) ?>
                                </span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($doc['consultation_fee'])): ?>
                            <div class="doctor-fee">৳<?= number_format($doc['consultation_fee']) ?> / consultation</div>
                            <?php endif; ?>
                            <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/booking.php?doctor=<?= (int)$doc['id'] ?>" class="btn btn-book-now">
                                <i class="fa-solid fa-calendar-check me-1"></i> Appointment নিন
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="swiper-pagination"></div>
        </div>
        <?php else: ?>
        <!-- Placeholder cards when no DB data -->
        <div class="swiper doctors-swiper" data-aos="fade-up">
            <div class="swiper-wrapper">
                <?php
                $placeholders = [
                    ['name'=>'Dr. Rahim Uddin','spec'=>'Cardiologist','exp'=>'12','fee'=>'700','rating'=>4.9,'init'=>'R'],
                    ['name'=>'Dr. Fatema Begum','spec'=>'Gynecologist','exp'=>'8','fee'=>'500','rating'=>4.8,'init'=>'F'],
                    ['name'=>'Dr. Kamal Hossain','spec'=>'Orthopedic','exp'=>'15','fee'=>'600','rating'=>4.7,'init'=>'K'],
                    ['name'=>'Dr. Nusrat Jahan','spec'=>'Pediatrician','exp'=>'6','fee'=>'400','rating'=>4.8,'init'=>'N'],
                    ['name'=>'Dr. Anwar Islam','spec'=>'Dermatologist','exp'=>'10','fee'=>'500','rating'=>4.6,'init'=>'A'],
                    ['name'=>'Dr. Sadia Khan','spec'=>'Neurologist','exp'=>'9','fee'=>'650','rating'=>4.9,'init'=>'S'],
                ];
                $colors = ['#1565C0','#7C3AED','#059669','#DC2626','#D97706','#0891B2'];
                foreach($placeholders as $idx => $doc): ?>
                <div class="swiper-slide">
                    <div class="doctor-card">
                        <div class="doctor-card-img" style="background:<?=$colors[$idx%count($colors)]?>18;">
                            <div class="doctor-avatar-fallback" style="background:linear-gradient(135deg,<?=$colors[$idx%count($colors)]?>,<?=$colors[$idx%count($colors)]?>cc);">
                                <?=$doc['init']?>
                            </div>
                        </div>
                        <div class="doctor-card-body">
                            <div class="doctor-name"><?=$doc['name']?></div>
                            <div class="doctor-spec"><?=$doc['spec']?></div>
                            <div class="doctor-meta">
                                <span class="doctor-meta-item"><i class="fa-solid fa-briefcase text-primary"></i> <?=$doc['exp']?> বছর</span>
                                <span class="doctor-meta-item"><span class="star-rating">★★★★★</span> <?=$doc['rating']?></span>
                            </div>
                            <div class="doctor-fee">৳<?=$doc['fee']?> / consultation</div>
                            <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="btn btn-book-now">
                                <i class="fa-solid fa-calendar-check me-1"></i> Appointment নিন
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="swiper-pagination"></div>
        </div>
        <?php endif; ?>

        <div class="text-center mt-5" data-aos="fade-up">
            <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="btn-cta-primary" style="display:inline-flex;">
                সকল ডাক্তার দেখুন <i class="fa-solid fa-arrow-right ms-2"></i>
            </a>
        </div>
    </div>
</section>


<!-- ====== TESTIMONIALS ====== -->
<section class="section-pad testimonials-section">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <div class="section-tag mx-auto"><i class="fa-solid fa-star"></i> রোগীদের মতামত</div>
            <h2 class="section-title">তারা কী বলছেন</h2>
            <p class="section-sub center">আমাদের সন্তুষ্ট রোগীদের অভিজ্ঞতা পড়ুন</p>
        </div>
        <div class="swiper testimonial-swiper" data-aos="fade-up">
            <div class="swiper-wrapper">
                <?php
                $testimonials = [
                    ['text'=>'MediConnect BD সত্যিই অসাধারণ! রাত ১১টায় বাচ্চার জ্বর হলে ঘরে বসেই ডাক্তারের পরামর্শ নিতে পারলাম। prescription-ও পেলাম তাৎক্ষণিক।','name'=>'Fatema Begum','role'=>'গৃহিণী, ঢাকা','init'=>'F','rating'=>5],
                    ['text'=>'Video consultation অনেক সুবিধাজনক। ঢাকার বাইরে থেকেও বিশেষজ্ঞ ডাক্তারের সাথে কথা বলতে পারছি। bKash দিয়ে payment করা অনেক সহজ।','name'=>'Karim Uddin','role'=>'ব্যবসায়ী, চট্টগ্রাম','init'=>'K','rating'=>5],
                    ['text'=>'আমি নিয়মিত MediConnect ব্যবহার করি। Doctor দের সাথে যোগাযোগ করা অনেক সহজ হয়ে গেছে। দ্রুত appointment পাওয়া যায়।','name'=>'Nusrat Jahan','role'=>'শিক্ষার্থী, রাজশাহী','init'=>'N','rating'=>4],
                    ['text'=>'মা-বাবার জন্য খুবই উপকারী। বয়স্কদের hospital-এ নিয়ে যাওয়া কঠিন। ঘরে বসেই specialist দেখাতে পারছি।','name'=>'Rahim Hossain','role'=>'চাকরিজীবী, সিলেট','init'=>'R','rating'=>5],
                    ['text'=>'Digital prescription সুবিধাটা দারুণ। Medical history সব সংরক্ষিত থাকে। পরের বার doctor দেখালে আগের history দেখাতে পারি।','name'=>'Sadia Islam','role'=>'নার্স, ময়মনসিংহ','init'=>'S','rating'=>5],
                ];
                foreach($testimonials as $t): ?>
                <div class="swiper-slide" style="height:auto;">
                    <div class="testi-card">
                        <div class="testi-quote">"</div>
                        <p class="testi-text"><?=$t['text']?></p>
                        <div class="star-rating mb-14" style="font-size:.9rem;margin-bottom:14px;">
                            <?= str_repeat('★', $t['rating']) . str_repeat('☆', 5-$t['rating']) ?>
                        </div>
                        <div class="testi-author">
                            <div class="testi-avatar"><?=$t['init']?></div>
                            <div>
                                <div class="testi-name"><?=$t['name']?></div>
                                <div class="testi-role"><?=$t['role']?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="swiper-pagination"></div>
        </div>
    </div>
</section>


<!-- ====== WHY US ====== -->
<section class="section-pad-sm" style="background:var(--bg-soft);" id="about">
    <div class="container">
        <div class="row g-5 align-items-center">
            <div class="col-lg-6" data-aos="fade-right">
                <div class="section-tag"><i class="fa-solid fa-shield-halved"></i> কেন আমরা?</div>
                <h2 class="section-title">MediConnect BD কেন বেছে নেবেন?</h2>
                <p style="color:var(--text-mid);font-size:1rem;line-height:1.8;margin-bottom:28px;">
                    আমরা বিশ্বাস করি মানসম্মত স্বাস্থ্যসেবা সবার কাছে সহজলভ্য হওয়া উচিত।
                </p>
                <?php
                $reasons = [
                    ['icon'=>'fa-certificate','color'=>'#1565C0','title'=>'BMDC Certified Doctors','desc'=>'সকল ডাক্তার বাংলাদেশ মেডিকেল ও ডেন্টাল কাউন্সিলের অনুমোদিত।'],
                    ['icon'=>'fa-shield-halved','color'=>'#7C3AED','title'=>'Privacy Protected','desc'=>'আপনার medical information সম্পূর্ণ encrypted এবং গোপনীয়।'],
                    ['icon'=>'fa-bolt','color'=>'#D97706','title'=>'তাৎক্ষণিক সেবা','desc'=>'২৪ ঘণ্টা, ৭ দিন সেবা। যেকোনো জরুরি মুহূর্তে ডাক্তার পান।'],
                    ['icon'=>'fa-money-bill-wave','color'=>'#059669','title'=>'সাশ্রয়ী মূল্য','desc'=>'হাসপাতালের চেয়ে ৫০% কম খরচে বিশেষজ্ঞের পরামর্শ নিন।'],
                ];
                foreach($reasons as $i => $r): ?>
                <div class="d-flex gap-3 mb-3" data-aos="fade-up" data-aos-delay="<?= $i * 80 ?>">
                    <div style="width:48px;height:48px;border-radius:14px;background:<?=$r['color']?>18;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="fa-solid <?=$r['icon']?>" style="color:<?=$r['color']?>;font-size:1.1rem;"></i>
                    </div>
                    <div>
                        <div style="font-weight:700;color:var(--text-dark);margin-bottom:3px;font-size:.95rem;"><?=$r['title']?></div>
                        <div style="font-size:.87rem;color:var(--text-mid);line-height:1.6;"><?=$r['desc']?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="col-lg-6" data-aos="fade-left">
                <div style="background:linear-gradient(135deg,var(--primary-dark),var(--primary));border-radius:var(--radius-lg);padding:40px;color:white;position:relative;overflow:hidden;">
                    <div style="position:absolute;top:-50px;right:-50px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.05);"></div>
                    <div style="position:absolute;bottom:-30px;left:-30px;width:150px;height:150px;border-radius:50%;background:rgba(0,188,212,.1);"></div>
                    <h3 style="font-weight:800;margin-bottom:24px;position:relative;">আজই শুরু করুন</h3>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;position:relative;">
                        <?php foreach([
                            ['num'=>'৳৩০০','label'=>'থেকে consultation'],
                            ['num'=>'< ৫মি','label'=>'response time'],
                            ['num'=>'১০০%','label'=>'verified doctors'],
                            ['num'=>'৩ লক্ষ+','label'=>'satisfied patients'],
                        ] as $stat): ?>
                        <div style="background:rgba(255,255,255,.1);border-radius:14px;padding:16px;backdrop-filter:blur(10px);">
                            <div style="font-size:1.8rem;font-weight:800;margin-bottom:4px;"><?=$stat['num']?></div>
                            <div style="font-size:.82rem;opacity:.75;"><?=$stat['label']?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/register.php" class="btn-cta-white btn d-block mt-28" style="margin-top:24px;text-align:center;">
                        <i class="fa-solid fa-rocket me-2"></i> বিনামূল্যে Register করুন
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>


<!-- ====== CTA SECTION ====== -->
<section class="cta-section section-pad" data-aos="fade-up">
    <div class="container text-center" style="position:relative;z-index:1;">
        <div class="section-tag mx-auto" style="background:rgba(255,255,255,.15);border-color:rgba(255,255,255,.2);color:white;margin-bottom:20px;">
            <i class="fa-solid fa-stethoscope"></i> সেবা নিতে প্রস্তুত?
        </div>
        <h2 class="cta-title">আজই আপনার ডাক্তারের সাথে <br>কথা বলুন!</h2>
        <p class="cta-sub">Register করতে মাত্র ২ মিনিট। কোনো appointment fee নেই।</p>
        <div class="d-flex gap-3 justify-content-center flex-wrap">
            <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/register.php" class="btn-cta-white btn">
                <i class="fa-solid fa-user-plus me-2"></i> বিনামূল্যে Register করুন
            </a>
            <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="btn" style="border:2px solid rgba(255,255,255,.5);color:white;border-radius:14px;padding:14px 28px;font-weight:700;transition:var(--transition);"
               onmouseover="this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.background='transparent'">
                <i class="fa-solid fa-magnifying-glass me-2"></i> ডাক্তার খুঁজুন
            </a>
        </div>
    </div>
</section>


<!-- ====== FOOTER ====== -->
<footer class="mc-footer">
    <div class="container">
        <div class="row g-5 mb-2">
            <div class="col-lg-4 col-md-6">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div style="width:40px;height:40px;border-radius:12px;background:linear-gradient(135deg,var(--primary),var(--accent));display:flex;align-items:center;justify-content:center;">
                        <i class="fa-solid fa-stethoscope" style="color:white;font-size:.9rem;"></i>
                    </div>
                    <div class="footer-brand"><?= defined('APP_NAME') ? APP_NAME : 'MediConnect BD' ?></div>
                </div>
                <p class="footer-desc">বাংলাদেশের সেরা Telemedicine ও Doctor Appointment Platform। ঘরে বসেই সেরা ডাক্তারের পরামর্শ নিন।</p>
                <div>
                    <a href="#" class="footer-social-btn"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="#" class="footer-social-btn"><i class="fa-brands fa-twitter"></i></a>
                    <a href="#" class="footer-social-btn"><i class="fa-brands fa-instagram"></i></a>
                    <a href="#" class="footer-social-btn"><i class="fa-brands fa-youtube"></i></a>
                </div>
            </div>

            <div class="col-lg-2 col-md-3 col-6">
                <div class="footer-heading">Quick Links</div>
                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php" class="footer-link"><i class="fa-solid fa-chevron-right me-1" style="font-size:.65rem;"></i> ডাক্তার খুঁজুন</a>
                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/register.php" class="footer-link"><i class="fa-solid fa-chevron-right me-1" style="font-size:.65rem;"></i> Register</a>
                <a href="<?= defined('APP_URL') ? APP_URL : '' ?>/auth/login.php" class="footer-link"><i class="fa-solid fa-chevron-right me-1" style="font-size:.65rem;"></i> Login</a>
                <a href="#how-it-works" class="footer-link"><i class="fa-solid fa-chevron-right me-1" style="font-size:.65rem;"></i> কিভাবে কাজ করে</a>
                <a href="#about" class="footer-link"><i class="fa-solid fa-chevron-right me-1" style="font-size:.65rem;"></i> আমাদের সম্পর্কে</a>
            </div>

            <div class="col-lg-2 col-md-3 col-6">
                <div class="footer-heading">সেবাসমূহ</div>
                <div class="footer-link"><i class="fa-solid fa-video me-2" style="color:var(--accent);"></i>Video Consultation</div>
                <div class="footer-link"><i class="fa-solid fa-calendar-check me-2" style="color:#2E7D32;"></i>Appointment Booking</div>
                <div class="footer-link"><i class="fa-solid fa-file-prescription me-2" style="color:#0891B2;"></i>Digital Prescription</div>
                <div class="footer-link"><i class="fa-solid fa-mobile-alt me-2" style="color:#D97706;"></i>bKash/Nagad Payment</div>
            </div>

            <div class="col-lg-4 col-md-6">
                <div class="footer-heading">যোগাযোগ</div>
                <div class="footer-contact-item"><i class="fa-solid fa-envelope"></i><a href="mailto:support@mediconnect.bd" style="color:rgba(255,255,255,.55);">support@mediconnect.bd</a></div>
                <div class="footer-contact-item"><i class="fa-solid fa-phone"></i><a href="tel:01700000000" style="color:rgba(255,255,255,.55);">01700-000000</a></div>
                <div class="footer-contact-item"><i class="fa-solid fa-clock"></i><span>সকাল ৮টা — রাত ১০টা (প্রতিদিন)</span></div>
                <div class="footer-contact-item"><i class="fa-solid fa-location-dot"></i><span>ঢাকা, বাংলাদেশ</span></div>
                <div class="d-flex gap-2 mt-3">
                    <a href="#" style="background:rgba(255,255,255,.08);color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:8px 14px;font-size:.8rem;transition:.3s;"
                       onmouseover="this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.background='rgba(255,255,255,.08)'">
                        <i class="fa-brands fa-google-play me-1"></i> Google Play
                    </a>
                    <a href="#" style="background:rgba(255,255,255,.08);color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:8px 14px;font-size:.8rem;transition:.3s;"
                       onmouseover="this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.background='rgba(255,255,255,.08)'">
                        <i class="fa-brands fa-apple me-1"></i> App Store
                    </a>
                </div>
            </div>
        </div>

        <div class="footer-bottom">
            <div class="footer-bottom-text">&copy; <?= date('Y') ?> <?= defined('APP_NAME') ? APP_NAME : 'MediConnect BD' ?>. সর্বস্বত্ব সংরক্ষিত।</div>
            <div class="footer-bottom-links">
                <a href="#">Privacy Policy</a>
                <a href="#">Terms of Service</a>
                <a href="#">Help</a>
            </div>
        </div>
    </div>
</footer>


<!-- Back to Top -->
<button id="backToTop" onclick="window.scrollTo({top:0,behavior:'smooth'})">
    <i class="fa-solid fa-chevron-up"></i>
</button>


<!-- ====== SCRIPTS ====== -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Swiper/11.0.5/swiper-bundle.min.js"></script>

<script>
// ---- Page Loader ----
window.addEventListener('load', () => {
    setTimeout(() => {
        const loader = document.getElementById('page-loader');
        if (loader) loader.classList.add('hidden');
    }, 400);
});

// ---- AOS init ----
AOS.init({ duration: 750, once: true, offset: 60, easing: 'ease-out-cubic' });

// ---- Navbar scroll effect ----
const nav = document.getElementById('mainNav');
window.addEventListener('scroll', () => {
    nav.classList.toggle('scrolled', window.scrollY > 50);
    document.getElementById('backToTop').classList.toggle('visible', window.scrollY > 300);
});

// ---- Hero Swiper ----
const heroSwiper = new Swiper('#heroSwiper', {
    loop: true,
    speed: 950,
    autoplay: { delay: 5500, disableOnInteraction: false },
    parallax: true,
    pagination: { el: '.hero-swiper .swiper-pagination', clickable: true },
    navigation: { nextEl: '.swiper-button-next', prevEl: '.swiper-button-prev' },
    effect: 'fade',
    fadeEffect: { crossFade: true },
});

// ---- Doctors Swiper ----
new Swiper('.doctors-swiper', {
    slidesPerView: 1,
    spaceBetween: 20,
    loop: true,
    autoplay: { delay: 3500, disableOnInteraction: false },
    pagination: { el: '.doctors-swiper .swiper-pagination', clickable: true },
    breakpoints: {
        576: { slidesPerView: 2 },
        992: { slidesPerView: 3 },
        1200: { slidesPerView: 4 },
    }
});

// ---- Testimonial Swiper ----
new Swiper('.testimonial-swiper', {
    slidesPerView: 1,
    spaceBetween: 24,
    loop: true,
    autoplay: { delay: 4200, disableOnInteraction: false },
    pagination: { el: '.testimonial-swiper .swiper-pagination', clickable: true },
    breakpoints: {
        768: { slidesPerView: 2 },
        1200: { slidesPerView: 3 },
    }
});

// ---- Counter animation ----
function animateCounter(el, target) {
    let start = 0, duration = 2000;
    let step = Math.ceil(target / (duration / 16));
    let timer = setInterval(() => {
        start += step;
        if (start >= target) { start = target; clearInterval(timer); }
        el.textContent = start.toLocaleString() + '+';
    }, 16);
}
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            document.querySelectorAll('[data-count]').forEach(el => {
                animateCounter(el, parseInt(el.dataset.count));
            });
            observer.disconnect();
        }
    });
}, { threshold: 0.3 });
const statsBar = document.querySelector('.stats-bar');
if (statsBar) observer.observe(statsBar);

// ---- Search ----
function doSearch() {
    const q = document.getElementById('heroSearch').value.trim();
    const base = '<?= defined('APP_URL') ? APP_URL : '' ?>/public/doctors.php';
    window.location.href = q ? base + '?q=' + encodeURIComponent(q) : base;
}
document.getElementById('heroSearch')?.addEventListener('keydown', e => { if (e.key === 'Enter') doSearch(); });

// ---- Floating Particles ----
(function createParticles() {
    const container = document.getElementById('heroParticles');
    if (!container) return;
    for (let i = 0; i < 12; i++) {
        const p = document.createElement('div');
        p.className = 'particle';
        const size = Math.random() * 24 + 8;
        p.style.cssText = `
            width:${size}px; height:${size}px;
            left:${Math.random()*100}%;
            animation-duration:${Math.random()*15+10}s;
            animation-delay:${Math.random()*8}s;
        `;
        container.appendChild(p);
    }
})();

// ---- Smooth scroll for anchor links ----
document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
        const target = document.querySelector(a.getAttribute('href'));
        if (target) {
            e.preventDefault();
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});

// ---- Add data-step to step cards for CSS counter decoration ----
document.querySelectorAll('.step-card').forEach((el, i) => {
    el.setAttribute('data-step', String(i + 1).padStart(2, '0'));
});
</script>
</body>
</html>