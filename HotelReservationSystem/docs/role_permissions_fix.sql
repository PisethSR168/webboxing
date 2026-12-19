USE hotel_management_db;

/* Role Permissions database fix for MariaDB 10.4 / phpMyAdmin. */

/* 1. A manager/staff member must belong to one hotel. */
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS hotel_id INT UNSIGNED NULL AFTER role,
    ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER hotel_id;

/* 2. Room status used by Admin / Manager / Staff. */
ALTER TABLE rooms
    MODIFY COLUMN status
    ENUM('available','booked','occupied','maintenance','inactive')
    NOT NULL DEFAULT 'available';

/* 3. Optional but required by Manager Room CRUD if missing. */
ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER status,
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER description;

/* 4. Needed by Staff payment confirmation. */
ALTER TABLE reservations
    ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid','pending','paid','failed','cancelled') NOT NULL DEFAULT 'unpaid',
    ADD COLUMN IF NOT EXISTS paid_at DATETIME NULL;

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS paid_at DATETIME NULL;

/* Assign hotel to your existing accounts. Change hotel_id if needed. */
UPDATE users SET hotel_id = 1, status = 'active'
WHERE id = 3 AND LOWER(role) = 'manager';

UPDATE users SET hotel_id = 1, status = 'active'
WHERE id = 4 AND LOWER(role) = 'staff';

/* Check the result. */
SELECT id, name, email, role, hotel_id, status
FROM users
ORDER BY id;
