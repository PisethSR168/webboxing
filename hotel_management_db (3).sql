-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 18, 2026 at 04:21 PM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hotel_management_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `api_sessions`
--

CREATE TABLE `api_sessions` (
  `token_hash` char(64) NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `api_sessions`
--

INSERT INTO `api_sessions` (`token_hash`, `user_id`, `expires_at`, `created_at`) VALUES
('07ffd5a707c78d83a4d8273a1692fcea75f719cb16282b8223e8b46d677cee0e', 5, '2026-12-18 12:17:39', '2026-12-17 12:17:39'),
('780769237a0e68f245e9ecd2d36edb262bbab60a6839d5a5c7e2efdd294dc35d', 5, '2026-12-18 23:41:53', '2026-12-17 23:41:53');

-- --------------------------------------------------------

--
-- Table structure for table `booking_requests`
--

CREATE TABLE `booking_requests` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `request_key` varchar(80) NOT NULL,
  `reservation_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `booking_requests`
--

INSERT INTO `booking_requests` (`user_id`, `request_key`, `reservation_id`) VALUES
(5, '2c25202a-7a2e-4f1f-bd0c-9fbf26d8a2d5', 9),
(5, 'b5772695-31ca-4ebb-996e-2099003faf20', 10),
(5, '51e92fe6-4ed6-4eb2-acc6-44d70d8972db', 11),
(5, 'fd4ee57b-a351-4bd0-b153-4dfcc534d22a', 12),
(5, '69c3fe1d-fb40-42df-b89f-ae72bbe11591', 13),
(5, '625491ad-be23-46d1-9ae8-807273e7a8f6', 15),
(5, 'b43fc2f1-3697-4cbf-a242-f1c218c52985', 18),
(5, '556706c7-1a79-4804-b8fe-eeaf60cf11c0', 20),
(5, '3a6546b0-747b-4913-9100-0c96e8cff26a', 21);

-- --------------------------------------------------------

--
-- Table structure for table `favorites`
--

CREATE TABLE `favorites` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `hotel_id` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `favorites`
--

INSERT INTO `favorites` (`user_id`, `hotel_id`, `created_at`) VALUES
(5, 1, '2026-10-26 18:18:44');

-- --------------------------------------------------------

--
-- Table structure for table `hotels`
--

CREATE TABLE `hotels` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `logo_url` varchar(255) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `rating` decimal(2,1) NOT NULL DEFAULT 5.0,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `hotels`
--

INSERT INTO `hotels` (`id`, `name`, `address`, `city`, `phone`, `email`, `website`, `logo_url`, `image`, `description`, `rating`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Savanna Phum', '7Makara, Salakamreuk, Siem Reap', NULL, '1234567', 'chhoysoya@gmail.com', NULL, NULL, 'hotel_3072f72602df37d0956b.png', NULL, 5.0, 'active', '2026-09-07 01:26:51', '2026-12-18 15:06:31'),
(2, 'Dream Land Hotel', '6Rd,Salakamreuk,Siem Reap,Siem Reap,', NULL, '123456', 'chanun@gmail.com', NULL, NULL, 'hotel_42e303a84ef0c1bc27df.png', NULL, 5.0, 'active', '2026-09-07 06:39:15', '2026-12-18 15:06:12'),
(5, 'The River Side', 'Phnom Penh', NULL, '123456', 'chhoysoya1@gmail.com', NULL, NULL, 'hotel_f0d4ab44138bbff3b7a4.png', NULL, 5.0, 'active', '2026-12-18 15:04:55', NULL),
(6, 'Siem Reap Angkor Hotel', 'Siem Reap', NULL, '2345', 'xx@gmail.com', NULL, NULL, 'hotel_bc7f094d0b61c0cbdf3c.png', NULL, 5.0, 'active', '2026-12-18 15:15:31', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `login_limits`
--

CREATE TABLE `login_limits` (
  `key_hash` char(64) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `window_started` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `event_key` varchar(150) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `reservation_id` int(10) UNSIGNED DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `event_key`, `title`, `message`, `reservation_id`, `read_at`, `created_at`) VALUES
(1, 5, 'booking:9:pending', 'Booking submitted', 'Reservation #9 is waiting for payment review.', 9, '2026-10-26 19:06:43', '2026-10-26 18:28:11'),
(2, 2, 'desk:booking:9', 'New booking', 'Reservation #9 has been submitted.', 9, NULL, '2026-10-26 18:28:11'),
(3, 3, 'desk:booking:9', 'New booking', 'Reservation #9 has been submitted.', 9, NULL, '2026-10-26 18:28:11'),
(4, 5, 'booking:10:pending', 'Booking submitted', 'Reservation #10 is waiting for payment review.', 10, NULL, '2026-10-26 19:54:56'),
(5, 2, 'desk:booking:10', 'New booking', 'Reservation #10 has been submitted.', 10, NULL, '2026-10-26 19:54:56'),
(6, 3, 'desk:booking:10', 'New booking', 'Reservation #10 has been submitted.', 10, NULL, '2026-10-26 19:54:56'),
(7, 2, 'desk:payment:2', 'Payment review needed', 'Verify bank payment for reservation #10.', 10, NULL, '2026-10-26 19:55:13'),
(8, 3, 'desk:payment:2', 'Payment review needed', 'Verify bank payment for reservation #10.', 10, NULL, '2026-10-26 19:55:13'),
(9, 5, 'booking:6:cancelled', 'Booking cancelled', 'Reservation #6 is now cancelled.', 6, NULL, '2026-10-26 20:28:32'),
(10, 5, 'booking:11:pending', 'Booking submitted', 'Reservation #11 is waiting for payment review.', 11, NULL, '2026-10-26 20:34:44'),
(11, 6, 'desk:booking:11', 'New booking', 'Reservation #11 has been submitted.', 11, NULL, '2026-10-26 20:34:44'),
(12, 7, 'desk:booking:11', 'New booking', 'Reservation #11 has been submitted.', 11, NULL, '2026-10-26 20:34:44'),
(13, 6, 'desk:payment:3', 'Payment review needed', 'Verify bank payment for reservation #11.', 11, NULL, '2026-10-26 20:34:53'),
(14, 7, 'desk:payment:3', 'Payment review needed', 'Verify bank payment for reservation #11.', 11, NULL, '2026-10-26 20:34:53'),
(15, 5, 'payment:3:paid', 'Payment paid', 'Payment for reservation #11 is paid.', 11, NULL, '2026-11-02 19:23:22'),
(16, 5, 'booking:12:pending', 'Booking submitted', 'Reservation #12 is waiting for payment review.', 12, NULL, '2026-11-19 00:35:31'),
(17, 6, 'desk:booking:12', 'New booking', 'Reservation #12 has been submitted.', 12, NULL, '2026-11-19 00:35:31'),
(18, 7, 'desk:booking:12', 'New booking', 'Reservation #12 has been submitted.', 12, NULL, '2026-11-19 00:35:31'),
(19, 6, 'desk:payment:4', 'Payment review needed', 'Verify bank payment for reservation #12.', 12, NULL, '2026-11-19 00:36:08'),
(20, 7, 'desk:payment:4', 'Payment review needed', 'Verify bank payment for reservation #12.', 12, NULL, '2026-11-19 00:36:08'),
(21, 5, 'booking:13:pending', 'Booking submitted', 'Reservation #13 is waiting for payment review.', 13, NULL, '2026-11-19 01:51:45'),
(22, 6, 'desk:booking:13', 'New booking', 'Reservation #13 has been submitted.', 13, NULL, '2026-11-19 01:51:45'),
(23, 7, 'desk:booking:13', 'New booking', 'Reservation #13 has been submitted.', 13, NULL, '2026-11-19 01:51:45'),
(24, 6, 'desk:payment:5', 'Payment review needed', 'Verify bank payment for reservation #13.', 13, NULL, '2026-11-19 01:52:07'),
(25, 7, 'desk:payment:5', 'Payment review needed', 'Verify bank payment for reservation #13.', 13, NULL, '2026-11-19 01:52:07'),
(26, 5, 'booking:13:cancelled', 'Booking cancelled', 'Reservation #13 is now cancelled.', 13, NULL, '2026-11-19 01:54:09'),
(27, 7, 'booking:14:pending', 'Booking submitted', 'Reservation #14 is waiting for payment review.', 14, NULL, '2026-12-08 19:37:54'),
(28, 6, 'desk:booking:14', 'New booking', 'A guest booked reservation #14.', 14, NULL, '2026-12-08 19:37:54'),
(29, 7, 'desk:booking:14', 'New booking', 'A guest booked reservation #14.', 14, NULL, '2026-12-08 19:37:54'),
(30, 6, 'desk:payment:6', 'Payment review needed', 'Check bank payment for reservation #14.', 14, NULL, '2026-12-08 19:38:31'),
(31, 7, 'desk:payment:6', 'Payment review needed', 'Check bank payment for reservation #14.', 14, NULL, '2026-12-08 19:38:31'),
(32, 5, 'booking:15:pending', 'Booking submitted', 'Reservation #15 is waiting for payment review.', 15, NULL, '2026-12-09 20:29:54'),
(33, 2, 'desk:booking:15', 'New booking', 'Reservation #15 has been submitted.', 15, NULL, '2026-12-09 20:29:54'),
(34, 3, 'desk:booking:15', 'New booking', 'Reservation #15 has been submitted.', 15, NULL, '2026-12-09 20:29:54'),
(35, 5, 'booking:16:pending', 'Booking submitted', 'Reservation #16 is waiting for payment review.', 16, NULL, '2026-12-15 20:07:47'),
(36, 2, 'desk:booking:16', 'New booking', 'A guest booked reservation #16.', 16, NULL, '2026-12-15 20:07:47'),
(37, 3, 'desk:booking:16', 'New booking', 'A guest booked reservation #16.', 16, NULL, '2026-12-15 20:07:47'),
(38, 2, 'desk:payment:7', 'Payment review needed', 'Check bank payment for reservation #16.', 16, NULL, '2026-12-15 20:08:21'),
(39, 3, 'desk:payment:7', 'Payment review needed', 'Check bank payment for reservation #16.', 16, NULL, '2026-12-15 20:08:21'),
(40, 5, 'booking:17:pending', 'Booking submitted', 'Reservation #17 is waiting for payment review.', 17, NULL, '2026-12-15 20:25:22'),
(41, 6, 'desk:booking:17', 'New booking', 'A guest booked reservation #17.', 17, NULL, '2026-12-15 20:25:22'),
(42, 7, 'desk:booking:17', 'New booking', 'A guest booked reservation #17.', 17, NULL, '2026-12-15 20:25:22'),
(43, 5, 'booking:18:pending', 'Booking submitted', 'Reservation #18 is waiting for payment review.', 18, '2026-12-17 12:31:10', '2026-12-17 12:26:12'),
(44, 6, 'desk:booking:18', 'New booking', 'Reservation #18 has been submitted.', 18, NULL, '2026-12-17 12:26:12'),
(45, 7, 'desk:booking:18', 'New booking', 'Reservation #18 has been submitted.', 18, NULL, '2026-12-17 12:26:12'),
(46, 5, 'booking:19:pending', 'Booking submitted', 'Reservation #19 is waiting for payment review.', 19, NULL, '2026-12-17 12:58:48'),
(47, 6, 'desk:booking:19', 'New booking', 'A guest booked reservation #19.', 19, NULL, '2026-12-17 12:58:48'),
(48, 7, 'desk:booking:19', 'New booking', 'A guest booked reservation #19.', 19, NULL, '2026-12-17 12:58:48'),
(49, 6, 'desk:payment:8', 'Payment review needed', 'Check bank payment for reservation #19.', 19, NULL, '2026-12-17 12:59:18'),
(50, 7, 'desk:payment:8', 'Payment review needed', 'Check bank payment for reservation #19.', 19, NULL, '2026-12-17 12:59:18'),
(51, 5, 'payment:7:paid', 'Payment paid', 'Payment for reservation #16 is paid.', 16, NULL, '2026-12-17 13:42:58'),
(52, 5, 'payment:2:paid', 'Payment paid', 'Payment for reservation #10 is paid.', 10, NULL, '2026-12-17 13:43:01'),
(53, 5, 'booking:20:pending', 'Booking submitted', 'Reservation #20 is waiting for payment review.', 20, NULL, '2026-12-18 00:07:54'),
(54, 6, 'desk:booking:20', 'New booking', 'Reservation #20 has been submitted.', 20, NULL, '2026-12-18 00:07:54'),
(55, 7, 'desk:booking:20', 'New booking', 'Reservation #20 has been submitted.', 20, NULL, '2026-12-18 00:07:54'),
(56, 6, 'desk:payment:9', 'Payment review needed', 'Verify bank payment for reservation #20.', 20, NULL, '2026-12-18 00:08:19'),
(57, 7, 'desk:payment:9', 'Payment review needed', 'Verify bank payment for reservation #20.', 20, NULL, '2026-12-18 00:08:19'),
(58, 5, 'booking:21:pending', 'Booking submitted', 'Reservation #21 is waiting for payment review.', 21, NULL, '2026-12-18 00:10:25'),
(59, 6, 'desk:booking:21', 'New booking', 'Reservation #21 has been submitted.', 21, NULL, '2026-12-18 00:10:25'),
(60, 7, 'desk:booking:21', 'New booking', 'Reservation #21 has been submitted.', 21, NULL, '2026-12-18 00:10:25'),
(61, 6, 'desk:payment:10', 'Payment review needed', 'Verify bank payment for reservation #21.', 21, NULL, '2026-12-18 00:10:48'),
(62, 7, 'desk:payment:10', 'Payment review needed', 'Verify bank payment for reservation #21.', 21, NULL, '2026-12-18 00:10:48'),
(63, 5, 'booking:21:cancelled', 'Booking cancelled', 'Reservation #21 is now cancelled.', 21, NULL, '2026-12-18 00:11:40'),
(64, 5, 'booking:22:pending', 'Booking submitted', 'Reservation #22 is waiting for payment review.', 22, NULL, '2026-12-18 22:19:31'),
(65, 11, 'desk:booking:22', 'New booking', 'A guest booked reservation #22.', 22, NULL, '2026-12-18 22:19:31'),
(66, 12, 'desk:booking:22', 'New booking', 'A guest booked reservation #22.', 22, NULL, '2026-12-18 22:19:31'),
(67, 11, 'desk:payment:11', 'Payment review needed', 'Check bank payment for reservation #22.', 22, NULL, '2026-12-18 22:19:38'),
(68, 12, 'desk:payment:11', 'Payment review needed', 'Check bank payment for reservation #22.', 22, NULL, '2026-12-18 22:19:38');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(10) UNSIGNED NOT NULL,
  `reservation_id` int(10) UNSIGNED NOT NULL,
  `transaction_id` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'USD',
  `provider` enum('aba','acleda','wing','bakong','cash') NOT NULL DEFAULT 'bakong',
  `account_number` varchar(30) DEFAULT NULL,
  `qr_code` longtext DEFAULT NULL,
  `qr_payload` longtext DEFAULT NULL,
  `qr_md5` char(32) DEFAULT NULL,
  `deeplink` text DEFAULT NULL,
  `provider_transaction_id` varchar(150) DEFAULT NULL,
  `apv` varchar(50) DEFAULT NULL,
  `status` enum('pending','paid','failed','expired','cancelled') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `paid_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `reservation_id`, `transaction_id`, `amount`, `currency`, `provider`, `account_number`, `qr_code`, `qr_payload`, `qr_md5`, `deeplink`, `provider_transaction_id`, `apv`, `status`, `created_at`, `paid_at`) VALUES
(2, 10, 'WB-10-9AE66893F001', 15.00, 'USD', 'aba', '0000', NULL, NULL, NULL, NULL, NULL, NULL, 'paid', '2026-10-26 12:55:13', '2026-12-17 13:43:01'),
(3, 11, 'WB-11-029F86862257', 20.00, 'USD', 'cash', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'paid', '2026-10-26 13:34:53', '2026-11-02 19:23:22'),
(4, 12, 'WB-12-9EB4B015369F', 20.00, 'USD', 'aba', '2222', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-11-18 17:36:08', NULL),
(5, 13, 'WB-13-6057DB1B0665', 80.00, 'USD', 'cash', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'cancelled', '2026-11-18 18:52:07', NULL),
(6, 14, 'WB-14-423BC49A2C4F', 50.00, 'USD', 'aba', '1213', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-12-08 12:38:31', NULL),
(7, 16, 'WB-16-6EE83B473033', 15.00, 'USD', 'aba', '1211', NULL, NULL, NULL, NULL, NULL, NULL, 'paid', '2026-12-15 13:08:21', '2026-12-17 13:42:58'),
(8, 19, 'WB-19-5461B74A64DD', 20.00, 'USD', 'aba', '12345678', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-12-17 05:59:18', NULL),
(9, 20, 'WB-20-A39653ACCE2D', 20.00, 'USD', 'wing', '1234567', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-12-17 17:08:19', NULL),
(10, 21, 'WB-21-1B8D3C6DD749', 20.00, 'USD', 'acleda', '1234512345', NULL, NULL, NULL, NULL, NULL, NULL, 'cancelled', '2026-12-17 17:10:48', NULL),
(11, 22, 'WB-22-91FE81C291E6', 30.00, 'USD', 'aba', '1234567', NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-12-18 15:19:38', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `check_in` date NOT NULL,
  `check_out` date NOT NULL,
  `adults` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `children` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('pending','confirmed','checked_in','checked_out','cancelled') NOT NULL DEFAULT 'pending',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `payment_status` enum('unpaid','pending','paid','failed','cancelled') NOT NULL DEFAULT 'unpaid',
  `payment_method` varchar(30) DEFAULT NULL,
  `transaction_id` varchar(150) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`id`, `user_id`, `room_id`, `check_in`, `check_out`, `adults`, `children`, `status`, `total_amount`, `notes`, `payment_status`, `payment_method`, `transaction_id`, `paid_at`, `created_at`, `updated_at`) VALUES
(2, 5, 1, '2026-09-11', '2026-09-12', 1, 0, 'confirmed', 15.00, NULL, 'paid', 'aba', 'HOTEL-2-6E0AD7F6F9', '2026-09-11 20:10:50', '2026-09-11 06:10:36', NULL),
(3, 5, 2, '2026-09-11', '2026-09-12', 1, 0, 'checked_in', 20.00, NULL, 'paid', NULL, NULL, NULL, '2026-09-11 06:21:01', NULL),
(4, 7, 1, '2026-11-14', '2026-11-15', 1, 0, 'cancelled', 15.00, NULL, 'cancelled', NULL, NULL, NULL, '2026-09-11 06:34:02', NULL),
(5, 5, 1, '2027-01-15', '2027-01-16', 1, 0, 'cancelled', 15.00, NULL, 'cancelled', NULL, NULL, NULL, '2026-09-11 06:37:20', '2026-12-08 12:28:50'),
(6, 5, 3, '2026-09-11', '2026-09-12', 1, 0, 'cancelled', 25.00, NULL, 'cancelled', NULL, NULL, NULL, '2026-09-11 06:40:52', '2026-10-26 13:28:32'),
(7, 5, 3, '2027-03-05', '2027-03-12', 1, 0, 'confirmed', 175.00, NULL, 'pending', NULL, NULL, NULL, '2026-09-11 06:43:41', NULL),
(9, 5, 1, '2026-10-27', '2026-10-29', 1, 0, 'confirmed', 30.00, '', 'unpaid', NULL, NULL, NULL, '2026-10-26 11:28:11', '2026-12-17 06:43:08'),
(10, 5, 1, '2026-10-30', '2026-10-31', 1, 0, 'confirmed', 15.00, '', 'paid', 'aba', 'WB-10-9AE66893F001', '2026-12-17 13:43:01', '2026-10-26 12:54:56', '2026-12-17 06:43:01'),
(11, 5, 4, '2026-10-26', '2026-10-27', 1, 0, 'confirmed', 20.00, '', 'paid', 'cash', 'WB-11-029F86862257', '2026-11-02 19:23:22', '2026-10-26 13:34:44', '2026-11-02 12:23:22'),
(12, 5, 8, '2026-11-19', '2026-11-20', 1, 0, 'pending', 20.00, '', 'pending', 'aba', 'WB-12-9EB4B015369F', NULL, '2026-11-18 17:35:31', '2026-11-18 17:36:08'),
(13, 5, 2, '2026-11-21', '2026-11-25', 1, 0, 'cancelled', 80.00, '', 'cancelled', 'cash', 'WB-13-6057DB1B0665', NULL, '2026-11-18 18:51:45', '2026-11-18 18:54:09'),
(14, 7, 3, '2026-12-08', '2026-12-10', 1, 0, 'pending', 50.00, NULL, 'pending', 'aba', 'WB-14-423BC49A2C4F', NULL, '2026-12-08 12:37:54', '2026-12-08 12:38:31'),
(15, 5, 7, '2026-12-09', '2026-12-10', 1, 0, 'confirmed', 15.00, '', 'unpaid', NULL, NULL, NULL, '2026-12-09 13:29:54', '2026-12-17 06:43:11'),
(16, 5, 7, '2026-12-15', '2026-12-16', 1, 0, 'confirmed', 15.00, 'good room', 'paid', 'aba', 'WB-16-6EE83B473033', '2026-12-17 13:42:58', '2026-12-15 13:07:47', '2026-12-17 06:42:58'),
(17, 5, 3, '2026-12-25', '2026-12-26', 1, 0, 'pending', 25.00, NULL, 'unpaid', NULL, NULL, NULL, '2026-12-15 13:25:22', NULL),
(18, 5, 4, '2026-12-17', '2026-12-18', 1, 0, 'pending', 20.00, '', 'unpaid', NULL, NULL, NULL, '2026-12-17 05:26:12', NULL),
(19, 5, 8, '2026-12-17', '2026-12-18', 1, 0, 'pending', 20.00, NULL, 'pending', 'aba', 'WB-19-5461B74A64DD', NULL, '2026-12-17 05:58:48', '2026-12-17 05:59:18'),
(20, 5, 4, '2026-12-18', '2026-12-19', 1, 0, 'pending', 20.00, '', 'pending', 'wing', 'WB-20-A39653ACCE2D', NULL, '2026-12-17 17:07:54', '2026-12-17 17:08:19'),
(21, 5, 4, '2026-12-19', '2026-12-20', 1, 0, 'cancelled', 20.00, '', 'cancelled', 'acleda', 'WB-21-1B8D3C6DD749', NULL, '2026-12-17 17:10:25', '2026-12-17 17:11:40'),
(22, 5, 22, '2026-12-18', '2026-12-19', 1, 0, 'pending', 30.00, NULL, 'pending', 'aba', 'WB-22-91FE81C291E6', NULL, '2026-12-18 15:19:31', '2026-12-18 15:19:38');

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `id` int(10) UNSIGNED NOT NULL,
  `reservation_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `rating` tinyint(3) UNSIGNED NOT NULL,
  `comment` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `id` int(10) UNSIGNED NOT NULL,
  `hotel_id` int(10) UNSIGNED NOT NULL,
  `room_number` varchar(50) NOT NULL,
  `room_type` varchar(100) NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `capacity` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `status` enum('available','booked','occupied','maintenance','inactive') NOT NULL DEFAULT 'available',
  `description` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`id`, `hotel_id`, `room_number`, `room_type`, `price`, `capacity`, `status`, `description`, `image`, `created_at`, `updated_at`) VALUES
(1, 1, '001', 'Standard', 15.00, 1, 'available', 'Good', 'room_9f75435efb3e772f7ceb0384fddf438f.png', '2026-09-07 01:26:51', '2026-10-27 12:22:32'),
(2, 2, '001', 'Standard', 20.00, 1, 'occupied', '', 'room_e37b4297570d9af42fe8d9547b5d9791.png', '2026-09-07 06:39:15', '2026-10-27 12:15:48'),
(3, 2, '002', 'Standard', 25.00, 2, 'available', '', 'room_0b2e59d2583532a033b847026fabac61.png', '2026-09-07 06:39:15', '2026-10-27 12:18:37'),
(4, 2, '105', 'Standard', 20.00, 1, 'available', '', 'room_bdb254d3021c2fb717145deb7306c6dd.png', '2026-10-26 13:29:35', '2026-10-27 12:19:04'),
(6, 1, '004', 'Standard', 20.00, 1, 'available', 'Good', 'room_56560c46ce917bc095ff3e1f861e55e9.png', '2026-11-03 12:22:25', NULL),
(7, 1, '002', 'Standard', 15.00, 1, 'available', '', 'room_34ed2ef21eed05b1a03effdef5c52a63.png', '2026-11-03 12:28:59', NULL),
(8, 2, '109', 'Standard', 20.00, 1, 'available', '', 'room_4d835377657da8b847e51b14697bf985.png', '2026-11-03 12:30:19', NULL),
(9, 1, '003', 'Standard', 25.00, 4, 'available', '', 'room_61de925db391bd8f2d7d9a55.png', '2026-12-17 06:38:37', '2026-12-17 06:38:54'),
(10, 1, '005', 'Standard', 15.00, 2, 'available', '', 'room_233b4388f5cd1b2ae4730c82.png', '2026-12-17 06:39:45', NULL),
(11, 5, '001', 'Standard', 50.00, 4, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_6598f1bf16f6ff467dd8.png', '2026-12-18 15:04:55', NULL),
(12, 5, '002', 'Standard', 34.87, 4, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_3245c84c05f554bef460.png', '2026-12-18 15:04:55', NULL),
(13, 5, '003', 'Standard', 50.00, 4, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_e4856ea59592272e0c87.png', '2026-12-18 15:04:55', NULL),
(14, 5, '004', 'Standard', 50.00, 4, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_7bb2dcfd6d773490c411.png', '2026-12-18 15:04:55', NULL),
(15, 5, '005', 'Standard', 50.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_76c15109f7261b84f2da.png', '2026-12-18 15:04:55', NULL),
(16, 5, '006', 'Standard', 50.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_6ef7014c3a8f57d71ede.png', '2026-12-18 15:04:55', NULL),
(17, 5, '007', 'Standard', 50.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_0e27d921fff18c5493de.png', '2026-12-18 15:04:55', NULL),
(18, 5, '008', 'Standard', 30.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_cd6396c6a5ffb858dcbb.png', '2026-12-18 15:04:55', NULL),
(19, 5, '009', 'Standard', 30.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_d63234ca81745ff3cda1.png', '2026-12-18 15:04:55', NULL),
(20, 5, '010', 'Standard', 30.00, 1, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_5cb2ffbaf3157fd13e76.png', '2026-12-18 15:04:55', NULL),
(21, 5, '011', 'Standard', 30.00, 1, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_8c1e9b2f13f1a5ec7caf.png', '2026-12-18 15:04:55', NULL),
(22, 5, '012', 'Standard', 30.00, 1, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_58c094960b07f7f4d7ae.png', '2026-12-18 15:04:55', NULL),
(23, 6, '01', 'Standard', 25.00, 4, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_af09923b3f0c2f095c7d.png', '2026-12-18 15:15:31', NULL),
(24, 6, '02', 'Standard', 20.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_15fca5d07a49924072bd.png', '2026-12-18 15:15:31', NULL),
(25, 6, '03', 'Standard', 20.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_17fa2ad8e08b06824c99.png', '2026-12-18 15:15:31', NULL),
(26, 6, '04', 'Standard', 20.00, 2, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_cc7cac74d99f2840b811.png', '2026-12-18 15:15:31', NULL),
(27, 6, '05', 'Standard', 15.00, 1, 'available', 'Comfortable and affordable room with a cozy bed, air conditioning, private bathroom, free Wi-Fi, and a TV. Perfect for solo travelers or couples.', 'room_528e7038b60239f7712d.png', '2026-12-18 15:15:31', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `room_types`
--

CREATE TABLE `room_types` (
  `id` int(10) UNSIGNED NOT NULL,
  `hotel_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `capacity` tinyint(3) UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','manager','staff','user') NOT NULL DEFAULT 'user',
  `hotel_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `avatar_url` varchar(255) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `phone`, `password`, `role`, `hotel_id`, `status`, `created_at`, `updated_at`, `avatar_url`, `profile_image`) VALUES
(1, 'Admin', 'admin@gmail.com', NULL, '$2y$10$kPJgC0vgxq/ZD2VSdUuYvuB9akzRrY/9KfsAr1A9zFK5IUmWXLjaG', 'admin', NULL, 'active', '2026-09-07 01:09:04', NULL, NULL, NULL),
(2, 'C.soya', 'chhoysoya@gmail.com', '', '$2y$10$kQBiBu/E2U9nXYgaysefkene2CpYmtNN4zF/5hdMBbnCIDXycMPHq', 'manager', 1, 'active', '2026-09-07 01:26:51', '2026-12-17 06:23:12', NULL, NULL),
(3, 'soben', 'soben@gmail.com', '', '$2y$10$lMBOPFzJ8DIuDDLta9zv1.8sTsSQYzBHNAfx5v8zC2LPFl7c3JOjK', 'staff', 1, 'active', '2026-09-07 01:26:51', '2026-12-17 06:32:37', NULL, NULL),
(5, 'Soriya', 'soriya@gmail.com', '086232414', '$2y$10$kPJgC0vgxq/ZD2VSdUuYvuB9akzRrY/9KfsAr1A9zFK5IUmWXLjaG', 'user', NULL, 'active', '2026-09-07 01:36:06', '2026-12-15 13:22:07', 'avatars/user_5_1925de52db6ba77f2cded027.jpg', NULL),
(6, 'Chanun', 'chanun@gmail.com', NULL, '$2y$10$2vi5uRXNAbXufEINB1vEruI2uZ7dALdVWBHOCWXvApdUpTW7hwsGS', 'manager', 2, 'active', '2026-09-07 06:39:15', NULL, NULL, NULL),
(7, 'nun', 'nun@gmail.com', NULL, '$2y$10$9Nagdspv5ngkdKye2nQhV.e/fPOs/tapRMELBWSou3inkKwLRs9Jm', 'staff', 2, 'active', '2026-09-07 06:39:15', NULL, NULL, NULL),
(10, 'Non Boy', 'nonboy859@gmail.com', '12345678', '$2y$10$G8MmsFV5ElfbzuA9fdUg8.csmXIrlrTQbQOxWiGrad1cIuITBsqcG', 'user', NULL, 'active', '2026-11-03 12:27:11', NULL, NULL, NULL),
(11, 'man', 'man1@gmail.com', NULL, '$2y$10$0cZ09JmC6BHlOjhQw.qaseQSQVN1b8rOCYlP0F71hNaxqkgKqGT4O', 'manager', 5, 'active', '2026-12-18 15:04:55', NULL, NULL, NULL),
(12, 'man1', 'man11@gmail.com', NULL, '$2y$10$stirNSTES/4UfbnhQVpXV.7kIY4qlIXE7.pNVB8ohf4gaHsCP6w2C', 'staff', 5, 'active', '2026-12-18 15:04:55', NULL, NULL, NULL),
(13, 'cman', 'xx1@gmail.com', NULL, '$2y$10$hlJXszOy3JUOXxsAAJQB3uLstQYz7XKCiuR0KCKATHcxBDqIAReVO', 'manager', 6, 'active', '2026-12-18 15:15:31', NULL, NULL, NULL),
(14, 'cman1', 'xx2@gmail.com', NULL, '$2y$10$O1NumNvxbyf3N8.6T9C5eOOEEMaQiq3.U/TS1LB5mUS4sFnjaUYGW', 'staff', 6, 'active', '2026-12-18 15:15:31', NULL, NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `api_sessions`
--
ALTER TABLE `api_sessions`
  ADD PRIMARY KEY (`token_hash`),
  ADD KEY `idx_session_user` (`user_id`);

--
-- Indexes for table `booking_requests`
--
ALTER TABLE `booking_requests`
  ADD PRIMARY KEY (`user_id`,`request_key`),
  ADD KEY `reservation_id` (`reservation_id`);

--
-- Indexes for table `favorites`
--
ALTER TABLE `favorites`
  ADD PRIMARY KEY (`user_id`,`hotel_id`),
  ADD KEY `hotel_id` (`hotel_id`);

--
-- Indexes for table `hotels`
--
ALTER TABLE `hotels`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_hotels_status` (`status`),
  ADD KEY `idx_hotels_city` (`city`);

--
-- Indexes for table `login_limits`
--
ALTER TABLE `login_limits`
  ADD PRIMARY KEY (`key_hash`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notification` (`user_id`,`event_key`),
  ADD KEY `idx_notification_user` (`user_id`,`id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_payment_transaction` (`transaction_id`),
  ADD KEY `idx_payment_reservation` (`reservation_id`),
  ADD KEY `idx_payment_status_created` (`status`,`created_at`),
  ADD KEY `idx_payment_created` (`created_at`),
  ADD KEY `idx_payment_paid_at` (`status`,`paid_at`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reservation_room_dates` (`room_id`,`check_in`,`check_out`),
  ADD KEY `idx_reservation_user` (`user_id`),
  ADD KEY `idx_reservation_status` (`status`,`payment_status`),
  ADD KEY `idx_reservation_created` (`created_at`),
  ADD KEY `idx_reservation_checkin` (`check_in`),
  ADD KEY `idx_reservation_checkout` (`check_out`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_review_reservation` (`reservation_id`),
  ADD KEY `idx_review_user` (`user_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_rooms_hotel_number` (`hotel_id`,`room_number`),
  ADD KEY `idx_rooms_hotel_status` (`hotel_id`,`status`);

--
-- Indexes for table `room_types`
--
ALTER TABLE `room_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_room_types_hotel_name` (`hotel_id`,`name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_role_hotel` (`role`,`hotel_id`),
  ADD KEY `fk_users_hotel` (`hotel_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `hotels`
--
ALTER TABLE `hotels`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=69;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `room_types`
--
ALTER TABLE `room_types`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `api_sessions`
--
ALTER TABLE `api_sessions`
  ADD CONSTRAINT `api_sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `booking_requests`
--
ALTER TABLE `booking_requests`
  ADD CONSTRAINT `booking_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `booking_requests_ibfk_2` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `favorites`
--
ALTER TABLE `favorites`
  ADD CONSTRAINT `favorites_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `favorites_ibfk_2` FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `fk_reservations_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reservations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `reviews`
--
ALTER TABLE `reviews`
  ADD CONSTRAINT `fk_reviews_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `rooms`
--
ALTER TABLE `rooms`
  ADD CONSTRAINT `fk_rooms_hotel` FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `room_types`
--
ALTER TABLE `room_types`
  ADD CONSTRAINT `fk_room_types_hotel` FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_hotel` FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
