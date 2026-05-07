-- ============================================================
--  MediConnect BD — Sample Seed Data
--  File     : database/seed.sql
--  Fixed    : patient_records column নাম ঠিক করা হয়েছে
--             appointments 'type' → 'appt_type' ঠিক করা হয়েছে
--  Run      : mysql -u root -p mediconnect_db < database/seed.sql
--  ⚠️  Production এ এই ফাইল run করবে না!
-- ============================================================

USE mediconnect_db;

-- ============================================================
-- SPECIALITIES
-- ============================================================
INSERT IGNORE INTO specialities (name, icon) VALUES
('হৃদরোগ বিশেষজ্ঞ',     'fa-heart-pulse'),
('চর্মরোগ বিশেষজ্ঞ',    'fa-hand-dots'),
('শিশু বিশেষজ্ঞ',       'fa-baby'),
('নিউরোলজিস্ট',         'fa-brain'),
('অর্থোপেডিক',          'fa-bone'),
('চক্ষু বিশেষজ্ঞ',      'fa-eye'),
('নাক কান গলা',         'fa-ear-listen'),
('দন্ত বিশেষজ্ঞ',       'fa-tooth'),
('মানসিক স্বাস্থ্য',    'fa-head-side-cough'),
('ডায়াবেটিস বিশেষজ্ঞ', 'fa-syringe'),
('গাইনোকোলজিস্ট',       'fa-person-pregnant'),
('জেনারেল ফিজিশিয়ান',  'fa-stethoscope');


-- ============================================================
-- USERS (password সবার জন্য: Test@1234)
-- ============================================================
INSERT INTO users (name, email, phone, password, role, gender, date_of_birth, blood_group, is_active, is_verified) VALUES

('Admin User',          'admin@mediconnect.bd',    '01700000001',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'admin', 'male', '1985-01-15', 'B+', 1, 1),

('ডা. রাহেলা খানম',     'rahela@mediconnect.bd',   '01711111101',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'doctor', 'female', '1980-03-20', 'A+', 1, 1),

('ডা. মাহমুদুল হাসান',  'mahmud@mediconnect.bd',   '01711111102',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'doctor', 'male', '1975-07-10', 'O+', 1, 1),

('ডা. ফারিদা বেগম',     'farida@mediconnect.bd',   '01711111103',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'doctor', 'female', '1982-11-05', 'B-', 1, 1),

('ডা. আরিফ হোসেন',      'arif@mediconnect.bd',     '01711111104',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'doctor', 'male', '1978-09-22', 'AB+', 1, 1),

('ডা. নাজনীন সুলতানা',  'naznin@mediconnect.bd',   '01711111105',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'doctor', 'female', '1983-04-18', 'A-', 1, 1),

('রহিম উদ্দিন',         'rahim@test.com',           '01811111101',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'patient', 'male', '1990-06-15', 'O+', 1, 1),

('করিমা বেগম',          'karima@test.com',          '01811111102',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'patient', 'female', '1995-02-28', 'B+', 1, 1),

('সালেহ আহমেদ',         'saleh@test.com',           '01811111103',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'patient', 'male', '1988-12-01', 'A+', 1, 1),

('মিনা আক্তার',         'mina@test.com',            '01811111104',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
 'patient', 'female', '1993-08-19', 'O-', 1, 1);


-- ============================================================
-- DOCTORS PROFILE
-- ============================================================
INSERT INTO doctors (user_id, bmdc_reg_number, speciality, sub_speciality, qualification,
                     experience_years, hospital_name, hospital_address, consultation_fee,
                     chamber_fee, bio, rating, total_reviews, total_patients, is_verified, is_available) VALUES

(2, 'BMDC-2005-12345', 'হৃদরোগ বিশেষজ্ঞ', 'ইন্টারভেনশনাল কার্ডিওলজি',
 'MBBS (DMC), MD (Cardiology), FACC', 18,
 'ঢাকা মেডিকেল কলেজ হাসপাতাল', 'ঢাকা মেডিকেল কলেজ রোড, ঢাকা-১০০০',
 800.00, 1500.00,
 'বাংলাদেশের একজন অভিজ্ঞ হৃদরোগ বিশেষজ্ঞ।',
 4.80, 245, 1200, 1, 1),

(3, 'BMDC-1999-23456', 'চর্মরোগ বিশেষজ্ঞ', 'Cosmetic Dermatology',
 'MBBS (SSMC), DDV, FCPS (Dermatology)', 24,
 'স্কয়ার হাসপাতাল', 'পান্থপথ, ঢাকা-১২০৫',
 700.00, 1200.00,
 'ত্বক, চুল ও নখের রোগে দীর্ঘ অভিজ্ঞতাসম্পন্ন বিশেষজ্ঞ।',
 4.70, 312, 1850, 1, 1),

(4, 'BMDC-2007-34567', 'শিশু বিশেষজ্ঞ', 'Neonatology',
 'MBBS (CMC), DCH, FCPS (Paediatrics)', 16,
 'বঙ্গবন্ধু শেখ মুজিব মেডিকেল বিশ্ববিদ্যালয়', 'শাহবাগ, ঢাকা-১০০০',
 600.00, 1000.00,
 'শিশুদের স্বাস্থ্যসেবায় নিবেদিত একজন অভিজ্ঞ শিশু বিশেষজ্ঞ।',
 4.90, 189, 980, 1, 1),

(5, 'BMDC-2002-45678', 'নিউরোলজিস্ট', 'Stroke & Epilepsy',
 'MBBS (NIMCH), MD (Neurology)', 21,
 'ন্যাশনাল ইনস্টিটিউট অব নিউরোসায়েন্স', 'আগারগাঁও, ঢাকা-১২০৭',
 900.00, 1800.00,
 'মস্তিষ্ক ও স্নায়ুতন্ত্রের জটিল রোগের চিকিৎসায় বিশেষজ্ঞ।',
 4.60, 156, 720, 1, 1),

(6, 'BMDC-2008-56789', 'গাইনোকোলজিস্ট', 'High Risk Pregnancy',
 'MBBS, FCPS (Obs & Gynae), DGO', 15,
 'এভার কেয়ার হাসপাতাল', 'বসুন্ধরা, ঢাকা-১২২৯',
 750.00, 1400.00,
 'মহিলাদের স্বাস্থ্যসেবা ও প্রসূতি বিভাগে অভিজ্ঞ বিশেষজ্ঞ চিকিৎসক।',
 4.85, 278, 1100, 1, 1);


-- ============================================================
-- DOCTOR SCHEDULES
-- ============================================================
INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time, slot_duration, max_patients, is_active) VALUES
(1, 'Saturday',  '09:00:00', '13:00:00', 15, 16, 1),
(1, 'Monday',    '09:00:00', '13:00:00', 15, 16, 1),
(1, 'Wednesday', '14:00:00', '18:00:00', 15, 16, 1),

(2, 'Sunday',    '10:00:00', '14:00:00', 20, 12, 1),
(2, 'Tuesday',   '10:00:00', '14:00:00', 20, 12, 1),
(2, 'Thursday',  '15:00:00', '19:00:00', 20, 12, 1),

(3, 'Saturday',  '14:00:00', '18:00:00', 15, 16, 1),
(3, 'Sunday',    '09:00:00', '13:00:00', 15, 16, 1),
(3, 'Wednesday', '09:00:00', '13:00:00', 15, 16, 1),

(4, 'Monday',    '14:00:00', '18:00:00', 30, 8,  1),
(4, 'Thursday',  '09:00:00', '13:00:00', 30, 8,  1),

(5, 'Saturday',  '10:00:00', '14:00:00', 20, 12, 1),
(5, 'Tuesday',   '14:00:00', '18:00:00', 20, 12, 1),
(5, 'Sunday',    '14:00:00', '18:00:00', 20, 12, 1);


-- ============================================================
-- PATIENT RECORDS
-- ✅ FIX: column নাম ঠিক করা হয়েছে
--   chronic_conditions → chronic_diseases
--   current_medications → current_meds
-- ============================================================
INSERT INTO patient_records (patient_id, allergies, chronic_diseases, current_meds) VALUES
(7, 'পেনিসিলিন',   'ডায়াবেটিস, উচ্চ রক্তচাপ', 'মেটফর্মিন ৫০০ মিগ্রা'),
(8, NULL,           NULL,                         NULL),
(9, 'সালফা ড্রাগ', 'অ্যাজমা',                   'সালবুটামল ইনহেলার'),
(10, NULL,          'থাইরয়েড',                   'থাইরক্সিন ৫০ মিগ্রা');


-- ============================================================
-- APPOINTMENTS
-- ✅ FIX: column নাম 'type' → 'appt_type'
-- ============================================================
INSERT INTO appointments (patient_id, doctor_id, appt_date, appt_time, appt_type, status, chief_complaint, room_id) VALUES
(7, 1, DATE_SUB(CURDATE(), INTERVAL 10 DAY), '10:00:00', 'online',    'completed', 'বুকে ব্যথা ও শ্বাসকষ্ট',     CONCAT('mc_room_', FLOOR(RAND()*1000000))),
(8, 3, DATE_SUB(CURDATE(), INTERVAL 7 DAY),  '11:00:00', 'online',    'completed', 'শিশুর জ্বর ও সর্দি',         CONCAT('mc_room_', FLOOR(RAND()*1000000))),
(9, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY),  '10:30:00', 'in_person', 'completed', 'ত্বকে র‍্যাশ ও চুলকানি',    NULL),
(10, 5, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '14:00:00', 'online',    'completed', 'মাসিকের সমস্যা',              CONCAT('mc_room_', FLOOR(RAND()*1000000))),
(7, 4, DATE_ADD(CURDATE(), INTERVAL 2 DAY),  '14:00:00', 'online',    'confirmed', 'মাথাব্যথা ও মাথা ঘোরা',      CONCAT('mc_room_', FLOOR(RAND()*1000000))),
(8, 1, DATE_ADD(CURDATE(), INTERVAL 3 DAY),  '09:00:00', 'online',    'pending',   'হার্টের চেকআপ',               CONCAT('mc_room_', FLOOR(RAND()*1000000))),
(9, 3, DATE_ADD(CURDATE(), INTERVAL 5 DAY),  '14:00:00', 'online',    'confirmed', 'বাচ্চার টিকার সময়সূচি',      CONCAT('mc_room_', FLOOR(RAND()*1000000))),
(10, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:30:00', 'in_person', 'confirmed', 'নতুন ত্বকের সমস্যা',         NULL);


-- ============================================================
-- PAYMENTS
-- ✅ FIX: column নাম 'method' → 'payment_method'
-- ============================================================
INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, platform_fee, doctor_earnings, payment_method, transaction_id, status, paid_at) VALUES
(1, 7, 1, 800.00, 80.00, 720.00, 'bkash',  'TXN2024010001', 'paid',    DATE_SUB(NOW(), INTERVAL 10 DAY)),
(2, 8, 3, 600.00, 60.00, 540.00, 'bkash',  'TXN2024010002', 'paid',    DATE_SUB(NOW(), INTERVAL 7 DAY)),
(3, 9, 2, 700.00, 70.00, 630.00, 'cash',   'TXN2024010003', 'paid',    DATE_SUB(NOW(), INTERVAL 5 DAY)),
(4, 10, 5, 750.00, 75.00, 675.00, 'nagad', 'TXN2024010004', 'paid',    DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5, 7, 4, 900.00, 90.00, 810.00, 'bkash',  NULL,            'pending', NULL),
(6, 8, 1, 800.00, 80.00, 720.00, 'card',   NULL,            'pending', NULL);


-- ============================================================
-- PRESCRIPTIONS
-- ============================================================
INSERT INTO prescriptions (appointment_id, patient_id, doctor_id, diagnosis, medicines, advice, follow_up_date) VALUES
(1, 7, 1, 'স্টেবল এনজাইনা পেক্টোরিস',
 '[{"name":"ইসোসরবাইড মনোনাইট্রেট","dose":"20mg","frequency":"দিনে ২বার","duration":"৩০ দিন","timing":"সকালে ও রাতে খাওয়ার পর"},{"name":"অ্যাটোরভাস্টাটিন","dose":"40mg","frequency":"দিনে ১বার","duration":"৩০ দিন","timing":"রাতে ঘুমানোর আগে"},{"name":"অ্যাসপিরিন","dose":"75mg","frequency":"দিনে ১বার","duration":"চলমান","timing":"সকালে খাওয়ার পর"}]',
 'নিয়মিত ব্যায়াম করুন। চর্বিজাতীয় খাবার এড়িয়ে চলুন। লবণ কম খান।',
 DATE_ADD(CURDATE(), INTERVAL 30 DAY)),

(2, 8, 3, 'আপার রেসপিরেটরি ট্র্যাক্ট ইনফেকশন',
 '[{"name":"প্যারাসিটামল","dose":"250mg syrup","frequency":"৬ ঘণ্টা পর পর","duration":"৫ দিন","timing":"জ্বর ১০০°F এর বেশি হলে"},{"name":"সিট্রিজিন","dose":"5mg syrup","frequency":"রাতে ১বার","duration":"৭ দিন","timing":"ঘুমানোর আগে"}]',
 'প্রচুর পানি পান করান। বিশ্রামে রাখুন।',
 NULL),

(3, 9, 2, 'কন্টাক্ট ডার্মাটাইটিস',
 '[{"name":"হাইড্রোকর্টিসোন ক্রিম","dose":"১% ক্রিম","frequency":"দিনে ২বার","duration":"১৪ দিন","timing":"আক্রান্ত স্থানে লাগান"},{"name":"সেটিরিজিন","dose":"10mg","frequency":"দিনে ১বার","duration":"১৪ দিন","timing":"রাতে"}]',
 'আক্রান্ত স্থানে সাবান ব্যবহার করবেন না। সুতির কাপড় পড়ুন।',
 DATE_ADD(CURDATE(), INTERVAL 14 DAY)),

(4, 10, 5, 'পলিসিস্টিক ওভারিয়ান সিন্ড্রোম (PCOS)',
 '[{"name":"মেটফর্মিন","dose":"500mg","frequency":"দিনে ২বার","duration":"৩ মাস","timing":"খাওয়ার সাথে"},{"name":"ভিটামিন ডি৩","dose":"1000 IU","frequency":"দিনে ১বার","duration":"৩ মাস","timing":"খাওয়ার পর"}]',
 'ওজন নিয়ন্ত্রণে রাখুন। নিয়মিত হাঁটুন।',
 DATE_ADD(CURDATE(), INTERVAL 60 DAY));


-- ============================================================
-- REVIEWS
-- ============================================================
INSERT INTO reviews (patient_id, doctor_id, appt_id, rating, comment, is_approved) VALUES
(7, 1, 1, 5, 'অসাধারণ ডাক্তার। অনেক সময় নিয়ে বুঝিয়ে বললেন। ওষুধের পর এখন অনেক ভালো আছি।', 1),
(8, 3, 2, 5, 'বাচ্চার ডাক্তার হিসেবে সেরা। অনেক ধৈর্য ধরে দেখলেন।', 1),
(9, 2, 3, 4, 'ভালো ডাক্তার। তবে appointment পেতে অনেকক্ষণ অপেক্ষা করতে হলো।', 1),
(10, 5, 4, 5, 'খুব ভালো। সব বিষয় বিস্তারিত ব্যাখ্যা করলেন। ধন্যবাদ।', 1);


-- ============================================================
-- NOTIFICATIONS
-- ============================================================
INSERT INTO notifications (user_id, title, message, type, is_read) VALUES
(7,  'Appointment Confirmed ✅', 'ডা. আরিফ হোসেন এর সাথে আপনার appointment নিশ্চিত হয়েছে।', 'appointment', 0),
(2,  'নতুন Appointment Request', 'করিমা বেগম আপনার কাছে একটি appointment চেয়েছেন।', 'appointment', 0),
(7,  'Payment Successful 💚', 'bKash এর মাধ্যমে ৮০০ টাকার পেমেন্ট সফল। TXN: TXN2024010001', 'payment', 1),
(2,  'নতুন Review ⭐⭐⭐⭐⭐', 'রহিম উদ্দিন আপনাকে 5 স্টার রেটিং দিয়েছেন।', 'system', 0);


SELECT 'Seed data inserted successfully!' AS message;
SELECT CONCAT('Users: ', COUNT(*)) AS info FROM users;
SELECT CONCAT('Doctors: ', COUNT(*)) AS info FROM doctors;
SELECT CONCAT('Appointments: ', COUNT(*)) AS info FROM appointments;
SELECT CONCAT('Prescriptions: ', COUNT(*)) AS info FROM prescriptions;