<?php
// ============================================================
//  MediConnect BD — Footer Partial
//  File : app/views/partials/footer.php
// ============================================================
?>
<footer class="footer mt-auto bg-dark text-white pt-5 pb-3">
    <div class="container">
        <div class="row g-4 mb-4">

            <!-- Brand & Description -->
            <div class="col-lg-4 col-md-6">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center justify-content-center rounded-3"
                         style="width:36px;height:36px;background:linear-gradient(135deg,#0d6efd,#0a58ca);">
                        <i class="fa-solid fa-stethoscope text-white" style="font-size:.9rem;"></i>
                    </div>
                    <span class="fw-bold fs-5"><?= APP_NAME ?></span>
                </div>
                <p class="text-white-50 small lh-lg">
                    বাংলাদেশের সেরা Telemedicine ও Doctor Appointment Platform।
                    ঘরে বসেই সেরা ডাক্তারের পরামর্শ নিন।
                </p>
                <div class="d-flex gap-2 mt-3">
                    <a href="#" class="btn btn-outline-light btn-sm rounded-circle p-2" style="width:36px;height:36px;">
                        <i class="fa-brands fa-facebook-f" style="font-size:.75rem;"></i>
                    </a>
                    <a href="#" class="btn btn-outline-light btn-sm rounded-circle p-2" style="width:36px;height:36px;">
                        <i class="fa-brands fa-twitter" style="font-size:.75rem;"></i>
                    </a>
                    <a href="#" class="btn btn-outline-light btn-sm rounded-circle p-2" style="width:36px;height:36px;">
                        <i class="fa-brands fa-instagram" style="font-size:.75rem;"></i>
                    </a>
                    <a href="#" class="btn btn-outline-light btn-sm rounded-circle p-2" style="width:36px;height:36px;">
                        <i class="fa-brands fa-youtube" style="font-size:.75rem;"></i>
                    </a>
                </div>
            </div>

            <!-- Quick Links -->
            <div class="col-lg-2 col-md-6 col-6">
                <h6 class="fw-bold mb-3 text-white">Quick Links</h6>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2">
                        <a href="<?= APP_URL ?>/public/doctors.php"
                           class="text-white-50 text-decoration-none small footer-link">
                            <i class="fa-solid fa-chevron-right me-1" style="font-size:.6rem;"></i>ডাক্তার খুঁজুন
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="<?= APP_URL ?>/auth/register.php"
                           class="text-white-50 text-decoration-none small footer-link">
                            <i class="fa-solid fa-chevron-right me-1" style="font-size:.6rem;"></i>Register
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="<?= APP_URL ?>/auth/login.php"
                           class="text-white-50 text-decoration-none small footer-link">
                            <i class="fa-solid fa-chevron-right me-1" style="font-size:.6rem;"></i>Login
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="<?= APP_URL ?>/public/index.php#how-it-works"
                           class="text-white-50 text-decoration-none small footer-link">
                            <i class="fa-solid fa-chevron-right me-1" style="font-size:.6rem;"></i>কিভাবে কাজ করে
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Services -->
            <div class="col-lg-2 col-md-6 col-6">
                <h6 class="fw-bold mb-3 text-white">সেবাসমূহ</h6>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2">
                        <span class="text-white-50 small">
                            <i class="fa-solid fa-video me-1 text-primary" style="font-size:.7rem;"></i>Video Consultation
                        </span>
                    </li>
                    <li class="mb-2">
                        <span class="text-white-50 small">
                            <i class="fa-solid fa-calendar-check me-1 text-success" style="font-size:.7rem;"></i>Appointment Booking
                        </span>
                    </li>
                    <li class="mb-2">
                        <span class="text-white-50 small">
                            <i class="fa-solid fa-file-prescription me-1 text-info" style="font-size:.7rem;"></i>Digital Prescription
                        </span>
                    </li>
                    <li class="mb-2">
                        <span class="text-white-50 small">
                            <i class="fa-solid fa-mobile-alt me-1 text-warning" style="font-size:.7rem;"></i>bKash/Nagad Payment
                        </span>
                    </li>
                </ul>
            </div>

            <!-- Contact -->
            <div class="col-lg-4 col-md-6">
                <h6 class="fw-bold mb-3 text-white">যোগাযোগ</h6>
                <ul class="list-unstyled mb-3">
                    <li class="mb-2 d-flex align-items-start gap-2">
                        <i class="fa-solid fa-envelope text-primary mt-1" style="font-size:.8rem;"></i>
                        <a href="mailto:support@mediconnect.bd"
                           class="text-white-50 small text-decoration-none">support@mediconnect.bd</a>
                    </li>
                    <li class="mb-2 d-flex align-items-start gap-2">
                        <i class="fa-solid fa-phone text-success mt-1" style="font-size:.8rem;"></i>
                        <a href="tel:01700000000" class="text-white-50 small text-decoration-none">01700-000000</a>
                    </li>
                    <li class="mb-2 d-flex align-items-start gap-2">
                        <i class="fa-solid fa-clock text-warning mt-1" style="font-size:.8rem;"></i>
                        <span class="text-white-50 small">সকাল ৮টা — রাত ১০টা (প্রতিদিন)</span>
                    </li>
                    <li class="d-flex align-items-start gap-2">
                        <i class="fa-solid fa-location-dot text-danger mt-1" style="font-size:.8rem;"></i>
                        <span class="text-white-50 small">ঢাকা, বাংলাদেশ</span>
                    </li>
                </ul>

                <!-- App Download -->
                <div class="d-flex gap-2">
                    <a href="#" class="btn btn-outline-light btn-sm px-3 rounded-3" style="font-size:.75rem;">
                        <i class="fa-brands fa-google-play me-1"></i> Google Play
                    </a>
                    <a href="#" class="btn btn-outline-light btn-sm px-3 rounded-3" style="font-size:.75rem;">
                        <i class="fa-brands fa-apple me-1"></i> App Store
                    </a>
                </div>
            </div>

        </div>

        <!-- Bottom Bar -->
        <div class="border-top border-secondary pt-3 d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
            <p class="text-white-50 small mb-0">
                &copy; <?= date('Y') ?> <?= APP_NAME ?>. সর্বস্বত্ব সংরক্ষিত।
            </p>
            <div class="d-flex gap-3">
                <a href="#" class="text-white-50 small text-decoration-none">Privacy Policy</a>
                <a href="#" class="text-white-50 small text-decoration-none">Terms of Service</a>
                <a href="#" class="text-white-50 small text-decoration-none">Help</a>
            </div>
        </div>
    </div>
</footer>

<style>
.footer-link:hover { color: #fff !important; padding-left: 4px; transition: all .2s; }
</style>