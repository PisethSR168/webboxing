-- Hotel Reservation System database (MariaDB 10.4+ / MySQL 8+)
-- WARNING: Clean-install SQL. Back up existing data first; it removes these tables.
CREATE DATABASE IF NOT EXISTS hotel_management_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotel_management_db;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS reviews, payments, reservations, rooms, room_types, users, hotels;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE hotels (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, address VARCHAR(255) NULL, city VARCHAR(100) NULL, phone VARCHAR(30) NULL, email VARCHAR(150) NULL, website VARCHAR(255) NULL, logo_url VARCHAR(255) NULL, image VARCHAR(255) NULL, description TEXT NULL, rating DECIMAL(2,1) NOT NULL DEFAULT 5.0, status ENUM('active','inactive') NOT NULL DEFAULT 'active', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_hotels_status(status), INDEX idx_hotels_city(city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(150) NOT NULL, phone VARCHAR(30) NULL, password VARCHAR(255) NOT NULL, role ENUM('admin','manager','staff','user') NOT NULL DEFAULT 'user', hotel_id INT UNSIGNED NULL, status ENUM('active','inactive') NOT NULL DEFAULT 'active', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_users_email(email), INDEX idx_users_role_hotel(role,hotel_id), CONSTRAINT fk_users_hotel FOREIGN KEY(hotel_id) REFERENCES hotels(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_types (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, hotel_id INT UNSIGNED NOT NULL, name VARCHAR(100) NOT NULL, description TEXT NULL, base_price DECIMAL(12,2) NOT NULL DEFAULT 0.00, capacity TINYINT UNSIGNED NOT NULL DEFAULT 1,
 UNIQUE KEY uq_room_types_hotel_name(hotel_id,name), CONSTRAINT fk_room_types_hotel FOREIGN KEY(hotel_id) REFERENCES hotels(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rooms (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, hotel_id INT UNSIGNED NOT NULL, room_number VARCHAR(50) NOT NULL, room_type VARCHAR(100) NOT NULL, price DECIMAL(12,2) NOT NULL DEFAULT 0.00, capacity TINYINT UNSIGNED NOT NULL DEFAULT 1, status ENUM('available','booked','occupied','maintenance','inactive') NOT NULL DEFAULT 'available', description TEXT NULL, image VARCHAR(255) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_rooms_hotel_number(hotel_id,room_number), INDEX idx_rooms_hotel_status(hotel_id,status), CONSTRAINT fk_rooms_hotel FOREIGN KEY(hotel_id) REFERENCES hotels(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, room_id INT UNSIGNED NOT NULL, check_in DATE NOT NULL, check_out DATE NOT NULL, adults TINYINT UNSIGNED NOT NULL DEFAULT 1, children TINYINT UNSIGNED NOT NULL DEFAULT 0, status ENUM('pending','confirmed','checked_in','checked_out','cancelled') NOT NULL DEFAULT 'pending', total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00, notes TEXT NULL, payment_status ENUM('unpaid','pending','paid','failed','cancelled') NOT NULL DEFAULT 'unpaid', payment_method VARCHAR(30) NULL, transaction_id VARCHAR(150) NULL, paid_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_reservation_room_dates(room_id,check_in,check_out), INDEX idx_reservation_user(user_id), INDEX idx_reservation_status(status,payment_status), CONSTRAINT fk_reservations_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE, CONSTRAINT fk_reservations_room FOREIGN KEY(room_id) REFERENCES rooms(id) ON UPDATE CASCADE, CONSTRAINT chk_reservation_dates CHECK(check_out > check_in)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reservation_id INT UNSIGNED NOT NULL, transaction_id VARCHAR(100) NOT NULL, amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'USD', provider ENUM('aba','acleda','wing','bakong','cash') NOT NULL DEFAULT 'bakong', qr_code LONGTEXT NULL, qr_payload LONGTEXT NULL, qr_md5 CHAR(32) NULL, deeplink TEXT NULL, provider_transaction_id VARCHAR(150) NULL, apv VARCHAR(50) NULL, status ENUM('pending','paid','failed','expired','cancelled') NOT NULL DEFAULT 'pending', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, paid_at DATETIME NULL,
 UNIQUE KEY uq_payment_transaction(transaction_id), INDEX idx_payment_reservation(reservation_id), INDEX idx_payment_status_created(status,created_at), CONSTRAINT fk_payments_reservation FOREIGN KEY(reservation_id) REFERENCES reservations(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reviews (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reservation_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL, comment TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_review_reservation(reservation_id), INDEX idx_review_user(user_id), CONSTRAINT fk_reviews_reservation FOREIGN KEY(reservation_id) REFERENCES reservations(id) ON DELETE CASCADE, CONSTRAINT fk_reviews_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT chk_review_rating CHECK(rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default account: admin@gmail.com / password
INSERT INTO users(name,email,password,role,status) VALUES ('Admin','admin@gmail.com','$2y$10$kPJgC0vgxq/ZD2VSdUuYvuB9akzRrY/9KfsAr1A9zFK5IUmWXLjaG','admin','active');
