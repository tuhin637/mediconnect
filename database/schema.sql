-- ============================================================
--  MediConnect BD — Full Database Schema
--  Database  : mediconnect_db
--  Engine    : MySQL 8.0+
--  Charset   : utf8mb4 (Bangla text support)
--  Created   : 2026
-- ============================================================

CREATE DATABASE IF NOT EXISTS mediconnect_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE mediconnect_db;

-- ============================================================
-- TABLE 1: users
-- সব ধরনের user (patient, doctor, admin) এখানে থাকবে
-- ============================================================
CREATE TABLE users (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    name            VARCHAR(100)    NOT NULL,
    email           VARCHAR(150)    NOT NULL UNIQUE,
    phone           VARCHAR(15)     NOT NULL UNIQUE,
    password        VARCHAR(255)    NOT NULL,                   -- bcrypt hashed
    role            ENUM('patient','doctor','admin') NOT NULL DEFAULT 'patient',
    gender          ENUM('male','female','other') DEFAULT NULL,
    date_of_birth   DATE            DEFAULT NULL,
    blood_group     ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') DEFAULT NULL,
    avatar          VARCHAR(255)    DEFAULT 'default-avatar.png',
    address         TEXT            DEFAULT NULL,
    is_active       TINYINT(1)      NOT NULL DEFAULT 1,
    is_verified     TINYINT(1)      NOT NULL DEFAULT 0,         -- email/phone verified
    otp             VARCHAR(10)     DEFAULT NULL,               -- one-time password
    otp_expires_at  DATETIME        DEFAULT NULL,
    last_login      DATETIME        DEFAULT NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    INDEX idx_role      (role),
    INDEX idx_email     (email),
    INDEX idx_phone     (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 2: doctors
-- Doctor-specific profile (users table extend করে)
-- ============================================================
CREATE TABLE doctors (
    id                  INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    user_id             INT UNSIGNED    NOT NULL UNIQUE,        -- FK → users.id
    bmdc_reg_number     VARCHAR(50)     NOT NULL UNIQUE,        -- BMDC registration
    speciality          VARCHAR(100)    NOT NULL,
    sub_speciality      VARCHAR(100)    DEFAULT NULL,
    qualification       VARCHAR(255)    NOT NULL,               -- MBBS, FCPS etc.
    experience_years    INT UNSIGNED    NOT NULL DEFAULT 0,
    hospital_name       VARCHAR(150)    DEFAULT NULL,
    hospital_address    TEXT            DEFAULT NULL,
    consultation_fee    DECIMAL(10,2)   NOT NULL DEFAULT 0.00,  -- online fee (BDT)
    chamber_fee         DECIMAL(10,2)   DEFAULT 0.00,           -- in-person fee
    bio                 TEXT            DEFAULT NULL,
    languages           VARCHAR(255)    DEFAULT 'Bangla, English',
    rating              DECIMAL(3,2)    NOT NULL DEFAULT 0.00,  -- avg rating 0-5
    total_reviews       INT UNSIGNED    NOT NULL DEFAULT 0,
    total_patients      INT UNSIGNED    NOT NULL DEFAULT 0,
    is_verified         TINYINT(1)      NOT NULL DEFAULT 0,     -- admin approved
    is_available        TINYINT(1)      NOT NULL DEFAULT 1,
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_doctor_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_speciality    (speciality),
    INDEX idx_rating        (rating),
    INDEX idx_verified      (is_verified)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 3: doctor_schedules
-- প্রতিটি ডাক্তারের weekly schedule
-- ============================================================
CREATE TABLE doctor_schedules (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    doctor_id       INT UNSIGNED    NOT NULL,                   -- FK → doctors.id
    day_of_week     ENUM('Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday') NOT NULL,
    start_time      TIME            NOT NULL,
    end_time        TIME            NOT NULL,
    slot_duration   INT UNSIGNED    NOT NULL DEFAULT 15,        -- minutes per slot
    max_patients    INT UNSIGNED    NOT NULL DEFAULT 10,
    is_active       TINYINT(1)      NOT NULL DEFAULT 1,

    PRIMARY KEY (id),
    CONSTRAINT fk_schedule_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
    UNIQUE KEY uq_doctor_day (doctor_id, day_of_week, start_time),
    INDEX idx_day (day_of_week)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 4: appointments
-- Patient + Doctor এর appointment/booking
-- ============================================================
CREATE TABLE appointments (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    patient_id      INT UNSIGNED    NOT NULL,                   -- FK → users.id
    doctor_id       INT UNSIGNED    NOT NULL,                   -- FK → doctors.id
    appt_date       DATE            NOT NULL,
    appt_time       TIME            NOT NULL,
    appt_type       ENUM('online','in_person') NOT NULL DEFAULT 'online',
    status          ENUM('pending','confirmed','ongoing','completed','cancelled','no_show')
                                    NOT NULL DEFAULT 'pending',
    chief_complaint TEXT            DEFAULT NULL,               -- patient এর সমস্যা
    room_id         VARCHAR(100)    DEFAULT NULL,               -- WebRTC video room ID
    serial_number   INT UNSIGNED    DEFAULT NULL,               -- queue number
    notes           TEXT            DEFAULT NULL,               -- doctor notes
    cancelled_by    ENUM('patient','doctor','admin') DEFAULT NULL,
    cancel_reason   TEXT            DEFAULT NULL,
    reminded_at     DATETIME        DEFAULT NULL,               -- reminder sent time
    started_at      DATETIME        DEFAULT NULL,               -- call start
    ended_at        DATETIME        DEFAULT NULL,               -- call end
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES users(id),
    CONSTRAINT fk_appt_doctor  FOREIGN KEY (doctor_id)  REFERENCES doctors(id),
    UNIQUE KEY uq_doctor_slot (doctor_id, appt_date, appt_time),
    INDEX idx_patient_id    (patient_id),
    INDEX idx_doctor_id     (doctor_id),
    INDEX idx_appt_date     (appt_date),
    INDEX idx_status        (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 5: prescriptions
-- ডাক্তারের দেওয়া digital prescription
-- ============================================================
CREATE TABLE prescriptions (
    id                  INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    appointment_id      INT UNSIGNED    NOT NULL UNIQUE,        -- FK → appointments.id
    patient_id          INT UNSIGNED    NOT NULL,               -- FK → users.id
    doctor_id           INT UNSIGNED    NOT NULL,               -- FK → doctors.id
    diagnosis           TEXT            NOT NULL,
    medicines           JSON            NOT NULL,
    -- JSON format example:
    -- [
    --   {"name":"Napa Extra","dose":"1 tablet","frequency":"3 times daily","duration":"5 days","instruction":"after meal"},
    --   {"name":"Antacid","dose":"1 tablet","frequency":"2 times daily","duration":"3 days","instruction":"before meal"}
    -- ]
    lab_tests           JSON            DEFAULT NULL,
    -- [{"test":"CBC","reason":"Check infection"},{"test":"Blood Sugar","reason":"Diabetes check"}]
    advice              TEXT            DEFAULT NULL,
    follow_up_date      DATE            DEFAULT NULL,
    pdf_path            VARCHAR(255)    DEFAULT NULL,           -- generated PDF path
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_presc_appt    FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_presc_patient FOREIGN KEY (patient_id)     REFERENCES users(id),
    CONSTRAINT fk_presc_doctor  FOREIGN KEY (doctor_id)      REFERENCES doctors(id),
    INDEX idx_patient_presc (patient_id),
    INDEX idx_doctor_presc  (doctor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 6: patient_records
-- Patient এর medical history/health info
-- ============================================================
CREATE TABLE patient_records (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    patient_id      INT UNSIGNED    NOT NULL UNIQUE,            -- FK → users.id
    weight_kg       DECIMAL(5,2)    DEFAULT NULL,
    height_cm       DECIMAL(5,2)    DEFAULT NULL,
    allergies       TEXT            DEFAULT NULL,
    chronic_diseases TEXT           DEFAULT NULL,               -- Diabetes, Hypertension etc.
    current_meds    TEXT            DEFAULT NULL,               -- current medications
    emergency_contact_name  VARCHAR(100)  DEFAULT NULL,
    emergency_contact_phone VARCHAR(15)   DEFAULT NULL,
    insurance_number        VARCHAR(100)  DEFAULT NULL,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_record_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 7: payments
-- Appointment এর payment records
-- ============================================================
CREATE TABLE payments (
    id                  INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    appointment_id      INT UNSIGNED    NOT NULL,               -- FK → appointments.id
    patient_id          INT UNSIGNED    NOT NULL,               -- FK → users.id
    doctor_id           INT UNSIGNED    NOT NULL,               -- FK → doctors.id
    amount              DECIMAL(10,2)   NOT NULL,
    platform_fee        DECIMAL(10,2)   NOT NULL DEFAULT 0.00,  -- 10% commission
    doctor_earnings     DECIMAL(10,2)   NOT NULL DEFAULT 0.00,  -- 90% goes to doctor
    payment_method      ENUM('bkash','nagad','rocket','card','cash') NOT NULL,
    transaction_id      VARCHAR(150)    DEFAULT NULL,           -- gateway txn ID
    gateway_response    JSON            DEFAULT NULL,           -- raw gateway response
    status              ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    paid_at             DATETIME        DEFAULT NULL,
    refunded_at         DATETIME        DEFAULT NULL,
    refund_reason       TEXT            DEFAULT NULL,
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_pay_appt    FOREIGN KEY (appointment_id) REFERENCES appointments(id),
    CONSTRAINT fk_pay_patient FOREIGN KEY (patient_id)     REFERENCES users(id),
    CONSTRAINT fk_pay_doctor  FOREIGN KEY (doctor_id)      REFERENCES doctors(id),
    INDEX idx_status        (status),
    INDEX idx_method        (payment_method),
    INDEX idx_transaction   (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 8: reviews
-- Patient রা doctor কে review দেবে
-- ============================================================
CREATE TABLE reviews (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    patient_id  INT UNSIGNED    NOT NULL,                       -- FK → users.id
    doctor_id   INT UNSIGNED    NOT NULL,                       -- FK → doctors.id
    appt_id     INT UNSIGNED    NOT NULL UNIQUE,                -- এক appointment = এক review
    rating      TINYINT UNSIGNED NOT NULL,                      -- 1 to 5
    comment     TEXT            DEFAULT NULL,
    is_approved TINYINT(1)      NOT NULL DEFAULT 1,             -- admin moderation
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_review_patient FOREIGN KEY (patient_id) REFERENCES users(id),
    CONSTRAINT fk_review_doctor  FOREIGN KEY (doctor_id)  REFERENCES doctors(id),
    CONSTRAINT fk_review_appt    FOREIGN KEY (appt_id)    REFERENCES appointments(id),
    CONSTRAINT chk_rating        CHECK (rating BETWEEN 1 AND 5),
    INDEX idx_doctor_reviews (doctor_id),
    INDEX idx_rating_filter  (rating)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 9: notifications
-- In-app notifications সবার জন্য
-- ============================================================
CREATE TABLE notifications (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED    NOT NULL,                       -- FK → users.id
    title       VARCHAR(200)    NOT NULL,
    message     TEXT            NOT NULL,
    type        ENUM('appointment','payment','prescription','system','reminder') NOT NULL,
    link        VARCHAR(255)    DEFAULT NULL,                   -- redirect URL
    is_read     TINYINT(1)      NOT NULL DEFAULT 0,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_read (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 10: chat_messages
-- Video call এর সময় text chat
-- ============================================================
CREATE TABLE chat_messages (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    room_id     VARCHAR(100)    NOT NULL,                       -- appointment room_id
    sender_id   INT UNSIGNED    NOT NULL,                       -- FK → users.id
    message     TEXT            NOT NULL,
    msg_type    ENUM('text','image','file') NOT NULL DEFAULT 'text',
    file_path   VARCHAR(255)    DEFAULT NULL,
    sent_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT fk_chat_sender FOREIGN KEY (sender_id) REFERENCES users(id),
    INDEX idx_room (room_id),
    INDEX idx_sent (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE 11: specialities
-- Doctor speciality master list
-- ============================================================
CREATE TABLE specialities (
    id      INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    name    VARCHAR(100)    NOT NULL UNIQUE,
    icon    VARCHAR(100)    DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TRIGGER: Review insert হলে doctor rating auto update
-- ============================================================
DELIMITER $$

CREATE TRIGGER trg_update_doctor_rating
AFTER INSERT ON reviews
FOR EACH ROW
BEGIN
    UPDATE doctors
    SET
        rating = (
            SELECT ROUND(AVG(rating), 2)
            FROM reviews
            WHERE doctor_id = NEW.doctor_id AND is_approved = 1
        ),
        total_reviews = (
            SELECT COUNT(*)
            FROM reviews
            WHERE doctor_id = NEW.doctor_id AND is_approved = 1
        )
    WHERE id = NEW.doctor_id;
END$$

DELIMITER ;


-- ============================================================
-- TRIGGER: Appointment complete হলে doctor total_patients বাড়বে
-- ============================================================
DELIMITER $$

CREATE TRIGGER trg_increment_total_patients
AFTER UPDATE ON appointments
FOR EACH ROW
BEGIN
    IF NEW.status = 'completed' AND OLD.status != 'completed' THEN
        UPDATE doctors
        SET total_patients = total_patients + 1
        WHERE id = NEW.doctor_id;
    END IF;
END$$

DELIMITER ;


-- ============================================================
-- SAMPLE SEED DATA (Testing এর জন্য)
-- ============================================================

-- Admin user
INSERT INTO users (name, email, phone, password, role, is_verified, is_active) VALUES
('Admin User', 'admin@mediconnect.com.bd', '01700000000',
 '$2y$12$exampleHashedPasswordHere', 'admin', 1, 1);

-- Sample specialities
INSERT INTO specialities (name, icon) VALUES
('Medicine', 'fa-stethoscope'),
('Cardiology', 'fa-heart'),
('Dermatology', 'fa-allergies'),
('Pediatrics', 'fa-baby'),
('Gynecology', 'fa-venus'),
('Orthopedics', 'fa-bone'),
('Neurology', 'fa-brain'),
('ENT', 'fa-ear'),
('Ophthalmology', 'fa-eye'),
('Psychiatry', 'fa-head-side-brain'),
('Dentistry', 'fa-tooth'),
('Urology', 'fa-kidneys'),
('Gastroenterology', 'fa-stomach'),
('Endocrinology', 'fa-diabetes'),
('Oncology', 'fa-ribbon');


-- ============================================================
-- USEFUL VIEWS (Dashboard কাজে আসবে)
-- ============================================================

-- View: doctor full profile (user + doctor join)
CREATE VIEW vw_doctor_profiles AS
SELECT
    d.id                AS doctor_id,
    u.id                AS user_id,
    u.name,
    u.email,
    u.phone,
    u.avatar,
    u.gender,
    d.speciality,
    d.qualification,
    d.experience_years,
    d.hospital_name,
    d.consultation_fee,
    d.chamber_fee,
    d.rating,
    d.total_reviews,
    d.total_patients,
    d.is_verified,
    d.is_available,
    d.bio
FROM doctors d
JOIN users u ON d.user_id = u.id
WHERE u.is_active = 1;


-- View: today's appointments
CREATE VIEW vw_todays_appointments AS
SELECT
    a.id,
    a.appt_date,
    a.appt_time,
    a.appt_type,
    a.status,
    a.room_id,
    a.serial_number,
    pu.name     AS patient_name,
    pu.phone    AS patient_phone,
    du.name     AS doctor_name,
    d.speciality
FROM appointments a
JOIN users pu ON a.patient_id = pu.id
JOIN doctors d ON a.doctor_id = d.id
JOIN users du ON d.user_id = du.id
WHERE a.appt_date = CURDATE();


-- View: monthly revenue report
CREATE VIEW vw_monthly_revenue AS
SELECT
    DATE_FORMAT(paid_at, '%Y-%m')   AS month,
    COUNT(*)                         AS total_transactions,
    SUM(amount)                      AS gross_revenue,
    SUM(platform_fee)                AS platform_income,
    SUM(doctor_earnings)             AS doctor_payouts
FROM payments
WHERE status = 'paid'
GROUP BY DATE_FORMAT(paid_at, '%Y-%m')
ORDER BY month DESC;

-- ============================================================
-- Fix: payments টেবিলে missing columns যোগ করুন
-- Error: Unknown column 'gateway_note' / 'gateway_ref' / 'updated_at'
-- ============================================================

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS gateway_ref  VARCHAR(200) DEFAULT NULL    COMMENT 'Gateway order/session reference' AFTER gateway_response,
    ADD COLUMN IF NOT EXISTS gateway_note TEXT         DEFAULT NULL    COMMENT 'Failure note from gateway'       AFTER gateway_ref,
    ADD COLUMN IF NOT EXISTS updated_at   DATETIME     DEFAULT NULL    COMMENT 'Last updated timestamp'          AFTER created_at;

-- ============================================================
-- Fix: notifications টেবিলে ভুল link path গুলো ঠিক করুন
-- Run this in phpMyAdmin to fix already-stored wrong links
-- ============================================================

UPDATE notifications SET link = '/app/views/patient/dashboard.php'
WHERE link IN (
    '/patient/dashboard.php',
    '/patient/appointments.php',
    '/patient/prescriptions.php',
    '/patient/history.php',
    '/patient/profile.php'
);

UPDATE notifications SET link = '/app/views/doctor/dashboard.php'
WHERE link IN (
    '/doctor/dashboard.php',
    '/doctor/appointments.php',
    '/doctor/schedule.php'
);

UPDATE notifications SET link = '/app/views/admin/dashboard.php'
WHERE link IN (
    '/admin/dashboard.php',
    '/admin/users.php'
);

-- ============================================================
-- Fix: users টেবিলে remember_token column যোগ করুন
-- ============================================================
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS remember_token VARCHAR(128) DEFAULT NULL COMMENT '"Remember Me" login token';

    // ============================================================
//  rtc_signals TABLE (এটা schema.sql এ যোগ করতে হবে)
// ============================================================

CREATE TABLE rtc_signals (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    room_id     VARCHAR(100)    NOT NULL,
    signal_type ENUM('offer','answer','candidate','chat','bye','end') NOT NULL,
    payload     JSON            NOT NULL,
    sender_role VARCHAR(20)     NOT NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_room_id (room_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


ALTER TABLE prescriptions 
ADD COLUMN status VARCHAR(50) DEFAULT 'active',
ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;