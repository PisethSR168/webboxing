USE hotel_management_db;

-- Required columns for the Manager Hotel module.
-- Run this once in phpMyAdmin before using manager pages.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS hotel_id INT NULL AFTER role,
    ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER phone;

ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER status,
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER description;

CREATE INDEX IF NOT EXISTS idx_users_hotel_role ON users (hotel_id, role);
CREATE INDEX IF NOT EXISTS idx_rooms_hotel ON rooms (hotel_id);

-- Assign one hotel to each manager. Change the IDs below.
-- UPDATE users SET hotel_id = 1 WHERE id = 2 AND LOWER(role) = 'manager';

-- Staff accounts must also be assigned to their working hotel.
-- UPDATE users SET hotel_id = 1 WHERE id = 3 AND LOWER(role) = 'staff';
