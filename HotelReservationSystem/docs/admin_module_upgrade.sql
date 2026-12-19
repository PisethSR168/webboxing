-- Safe upgrade for an existing hotel_management_db installation.
-- Run this in phpMyAdmin BEFORE using Admin > Hotels > Add Hotel.
USE hotel_management_db;

ALTER TABLE hotels
    ADD COLUMN IF NOT EXISTS address VARCHAR(255) NULL AFTER name,
    ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL AFTER address,
    ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER image;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS hotel_id INT UNSIGNED NULL AFTER role,
    ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER hotel_id;

ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS room_type VARCHAR(100) NOT NULL DEFAULT 'Standard' AFTER room_number,
    ADD COLUMN IF NOT EXISTS price DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER room_type,
    ADD COLUMN IF NOT EXISTS capacity TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER price,
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER status;

CREATE INDEX IF NOT EXISTS idx_users_hotel_role ON users (hotel_id, role);
CREATE INDEX IF NOT EXISTS idx_rooms_hotel_number ON rooms (hotel_id, room_number);

-- Speeds up calendar availability checks, reports and payment history.
CREATE INDEX IF NOT EXISTS idx_reservations_created_status ON reservations (created_at, status);
CREATE INDEX IF NOT EXISTS idx_payments_provider_status ON payments (provider, status, created_at);

-- Optional only if your tables do not already have these foreign keys:
-- ALTER TABLE users ADD CONSTRAINT fk_users_hotel FOREIGN KEY (hotel_id) REFERENCES hotels(id) ON DELETE SET NULL;
