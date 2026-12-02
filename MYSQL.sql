CREATE DATABASE IF NOT EXISTS campus_clinic_queue
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE campus_clinic_queue;

CREATE TABLE users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  staff_or_student_id VARCHAR(40) NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  phone_number VARCHAR(25) NOT NULL,
  role ENUM('STUDENT', 'RECEPTION', 'CLINICIAN') NOT NULL DEFAULT 'STUDENT',
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE clinician_schedules (
  schedule_id INT AUTO_INCREMENT PRIMARY KEY,
  clinician_id INT NOT NULL,
  shift_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  slot_duration_mins INT NOT NULL DEFAULT 15,
  max_slots INT NOT NULL DEFAULT 20,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_schedule_clinician
    FOREIGN KEY (clinician_id) REFERENCES users(user_id)
    ON DELETE CASCADE,
  UNIQUE KEY uq_clinician_shift (clinician_id, shift_date, start_time)
);

CREATE TABLE appointments (
  appointment_id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  schedule_id INT NOT NULL,
  queue_token VARCHAR(20) NOT NULL,
  visit_type ENUM('GENERAL', 'FOLLOW_UP', 'URGENT_WALKIN') NOT NULL DEFAULT 'GENERAL',
  status ENUM('BOOKED', 'CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED', 'CANCELLED', 'NO_SHOW')
    NOT NULL DEFAULT 'BOOKED',
  booked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  checked_in_at TIMESTAMP NULL DEFAULT NULL,
  CONSTRAINT fk_appt_student
    FOREIGN KEY (student_id) REFERENCES users(user_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_appt_schedule
    FOREIGN KEY (schedule_id) REFERENCES clinician_schedules(schedule_id)
    ON DELETE CASCADE,
  UNIQUE KEY uq_schedule_token (schedule_id, queue_token)
);

CREATE TABLE consultation_records (
  record_id INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT NOT NULL UNIQUE,
  clinician_id INT NOT NULL,
  summary_notes TEXT,
  referral_needed TINYINT(1) NOT NULL DEFAULT 0,
  completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_consult_appt
    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_consult_clinician
    FOREIGN KEY (clinician_id) REFERENCES users(user_id)
    ON DELETE RESTRICT
);

CREATE TABLE notification_logs (
  log_id INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT NOT NULL,
  channel ENUM('SMS', 'EMAIL') NOT NULL DEFAULT 'SMS',
  message_body VARCHAR(320) NOT NULL,
  provider_status VARCHAR(60) NOT NULL,
  sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_appt
    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id)
    ON DELETE CASCADE
);