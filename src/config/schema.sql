CREATE DATABASE IF NOT EXISTS campus_clinic CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_clinic;

CREATE TABLE IF NOT EXISTS queue_sequences (
    queue_date DATE PRIMARY KEY,
    last_number INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token VARCHAR(16) NOT NULL,
    queue_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    student_name VARCHAR(120) NOT NULL,
    student_id VARCHAR(40) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('BOOKED','CHECKED_IN','IN_CONSULTATION','COMPLETED','CANCELLED','NO_SHOW') NOT NULL DEFAULT 'BOOKED',
    is_walk_in TINYINT(1) NOT NULL DEFAULT 0,
    consultation_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_daily_token (queue_date, token),
    KEY idx_queue_status (queue_date, status, appointment_time),
    KEY idx_slot_capacity (queue_date, is_walk_in, appointment_time, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sms_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_id BIGINT UNSIGNED NOT NULL,
    notification_type ENUM('BOOKING_CONFIRMATION','NEAR_TURN') NOT NULL,
    delivery_status ENUM('SENT','FAILED') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_appointment_notification (appointment_id, notification_type),
    CONSTRAINT fk_sms_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB;
