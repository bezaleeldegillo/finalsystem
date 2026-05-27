-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 27, 2026 at 05:29 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `medisched`
--

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `service_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `appointment_start` datetime NOT NULL,
  `appointment_end` datetime NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `payment_status` varchar(20) NOT NULL DEFAULT 'unpaid',
  `payment_provider` varchar(50) NOT NULL DEFAULT 'stripe',
  `payment_reference` varchar(191) DEFAULT NULL,
  `calendar_status` varchar(20) NOT NULL DEFAULT 'queued',
  `calendar_reference` varchar(191) DEFAULT NULL,
  `notes` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`id`, `user_id`, `service_id`, `staff_id`, `appointment_start`, `appointment_end`, `status`, `payment_status`, `payment_provider`, `payment_reference`, `calendar_status`, `calendar_reference`, `notes`, `created_at`, `updated_at`) VALUES
(5, 8, 2, 7, '2026-05-25 09:00:00', '2026-05-25 09:45:00', 'completed', 'paid', 'stripe', 'stripe_C15045B33F', 'synced', 'google_5_469935', '', '2026-05-24 02:52:37', '2026-05-24 03:10:24');

-- --------------------------------------------------------

--
-- Table structure for table `availability`
--

CREATE TABLE `availability` (
  `id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `weekday` tinyint(3) UNSIGNED NOT NULL,
  `start_time` char(5) NOT NULL,
  `end_time` char(5) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `availability`
--

INSERT INTO `availability` (`id`, `staff_id`, `weekday`, `start_time`, `end_time`, `active`, `created_at`) VALUES
(11, 7, 1, '09:00', '17:00', 1, '2026-05-20 12:50:23'),
(12, 7, 2, '09:00', '17:00', 1, '2026-05-20 12:50:23'),
(13, 7, 3, '09:00', '17:00', 1, '2026-05-20 12:50:23'),
(14, 7, 4, '09:00', '17:00', 1, '2026-05-20 12:50:23'),
(15, 7, 5, '09:00', '17:00', 1, '2026-05-20 12:50:23');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `appointment_id` int(10) UNSIGNED NOT NULL,
  `recipient_user_id` int(10) UNSIGNED NOT NULL,
  `channel` varchar(20) NOT NULL,
  `type` varchar(50) NOT NULL,
  `message` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'queued',
  `scheduled_for` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `appointment_id`, `recipient_user_id`, `channel`, `type`, `message`, `status`, `scheduled_for`, `sent_at`, `created_at`) VALUES
(17, 5, 8, 'email', 'created', 'Created for Specialist Review on Mon, May 25 (9:00 AM - 9:45 AM).', 'sent', '2026-05-24 02:52:37', '2026-05-24 02:52:37', '2026-05-24 02:52:37'),
(18, 5, 8, 'sms', 'created', 'Created for Specialist Review on Mon, May 25 (9:00 AM - 9:45 AM).', 'sent', '2026-05-24 02:52:37', '2026-05-24 02:52:37', '2026-05-24 02:52:37'),
(19, 5, 7, 'in_app', 'staff_notice', 'Staff notice: Specialist Review assigned to aleel at Mon, May 25 9:00 AM.', 'sent', '2026-05-24 02:52:37', '2026-05-24 02:52:37', '2026-05-24 02:52:37'),
(20, 5, 8, 'sms', 'reminder', 'Reminder: your Specialist Review appointment is coming up tomorrow.', 'sent', '2026-05-24 09:00:00', '2026-05-25 21:47:32', '2026-05-24 02:52:37'),
(33, 5, 8, 'email', 'approved', 'Appointment Specialist Review for aleel is now approved.', 'sent', '2026-05-24 02:56:09', '2026-05-24 02:56:09', '2026-05-24 02:56:09'),
(34, 5, 8, 'sms', 'approved', 'Appointment Specialist Review for aleel is now approved.', 'sent', '2026-05-24 02:56:09', '2026-05-24 02:56:09', '2026-05-24 02:56:09'),
(35, 5, 7, 'in_app', 'approved', 'Appointment Specialist Review for aleel is now approved.', 'sent', '2026-05-24 02:56:09', '2026-05-24 02:56:09', '2026-05-24 02:56:09'),
(36, 5, 8, 'email', 'message', 'okay na po schedule set', 'sent', '2026-05-24 03:01:50', '2026-05-24 03:01:50', '2026-05-24 03:01:50'),
(37, 5, 8, 'sms', 'message', 'okay na po schedule set', 'sent', '2026-05-24 03:01:50', '2026-05-24 03:01:50', '2026-05-24 03:01:50'),
(38, 5, 8, 'email', 'message', 'okay na ari na po', 'sent', '2026-05-24 03:08:58', '2026-05-24 03:08:58', '2026-05-24 03:08:58'),
(39, 5, 8, 'sms', 'message', 'okay na ari na po', 'sent', '2026-05-24 03:08:58', '2026-05-24 03:08:58', '2026-05-24 03:08:58'),
(40, 5, 8, 'in_app', 'message', 'okay na ari na po', 'sent', '2026-05-24 03:08:58', '2026-05-24 03:08:58', '2026-05-24 03:08:58'),
(41, 5, 6, 'in_app', 'message_sent', 'Message sent to aleel: okay na ari na po', 'sent', '2026-05-24 03:08:58', '2026-05-24 03:08:58', '2026-05-24 03:08:58'),
(42, 5, 8, 'email', 'completed', 'Appointment Specialist Review for aleel is now completed.', 'sent', '2026-05-24 03:10:24', '2026-05-24 03:10:24', '2026-05-24 03:10:24'),
(43, 5, 8, 'sms', 'completed', 'Appointment Specialist Review for aleel is now completed.', 'sent', '2026-05-24 03:10:24', '2026-05-24 03:10:24', '2026-05-24 03:10:24'),
(44, 5, 7, 'in_app', 'completed', 'Appointment Specialist Review for aleel is now completed.', 'sent', '2026-05-24 03:10:24', '2026-05-24 03:10:24', '2026-05-24 03:10:24'),
(45, 5, 8, 'email', 'message', 'okay na po', 'sent', '2026-05-24 03:10:33', '2026-05-24 03:10:33', '2026-05-24 03:10:33'),
(46, 5, 8, 'sms', 'message', 'okay na po', 'sent', '2026-05-24 03:10:33', '2026-05-24 03:10:33', '2026-05-24 03:10:33'),
(47, 5, 8, 'in_app', 'message', 'okay na po', 'sent', '2026-05-24 03:10:33', '2026-05-24 03:10:33', '2026-05-24 03:10:33'),
(48, 5, 6, 'in_app', 'message_sent', 'Message sent to aleel: okay na po', 'sent', '2026-05-24 03:10:33', '2026-05-24 03:10:33', '2026-05-24 03:10:33'),
(49, 5, 7, 'in_app', 'message', 'thankyou', 'sent', '2026-05-24 03:33:22', '2026-05-24 03:33:22', '2026-05-24 03:33:22'),
(50, 5, 8, 'in_app', 'message_sent', 'Message sent to Front Desk: thankyou', 'sent', '2026-05-24 03:33:22', '2026-05-24 03:33:22', '2026-05-24 03:33:22');

-- --------------------------------------------------------

--
-- Table structure for table `notification_hides`
--

CREATE TABLE `notification_hides` (
  `id` int(10) UNSIGNED NOT NULL,
  `notification_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `hidden_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_hides`
--

INSERT INTO `notification_hides` (`id`, `notification_id`, `user_id`, `hidden_at`) VALUES
(1, 20, 8, '2026-05-24 03:33:10'),
(2, 50, 6, '2026-05-24 03:35:14');

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `password_reset_tokens`
--

INSERT INTO `password_reset_tokens` (`id`, `user_id`, `token_hash`, `expires_at`, `created_at`) VALUES
(2, 8, '62fd829b812c9c23bbe0d97031ffbe6356d68d44124e2f72de362de910a5de28', '2026-05-24 03:34:08', '2026-05-24 02:34:08');

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(191) NOT NULL,
  `description` text NOT NULL,
  `duration_minutes` smallint(5) UNSIGNED NOT NULL,
  `price_cents` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`id`, `name`, `description`, `duration_minutes`, `price_cents`, `active`, `created_at`, `updated_at`) VALUES
(1, 'General Consultation', 'Quick help for routine needs and first-time visits.', 30, 3500, 1, '2026-05-20 12:09:03', '2026-05-25 22:03:26'),
(2, 'Specialist Review', 'Longer session for follow-up questions and recommendations.', 45, 6000, 1, '2026-05-20 12:09:03', '2026-05-25 22:03:26'),
(3, 'Wellness Session', 'Extended appointment for guided service or care.', 60, 8000, 1, '2026-05-20 12:09:03', '2026-05-25 22:03:26');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(191) NOT NULL,
  `email` varchar(191) NOT NULL,
  `phone` varchar(50) NOT NULL DEFAULT '',
  `role` varchar(20) NOT NULL,
  `provider` varchar(50) NOT NULL DEFAULT 'local',
  `provider_user_id` varchar(191) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `avatar_path` varchar(255) DEFAULT NULL,
  `country_code` varchar(2) NOT NULL DEFAULT 'US',
  `country_source` varchar(10) NOT NULL DEFAULT 'auto',
  `birthdate` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `phone`, `role`, `provider`, `provider_user_id`, `password_hash`, `created_at`, `avatar_path`, `country_code`, `country_source`, `birthdate`) VALUES
(6, 'System Admin', 'admin@medisched.local', '', 'admin', 'system', NULL, '$2y$10$UHmraRISN8.HiCioqqWaA.L28zu.sWYxYg4NBsgqDQa6xZR2zScg.', '2026-05-20 04:50:23', NULL, 'US', 'auto', NULL),
(7, 'Front Desk', 'staff@medisched.local', '', 'staff', 'system', NULL, '', '2026-05-20 04:50:23', NULL, 'US', 'auto', NULL),
(8, 'aleel', 'bezaleel.degillo@evsu.edu.ph', '09533500185', 'client', 'local', NULL, '$2y$10$Lx51IrCqZ74UE26F2COdveVEmHNrbpGdE8sI0K8F05foUJiZ7Kfu6', '2026-05-20 05:03:40', 'data/avatars/user-8-4f5d8dc563876faf.png', 'PH', 'manual', NULL),
(9, 'bezaleel', 'bezaleeldegillo@gmail.com', '09533500185', 'admin', 'local', NULL, '$2y$10$FDOaBO95N91yjjlAQyrqz.riXWGLQFmR14zlUBSw73simia0NZg.i', '2026-05-20 05:46:53', NULL, 'US', 'auto', NULL),
(10, 'Google User', 'google.demo@medisched.local', '', 'client', 'google', 'local-demo-google', '', '2026-05-24 02:21:30', NULL, 'US', 'auto', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_appointments_staff_start` (`staff_id`,`appointment_start`),
  ADD KEY `idx_appointments_user_start` (`user_id`,`appointment_start`),
  ADD KEY `fk_appointments_service` (`service_id`);

--
-- Indexes for table `availability`
--
ALTER TABLE `availability`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_availability_staff_weekday` (`staff_id`,`weekday`,`active`,`start_time`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_recipient_status` (`recipient_user_id`,`status`,`scheduled_for`),
  ADD KEY `fk_notifications_appointment` (`appointment_id`);

--
-- Indexes for table `notification_hides`
--
ALTER TABLE `notification_hides`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notification_hides_notification_user` (`notification_id`,`user_id`),
  ADD KEY `idx_notification_hides_user` (`user_id`,`hidden_at`);

--
-- Indexes for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_password_reset_token_hash` (`token_hash`),
  ADD KEY `idx_password_reset_user_expires` (`user_id`,`expires_at`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_services_name` (`name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `availability`
--
ALTER TABLE `availability`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `notification_hides`
--
ALTER TABLE `notification_hides`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `fk_appointments_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_appointments_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_appointments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `availability`
--
ALTER TABLE `availability`
  ADD CONSTRAINT `fk_availability_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_notifications_recipient` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notification_hides`
--
ALTER TABLE `notification_hides`
  ADD CONSTRAINT `fk_notification_hides_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_notification_hides_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
