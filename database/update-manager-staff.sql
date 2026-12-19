-- We Booking · database update for the manager/staff panel upgrade
-- (hotel edit, profile photo, dashboard charts, report downloads, faster queries)
--
-- HOW TO USE: back up first, select your database in phpMyAdmin, then Import/Run this file.
-- Safe to run more than once (uses IF NOT EXISTS). Needs MariaDB 10.1+ (XAMPP default).
-- It never deletes or rewrites existing rows.
SET NAMES utf8mb4;

-- 1) Hotels: fields edited by admin/manager on "Hotel info", plus logo ------------------
ALTER TABLE `hotels`
  ADD COLUMN IF NOT EXISTS `city`        varchar(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `address`     varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `phone`       varchar(30)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `email`       varchar(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `website`     varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `description` text         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `rating`      decimal(2,1) NOT NULL DEFAULT 5.0,
  ADD COLUMN IF NOT EXISTS `image`       varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `status`      enum('active','inactive') NOT NULL DEFAULT 'active',
  ADD COLUMN IF NOT EXISTS `updated_at`  timestamp NULL DEFAULT NULL ON UPDATE current_timestamp();

-- 2) Users: hotel assignment (manager/staff) and profile photo ---------------------------
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `phone`      varchar(30)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `hotel_id`   int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `avatar_url` varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `status`     enum('active','inactive') NOT NULL DEFAULT 'active';

-- 3) Rooms: photo + description used by "Add room" (admin and manager) -------------------
ALTER TABLE `rooms`
  ADD COLUMN IF NOT EXISTS `description` text         DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `image`       varchar(255) DEFAULT NULL;

-- 4) Reservations / payments: columns read by dashboards and report downloads ------------
ALTER TABLE `reservations`
  ADD COLUMN IF NOT EXISTS `payment_status`  enum('unpaid','pending','paid','failed','cancelled') NOT NULL DEFAULT 'unpaid',
  ADD COLUMN IF NOT EXISTS `payment_method`  varchar(30)  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `transaction_id`  varchar(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `paid_at`         datetime     DEFAULT NULL;

ALTER TABLE `payments`
  ADD COLUMN IF NOT EXISTS `account_number` varchar(30) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `paid_at`        datetime    DEFAULT NULL;

-- 5) Indexes: make per-hotel dashboards, charts and CSV reports fast ---------------------
CREATE INDEX IF NOT EXISTS `idx_users_role_hotel`        ON `users`        (`role`, `hotel_id`);
CREATE INDEX IF NOT EXISTS `idx_rooms_hotel_status`      ON `rooms`        (`hotel_id`, `status`);
CREATE INDEX IF NOT EXISTS `idx_reservation_created`     ON `reservations` (`created_at`);
CREATE INDEX IF NOT EXISTS `idx_reservation_checkin`     ON `reservations` (`check_in`);
CREATE INDEX IF NOT EXISTS `idx_reservation_checkout`    ON `reservations` (`check_out`);
CREATE INDEX IF NOT EXISTS `idx_payment_created`         ON `payments`     (`created_at`);
CREATE INDEX IF NOT EXISTS `idx_payment_paid_at`         ON `payments`     (`status`, `paid_at`);

-- 6) Check: every manager and staff account MUST belong to a hotel -----------------------
-- Rows returned here cannot open the manager/staff panel ("No hotel has been assigned").
-- Fix them in Admin > Managers / Staff, or with:
--   UPDATE users SET hotel_id = <hotel id> WHERE id = <user id>;
SELECT id, name, email, role
FROM users
WHERE LOWER(role) IN ('manager','staff') AND (hotel_id IS NULL OR hotel_id = 0);

-- Optional (only if your `users.role` column does not accept 'manager'/'staff' yet):
-- ALTER TABLE `users` MODIFY `role` enum('admin','manager','staff','user') NOT NULL DEFAULT 'user';
--
-- Note: the app works with either password column name (`password` or `password_hash`);
-- you do not need to rename it.
