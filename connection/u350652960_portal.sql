-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: May 05, 2026 at 09:46 AM
-- Server version: 11.8.6-MariaDB-log
-- PHP Version: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `u350652960_portal`
--

-- --------------------------------------------------------

--
-- Table structure for table `academic_sessions`
--

CREATE TABLE `academic_sessions` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `session_name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `academic_sessions`
--

INSERT INTO `academic_sessions` (`id`, `institution_id`, `name`, `start_date`, `end_date`, `is_active`, `created_at`, `session_name`) VALUES
(1, 1, '2025-2026', NULL, NULL, 1, '2026-03-26 00:47:19', '2025-2026'),
(2, 1, '2026-2027', NULL, NULL, 0, '2026-04-05 19:15:09', '2026-2027');

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_email` varchar(255) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `user_email`, `action`, `description`, `ip_address`, `user_agent`, `created_at`) VALUES
(1, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 00:47:14'),
(2, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 13:21:48'),
(3, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 14:50:12'),
(4, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 16:29:09'),
(5, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 17:58:15'),
(6, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 18:01:29'),
(7, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-26 20:17:52'),
(8, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 10:55:49'),
(9, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 11:48:02'),
(10, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 12:16:48'),
(11, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 20:40:08'),
(12, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 22:44:24'),
(13, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 23:54:33'),
(14, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-27 23:54:33'),
(15, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 00:04:18'),
(16, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 2 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 00:28:44'),
(17, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 00:45:56'),
(18, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 121 for invoice #24 (Student: Jane Smith)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 01:15:13'),
(19, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 121 for invoice #23 (Student: John Doe)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 01:20:24'),
(20, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 01:33:13'),
(21, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 01:35:33'),
(22, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 01:35:46'),
(23, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 3 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 01:36:09'),
(24, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 02:06:32'),
(25, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 02:07:51'),
(26, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 02:15:53'),
(27, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 02:20:20'),
(28, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 04:12:24'),
(29, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 05:45:26'),
(30, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 05:56:37'),
(31, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 1 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-03-28 05:57:38'),
(32, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-28 22:53:50'),
(33, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-28 23:48:08'),
(34, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-29 22:49:04'),
(35, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 3 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-29 22:49:45'),
(36, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 3 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-29 22:50:40'),
(37, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 3 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-29 23:04:40'),
(38, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-30 20:31:10'),
(39, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 2 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-30 20:49:26'),
(40, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 2 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-30 20:50:28'),
(41, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 2 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-30 21:47:49'),
(42, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-01 09:53:46'),
(43, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 05:06:39'),
(44, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 3 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 05:36:21'),
(45, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 3 invoices using structure ID 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 05:37:00'),
(46, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 05:52:52'),
(47, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 07:05:37'),
(48, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 08:34:46'),
(49, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-02 09:04:42'),
(50, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-03 04:43:52'),
(51, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Mobile Safari/537.36', '2026-04-03 05:14:34'),
(52, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Mobile Safari/537.36', '2026-04-03 05:35:38'),
(53, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-03 05:43:31'),
(54, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Mobile Safari/537.36', '2026-04-03 05:45:22'),
(55, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Mobile Safari/537.36', '2026-04-03 05:50:04'),
(56, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Mobile Safari/537.36', '2026-04-03 05:55:47'),
(57, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-03 06:32:17'),
(58, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-03 07:00:41'),
(59, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-04 21:11:29'),
(60, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-04 22:13:40'),
(61, 7, 'khadijarafiq138@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 00:19:49'),
(62, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 15:59:31'),
(63, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Mobile Safari/537.36', '2026-04-05 16:00:10'),
(64, 6, 'aniqueali28@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 16:13:42'),
(65, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 16:42:54'),
(66, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 16:44:21'),
(67, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #64 for student ID 4. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 18:32:12'),
(68, 6, 'aniqueali28@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 18:32:58'),
(69, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:33:53'),
(70, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:34:25'),
(71, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:34:37'),
(72, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:34:40'),
(73, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #65 for student ID 4. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:35:23'),
(74, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:38:26'),
(75, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:38:40'),
(76, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:39:33'),
(77, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #65', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:42:09'),
(78, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #66 for student ID 4. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:42:17'),
(79, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #66', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:42:25'),
(80, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #64', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:42:32'),
(81, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #67 for student ID 4. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:43:12'),
(82, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #67', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 22:52:18'),
(83, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #68 for student ID 4. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 23:07:29'),
(84, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #68', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 23:12:57'),
(85, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #69 for student ID 4. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-05 23:13:09'),
(86, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-06 14:22:10'),
(87, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-06 20:48:36'),
(88, 6, 'aniqueali28@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-06 20:57:10'),
(89, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-06 21:19:32'),
(90, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-06 21:21:02'),
(91, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-06 22:49:03'),
(92, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 00:24:09'),
(93, 9, 'admin@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 00:25:43'),
(94, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 00:26:16'),
(95, 9, 'admin@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 00:28:21'),
(96, 9, 'admin@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 00:30:24'),
(97, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 04:08:15'),
(98, 9, 'admin@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 04:14:47'),
(99, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 05:38:40'),
(100, 1, 'aniqueali000@gmail.com', 'Staff Management', 'Staff Member Created: Anique Ali (ID: 16)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 06:34:09'),
(101, 1, 'aniqueali000@gmail.com', 'Staff Management', 'Staff Member Created: Anique Ali (ID: 17)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 06:49:36'),
(102, 16, 'admin@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-07 08:22:42'),
(103, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-08 04:18:06'),
(104, 6, 'aniqueali28@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-08 05:32:07'),
(105, 17, 'admin1@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-08 05:39:20'),
(106, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-13 04:30:05'),
(107, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-14 04:23:04'),
(108, 914, NULL, 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-14 05:25:34'),
(109, 7, 'khadijarafiq138@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-14 09:26:46'),
(110, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-15 06:24:18'),
(111, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-16 04:43:38'),
(112, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-17 04:26:10'),
(113, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-17 05:00:23'),
(114, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-18 11:32:26'),
(115, 1, 'aniqueali000@gmail.com', 'IMPORT_HISTORIC_FEES', 'Imported 2 historical invoice records via CSV.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-18 12:49:23'),
(116, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-18 14:26:11'),
(117, 1, 'aniqueali000@gmail.com', 'IMPORT_HISTORIC_FEES', 'Imported 2 historical invoice records via CSV.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-18 14:58:39'),
(118, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 147 invoices using structure ID 4', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-18 15:06:30'),
(119, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 08:52:34'),
(120, 912, NULL, 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 08:54:32'),
(121, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #229 for student ID 897. Amount: 12', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:29:09'),
(122, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 12 for invoice #229 (Student: HAFIZ MUHAMMAD HAMZA)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:34:26'),
(123, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 12 for invoice #227 (Student: HAFIZ MUHAMMAD MUZAMMIL)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:39:34'),
(124, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #230 for student ID 897. Amount: 356', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:40:06'),
(125, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 356 for invoice #230 (Student: HAFIZ MUHAMMAD HAMZA)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:40:36'),
(126, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 5 of amount 356 for invoice #230', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:40:52'),
(127, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #230', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:41:23'),
(128, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #231 for student ID 897. Amount: 121', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 09:41:38'),
(129, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 19:47:55'),
(130, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 20:11:20'),
(131, 1, 'aniqueali000@gmail.com', 'Update Finance Settings', 'Updated institution finance settings and bank details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 20:11:41'),
(132, 1, 'aniqueali000@gmail.com', 'Late Fee Engine', 'Automatically applied late fees to 1 invoices.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 20:12:51'),
(133, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #232 for student ID 895. Amount: 432', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 20:22:24'),
(134, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 20:40:18'),
(135, 1, 'aniqueali000@gmail.com', 'HR Dossier Export', 'Exported full HR record for: Anique Ali (ID: 4)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-19 20:56:53'),
(136, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-20 05:56:51'),
(137, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-20 06:22:41'),
(138, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-20 07:01:58'),
(139, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-21 04:34:11'),
(140, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 05:46:48'),
(141, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 147 invoices using structure ID 5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 06:18:32'),
(142, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #148 for student ID 869. Amount: 432', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 06:27:06'),
(143, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 147 invoices using structure ID 5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 06:28:45'),
(144, 1, 'aniqueali000@gmail.com', 'Bulk Invoice Generation', 'Generated 147 invoices using structure ID 5', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 06:42:20'),
(145, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #441 (Invoice (Student: Unknown))', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 08:04:05'),
(146, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #440 (MRM (Student: AAYAN AHMED))', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 08:08:16'),
(147, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #443 for student: AAYAN AHMED (ID: 895). Amount: 432', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 08:14:28'),
(148, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #446 for student: AAYAN AHMED (ID: 895). Amount: 432', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 08:17:24'),
(149, 1, 'aniqueali000@gmail.com', 'Apply Discount', 'Applied 10 discount to invoice #448 (Student: AAYAN AHMED). Reason: Test', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36', '2026-04-28 08:26:26'),
(150, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 14:51:12'),
(151, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 16:08:24'),
(152, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 16:17:31'),
(153, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 16:35:59'),
(154, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 18:41:38'),
(155, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 18:41:51'),
(156, 4, 'aniquecodes@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-28 18:46:21'),
(157, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '192.168.0.102', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Mobile Safari/537.36', '2026-04-28 21:16:29'),
(158, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 15:35:22'),
(159, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #449 for student: MUHAMMAD MUDASSIR (ID: 899). Amount: 110000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 18:35:48'),
(160, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #450 for student: MUHAMMAD MUBASHIR SATTAR (ID: 902). Amount: 20600', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 18:36:58'),
(161, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #450 (Regular Admissions 2026 Admission Fee Package (Student: MUHAMMAD MUBASHIR SATTAR))', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 18:47:58'),
(162, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #451 for student: MUHAMMAD MUDASSIR (ID: 899). Amount: 40000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 18:50:19'),
(163, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 1 invoices using Assigned Student Plans', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 20:40:55'),
(164, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 2 invoices using Assigned Student Plans', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 20:41:21'),
(165, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 596 invoices using Structure: ID ', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 21:02:41'),
(166, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 15000 for invoice #1052 (Student: MUHAMMAD WAJDAN SIDDIQUI)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 21:39:05'),
(167, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 15000 for invoice #1051 (Student: MUHAMMAD WAJDAN SIDDIQUI)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 21:52:31'),
(168, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 2 of amount 15000 for invoice #1051 (Student: MUHAMMAD WAJDAN SIDDIQUI)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 22:02:34'),
(169, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 1 of amount 15000 for invoice #1052 (Student: MUHAMMAD WAJDAN SIDDIQUI)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 22:02:39'),
(170, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 596 invoices using Structure: ID ', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-04-30 22:12:02'),
(171, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-01 12:14:41'),
(172, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #448 (MRM (Inst 2/2) (Student: AAYAN AHMED))', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-01 12:16:07'),
(173, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #447 (MRM (Inst 1/2) (Student: AAYAN AHMED))', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-01 12:16:09'),
(174, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 557 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:09:45'),
(175, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 2 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:14:25'),
(176, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 2 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:14:53'),
(177, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:21:04'),
(178, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 5 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:29:57'),
(179, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 40000 for invoice #2218 (Student: MUHAMMAD MUBASHIR SATTAR)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:40:47'),
(180, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 3 of amount 40000 for invoice #2218 (Student: MUHAMMAD MUBASHIR SATTAR)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:40:55'),
(181, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 5 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:05'),
(182, 1, 'aniqueali000@gmail.com', 'Bulk Fee Payment', 'Marked 5 invoices as paid.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:19'),
(183, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 4 of amount 40000 for invoice #2223 (Student: MUHAMMAD MUBASHIR SATTAR)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:25'),
(184, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 5 of amount 40000 for invoice #2222 (Student: ZUBAIR AHMED)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:30'),
(185, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 6 of amount 40000 for invoice #2221 (Student: MUHAMMAD WAJDAN SIDDIQUI)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:35'),
(186, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 7 of amount 40000 for invoice #2220 (Student: MUHAMMAD MUDASSIR)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:41'),
(187, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 8 of amount 40000 for invoice #2219 (Student: Anique Ali)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:46'),
(188, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 3 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:53:56'),
(189, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #2227 for student: MUHAMMAD MUDASSIR (ID: 899). Amount: 110000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 21:54:22'),
(190, 965, NULL, 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 22:16:32'),
(191, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 5 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 22:16:48'),
(192, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 6 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 22:52:04'),
(193, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 6 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 23:03:50'),
(194, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 6 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-03 23:20:37'),
(195, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:02:57'),
(196, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 6 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:04:55'),
(197, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #2257 for student: MUHAMMAD MUDASSIR (ID: 899). Amount: 110000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:18:17'),
(198, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:28:48'),
(199, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:29:25'),
(200, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:30:08'),
(201, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:36:01'),
(202, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:44:37'),
(203, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:54:46'),
(204, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 4 invoices using Structure: ID auto', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 04:58:28'),
(205, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 05:00:16'),
(206, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 09:26:44'),
(207, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 09:49:57'),
(208, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 602 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:09:38');
INSERT INTO `activity_logs` (`id`, `user_id`, `user_email`, `action`, `description`, `ip_address`, `user_agent`, `created_at`) VALUES
(209, 912, NULL, 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:10:36'),
(210, 1, 'aniqueali000@gmail.com', 'Fee Payment', 'Recorded payment of 40000 for invoice #2887 (Student: ABDUL SAMI UL HAQ)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:11:40'),
(211, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:34:08'),
(212, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:35:17'),
(213, 1, 'aniqueali000@gmail.com', 'Void Payment', 'Voided payment ID 9 of amount 40000 for invoice #2887 (Student: ABDUL SAMI UL HAQ)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:39:00'),
(214, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #2887 (Annual Tuition & Related Fee Regular (Per Year) (Student: ABDUL SAMI UL HAQ))', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 10:39:03'),
(215, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 19:16:19'),
(216, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 567 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 19:17:49'),
(217, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #3455 for student: HAMZA HASAN QAZI (ID: 872). Amount: 40000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 19:19:12'),
(218, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 19:23:09'),
(219, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #3456 for student: ASAD HUSSAIN (ID: 446). Amount: 40000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 19:29:05'),
(220, 1, 'aniqueali000@gmail.com', 'Bulk Invoicing', 'Generated 15 invoices using Structure: ID plan', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 19:33:12'),
(221, 967, 'chiraghdr@hotmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:02:23'),
(222, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:02:48'),
(223, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:10:22'),
(224, 967, 'chiraghdr@hotmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:14:16'),
(225, 967, 'chiraghdr@hotmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:14:37'),
(226, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:15:03'),
(227, 967, 'chiraghdr@hotmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:32:50'),
(228, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:41:27'),
(229, 968, 'mosintalha@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:49:12'),
(230, 764, NULL, 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:50:44'),
(231, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 20:59:34'),
(232, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #3472 for student: FAIZ KHAN (ID: 717). Amount: 40000', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-04 21:21:28'),
(233, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 05:50:42'),
(234, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '206.135.165.169', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 06:25:55'),
(235, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 06:33:39'),
(236, 1, 'aniqueali000@gmail.com', 'Invoice Creation', 'Created single invoice #3473 for student: AAYAN AHMED (ID: 895). Amount: 20600', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 06:40:25'),
(237, 969, 's.hussainshah88@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', '2026-05-05 06:51:49'),
(238, 1, 'aniqueali000@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 06:56:22'),
(239, 1, 'aniqueali000@gmail.com', 'Invoice Deletion', 'Deleted invoice #3473 (Regular Admissions 2026 Admission Fee Package (Student: AAYAN AHMED))', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 06:56:30'),
(240, 970, 'ramlajahanrj00@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 07:06:40'),
(241, 969, 's.hussainshah88@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', '2026-05-05 07:29:17'),
(242, 970, 'ramlajahanrj00@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 07:36:58'),
(243, 970, 'ramlajahanrj00@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', '2026-05-05 07:39:50'),
(244, 969, 's.hussainshah88@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', '2026-05-05 09:10:14'),
(245, 969, 's.hussainshah88@gmail.com', 'Login', 'User logged in successfully.', '72.255.16.97', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', '2026-05-05 09:40:07');

-- --------------------------------------------------------

--
-- Table structure for table `admin_logs`
--

CREATE TABLE `admin_logs` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `admin_email` varchar(255) NOT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL DEFAULT '0.0.0.0',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_logs`
--

INSERT INTO `admin_logs` (`id`, `institution_id`, `admin_email`, `action`, `details`, `ip_address`, `created_at`) VALUES
(313, 1, 'aniqueali000@gmail.com', 'MODULE_CONFIG_UPDATE', 'Global module configuration updated to: [students,attendance,finance,fee_invoices,academics,homework,quizzes,online_classes,announcements,core_setup,departments,manage_classes,subjects,timetable,sms_pro]', '72.255.16.97', '2026-05-05 06:34:24'),
(314, 1, 'aniqueali000@gmail.com', 'BULK_INVOICE_DELETE', 'Deleted 1 invoices.', '72.255.16.97', '2026-05-05 06:36:30'),
(315, 1, 'aniqueali000@gmail.com', 'INVOICE_CREATE', 'Created invoice #3473 for AAYAN AHMED (Student ID: 895) (Amount: 20600)', '72.255.16.97', '2026-05-05 06:40:25'),
(316, 1, 'aniqueali000@gmail.com', 'STAFF_ADD', 'Created staff account: shakir (Email: s.hussainshah88@gmail.com | Role: accountant)', '72.255.16.97', '2026-05-05 06:48:51'),
(317, 1, 'aniqueali000@gmail.com', 'STAFF_EDIT', 'Updated profile for staff: shakir (Email: s.hussainshah88@gmail.com | ID: 969)', '72.255.16.97', '2026-05-05 06:49:31'),
(318, 1, 'aniqueali000@gmail.com', 'STAFF_EDIT', 'Updated profile for staff: shakir (Email: s.hussainshah88@gmail.com | ID: 969)', '72.255.16.97', '2026-05-05 06:49:52'),
(319, 1, 'aniqueali000@gmail.com', 'ROLE_PERM_UPDATE', 'Updated permissions for role: Accountant (ID: 3). New set: [students,finance,departments,announcements,audit_logs]', '72.255.16.97', '2026-05-05 06:52:08'),
(320, 1, 'aniqueali000@gmail.com', 'STAFF_PERM_UPDATE', 'Updated module permissions for: shakir (Email: s.hussainshah88@gmail.com)', '72.255.16.97', '2026-05-05 06:53:06'),
(321, 1, 'aniqueali000@gmail.com', 'INVOICE_DELETE', 'Deleted invoice #3473 (Regular Admissions 2026 Admission Fee Package (Student: AAYAN AHMED))', '72.255.16.97', '2026-05-05 06:56:30'),
(322, 1, 'aniqueali000@gmail.com', 'STAFF_ADD', 'Created staff account: RAMLA JAHAN (Email: ramlajahanrj00@gmail.com | Role: accountant)', '72.255.16.97', '2026-05-05 07:00:17'),
(323, 1, 'aniqueali000@gmail.com', 'STAFF_PERM_UPDATE', 'Updated module permissions for: RAMLA JAHAN (Email: ramlajahanrj00@gmail.com)', '206.135.165.169', '2026-05-05 07:12:47'),
(324, 1, 'ramlajahanrj00@gmail.com', 'STAFF_PASSWORD_CHANGE', 'Changed their own password.', '72.255.16.97', '2026-05-05 07:39:12');

-- --------------------------------------------------------

--
-- Table structure for table `admit_card_configs`
--

CREATE TABLE `admit_card_configs` (
  `id` int(11) NOT NULL,
  `card_title` varchar(255) DEFAULT 'ADMIT CARD',
  `subtitle` varchar(255) DEFAULT 'Registration Session',
  `provisional_text` varchar(255) DEFAULT 'PROVISIONAL',
  `instructions` text DEFAULT NULL,
  `signature_label` varchar(255) DEFAULT 'Issuing Authority',
  `header_bg_color` varchar(10) DEFAULT '#1e293b',
  `header_text_color` varchar(10) DEFAULT '#ffffff',
  `watermark_text` varchar(255) DEFAULT 'ScholarAims',
  `show_qr` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `label_name` varchar(50) DEFAULT 'Full Name',
  `label_father` varchar(50) DEFAULT 'Father Name',
  `label_course` varchar(50) DEFAULT 'Course / Program',
  `label_phone` varchar(50) DEFAULT 'Contact Number',
  `label_ref` varchar(50) DEFAULT 'Reference ID',
  `label_date` varchar(50) DEFAULT 'Date of Issue',
  `label_status` varchar(50) DEFAULT 'Status',
  `primary_color` varchar(20) DEFAULT '#166534',
  `show_photo` tinyint(1) DEFAULT 1,
  `show_logo` tinyint(1) DEFAULT 1,
  `show_watermark` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admit_card_configs`
--

INSERT INTO `admit_card_configs` (`id`, `card_title`, `subtitle`, `provisional_text`, `instructions`, `signature_label`, `header_bg_color`, `header_text_color`, `watermark_text`, `show_qr`, `created_at`, `updated_at`, `label_name`, `label_father`, `label_course`, `label_phone`, `label_ref`, `label_date`, `label_status`, `primary_color`, `show_photo`, `show_logo`, `show_watermark`) VALUES
(1, 'ADMIT CARD', 'Registration Session', 'PROVISIONAL', '<li>Default instruction</li>', 'Issuing Authority', '#1e293b', '#ffffff', 'ScholarAims', 1, '2026-03-26 00:55:08', '2026-03-26 00:55:08', 'Full Name', 'Father Name', 'Course / Program', 'Contact Number', 'Reference ID', 'Date of Issue', 'Status', '#166534', 1, 1, 1);

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `audience` enum('all','students','parents','teachers') DEFAULT 'all',
  `target_class` varchar(50) DEFAULT 'all',
  `priority` varchar(20) DEFAULT 'info',
  `category` varchar(50) DEFAULT 'General',
  `attachment_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `institution_id`, `title`, `message`, `audience`, `target_class`, `priority`, `category`, `attachment_path`, `created_at`) VALUES
(9, 1, 'tes', 'test', 'teachers', 'all', 'info', 'General', NULL, '2026-05-04 04:57:51');

-- --------------------------------------------------------

--
-- Table structure for table `api_tokens`
--

CREATE TABLE `api_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `api_tokens`
--

INSERT INTO `api_tokens` (`id`, `user_id`, `token`, `expires_at`, `created_at`) VALUES
(1, 1, '7858e56104c0c09d9f474cd58e129e4e87fdb6e68a05547f23e43424b4273abc', '2026-04-25 02:17:29', '2026-03-26 01:17:29');

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `subject_id` int(11) NOT NULL DEFAULT 0,
  `class_name` varchar(50) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `status` enum('present','absent','late','excused') DEFAULT 'present',
  `check_in_time` time DEFAULT NULL,
  `marked_by` int(11) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_sessions`
--

CREATE TABLE `attendance_sessions` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(50) DEFAULT NULL,
  `subject_id` int(11) NOT NULL DEFAULT 0,
  `technology_id` int(11) DEFAULT NULL,
  `token` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `created_by` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `hod_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `institution_id`, `name`, `hod_id`, `description`, `created_at`, `updated_at`) VALUES
(2, 1, 'D.A.E', 1, '', '2026-04-03 04:50:53', '2026-04-03 04:50:53');

-- --------------------------------------------------------

--
-- Table structure for table `exams`
--

CREATE TABLE `exams` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `exam_results`
--

CREATE TABLE `exam_results` (
  `id` int(11) NOT NULL,
  `exam_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `marks_obtained` decimal(5,2) DEFAULT NULL,
  `total_marks` decimal(5,2) DEFAULT NULL,
  `grade` varchar(5) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT 'General',
  `amount` decimal(10,2) NOT NULL,
  `expense_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `added_by` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `expenses`
--

INSERT INTO `expenses` (`id`, `institution_id`, `session_id`, `title`, `category`, `amount`, `expense_date`, `description`, `added_by`, `created_at`) VALUES
(5, 1, NULL, 'Test', 'Other', 12.00, '0000-00-00', 'w', 1, '2026-04-04 21:12:46'),
(7, 1, NULL, '1', 'Other', 100.00, '0000-00-00', '', 1, '2026-04-04 21:20:02'),
(8, 1, NULL, 'Test', 'Rent', 1000.00, '0000-00-00', '', 1, '2026-04-04 21:23:53'),
(9, 1, 1, 'Test', 'Marketing', 1231.00, '2026-04-20', '', 1, '2026-04-19 20:11:59');

-- --------------------------------------------------------

--
-- Table structure for table `fee_invoices`
--

CREATE TABLE `fee_invoices` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `fee_plan_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `due_date` date NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `discount_amount` decimal(10,2) DEFAULT 0.00,
  `discount_reason` varchar(255) DEFAULT NULL,
  `paid_amount` decimal(10,2) DEFAULT 0.00,
  `status` enum('paid','partial','unpaid','overdue') DEFAULT 'unpaid',
  `consumer_number` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `token` varchar(64) DEFAULT NULL,
  `email_sent` tinyint(1) DEFAULT 0,
  `late_fee_applied` tinyint(1) DEFAULT 0,
  `late_fee_amount` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fee_invoices`
--

INSERT INTO `fee_invoices` (`id`, `institution_id`, `session_id`, `student_id`, `fee_plan_id`, `title`, `due_date`, `total_amount`, `discount_amount`, `discount_reason`, `paid_amount`, `status`, `consumer_number`, `created_at`, `token`, `email_sent`, `late_fee_applied`, `late_fee_amount`) VALUES
(2282, 1, 2, 951, 2, 'Annual Tuition & Related Fee Regular (Per Year)', '2026-05-14', 40000.00, 0.00, NULL, 0.00, 'unpaid', '2605000951ec724d', '2026-05-04 04:58:28', '33cc91a43f889a2aa4bc4d91cb7e3785e177c9ddc41433179235c843c1bfa2ce', 0, 0, 0.00),
(2283, 1, 2, 952, 2, 'Annual Tuition & Related Fee Regular (Per Year)', '2026-05-14', 40000.00, 0.00, NULL, 0.00, 'unpaid', '2605000952a8fcf8', '2026-05-04 04:58:28', '587bdc6d03b7980b66b78107cbda05a4e6513f1e2ea4174fc4c3fdafc95e332d', 0, 0, 0.00),
(2284, 1, 2, 899, 3, 'Sir M. Uzair Siddiqui Scholarship Quarter Freeship (QF)', '2026-05-14', 110000.00, 0.00, NULL, 0.00, 'unpaid', '26050008997ea3c6', '2026-05-04 04:58:28', '992ddcaebfd65cb38f1958099de659caa705771c6881cb1a96d3cc3312bf762e', 0, 0, 0.00),
(2285, 1, 2, 901, 1, 'Regular Admissions 2026 Admission Fee Package', '2026-05-14', 20600.00, 0.00, NULL, 0.00, 'unpaid', '2605000901574700', '2026-05-04 04:58:28', '8954e4c1855fb76b212fcca18bce823a93e892a344d53fd04886b11251dc1240', 0, 0, 0.00);

-- --------------------------------------------------------

--
-- Table structure for table `fee_payments`
--

CREATE TABLE `fee_payments` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `invoice_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT 'cash',
  `transaction_ref` varchar(100) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `status` enum('captured','voided') DEFAULT 'captured',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_plans`
--

CREATE TABLE `fee_plans` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `plan_type` enum('admission','tuition','monthly','scholarship','supplementary','custom') NOT NULL DEFAULT 'custom',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `description` text DEFAULT NULL,
  `applies_to_class` varchar(100) DEFAULT NULL COMMENT 'NULL means all classes',
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `session_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fee_plans`
--

INSERT INTO `fee_plans` (`id`, `institution_id`, `name`, `plan_type`, `total_amount`, `description`, `applies_to_class`, `department_id`, `technology_id`, `session_id`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 1, 'Regular Admissions 2026 Admission Fee Package', 'admission', 20600.00, 'One-time admission fee for DAE 2026-2027. Form & Prospectus Rs.1,000 charged separately.', NULL, NULL, NULL, NULL, 1, 1, '2026-04-30 16:29:15', '2026-04-30 18:34:57'),
(2, 1, 'Annual Tuition & Related Fee Regular (Per Year)', 'tuition', 40000.00, 'Annual fee breakdown per year for Regular students. 3-year Program Total: Rs.120,000. With Admission: Rs.140,000.', NULL, NULL, NULL, NULL, 1, 2, '2026-04-30 16:29:15', '2026-04-30 18:34:57'),
(3, 1, 'Sir M. Uzair Siddiqui Scholarship Quarter Freeship (QF)', 'scholarship', 110000.00, 'QF: 25% discount on General Tuition. Applies 1st year only; remaining years at management discretion. Total with Adm: Rs.110,000. First-Time Fee: Rs.50,000.', NULL, NULL, NULL, NULL, 1, 3, '2026-04-30 16:29:15', '2026-04-30 18:34:57'),
(4, 1, 'Sir Fasihuddin Ahmed Scholarship Half Freeship (HF)', 'scholarship', 80000.00, 'HF: 50% discount on fee. Applies 1st year only; remaining at management discretion. Direct children of Active/Retired Armed Forces eligible. Certified Huffaz-e-Quran eligible for HF 1st year only. Total with Adm: Rs.80,000. First-Time Fee: Rs.40,000.', NULL, NULL, NULL, NULL, 1, 4, '2026-04-30 16:29:15', '2026-04-30 18:34:57'),
(5, 1, 'Al-Haj Moulvi Reyazuddin Ahmed Scholarship Full Freeship (FF)', 'scholarship', 50000.00, 'FF: Full tuition waiver; student pays mandatory charges only (~Rs.10,000/yr). Applies 1st year only; remaining at management discretion. Total with Adm: Rs.50,000. First-Time Fee: Rs.30,000.', NULL, NULL, NULL, NULL, 1, 5, '2026-04-30 16:29:15', '2026-04-30 18:34:57'),
(6, 1, 'Supplementary Exam Fee Repeaters (SBTE Registered)', 'supplementary', 3000.00, 'Fee per year for SBTE-registered repeater students sitting Theory + Practical exams.', NULL, NULL, NULL, NULL, 1, 6, '2026-04-30 16:29:15', '2026-04-30 18:34:57');

-- --------------------------------------------------------

--
-- Table structure for table `fee_plan_items`
--

CREATE TABLE `fee_plan_items` (
  `id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `label` varchar(255) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(500) DEFAULT NULL,
  `is_mandatory` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fee_plan_items`
--

INSERT INTO `fee_plan_items` (`id`, `plan_id`, `label`, `amount`, `notes`, `is_mandatory`, `sort_order`) VALUES
(45, 2, 'General Tuition Fee', 30000.00, 'Same for all 3 years', 1, 0),
(46, 2, 'Instructional Material', 1500.00, 'Per year', 1, 1),
(47, 2, 'Identity Card Fee', 300.00, 'Per year', 1, 2),
(48, 2, 'Library Membership Charges', 1000.00, 'Per year', 1, 3),
(49, 2, 'Co-Curricular Activities Charges', 1500.00, 'Per year', 1, 4),
(50, 2, 'Convocation Ceremony Charges', 1000.00, 'Per year', 1, 5),
(51, 2, 'Maintenance Charges', 1700.00, 'Per year', 1, 6),
(52, 2, 'Study Visit', 500.00, 'Per year', 1, 7),
(53, 2, 'Project', 2500.00, 'Per year (1st/2nd/3rd year)', 1, 8),
(69, 4, 'Tuition Fee 1st Year (HF Rate)', 20000.00, '50% discount applied', 1, 0),
(70, 4, 'Tuition Fee 2nd Year (HF Rate)', 20000.00, 'Subject to management approval', 1, 1),
(71, 4, 'Tuition Fee 3rd Year (HF Rate)', 20000.00, 'Subject to management approval', 1, 2),
(72, 4, 'Admission Fee Package', 20000.00, 'Standard admission fee (separate)', 1, 3),
(73, 5, 'Mandatory Charges 1st Year (FF Rate)', 10000.00, 'General tuition fully waived; mandatory charges only', 1, 0),
(74, 5, 'Mandatory Charges 2nd Year (FF Rate)', 10000.00, 'Subject to management approval', 1, 1),
(75, 5, 'Mandatory Charges 3rd Year (FF Rate)', 10000.00, 'Subject to management approval', 1, 2),
(76, 5, 'Admission Fee Package', 20000.00, 'Standard admission fee (separate)', 1, 3),
(77, 6, '1st Year Theory + Practical', 1000.00, 'Per exam session', 1, 0),
(78, 6, '2nd Year Theory + Practical', 1000.00, 'Per exam session', 1, 1),
(79, 6, '3rd Year Theory + Practical', 1000.00, 'Per exam session', 1, 2),
(80, 3, 'Tuition Fee 1st Year (QF Rate)', 30000.00, '25% discount applied on General Tuition only', 1, 0),
(81, 3, 'Tuition Fee 2nd Year (QF Rate)', 30000.00, 'Subject to management approval', 1, 1),
(82, 3, 'Tuition Fee 3rd Year (QF Rate)', 30000.00, 'Subject to management approval', 1, 2),
(83, 3, 'Admission Fee Package', 20000.00, 'Standard admission fee (separate)', 1, 3),
(95, 1, 'Admission Fee', 6500.00, '', 1, 0),
(96, 1, 'Development Charges', 4000.00, '', 1, 1),
(97, 1, 'Provisional Certificate Fee', 300.00, '', 1, 2),
(98, 1, 'SBTE Registration Form & Card', 300.00, '', 1, 3),
(99, 1, 'Lab Charges', 1000.00, '', 1, 4),
(100, 1, 'Sports Activity', 1000.00, '', 1, 5),
(101, 1, 'Orientation Charges', 2000.00, '', 1, 6),
(102, 1, 'Security Charges', 1500.00, '', 1, 7),
(103, 1, 'Miscellaneous Charges', 3000.00, 'Includes Form & Prospectus if applicable', 1, 8),
(104, 1, 'Form & Prospectus Fee', 1000.00, 'Charged separately at time of admission', 1, 9);

-- --------------------------------------------------------

--
-- Table structure for table `fee_structures`
--

CREATE TABLE `fee_structures` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `class_name` varchar(50) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `category` varchar(100) NOT NULL DEFAULT 'General',
  `title` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `frequency` enum('monthly','yearly','one-time') DEFAULT 'monthly',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fee_structures`
--

INSERT INTO `fee_structures` (`id`, `institution_id`, `class_name`, `department_id`, `technology_id`, `category`, `title`, `amount`, `frequency`, `created_at`, `description`, `is_active`, `sort_order`) VALUES
(6, 1, NULL, NULL, NULL, 'Tuition', 'General Tuition Fee Regular', 30000.00, 'yearly', '2026-04-30 16:29:15', 'Annual General Tuition for Regular students (DAE 2026-27)', 1, 1),
(7, 1, NULL, NULL, NULL, 'Scholarship', 'General Tuition Fee QF Scholarship', 30000.00, 'yearly', '2026-04-30 16:29:15', 'Annual fee for Quarter Freeship (QF) scholarship holders', 1, 2),
(8, 1, NULL, NULL, NULL, 'Scholarship', 'General Tuition Fee HF Scholarship', 20000.00, 'yearly', '2026-04-30 16:29:15', 'Annual fee for Half Freeship (HF) scholarship holders', 1, 3),
(9, 1, NULL, NULL, NULL, 'Scholarship', 'General Tuition Fee FF Scholarship', 10000.00, 'yearly', '2026-04-30 16:29:15', 'Annual fee for Full Freeship (FF) scholarship holders', 1, 4),
(10, 1, NULL, NULL, NULL, 'Examination', 'Supplementary Exam Fee', 1000.00, '', '2026-04-30 16:29:15', 'Per-year fee for SBTE Registered repeater students', 1, 5),
(11, 1, NULL, NULL, NULL, 'Admission', 'Re-Admission Fee (SBTE Unregistered)', 20000.00, '', '2026-04-30 16:29:15', '50% Admission + 1st Year Tuition as per re-admission policy', 1, 6);

-- --------------------------------------------------------

--
-- Table structure for table `global_attendance`
--

CREATE TABLE `global_attendance` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `att_date` date NOT NULL,
  `checkin_time` time DEFAULT NULL,
  `checkout_time` time DEFAULT NULL,
  `status` enum('present','absent','late','leave') DEFAULT 'present',
  `absence_alert_sent` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `global_attendance_settings`
--

CREATE TABLE `global_attendance_settings` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `enable_scanning` tinyint(1) DEFAULT 1,
  `checkin_start` time DEFAULT NULL,
  `checkin_end` time DEFAULT NULL,
  `late_starts_at` time DEFAULT '08:00:00',
  `checkout_start` time DEFAULT NULL,
  `checkout_end` time DEFAULT NULL,
  `messaging_mode` enum('sms','whatsapp') DEFAULT 'sms',
  `enable_sms` tinyint(1) DEFAULT 0,
  `twilio_sid` varchar(100) DEFAULT NULL,
  `twilio_token` varchar(100) DEFAULT NULL,
  `twilio_phone` varchar(50) DEFAULT NULL,
  `sms_template_checkout` text DEFAULT NULL,
  `sms_template_checkin` text DEFAULT NULL,
  `sms_template_absent` text DEFAULT NULL,
  `last_absence_alert_date` date DEFAULT NULL,
  `messaging_service` enum('twilio','aisms','telerivet','smsgate_cloud','smsgate_local') DEFAULT 'twilio',
  `aisms_secret` text DEFAULT NULL,
  `aisms_mode` enum('devices','credits') DEFAULT 'devices',
  `aisms_device` varchar(255) DEFAULT NULL,
  `aisms_whatsapp_account` varchar(255) DEFAULT NULL,
  `auto_send_sms` tinyint(1) DEFAULT 0,
  `enable_sms_checkin` tinyint(1) DEFAULT 1,
  `enable_sms_checkout` tinyint(1) DEFAULT 1,
  `enable_sms_absent` tinyint(1) DEFAULT 1,
  `sms_template_announcement` text DEFAULT NULL,
  `enable_sms_announcement` tinyint(1) DEFAULT 1,
  `sms_template_fees` text DEFAULT NULL,
  `enable_sms_fees` tinyint(1) DEFAULT 1,
  `telerivet_api_key` text DEFAULT NULL,
  `telerivet_project_id` varchar(255) DEFAULT NULL,
  `telerivet_phone_id` varchar(255) DEFAULT NULL,
  `sms_batch_size` int(11) DEFAULT 10,
  `sms_batch_delay` int(11) DEFAULT 1500,
  `late_fee_type` enum('fixed','percentage') DEFAULT 'fixed',
  `late_fee_value` decimal(10,2) DEFAULT 0.00,
  `late_fee_grace_days` int(11) DEFAULT 0,
  `smsgate_username` varchar(100) DEFAULT NULL,
  `smsgate_password` varchar(100) DEFAULT NULL,
  `smsgate_local_ip` varchar(50) DEFAULT NULL,
  `smsgate_local_port` int(11) DEFAULT 8080,
  `smsgate_device_id` varchar(100) DEFAULT NULL,
  `smsgate_cloud_url` varchar(255) DEFAULT 'api.sms-gate.app:443',
  `auto_mark_absent` tinyint(1) DEFAULT 0,
  `absent_process_time` time DEFAULT '18:00:00',
  `working_days` varchar(255) DEFAULT 'Mon,Tue,Wed,Thu,Fri,Sat'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `global_attendance_settings`
--

INSERT INTO `global_attendance_settings` (`id`, `institution_id`, `enable_scanning`, `checkin_start`, `checkin_end`, `late_starts_at`, `checkout_start`, `checkout_end`, `messaging_mode`, `enable_sms`, `twilio_sid`, `twilio_token`, `twilio_phone`, `sms_template_checkout`, `sms_template_checkin`, `sms_template_absent`, `last_absence_alert_date`, `messaging_service`, `aisms_secret`, `aisms_mode`, `aisms_device`, `aisms_whatsapp_account`, `auto_send_sms`, `enable_sms_checkin`, `enable_sms_checkout`, `enable_sms_absent`, `sms_template_announcement`, `enable_sms_announcement`, `sms_template_fees`, `enable_sms_fees`, `telerivet_api_key`, `telerivet_project_id`, `telerivet_phone_id`, `sms_batch_size`, `sms_batch_delay`, `late_fee_type`, `late_fee_value`, `late_fee_grace_days`, `smsgate_username`, `smsgate_password`, `smsgate_local_ip`, `smsgate_local_port`, `smsgate_device_id`, `smsgate_cloud_url`, `auto_mark_absent`, `absent_process_time`, `working_days`) VALUES
(1, 1, 1, '09:00:00', '10:20:00', '09:50:00', '10:00:00', '10:12:00', 'sms', 0, '', '', '', 'Hello [Student Name] [Time] [Date] [Student Class/Year] Roll Number is [Roll No]', 'Hello [Student Name] [Time] [Date] [Student Class/Year] Roll Number is [Roll No]', 'Absent [Student Name] [Time] [Date] [Student Class/Year] Roll Number is [Roll No]\r\n', NULL, 'smsgate_cloud', '', 'devices', '81b57637404c89d2', '', 0, 1, 1, 0, 'Announcements: [Message] [Student Class/Year] Roll Number is [Roll No]\r\n[Time] [Date]', 1, '[Time] [Date] Fee Alert: [Student Name], Year: [Student Class/Year], Roll Number: [Roll No]\r\nYour invoice for [Month] amounting to [Amount] is now due.\r\nPlease ensure timely payment to avoid any penalty charges.', 1, 'X4Og8XZpQSLkCX9Dq0f8o3d4bWV2TnlIcG56Yk4wWUhrWm5tcklqK3RZKzltZWFvbmZjbHpMYzBRNkFWRy9iWXRWTXROTVpYMUhISTBHaTY=', 'PJe224d074470eee1c', 'PNbdc023586ea235df', 10, 0, 'percentage', 20.00, 0, 'XJ8B4G', 'zaL8mzyWuUzlOL7yytaL4nEwdERNSXZmWER0TXZHWWZSbjlXUmc9PQ==', '', 8080, 'lQYylbSCdn9qeNRC2f5Ne', 'api.sms-gate.app:443', 1, '11:15:00', 'Mon,Wed,Thu,Fri,Sat');

-- --------------------------------------------------------

--
-- Table structure for table `global_attendance_sms`
--

CREATE TABLE `global_attendance_sms` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `twilio_sid` varchar(255) DEFAULT NULL,
  `twilio_token` varchar(255) DEFAULT NULL,
  `twilio_phone` varchar(50) DEFAULT NULL,
  `enable_sms` tinyint(1) DEFAULT 0,
  `message_template` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `global_attendance_sms_logs`
--

CREATE TABLE `global_attendance_sms_logs` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT 0,
  `check_type` enum('checkin','checkout','absence') NOT NULL,
  `sent_at` datetime NOT NULL,
  `phone_number` varchar(20) NOT NULL,
  `status` enum('sent','failed') DEFAULT 'sent',
  `error_message` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `global_attendance_sms_logs`
--

INSERT INTO `global_attendance_sms_logs` (`id`, `institution_id`, `student_id`, `check_type`, `sent_at`, `phone_number`, `status`, `error_message`) VALUES
(1, 1, 1, 'checkin', '2026-03-26 21:26:39', '923132359969', 'sent', NULL),
(2, 1, 1, 'checkin', '2026-03-26 21:33:01', '923132359969', 'sent', NULL),
(3, 1, 2, 'checkin', '2026-03-26 21:39:12', '923132359969', 'sent', NULL),
(4, 1, 1, 'checkin', '2026-03-26 23:59:40', '923132359969', 'sent', NULL),
(5, 1, 1, 'checkin', '2026-03-27 00:06:41', '923343048529', 'sent', NULL),
(6, 1, 1, 'checkin', '2026-03-27 00:08:03', '923343048529', 'sent', NULL),
(7, 1, 2, 'checkin', '2026-03-27 00:10:31', '923343048529', 'sent', NULL),
(8, 1, 1, 'checkin', '2026-03-27 00:11:20', '923343048529', 'sent', NULL),
(9, 1, 2, 'checkin', '2026-03-27 00:11:58', '923343048529', 'sent', NULL),
(10, 1, 1, 'checkin', '2026-03-27 01:17:08', '923343048529', 'sent', NULL),
(11, 1, 2, 'checkin', '2026-03-27 16:47:25', '923343048529', 'sent', NULL),
(12, 1, 1, 'checkin', '2026-03-28 02:08:37', '923343048529', 'sent', NULL),
(13, 1, 2, 'checkin', '2026-03-28 02:09:08', '923343048529', 'sent', NULL),
(14, 1, 2, 'checkin', '2026-03-28 02:09:25', '923343048529', 'sent', NULL),
(15, 1, 2, 'checkin', '2026-03-28 02:10:19', '923343048529', 'sent', NULL),
(16, 1, 1, 'checkin', '2026-03-28 03:46:22', '923343048529', 'sent', NULL),
(17, 1, 1, 'checkin', '2026-03-28 03:47:00', '923343048529', 'sent', NULL),
(18, 1, 2, 'checkin', '2026-03-28 03:47:00', '923343048529', 'sent', NULL),
(19, 1, 1, 'checkin', '2026-03-28 03:47:01', '923343048529', 'sent', NULL),
(20, 1, 2, 'checkin', '2026-03-28 03:47:01', '923343048529', 'sent', NULL),
(21, 1, 1, 'checkin', '2026-03-28 04:09:33', '923343048529', 'sent', NULL),
(22, 1, 2, 'checkin', '2026-03-28 04:09:33', '923343048529', 'sent', NULL),
(23, 1, 1, 'checkin', '2026-03-28 04:10:25', '923343048529', 'sent', NULL),
(24, 1, 2, 'checkin', '2026-03-28 04:10:26', '923343048529', 'sent', NULL),
(25, 1, 1, 'checkin', '2026-03-28 04:10:26', '923343048529', 'sent', NULL),
(26, 1, 2, 'checkin', '2026-03-28 04:10:27', '923343048529', 'sent', NULL),
(27, 1, 1, 'checkin', '2026-03-28 04:10:27', '923343048529', 'sent', NULL),
(28, 1, 2, 'checkin', '2026-03-28 04:10:31', '923343048529', 'sent', NULL),
(29, 1, 1, 'checkin', '2026-03-28 04:10:31', '923343048529', 'sent', NULL),
(30, 1, 2, 'checkin', '2026-03-28 04:10:32', '923343048529', 'sent', NULL),
(31, 1, 1, 'checkin', '2026-03-28 04:10:32', '923343048529', 'sent', NULL),
(32, 1, 2, 'checkin', '2026-03-28 04:10:32', '923343048529', 'sent', NULL),
(33, 1, 1, 'checkin', '2026-03-28 04:11:35', '923343048529', 'sent', NULL),
(34, 1, 2, 'checkin', '2026-03-28 04:11:35', '923343048529', 'sent', NULL),
(35, 1, 1, 'checkin', '2026-03-28 05:31:07', '923343048529', 'sent', NULL),
(36, 1, 2, 'checkin', '2026-03-28 05:31:08', '923343048529', 'sent', NULL),
(37, 1, 2, 'checkin', '2026-03-28 05:38:33', '923343048529', 'sent', NULL),
(38, 1, 2, 'checkin', '2026-03-28 06:15:32', '923343048529', 'sent', NULL),
(39, 1, 2, 'checkin', '2026-03-28 06:16:27', '923343048529', 'sent', NULL),
(40, 1, 1, 'checkin', '2026-03-28 06:20:34', '923343048529', 'sent', NULL),
(41, 1, 1, 'checkin', '2026-03-28 06:33:14', '923343048529', 'sent', NULL),
(42, 1, 2, 'checkin', '2026-03-28 06:33:15', '923343048529', 'sent', NULL),
(43, 1, 3, 'checkin', '2026-03-28 06:33:15', '03010020668', 'sent', NULL),
(44, 1, 1, 'checkin', '2026-03-28 06:35:35', '923343048529', 'sent', NULL),
(45, 1, 2, 'checkin', '2026-03-28 06:35:35', '923343048529', 'sent', NULL),
(46, 1, 3, 'checkin', '2026-03-28 06:35:37', '03010020668', 'sent', NULL),
(47, 1, 1, 'checkin', '2026-03-28 06:36:25', '923343048529', 'sent', NULL),
(48, 1, 2, 'checkin', '2026-03-28 06:36:25', '923343048529', 'sent', NULL),
(49, 1, 3, 'checkin', '2026-03-28 06:36:26', '03010020668', 'sent', NULL),
(50, 1, 1, 'checkin', '2026-03-28 06:36:26', '923343048529', 'sent', NULL),
(51, 1, 2, 'checkin', '2026-03-28 06:36:27', '923343048529', 'sent', NULL),
(52, 1, 3, 'checkin', '2026-03-28 06:36:30', '03010020668', 'sent', NULL),
(53, 1, 3, 'checkin', '2026-03-28 06:45:27', '03010020668', 'sent', NULL),
(54, 1, 3, 'checkin', '2026-03-28 07:07:03', '03010020668', 'sent', NULL),
(55, 1, 1, 'checkin', '2026-03-28 07:07:51', '923343048529', 'sent', NULL),
(56, 1, 2, 'checkin', '2026-03-28 07:07:52', '923343048529', 'sent', NULL),
(57, 1, 3, 'checkin', '2026-03-28 07:07:54', '03010020668', 'sent', NULL),
(58, 1, 3, 'checkin', '2026-03-28 07:15:53', '03010020668', 'sent', NULL),
(59, 1, 3, 'checkin', '2026-03-28 10:47:55', '03010020668', 'sent', NULL),
(60, 1, 3, 'checkin', '2026-03-28 10:47:56', '03010020668', 'sent', NULL),
(61, 1, 3, 'checkin', '2026-03-28 10:47:56', '03010020668', 'sent', NULL),
(62, 1, 1, 'checkin', '2026-03-28 10:47:57', '923343048529', 'sent', NULL),
(63, 1, 1, 'checkin', '2026-03-28 10:49:18', '923343048529', 'sent', NULL),
(64, 1, 2, 'checkin', '2026-03-28 10:49:22', '923343048529', 'sent', NULL),
(65, 1, 3, 'checkin', '2026-03-28 10:49:24', '03010020668', 'sent', NULL),
(66, 1, 3, 'checkin', '2026-03-28 10:57:42', '03010020668', 'sent', NULL),
(67, 1, 3, 'checkin', '2026-03-28 10:59:46', '03010020668', 'sent', NULL),
(68, 1, 2, 'checkin', '2026-03-28 10:59:59', '923343048529', 'sent', NULL),
(69, 1, 1, 'checkin', '2026-03-28 11:00:02', '923343048529', 'sent', NULL),
(70, 1, 1, 'checkin', '2026-03-28 11:08:26', '923343048529', 'sent', NULL),
(71, 1, 2, 'checkin', '2026-03-28 11:08:27', '923343048529', 'sent', NULL),
(72, 1, 3, 'checkin', '2026-03-28 11:08:27', '03010020668', 'sent', NULL),
(73, 1, 0, 'checkin', '2026-03-28 11:08:31', '923343048529', 'sent', NULL),
(74, 1, 0, 'checkin', '2026-03-28 11:11:41', '923343048529', 'sent', NULL),
(75, 1, 3, 'checkin', '2026-03-29 03:56:12', '03010020668', 'sent', NULL),
(76, 1, 3, 'checkin', '2026-03-29 03:56:53', '03010020668', 'sent', NULL),
(77, 1, 1, 'checkin', '2026-03-29 04:30:26', '923343048529', 'sent', NULL),
(78, 1, 1, 'checkin', '2026-03-30 03:50:07', '923343048529', 'sent', NULL),
(79, 1, 2, 'checkin', '2026-03-30 03:50:08', '923343048529', 'sent', NULL),
(80, 1, 3, 'checkin', '2026-03-30 03:50:08', '03010020668', 'sent', NULL),
(81, 1, 1, 'checkin', '2026-03-30 03:54:24', '923343048529', 'sent', NULL),
(82, 1, 2, 'checkin', '2026-03-30 03:54:26', '923343048529', 'sent', NULL),
(83, 1, 3, 'checkin', '2026-03-30 03:54:26', '03010020668', 'sent', NULL),
(84, 1, 1, 'checkin', '2026-03-30 04:04:51', '923343048529', 'sent', NULL),
(85, 1, 2, 'checkin', '2026-03-30 04:04:52', '923343048529', 'sent', NULL),
(86, 1, 3, 'checkin', '2026-03-30 04:04:52', '03010020668', 'sent', NULL),
(87, 1, 1, 'checkin', '2026-03-31 01:49:31', '923343048529', 'sent', NULL),
(88, 1, 2, 'checkin', '2026-03-31 01:49:31', '923343048529', 'sent', NULL),
(89, 1, 1, 'checkin', '2026-03-31 01:50:47', '923343048529', 'sent', NULL),
(90, 1, 2, 'checkin', '2026-03-31 01:50:48', '923343048529', 'sent', NULL),
(91, 1, 1, 'checkin', '2026-03-31 02:46:44', '923343048529', 'sent', NULL),
(92, 1, 2, 'checkin', '2026-03-31 02:47:28', '923343048529', 'sent', NULL),
(93, 1, 1, 'checkin', '2026-03-31 02:47:54', '923343048529', 'sent', NULL),
(94, 1, 2, 'checkin', '2026-03-31 02:47:55', '923343048529', 'sent', NULL),
(95, 1, 2, 'checkin', '2026-03-31 02:49:55', '923343048529', 'sent', NULL),
(96, 1, 1, 'checkin', '2026-03-31 02:49:56', '923343048529', 'sent', NULL),
(97, 1, 1, 'checkin', '2026-03-31 02:50:06', '923343048529', 'sent', NULL),
(98, 1, 1, 'checkin', '2026-04-01 14:55:58', '923343048529', 'sent', NULL),
(99, 1, 1, 'checkin', '2026-04-01 14:57:57', '923343048529', 'sent', NULL),
(100, 1, 2, 'checkin', '2026-04-01 14:57:58', '923343048529', 'sent', NULL),
(101, 1, 0, 'checkin', '2026-04-01 14:57:58', '923343048529', 'sent', NULL),
(102, 1, 1, 'checkin', '2026-04-02 10:36:22', '+923343048529', 'sent', NULL),
(103, 1, 2, 'checkin', '2026-04-02 10:36:22', '+923343048529', 'sent', NULL),
(104, 1, 4, 'checkin', '2026-04-02 10:36:23', '+923010020668', 'sent', NULL),
(105, 1, 1, 'checkin', '2026-04-02 10:37:03', '+923343048529', 'sent', NULL),
(106, 1, 2, 'checkin', '2026-04-02 10:37:04', '+923343048529', 'sent', NULL),
(107, 1, 4, 'checkin', '2026-04-02 10:37:04', '+923010020668', 'sent', NULL),
(108, 1, 4, 'checkin', '2026-04-02 10:37:34', '+923010020668', 'sent', NULL),
(109, 1, 1, 'checkin', '2026-04-02 10:38:33', '+923343048529', 'sent', NULL),
(110, 1, 2, 'checkin', '2026-04-02 10:39:56', '+923343048529', 'sent', NULL),
(111, 1, 3, 'checkin', '2026-04-02 11:58:30', '+923010020668', 'sent', NULL),
(112, 1, 3, 'checkin', '2026-04-02 11:58:31', '+923010020668', 'sent', NULL),
(113, 1, 3, 'checkin', '2026-04-02 11:58:31', '+923010020668', 'sent', NULL),
(114, 1, 3, 'checkin', '2026-04-02 11:58:32', '+923010020668', 'sent', NULL),
(115, 1, 3, 'checkin', '2026-04-02 12:06:09', '+923010020668', 'sent', NULL),
(116, 1, 3, 'checkin', '2026-04-03 09:46:28', '+923010020668', 'sent', NULL),
(117, 1, 1, 'checkin', '2026-04-03 09:53:34', '+923343048529', 'sent', NULL),
(118, 1, 4, 'checkin', '2026-04-05 04:44:50', '+923010020668', 'sent', NULL),
(119, 1, 4, 'checkin', '2026-04-05 04:44:51', '+923010020668', 'sent', NULL),
(120, 1, 4, 'checkin', '2026-04-05 04:47:01', '+923010020668', 'sent', NULL),
(121, 1, 4, 'checkin', '2026-04-05 22:07:02', '+923010020668', 'sent', NULL),
(122, 1, 2, 'checkin', '2026-04-05 22:07:03', '+923343048529', 'sent', NULL),
(123, 1, 3, 'checkin', '2026-04-05 22:07:03', '+923010020668', 'sent', NULL),
(124, 1, 3, 'checkin', '2026-04-05 22:11:48', '+923010020668', 'sent', NULL),
(125, 1, 1, 'checkin', '2026-04-05 22:46:55', '+923343048529', 'sent', NULL),
(126, 1, 1, 'checkin', '2026-04-05 22:47:53', '+923343048529', 'sent', NULL),
(127, 1, 1, 'checkin', '2026-04-05 22:48:36', '+923343048529', 'sent', NULL),
(128, 1, 2, 'checkin', '2026-04-05 22:48:45', '+923343048529', 'sent', NULL),
(129, 1, 1, 'checkin', '2026-04-05 22:52:02', '+923343048529', 'sent', NULL),
(130, 1, 2, 'checkin', '2026-04-05 22:52:16', '+923343048529', 'sent', NULL),
(131, 1, 2, 'checkin', '2026-04-05 22:55:05', '+923343048529', 'sent', NULL),
(132, 1, 1, 'checkin', '2026-04-05 22:55:11', '+923343048529', 'sent', NULL),
(133, 1, 1, 'checkin', '2026-04-05 22:55:24', '+923343048529', 'sent', NULL),
(134, 1, 2, 'checkin', '2026-04-05 22:55:31', '+923343048529', 'sent', NULL),
(135, 1, 1, 'checkin', '2026-04-05 22:57:01', '+923343048529', 'sent', NULL),
(136, 1, 2, 'checkin', '2026-04-05 22:57:09', '+923343048529', 'sent', NULL),
(137, 1, 2, 'checkin', '2026-04-05 22:57:19', '+923343048529', 'sent', NULL),
(138, 1, 1, 'checkin', '2026-04-05 22:57:27', '+923343048529', 'sent', NULL),
(139, 1, 4, 'checkin', '2026-04-05 22:57:32', '+923010020668', 'sent', NULL),
(140, 1, 4, 'checkin', '2026-04-05 23:43:33', '+923010020668', 'sent', NULL),
(141, 1, 3, 'checkin', '2026-04-06 02:57:39', '+923010020668', 'sent', NULL),
(142, 1, 4, 'checkin', '2026-04-06 03:56:10', '+923010020668', 'sent', NULL),
(143, 1, 4, 'checkin', '2026-04-06 03:56:11', '+923010020668', 'sent', NULL),
(144, 1, 4, 'checkin', '2026-04-06 03:56:13', '+923010020668', 'sent', NULL),
(145, 1, 4, '', '2026-04-06 04:12:31', '+923010020668', 'sent', NULL),
(146, 1, 4, '', '2026-04-06 04:13:12', '+923010020668', 'sent', NULL),
(147, 1, 1, '', '2026-04-06 19:33:24', '+923343048529', 'sent', NULL),
(148, 1, 1, '', '2026-04-06 19:35:09', '+923343048529', 'sent', NULL),
(149, 1, 2, '', '2026-04-06 19:40:10', '+923343048529', 'sent', NULL),
(150, 1, 2, '', '2026-04-06 20:00:15', '+923343048529', 'sent', NULL),
(151, 1, 2, '', '2026-04-07 09:24:18', '+923343048529', 'sent', NULL),
(152, 1, 3, '', '2026-04-07 09:33:03', '+923010020668', 'sent', NULL),
(153, 1, 3, '', '2026-04-08 10:14:06', '+923010020668', 'sent', NULL),
(154, 1, 3, '', '2026-04-08 10:16:02', '+923010020668', 'sent', NULL),
(155, 1, 899, '', '2026-04-14 09:51:11', '+3162933881', 'sent', NULL),
(156, 1, 900, '', '2026-04-14 09:55:13', '+923002517346', 'sent', NULL),
(157, 1, 703, '', '2026-04-17 09:32:48', '+923452159988', 'sent', NULL),
(158, 1, 703, '', '2026-04-17 09:33:04', '+923452159988', 'sent', NULL),
(159, 1, 900, '', '2026-04-18 17:53:10', '+923002517346', 'sent', NULL),
(160, 1, 897, '', '2026-04-20 01:30:42', '0315-8655988', 'sent', NULL),
(161, 1, 896, '', '2026-04-20 01:30:43', '0315-8655987', 'sent', NULL),
(162, 1, 897, '', '2026-04-20 01:30:43', '0315-8655988', 'sent', NULL),
(163, 1, 895, '', '2026-04-28 13:25:09', '0315-8655987', 'sent', NULL),
(164, 1, 899, '', '2026-05-01 02:19:00', '+923162933881', 'sent', NULL),
(165, 1, 902, '', '2026-05-01 02:19:00', '0333-3268252', 'sent', NULL),
(166, 1, 899, '', '2026-05-01 02:19:01', '+923162933881', 'sent', NULL),
(167, 1, 900, '', '2026-05-01 02:19:02', '+923002517346', 'sent', NULL),
(168, 1, 900, '', '2026-05-01 02:46:40', '+923002517346', 'sent', NULL),
(169, 1, 900, '', '2026-05-01 02:46:41', '+923002517346', 'sent', NULL),
(170, 1, 900, '', '2026-05-01 02:55:53', '+923002517346', 'sent', NULL),
(171, 1, 900, '', '2026-05-01 02:55:54', '+923002517346', 'sent', NULL),
(172, 1, 344, '', '2026-05-04 03:45:11', '3362050696', 'sent', NULL),
(173, 1, 345, '', '2026-05-04 03:45:12', '3171107092', 'sent', NULL),
(174, 1, 346, '', '2026-05-04 03:45:12', '3164361347', 'sent', NULL),
(175, 1, 347, '', '2026-05-04 03:45:13', '0319-3456762', 'sent', NULL),
(176, 1, 348, '', '2026-05-04 03:45:14', '3002925763', 'sent', NULL),
(177, 1, 349, '', '2026-05-04 03:45:15', '3159262084', 'sent', NULL),
(178, 1, 350, '', '2026-05-04 03:45:15', '3122688381', 'sent', NULL),
(179, 1, 351, '', '2026-05-04 03:45:16', '0314-2397604', 'sent', NULL),
(180, 1, 352, '', '2026-05-04 03:45:17', '3202305073', 'sent', NULL),
(181, 1, 353, '', '2026-05-04 03:45:17', '3151262209', 'sent', NULL),
(182, 1, 354, '', '2026-05-04 03:45:18', '3353329670', 'sent', NULL),
(183, 1, 355, '', '2026-05-04 03:45:19', '3197342344', 'sent', NULL),
(184, 1, 412, '', '2026-05-04 03:45:19', '0316-8100335', 'sent', NULL),
(185, 1, 413, '', '2026-05-04 03:45:20', '0300-2535203', 'sent', NULL),
(186, 1, 414, '', '2026-05-04 03:45:21', '0333-3519321', 'sent', NULL),
(187, 1, 415, '', '2026-05-04 03:45:21', '0311-8247940', 'sent', NULL),
(188, 1, 416, '', '2026-05-04 03:45:22', '0308-2419606', 'sent', NULL),
(189, 1, 417, '', '2026-05-04 03:45:23', '0370-0559451', 'sent', NULL),
(190, 1, 418, '', '2026-05-04 03:45:23', '0324-2311840', 'sent', NULL),
(191, 1, 419, '', '2026-05-04 03:45:24', '0336-3049255', 'sent', NULL),
(192, 1, 420, '', '2026-05-04 03:45:25', '0330-2860787', 'sent', NULL),
(193, 1, 421, '', '2026-05-04 03:45:25', '0328-2369985', 'sent', NULL),
(194, 1, 422, '', '2026-05-04 03:45:26', '3432706260', 'sent', NULL),
(195, 1, 423, '', '2026-05-04 03:45:27', '3120248372', 'sent', NULL),
(196, 1, 424, '', '2026-05-04 03:45:27', '0314-4532190', 'sent', NULL),
(197, 1, 425, '', '2026-05-04 03:45:28', '0310-2604240', 'sent', NULL),
(198, 1, 426, '', '2026-05-04 03:45:29', '3161014644', 'sent', NULL),
(199, 1, 427, '', '2026-05-04 03:45:29', '3132205817', 'sent', NULL),
(200, 1, 428, '', '2026-05-04 03:45:30', '0316-3217746', 'sent', NULL),
(201, 1, 429, '', '2026-05-04 03:45:32', '3183310023', 'sent', NULL),
(202, 1, 431, '', '2026-05-04 03:45:41', '3122834789', 'sent', NULL),
(203, 1, 432, '', '2026-05-04 03:45:42', '3147213847', 'sent', NULL),
(204, 1, 433, '', '2026-05-04 03:45:43', '3113047446', 'sent', NULL),
(205, 1, 434, '', '2026-05-04 03:45:43', '3403402855', 'sent', NULL),
(206, 1, 435, '', '2026-05-04 03:45:44', '3162427796', 'sent', NULL),
(207, 1, 436, '', '2026-05-04 03:45:45', '3102063427', 'sent', NULL),
(208, 1, 437, '', '2026-05-04 03:45:45', '0370-9143148', 'sent', NULL),
(209, 1, 438, '', '2026-05-04 03:45:46', '3313499409', 'sent', NULL),
(210, 1, 439, '', '2026-05-04 03:45:47', '0312-1019701', 'sent', NULL),
(211, 1, 440, '', '2026-05-04 03:45:47', '0345-2925890', 'sent', NULL),
(212, 1, 441, '', '2026-05-04 03:45:48', '3022310780', 'sent', NULL),
(213, 1, 442, '', '2026-05-04 03:45:49', '3413496990', 'sent', NULL),
(214, 1, 443, '', '2026-05-04 03:45:49', '3062278669', 'sent', NULL),
(215, 1, 444, '', '2026-05-04 03:45:50', '0333-3184605', 'sent', NULL),
(216, 1, 445, '', '2026-05-04 03:45:51', '3322621884', 'sent', NULL),
(217, 1, 446, '', '2026-05-04 03:45:51', '3002535372', 'sent', NULL),
(218, 1, 447, '', '2026-05-04 03:45:52', '3408354314', 'sent', NULL),
(219, 1, 448, '', '2026-05-04 03:45:53', '3161612500', 'sent', NULL),
(220, 1, 449, '', '2026-05-04 03:45:53', '0300-2943285', 'sent', NULL),
(221, 1, 951, '', '2026-05-04 09:42:34', '+923010020668', 'sent', NULL),
(222, 1, 952, '', '2026-05-04 09:42:35', '+923010020668', 'sent', NULL),
(223, 1, 899, '', '2026-05-04 09:42:36', '+923162933881', 'sent', NULL),
(224, 1, 901, '', '2026-05-04 09:42:37', '+923000580623', 'sent', NULL),
(225, 1, 952, '', '2026-05-04 09:54:16', '+923010020668', 'sent', NULL),
(226, 1, 899, '', '2026-05-04 09:54:17', '+923162933881', 'sent', NULL),
(227, 1, 901, '', '2026-05-04 09:54:18', '+923000580623', 'sent', NULL),
(228, 1, 951, '', '2026-05-04 09:54:23', '+923010020668', 'sent', NULL),
(229, 1, 951, '', '2026-05-04 09:54:48', '+923010020668', 'sent', NULL),
(230, 1, 952, '', '2026-05-04 09:54:49', '+923010020668', 'sent', NULL),
(231, 1, 899, '', '2026-05-04 09:54:50', '+923162933881', 'sent', NULL),
(232, 1, 901, '', '2026-05-04 09:54:51', '+923000580623', 'sent', NULL),
(233, 1, 952, '', '2026-05-04 09:57:12', '+923010020668', 'sent', NULL),
(234, 1, 0, '', '2026-05-04 09:57:53', '03132359969', 'sent', NULL),
(235, 1, 951, '', '2026-05-04 09:58:30', '+923010020668', 'sent', NULL),
(236, 1, 952, '', '2026-05-04 09:58:31', '+923010020668', 'sent', NULL),
(237, 1, 899, '', '2026-05-04 09:58:32', '+923162933881', 'sent', NULL),
(238, 1, 901, '', '2026-05-04 09:58:34', '+923000580623', 'sent', NULL),
(239, 1, 872, '', '2026-05-05 00:25:29', '0370-8696909', 'sent', NULL),
(240, 1, 446, '', '2026-05-05 00:29:09', '3002535372', 'sent', NULL),
(241, 1, 446, '', '2026-05-05 00:29:09', '3002535372', 'sent', NULL),
(242, 1, 898, '', '2026-05-05 00:33:16', '03292203515', 'sent', NULL),
(243, 1, 933, '', '2026-05-05 00:33:16', '+923144664501', 'sent', NULL),
(244, 1, 934, '', '2026-05-05 00:33:17', '+923333049858', 'sent', NULL),
(245, 1, 935, '', '2026-05-05 00:33:17', '+923178715281', 'sent', NULL),
(246, 1, 936, '', '2026-05-05 00:33:18', '+923142221737', 'sent', NULL),
(247, 1, 937, '', '2026-05-05 00:33:19', '+923403492801', 'sent', NULL),
(248, 1, 938, '', '2026-05-05 00:33:19', '+923352505711', 'sent', NULL),
(249, 1, 939, '', '2026-05-05 00:33:20', '+923121070105', 'sent', NULL),
(250, 1, 940, '', '2026-05-05 00:33:22', '+923104602920', 'sent', NULL),
(251, 1, 941, '', '2026-05-05 00:33:23', '+923016782538', 'sent', NULL),
(252, 1, 942, '', '2026-05-05 00:33:23', '+923002806656', 'sent', NULL),
(253, 1, 943, '', '2026-05-05 00:33:24', '+923178219501', 'sent', NULL),
(254, 1, 943, '', '2026-05-05 00:33:24', '+923178219501', 'sent', NULL),
(255, 1, 944, '', '2026-05-05 00:33:25', '+923302511780', 'sent', NULL),
(256, 1, 944, '', '2026-05-05 00:33:25', '+923302511780', 'sent', NULL),
(257, 1, 945, '', '2026-05-05 00:33:25', '+923014094772', 'sent', NULL),
(258, 1, 945, '', '2026-05-05 00:33:25', '+923014094772', 'sent', NULL),
(259, 1, 946, '', '2026-05-05 00:33:26', '+923152080504', 'sent', NULL),
(260, 1, 946, '', '2026-05-05 00:33:26', '+923152080504', 'sent', NULL),
(261, 1, 0, '', '2026-05-05 01:39:57', '+923010020668', 'sent', NULL),
(262, 1, 717, '', '2026-05-05 02:21:32', '0312-0283351', 'sent', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `homework`
--

CREATE TABLE `homework` (
  `id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT -1,
  `class_name` varchar(50) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `homework`
--

INSERT INTO `homework` (`id`, `token`, `institution_id`, `session_id`, `class_name`, `department_id`, `technology_id`, `section`, `subject_id`, `title`, `description`, `due_date`, `file_path`, `created_by`, `created_at`) VALUES
(2, '79da96d6bb0e0955059704edb27970ad', 1, 1, '1st', 2, 8, '', NULL, 'test', 'tes', '2026-05-14', NULL, 968, '2026-05-04 20:15:26');

-- --------------------------------------------------------

--
-- Table structure for table `homework_submissions`
--

CREATE TABLE `homework_submissions` (
  `id` int(11) NOT NULL,
  `homework_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `submission_text` text DEFAULT NULL,
  `submission_link` varchar(255) DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `status` enum('submitted','approved','rejected') DEFAULT 'submitted',
  `grade` varchar(50) DEFAULT NULL,
  `feedback` text DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `id_card_configs`
--

CREATE TABLE `id_card_configs` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `card_title` varchar(100) DEFAULT 'STUDENT ID CARD',
  `validity_label` varchar(50) DEFAULT 'Valid Thru',
  `show_photo` tinyint(1) DEFAULT 1,
  `show_qr` tinyint(1) DEFAULT 1,
  `show_logo` tinyint(1) DEFAULT 1,
  `show_roll` tinyint(1) DEFAULT 1,
  `show_department` tinyint(1) DEFAULT 1,
  `show_program` tinyint(1) DEFAULT 1,
  `show_blood_group` tinyint(1) DEFAULT 0,
  `show_phone` tinyint(1) DEFAULT 0,
  `header_bg_color` varchar(10) DEFAULT '#1e3a8a',
  `header_text_color` varchar(10) DEFAULT '#ffffff',
  `accent_color` varchar(10) DEFAULT '#2563eb',
  `card_bg_color` varchar(10) DEFAULT '#ffffff',
  `footer_bg_color` varchar(10) DEFAULT '#1e3a8a',
  `footer_text_color` varchar(10) DEFAULT '#ffffff',
  `show_border` tinyint(1) DEFAULT 0,
  `border_color` varchar(10) DEFAULT '#000000',
  `signature_path` varchar(255) DEFAULT NULL,
  `signature_height` int(11) DEFAULT 30,
  `logo_bg_color` varchar(10) DEFAULT '#ffffff',
  `show_logo_bg` tinyint(1) DEFAULT 1,
  `back_terms` text DEFAULT '1. This card is non-transferable.\n2. Loss must be reported immediately.\n3. Misuse of this card is a punishable offense.',
  `show_back_blood` tinyint(1) DEFAULT 1,
  `show_back_session` tinyint(1) DEFAULT 1,
  `show_back_dates` tinyint(1) DEFAULT 1,
  `show_back_address` tinyint(1) DEFAULT 1,
  `show_back_phone` tinyint(1) DEFAULT 1,
  `expiry_months` int(11) DEFAULT 24,
  `back_footer_bg_color` varchar(20) DEFAULT '#1e3a8a',
  `back_footer_text_color` varchar(20) DEFAULT '#ffffff',
  `show_back_fees` tinyint(1) DEFAULT 1,
  `fee_filter_title` varchar(100) DEFAULT '',
  `back_footer_text` varchar(255) DEFAULT 'This card is the property of the institution.',
  `signature_label` varchar(100) DEFAULT 'Principal / Controller',
  `footer_text` varchar(255) DEFAULT 'If found, please return to the institution.',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `id_card_configs`
--

INSERT INTO `id_card_configs` (`id`, `institution_id`, `card_title`, `validity_label`, `show_photo`, `show_qr`, `show_logo`, `show_roll`, `show_department`, `show_program`, `show_blood_group`, `show_phone`, `header_bg_color`, `header_text_color`, `accent_color`, `card_bg_color`, `footer_bg_color`, `footer_text_color`, `show_border`, `border_color`, `signature_path`, `signature_height`, `logo_bg_color`, `show_logo_bg`, `back_terms`, `show_back_blood`, `show_back_session`, `show_back_dates`, `show_back_address`, `show_back_phone`, `expiry_months`, `back_footer_bg_color`, `back_footer_text_color`, `show_back_fees`, `fee_filter_title`, `back_footer_text`, `signature_label`, `footer_text`, `updated_at`) VALUES
(1, 1, 'STUDENT ID CARD', 'Valid Thru', 1, 1, 1, 1, 1, 1, 0, 0, '#1e3a8a', '#ffffff', '#2563eb', '#ffffff', '#1e3a8a', '#ffffff', 0, '#000000', NULL, 30, '#ffffff', 1, '1. This card is non-transferable.\r\n2. Loss must be reported immediately.', 0, 1, 1, 1, 1, 24, '#1e3a8a', '#ffffff', 1, '', 'This card is the property of the institution.', 'Principal / Controller', 'If found, please return to the institution.', '2026-04-28 18:51:35');

-- --------------------------------------------------------

--
-- Table structure for table `institutions`
--

CREATE TABLE `institutions` (
  `id` int(11) NOT NULL,
  `institution_name` varchar(255) NOT NULL,
  `institution_code` varchar(50) DEFAULT NULL,
  `currency_symbol` varchar(10) DEFAULT 'Rs.',
  `currency_code` varchar(10) DEFAULT 'PKR',
  `currency_name` varchar(50) DEFAULT 'Rupees',
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT 'Pakistan',
  `postal_code` varchar(20) DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT 'student_management/assets/img/scholaraims_logo.png',
  `favicon_path` varchar(255) DEFAULT 'student_management/assets/img/scholaraims_favicon.png',
  `website` varchar(255) DEFAULT NULL,
  `principal_name` varchar(100) DEFAULT NULL,
  `principal_email` varchar(100) DEFAULT NULL,
  `principal_phone` varchar(20) DEFAULT NULL,
  `registration_date` date DEFAULT NULL,
  `approval_status` enum('pending','approved','rejected','suspended') DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `suspended_at` datetime DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `suspension_reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `plan_type` varchar(50) DEFAULT 'free',
  `plan_id` int(11) DEFAULT NULL,
  `is_demo` tinyint(1) DEFAULT 0,
  `subscription_expiry` date DEFAULT NULL,
  `merchant_prefix` varchar(50) DEFAULT NULL,
  `api_key` varchar(100) DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `account_title` varchar(100) DEFAULT NULL,
  `account_number` varchar(50) DEFAULT NULL,
  `logo_url` varchar(255) DEFAULT NULL,
  `voucher_logo_url` varchar(255) DEFAULT NULL,
  `challan_instructions` text DEFAULT NULL,
  `active_session_id` int(11) DEFAULT -1,
  `registration_fee` decimal(10,2) DEFAULT 0.00,
  `bank_details` text DEFAULT NULL,
  `support_link` varchar(255) DEFAULT 'https://wa.me/923010020668',
  `is_registration_active` tinyint(1) DEFAULT 1,
  `enable_registration_payment` tinyint(1) DEFAULT 1,
  `has_pro_sms_addon` tinyint(1) DEFAULT 0,
  `enabled_modules` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `institutions`
--

INSERT INTO `institutions` (`id`, `institution_name`, `institution_code`, `currency_symbol`, `currency_code`, `currency_name`, `email`, `phone`, `address`, `city`, `state`, `country`, `postal_code`, `logo_path`, `favicon_path`, `website`, `principal_name`, `principal_email`, `principal_phone`, `registration_date`, `approval_status`, `approved_by`, `approved_at`, `suspended_at`, `rejection_reason`, `suspension_reason`, `created_at`, `updated_at`, `plan_type`, `plan_id`, `is_demo`, `subscription_expiry`, `merchant_prefix`, `api_key`, `bank_name`, `account_title`, `account_number`, `logo_url`, `voucher_logo_url`, `challan_instructions`, `active_session_id`, `registration_fee`, `bank_details`, `support_link`, `is_registration_active`, `enable_registration_payment`, `has_pro_sms_addon`, `enabled_modules`) VALUES
(1, 'Jinnah Polytechnic Institute', 'SA-D69F33', 'Rs.', 'PKR', 'Rupees', 'aniqueali000@gmail.com', '+923132359969', 'Nazimabad No.1', 'Karachi', 'Sindh', 'Pakistan', '74600', 'uploads/institutions/logos/69f076013eb38_1777366529.jpg', 'student_management/assets/img/scholaraims_favicon.png', 'https://jpikhi.edu.pk/', 'Dr Shahid Saleem', NULL, '', NULL, 'approved', NULL, NULL, NULL, NULL, NULL, '2026-03-23 22:36:20', '2026-05-05 06:34:24', 'unlimited', NULL, 0, NULL, '', NULL, 'Bank Alfah', 'Jinnah', '1002020300200', NULL, 'uploads/voucher_logos/voucher_logo_1_ee3e0504c727c790.png', 'Testing', 1, 0.00, NULL, 'https://wa.me/923010020668', 1, 1, 1, 'students,attendance,finance,fee_invoices,academics,homework,quizzes,online_classes,announcements,core_setup,departments,manage_classes,subjects,timetable,sms_pro');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `attempt_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(20) DEFAULT 'failure',
  `location` varchar(100) DEFAULT 'Unknown'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `ip_address`, `email`, `attempt_time`, `status`, `location`) VALUES
(1, '::1', 'aniqueali000@gmail.com', '2026-03-26 13:21:39', 'failure', 'Localhost'),
(2, '::1', 'anique', '2026-04-02 05:52:03', 'failure', 'Localhost'),
(3, '::1', 'aniqueali000@gmail.com', '2026-04-02 05:52:36', 'failure', 'Localhost'),
(4, '::1', 'admin@gmail.com', '2026-04-07 00:18:54', 'failure', 'Localhost'),
(5, '::1', 'admin@gmail.com', '2026-04-07 00:19:12', 'failure', 'Localhost'),
(6, '::1', 'admin@gmail.com', '2026-04-07 00:21:32', 'failure', 'Localhost'),
(7, '::1', 'admin@gmail.com', '2026-04-07 05:32:36', 'failure', 'Localhost'),
(8, '::1', 'aniqueali000@gmail.comaniqueali000@gmail.com', '2026-04-07 05:37:53', 'failure', 'Localhost'),
(9, '::1', 'admin@gmail.com', '2026-04-07 08:22:20', 'failure', 'Localhost'),
(10, '::1', 'admin@gmail.com', '2026-04-07 08:22:24', 'failure', 'Localhost'),
(11, '::1', 'admin@gmail.com', '2026-04-07 08:22:26', 'failure', 'Localhost'),
(12, '::1', 'admin1@gmail.com', '2026-04-08 05:39:17', 'failure', 'Localhost'),
(13, '::1', 'khadijarafiq138@gmail.com', '2026-04-14 09:26:28', 'failure', 'Localhost'),
(14, '::1', 'khadijarafiq138@gmail.com', '2026-04-14 09:26:32', 'failure', 'Localhost'),
(15, '::1', 'aniquecode@gmail.com', '2026-04-15 06:24:03', 'failure', 'Localhost'),
(16, '::1', 'aniquecodes@gmail.com', '2026-04-15 06:24:11', 'failure', 'Localhost'),
(17, '::1', 'aniquecodes@gmail.com', '2026-04-15 06:24:14', 'failure', 'Localhost'),
(18, '::1', 'aniquecodes@gmail.com', '2026-04-17 05:00:18', 'failure', 'Localhost'),
(19, '::1', 'aniquecodes@gmail.com', '2026-04-17 05:00:20', 'failure', 'Localhost'),
(20, '::1', '25-CH-01', '2026-04-19 08:54:04', 'failure', 'Localhost'),
(21, '::1', '25-CH-01', '2026-04-19 08:54:08', 'failure', 'Localhost'),
(22, '::1', '25-CH-01', '2026-04-19 08:54:19', 'failure', 'Localhost'),
(23, '::1', 'aniqueali000@gmail.com', '2026-04-20 07:01:55', 'failure', 'Localhost'),
(24, '::1', 'aniquecodes000@gmail.com', '2026-04-28 05:46:42', 'failure', 'Localhost'),
(25, '::1', 'aniquecodes@gmail.com', '2026-04-28 16:08:10', 'failure', 'Localhost'),
(26, '::1', 'aniquecodes@gmail.com', '2026-04-28 16:08:14', 'failure', 'Localhost'),
(27, '::1', 'std202625ch01', '2026-05-03 20:58:17', 'failure', 'Localhost'),
(28, '::1', 'std202625ch01', '2026-05-03 20:58:21', 'failure', 'Localhost'),
(29, '::1', 'std202625ch01', '2026-05-03 20:58:33', 'failure', 'Localhost'),
(30, '::1', 'std202625ch01', '2026-05-03 20:58:56', 'failure', 'Localhost'),
(31, '::1', 'std202625ch01', '2026-05-03 20:59:39', 'failure', 'Localhost'),
(32, '::1', 'std202625ch02', '2026-05-03 21:00:07', 'failure', 'Localhost'),
(33, '::1', 'std202625ch02', '2026-05-03 22:05:46', 'failure', 'Localhost'),
(34, '::1', 'std2026101', '2026-05-03 22:05:52', 'failure', 'Localhost'),
(35, '::1', 'aniqueali000@gmail.com', '2026-05-04 04:51:03', 'failure', 'Localhost'),
(36, '::1', 'aniqueali000@gmail.com', '2026-05-04 05:00:04', 'failure', 'Localhost'),
(37, '::1', 'aniqueali000@gmail.com', '2026-05-04 05:00:14', 'failure', 'Localhost'),
(38, '72.255.16.97', 'ejazurrehman9@gmail.com', '2026-05-05 07:07:50', 'failure', 'Karachi, Pakistan'),
(39, '72.255.16.97', 'shakir.accounts@jpikhi.edu.pk', '2026-05-05 07:29:06', 'failure', 'Karachi, Pakistan');

-- --------------------------------------------------------

--
-- Table structure for table `login_logs`
--

CREATE TABLE `login_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_email` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `browser` varchar(255) NOT NULL,
  `platform` varchar(255) NOT NULL,
  `login_time` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login_logs`
--

INSERT INTO `login_logs` (`id`, `user_id`, `user_email`, `ip_address`, `browser`, `platform`, `login_time`) VALUES
(1, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-26 05:47:14'),
(2, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-26 18:21:48'),
(3, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-26 19:50:12'),
(4, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-26 21:29:10'),
(5, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-26 22:58:16'),
(6, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-26 23:01:29'),
(7, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-27 01:17:52'),
(8, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-27 15:55:49'),
(9, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-27 16:48:02'),
(10, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-27 17:16:48'),
(11, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 01:40:08'),
(12, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 03:44:24'),
(13, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 04:54:33'),
(14, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 04:54:33'),
(15, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 05:04:18'),
(16, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 07:06:32'),
(17, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 09:12:24'),
(18, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 10:45:26'),
(19, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-28 10:56:37'),
(20, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-29 03:53:50'),
(21, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-29 04:48:08'),
(22, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-30 03:49:04'),
(23, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-03-31 01:31:10'),
(24, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-01 14:53:46'),
(25, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-02 10:06:39'),
(26, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-02 10:52:52'),
(27, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-02 12:05:37'),
(28, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-02 13:34:47'),
(29, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-02 14:04:42'),
(30, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-03 09:43:52'),
(31, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Linux', '2026-04-03 10:14:34'),
(32, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Linux', '2026-04-03 10:35:38'),
(33, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-03 10:43:31'),
(34, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Linux', '2026-04-03 10:45:22'),
(35, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Linux', '2026-04-03 10:50:04'),
(36, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Linux', '2026-04-03 10:55:47'),
(37, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-03 11:32:17'),
(38, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-03 12:00:41'),
(39, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 02:11:29'),
(40, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 03:13:40'),
(41, 7, 'khadijarafiq138@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 05:19:49'),
(42, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 20:59:31'),
(43, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Linux', '2026-04-05 21:00:10'),
(44, 6, 'aniqueali28@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 21:13:42'),
(45, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 21:42:54'),
(46, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 21:44:21'),
(47, 6, 'aniqueali28@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-05 23:32:58'),
(48, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-06 19:22:10'),
(49, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 01:48:36'),
(50, 6, 'aniqueali28@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 01:57:10'),
(51, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 02:19:32'),
(52, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 02:21:02'),
(53, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 03:49:03'),
(54, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 05:24:09'),
(55, 9, 'admin@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 05:25:43'),
(56, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 05:26:16'),
(57, 9, 'admin@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 05:28:21'),
(58, 9, 'admin@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 05:30:24'),
(59, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 09:08:15'),
(60, 9, 'admin@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 09:14:47'),
(61, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 10:38:40'),
(62, 16, 'admin@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-07 13:22:42'),
(63, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-08 09:18:07'),
(64, 6, 'aniqueali28@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-08 10:32:07'),
(65, 17, 'admin1@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-08 10:39:20'),
(66, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-13 09:30:05'),
(67, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-14 09:23:04'),
(68, 7, 'khadijarafiq138@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-14 14:26:46'),
(69, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-15 11:24:19'),
(70, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-16 09:43:38'),
(71, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-17 09:26:10'),
(72, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-17 10:00:23'),
(73, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-18 16:32:27'),
(74, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-18 19:26:11'),
(75, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-19 13:52:34'),
(76, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-20 00:47:55'),
(77, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-20 01:40:18'),
(78, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-20 10:56:51'),
(79, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-20 11:22:41'),
(80, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-20 12:01:58'),
(81, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-21 09:34:11'),
(82, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 10:46:48'),
(83, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 19:51:12'),
(84, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 21:08:24'),
(85, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 21:17:31'),
(86, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 21:35:59'),
(87, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 23:41:38'),
(88, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 23:41:51'),
(89, 4, 'aniquecodes@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-28 23:46:21'),
(90, 1, 'aniqueali000@gmail.com', '192.168.0.102', 'Chrome', 'Linux', '2026-04-29 02:16:29'),
(91, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-04-30 20:35:22'),
(92, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-01 17:14:41'),
(93, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-04 09:02:57'),
(94, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-04 10:00:16'),
(95, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-04 14:26:44'),
(96, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-04 14:49:57'),
(97, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-04 15:34:08'),
(98, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-04 15:35:17'),
(99, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 00:16:19'),
(100, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 00:23:09'),
(101, 967, 'chiraghdr@hotmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:02:23'),
(102, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:02:48'),
(103, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:10:22'),
(104, 967, 'chiraghdr@hotmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:14:16'),
(105, 967, 'chiraghdr@hotmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:14:37'),
(106, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:15:03'),
(107, 967, 'chiraghdr@hotmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:32:50'),
(108, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:41:27'),
(109, 968, 'mosintalha@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:49:12'),
(110, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 01:59:34'),
(111, 1, 'aniqueali000@gmail.com', '::1', 'Chrome', 'Windows', '2026-05-05 10:50:42'),
(112, 1, 'aniqueali000@gmail.com', '206.135.165.169', 'Chrome', 'Windows', '2026-05-05 11:25:55'),
(113, 1, 'aniqueali000@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 11:33:39'),
(114, 969, 's.hussainshah88@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 11:51:49'),
(115, 1, 'aniqueali000@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 11:56:22'),
(116, 970, 'ramlajahanrj00@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 12:06:40'),
(117, 969, 's.hussainshah88@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 12:29:17'),
(118, 970, 'ramlajahanrj00@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 12:36:58'),
(119, 970, 'ramlajahanrj00@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 12:39:50'),
(120, 969, 's.hussainshah88@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 14:10:14'),
(121, 969, 's.hussainshah88@gmail.com', '72.255.16.97', 'Chrome', 'Windows', '2026-05-05 14:40:07');

-- --------------------------------------------------------

--
-- Table structure for table `online_classes`
--

CREATE TABLE `online_classes` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(10) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `platform` varchar(50) DEFAULT 'other',
  `meeting_url` text NOT NULL,
  `meeting_id` varchar(100) DEFAULT NULL,
  `meeting_password` varchar(100) DEFAULT NULL,
  `class_date` date NOT NULL,
  `start_time` time NOT NULL,
  `duration_minutes` int(11) DEFAULT 60,
  `status` enum('scheduled','ongoing','completed','cancelled') DEFAULT 'scheduled',
  `session_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `performance`
--

CREATE TABLE `performance` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) DEFAULT 0,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `exam_type` varchar(50) NOT NULL,
  `exam_name` varchar(100) DEFAULT NULL,
  `marks` decimal(5,2) NOT NULL,
  `max_marks` decimal(5,2) NOT NULL,
  `percentage` decimal(5,2) DEFAULT NULL,
  `grade` varchar(5) DEFAULT NULL,
  `exam_date` date DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `plans`
--

CREATE TABLE `plans` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `slug` varchar(50) NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `price_yearly` decimal(10,2) DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT '$',
  `billing_cycle` varchar(20) NOT NULL DEFAULT '/ mo',
  `subtitle` varchar(100) DEFAULT NULL,
  `features` text DEFAULT NULL,
  `student_limit` int(11) NOT NULL DEFAULT 100,
  `is_active` tinyint(1) DEFAULT 1,
  `display_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quizzes`
--

CREATE TABLE `quizzes` (
  `id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT -1,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `section` varchar(50) DEFAULT '0',
  `class_name` varchar(50) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `duration_minutes` int(11) NOT NULL DEFAULT 60,
  `total_marks` int(11) NOT NULL DEFAULT 100,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `passing_percentage` int(11) DEFAULT 50,
  `violation_limit` int(11) DEFAULT 2
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quizzes`
--

INSERT INTO `quizzes` (`id`, `token`, `institution_id`, `session_id`, `department_id`, `technology_id`, `section`, `class_name`, `subject_id`, `title`, `description`, `start_time`, `end_time`, `duration_minutes`, `total_marks`, `created_at`, `passing_percentage`, `violation_limit`) VALUES
(3, '3d7ad60c92b53f4aea3e48d5a4758ded', 1, 1, 2, 2, '0', '1st', 11, 'tes', 'tes', '2026-05-05 01:48:00', '2026-05-05 02:48:00', 30, 3, '2026-05-04 20:48:23', 50, 2);

-- --------------------------------------------------------

--
-- Table structure for table `quiz_answers`
--

CREATE TABLE `quiz_answers` (
  `id` int(11) NOT NULL,
  `attempt_id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `selected_option` enum('A','B','C','D') DEFAULT NULL,
  `is_correct` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_flagged` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quiz_answers`
--

INSERT INTO `quiz_answers` (`id`, `attempt_id`, `question_id`, `selected_option`, `is_correct`, `created_at`, `is_flagged`) VALUES
(4, 2, 5, 'C', 0, '2026-05-04 20:51:28', 0);

-- --------------------------------------------------------

--
-- Table structure for table `quiz_attempts`
--

CREATE TABLE `quiz_attempts` (
  `id` int(11) NOT NULL,
  `quiz_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `score` decimal(5,2) DEFAULT 0.00,
  `status` varchar(50) DEFAULT 'ongoing',
  `start_time` datetime DEFAULT current_timestamp(),
  `submit_time` datetime DEFAULT NULL,
  `end_time` datetime DEFAULT NULL,
  `violations_count` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quiz_attempts`
--

INSERT INTO `quiz_attempts` (`id`, `quiz_id`, `student_id`, `score`, `status`, `start_time`, `submit_time`, `end_time`, `violations_count`) VALUES
(2, 3, 751, 0.00, 'completed', '2026-05-05 01:51:12', NULL, '2026-05-05 01:51:46', 1);

-- --------------------------------------------------------

--
-- Table structure for table `quiz_questions`
--

CREATE TABLE `quiz_questions` (
  `id` int(11) NOT NULL,
  `quiz_id` int(11) NOT NULL,
  `question_text` text NOT NULL,
  `option_a` varchar(255) NOT NULL,
  `option_b` varchar(255) NOT NULL,
  `option_c` varchar(255) NOT NULL,
  `option_d` varchar(255) NOT NULL,
  `correct_option` char(1) NOT NULL,
  `marks` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quiz_questions`
--

INSERT INTO `quiz_questions` (`id`, `quiz_id`, `question_text`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `marks`) VALUES
(5, 3, 'What is the capital of France?', 'Paris', 'London', 'Berlin', 'Madrid', 'A', 1),
(6, 3, 'Which number is prime?', '4', '9', '11', '15', 'C', 2);

-- --------------------------------------------------------

--
-- Table structure for table `rate_limits`
--

CREATE TABLE `rate_limits` (
  `id` int(11) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `identifier` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rate_limit_log`
--

CREATE TABLE `rate_limit_log` (
  `id` int(11) NOT NULL,
  `identifier` varchar(255) NOT NULL,
  `action` varchar(100) NOT NULL,
  `attempt_time` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rate_limit_log`
--

INSERT INTO `rate_limit_log` (`id`, `identifier`, `action`, `attempt_time`) VALUES
(167, 'search_students_1', 'search_students', '2026-05-05 06:40:01'),
(168, 'search_students_1', 'search_students', '2026-05-05 06:40:01');

-- --------------------------------------------------------

--
-- Table structure for table `reg_form_fields`
--

CREATE TABLE `reg_form_fields` (
  `id` int(11) NOT NULL,
  `step_id` int(11) NOT NULL,
  `field_label` varchar(255) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `field_type` enum('text','number','email','tel','date','textarea','dropdown','checkbox','file') NOT NULL,
  `placeholder` varchar(255) DEFAULT NULL,
  `is_required` tinyint(1) DEFAULT 0,
  `sort_order` int(11) DEFAULT 0,
  `field_options` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_conditional` tinyint(1) DEFAULT 0,
  `logic_rules` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reg_form_fields`
--

INSERT INTO `reg_form_fields` (`id`, `step_id`, `field_label`, `field_name`, `field_type`, `placeholder`, `is_required`, `sort_order`, `field_options`, `is_active`, `created_at`, `is_conditional`, `logic_rules`) VALUES
(1, 1, 'Full Name', 'full_name', 'text', 'e.g. Ali Hassan', 1, 1, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(2, 1, 'Father Name', 'father_name', 'text', 'e.g. Hassan Ali', 1, 2, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(3, 1, 'Date of Birth', 'date_of_birth', 'date', '', 1, 3, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(4, 1, 'Gender', 'gender', 'dropdown', 'Select Gender', 1, 4, 'Male,Female,Other', 1, '2026-04-05 22:16:12', 0, NULL),
(5, 1, 'CNIC / B-Form No.', 'cnic', 'text', 'e.g. 35201-1234567-1', 1, 5, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(6, 1, 'Email Address', 'email', 'email', 'e.g. ali@email.com', 1, 6, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(7, 1, 'Phone Number', 'phone', 'tel', 'e.g. 03001234567', 1, 7, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(8, 1, 'Home Address', 'address', 'textarea', 'Enter full home address', 0, 8, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(9, 2, 'Previous Qualification', 'prev_qualification', 'text', 'e.g. Matric, FSc', 1, 1, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(10, 2, 'Board / University', 'board_university', 'text', 'e.g. FBISE', 1, 2, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(11, 2, 'Passing Year', 'passing_year', 'number', 'e.g. 2023', 1, 3, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(12, 2, 'Obtained Marks', 'obtained_marks', 'number', 'e.g. 850', 0, 4, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(13, 2, 'Total Marks', 'total_marks', 'number', 'e.g. 1100', 0, 5, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(14, 3, 'Profile Photo', 'profile_photo', 'file', 'Upload passport-size photo', 1, 1, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(15, 3, 'CNIC / B-Form Copy', 'cnic_copy', 'file', 'Upload scanned copy', 1, 2, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(16, 3, 'Previous Marksheet', 'prev_marksheet', 'file', 'Upload marksheet / DMC', 1, 3, NULL, 1, '2026-04-05 22:16:12', 0, NULL),
(17, 4, 'Terms & Conditions', 'terms_agreed', 'checkbox', 'I agree to the terms and conditions', 1, 1, NULL, 1, '2026-04-05 22:16:12', 0, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `reg_form_steps`
--

CREATE TABLE `reg_form_steps` (
  `id` int(11) NOT NULL,
  `step_number` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reg_form_steps`
--

INSERT INTO `reg_form_steps` (`id`, `step_number`, `title`, `description`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, 'Personal Details', 'Provide your personal and contact information.', 1, '2026-04-05 22:16:12', '2026-04-05 22:16:12'),
(2, 2, 'Academic Information', 'Provide your previous academic records.', 1, '2026-04-05 22:16:12', '2026-04-05 22:16:12'),
(3, 3, 'Document Upload', 'Upload required supporting documents.', 1, '2026-04-05 22:16:12', '2026-04-05 22:16:12'),
(4, 4, 'Review & Submit', 'Review all provided information before final submission.', 1, '2026-04-05 22:16:12', '2026-04-05 22:16:12');

-- --------------------------------------------------------

--
-- Table structure for table `reg_session_configs`
--

CREATE TABLE `reg_session_configs` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `is_registration_open` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reg_submissions`
--

CREATE TABLE `reg_submissions` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `reference_id` varchar(20) NOT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `payment_status` varchar(20) DEFAULT 'Unpaid',
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_proof` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT 0.00,
  `evaluation_score` decimal(5,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reg_submission_data`
--

CREATE TABLE `reg_submission_data` (
  `id` int(11) NOT NULL,
  `submission_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `field_value` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) DEFAULT NULL,
  `role_name` varchar(100) DEFAULT NULL,
  `role_slug` varchar(100) DEFAULT NULL,
  `permissions` text DEFAULT NULL,
  `is_system` tinyint(4) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `institution_id`, `role_name`, `role_slug`, `permissions`, `is_system`, `created_at`) VALUES
(1, 1, 'Admin', 'admin', 'all', 1, '2026-04-07 05:11:38'),
(2, 1, 'Teacher', 'teacher', 'students,attendance,performance,homework,online_classes,quizzes', 1, '2026-04-07 05:11:38'),
(3, 1, 'Accountant', 'accountant', 'students,finance,departments,announcements,audit_logs', 1, '2026-04-07 05:11:38'),
(4, 1, 'Operator', 'operator', 'students,attendance,registration_records', 1, '2026-04-07 05:11:38'),
(5, 1, 'Principal', 'principal', 'all', 1, '2026-04-07 05:14:33'),
(6, 1, 'Staff', 'staff', 'students,attendance', 1, '2026-04-07 05:14:33'),
(7, 1, 'HOD', 'hod', 'students,attendance,performance,homework,online_classes,quizzes,manage_classes,subjects,timetable,announcements', 1, '2026-04-07 05:14:33'),
(8, 1, 'Coordinator', 'coordinator', 'students,attendance,timetable,subjects', 1, '2026-04-07 05:14:33');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sms_queue`
--

CREATE TABLE `sms_queue` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `source` varchar(50) DEFAULT 'general',
  `phone_number` varchar(25) NOT NULL,
  `message` text NOT NULL,
  `messaging_mode` enum('sms','whatsapp','email') DEFAULT 'sms',
  `email_to` varchar(255) DEFAULT NULL,
  `email_subject` varchar(500) DEFAULT NULL,
  `status` enum('pending','sent','failed') DEFAULT 'pending',
  `attempts` tinyint(4) DEFAULT 0,
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `processed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_payroll`
--

CREATE TABLE `staff_payroll` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `month` tinyint(2) NOT NULL,
  `year` int(4) NOT NULL,
  `base_salary` decimal(10,2) DEFAULT 0.00,
  `allowances` decimal(10,2) DEFAULT 0.00,
  `deductions` decimal(10,2) DEFAULT 0.00,
  `net_salary` decimal(10,2) DEFAULT 0.00,
  `status` enum('pending','paid','voided') DEFAULT 'pending',
  `payment_date` date DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT 'cash',
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff_payroll`
--

INSERT INTO `staff_payroll` (`id`, `institution_id`, `user_id`, `month`, `year`, `base_salary`, `allowances`, `deductions`, `net_salary`, `status`, `payment_date`, `payment_method`, `remarks`, `created_at`) VALUES
(1, 1, 4, 4, 2026, 0.00, 0.00, 0.00, 1000.00, 'paid', '2026-04-05', 'cash', '', '2026-04-04 21:34:43');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) DEFAULT NULL,
  `session_id` int(11) DEFAULT 0,
  `technology_id` int(11) DEFAULT NULL,
  `roll_no` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `father_name` varchar(255) DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `address` text DEFAULT NULL,
  `cnic` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `student_image` varchar(255) DEFAULT 'placeholder.png',
  `phone` varchar(20) DEFAULT NULL,
  `class_name` varchar(50) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `section` varchar(10) DEFAULT NULL,
  `enrollment_date` date DEFAULT NULL,
  `status` enum('active','inactive','suspended','graduated') DEFAULT 'active',
  `suspension_reason` text DEFAULT NULL,
  `username` varchar(50) DEFAULT NULL,
  `plain_password` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `parent_phone` varchar(20) DEFAULT NULL,
  `fee_plan_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `institution_id`, `session_id`, `technology_id`, `roll_no`, `name`, `father_name`, `gender`, `dob`, `address`, `cnic`, `email`, `student_image`, `phone`, `class_name`, `department_id`, `section`, `enrollment_date`, `status`, `suspension_reason`, `username`, `plain_password`, `created_at`, `updated_at`, `parent_phone`, `fee_plan_id`) VALUES
(344, 1, 1, 3, '25-ET-01', 'MUHAMMAD NASIR', 'FAREED ANWER', '', '0000-00-00', 'HOUSE#192 SEC 6/E ORANGI TOWN KARACHI', '42401-0558728-1', '', 'placeholder.png', '0318-1125405', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et01', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3362050696', NULL),
(345, 1, 1, 3, '25-ET-02', 'SYED MUHAMMAD MEHDI', 'SYED ASIF IKRAM ZAIDI', '', '0000-00-00', 'KARACHI BUFFERZONNE PNSC FLATS SECTOR 15A/3 FLAT C/6', '42101-0705060-1', '', 'placeholder.png', '3162969512', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et02', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3171107092', NULL),
(346, 1, 1, 3, '25-ET-03', 'MUHAMMAD RAMZAN', 'MUHAMMAD AFZAL', '', '0000-00-00', 'HOUSE NO C-14 HASSAN COLONY MUHAMMADBAD', '42101-9142005-7', '', 'placeholder.png', '3003601367', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et03', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3164361347', NULL),
(347, 1, 1, 3, '25-ET-04', 'MUDASSIR ALI', 'JAWAID IQBAL', '', '0000-00-00', 'SURJANI TOWN KARACHI ,MEWATI CHOWK.', '42201-7540133-5', '', 'placeholder.png', '3190150171', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et04', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '0319-3456762', NULL),
(348, 1, 1, 3, '25-ET-05', 'MOHIBULLAH KHAN', 'MUHAMMAD ALI SHAHZAD', '', '0000-00-00', 'H NO.B. 36/37,NAFEESABAD,MARTIN ROAD,TEEN HATTI KARACHI', '42201-3549391-3', '', 'placeholder.png', '3130088085', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et05', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3002925763', NULL),
(349, 1, 1, 3, '25-ET-06', 'MUHAMMAD ABDULLAH QURESHI', 'MEHBOOB ALAM', '', '0000-00-00', 'HOUSE NO H-1060 STREET NO 14 F/C COLONY', '42101-0653156-5', '', 'placeholder.png', '3352277658', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et06', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3159262084', NULL),
(350, 1, 1, 3, '25-ET-07', 'HUNAIN MIRZA', 'JAWED MIRZA', '', '0000-00-00', 'HOUSE NO 101/16 ,SECTOR 5/F NORTH KARACHI.', '42101-8911444-9', '', 'placeholder.png', '3160057553', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et07', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3122688381', NULL),
(351, 1, 1, 3, '25-ET-08', 'HASAN ALAM KHAN', 'MUHAMMAD SHAHID ALAM', '', '0000-00-00', 'HOUSE NO 1086 SECTOR 11-A MUHAMMAD NAGAR ORANGI TOWN.', '42401-6248385-9', '', 'placeholder.png', '0310-7616172', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et08', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '0314-2397604', NULL),
(352, 1, 1, 3, '25-ET-09', 'ADNAN', 'SHAMSHAD', '', '0000-00-00', 'HOUSE #590,SECTOR 15,BLOCK C,ORANGI TOWN KARACHI.', '42401-6985926-5', '', 'placeholder.png', '3300253915', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et09', '', '2026-04-13 08:36:37', '2026-05-03 22:44:01', '3202305073', NULL),
(353, 1, 1, 3, '25-ET-10', 'AYYAN HUSSAIN', 'NADEEM HUSSAIN', '', '0000-00-00', 'A-185,SECTOR Z-6,GULSHAN-E-MAYMAR,KARACHI', '42501-1207795-7', '', 'placeholder.png', '3122166473', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et10', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3151262209', NULL),
(354, 1, 1, 3, '25-ET-11', 'SHAHMIL SHAHZAD', 'SHAHZAD SAEED', '', '0000-00-00', '5/F NEW KARACHI ,HOUSE NO 10/16', '42101-9375290-3', '', 'placeholder.png', '3353329670', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et11', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3353329670', NULL),
(355, 1, 1, 3, '25-ET-12', 'SABIH ULLAH', 'LATEEF UR REHMAN', '', '0000-00-00', 'L-2891, BLOCK 2, METROVILLE-III, SCHEME -33.', '42501-8260366-9', '', 'placeholder.png', '0315-2234213', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et12', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3197342344', NULL),
(356, 1, 1, 3, '25-ET-13', 'MUHAMMAD SHERAZ', 'MUHAMMAD RASHID', '', '0000-00-00', 'L-694,SECTOR 11/A,SURJANI TOWN,KARACHI.', '42101-7305754-7', '', 'placeholder.png', '0340-2145915', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et13', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '0344-2286778', NULL),
(357, 1, 1, 3, '25-ET-14', 'MUHAMMAD FARRUKH', 'ZAFAR AHMED', '', '0000-00-00', 'HOUSE NO -92/6 A,SECTOR 5-F,NEW KARACHI.', '42301-2280484-1', '', 'placeholder.png', '3112364820', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et14', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3463125005', NULL),
(358, 1, 1, 3, '25-ET-15', 'MUHAMMAD SAMEER', 'MUHAMMADTASLEEM', '', '0000-00-00', 'HOUSE NO KS-1796,ITAHAD COLONY ,C-16 ,ORANGI TOWN', '42401-2428190-9', '', 'placeholder.png', '3113523714', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et15', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3151134615', NULL),
(359, 1, 1, 3, '25-ET-16', 'MUHAMMAD HUZAIFA', 'MUHAMMAD KHALID', '', '0000-00-00', 'BLOCK Q,FLAT # 22.', '42201-9846128-7', '', 'placeholder.png', '3119057421', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et16', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3148851456', NULL),
(360, 1, 1, 3, '25-ET-17', 'MUHAMMAD FURQN', 'SAJID ALI KHAN', '', '0000-00-00', 'HOUSE # 840,SECTOR -N/E UP SCOIETY NORTH KARACHI.', '42101-0965722-1', '', 'placeholder.png', '3112630421', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et17', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3182177337', NULL),
(361, 1, 1, 3, '25-ET-18', 'ALI SARFARAZ', 'SHOAIB SARFARAZ', '', '0000-00-00', 'SECTOR 14-B NORTH KARACHI SHADMAN TOWN ,KDA FLAT A-6.', '42101-6582502-7', '', 'placeholder.png', '3343663052', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et18', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3212118899', NULL),
(362, 1, 1, 3, '25-ET-19', 'MUHAMMAD ATIF HUSSAIN', 'MUHAMMAD AMIR HUSSAIN', '', '0000-00-00', 'PLOT# D-4/16,ALLAMA RASHEED TARABI ROAD,ARFAT, TOWN NORTH NAZIMABAD ,BLOCK L,KARACHI', '42101-4752629-9', '', 'placeholder.png', '0333-3543984', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et19', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '3311246074', NULL),
(363, 1, 1, 3, '25-ET-20', 'MUHAMMAD AFFAN', 'MUHAMMAD SALEEM', '', '0000-00-00', 'HOUSE NO 471,SECTOR NO 1,B ORANGI TOWN KARACHI.', '42401-4109305-1', '', 'placeholder.png', '3709940208', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et20', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '0312-1047520', NULL),
(364, 1, 1, 3, '25-ET-22', 'MUHAMMAD RAFAY', 'MUHAMMAD AHMED YOUSUF', '', '0000-00-00', 'R-370/4A-14-A ,SHADMAN TOWN', '42101-9412316-1', '', 'placeholder.png', '0334-2942995', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et22', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '0334-2811704', NULL),
(365, 1, 1, 3, '25-ET-23', 'MIRZA SUFYAN BAIG', 'MIRZA ASIF BAIG', '', '0000-00-00', 'R-425,SECTOR 14/A,SHADMAN TOWN,KARACHI,NORTH NAZIMABAD  KARACHI', '42101-4851040-3', '', 'placeholder.png', '0335-2310126', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et23', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '0333-3342695', NULL),
(366, 1, 1, 3, '25-ET-24', 'KHAWAJA MUHAMMAD MAAZ', 'KHAWAJA MUHAMMAD NADEEM', '', '0000-00-00', 'NORTH NAZIMABAD ARFAT TOWN ,BLOCK L,KARACHI,HOUSE NO R-140.', '42101-4906815-7', '', 'placeholder.png', '0315-5269734', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et24', '', '2026-04-13 08:36:38', '2026-05-03 22:44:01', '0314-2297734', NULL),
(367, 1, 1, 3, '25-ET-25', 'SHAHRYAR KHAN', 'MUHAMMAD SHAKEEL', '', '0000-00-00', 'HOUSE# 161,MULANA PIRANI GOLIMAR KARACHI.', '42401-5091721-7', '', 'placeholder.png', '0316-2511513', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et25', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0315-8704819', NULL),
(368, 1, 1, 3, '25-ET-26', 'MUHAMMAD HASSAN', 'MUHAMMAD MURAD', '', '0000-00-00', 'H#460.MUHALLAH MISTRI KHAN VILLAGE OLD,GOLIMAR,KARACHI WEST', '42701-0439696-7', '', 'placeholder.png', '0317-2096846', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et26', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0311-2037608', NULL),
(369, 1, 1, 3, '25-ET-27', 'MUHAMMAD HASSAN', 'MUHAMMAD NASEEM', '', '0000-00-00', 'HOUSE#177,BLOCK 14/A,ORANGI TOWN KARACHI.', '42401-3622472-3', '', 'placeholder.png', '0309-2482922', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et27', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0370-0292617', NULL),
(370, 1, 1, 3, '25-ET-28', 'MUHAMMAD TALHA', 'MUHAMMAD SHAHALAM', '', '0000-00-00', 'PLOT NO:02,HOUSE NO D/3,MOSA COLONY,F.B AREA.', '42101-0640676-1', '', 'placeholder.png', '0317-8218943', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et28', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0328-2848343', NULL),
(371, 1, 1, 3, '25-ET-29', 'HARMIN AHMED', 'KAMRAN AHMED', '', '0000-00-00', 'HOUSE NO:297,STREET NO 9,QASIMABAD,LIAQUATABAD.', '42201-2795405-5', '', 'placeholder.png', '0316-2261316', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et29', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0333-2161272', NULL),
(372, 1, 1, 3, '25-ET-30', 'MUHAMMAD AZFAR', 'FAISAL SALEEM BHALUM', '', '0000-00-00', 'HOUSE NO: P-330,BLOCK N,NORTH NAZIMABAD,KARACHI.', '42101-1784009-3', '', 'placeholder.png', '0340-3074569', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et30', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0313-8225804', NULL),
(373, 1, 1, 3, '25-ET-31', 'SYED ABDUL  SAMAD', 'KAMRAN ALI', '', '0000-00-00', 'HOUSE NO:7/81,NEIGHBOURHOOD,LIAQUATABAD CITY,KARACHI.', '42101-4417139-9', '', 'placeholder.png', '0315-8212558', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et31', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0314-2686422', NULL),
(374, 1, 1, 3, '25-ET-32', 'AFFAN AHMED KHAN', 'EJAZ AHMED KHAN', '', '0000-00-00', 'HOUSE NO:K-13,SECTOR 15/A,ISLAMIA COLONY,ORANGI TOWN,KARACHI', '42401-9844044-7', '', 'placeholder.png', '0370-1366068', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et32', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0316-1022211', NULL),
(375, 1, 1, 3, '25-ET-33', 'RIZWAN ULLAH', 'MUHAMMAD SHER', '', '0000-00-00', 'ABDULLAH COLLEGE ROAD,AJAB KHAN COLONY,HNO:B/138,NORTH KARACHI.', '42101-7045545-3', '', 'placeholder.png', '0314-3527148', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et33', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0345-3277986', NULL),
(376, 1, 1, 3, '25-ET-34', 'MUHAMMAD AHSAN', 'AMIR HAIDER', '', '0000-00-00', 'SURJANI TOWN KARACHI,SECTOR 7-B,HOUSE#R-6.', '42401-3990198-7', '', 'placeholder.png', '0302-2319151', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et34', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0310-1166939', NULL),
(377, 1, 1, 3, '25-ET-35', 'MUHAMMAD ESSA', 'ABDUL RAUF', '', '0000-00-00', 'LIAQUATABAD HOUSE NO:272,ILYAS GOTH C-1,AREA KARACHI.', '42101-3254991-9', '', 'placeholder.png', '0327-2553427', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et35', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0326-2952363', NULL),
(378, 1, 1, 3, '25-ET-36', 'MUHAMMAD DAYAN', 'IMRAN KHAN', '', '0000-00-00', 'HOUSE A/143,MEHMOODABAD NO 1,KARACHI,SOUTH.', '42301-5711561-9', '', 'placeholder.png', '0337-1379973', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et36', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0335-2990278', NULL),
(379, 1, 1, 3, '25-ET-37', 'OWAIS SOLANGI', 'ZULFIQAR ALI SOLANGI', '', '0000-00-00', 'GULISTAN-E-JOHAR,BLOCK 9A,RASHIDI GOTH,MALIR,H-NO:B-58', '42201-7662711-1', '', 'placeholder.png', '0313-3397865', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et37', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0300-3946859', NULL),
(380, 1, 1, 3, '25-ET-38', 'TAHA AHMED KHAN', 'NADEEM AHMED KHAN', '', '0000-00-00', 'FLAT NO:B-45,SECTOR 11-H,NAGAN CHOWRANGI NORTH KARACHI', '42201-0500695-7', '', 'placeholder.png', '0323-8704413', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et38', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0313-2046574', NULL),
(381, 1, 1, 3, '25-ET-39', 'MUHAMMAD ASHARIB', 'MUHAMMAD RAHEEL', '', '0000-00-00', 'K-95,WA62,WAHEEDABAD,GULBAHAR,KARACHI', '41204-7109550-5', '', 'placeholder.png', '0337-8234512', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et39', '', '2026-04-13 08:36:39', '2026-05-03 22:44:01', '0315-8635736', NULL),
(382, 1, 1, 3, '25-ET-40', 'MUHAMMAD KHIZAR', 'MUHAMMAD ASHRAF', '', '0000-00-00', 'HOUSE NO:13/10,SECTOR 5/F,NEW KARACHI.', '42101-9273529-1', '', 'placeholder.png', '0314-2249480', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et40', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0313-2674240', NULL),
(383, 1, 1, 3, '25-ET-41', 'ASHIR HUSSAIN', 'ABID HUSSAIN', '', '0000-00-00', 'HOUSE#218,RAILWAY MAIN GATE,GHARIBABAD,LIAQUATABAD,KARACHI', '42101-5603730-9', '', 'placeholder.png', '0328-3568934', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et41', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0313-3987641', NULL),
(384, 1, 1, 3, '25-ET-42', 'ARMAN', 'MUHAMMAD NADEEM', '', '0000-00-00', 'PLOT NO:816/A,BLOCK W,SHAHWALLIULLAH,NAGAR SHEET 5,SECTOR 11 1/2,ORANGI TOWN KARACHI', '42401-5368878-5', '', 'placeholder.png', '0340-2316619', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et42', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0311-2667836', NULL),
(385, 1, 1, 3, '25-ET-43', 'ABDULLAH', 'ALTAF HAIDER', '', '0000-00-00', 'HOUSE#R-99,SECTOR 4-B,SURJANI TOWN KARACHI.', '42401-7343774-9', '', 'placeholder.png', '0334-3482937', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et43', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0333-3013011', NULL),
(386, 1, 1, 3, '25-ET-44', 'ABDULLAH', 'MUHAMMAD SARWAR', '', '0000-00-00', 'HOUSE NO:66 BLOCK-09,SECTOR 5/E,NEW KARACHI,KARACHI', '42101-5981287-9', '', 'placeholder.png', '0317-2949729', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et44', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0310-1165877', NULL),
(387, 1, 1, 3, '25-ET-45', 'FAHEEM UR REHMAN', 'SHER REHMAN', '', '0000-00-00', 'HOUSE NO A-36,STREET NO 17,FAREED COLONY,ORANGI TOWN KARACHI.', '42401-0896074-1', '', 'placeholder.png', '0331-1379702', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et45', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0318-2354733', NULL),
(388, 1, 1, 3, '25-ET-46', 'ABDUL HADI SIDDIQUI', 'SOHAIL AHMED SIDDIQUI', '', '0000-00-00', 'R-527,SECTOR 15A/2,BUFFERZONE,NORTH NAZIMABAD,KARACHI.', '42101-7686405-9', '', 'placeholder.png', '0318-6336990', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et46', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0317-2136657', NULL),
(389, 1, 1, 3, '25-ET-47', 'MUHAMMAD AYAN GHOURI', 'ARIF ZAMEER', '', '0000-00-00', 'HNO:275,ORANGI TOWN SECTOR,11-E,AWAMI CHOWK,KARACHI.', '42401-8157204-9', '', 'placeholder.png', '0311-2650041', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et47', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0311-2650041', NULL),
(390, 1, 1, 3, '25-ET-48', 'SHAN-E-HAIDER', 'MUHAMMAD HANIF', '', '0000-00-00', 'HOUSE NO:L-63,STREET 05,SECTOR 5-M,NEW KARACHI.', '42101-5652081-5', '', 'placeholder.png', '0311-0203288', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et48', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0300-7020789', NULL),
(391, 1, 1, 3, '25-ET-49', 'MUHAMMAD ASIM', 'MUHAMMAD SHAKIR', '', '0000-00-00', 'HADI MARKET,NAZIMABAD NO#04,MEHREEN VIEW.', '42101-8646686-3', '', 'placeholder.png', '0346-0568217', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et49', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0300-2172027', NULL),
(392, 1, 1, 3, '25-ET-50', 'MUHAMMAD HASSAN ADNAN', 'ADNAN', '', '0000-00-00', 'A/19 ASIF COLONY,MANGOPIR ROAD,KEMARI.', '42401-1866076-5', '', 'placeholder.png', '0314-2877494', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et50', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0321-2887494', NULL),
(393, 1, 1, 3, '25-ET-51', 'MUBEEN', 'SHABBIR AHMED', '', '0000-00-00', '1946/2,A-212 ,ABAD,F.B-AREA,', '42101-3571923-5', '', 'placeholder.png', '0342-2440217', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et51', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0345-2963043', NULL),
(394, 1, 1, 3, '25-ET-52', 'ADNAN QAMAR', 'QAMAR GUL', '', '0000-00-00', 'HOUSE NO:D-24,MUHALLA RABBANI FRONTIER,COLONY NO-03,KARACHI WEST.', '42401-8646607-7', '', 'placeholder.png', '0348-8783400', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et52', '', '2026-04-13 08:36:40', '2026-05-03 22:44:01', '0333-3135035', NULL),
(395, 1, 1, 3, '25-ET-53', 'MUHAMMAD ARQAM KHAN', 'NASEEM KHAN', '', '0000-00-00', 'HOUSE NO:MADINA COLONY SEC 11/C,STREET NO #02,ORANGI TOWN,KARACHI.', '42101-6860343-9', '', 'placeholder.png', '0348-8384658', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et53', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0345-2585872', NULL),
(396, 1, 1, 3, '25-ET-54', 'MUHAMMAD FAHAD', 'MUHAMMAD AYUB', '', '0000-00-00', 'NAZIMABAD NO#03,FLAT NO 02.', '42101-3280964-1', '', 'placeholder.png', '0318-6430263', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et54', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0342-5017032', NULL),
(397, 1, 1, 3, '25-ET-55', 'TAHA NAZEER', 'NAZEER AHMED', '', '0000-00-00', 'SECTOR 11-A-715,NORTH KARACHI.', '42201-8120602-4', '', 'placeholder.png', '0317-1243490', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et55', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0317-1243490', NULL),
(398, 1, 1, 3, '25-ET-56', 'MUNIB AHMED SIDDIQUE', 'MAROOF HUSSAIN SIDDIQUE', '', '0000-00-00', 'HOUSE NO L-211,SECTOR 5L,NORTH KARACHI.', '42101-0880614-9', '', 'placeholder.png', '0316-1245884', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et56', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0345-2316745', NULL),
(399, 1, 1, 3, '25-ET-57', 'ABDUL HANNAN', 'MUHAMMAD SHAKEEL', '', '0000-00-00', 'HOUSE NO#316,SECTOR 11-E,NORTH KARACHI.', '42101-9701733-1', '', 'placeholder.png', '0335-2564705', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et57', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0321-2836501', NULL),
(400, 1, 1, 3, '25-ET-58', 'ABDUL RAFAI', 'SALMAN GAZI', '', '0000-00-00', 'HOUSE NO:138,BUFFERZONE,BLOCK C.', '42101-2414877-5', '', 'placeholder.png', '0312-8972598', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et58', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0319-9291579', NULL),
(401, 1, 1, 3, '25-ET-59', 'MUHAMMAD AMAN', 'ASIF', '', '0000-00-00', 'LIYAR,HOUSE NO 10,STREET NO G-1,AGRA TAJ COLONY,TAJ MASJID ROAD,KARACHI SOUTH.', '42301-2795090-7', '', 'placeholder.png', '0320-3407066', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et59', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0321-2036617', NULL),
(402, 1, 1, 3, '25-ET-60', 'ABDUL SAMAD', 'SHAKEEL AHMED', '', '0000-00-00', 'K-20,16/13,ST 15,USMAN BROHI ROAD,SINGOLANE,LIYARI KARACHI.', '42301-4464344-7', '', 'placeholder.png', '0313-5080331', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et60', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0322-2941787', NULL),
(403, 1, 1, 3, '25-ET-61', 'SHEHROZ KHAN', 'SHUJA UDDIN', '', '0000-00-00', 'STREET NO #09,HOUSE # 21,ALIGARH  COLONY,ORANGI TOWN.', '42401-9763620-7', '', 'placeholder.png', '0316-1035400', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et61', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0316-1035400', NULL),
(404, 1, 1, 3, '25-ET-62', 'ZAID AHMED', 'IMRAN AHMED', '', '0000-00-00', 'HOUSE NO:79314/C,BILAL COLONY,ORANGI TOWN.', '42401-1736464-9', '', 'placeholder.png', '0333-3328695', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et62', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0315-1186729', NULL),
(405, 1, 1, 3, '25-ET-63', 'MUDDASIR IKRAM', 'MUHAMMAD IKRAM', '', '0000-00-00', 'SHEET 2,GALI 05 N,,1/2,GULSHAN-E-ZIA,ORANGI TOWN,HOUSE NO 02.', '41204-5766148-1', '', 'placeholder.png', '0314-2577162', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et63', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0314-2577162', NULL),
(406, 1, 1, 3, '25-ET-64', 'MUHAMMAD AFFAN KHAN', 'MUHAMMAD IRFAN KHAN', '', '0000-00-00', 'HOUSE NO 106,BLOCK 6,LIAQUATABAD,KARACHI.', '42101-4265585-9', '', 'placeholder.png', '0314-8850393', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et64', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0314-2039464', NULL),
(407, 1, 1, 3, '25-ET-65', 'GHUFRAN ALI', 'MEHMOOD ALI', '', '0000-00-00', 'L-1701,SECTOR 11-E,MUSLIM TOWN,NORTH KARACHI.', '42101-9018977-5', '', 'placeholder.png', '0317-5902965', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et65', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0348-2616341', NULL),
(408, 1, 1, 3, '25-ET-66', 'ANEEQ UR REHMAN', 'SAEED IQBAL', '', '0000-00-00', 'HOUSE NO.871,SECTOR 15-D,MOHALLA ORANGI TOWN,KARACHI.', '42101-7762772-5', '', 'placeholder.png', '0311-3450711', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et66', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0311-3450711', NULL),
(409, 1, 1, 3, '25-ET-67', 'AHMED ALI', 'JAWAD ALI', '', '0000-00-00', 'SIRAT UL TIJARAT ROAD,FIRDOUS COLONY,NAZIMABAD KARACHI.', '71601-0596738-1', '', 'placeholder.png', '0344-5129814', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et67', '', '2026-04-13 08:36:41', '2026-05-03 22:44:01', '0355-5806458', NULL),
(410, 1, 1, 3, '25-ET-68', 'ALI HURR HUSSAIN', 'ASIF HUSSAIN', '', '0000-00-00', 'BLOCK 54/11,AREA 5/D,NOK.', '42101-6391913-7', '', 'placeholder.png', '0314-8831930', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et68', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0312-2670063', NULL),
(411, 1, 1, 3, '25-ET-69', 'MUHAMMAD MUZAFFAR IQBAL', 'MUHAMMAD MAZHAR IQBAL', '', '0000-00-00', 'HNO=348,SECTOR 12/L,ORANGI TOWN KARACHI.', '35201-6649665-7', '', 'placeholder.png', '0314-4316361', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et69', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0314-4316361', NULL),
(412, 1, 1, 3, '25-ET-70', 'ZAHEER ABBAS ALI', 'IQBAL', '', '0000-00-00', 'HNO 1770,MANGHOPIR  YAQOOB SHAH BASTI.', '42401-8175263-9', '', 'placeholder.png', '0318-2975236', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et70', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0316-8100335', NULL),
(413, 1, 1, 3, '25-ET-71', 'MUHAMMAD HAMZA ALAM', 'SHABAB ALAM', '', '0000-00-00', 'H NO:L:833,SECTOR 5C-3,NORTH KARACHI.', '42101-7590116-5', '', 'placeholder.png', '0336-2082850', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et71', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0300-2535203', NULL),
(414, 1, 1, 3, '25-ET-72', 'ABDUR RAFAY', 'IMRAN AHMED SHEIKH', '', '0000-00-00', 'A-18,M.Y PLAZA NAZIMABAD NO 1,KARACHI.', '42101-6273207-7', '', 'placeholder.png', '0333-3519321', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et72', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0333-3519321', NULL),
(415, 1, 1, 3, '25-ET-73', 'MUHAMMAD ALI USAIR', 'MUHAMMAD SAJJAD', '', '0000-00-00', 'AIB-49,SECTOR 5-F,NEW KARACHI.', '42101-5999504-3', '', 'placeholder.png', '0314-9693783', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et73', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0311-8247940', NULL),
(416, 1, 1, 3, '25-ET-74', 'MUHAMMAD SAQIB', 'MUHAMMAD AQIL', '', '0000-00-00', 'AMINA APPARTMENT FLAT NO 37,BLOCK M ,NORTH NAZIMABAD KARACHI.', '42101-8179755-9', '', 'placeholder.png', '0335-9142888', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et74', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0308-2419606', NULL),
(417, 1, 1, 3, '25-ET-75', 'AHMAD', 'MUHAMMAD MUDASIR NAZAR', '', '0000-00-00', 'LIAQUATABAD NO 6/NAZIMABAD HOUSE/55 CLASSIC FLAT 6/703', '42101-4958882-5', '', 'placeholder.png', '0370-0559451', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et75', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0370-0559451', NULL),
(418, 1, 1, 3, '25-ET-76', 'ABDUL BARI BHATTI', 'MUHAMMAD RAUF BHATTI', '', '0000-00-00', 'HOUSE NO -9,BLOCK NO 45,SECTOR 5-E,NEW KARACHI.', '42101-4514036-7', '', 'placeholder.png', '0314-1131198', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et76', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0324-2311840', NULL),
(419, 1, 1, 3, '25-ET-77', 'MUHAMMAD ABDULLAH IMRAN', 'MUHAMMAD IMRAN', '', '0000-00-00', 'AL-FATIMA SQ-FLAT NO-C-10,NEAR JILANI MASJID,GARDEN WEST KARACHI.', '42301-4390156-9', '', 'placeholder.png', '0332-1134245', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et77', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0336-3049255', NULL),
(420, 1, 1, 3, '25-ET-78', 'MUHAMMAD ADEEN RAZA KHAN', 'KASHIF RAZA KHAN', '', '0000-00-00', 'NORTH NAZIMABAD HOUSE NO:C-20,BLOCK H.', '42101-3215465-3', '', 'placeholder.png', '0330-2860787', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et78', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0330-2860787', NULL),
(421, 1, 1, 3, '25-ET-79', 'MUHAMMAD UBAID RAZA', 'MUHAMMAD IQBAL MUGHAL', '', '0000-00-00', 'HOUSE NO:SHEEN 0/26,SECTOR NO:11-A,SCHEME 33,LASI GOTH.', '42201-0515184-1', '', 'placeholder.png', '0314-0233029', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625et79', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '0328-2369985', NULL),
(422, 1, 1, 3, '25-EET-01', 'SIDDIQUE UL LAH', 'NAJEEB UL LAH', '', '0000-00-00', 'H.NO .184 YAQOOB SHAH BASTI', '42401-3093693-9', '', 'placeholder.png', '3442275799', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625eet01', '', '2026-04-13 08:36:42', '2026-05-03 22:44:01', '3432706260', NULL),
(423, 1, 1, 3, '25-EET-02', 'MUNEEB UR REHMAN', 'MOIN UDDIN', '', '0000-00-00', 'KARACHI,SURJANI TOWN,SECTOR 4A,PLOT NO L-683.', '42401-5589081-5', '', 'placeholder.png', '0314-2084141', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625eet02', '', '2026-04-13 08:36:43', '2026-05-03 22:44:01', '3120248372', NULL),
(424, 1, 1, 3, '25-EET-03', 'HASSAN MOHIUDDIN', 'ABDUL SAGHEER', '', '0000-00-00', 'HNO:2079,SECTOR 11/2,ORANGI TOWN KARACHI.', '41304-4467408-7', '', 'placeholder.png', '0314-4532190', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625eet03', '', '2026-04-13 08:36:43', '2026-05-03 22:44:01', '0314-4532190', NULL),
(425, 1, 1, 3, '25-EET-05', 'MUHAMMAD WASEEM', 'MUHAMMAD NOUSHAD', '', '0000-00-00', 'HOUSE NO 7/5,STREET#09,SEC 11 1/2,M.M COLONY ORANGI TOWN KARACHI.', '42401-7268409-9', '', 'placeholder.png', '0317-8195513', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625eet05', '', '2026-04-13 08:36:43', '2026-05-03 22:44:01', '0310-2604240', NULL),
(426, 1, 1, 4, '25-MT-01', 'SHARIQ AHMED KHAN', 'JAVED AHMED KHAN', 'Male', '0000-00-00', 'HOUSE NO.274,ST#03,SECTOR# 11 1/2,MUHAMMAD COLONY,DISCO MORR WATER PUMP,ORANGI TOWN,KARACHI.', '34101-0277652-5', '', 'placeholder.png', '3341346013', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt01', '', '2026-04-13 08:39:23', '2026-05-03 22:44:01', '3161014644', NULL),
(427, 1, 1, 4, '25-MT-02', 'MUHAMMAD FABYAN', 'SHAFQAI ALI', 'Male', '0000-00-00', 'HOUSE NO 101/16 SECTOR 5F NORTH KARACHI', '42101-1729988-3', '', 'placeholder.png', '3120249007', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt02', '', '2026-04-13 08:39:23', '2026-05-03 22:44:01', '3132205817', NULL),
(428, 1, 1, 4, '25-MT-03', 'SYED NAHEEL ALI', 'SYED IQBAL ALI', 'Male', '0000-00-00', '5-D,9/1 ZAINAB PALACE NAZIMABAD NO 5', '42101-6431548-9', '', 'placeholder.png', '0311-4607220', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt03', '', '2026-04-13 08:39:23', '2026-05-03 22:44:01', '0316-3217746', NULL),
(429, 1, 1, 4, '25-MT-04', 'HAMZA WALI QADRI', 'SHAFI KHAN', 'Male', '0000-00-00', 'R-26 SECTOR 6D1 ANARKALI BAZZAR SURJANI TOWN KARACHI.', '42401-3939102-7', '', 'placeholder.png', '3102276718', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt04', '', '2026-04-13 08:39:23', '2026-05-03 22:44:01', '3183310023', NULL),
(430, 1, 1, 4, '25-MT-05', 'SYED ZAID ALI', 'SYED SHAKIR ALI', 'Male', '0000-00-00', '192-SEC 11E,NORTH KARACHI.', '42101-7619155-3', '', 'placeholder.png', '3002055378', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt05', '', '2026-04-13 08:39:23', '2026-05-03 22:44:01', '3332055378', NULL),
(431, 1, 1, 4, '25-MT-06', 'DANIYAL', 'HAKHMAT ULLAH NASIR', 'Male', '0000-00-00', 'FLAT E-10 ,AMEER CENTRE ,SECTOR 11H,HORTH KARACHI.', '42101-4325877-7', '', 'placeholder.png', '0370-3130050', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt06', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3122834789', NULL),
(432, 1, 1, 4, '25-MT-07', 'ABDUL BASIT', 'AZEEM ALI', 'Male', '0000-00-00', 'HOUSE NO:L/515, SECTOR 5C-4,NORTH KARACHI.', '42101-2339930-9', '', 'placeholder.png', '0332-4760694', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt07', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3147213847', NULL),
(433, 1, 1, 4, '25-MT-08', 'ALIYAN', 'NASIR MEHMOOD', 'Male', '0000-00-00', 'H#101/22,5/F,NEW KARACHI,DUA CHOWAK.', '42201-7147924-3', '', 'placeholder.png', '0311-3047446', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt08', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3113047446', NULL),
(434, 1, 1, 4, '25-MT-09', 'FAIZAN FAREED', 'MALIK IMDAD FAREED', 'Male', '0000-00-00', 'HOUSE NO 101,SIDDIQ GOTH,SURJANI CITY,KARACHI.', '36301-173358179', '', 'placeholder.png', '0340-3402855', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt09', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3403402855', NULL),
(435, 1, 1, 4, '25-MT-10', 'ABDUL HANNAN', 'ASLAM', 'Male', '0000-00-00', 'HOUSE NO:101/16,SECTOR 5F,NORTH KARACHI.', '42101-3213406-1', '', 'placeholder.png', '0316-2427796', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt10', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3162427796', NULL),
(436, 1, 1, 4, '25-MT-11', 'HAFIZ SYED MUHAMMAD ZAIN UL ABEEDEEN', 'MUHAMMAD SHAFEE ALAM', 'Male', '0000-00-00', 'HOUSE NO:1809,SECTOR NO:11-1/2,ISLAM CHOWK,ORANGI,KARACHI.', '42401-6539023-1', '', 'placeholder.png', '0310-2063427', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt11', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3102063427', NULL),
(437, 1, 1, 4, '25-MT-12', 'MUHAMMAD ROMAN', 'AKRAM UDDIN', 'Male', '0000-00-00', 'HOUSE NO:920,SEC 10/L,ORANGI TOWN,KARACHI.', '42101-0722973-7', '', 'placeholder.png', '0312-2861892', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt12', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '0370-9143148', NULL),
(438, 1, 1, 4, '25-MT-13', 'FURQAN WAQAR', 'WAQAR AHMED', 'Male', '0000-00-00', 'FB-AREA,BLOCK 8,KARACHI,PLOT NO:645,AZIZABAD.', '42101-4290475-5', '', 'placeholder.png', '0331-3499409', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt13', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3313499409', NULL),
(439, 1, 1, 4, '25-MT-14', 'HAFIZ AMEER HAMZA', 'MUHAMMAD JAVID', 'Male', '0000-00-00', 'BLK D,STREET#23,SECTOR 11 1/2,ORANGI TOWN,KARACHI.', '34603-5882751-3', '', 'placeholder.png', '0317-2851419', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt14', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '0312-1019701', NULL),
(440, 1, 1, 4, '25-MT-15', 'BILAWAL AHMED', 'SIRAJ MUHAMMAD', 'Male', '0000-00-00', 'H NO:B-173,M.P.R COLONY,MANGHOPIR ROAD KARACHI.', '42401-3535751-7', '', 'placeholder.png', '0319-2945167', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt15', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '0345-2925890', NULL),
(441, 1, 1, 4, '25-MT-16', 'HUNAIN', 'SALMAN SHAFI', 'Male', '0000-00-00', 'HOUSE# 581,SEC 81L ,ORANGI TOWN KARACHI', '42401-1377744-7', '', 'placeholder.png', '3122413285', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt16', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3022310780', NULL),
(442, 1, 1, 4, '25-MT-17', 'ARMAN KHAN', 'SHAH JAHAN BADSHAH', 'Male', '0000-00-00', 'HOUSE NO B586 PATHAN COLONY MAIN SARAFA BAZAR KARACHI', '42401-1624845-7', '', 'placeholder.png', '3142929971', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt17', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3413496990', NULL),
(443, 1, 1, 4, '25-MT-18', 'RAJA MUHAMMAD SOHAIB', 'MEHBOOB HUSSAIN', 'Male', '0000-00-00', 'PIB GHOSIA COLONY ,HOUSE # J-143 ,KARACHI.', '37301-9773909-3', '', 'placeholder.png', '0318-1028801', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt18', '', '2026-04-13 08:39:24', '2026-05-03 22:44:01', '3062278669', NULL),
(444, 1, 1, 4, '25-MT-19', 'HAMZA', 'MUHAMMAD ASIF ALI', 'Male', '0000-00-00', 'H.NO L-412,SECTOR 5/D,SURJANI TOWN KARACHI.', '42101-7851264-5', '', 'placeholder.png', '0334-3305035', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt19', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0333-3184605', NULL),
(445, 1, 1, 4, '25-MT-20', 'SYED MUHAMMAD WALI', 'SYED MUHAMMAD MMURTAZA', 'Male', '0000-00-00', 'L-665 SECTOR 5-A/2  NORTH KARACHI', '42101-2119658-7', '', 'placeholder.png', '3182086866', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt20', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '3322621884', NULL),
(446, 1, 1, 4, '25-MT-21', 'ASAD HUSSAIN', 'RASHID HUSSAIN', 'Male', '0000-00-00', 'HOUSE# C/10 JHANGIRABAD B ROAD C ,NAZIMABAD .', '42101-2251085-3', '', 'placeholder.png', '0335-2676373', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt21', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '3002535372', NULL),
(447, 1, 1, 4, '25-MT-22', 'ALI SHAHZAD', 'KHURRAM SHAHZAD', 'Male', '0000-00-00', 'HN:120.BABA WILLAT ALI SHAH COLONY , ORNAGI TOWN KARACHI', '42401-9799040-7', '', 'placeholder.png', '3408354314', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt22', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '3408354314', NULL),
(448, 1, 1, 4, '25-MT-23', 'SYED AMMAD AHMAD', 'SYED AQEEL AHMAD', 'Male', '0000-00-00', 'SECTOR 5/F,HOUSE # 109/7,NEW KARACHI.', '42101-5693911-1', '', 'placeholder.png', '3160277734', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt23', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '3161612500', NULL),
(449, 1, 1, 4, '25-MT-24', 'MUHAMMAD TAYYAB HASSAN', 'MUHAMMAD ZAHID HASSAN', 'Male', '0000-00-00', 'H# I-26, NAVAL COLONY ,HAWAKSBAY ROAD MARIPUR KARACHI.', '42401-7253934-7', '', 'placeholder.png', '0334-2960150', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt24', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0300-2943285', NULL),
(450, 1, 1, 4, '25-MT-25', 'MUHAMMAD HUNAIN', 'MUHAMMAD LAEEQUE', 'Male', '0000-00-00', 'HOUSE NO 23/12,SECTOR 5/D ,NEW KARACHI.', '42101-1411639-1', '', 'placeholder.png', '0315-2478798', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt25', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0344-2364730', NULL),
(451, 1, 1, 4, '25-MT-26', 'MUHAMMAD SIDDIQ AHMED', 'AQEEL AHMED', 'Male', '0000-00-00', 'HOUSE NO 59,SECTOR 5F,MOHALLA ORANGI TOWN ,CITY,KARACHI WEST.', '42401-5823078-9', '', 'placeholder.png', '0333-7151332', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt26', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '03122-852863', NULL),
(452, 1, 1, 4, '25-MT-27', 'AHMED RAZA', 'MAQSOOD AHMED', 'Male', '0000-00-00', 'MUHALLA YOUSUF GOTH NEW KARACHI WASTI ,A-526', '42101-0908267-5', '', 'placeholder.png', '0311-2587817', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt27', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0310-2842819', NULL),
(453, 1, 1, 4, '25-MT-28', 'MUHAMMAD MUZAMIL', 'MUHAMMAD HABIB', 'Male', '0000-00-00', 'H/NO 2031,GHAZIABAD SECTOR 111/2 ORANGI TOWN KARACHI.', '42401-7673768-3', '', 'placeholder.png', '0315-2538459', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt28', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0319-2342756', NULL),
(454, 1, 1, 4, '25-MT-29', 'ZAIN UL ABIDEEN', 'RASHEED KHAN', 'Male', '0000-00-00', 'BEHAR COLONY,JAMSHED ROAD NO 2 .', '42201-9524317-3', '', 'placeholder.png', '3222866574', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt29', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0327-3628364', NULL),
(455, 1, 1, 4, '25-MT-30', 'MUHAMMAD TALHA', 'NIZAM UDDIN', 'Male', '0000-00-00', 'MAKAN NO SD 24,BLOCK A,MUHALLAH NORTH NAZIMABAD KARACHI ,WASTI.', '42101-9072444-1', '', 'placeholder.png', '0319-6852177', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt30', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '3273713825', NULL),
(456, 1, 1, 4, '25-MT-31', 'MUHAMMAD USAMN', 'AMIR MUHAMMAD', 'Male', '0000-00-00', 'HOUSE NO:277 BLOCK 06,LIAQUATABAD KARACHI', '41302-8679836-1', '', 'placeholder.png', '0317-2651649', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt31', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '3183016343', NULL),
(457, 1, 1, 4, '25-MT-32', 'MUHAMMAD ALI', 'MUHAMMAD FAISAL', 'Male', '0000-00-00', 'AWAMI CHOWK HOUSE NO#43,STREET NO#01,SECTOR NO#11,SAMI MOHALLA,HASHMI COLONY,ORANGI TOWN', '42401-3396240-5', '', 'placeholder.png', '0314-8464974', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt32', '', '2026-04-13 08:39:25', '2026-05-03 22:44:01', '0319-8145353', NULL),
(458, 1, 1, 4, '25-MT-33', 'MUHAMMAD RAZA', 'SAJID IQBAL', 'Male', '0000-00-00', 'HOUSE NO 87,SECTOR 13/F ORANGI TOWN KARACHI.', '42401-2489932-7', '', 'placeholder.png', '0318-4837522', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt33', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0300-2125794', NULL),
(459, 1, 1, 4, '25-MT-34', 'ABDUL SAMAD', 'MUHAMMAD YOUSUF', 'Male', '0000-00-00', 'BLOCK 79,SECTOR 5G,HOUSE NO  10,NEW KARACHI.', '42101-8916055-2', '', 'placeholder.png', '0317-0230047', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt34', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0311-0205390', NULL),
(460, 1, 1, 4, '25-MT-35', 'MUHAMMAD HASSAN KHAN', 'MUHAMMAD ASIF KHAN', 'Male', '0000-00-00', 'HNO R-863,SEC  15A/4 BUFFER ZONE', '', '', 'placeholder.png', '0301-2354436', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt35', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0301-2354436', NULL),
(461, 1, 1, 4, '25-MT-36', 'MUHAMMAD WASIF ZAFAR', 'ZAFAR IRSHAD', 'Male', '0000-00-00', 'FLAT NO B2/7 ,DAWOOD HEIGHTS SECTOR 5K NORTH KARACHI.', '42101-6075663-9', '', 'placeholder.png', '0321-2018254', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt36', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0321-8708255', NULL),
(462, 1, 1, 4, '25-MT-37', 'MANAN KHAN', 'MUHAMMAD IMRAN KHAN', 'Male', '0000-00-00', 'GULSHAN-E-ZIA SEC 11-1/2 ,H/NO K-C61', '42201-7177432-3', '', 'placeholder.png', '0318-2672334', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt37', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0313-2617575', NULL),
(463, 1, 1, 4, '25-MT-38', 'MUHAMMAD HASAN', 'IRSHAD AHMED KHAN', 'Male', '0000-00-00', '3/433-A LIAQUATABAD KARACHI', '42101-3650875-1', '', 'placeholder.png', '0313-2476134', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt38', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0310-1046195', NULL),
(464, 1, 1, 4, '25-MT-39', 'ROHAAN AHMED', 'MUFEED AHMED', 'Male', '0000-00-00', 'HOUSE NO:L123 SECTOR:5A/2 NORTH KARACHI', '42101-2220337-5', '', 'placeholder.png', '0336-1136720', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt39', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0311-1262697', NULL),
(465, 1, 1, 4, '25-MT-40', 'RAHIM', 'ASHRAF ALI', 'Male', '0000-00-00', 'HNO 67,MUHAMMAD TALIB COLONY,LIAQUATABAD NO 1,KARACHI.', '42101-1277135-7', '', 'placeholder.png', '0335-7956814', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt40', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0335-3112477', NULL),
(466, 1, 1, 4, '25-MT-41', 'MUHAMMAD SAAD ULLAH', 'MUHAMMAD REHMAT ULLAH', 'Male', '0000-00-00', 'R-263,SEC 15/A /3 BUFFER ZONE KARACHI', '42101-4450327-3', '', 'placeholder.png', '0334-9422101', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt41', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0306-9196133', NULL),
(467, 1, 1, 4, '25-MT-42', 'ABDUL SAMAD KHAN', 'ARSHAD HUSSAIN', 'Male', '0000-00-00', 'FLAT #107 AA COUNTRY TERRACE GULZAR-E-HIJRI SCHEME#33 .', '31202-1798941-1', '', 'placeholder.png', '0342-8685312', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt42', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0315-4719984', NULL),
(468, 1, 1, 4, '25-MT-43', 'MUHAMMAD SHAHIYAR', 'RAFAT SAEED', 'Male', '0000-00-00', 'HOUSE NO 1010/3 ALI BASTI GULBAHAR NO 1,KARACHI', '42101-7299656-3', '', 'placeholder.png', '0315-0971445', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt43', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0313-2049486', NULL),
(469, 1, 1, 4, '25-MT-44', 'ZAIN NAWAZ', 'OWAIS NAWAZ MUGHAL', 'Male', '0000-00-00', 'F.B AREA BLOCK 8 7/13', '42101-6678224-3', '', 'placeholder.png', '0331-2426861', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt44', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '0334-3724719', NULL),
(470, 1, 1, 4, '25-MT-45', 'QAZI MUHAMMAD ZAHEER', 'QAZI MUHAMMAD SHAMIM SIDDIQUI', 'Male', '0000-00-00', 'H-NO 1109,SEC 4-D ,SURJANI TOWN', '42101-2813148-9', '', 'placeholder.png', '03101-024153', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt45', '', '2026-04-13 08:39:26', '2026-05-03 22:44:01', '03122-177022', NULL),
(471, 1, 1, 4, '25-MT-46', 'MUHAMMAD IBRAHIM JAVED', 'JAVED AKHTER', 'Male', '0000-00-00', 'R-87 15 A/3 BUFFER ZONE,KARACHI', '42101-8455035-7', '', 'placeholder.png', '0313-2813873', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt46', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0316-1052383', NULL),
(472, 1, 1, 4, '25-MT-47', 'HUZAIFA', 'SARDAR HASSAN', 'Male', '0000-00-00', 'HOUSE NO B-1125,MOHALLAH YOUSUF GOTH NEW KARACHI.', '42401-9921097-3', '', 'placeholder.png', '0327-3733466', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt47', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0301-2044571', NULL),
(473, 1, 1, 4, '25-MT-48', 'MUHAMMAD HAMZA ULLAH KHAN', 'MUHAMMAD HABIB ULLAH KHAN', 'Male', '0000-00-00', 'HNO II-J-15/1-B,NAZIMABAD NO 2 ,KARACHI', '42101-0281518-9', '', 'placeholder.png', '0335-9934401', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt48', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0300-2654838', NULL),
(474, 1, 1, 4, '25-MT-49', 'MUBBASHIR AHMED', 'HANIF AHMED', 'Male', '0000-00-00', '5/29 A-AREA LIAQUATABAD KARACHI', '42101-0236623-3', '', 'placeholder.png', '0320-2031679', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt49', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0314-6333822', NULL),
(475, 1, 1, 4, '25-MT-50', 'HASNAIN ARIF', 'SHAIKH MUHAMMAD IRFAN', 'Male', '0000-00-00', 'FLAT NO-608,BLOCK B,PHA MAYMAR TOWER,GULSHAN-E-MAYMAR.', '42101-7092958-9', '', 'placeholder.png', '0371-1374357', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt50', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0322-3257027', NULL),
(476, 1, 1, 4, '25-MT-51', 'SYED WASIL ALI', 'SYED ABID ALI', 'Male', '0000-00-00', 'A-204,2ND FLOOR,RAZA ARCADE,14-B,SHADMAN TOWN KARACHI.', '42101-6947555-1', '', 'placeholder.png', '0315-2886438', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt51', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0336-2880335', NULL),
(477, 1, 1, 4, '25-MT-52', 'SYED TAQI HAIDER', 'SYED SOHAIL HAIDER', 'Male', '0000-00-00', 'OLD-RIZVIA-SOCIRTY BLOCK D,HOUSE NO 27.', '42000-3554154-9', '', 'placeholder.png', '0300-2471790', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt52', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0322-2107853', NULL),
(478, 1, 1, 4, '25-MT-53', 'SUFYAN AHMED', 'MUHAMMAD AFZAL', 'Male', '0000-00-00', 'HOUSE NO:R-662,SEC 33/E,KORANGI NO 2 1/2,KARACHI.', '42201-0285882-7', '', 'placeholder.png', '0310-2468886', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt53', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0310-3081087', NULL),
(479, 1, 1, 4, '25-MT-54', 'ABDUL AZIZ QURESHI', 'AHMED ALI QURESHI', 'Male', '0000-00-00', 'R-376,SECTOR 15A/2,BUFFERZONE ,NORTH KARACHI.', '42101-8965341-7', '', 'placeholder.png', '0313-2048565', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt54', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0347-2912116', NULL),
(480, 1, 1, 4, '25-MT-55', 'KASHAN', 'MANZOOR AHMED SIDDIQUI', 'Male', '0000-00-00', 'NORTH KARACHI SEC-3,LS-168', '42101-6979162-1', '', 'placeholder.png', '0311-3872767', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt55', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0312-2578581', NULL),
(481, 1, 1, 4, '25-MT-56', 'MUHAMMMAD OVAIS', 'MUHAMMAD SOHAIL', 'Male', '0000-00-00', 'ORANGI TOWN KARACHI SECTOR 12-L,HOUSE NO#339', '42401-2893244-7', '', 'placeholder.png', '0310-1089534', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt56', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0315-2324689', NULL),
(482, 1, 1, 4, '25-MT-57', 'MUHAMMAD HUMAIR', 'RAZAWAL KHAN', 'Male', '0000-00-00', 'HOUSE NO:120,BLOCK 5,MUHALLAH FEDERAL B-AREA,GULBERG KARACHI WASTI.', '42101-5084667-5', '', 'placeholder.png', '0314-8539980', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt57', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0314-2338479', NULL),
(483, 1, 1, 4, '25-MT-58', 'MUHAMMAD ANNAS AHMED', 'MUHAMMAD IMRAN', 'Male', '0000-00-00', 'NEW KARACHI SURJANI TOWN,HOUSE NO 69.', '42401-3634194-3', '', 'placeholder.png', '0318-6412421', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt58', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0318-6412421', NULL),
(484, 1, 1, 4, '25-MT-59', 'SYED YAHYAH ABDUL REHMAN', 'NOOR MUHAMMAD KHALID', 'Male', '0000-00-00', 'R-149 SECTOR:Z-6 GULSHAN-E-MAYMAR KARACHI', '42101-8132249-5', '', 'placeholder.png', '0333-0296255', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt59', '', '2026-04-13 08:39:27', '2026-05-03 22:44:01', '0337-2393310', NULL),
(485, 1, 1, 4, '25-MT-60', 'MUHAMMAD WASIF', 'HUSSAIN ABBAS', 'Male', '0000-00-00', 'H-35,B-7,2ND FLOOR,RIZVIZ SOCIETY', '42101-2303467-1', '', 'placeholder.png', '0340-8080387', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt60', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0340-8080387', NULL),
(486, 1, 1, 4, '25-MT-61', 'MUHAMMAD UMER', 'MUHAMMAD AMIR', 'Male', '0000-00-00', 'P-15,BLOCK NO-N,PEOPLES COLONY NORTH NAZIMABAD', '42101-0509361-5', '', 'placeholder.png', '0315-2219132', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt61', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0300-2275610', NULL),
(487, 1, 1, 4, '25-MT-62', 'ABDUL REHMAN', 'MUHAMMAD ASIF', 'Male', '0000-00-00', 'SECTOR 5C-4 NORTH KARACHI HOUSE NO:L-151', '42101-2867043-6', '', 'placeholder.png', '0344-2194928', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt62', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0347-1200031', NULL),
(488, 1, 1, 4, '25-MT-63', 'RAZI AHMED', 'SHABBIR AHMED', 'Male', '0000-00-00', 'HOUSE NO 633,SECTOR 11 1/2,JUNAID NAGAR ORANGI TOWN,KARACHI.', '42401-4759227-3', '', 'placeholder.png', '0348-2846156', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt63', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0345-2933518', NULL),
(489, 1, 1, 4, '25-MT-64', 'MUHAMMAD TALHA JAMIL', 'MUHAMMAD JAMIL', 'Male', '0000-00-00', 'HNO:467,STREET NO 02,SADIQABAD,SEC 11 1/2,ORANGI TOWN KARACHI.', '42401-8327788-1', '', 'placeholder.png', '0317-2200969', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt64', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0330-1392377', NULL),
(490, 1, 1, 4, '25-MT-65', 'MUHAMMAD SHAYAN', 'MUHAMMAD SHAFIQ', 'Male', '0000-00-00', 'H# 275,1100 QUATTER,PIRABAD,GULBAHAR,KARACHI.', '42101-5324848-9', '', 'placeholder.png', '0300-2678791', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt65', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0300-2678791', NULL),
(491, 1, 1, 4, '25-MT-66', 'ABDUL RAHMAN', 'SIBTEY RASOOL', 'Male', '0000-00-00', 'HOUSE NO:L-636,SECTOR NO:5A/4,NORTH KARACHI.', '42101-9435419-1', '', 'placeholder.png', '0314-8315271', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt66', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0317-1232428', NULL),
(492, 1, 1, 4, '25-MT-67', 'MUHAMMAD ALI', 'ASIM NISAR', 'Male', '0000-00-00', 'PLOT NO:356,3RD FLOOR,BLOCK 6,LIAQUATABAD,KARACHI.', '42101-1469856-7', '', 'placeholder.png', '0311-2452346', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt67', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0337-1261008', NULL),
(493, 1, 1, 4, '25-MT-68', 'MUHAMMAD ABDULLAH', 'MUHAMMAD SULEHEEN', 'Male', '0000-00-00', 'H-188,USMANIA COLONY B ROAD,NAZIMABAD NO 1', '42101-0172109-9', '', 'placeholder.png', '0310-2621318', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt68', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0336-2110048', NULL),
(494, 1, 1, 4, '25-MT-69', 'MUHAMMAD AYAN KHAN QHOURI', 'MUHAMMAD RAHEEL KHAN GHOURI', 'Male', '0000-00-00', '5C H.NO:20/10 NAZIMABAD NO 5, KARACHI .', '42301-7083394-1', '', 'placeholder.png', '3253299691', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt69', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '3140319788', NULL),
(495, 1, 1, 4, '25-MT-70', 'MUHAMMAD MUSAB AHSAN', 'NAWAB MIAN', 'Male', '0000-00-00', 'FLAT NO:B-301,SECTOR 14-B,SHADMAN NO.1,KARACHI.', '42101-5233944-5', '', 'placeholder.png', '0315-5197305', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt70', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0313-2827036', NULL);
INSERT INTO `students` (`id`, `institution_id`, `session_id`, `technology_id`, `roll_no`, `name`, `father_name`, `gender`, `dob`, `address`, `cnic`, `email`, `student_image`, `phone`, `class_name`, `department_id`, `section`, `enrollment_date`, `status`, `suspension_reason`, `username`, `plain_password`, `created_at`, `updated_at`, `parent_phone`, `fee_plan_id`) VALUES
(496, 1, 1, 4, '25-MT-71', 'SANAULLAH KHAN', 'SAAD ULLAH KHAN', 'Male', '0000-00-00', 'HOUSE NO:74 STREET-2,SECTOR 4,HBCHS,NAVAL COLONY KARACHI.', '38101-4770752-3', '', 'placeholder.png', '0316-2712901', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt71', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0333-2067949', NULL),
(497, 1, 1, 4, '25-MT-72', 'MAAZ UR REHMAN', 'RASHID UR REHMAN', 'Male', '0000-00-00', 'D/96 WAHEEDABAD GOLIMAR KARACHI.', '42101-2469114-7', '', 'placeholder.png', '0312-2628160', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt72', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0331-5211707', NULL),
(498, 1, 1, 4, '25-MT-73', 'AYAN', 'MUHAMMAD ISMAIL', 'Male', '0000-00-00', 'W-V/40,LIAQUATABAD ANGARA GOTH KARACHI.', '42101-6289389-5', '', 'placeholder.png', '0342-8320386', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt73', '', '2026-04-13 08:39:28', '2026-05-03 22:44:01', '0318-3799628', NULL),
(499, 1, 1, 4, '25-MT-74', 'DANISH', 'DEEN MUHAMMAD', 'Male', '0000-00-00', 'QAIM KHANI COLONY,HOUSE NO 516,SECTOR 21.', '42401-0131163-9', '', 'placeholder.png', '0332-3827565', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt74', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0323-2405162', NULL),
(500, 1, 1, 4, '25-MT-75', 'MUHAMMAD AASHIR', 'HASHIM SIDDIQUE', 'Male', '0000-00-00', 'HOUSE NUMBER A-215,BLOCK C,NAYA NAZIMABAD KARACHI.', '42401-3743100-5', '', 'placeholder.png', '0321-2327001', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt75', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '3323025915', NULL),
(501, 1, 1, 4, '25-MT-76', 'MUHAMMAD ASHIR', 'MUHAMMAD AQIL REHMAN', 'Male', '0000-00-00', 'AL-GHAZI UILLAS R-155,NEAR 4K,NORTH KARACHI.', '42101-4484222-1', '', 'placeholder.png', '0370-3230661', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt76', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0313-2503821', NULL),
(502, 1, 1, 4, '25-MT-77', 'MUHAMMAD HURAIM', 'MUHAMMAD IDRESS', 'Male', '0000-00-00', 'R-163,BLOCK 7-D1,NORTH KARACHI.', '42401-8160591-9', '', 'placeholder.png', '0334-7367858', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt77', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0310-2553765', NULL),
(503, 1, 1, 4, '25-MT-79', 'MUHAMMAD YASEEN', 'MUHAMMAD SHAKIR', 'Male', '0000-00-00', 'HOUSE NO:L-403,SECTOR 11-L,NORTH KARACHI,KARACHI', '42101-5648641-5', '', 'placeholder.png', '0314-5900902', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt79', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0316-8941017', NULL),
(504, 1, 1, 4, '25-MT-80', 'MUHAMMAD BILAL KHAN', 'MUHAMMAD AQEEL KHAN', 'Male', '0000-00-00', 'HOUSE NO:114,BLOCK 8,AZIZABAD FEDERAL B AREA KARACHI.', '42101-9904658-3', '', 'placeholder.png', '03101-288285', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt80', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0345-2837364', NULL),
(505, 1, 1, 4, '25-MT-81', 'MUHAMMAD UMER', 'MUHAMMAD ISRAIL', 'Male', '0000-00-00', 'HNO :3036,BABA WILAYAT ALI SHAH COLONY,ORANGI TOWN,KARACHI.', '42401-3237120-1', '', 'placeholder.png', '0318-2350897', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt81', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0340-2457875', NULL),
(506, 1, 1, 4, '25-MT-82', 'MUHAMMAD RASHID', 'MUHAMMAD ASLAM', 'Male', '0000-00-00', 'H NO K:273,BABA WILAYAT ALI SHAH COLONY,ORANGI TOWN,KARACHI.', '42401-1630953-3', '', 'placeholder.png', '0314-1208846', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt82', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '3402457499', NULL),
(507, 1, 1, 4, '25-MT-83', 'MUHAMMAD SHAHJEE KHAN', 'MUHAMMAD RIZWAN KHAN', 'Male', '0000-00-00', '171/11 AURANGABAD,PAPOSH NAGAR,NAZIMABAD#5,KARACHI.', '42101-5842763-7', '', 'placeholder.png', '0322-2211101', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt83', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '021-3264457', NULL),
(508, 1, 1, 4, '25-MT-84', 'MUHAMMAD QASEEM RAJPUT', 'MUHAMMAD RASHID', 'Male', '0000-00-00', 'MUHALLAH L-1/12,HOUSE NO:1/12,BUKSH WALEEJ GUZRI,BAZAR AREA,CANTONMENT,KARACHI,.', '42301-7176436-7', '', 'placeholder.png', '0331-0300687', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt84', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0333-0211015', NULL),
(509, 1, 1, 4, '25-MT-85', 'MUHAMMAD ZOHAIB', 'MUHAMMAD YAMEEN', 'Male', '0000-00-00', 'BLOCK-E-BISMILLAH RESIDENCY,NORTH NAZIMABAD KARACHI.', '42101-9777694-7', '', 'placeholder.png', '0319-9252361', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt85', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0333-2136981', NULL),
(510, 1, 1, 4, '25-MT-86', 'SYED MEHSAN ZAIDI', 'AKHTAR HUSSAIN', 'Male', '0000-00-00', 'HOUSE NO:D-26,SECTOR 11,AREA URDU CHOCK,ORANGI TOWN,KARACHI.', '42401-8038001-3', '', 'placeholder.png', '0311-8287215', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt86', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0332-0032815', NULL),
(511, 1, 1, 4, '25-MT-87', 'SHEIKH ABDULLAH', 'SHEIKH MUNWAR', 'Male', '0000-00-00', 'FLAT A-2,NASIR CENTER,SEC 11-B,NORTH KARACHI.', '42501-8508870-3', '', 'placeholder.png', '0321-2808750', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt87', '', '2026-04-13 08:39:29', '2026-05-03 22:44:01', '0311-2080748', NULL),
(512, 1, 1, 4, '25-MT-88', 'MUHAMMAD SUBHAN KHAN', 'MUHAMMAD WAQAS', 'Male', '0000-00-00', 'PARAGON GRAMMER SCHOOL,HOUSE NO:D-144,USMANIA SOCIETY.', '42101-3644181-9', '', 'placeholder.png', '0334-7354817', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt88', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0300-2249367', NULL),
(513, 1, 1, 4, '25-MT-89', 'ANAS', 'MUHAMMAD HAMID', 'Male', '0000-00-00', '3/19,B-1,AREA LIAQUATABAD KARACHI.', '42301-8352491-7', '', 'placeholder.png', '0329-3075464', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt89', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0329-3075464', NULL),
(514, 1, 1, 4, '25-MT-90', 'MUHAMMAD MURSALEEN', 'MUHAMMAD MURTAZA', 'Male', '0000-00-00', 'ORANGI TOWN SEC 11 1/2 KARACHI', '42401-2118328-7', '', 'placeholder.png', '3114069474', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt90', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '3114069474', NULL),
(515, 1, 1, 4, '25-MT-91', 'MUHAMMAD ALI', 'MUHAMMAD AKRAM', 'Male', '0000-00-00', 'HOUSE NO:950,SECTOR 8,MUHALLA ORANGI TOWN,KARACHI WEST.', '', '', 'placeholder.png', '0311-8400274', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt91', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0337-8328962', NULL),
(516, 1, 1, 4, '25-MT-92', 'SYED MOHSIN ALI', 'SYED MAQSOOD ALI', 'Male', '0000-00-00', 'HOUSE NO:03,STREET NO:2,ALIGARH COLONY,ORANGI TOWN,KARACHI.', '42401-4319296-9', '', 'placeholder.png', '0333-2349906', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt92', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0333-2179232', NULL),
(517, 1, 1, 4, '25-MT-93', 'ABDUL HADI', 'ASIF AZIZ', 'Male', '0000-00-00', 'H/NO,E-59,PHASE II,DEFENCE VIEW,KARACHI.', '42301-4255630-3', '', 'placeholder.png', '0334-3615676', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt93', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0330-2187894', NULL),
(518, 1, 1, 4, '25-MT-94', 'MUHAMMAD AMMAD', 'MUHAMMAD FAROOQ', 'Male', '0000-00-00', 'HOUSE NO 257,STREET NO 09,SECTOR I,MANZOOR COLONY KARACHI.', '31103-6664732-1', '', 'placeholder.png', '0301-2075208', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt94', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0333-2172851', NULL),
(519, 1, 1, 4, '25-MT-95', 'ABDULLAH ARSHAD', 'ARSHAD AHMED KHAN', 'Male', '0000-00-00', 'HOUSE NO:RS-1,SECTOR 1,QSBA COLONY,MANGHOPIR ROAD,KARACHI.', '42401-4649927-1', '', 'placeholder.png', '0314-2031264', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt95', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0314-2031264', NULL),
(520, 1, 1, 4, '25-MT-96', 'HASAN AHMED QURESHI', 'IMRAN AHMED QURESHI', 'Male', '0000-00-00', 'PLOT L-565,STREET 10,SECTOR 5L,NEW KARACHI.', '42201-1047400-5', '', 'placeholder.png', '0349-1808524', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt96', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0346-3012863', NULL),
(521, 1, 1, 4, '25-MT-97', 'ASHADULLAH', 'RIYAZUL ISLAM', 'Male', '0000-00-00', 'HNO:261,AZIMABAD MANSOOR NAGAR,SEC 11 1/2,ORANGI TOWN.', '42101-4681607-5', '', 'placeholder.png', '0314-8375867', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt97', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0314-2592373', NULL),
(522, 1, 1, 4, '25-MT-99', 'ZOHAIB ALI', 'MUHAMMAD HAROON', 'Male', '0000-00-00', 'G-ROAD,HOUSE NO:14612,STREET NO 14,MUHALLA BIHAR COLONY,LIYARI.', '42301-4151079-1', '', 'placeholder.png', '0340-9755788', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt99', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '', NULL),
(523, 1, 1, 4, '25-MT-100', 'MUHAMMAD OWAIS KHAN', 'AMIR KHAN', 'Male', '0000-00-00', 'HOUSE NO:282,ST/3,ALTAZ NAGAR,ORANGI TOWN KARACHI.', '42401-4514408-7', '', 'placeholder.png', '0317-4743729', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt100', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0311-2471780', NULL),
(524, 1, 1, 4, '25-MT-101', 'MUHAMMAD NAWAZ KHAN', 'AMIR KHAN', 'Male', '0000-00-00', 'HOUSE NO:282,ST/3,ALTAF NAGAR,ORANGI TOWN KARACHI.', '42401-4418553-7', '', 'placeholder.png', '0317-4743729', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt101', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0311-2471780', NULL),
(525, 1, 1, 4, '25-MT-102', 'MUHAMMAD BASIM', 'MUHAMMAD ARIF', 'Male', '0000-00-00', 'FLAT NO:B-405,AL-AMNA AVE,SEC:7D/1,NORTH KARACHI.', '42101-7624559-1', '', 'placeholder.png', '0345-3028703', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt102', '', '2026-04-13 08:39:30', '2026-05-03 22:44:01', '0331-3750651', NULL),
(526, 1, 1, 4, '25-MT-103', 'MUHAMMAD WASIF SHAHZAD', 'MUHAMMAD IMRAN', 'Male', '0000-00-00', 'H#72,STREET#03,SEC 14/H,JOHAR CHOWK ,ORANGI TOWN KARACHI.', '42401-6328842-1', '', 'placeholder.png', '0318-2351034', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt103', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0349-2470315', NULL),
(527, 1, 1, 4, '25-MT-104', 'KHUZAIMA AHMED', 'NAWAID AHMED', 'Male', '0000-00-00', 'HOUSE NO# R-797,SECTOR 15 A/2,BUFFERZONE NORTH KARACHI', '42101-3624277-1', '', 'placeholder.png', '0345-3040152', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt104', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0349-1944158', NULL),
(528, 1, 1, 4, '25-MT-105', 'MUHAMMAD SHAKIR', 'MUHAMMAD ZAHID NIZAMI', 'Male', '0000-00-00', '14/H ALLAH WARIS STREET NO#04,HOUSE NO 326,ORANGI TOWN,KARACHI.', '42401-3262776-9', '', 'placeholder.png', '0310-3949926', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt105', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0332-3577650', NULL),
(529, 1, 1, 4, '25-MT-106', 'MUHAMMAD USMAN SHAIKH', 'MUHAMMAD FAHIMUDDIN', 'Male', '0000-00-00', '', '', '', 'placeholder.png', '', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt106', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '', NULL),
(530, 1, 1, 4, '25-MT-107', 'UZAIR HUSSAIN', 'MAZHAR HUSSAIN', 'Male', '0000-00-00', 'NAZIMABAD,KARACHI 5D-11/4.MUHAMMADI TERRIES.', '42101-7932219-1', '', 'placeholder.png', '0370-2741010', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt107', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0343-3041732', NULL),
(531, 1, 1, 4, '25-MT-108', 'MUHAMMAD AHMER', 'RASHID MEHMOOD', 'Male', '0000-00-00', 'NORTH KARACHI,SECTOR 5A-3,HOUSE NUMBER L-755.', '42101-6354231-7', '', 'placeholder.png', '0313-105-7309', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt108', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0333-2270554', NULL),
(532, 1, 1, 4, '25-MT-109', 'MUHAMMAD SAAD ALI', 'IRSHAD ALI', 'Male', '0000-00-00', 'HOUSE NO:C-1/55,SECTOR -9E,ORANGI TOWN.', '42401-2829555-3', '', 'placeholder.png', '0310-4633422', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt109', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0300-3368880', NULL),
(533, 1, 1, 4, '25-MT-110', 'MUHAMMAD HASSAM NIYAZ', 'MUHAMMAD NIYAZ', 'Male', '0000-00-00', 'HOUSE NO:106 A,SEC 11-B,NORTH KARACHI,KARACHI WEST.', '42101-3725391-9', '', 'placeholder.png', '0336-1850985', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt110', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0333-3191142', NULL),
(534, 1, 1, 4, '25-MT-111', 'MUHAMMAD SHAHZAIB', 'MUHAMMAD ASHRAF', 'Male', '0000-00-00', 'HOUSE NO # 210,SECTOR 5E,NEW KARACHI.', '42101-3573361-1', '', 'placeholder.png', '0310-8635391', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt111', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0314-1130155', NULL),
(535, 1, 1, 4, '25-MT-112', 'ABDUL HANNAN', 'WAHAB UDDIN', 'Male', '0000-00-00', '5 B1,R-190,NORTH KARACHI.', '42101-2543449-3', '', 'placeholder.png', '0316-2631588', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt112', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0310-1088390', NULL),
(536, 1, 1, 4, '25-MT-113', 'MUHAMMAD ZAID SIDDIQUI', 'MUHAMMAD KHALID', 'Male', '0000-00-00', 'P.I.B COLONY NEAR K.M.C PARK,HOUSE NO:1911.', '42201-7449094-5', '', 'placeholder.png', '0317-8879478', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt113', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0314-3684259', NULL),
(537, 1, 1, 4, '25-MT-114', 'ABDUL REHMAN QURESHI', 'SAJID ALI', 'Male', '0000-00-00', 'ORANGI TOWN KARACHI,SECTOR 7/B PLOT#261,STEET #06', '42401-7394874-3', '', 'placeholder.png', '0312-2195140', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt114', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0313-2488033', NULL),
(538, 1, 1, 4, '25-MT-115', 'MUHAMMAD ABDULLAH', 'ABDUL QAYYUM SIDDIQUI', 'Male', '0000-00-00', '1/28 A AREA ,LIAQUATABAD KARACHI.', '42101-1677694-9', '', 'placeholder.png', '0330-2099575', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt115', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0334-3195104', NULL),
(539, 1, 1, 4, '25-MT-116', 'FAIZAN ALI', 'MUHAMMAD ALI', 'Male', '0000-00-00', 'SECTOR 9/E,ORANGI TOWN,KARACHI,HOUSE NO,C.I-55.', '42401-2527951-3', '', 'placeholder.png', '0318-2207201', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt116', '', '2026-04-13 08:39:31', '2026-05-03 22:44:01', '0318-2207201', NULL),
(540, 1, 1, 4, '25-MT-117', 'MEHMOOD ALI', 'AZIZ ALI', 'Male', '0000-00-00', 'HOUSE NO L-41,SECTOR L-1,MYMARABAD SURJANI TOWN,KARACHI.', '42101-4334253-1', '', 'placeholder.png', '0312-8415772', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt117', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0315-4392252', NULL),
(541, 1, 1, 4, '25-MT-118', 'MUHAMMAD NABEEL KHAN', 'SHAHANSHAH BABAR', 'Male', '0000-00-00', 'ORANGI TOWN SECTOR 1-D,HOUSE NO/683.', '42101-9719420-5', '', 'placeholder.png', '0317-1093110', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt118', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0315-2888607', NULL),
(542, 1, 1, 4, '25-MT-119', 'MUDASSAR AHMED', 'ASHIQ MUHAMMAD', 'Male', '0000-00-00', 'HOUSE NUMBER A-986,QASBA COLONY ISLAMIA A-986.', '42401-4133406-3', '', 'placeholder.png', '0333-3265372', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt119', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0318-2549944', NULL),
(543, 1, 1, 4, '25-MT-120', 'HUBAIB', 'MUHAMMAD IMRAN', 'Male', '0000-00-00', 'HOUSE NO 315,SECTOR 10 L,AL-FAROOQ SCOIETY ORANGI TOWN KARACHI.', '42401-5627521-9', '', 'placeholder.png', '0316-2515154', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt120', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0315-5768919', NULL),
(544, 1, 1, 4, '25-MT-121', 'DANIYAL', 'ABDUL SATTAR', 'Male', '0000-00-00', 'NEW KARACHI SEC NO 4.', '42401-5493517-7', '', 'placeholder.png', '0319-4962826', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt121', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0319-4962826', NULL),
(545, 1, 1, 4, '25-MT-122', 'MUHAMMAD ABDULLAH', 'SHAHID IQBAL', 'Male', '0000-00-00', 'HOUSE#L-978,SECTOR 5-D,SURJANI TOWN', '41304-5395329-9', '', 'placeholder.png', '0333-2773722', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt122', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0333-2644020', NULL),
(546, 1, 1, 4, '25-MT-123', 'ABDUL RAFAY', 'MUHAMMAD RAUF', 'Male', '0000-00-00', 'SURJANI-ARABIAN-VILLAS BLOCK G,STREET 72,HOUSE:A-129', '42201-3711016-1', '', 'placeholder.png', '0312-1102143', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt123', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0332-2140653', NULL),
(547, 1, 1, 4, '25-MT-132', 'MUHAMMAD SIKANDER ALI', 'HAKIM ALI', 'Male', '0000-00-00', 'B-27,ABUZAR GHAFFARI TOWN,PHASE II,SCHEME 33,KARACHI.', '42101-9990154-1', '', 'placeholder.png', '0310-2833931', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt132', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0314-2970044', NULL),
(548, 1, 1, 4, '25-MT-141', 'MUHAMMAD MIR HAMZA', 'MUHAMMAD NAEEM', 'Male', '0000-00-00', 'DAD MUHAMMAD PAN HOUSE,BAGDADI SAFI LAN LAYARI.', '42301-1749309-5', '', 'placeholder.png', '0329-3774310', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mt141', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0320-1315230', NULL),
(549, 1, 1, 4, '25-EMT-01', 'ABDUL MUBDEE KAZI', 'SOHAIL AHMED', '', '0000-00-00', 'H/NO G-165 DEFENCE VIEW PHASE II ,KARACHI', '42301-1527344-9', '', 'placeholder.png', '03456191441', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt01', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '3002229027', NULL),
(550, 1, 1, 4, '25-EMT-02', 'MUHAMMAD RAZA', 'MUHAMMAD RASHID', '', '0000-00-00', 'ORANGI TOWN SECTOR FE NEAR ALKHIDMAT HOUSE', '42101-9712340-1', '', 'placeholder.png', '03700129238', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt02', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '0312-1026520', NULL),
(551, 1, 1, 4, '25-EMT-03', 'FARHAJ ALI', 'MUMTAZ ALI', '', '0000-00-00', 'H # 8/13 BLOCK-2 LIAQUATABAD KARACHI', '42201-4664861-1', '', 'placeholder.png', '0314-5043941', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt03', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '03168314852', NULL),
(552, 1, 1, 4, '25-EMT-05', 'MUHAMMAD ZAID NAEEM NADEEM', 'NAEEM AHMED', '', '0000-00-00', 'H.NO,R-181.GULSHAN -E- SURJANI PHASE II.BLOCK H.', '42701-0407794-1', '', 'placeholder.png', '03152648288', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt05', '', '2026-04-13 08:39:32', '2026-05-03 22:44:01', '03152648288', NULL),
(553, 1, 1, 4, '25-EMT-06', 'MUHAMMAD USMAN SHAIKH', 'MUHAMMAD FAHIMUDDIN', '', '0000-00-00', 'HOUSE NO 1-1436,SECTOR 1,MAYMARABAD', '42401-6272047-3', '', 'placeholder.png', '0370-2578898', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt06', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '03007020120', NULL),
(554, 1, 1, 4, '25-EMT-07', 'MUHAMMAD AMAAN KHAN', 'MUHAMMAD QAMAR KHAN', '', '0000-00-00', 'H.NO:R-140,KARIMI CHOWRANGI SEC-2,SURJANI KARACHI.', '42101-5029207-9', '', 'placeholder.png', '0370-2876581', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt07', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '0345-2115788', NULL),
(555, 1, 1, 4, '25-EMT-08', 'MUHAMMAD FAHAD', 'MUHAMMAD AZHAR', '', '0000-00-00', 'HOUSE NO#L-83,SECTOR 5L,NORTH KARACHI', '42101-0388752-7', '', 'placeholder.png', '0314-7544828', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt08', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '0315-2610922', NULL),
(556, 1, 1, 4, '25-EMT-10', 'SHERAZ', 'MUHAMMAD ALI', '', '0000-00-00', 'HNO:420,ABDUL REHIM GOTH NEW KARACHI.', '42401-8633306-9', '', 'placeholder.png', '0316-2118875', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt10', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '0311-2927699', NULL),
(557, 1, 1, 4, '25-EMT-11', 'SARJEEL IKRAM', 'MUHAMMAD IKRAM', '', '0000-00-00', 'ORANGI TOWN,GULSHAN-E-BIHAR SEC:16,BISMILLAH COLONY,PLOT NO#314,STREET NO:08.', '42401-7981050-3', '', 'placeholder.png', '0314-6567512', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt11', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '0347-8743291', NULL),
(558, 1, 1, 4, '25-EMT-12', 'SHAYAN ULLAH KHAN', 'IMRAN KHAN', '', '0000-00-00', '35/7,B1,AREA LIAQUATABAD KARACHI.', '42101-2297054-1', '', 'placeholder.png', '0315-3288358', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt12', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '0321-2697745', NULL),
(559, 1, 1, 4, '25-EMT-13', 'MUHAMMAD ASHAL', 'SUMAIR GHAYAS', '', '0000-00-00', 'NORTH KARACHI SEC-10,AL-REHMAN,ARCADE FLAT NO A-16.', '42401-8076046-5', '', 'placeholder.png', '0330-2089318', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emt13', '', '2026-04-13 08:39:33', '2026-05-03 22:44:01', '0332-3268198', NULL),
(560, 1, 1, 5, '25-CT-01', 'SYED ABID ALI', 'SYED AMIR ALI', '', '0000-00-00', 'H NO, KMC 603 ST, 19 SECTOR 11,TOUHEED COLONY O.T KARACHI.', '42101-4509875-5', '', 'placeholder.png', '03306586735', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct01', '', '2026-04-13 08:43:13', '2026-05-03 22:44:01', '03350413203', NULL),
(561, 1, 1, 5, '25-CT-02', 'BILAL REHMAN', 'JAMIL RHMAN', '', '0000-00-00', '15 A-3 R-4,BUFFERZONE KARACHI', '42101-8707136-3', '', 'placeholder.png', '03232623590', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct02', '', '2026-04-13 08:43:14', '2026-05-03 22:44:01', '03002281499', NULL),
(562, 1, 1, 5, '25-CT-03', 'MUHAMMAD MINHAR ALAM', 'MUHAMMAD IRSHAD ALAM', '', '0000-00-00', 'FLAT # 21,BLOCK-C ,ANAR KALI PLAZA ,SEC 5-K ,NORTH KARACHI.', '42101-9685925-7', '', 'placeholder.png', '0319-2990784', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct03', '', '2026-04-13 08:43:14', '2026-05-03 22:44:01', '0336-2337106', NULL),
(563, 1, 1, 5, '25-CT-04', 'ABDUL HADI', 'MUHAMMAD KAMRAN', '', '0000-00-00', 'HOUSE NO#L-1252,SEC 5D,KDA,SURJANI TOWN KARACHI.', '42401-2882191-1', '', 'placeholder.png', '0313-3991669', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct04', '', '2026-04-13 08:43:14', '2026-05-03 22:44:01', '0311-2044134', NULL),
(564, 1, 1, 5, '25-CT-05', 'SAMAR ABBAS', 'BAZO', '', '0000-00-00', 'SHADMAN TOWN 1,KDA FLATS,PHASE II,FLAT NO:F-20,KARACHI.', '71201-4772764-7', '', 'placeholder.png', '0317-2817211', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct05', '', '2026-04-13 08:43:14', '2026-05-03 22:44:01', '0317-2817211', NULL),
(565, 1, 1, 5, '25-CT-06', 'ISMAIL NAWAZ', 'MUHAMMAD NAWAZ', '', '0000-00-00', 'HOUSE#41/5,BUSSINESS RECADIS ROAD,PATEL PARA KARACHI', '13505-0345016-1', '', 'placeholder.png', '0348-2254632', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct06', '', '2026-04-13 08:43:14', '2026-05-03 22:44:01', '0335-0318131', NULL),
(566, 1, 1, 5, '25-CT-07', 'NASAR AHMED SIDDIQUE', 'NAUSHAD AHMED SIDDIQUE', '', '0000-00-00', 'R-122 15AS,BUFFER ZONE', '42101-8692159-3', '', 'placeholder.png', '0331-3332824', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct07', '', '2026-04-13 08:43:15', '2026-05-03 22:44:01', '0331-3332824', NULL),
(567, 1, 1, 5, '25-CT-08', 'UZAIR KHAN', 'ATTAB  KHAN', '', '0000-00-00', 'HOUSE NO KEC 301,SECTOR 4F,ORANGI TOWN KARACHI.', '42401-3708952-9', '', 'placeholder.png', '0314-8905061', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct08', '', '2026-04-13 08:43:15', '2026-05-03 22:44:01', '0314-8905061', NULL),
(568, 1, 1, 5, '25-CT-09', 'ABDULLAH BIN SOHAIL', 'SOHAIL AHMED', '', '0000-00-00', 'L-2891, BLOCK 2, METROVILLE-III, SCHEME -33.', '42501-8260366-9', '', 'placeholder.png', '0315-2234213', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct09', '', '2026-04-13 08:43:15', '2026-05-03 22:44:01', '03197342344', NULL),
(569, 1, 1, 5, '25-CT-10', 'MUHAMMAD AHMED', 'MUHAMMAD ZAKIR', '', '0000-00-00', 'HOUSE NO 36/9 SEC 5D,NEW KARACHI.', '42101-4044882-5', '', 'placeholder.png', '0318-8221233', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct10', '', '2026-04-13 08:43:15', '2026-05-03 22:44:01', '0321-5499671', NULL),
(570, 1, 1, 5, '25-CT-11', 'ABDUL MOIZ', 'ANSAR AHMED', '', '0000-00-00', 'HOUSE NO 320,SEC 11/E,FATIMA JINNAH COLONY,NORTH KARACHI.', '42101-2117013-7', '', 'placeholder.png', '0329-3078199', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct11', '', '2026-04-13 08:43:15', '2026-05-03 22:44:01', '0329-3078202', NULL),
(571, 1, 1, 5, '25-CT-12', 'SYED SOHAIB HUSSAIN', 'ZAHID HUSSAIN', '', '0000-00-00', '5E 19/1 ,FIRST FLOOR,NAZIMABAD NO 5,KARACHI 74600.', '42101-6505095-9', '', 'placeholder.png', '0320-9251330', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct12', '', '2026-04-13 08:43:16', '2026-05-03 22:44:01', '0333-3412695', NULL),
(572, 1, 1, 5, '25-CT-13', 'FAIZAN NAZEER', 'BAKHT NAZEER', '', '0000-00-00', 'HNO:A/159 AJAB KHAN COLONY,NORTH NAZIMABAD KARACHI.', '42401-8976727-5', '', 'placeholder.png', '0304-2009349', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct13', '', '2026-04-13 08:43:16', '2026-05-03 22:44:01', '0300-2284448', NULL),
(573, 1, 1, 5, '25-CT-14', 'EBAD ALI', 'MUHAMMAD SADIQ', '', '0000-00-00', 'HOUSE NO:223 GALI NO:15,MORIA GOTH NO  4,SECTOR 12-L,ORANGI TOWN KARACHI.', '42401-2713081-7', '', 'placeholder.png', '0314-7846152', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct14', '', '2026-04-13 08:43:16', '2026-05-03 22:44:01', '0322-2415441', NULL),
(574, 1, 1, 5, '25-CT-15', 'SYED MUHAMMAD AHMED', 'SYED MUHAMMAD KASHIF', '', '0000-00-00', 'HOUSE NO 190,SECTOR 11,FAROQ COLONY,ORANGI TOWN KARACHI.', '42401-1126401-5', '', 'placeholder.png', '0324-8241687', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct15', '', '2026-04-13 08:43:16', '2026-05-03 22:44:01', '0310-2213889', NULL),
(575, 1, 1, 5, '25-CT-16', 'SYED MUHAMMAD UMAR', 'SYED MUHAMMAD KASHIF', '', '0000-00-00', 'HOUSE NO:190,SECTOR 11,FAROQ COLONY,ORANGI TOWN,KARACHI.', '42401-4804026-9', '', 'placeholder.png', '0371-0182140', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct16', '', '2026-04-13 08:43:16', '2026-05-03 22:44:01', '0310-2213889', NULL),
(576, 1, 1, 5, '25-CT-17', 'HASSAN ALI', 'MUHAMMAD ALI', '', '0000-00-00', 'WAHID COLONY,BLOCK B,NORTH NAZIMABAD KARACHI,HOUSE NO # A-174.', '42101-7233087-9', '', 'placeholder.png', '0329-2126381', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct17', '', '2026-04-13 08:43:16', '2026-05-03 22:44:01', '0308-2918867', NULL),
(577, 1, 1, 5, '25-CT-18', 'MUHAMMAD HASSAN', 'ABDUL AZIZ', '', '0000-00-00', 'HOUSE # H-121,AREA H,QASBA COLONY ,MPR,KARACHI.', '42401-1427338-7', '', 'placeholder.png', '0317-2400217', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct18', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '0315-3877059', NULL),
(578, 1, 1, 5, '25-CT-19', 'MUHAMMAD ZAIN', 'MUHAMMAD DILSHAD', '', '0000-00-00', 'HOUSE NO 69/1 RIZVIA SCOIETY NAZIMABAD HOUSE # 69/1', '42101-1940049-5', '', 'placeholder.png', '03182787903', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct19', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '03228217562', NULL),
(579, 1, 1, 5, '25-CT-20', 'MUHAMMAD HASNAIN', 'MUHAMMAD NADEEM', '', '0000-00-00', 'HOUSE NO:7/11 LIAQUATABAD B-1,AREA KARACHI.', '36302-1222906-9', '', 'placeholder.png', '0310-1618606', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct20', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '0315-1060705', NULL),
(580, 1, 1, 5, '25-CT-21', 'ABUB KAR SADIQ', 'ALAUD DIN', '', '0000-00-00', 'H.NO:FL-2/16SECTOR NO 01,SULTANABAD MANGHOPIR,KARACHI.', '21705-2530293-9', '', 'placeholder.png', '0324-8246782', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct21', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '0305-1383918', NULL),
(581, 1, 1, 5, '25-CT-22', 'SAJAWAL WALI', 'WALI UR REHMAN', '', '0000-00-00', 'H # B-676,NUSRAT BHUTTO COLONY,NORTH NAZIMABAD,KARACHI.', '42101-3391225-9', '', 'placeholder.png', '03370-0748223', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct22', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '03333-223736', NULL),
(582, 1, 1, 5, '25-CT-23', 'SHAIKH MUHMMAD TALHA', 'SHAIKH MUHAMMAD TAHIR', '', '0000-00-00', 'R-138,SECTOR Z.IV,GULSHAN-MAYMAR.', '42501-4720361-5', '', 'placeholder.png', '0331-1369558', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct23', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '0331-1369558', NULL),
(583, 1, 1, 5, '25-CT-24', 'SAMEER UL HAQ', 'SAIF UL HAQ YOUSFI', '', '0000-00-00', 'HOUSE NO:1444,SECTOR L-1,MAYMARABA,SURJANI TOWN.', '42401-8127906-1', '', 'placeholder.png', '0334-2008514', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct24', '', '2026-04-13 08:43:17', '2026-05-03 22:44:01', '0334-2005527', NULL),
(584, 1, 1, 5, '25-CT-25', 'ZOHAIB HASSAN', 'MUHAMMAD BACHA KHAN', '', '0000-00-00', 'HOUSE NO A-157,NEIGHBOURHOOD ROAD NAGAR CITY,KARACHI,NAZIMABAD NO 5.', '42101-4505719-3', '', 'placeholder.png', '0318-9383093', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct25', '', '2026-04-13 08:43:18', '2026-05-03 22:44:01', '0323-7030880', NULL),
(585, 1, 1, 5, '25-CT-26', 'MUHAMMAD SHAYAN', 'MUHAMMAD ASLAM', '', '0000-00-00', 'H-NO 85,MUHAMMADABAD HASAN,COLONY GULBAHAR,KARACHI.', '42101-9479551-3', '', 'placeholder.png', '0313-2334391', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct26', '', '2026-04-13 08:43:18', '2026-05-03 22:44:01', '0315-0238769', NULL),
(586, 1, 1, 5, '25-CT-27', 'MUHAMMAD SAAD', 'MUHAMMAD RIAZ', '', '0000-00-00', 'HOUSE-26,STREET -02,JAVED BASHIR,SCOIETY.', '31201-7310798-7', '', 'placeholder.png', '0309-2627539', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct27', '', '2026-04-13 08:43:18', '2026-05-03 22:44:01', '0332-2505686', NULL),
(587, 1, 1, 5, '25-CT-28', 'ZUBAIR ARSHAD', 'ARSHAD MEHMOOD', '', '0000-00-00', 'HOUSE NO 136,SECTOR 13/G,ORANGI TOWN KARACHI.', '61101-3903724-9', '', 'placeholder.png', '0319-6411660', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct28', '', '2026-04-13 08:43:18', '2026-05-03 22:44:01', '0316-1890820', NULL),
(588, 1, 1, 5, '25-CT-29', 'MUBASHIR SHAFIQ', 'MUHAMMAD SHAFIQ', '', '0000-00-00', 'NASTER ROAD PATEL PARA,F-281/A.', '42201-3166576-3', '', 'placeholder.png', '0310-1084356', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct29', '', '2026-04-13 08:43:18', '2026-05-03 22:44:01', '0300-7028169', NULL),
(589, 1, 1, 5, '25-CT-30', 'UBAID ULLAH', 'MUKTHAR KHAN', '', '0000-00-00', 'ORNAGI TOWN 5,NUMBER', '42401-2216338-3', '', 'placeholder.png', '0370-8608445', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ct30', '', '2026-04-13 08:43:18', '2026-05-03 22:44:01', '0340-2872959', NULL),
(590, 1, 1, 5, '25-ECT-01', 'SAMIULLAH', 'SAEED AKBAR', '', '0000-00-00', 'F-281 NEAR JAHANGIR ROAD WEST PA ,PATEL PARA GARDEN', '13503-5735518-5', '', 'placeholder.png', '03409676145', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ect01', '', '2026-04-13 08:43:19', '2026-05-03 22:44:01', '03003501007', NULL),
(591, 1, 1, 5, '25-ECT-02', 'HARIS', 'MUHAMMAD NAZIR', '', '0000-00-00', 'HAJI UMER GOTH MANGHOPIR,H.NO:227', '42301-8153371-1', '', 'placeholder.png', '0319-2990655', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ect02', '', '2026-04-13 08:43:19', '2026-05-03 22:44:01', '0345-2586477', NULL),
(592, 1, 1, 5, '25-ECT-03', 'SYED ABDUL AHAD', 'SYED ABDUL WAHEED', '', '0000-00-00', 'HOUSE NO:32/1,SECTOR 5-D,NORTH KARACHI,NEAR KALA SCHOOL.', '42101-4086377-9', '', 'placeholder.png', '0315-1090460', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ect03', '', '2026-04-13 08:43:19', '2026-05-03 22:44:01', '0300-2517889', NULL),
(593, 1, 1, 6, '25-ELT-01', 'MUHAMMAD TAHA', 'MUHAMMAD NADEEM', '', '0000-00-00', 'AL-FAROOQ SCOIETY ,ORANGI TOWN H.NO 445.', '36103-7816210-7', '', 'placeholder.png', '0310-6057921', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt01', '', '2026-04-13 08:47:49', '2026-05-03 22:44:01', '0340-2867265', NULL),
(594, 1, 1, 6, '25-ELT-02', 'DAYYAN KHAN SHERWANI', 'SAJID KHAN SHERWANI', '', '0000-00-00', 'HOUSE # R-112 ,SECTOR  5B-1 NORTH KARACHI.', '42101-1939946-7', '', 'placeholder.png', '0321-3818628', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt02', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '03312331118', NULL),
(595, 1, 1, 6, '25-ELT-03', 'MUHAMMAD ABDUL RAFAY KHAN', 'MUHAMMAD KHALID KHAN', '', '0000-00-00', 'SURJANI TOWN SECTOR L-1,H.NO R-I 10.', '42401-5480493-1', '', 'placeholder.png', '03042330659', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt03', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '03212194268', NULL),
(596, 1, 1, 6, '25-ELT-04', 'MUHAMMAD HASEEB', 'ZIA UD DIN', '', '0000-00-00', 'R-342 -15A-4 BUFFERZONE NORTH NAZIMABAB KARACHI', '42101-3203826-9', '', 'placeholder.png', '03151660405', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt04', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '03453327293', NULL),
(597, 1, 1, 6, '25-ELT-05', 'TAHIR EAJAZ', 'MUHAMMAD EAJAZ UDDIN', '', '0000-00-00', 'HOUSE # 502,L-BLOCK,BABA WILAYAT ALI COLONY,ORANGI TOWN KARACHI.', '42101-2812963-3', '', 'placeholder.png', '03353806337', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt05', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '03477042305', NULL),
(598, 1, 1, 6, '25-ELT-06', 'SHAIKH ABDUL WASAY ALI', 'SHAIKH MUKHTAR ALI', '', '0000-00-00', 'HOUSE NO;A-235 TOUHEED COLONY ,BLOCK L,SECTOR II,ORANGI TOWN,KARACHI.', '42401-1527636-3', '', 'placeholder.png', '03151082765', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt06', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '03332106755', NULL),
(599, 1, 1, 6, '25-ELT-07', 'HUZAIFA AHMED', 'DILSHAD AHMED', '', '0000-00-00', 'H# A-25,BLOCK 13D -1 ,MADINA COLONY,GULSHAN-E-IQBAL,KARACHI', '42201-3018549-9', '', 'placeholder.png', '0319-7903041', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt07', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0323-2210833', NULL),
(600, 1, 1, 6, '25-ELT-08', 'MUHAMMAD UBAID', 'MUHAMMAD NAEEM', '', '0000-00-00', 'R-351,SECTOR 10,NORTH KARACHI.', '42101-5657753-9', '', 'placeholder.png', '03343057126', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt08', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '03306213503', NULL),
(601, 1, 1, 6, '25-ELT-09', 'MUHAMMAD ARHAM ASGHAR', 'MUHAMMAD ASGHAR', '', '0000-00-00', 'H NO:L-71,SECTOR -2 , NORTH KARACHI.', '42501-1543817-3', '', 'placeholder.png', '0312-2548327', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt09', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0370-2282634', NULL),
(602, 1, 1, 6, '25-ELT-10', 'MUHAMMAD AMMAD NAEEM', 'MUHAMMAD NAEEM', '', '0000-00-00', 'BARA BOARD PAK COLONY C-143', '42401-3323684-1', '', 'placeholder.png', '0325-3924889', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt10', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0333-2114085', NULL),
(603, 1, 1, 6, '25-ELT-11', 'SYED AHAD AHMED', 'SYED ASIF AHMED', '', '0000-00-00', 'NAZIMABAD NO 5E 23/12', '42201-7451983-9', '', 'placeholder.png', '0311-7768921', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt11', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0300-0340634', NULL),
(604, 1, 1, 6, '25-ELT-12', 'KHWAJA HASSAN ASKARI ANSARI', 'KHWAJA KASHIF HUSSAIN ANSARI', '', '0000-00-00', 'QASBA COLONY KARACHI,HOUSE NO F-114.', '42401-9026302-0', '', 'placeholder.png', '0313-2299883', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt12', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0315-8126957', NULL),
(605, 1, 1, 6, '25-ELT-13', 'SHAIKH ABBAS NADEEM', 'SHAIKH MUHAMMAD NADEEM', '', '0000-00-00', 'HOUSE NO P23-24,BLOCK B,NORTH NAZIMABAD KARACHI.', '42101-5699255-5', '', 'placeholder.png', '0370-8528722', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt13', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0315-2612044', NULL),
(606, 1, 1, 6, '25-ELT-14', 'MUHAMMAD AYYAN', 'MUHAMMAD FAIZAN', '', '0000-00-00', 'FLAT NO 203,HUMNA HEIGHTS SECTOR 4-B,SURJANI TOWN KARACHI.', '42201-5073850-9', '', 'placeholder.png', '0334-3878005', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt14', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0301-2348847', NULL),
(607, 1, 1, 6, '25-ELT-15', 'AHMAD ALI', 'MUHAMMAD ALI', '', '0000-00-00', 'HOUSE# 333-334,GARDEN WEST KARACHI.', '71801-0346618-9', '', 'placeholder.png', '0343-5654614', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt15', '', '2026-04-13 08:47:50', '2026-05-03 22:44:01', '0312-8816869', NULL),
(608, 1, 1, 6, '25-ELT-16', 'ASADULLAH KHAN', 'MUHAMMAD NADEEM', '', '0000-00-00', 'HOUSE NO R2.BLOCK A,PTV SOCIETY.', '36303-8741235-1', '', 'placeholder.png', '0345-7309535', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt16', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0307-3121678', NULL),
(609, 1, 1, 6, '25-ELT-17', 'MUHAMMAD HUZAIFA', 'MUHAMMAD ASHRAF AZAD', '', '0000-00-00', 'HNO R-115,MANGHOPIR ROAD NEAR AL-GHAZI VILLAS N.K.', '42301-7637188-3', '', 'placeholder.png', '0333-3032093', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt17', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0317-4725293', NULL),
(610, 1, 1, 6, '25-ELT-18', 'MUHAMMAD AHMED', 'MUHAMMAD JAVED SHAMS', '', '0000-00-00', 'SURJANI TOWN II.KHUDA KI BASTI,STREET 11,HOUSE NO :175', '42101-8973561-7', '', 'placeholder.png', '0316-3300617', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt18', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0300-2699233', NULL),
(611, 1, 1, 6, '25-ELT-19', 'SHAN ALI', 'MUHAMMAD ASHRAF', '', '0000-00-00', 'HOUSE NO 43,BLOCK G,MOHALLA NEW LABOUR COLONY SITE,KARACHI', '42401-5059767-9', '', 'placeholder.png', '0360-2834759', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt19', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0301-0312558', NULL),
(612, 1, 1, 6, '25-ELT-20', 'MUHAMMAD ARSHIYAN', 'MUHAMMAD ASIF', '', '0000-00-00', 'HOUSE NO# 315,SECTOR 51/A,KORANGI KARACHI.', '42201-6227483-7', '', 'placeholder.png', '0313-1217724', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt20', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0316-1273012', NULL),
(613, 1, 1, 6, '25-ELT-21', 'KHURRAM SHAHZAD', 'ABDUL QAYYUM', '', '0000-00-00', '4-A-E/153,PAKSARHAD,COLONY NAZIMABAD NO-4,KARACHI.', '42101-4686332-7', '', 'placeholder.png', '0332-2303479', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt21', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0333-2167015', NULL),
(614, 1, 1, 6, '25-ELT-22', 'SYED MUHAMMAD ASKARI NAQUI', 'SYED MOHSIN ABBAS NAQUI', '', '0000-00-00', 'PLOT# F-12,FLAT#101,SAKINA GARDEN,RIZVIA SOCIETY,NAZIMABAD # 01.', '42101-9866699-9', '', 'placeholder.png', '0334-3105982', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt22', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0333-3206299', NULL),
(615, 1, 1, 6, '25-ELT-23', 'MUHAMMAD NAVEED', 'MUHAMMAD DILDAR', '', '0000-00-00', 'HOUSE NO 105-C,MAJED PADA SHANTI,NAGAR KARACHI.', '42201-1437798-5', '', 'placeholder.png', '0322-0220583', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt23', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0332-3774665', NULL),
(616, 1, 1, 6, '25-ELT-24', 'QATEEF', 'MUHAMMAD RIZWAN', '', '0000-00-00', 'H# E/353, AL-SADAQ COLONY ,SECTOR 10C,NEAR MAMOO KARYANA MERCHANT,ORANGI TOWN.', '42401-8750966-9', '', 'placeholder.png', '03468048668', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt24', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0334-2311982', NULL),
(617, 1, 1, 6, '25-ELT-25', 'MUHAMMAD HASSAN WALI', 'SULTAN MUHAMMAD', '', '0000-00-00', 'HOUSE NO# 424-425,SECTOR 11,AL-MADINA COLONY KARACHI.', '42401-8900795-3', '', 'placeholder.png', '0315-1193404', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt25', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0311-2446030', NULL),
(618, 1, 1, 6, '25-ELT-26', 'MUHAMMAD SHUREM', 'MUNAWAR ALI IDREES', '', '0000-00-00', 'HOUSE NO 8/459.LIAQUATABAD,KARACHI STREET NO 5.', '42301-0486519-3', '', 'placeholder.png', '0334-2884332', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt26', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0331-2389643', NULL),
(619, 1, 1, 6, '25-ELT-27', 'HADID BIN NOUSHIR', 'NOUSHIR', '', '0000-00-00', 'A/NO-KMC NO-108-AE-406-A-MILLAT COLONY,SECTOR-11,ORANGI TOWN KARACHI.', '42401-1745358-7', '', 'placeholder.png', '0315-8979876', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt27', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0311-1232178', NULL),
(620, 1, 1, 6, '25-ELT-28', 'MUHAMMAD SALMAN KHAN', 'PERVEZ KHAN', '', '0000-00-00', 'H NO:343,ST NO 6,BAWANI CHALI S.I.T.E,KARACHI NO:16 MANGHOPIR ROAD.', '42401-9928473-5', '', 'placeholder.png', '0329-2262581', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt28', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0333-3006532', NULL),
(621, 1, 1, 6, '25-ELT-30', 'MUHAMMAD MUSTAFA', 'MEHBOOB ALAM', '', '0000-00-00', 'HOUSE NO:88,SEC 14C,BILAL COLONY,ORANGI TOWN,KARACHI.', '42401-1577511-5', '', 'placeholder.png', '0371-0010360', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt30', '', '2026-04-13 08:47:51', '2026-05-03 22:44:01', '0341-0833728', NULL),
(622, 1, 1, 6, '25-ELT-31', 'MUHAMMAD FASIH', 'MUHAMMAD ASLAM', '', '0000-00-00', 'F-218/4,MARTIN QUARTERS,JHANGIR ROAD,KARACHI.', '42201-2092325-7', '', 'placeholder.png', '0334-1353917', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt31', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0307-2599814', NULL),
(623, 1, 1, 6, '25-ELT-32', 'AYAN ALI', 'ZAHID ALI', '', '0000-00-00', 'HOUSE NO:N-755,SEC 7-A,SURJANI TOWN,KARACHI.', '42401-6579289-3', '', 'placeholder.png', '0313-2157652', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt32', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0315-2628881', NULL),
(624, 1, 1, 6, '25-ELT-33', 'SYED UMAIR HUSSAIN', 'SYED FAROOQ HUSSAIN', '', '0000-00-00', 'HOUSE NO:F-14512,MARTIN QUARTERS TEEN HATTI,JHANGIR ROAD,KARACHI.', '42201-2623173-3', '', 'placeholder.png', '0333-2382480', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt33', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0310-3488491', NULL),
(625, 1, 1, 6, '25-ELT-34', 'SYED MUHAMMAD FAIZAN ALI SHAH', 'DASTAR HUSSAIN SHAH', '', '0000-00-00', 'AGRA TAJ COLONY,KNCER LYARI NAVAL,FLAT AREA:64,BLOCK V-10.', '37201-3382854-5', '', 'placeholder.png', '0319-8592668', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt34', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0324-3252854', NULL),
(626, 1, 1, 6, '25-ELT-35', 'SHOAIB AHMED', 'TANVEER AHMED', '', '0000-00-00', 'HOUSE NO:3C-13/27,NAZIMABAD NO 3,KARACHI.', '51101-1443283-5', '', 'placeholder.png', '0332-2180439', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt35', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0370-1792221', NULL),
(627, 1, 1, 6, '25-ELT-36', 'USMAN RAZA', 'ABU BAKAR SIDDIQUE', '', '0000-00-00', 'BLOCK Y,QTR#05 KARIM NCRE,LYARI AGRA TAJ COLONY KARACHI SOUTH.', '37201-1828542-3', '', 'placeholder.png', '0343-2586318', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt36', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0343-2586318', NULL),
(628, 1, 1, 6, '25-ELT-37', 'ASHER ALI', 'RASHID ALI', '', '0000-00-00', 'NORTH KARACHI,SECTOR 11-A,NORTH  KARACHI GULSHAN-E-USMAN.', '42101-2109339-1', '', 'placeholder.png', '0318-2147173', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt37', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0311-0270415', NULL),
(629, 1, 1, 6, '25-ELT-38', 'DANIYAL KHAN', 'ABID KHAN', '', '0000-00-00', 'HOUSE NO:BLOCK B-107,APSARA APARTMENT NO 5 ,FB AREA ,KARACHI', '42101-3265001-5', '', 'placeholder.png', '0327-2480876', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625elt38', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '03363234234', NULL),
(630, 1, 1, 6, '25-EELT-01', 'MUHAMMAD ASKARI', 'ANSAR HUSSAIN', '', '0000-00-00', 'ORANGI TOWN KARACHI,MADINA COLONY,SECTOR 11/C,HNO:665.', '42301-1820154-3', '', 'placeholder.png', '0343-3078271', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625eelt01', '', '2026-04-13 08:47:52', '2026-05-03 22:44:01', '0314-8857837', NULL),
(631, 1, 1, 7, '25-RAC-01', 'MUHAMMAD ASIM', 'ARSHAD MEHMOOD', '', '0000-00-00', 'HOUSE # KMC -178,SEC 10 ,USMANIA ,ORANGI TOWN ,FAQEER,KARACHI', '42401-5814140-7', '', 'placeholder.png', '03162719113', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac01', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03132957587', NULL),
(632, 1, 1, 7, '25-RAC-02', 'SYED SUMAIR JAVAID', 'SYED JAVAID IQBAL', '', '0000-00-00', 'HOUSE NO :N-1013,SECTOR 7B SURJANI TOWN KARACHI.', '42401-7143325-1', '', 'placeholder.png', '03322856777', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac02', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03112881506', NULL),
(633, 1, 1, 7, '25-RAC-03', 'MUHAMMAD MOHSIN', 'MUHAMMAD HASSAN', '', '0000-00-00', 'HOUSE NO# A-49,BLOCK -B,NORTH NAZIMABAD ,MOSSA GOTH ,KARACHI.', '42101-1158112-3', '', 'placeholder.png', '03182974861', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac03', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03349615074', NULL),
(634, 1, 1, 7, '25-RAC-04', 'USMAN', 'MUHAMMAD SALEEM', '', '0000-00-00', '3 H13/3 NAZIMABAD#3 KARACHI.', '42101-0251826-7', '', 'placeholder.png', '0342-0256087', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac04', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '0346-2512662', NULL),
(635, 1, 1, 7, '25-RAC-05', 'MUHAMMAD ZOHAIB IQBAL', 'ZAFAR IQBAL', '', '0000-00-00', 'HOUSE NO.673 ,STREET NO 1,BLOCK J,SECTOR 11 1/2 ORANGI TOWN,KARACHI.', '42401-3877406-3', '', 'placeholder.png', '03423404507', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac05', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03708395629', NULL),
(636, 1, 1, 7, '25-RAC-06', 'GHULAM MUSTAFA KHAN LODHI', 'AFTAB KHAN LODHI', '', '0000-00-00', '3/341 LIAQUATABAD KARACHI', '42101-5488921-3', '', 'placeholder.png', '03112591551', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac06', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03120246079', NULL),
(637, 1, 1, 7, '25-RAC-07', 'MUHAMMAD AHMED', 'MUHAMMAD SHAHID', '', '0000-00-00', '2/7 TALIB COLONY-II BLOCK-F ,LIQUATABAD NO. 2.', '42101-9707145-9', '', 'placeholder.png', '0314-0235872', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac07', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03243397542', NULL),
(638, 1, 1, 7, '25-RAC-08', 'MUHAMMAD BILAL', 'ABDUL MALIK', '', '0000-00-00', 'A.B.S APPARTMENT FLAT NO 2,NAZIMABAD  NO 2 KARACHI', '42000-5257095-1', '', 'placeholder.png', '03162682876', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac08', '', '2026-04-13 08:51:01', '2026-05-03 22:44:01', '03170180703', NULL),
(639, 1, 1, 7, '25-RAC-09', 'IZHAN SHAH', 'AFROZ SHAH', '', '0000-00-00', 'HOUSE NO C-140 ,FIRDOUS COLONY GOLIMAR KARACHI.', '42101-6061282-5', '', 'placeholder.png', '03118355968', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac09', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '03153864768', NULL),
(640, 1, 1, 7, '25-RAC-10', 'ABDUL BASIT HUSSAIN', 'ASIF HUSSAIN', '', '0000-00-00', 'HOUSE NO 150,SECTOR 1C , KALA MEIDAN', '42301-6249653-7', '', 'placeholder.png', '03168467393', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac10', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '03142053067', NULL),
(641, 1, 1, 7, '25-RAC-11', 'MUHAMMAD SAAD KHAN', 'MUHAMMAD ASAD KHAN', '', '0000-00-00', 'ST-9 ,L-16 4/A SURJANI TOWN KARACHI.', '42101-9270349-5', '', 'placeholder.png', '03702094845', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac11', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '03123375919', NULL),
(642, 1, 1, 7, '25-RAC-12', 'ANEES UR REHMAN CHOHAN', 'HABIB UR REHMAN', '', '0000-00-00', 'H.NO 57/8 SECTOR 5-G NEW KARACHI', '42101-8341367-9', '', 'placeholder.png', '03212463277', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac12', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '03142998879', NULL),
(643, 1, 1, 7, '25-RAC-13', 'SUFIYAN SHAHID', 'SHAHID AHMED KHAN', '', '0000-00-00', 'SHUMAIL TERRACE 5TH FLOOR PLOT 3/C ,9/3, ABBASI SHAHEED HOSPITAL', '42301-3393555-9', '', 'placeholder.png', '03249988150', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac13', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '03043430619', NULL),
(644, 1, 1, 7, '25-RAC-14', 'MUHAMMAD ANUS', 'MUHAMMAD ABDULL HAFEEZ', '', '0000-00-00', 'HOUSE NO .15 TALIB COLONY LIAQUATABAD NO.1 KARACHI', '42101-8657784-1', '', 'placeholder.png', '03136548894', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac14', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '03136548894', NULL),
(645, 1, 1, 7, '25-RAC-15', 'MUHAMMAD AHMED SIDDIQUI', 'MUHAMMAD NAEEM JAMIL', '', '0000-00-00', 'R-161,SECTOR 11-C/1,LATIF NAGAR,NORTH KARACHI.', '42101-9151786-7', '', 'placeholder.png', '03353861305', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac15', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0334-1222894', NULL),
(646, 1, 1, 7, '25-RAC-16', 'HASSAN ALI', 'RAB NAWAZ', '', '0000-00-00', 'CHENASER GOTH HOUSE NO:Z-14,STREET NO 2,KOSTANI COLONY MEHMODABAD KARACHI', '42301-8290071-9', '', 'placeholder.png', '0349-3439849', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac16', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0325-2557998', NULL);
INSERT INTO `students` (`id`, `institution_id`, `session_id`, `technology_id`, `roll_no`, `name`, `father_name`, `gender`, `dob`, `address`, `cnic`, `email`, `student_image`, `phone`, `class_name`, `department_id`, `section`, `enrollment_date`, `status`, `suspension_reason`, `username`, `plain_password`, `created_at`, `updated_at`, `parent_phone`, `fee_plan_id`) VALUES
(647, 1, 1, 7, '25-RAC-17', 'ABDUL REHMAN', 'MUHAMMAD RIAZ', '', '0000-00-00', '11-E SOCIETY NORTH KARACHI,HNO:238.', '31202-7693592-7', '', 'placeholder.png', '0326-2275122', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac17', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0325-2942251', NULL),
(648, 1, 1, 7, '25-RAC-18', 'ABDUL MOEED', 'ABDUL REHMAN', '', '0000-00-00', 'SECTOR L1,KARACHI H.L7,ST:22', '42101-5557393-3', '', 'placeholder.png', '0318-2374762', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac18', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0315-8340601', NULL),
(649, 1, 1, 7, '25-RAC-19', 'MATEE ULLAH', 'BAHARE KARAM KHAN', '', '0000-00-00', 'AL-HUDA MASJID,MUSLIMABAD NO 1,', '', '', 'placeholder.png', '0336-0216819', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac19', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0345-2279975', NULL),
(650, 1, 1, 7, '25-RAC-20', 'AL-FAHAD TARIQ KHAN', 'TARIQ RASHEED KHAN', '', '0000-00-00', 'HNO A-100,BLOCK 16,F.B-AREA KARACHI.', '42101-0563435-1', '', 'placeholder.png', '0336-2530352', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac20', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0300-2699607', NULL),
(651, 1, 1, 7, '25-RAC-21', 'MUHAMMAD SAIM', 'MUHAMMAD ALAM', '', '0000-00-00', 'S-1/739 SAUDABAD MALIR KARACHI', '42201-7259462-5', '', 'placeholder.png', '0311-8167533', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac21', '', '2026-04-13 08:51:02', '2026-05-03 22:44:01', '0311-8167533', NULL),
(652, 1, 1, 7, '25-RAC-22', 'MUHAMMAD MURTAZA ABBAS', 'BILAL ARIF', '', '0000-00-00', 'STREET 10,SEC-BLOCK A,BALDIA TOWN KARACHI.', '37202-4709647-7', '', 'placeholder.png', '0316-2805197', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac22', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0347-9023572', NULL),
(653, 1, 1, 7, '25-RAC-23', 'ISRAR AHMED', 'MUHAMMAD NAZIR', '', '0000-00-00', 'PLOT NO:87/3 GULBAHAR,400 QUARTERS NAZIMABAD.', '42101-7718492-3', '', 'placeholder.png', '0322-5462425', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac23', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0308-2698801', NULL),
(654, 1, 1, 7, '25-RAC-24', 'MUHAMMAD ZAHID', 'ZAKIR KHAN', '', '0000-00-00', 'A-14 ZUBAIR COLONY,MONGHOPIR ROAD KARACHI', '42401-5311792-7', '', 'placeholder.png', '0316-2453459', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac24', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0312-2026037', NULL),
(655, 1, 1, 7, '25-RAC-25', 'MUHAMMAD ARHAM SALMAN', 'MUHAMMAD SALMAN', '', '0000-00-00', '7/278 LIQUATABAD KARACHI,NEAR THE PRIME ACADEMY', '42101-5896615-7', '', 'placeholder.png', '0319-6726584', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac25', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0315-2592322', NULL),
(656, 1, 1, 7, '25-RAC-26', 'MUHAMMAD SAWLLAH', 'MUHAMMAD SHAFIQ', '', '0000-00-00', 'R-64,HEAVEN CITY,AHSANABAD,GULSHAN-E-MAYMAR', '42101-0998093-7', '', 'placeholder.png', '0309-0397133', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac26', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0321-2561993', NULL),
(657, 1, 1, 7, '25-RAC-27', 'MUHAMMAD HASHIR KHAN', 'MUHAMMAD ATHER KHAN', '', '0000-00-00', 'SEC-11 C-1,H:NO:L-298,NORTH KARACHI.', '42101-6931127-4', '', 'placeholder.png', '0370-3411906', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac27', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0311-8307395', NULL),
(658, 1, 1, 7, '25-RAC-28', 'AFTAB GHULAM FAREED', 'GHULAM FAREED', '', '0000-00-00', 'HOUSE NO:K-104,BLOCK F,KAUSAR WIEZI COLONY N,NAZIMABAD', '32102-5979466-7', '', 'placeholder.png', '0329-3030402', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac28', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0334-2161874', NULL),
(659, 1, 1, 7, '25-RAC-29', 'ABDULLAH', 'FAISAL', '', '0000-00-00', 'PLOT#1223,GULBAHAR#01,KARACHI.', '42101-0391024-3', '', 'placeholder.png', '0300-2853067', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac29', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0313-8225873', NULL),
(660, 1, 1, 7, '25-RAC-30', 'ZOHAIB ALI MURAD', 'MURAD ALI CHAMAN', '', '0000-00-00', 'R-1,CIVIC HOMES,BLOCK-13-E,GULSHAN-E-1QBAL KARACHI.', '42101-5647026-9', '', 'placeholder.png', '0313-8237739', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac30', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0313-2152276', NULL),
(661, 1, 1, 7, '25-RAC-31', 'SHEHZAD', 'TALIB HUSSAIN', '', '0000-00-00', 'LIYARI,SEC 36/A,PLOT# L-42,TASIER TOWN KARACHI.', '31303-8293933-3', '', 'placeholder.png', '0312-3685002', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac31', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0305-2960838', NULL),
(662, 1, 1, 7, '25-RAC-32', 'SHAIKH MUHAMMAD HUZEFA', 'MUHAMMAD HAMID', '', '0000-00-00', 'NAZIMABAD NO 3,GOL MARKET,BAHYANI MARKET,3E-11,FLAT NO 14.', '42101-1799440-7', '', 'placeholder.png', '0319-9281557', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac32', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0314-2604844', NULL),
(663, 1, 1, 7, '25-RAC-33', 'SYED ANAS ALI', 'SYED NAWAB ALI', '', '0000-00-00', 'HOUSE NO:28/2,400 QUARTER GULBHAR NO 2,KARACHI', '42101-0231025-5', '', 'placeholder.png', '0314-1132011', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac33', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0333-3270847', NULL),
(664, 1, 1, 7, '25-RAC-34', 'MUHAMMAD USMAN', 'MUHAMMAD ASHFAQ KHAN', '', '0000-00-00', '5A 4/1,PAPOSH NAGAR NAZIMABAD', '42101-3599058-7', '', 'placeholder.png', '0311-2116678', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac34', '', '2026-04-13 08:51:03', '2026-05-03 22:44:01', '0322-3783483', NULL),
(665, 1, 1, 7, '25-RAC-35', 'MUHAMMAD MOIZ', 'MUHAMMAD NASEEM', '', '0000-00-00', 'HOUSE NO# A-460,USMANIA COLONY,JAIL ROAD,KARACHI.', '42601-0396107-5', '', 'placeholder.png', '0370-1244671', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac35', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0313-2287326', NULL),
(666, 1, 1, 7, '25-RAC-36', 'ADEEL', 'FAZAL DIN', '', '0000-00-00', 'HOUSE:E/27,ZUBAIRY COLONY,MANGHOPIR ROAD,KARACHI.', '42401-0233949-5', '', 'placeholder.png', '0314-2357867', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac36', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0314-2357867', NULL),
(667, 1, 1, 7, '25-RAC-37', 'YAQOOB', 'FAZAL DIN', '', '0000-00-00', 'HOUSE:E/27,ZUBAIRY COLONY,MANGHOPIR ROAD,KARACHI.', '42401-2013840-3', '', 'placeholder.png', '0314-2261523', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac37', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0312-2705780', NULL),
(668, 1, 1, 7, '25-RAC-38', 'SAJID KARIM AZEEMI', 'KHALID KARIM BUX', '', '0000-00-00', 'GHOSIA MASJID ROAD,AGRA TAJ,COLONY,HOUSE NO:S-89,BIHAR COLONY,KARACHI.', '42301-8737034-5', '', 'placeholder.png', '0317-4729215', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac38', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0334-3011393', NULL),
(669, 1, 1, 7, '25-RAC-39', 'MUHAMMAD HAMZA', 'GHULAM MURTAZA', '', '0000-00-00', 'LS-5,STREET -9,SECTOR 18-A,QUETTA TOWN ,SUPER HIGHWAY.', '42101-2377501-7', '', 'placeholder.png', '0321-2642242', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac39', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0332-2484695', NULL),
(670, 1, 1, 7, '25-RAC-40', 'UMAM AHMED HASHMI', 'AFTAB AHMED HASHMI', '', '0000-00-00', 'GULSHAN-E-SURJANI,PHAYS II,HOUSE NO:L-59.', '42401-7785884-5', '', 'placeholder.png', '0318-2408500', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac40', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0315-8916280', NULL),
(671, 1, 1, 7, '25-RAC-41', 'MUHAMMAD ABEER KHAN', 'NAEEM IQBAL', '', '0000-00-00', 'NAZIMABAD KARACHI,HOUSE NO 202/5,DARUL-SALAM MASJID .', '42602-0353721-9', '', 'placeholder.png', '0318-4259855', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac41', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0315-2419187', NULL),
(672, 1, 1, 7, '25-RAC-42', 'MUHAMMAD SARFARAZ', 'MUHAMMAD IJAZ', '', '0000-00-00', 'HOUSE # 127/A,SECTOR-16,SIR SYED COLONY.', '42101-0271275-3', '', 'placeholder.png', '0312-1633477', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac42', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0311-2244935', NULL),
(673, 1, 1, 7, '25-RAC-43', 'ABDUL WASAY KHAN', 'ASAD AKHTER KHAN', '', '0000-00-00', '68/3 ORANGABAD NAZIMABAD 3C,KARACHI 18S.', '42101-0513273-1', '', 'placeholder.png', '0313-3587229', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac43', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0312-2266426', NULL),
(674, 1, 1, 7, '25-RAC-44', 'MUHAMMAD UMAR', 'ZAHEER AHMED', '', '0000-00-00', 'HOUSE NO:J-21-8,NEAR PATEL PARA, AREA,JHANGIR ROAD,KARACHI.', '42201-6370166-5', '', 'placeholder.png', '0318-0739489', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac44', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0318-1088071', NULL),
(675, 1, 1, 7, '25-RAC-45', 'MUHAMMAD LUQMAN', 'ABDUL JABBAR', '', '0000-00-00', 'HOUSE NO:E-245,NEAR JAHANGIR ROAD,AREA KARACHI.', '42000-8378859-7', '', 'placeholder.png', '0328-2317217', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac45', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0303-2922048', NULL),
(676, 1, 1, 7, '25-RAC-46', 'SHAFIL', 'ASIF', '', '0000-00-00', 'PLOT NO-L/46,ST NO-4,SEC-1-KDA-41,SURJANI TOWN,KARACHI.', '42101-1545004-9', '', 'placeholder.png', '0313-2637796', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac46', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0347-2398936', NULL),
(677, 1, 1, 7, '25-RAC-47', 'TAYYAB', 'ZEESHAN BALOCH', '', '0000-00-00', 'PLOT NO-119,NEAR GHANI EIEVEN,FOOT BALL GROUND,OLD SABZI MANDI NO-02,KARACHI.', '42201-1481999-3', '', 'placeholder.png', '0304-7594894', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac47', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0321-2455879', NULL),
(678, 1, 1, 7, '25-RAC-48', 'MUHAMMAD SUFYAN ANSARI', 'ABDUL REHMAN', '', '0000-00-00', 'HOUSE NO-26,SECTOR 5D.', '42401-9335738-1', '', 'placeholder.png', '0318-1054275', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac48', '', '2026-04-13 08:51:04', '2026-05-03 22:44:01', '0318-1155944', NULL),
(679, 1, 1, 7, '25-RAC-49', 'KHALID', 'ABDUL HAMEED', '', '0000-00-00', 'QUDDUSIA MASJID BLOCK-A,NAZIMABAD NO:1', '42401-7853533-3', '', 'placeholder.png', '0323-6681184', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac49', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0300-2189684', NULL),
(680, 1, 1, 7, '25-RAC-50', 'MUHAMMAD SAMI', 'ESSA', '', '0000-00-00', 'NAZIMABAD RIZVIA SCOIETY HOUSE NO:D-46.', '71602-0352005-7', '', 'placeholder.png', '0310-8341927', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac50', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0318-5536400', NULL),
(681, 1, 1, 7, '25-RAC-51', 'OBAID', 'MUHAMMAD NAEEM', '', '0000-00-00', 'DAKHANA MEHMOODABAD-HOUSE NUMBER,B-83,STREET NUMBER 2,REHMAN COLONY,MEHMOODAABAD KARACHI.', '0310-2732903', '', 'placeholder.png', '0314-1002357', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac51', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0313-1118143', NULL),
(682, 1, 1, 7, '25-RAC-52', 'MUHAMMAD TAHA ANSARI', 'MUHAMMAD SABIR ANSARI', '', '0000-00-00', 'USMANIA COLONY,HOUSE# 173,JAIL ROAD,KARACHI.', '42201-7187883-9', '', 'placeholder.png', '0313-1274450', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac52', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0315-1182460', NULL),
(683, 1, 1, 7, '25-RAC-53', 'MUHAMMAD SAIM NADEEM', 'NADEEM UDIN', '', '0000-00-00', 'NEW KARACHI SECTOR 5/E,HOUSE NO 59/9.', '', '', 'placeholder.png', '0315-2522821', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac53', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0315-2522821', NULL),
(684, 1, 1, 7, '25-RAC-54', 'MUHAMMAD HUNAIN', 'MUHAMMAD RASHID', '', '0000-00-00', 'NAYA GOLIMAR USMANIA AZHAR MASJID/HOUSE NO,B-375,ORANGI TOWN,SEC 10,MUHALLA HANIFABAD.', '42401-9610674-1', '', 'placeholder.png', '0312-0116941', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac54', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0312-0116941', NULL),
(685, 1, 1, 7, '25-RAC-55', 'HAIDER MANZOOR', 'KHAYAL MANZOOR AFRIDI', '', '0000-00-00', 'HOUSE NO 567,MUJAHID COLONY,NAZIMABAD NO 04.', '42101-2116549-9', '', 'placeholder.png', '0312-6637425', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac55', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0312-6637425', NULL),
(686, 1, 1, 7, '25-RAC-56', 'MUHAMMAD WAJAHAT', 'MUHAMMAD AMIR', '', '0000-00-00', 'FIRDOUS COLONY,GULBAHAR HOUSE B-668', '42101-6118110-9', '', 'placeholder.png', '0312-3031439', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac56', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0312-8453916', NULL),
(687, 1, 1, 7, '25-RAC-57', 'MUHAMMAD SHARIQ', 'ZAHOOR ALI SHAH', '', '0000-00-00', 'HOUSE NO:A-103,MUHALLA NORTH KARACHI,SECTOR 11-E,KARACHI CENTRE.', '42101-7413615-7', '', 'placeholder.png', '0335-2540231', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac57', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0335-2540231', NULL),
(688, 1, 1, 7, '25-RAC-58', 'SHAHZAIB SHAH', 'ZAHOOR ALI SHAH', '', '0000-00-00', 'HOUSE NO:A-103,SECTOR 11-E,NORTH KARACHI.', '42101-7422165-7', '', 'placeholder.png', '0317-2217884', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac58', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0332-2243181', NULL),
(689, 1, 1, 7, '25-RAC-59', 'KALEEM UDDIN ALEEM', 'ALEEM UDDIN', '', '0000-00-00', 'MANZOOR COLONY KARACHI,SECTOR A,STREET NO 11,HOUSE NO 197.', '42301-4319557-9', '', 'placeholder.png', '0310-2696083', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac59', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0345-3522410', NULL),
(690, 1, 1, 7, '25-RAC-60', 'MUHAMMAD MURTAZA', 'MUHAMMAD WASEEM', '', '0000-00-00', 'ORANGI TOWN KARACHI SECTOR 5E,HOUSE NO 370.', '42401-8350736-3', '', 'placeholder.png', '0313-1236059', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac60', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0314-8105834', NULL),
(691, 1, 1, 7, '25-RAC-61', 'SHAHARYAR KHAN', 'REHAN AHMED KHAN', '', '0000-00-00', 'FLAT NO 812/39,JAUHAR SQUARE ,BLOCK 18,GULISTAN-E-JOUHAR,KARACHI.', '42101-2311472-9', '', 'placeholder.png', '0331-3815780', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac61', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '0308-2118379', NULL),
(692, 1, 1, 7, '25-RAC-62', 'RIZWAN ALI', 'YASIN MUHAMMAD', '', '0000-00-00', 'AHMAD RAZA KHAN ROAD  HIJRAT COLONY ,ST -NO:30,HOUSE NO 120.', '15101-9793966-1', '', 'placeholder.png', '0344-3703765', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac62', '', '2026-04-13 08:51:05', '2026-05-03 22:44:01', '03703066499', NULL),
(693, 1, 1, 7, '25-RAC-63', 'Fazal Ul Rehman Safwan', 'Muhammad Hanif', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923192843209', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625rac63', '', '2026-04-13 08:57:52', '2026-05-03 22:44:01', '+923192843209', NULL),
(694, 1, 1, 8, '25-CIT-01', 'MUHAMMAD ALYAN KHAN', 'MUHAMMAD AAQIL KHAN', '', '0000-00-00', 'LIAQUATABAD NO 4 ,KARACHI HOUSE NO: 4/473', '42101-0192216-7', '', 'placeholder.png', '03242357395', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit01', '', '2026-04-13 09:00:16', '2026-05-04 09:30:19', '03009292891', NULL),
(695, 1, 1, 8, '25-CIT-02', 'MUHAMMAD MUZZAMMIL', 'FARRUKH SALEEM', '', '0000-00-00', 'HOUSE NO 75,STREET 09 ,SECTOR 01 .HAROON BAHRIA SCOIETY HUB RIVER ROAD KARACHI', '42401-8706289-3', '', 'placeholder.png', '03332162975', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit02', '', '2026-04-13 09:00:16', '2026-05-04 09:30:19', '03322453727', NULL),
(696, 1, 1, 8, '25-CIT-03', 'HAMZA ZAHID REHMAN', 'ZAHID AKHTER REHMAN', '', '0000-00-00', 'A-220 BLOCK D NORTH NAZIMABAD KARACHI', '42101-5690405-7', '', 'placeholder.png', '03332273088', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit03', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03132741244', NULL),
(697, 1, 1, 8, '25-CIT-04', 'MUHAMMAD ARSALAN', 'MUHAMMAD REHAN', '', '0000-00-00', 'SD-14, BLOCK A,NORTH NAZIMABAD KARACHI.', '42301-7948735-5', '', 'placeholder.png', '03152710196', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit04', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03163399378', NULL),
(698, 1, 1, 8, '25-CIT-05', 'MUHAMMAD ATEEBUDDIN JAMAL', 'MUHAMMAD JAMALRAQIB', '', '0000-00-00', 'H# C-146 JAHAHGHIRABAD NAZIMABAD KARACHI', '42101-8163181-5', '', 'placeholder.png', '03163621687', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit05', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03706824774', NULL),
(699, 1, 1, 8, '25-CIT-06', 'MUHAMMAD HASAN KHAN', 'MUHAMMAD FAHIM', '', '0000-00-00', 'SECTOR ,1 D,GULAMABAD ,PLOT 858,ORANGI TOWN', '42401-5691604-5', '', 'placeholder.png', '03193321831', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit06', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03153669090', NULL),
(700, 1, 1, 8, '25-CIT-07', 'UZAIR', 'SAFDAR HUSSAIN', '', '0000-00-00', 'HOUSE NO-234,SECTOR 50-A LAYARI EXPRESS WAY KARACHI.', '42501-1794416-1', '', 'placeholder.png', '03102904323', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit07', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03422670047', NULL),
(701, 1, 1, 8, '25-CIT-08', 'MUHAMMAD UMER', 'TARIQ', '', '0000-00-00', 'SEC 3D,H.NO 18/2,NAZIMABAD NO 3, NEAR K.E.S.C OFFICE.', '42101-2082715-3', '', 'placeholder.png', '03018685643', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit08', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03223459401', NULL),
(702, 1, 1, 8, '25-CIT-09', 'MUHAMMAD USMAN', 'ABDUL KHALID', '', '0000-00-00', 'R-410/15 DASTAGIR F.B AREA KARACHI.', '42101-4637891-1', '', 'placeholder.png', '03162013781', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit09', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03452837580', NULL),
(703, 1, 1, 8, '25-CIT-10', 'MIRZA AYAAN BAIG', 'IRFAN BAIG', '', '0000-00-00', 'R-476,BLOCK-9,DASTAGIR ,F.B AREA KARACHI.', '42101-8042285-9', '', 'placeholder.png', '0300-2216240', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit10', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03452159988', NULL),
(704, 1, 1, 8, '25-CIT-11', 'MUHAMMAD HASSAN', 'MUHAMMAD SHAKIR', '', '0000-00-00', 'HNO:L-495,SECTOR 5C-3,NORTH KARACHI.', '42101-4791842-1', '', 'placeholder.png', '0317-0181293', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit11', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '0346-2736461', NULL),
(705, 1, 1, 8, '25-CIT-12', 'YAMAAN ALI KHAN', 'ZULFIQAR ALI KHAN', '', '0000-00-00', 'SB-48,AMEER CHAMBER FLAT NO A-16,N.NAZIMABAD BLOCK K.', '42101-3125925-3', '', 'placeholder.png', '0345-2796297', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit12', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '0336-2528825', NULL),
(706, 1, 1, 8, '25-CIT-13', 'MUHAMMAD QAVI', 'ASHFAQ AHMED', '', '0000-00-00', 'HOUSE NO ,F-197,OLD LALUKHET,JAHANGIR ROAD WEST,KARACHI EAST.', '42201-2274097-7', '', 'placeholder.png', '0321-2291537', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit13', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '0313-2708991', NULL),
(707, 1, 1, 8, '25-CIT-14', 'MUHAMMAD LARAIB ALI', 'MUHMMAD ALI', '', '0000-00-00', 'HOUSE NO , 90 K.M.C,STREET 10,SECTOR 11 1/2 RAEES APPARTMENT ORANGI TOWN KARACHI', '42401-9443364-1', '', 'placeholder.png', '03128456232', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit14', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03453039750', NULL),
(708, 1, 1, 8, '25-CIT-15', 'WASIQ', 'NOMAN', '', '0000-00-00', 'SEC-15/A3 R-472,BUFFER ZONE ,KARACHI', '42101-3192709-9', '', 'placeholder.png', '0310-2408204', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit15', '', '2026-04-13 09:00:17', '2026-05-03 22:44:01', '03422461421', NULL),
(709, 1, 1, 8, '25-CIT-16', 'MUHAMMAD BIN WAQAR IQBAL KHAN', 'MUHAMMAD WAQAR IQBAL KHAN', '', '0000-00-00', 'H.NO:130-8,AZIZABAD KARACHI', '42101-4765580-5', '', 'placeholder.png', '03312914051', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit16', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0336-0107123', NULL),
(710, 1, 1, 8, '25-CIT-17', 'MUHAMMAD HUSSAIN', 'RASHID HUSSAIN', '', '0000-00-00', 'HOUSE # C/10 JHANGIRABAD B-ROAD NAZIMABAD.', '42101-3738596-5', '', 'placeholder.png', '0336-3835372', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit17', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0300-2535372', NULL),
(711, 1, 1, 8, '25-CIT-18', 'UMER SHAHZAIB', 'SHAHZAIB SHABBIR', '', '0000-00-00', 'R-1271,F.B AREA,BLOCK 14,KARACHI', '42101-9405389-9', '', 'placeholder.png', '0332-8894007', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit18', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0332-8894007', NULL),
(712, 1, 1, 8, '25-CIT-19', 'ALI AHMED KHAN', 'SOHAIL AHMED KHAN', '', '0000-00-00', 'KANIZ FATIMA SOCIETY,ROW K,C-25,SURJANI TOWN KARACHI.', '42101-2866319-6', '', 'placeholder.png', '0344-2352402', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit19', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0337-8290795', NULL),
(713, 1, 1, 8, '25-CIT-20', 'SYED NAWFAL ALI SHAH', 'SYED AYAZ ALI SHAH', '', '0000-00-00', 'H-NO:A-230,BLOCK T,NORTH NAZIMABAD KARACHI.', '42101-0962360-1', '', 'placeholder.png', '0333-1324454', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit20', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0334-3105541', NULL),
(714, 1, 1, 8, '25-CIT-21', 'MUHAMMAD NEHAL TARIQ', 'MUHAMMAD TARIQ', '', '0000-00-00', 'HOUSE NO 10,STREET NO 2,STREET 2-B,MOHALLA DALA NAGRI,ORANGI TOWN KARACHI.', '42401-7035755-9', '', 'placeholder.png', '0321-2347769', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit21', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0326-0209746', NULL),
(715, 1, 1, 8, '25-CIT-22', 'SYED MUDASSIR ALI', 'SYED SIKANDAR ALI', '', '0000-00-00', '5C 11/14 NAZIMABAD NO:05', '42101-8910480-9', '', 'placeholder.png', '0348-0804726', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit22', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0346-2472838', NULL),
(716, 1, 1, 8, '25-CIT-23', 'MUHAMMAD MUSTAFA', 'NASIR ALI', '', '0000-00-00', 'USMANIA COLONY,HOUSE NO#294', '42000-0365818-9', '', 'placeholder.png', '0343-3199870', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit23', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0313-1155908', NULL),
(717, 1, 1, 8, '25-CIT-24', 'FAIZ KHAN', 'MUHAMMAD SOHAIL AKHTAR', '', '0000-00-00', 'ORANGI TOWN,STREET II A.HOUSE II,G690,AZIZ NAGAN KARACHI.', '42401-6268629-5', '', 'placeholder.png', '0370-2373382', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit24', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0312-0283351', NULL),
(718, 1, 1, 8, '25-CIT-25', 'MIRZA MAAZ BAIG', 'MIRZA AMIR BAIG', '', '0000-00-00', 'SECTOR 5-L,NORTH KARACHI,HOUSE NO:L-897', '42101-8546596-0', '', 'placeholder.png', '0314-8444773', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit25', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0346-2654220', NULL),
(719, 1, 1, 8, '25-CIT-26', 'MUHAMMAD MUSARIB', 'MUHAMMAD ALAUDDIN', '', '0000-00-00', 'HOUSE NO:1872,SECTOR  11 1/2,GHAZIABAD ,ORANGI TOWN KARACHI.', '42401-2063255-5', '', 'placeholder.png', '0313-2929378', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit26', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0341-2715653', NULL),
(720, 1, 1, 8, '25-CIT-27', 'MUHAMMAD ABDULLAH', 'MUHAMMAD ALI', '', '0000-00-00', 'F-74/1,F.C AREA KARACHI', '42101-2163065-5', '', 'placeholder.png', '0300-3435461', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit27', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0345-2779586', NULL),
(721, 1, 1, 8, '25-CIT-28', 'MUHAMMAD WASIF KHAN', 'SHARIF KHAN', '', '0000-00-00', 'HOUSE NO:A-5/98,MOSSA COLONY KARACHI.', '42101-6457043-3', '', 'placeholder.png', '0319-1232765', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit28', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0318-2863680', NULL),
(722, 1, 1, 8, '25-CIT-29', 'ABDUL SAMMAD BALOCH', 'ABDUL QADEER BALOCH', '', '0000-00-00', 'A-320,BLOCK L,NORTH NAZIMABAD KARACHI', '42101-1395003-3', '', 'placeholder.png', '0317-2407018', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit29', '', '2026-04-13 09:00:18', '2026-05-03 22:44:01', '0335-7485712', NULL),
(723, 1, 1, 8, '25-CIT-30', 'BASHIR ALI', 'MALIK SHAHID IQBAL', '', '0000-00-00', 'NUSRAT BHUTTO COLONY,NORTH NAZIMABAD KARACHI,HOUSE NO R-282.', '42101-0523617-1', '', 'placeholder.png', '0347-3640957', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit30', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0343-7808598', NULL),
(724, 1, 1, 8, '25-CIT-31', 'MUHAMMAD ANAS KHAN', 'MUHAMMAD GHAYAZ KHAN', '', '0000-00-00', 'SAKHI HASSAN,SHADMAN TOWN,KDA FLATS,PHASE-2,SHADMAN NO 1,FLAT NO G-5.', '42101-1854424-7', '', 'placeholder.png', '0319-2420567', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit31', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0370-3237452', NULL),
(725, 1, 1, 8, '25-CIT-32', 'ALI RAZA', 'MUHAMMAD NASIR IQBAL', '', '0000-00-00', 'H .NO -245 ,AL-GHAZI VILLAS ,SURJANI TOWN .', '42201-2066809-1', '', 'placeholder.png', '03242413574', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit32', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '03452993245', NULL),
(726, 1, 1, 8, '25-CIT-33', 'MUHAMMAD RIZWAN KHAN', 'MUHAMMAD ARSHAD KHAN', '', '0000-00-00', 'PLOT # J 690,SECTOR 11 1/2,WARSI COLONY.', '42501-6430903-5', '', 'placeholder.png', '0348-2378629', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit33', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0343-2865368', NULL),
(727, 1, 1, 8, '25-CIT-34', 'HUZAIFA AHMED ZIA', 'AYAZ AHMED', '', '0000-00-00', 'H NO,R-7,NORTH TOWN RESIDENCY.', '42604-0469221-3', '', 'placeholder.png', '0318-7391910', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit34', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0316-1060764', NULL),
(728, 1, 1, 8, '25-CIT-35', 'ALI HAIDER', 'MUHAMMAD ZAFARYAB', '', '0000-00-00', 'R-449 SECTOR 2D LINES AREA KARACHI', '42201-2327278-7', '', 'placeholder.png', '03402337344', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit35', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '03462756092', NULL),
(729, 1, 1, 8, '25-CIT-36', 'SYED MUHAMMAD USMAN BUKHARI', 'IRFAN ALI', '', '0000-00-00', 'HOUSE NO:R-551,SECTOR 8,BARADARI ,NORTH KARACHI.', '42101-1875221-0', '', 'placeholder.png', '0310-2893411', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit36', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0315-2166447', NULL),
(730, 1, 1, 8, '25-CIT-37', 'MUHAMMAD ZAKEER MAQSOOD', 'MAQSOOD UL HASSAN SIDDIQI', '', '0000-00-00', 'NAGAN CHOWRANGI,SUPREME AVENUE ,PH#1,FLAT # F-101,SEC-15/B,NORTH KARACHI.', '42401-4565746-9', '', 'placeholder.png', '0316-0106941', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit37', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0314-2564414', NULL),
(731, 1, 1, 8, '25-CIT-38', 'KAREEM UDDIN SIDDIQUI', 'WASEEM UDDIN SIDDIQUI', '', '0000-00-00', 'A PERABAD FIRDOUS COLONY,HOUSE NO:2251.', '42101-1420446-7', '', 'placeholder.png', '0315-2671077', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit38', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0300-2188084', NULL),
(732, 1, 1, 8, '25-CIT-39', 'ALI SIFAT', 'AHMED UDDIN', '', '0000-00-00', 'JIWNAI HEIGHT SPARCO ROAD,SUPER HIGHWAY KARACHI PAKISTAN.', '71502-1144877-7', '', 'placeholder.png', '0347-5925129', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit39', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0355-5961234', NULL),
(733, 1, 1, 8, '25-CIT-40', 'AZAM UDDIN', 'ISLAM UDDIN', '', '0000-00-00', 'B-103,ALI HEIGHT,SCHEME 33,SUPER HIGHWAY,NEAR ALI JIWANI.', '71502-5862047-9', '', 'placeholder.png', '0355-5289537', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit40', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0347-8357559', NULL),
(734, 1, 1, 8, '25-CIT-41', 'MUHAMMAD ALI', 'AMIR HAMEED', '', '0000-00-00', 'H NO:86/25,LIAQUATABAD KARACHI B1 AREA.', '42101-8425756-3', '', 'placeholder.png', '0328-3390112', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit41', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0310-2921678', NULL),
(735, 1, 1, 8, '25-CIT-42', 'MUHAMMAD HASEEB SHAH', 'MUHAMMAD SHAH ALAM', '', '0000-00-00', '3G 11/6 NAZIMABAD NO 3', '42101-9474592-3', '', 'placeholder.png', '03332924482', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit42', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '03102688706', NULL),
(736, 1, 1, 8, '25-CIT-43', 'MUHAMMAD ASAAD', 'MUHAMMAD RASHID', '', '0000-00-00', 'NORTH NAZIMABAD,BLOCK B,HOUSE NO:D-2.AHMEDABAD COLONY.', '42101-3835906-9', '', 'placeholder.png', '0333-1267569', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit43', '', '2026-04-13 09:00:19', '2026-05-03 22:44:01', '0334-2275655', NULL),
(737, 1, 1, 8, '25-CIT-44', 'SYED WAJIH HAIDER', 'ATAHR ALI', '', '0000-00-00', 'HOUSE NO:R-94 4A,SURJANI TOWN,KARACHI.', '42401-1370249-3', '', 'placeholder.png', '0336-1857928', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit44', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0318-8108528', NULL),
(738, 1, 1, 8, '25-CIT-45', 'MUHAMMAD MOAZZAM SULTANI', 'MUHAMMAD RASHID SULTANI', '', '0000-00-00', 'PLOT NO 40,SECTOR 5,ORANGI TOWN,KARACHI.', '42401-0002222-7', '', 'placeholder.png', '0311-1049414', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit45', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0331-624387', NULL),
(739, 1, 1, 8, '25-CIT-46', 'MUHAMMAD AYAN', 'MUHAMMAD IQBAL', '', '0000-00-00', 'HOUSE NO 5E 23/5,NAZIMABAD BARA MAIDAN.', '42101-5441385-5', '', 'placeholder.png', '0314-1312880', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit46', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0313-0230629', NULL),
(740, 1, 1, 8, '25-CIT-47', 'MUHAMMAD TALHA', 'INAYAT ULLAH', '', '0000-00-00', 'NEW RASHEEDABAD,MAKAN NO 2177,STREET NO 5,SECTOR 4/A,KHAWAJA AJMER NAGRI,NORTH KARACHI.', '42101-6111477-9', '', 'placeholder.png', '0348-0645491', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit47', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0308-2466443', NULL),
(741, 1, 1, 8, '25-CIT-48', 'SYED UMER PASHA', 'SYED SHAHBAZ PASHA', '', '0000-00-00', 'FLAT NO:A-104,SECTOR 11-A,GALMOUR VIEW,NORTH KARACHI.', '42401-7085121-1', '', 'placeholder.png', '0344-3424089', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit48', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0333-3015307', NULL),
(742, 1, 1, 8, '25-CIT-49', 'ABDUL HADI', 'IMRAN AHMED', '', '0000-00-00', 'BUFFER ZONE 15-B.', '42401-2168816-3', '', 'placeholder.png', '0318-3954259', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit49', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0312-2931533', NULL),
(743, 1, 1, 8, '25-CIT-50', 'MUHAMMAD RASHID', 'SHOUKAT ALI', '', '0000-00-00', 'BLOCK T#B-135,NUSRAT BHUTTO COLONY,NORTH NAZIMABAD,KARACHI.', '42101-3352214-7', '', 'placeholder.png', '0310-2318429', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit50', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0334-3698149', NULL),
(744, 1, 1, 8, '25-CIT-51', 'ZAIN ALI', 'ABDUL GHAFFAR', '', '0000-00-00', '', '', '', 'placeholder.png', '03113428675', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit51', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '03113428675', NULL),
(745, 1, 1, 8, '25-CIT-52', 'SHAHMEER AHMED', 'MUHAMMAD SAFDAR', '', '0000-00-00', 'MANGHOPIR SULTANABAD SECTOR#!,HNO-B-6.', '42401-1489662-3', '', 'placeholder.png', '0317-8911176', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit52', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0333-3374511', NULL),
(746, 1, 1, 8, '25-CIT-53', 'MUHAMMAD YARIQ KHAN', 'MUHAMMAD FAROOQ KHAN', '', '0000-00-00', 'HOUSE NO 10/65,LIAQUATABAD KARACHI,DISTRICT CENTERAL.', '42301-1442500-5', '', 'placeholder.png', '0319-6889799', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit53', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0314-2315885', NULL),
(747, 1, 1, 8, '25-CIT-54', 'MUHAMMAD RAYAN', 'GHULAM MUHAMMAD', '', '0000-00-00', 'FLAT#20,KHUMBATI BUILDING,SOLIDER BAZZAR#3,KARACHI.', '71601-0618876-7', '', 'placeholder.png', '0310-1131595', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit54', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0310-1131595', NULL),
(748, 1, 1, 8, '25-CIT-55', 'MUHAMMAD ANAS KHAN', 'MUHAMMAD NASEEM KHAN', '', '0000-00-00', 'HOUSE NO 6380,SECTOR 2,NORTH KARACHI.', '42101-8482135-5', '', 'placeholder.png', '0316-2496898', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit55', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0340-8389924', NULL),
(749, 1, 1, 8, '25-CIT-56', 'HAMMAD KAMAL', 'QAISER KAMAL', '', '0000-00-00', 'C-55,BLOCK A,NORTH NAZIMABAD KARACHI.', '42101-5225493-3', '', 'placeholder.png', '0316-8669367', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625cit56', '', '2026-04-13 09:00:20', '2026-05-03 22:44:01', '0301-2527127', NULL),
(751, 1, 1, 2, '25-SWT-01', 'MUHAMMAD OWAIS SHOAIB', 'MUHAMMAD ALI SHOAIB', '', '0000-00-00', 'H-NO#80 BILAL SCOIETY SEC 11 1/2 ORANGI TOWN', '42201-8033085-5', '', 'placeholder.png', '0347-2465487', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt01', '', '2026-04-13 10:09:00', '2026-05-03 22:44:01', '03331220831', NULL),
(752, 1, 1, 2, '25-SWT-02', 'MUHAMMAD WA1EL', 'MUHAMMAD KHALID', '', '0000-00-00', 'HOUSE NO F2/22 JALALABAD NAZIMABAD KARACHI WASTI', '42101-0175911-7', '', 'placeholder.png', '03190336988', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt02', '', '2026-04-13 10:09:00', '2026-05-03 22:44:01', '03002381259', NULL),
(753, 1, 1, 2, '25-SWT-03', 'MUHAMMAD ARHAM', 'SADIQ JAMJEEL', '', '0000-00-00', 'NAZIMABAD NO 1HOUSE NO 204', '42101-2534964-9', '', 'placeholder.png', '0319-5969033', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt03', '', '2026-04-13 10:09:00', '2026-05-03 22:44:01', '0327-3871793', NULL),
(754, 1, 1, 2, '25-SWT-04', 'ABDUL REHMAN SAQLAIN', 'KASHIF SAQLAIN', '', '0000-00-00', 'R-559 BLOCK 14, FEDERAL B AREA KARACHI', '42101-8183699-1', '', 'placeholder.png', '03191231352', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt04', '', '2026-04-13 10:09:00', '2026-05-03 22:44:01', '03113277990', NULL),
(755, 1, 1, 2, '25-SWT-05', 'BAZIL ALI', 'MOHSIN ALI', '', '0000-00-00', 'C-3716 NORTH NAZIMABAD KARACHI', '42101-0688892-3', '', 'placeholder.png', '03002316996', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt05', '', '2026-04-13 10:09:00', '2026-05-03 22:44:01', '03002316996', NULL),
(756, 1, 1, 2, '25-SWT-06', 'MUHAMMAD FRAZ KHAN', 'MUHAMMAD WASEEM', '', '0000-00-00', 'B-358,ASHRAF NAGAR,PAPOSH NAGAR,NAZIMABAD KARACHI', '42101-6296390-9', '', 'placeholder.png', '03462960192', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt06', '', '2026-04-13 10:09:00', '2026-05-03 22:44:01', '03112948623', NULL),
(757, 1, 1, 2, '25-SWT-07', 'MUHAMMAD SUFIAN ZAFAR', 'MUHAMMAD ZAFAR AHMED KHAN', '', '0000-00-00', 'HOUSE NO:748 IQBAL BALOCH COLONY SECTOR 11 1/2 ,ORNAGI TOWN', '42101-0570023-1', '', 'placeholder.png', '03102563866', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt07', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03332091880', NULL),
(758, 1, 1, 2, '25-SWT-08', 'SAEED AHMED', 'AHMED HUSSAIN', '', '0000-00-00', 'HOUSE NO 123,SECTOR 11 1/2 .L-BLOCK,ORANGI TOWN', '42101-6199611-7', '', 'placeholder.png', '03425361622', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt08', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03428277063', NULL),
(759, 1, 1, 2, '25-SWT-09', 'MUHAMMAD HASEEB ULLAH', 'MUHAMMAD GHUFRAN ULLAH SIDDIQUI', '', '0000-00-00', 'H#254,STREET 4,SECTOR 11 1/2 YAQOOBABAD, ORANGI TOWN', '42101-5265340-9', '', 'placeholder.png', '03104511605', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt09', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03425775539', NULL),
(760, 1, 1, 2, '25-SWT-10', 'SYED HAIDER ABBAS NAQVI', 'SYED MUSHAHID HUSSAIN NAQVI', '', '0000-00-00', 'IIII C,12/14 NAZIMABAD KARACH, NEAR ABBASI SHAHEED HOSPITAL', '42201-8182791-9', '', 'placeholder.png', '0315-8553588', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt10', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03140213293', NULL),
(761, 1, 1, 2, '25-SWT-11', 'SULEMAN AHMED', 'MUHAMMAD SHAFIQ', '', '0000-00-00', 'H 1/A HASSAN MUJTABA TOWN MALIR HALT KARACHI', '42201-3946880-9', '', 'placeholder.png', '03002680059', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt11', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03283567019', NULL),
(762, 1, 1, 2, '25-SWT-12', 'HAMZA AHMED KHAN', 'PERVAIZ ALAM KHAN', '', '0000-00-00', 'FLAT NO AA-107,MARIA APPARTMENT ,BLOCK-02 ,SEC 14-B ,NORTH KARACHI.', '42101-3107251-7', '', 'placeholder.png', '03370304922', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt12', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03369396515', NULL),
(763, 1, 1, 2, '25-SWT-13', 'MUHAMMAD UZAIR', 'MUHAMMAD IBRAHEEM', '', '0000-00-00', 'NORTH KARACHI 11-C 1, FAIZA AVENUE BLOCK A-1 ,402', '42101-7985803-1', '', 'placeholder.png', '03012631430', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt13', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03343784348', NULL),
(764, 1, 1, 2, '25-SWT-14', 'MUHAMMAD SALMAN', 'ASHIQ HUSSAIN', '', '0000-00-00', 'NOOR MUHAMMAD BURFAT GOTH', '31301-5892783-3', '', 'placeholder.png', '03152416844', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt14', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03002093524', NULL),
(765, 1, 1, 2, '25-SWT-15', 'MUHAMMAD AYAN KHAN', 'MUHAMMAD ZAHID KHAN', '', '0000-00-00', 'HOUSE NO :L-279 ,SECTOR  5C-1 ,NORTH KARACHI.', '42101-0558375-1', '', 'placeholder.png', '03161006110', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt15', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03002159524', NULL),
(766, 1, 1, 2, '25-SWT-16', 'SYED MUHAMMAD ABDUL WASIQ AQEEL', 'SYED ADIL AQEEL', '', '0000-00-00', 'HOUSE # M30 SECTOR 11 1/2 MUJHAID COLONY ORANGI TOWN', '42000-4496694-9', '', 'placeholder.png', '03442713094', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt16', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03138158836', NULL),
(767, 1, 1, 2, '25-SWT-17', 'ABDUL HADI SIDDIQUI', 'ABDUL SAMI', '', '0000-00-00', 'H.NO-R-25 ,SECTOR -5B/1,NORTH KARACHI.', '42101-9874480-9', '', 'placeholder.png', '0331-9928777', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt17', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03343466524', NULL),
(768, 1, 1, 2, '25-SWT-18', 'MUHAMMAD RAZA', 'SYED MUMTAZ HASNAIN JAFRI', '', '0000-00-00', 'B.2 FALAK PARK VIEW 909 INQUIRY OFFICE NAZ#2', '42101-2099139-1', '', 'placeholder.png', '03002277248', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt18', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03178904428', NULL),
(769, 1, 1, 2, '25-SWT-19', 'MUHAMMAD MUZAMMIL', 'MUHAMMAD MURTAZA', '', '0000-00-00', 'ORANGI TOWN SEC 11 1/2 KARACHI', '42401-2118423-7', '', 'placeholder.png', '03308696874', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt19', '', '2026-04-13 10:09:01', '2026-05-03 22:44:01', '03308696874', NULL),
(770, 1, 1, 2, '25-SWT-21', 'MOAZ BIN YOUSUF', 'YOUSUF ALI', '', '0000-00-00', 'R-452 11 C-1 ADNAN TOWN NORTH KARACHI.', '42101-0477984-3', '', 'placeholder.png', '03702677132', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt21', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03002199634', NULL),
(771, 1, 1, 2, '25-SWT-22', 'JUNAID HUSSAIN', 'JAVED HUSSAIN', '', '0000-00-00', 'ORANGI TOWN 15 NO,SECTOR  15A.', '42401-9580301-1', '', 'placeholder.png', '03700128993', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt22', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03196168863', NULL),
(772, 1, 1, 2, '25-SWT-23', 'UBAID ULLAH', 'MUHAMMAD NADEEM', '', '0000-00-00', 'SURJANI TOWN SECTOR 4B ,KARACHI L-1444', '42401-3776968-9', '', 'placeholder.png', '03123683807', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt23', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03138145694', NULL),
(773, 1, 1, 2, '25-SWT-24', 'ZARAN ALI', 'ZAHID ALI', '', '0000-00-00', 'AZIZ NAGAR ,NISHAN -E- HAIDER  CHOWK D.T HOUSE G-9,SECTOR 11 1/2 .', '42701-0369395-3', '', 'placeholder.png', '03123068886', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt24', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '0333-6195238', NULL),
(774, 1, 1, 2, '25-SWT-25', 'HAFIZ MUHAMAD MINHAAJ SAJID', 'ABDUL SAJID', '', '0000-00-00', 'SURJANI SECTOR 4-B KARACHI L-697', '42101-5337325-7', '', 'placeholder.png', '03103191953', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt25', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03162439395', NULL),
(775, 1, 1, 2, '25-SWT-26', 'SAIFULLAH KHAN', 'MUHAMMAD ALI SHAHZAD', '', '0000-00-00', 'B-36137 NAFEESABAD MAIN ROAD TEEN HATTI', '42201-9793760-7', '', 'placeholder.png', '03151255066', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt26', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03002925763', NULL),
(776, 1, 1, 2, '25-SWT-27', 'MUHAMMAD AHMED SIDDIQUI', 'MUHAMMAD TANVEER SIDDIQUI', '', '0000-00-00', '5C B122 NAZIMABAD NO 5 KARACHI', '42101-6015000-9', '', 'placeholder.png', '03412417301', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt27', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03313050888', NULL),
(777, 1, 1, 2, '25-SWT-28', 'SYED SHAHMEER HASAN BUKHARI', 'FAZAL UR RAHMAN', '', '0000-00-00', 'HOUSE -L-274 SECTOR 5 C-3 NORTH KARACHI', '42101-9138710-9', '', 'placeholder.png', '03112020402', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt28', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03462229262', NULL),
(778, 1, 1, 2, '25-SWT-29', 'MUHAMMAD HASSAN', 'SOHAIL AHMED', '', '0000-00-00', 'SECTOR 11-L NORTH KARACHI HOUSE NO: R-330', '42101-1949949-5', '', 'placeholder.png', '03168962732', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt29', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03122858084', NULL),
(779, 1, 1, 2, '25-SWT-30', 'ABDUL HADI KHAN', 'MANSOOR KHAN', '', '0000-00-00', 'JAMSHED ROAD NO 2 HOUSE NO A/286', '42201-9637441-5', '', 'placeholder.png', '03112298086', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt30', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03112298086', NULL),
(780, 1, 1, 2, '25-SWT-31', 'SAAD SULEMAN', 'SALMAN NAJEEB', '', '0000-00-00', 'FAIZAN ARCADE,9/22,PLOT NO:3D,NAZIMABAD NO:03,KARACHI.', '42101-7392779-7', '', 'placeholder.png', '0330-8634178', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt31', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '0315-2983536', NULL),
(781, 1, 1, 2, '25-SWT-32', 'MUHAMMAD MUBASHIR JAMAL', 'MUHAMMAD KAUSAR JALAL', '', '0000-00-00', 'PLOT NO-1319,SHEET NO -3,BLOCK B ,GALI-6 ORANGI TOWN KARACHI', '42401-3284645-3', '', 'placeholder.png', '03152108296', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt32', '', '2026-04-13 10:09:02', '2026-05-03 22:44:01', '03240897995', NULL),
(782, 1, 1, 2, '25-SWT-33', 'MUHAMMAD FARHAJ AQEEL', 'MUHAMMAD AQEELAHMED', '', '0000-00-00', 'HOUSE-379,STREET-06,SEC 14/I,SIR SYED COLONY,ORANGI TOWN,KARACHI.', '42401-2170999-5', '', 'placeholder.png', '0316-2596979', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt33', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03323780542', NULL),
(783, 1, 1, 2, '25-SWT-34', 'AREEB UR REHMAN', 'NAEEM UR REHMAN', '', '0000-00-00', '4TH FLOOR,ZUBAIDA JAMIL MANZIL,BOHRAPIR,KARACHI.', '42301-0421451-7', '', 'placeholder.png', '0313-8472405', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt34', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '0311-8242580', NULL),
(784, 1, 1, 2, '25-SWT-35', 'MUHAMMAD ZAKARYA WASIM', 'MUHAMMAD WASIM', '', '0000-00-00', 'HOUSE# 1040 -KMC, STREET # 18 ,ORANGI TOWN ,KARACHI', '42401-5811613-7', '', 'placeholder.png', '03474797176', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt35', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03196392293', NULL),
(785, 1, 1, 2, '25-SWT-36', 'MUHAMMAD NEHYAN ALI ANSARI', 'MUHAMMAD LAIQ ALI', '', '0000-00-00', 'SEC-16,GULSHAN-E-BAHAR ORANGI TOWN KARACHI, H-NO# K-1306', '42101-4472838-7', '', 'placeholder.png', '0316-1050646', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt36', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03361256465', NULL),
(786, 1, 1, 2, '25-SWT-37', 'MUHAMMAD RAHIM ALVI', 'SALAH UDDIN ALVI', '', '0000-00-00', 'HOUSE# 1660 ,A/AREA MUHAMMADABAD ,GULBAHAR ,NAZIMABAD#2', '42101-8476074-3', '', 'placeholder.png', '03482205313', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt37', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03220274883', NULL),
(787, 1, 1, 2, '25-SWT-38', 'UMAR TARIQ', 'TARIQ ALI', '', '0000-00-00', 'CITIZEN APPARTMENT ,NAGAN CHOWRANGI SEC 11-H', '42201-9523453-9', '', 'placeholder.png', '03152883605', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt38', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03323022989', NULL),
(788, 1, 1, 2, '25-SWT-39', 'MUHAMMAD HUZAIFA ALVI', 'MUHAMMAD ARSHAD', '', '0000-00-00', 'PLOT NO 1869,AREA MOHAMMADABAD NEW GOLIMAR NO,GULBAHAR ,KARACHI', '42201-8971308-9', '', 'placeholder.png', '03190025103', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt39', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03442134103', NULL),
(789, 1, 1, 2, '25-SWT-40', 'SYED IMAM ALI RAZA SHAH', 'SYED NAIMAT SHAH', '', '0000-00-00', 'HOUSE NO 794 ,PEER BUKHARI WELFARE', '42201-1453191-7', '', 'placeholder.png', '03292277317', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt40', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03122628786', NULL),
(790, 1, 1, 2, '25-SWT-41', 'MUHAMMAD ANAS', 'MUHAMMAD FAISAL', '', '0000-00-00', 'HOUSE # 282,KMC -948,STREET # 4.SEC 11/A,MUHAMMAD NAGAR ,ORANGI TOWN KARACHI.', '42401-6213519-1', '', 'placeholder.png', '03160592246', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt41', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03191329104', NULL),
(791, 1, 1, 2, '25-SWT-42', 'MUHAMMAD HARIB', 'MUHAMMAD AFREEN', '', '0000-00-00', '16/28 C,AREA LIAQUATABAD KARACHI.', '42101-1664245-5', '', 'placeholder.png', '03122362351', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt42', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03430286976', NULL),
(792, 1, 1, 2, '25-SWT-43', 'MUHAMMAD SALMAN SAEED', 'WASEEM SAEED', '', '0000-00-00', 'FLAT NO-304,3RD FLOOR.BLOCK 8/C,MICASA APARTMENT,SIR SHAH SULEMAN ROAD,GULSHAN-E-IQBAL,BLOCK-12,KARACHI.', '42101-1177830-1', '', 'placeholder.png', '03092978732', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt43', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03042113769', NULL),
(793, 1, 1, 2, '25-SWT-44', 'MUHAMMAD UMER KHAN', 'SHAHID KHAN', '', '0000-00-00', 'PAPOSH NAGAR,H.NO:5E/59', '42101-3705109-9', '', 'placeholder.png', '03364279324', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt44', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03408298640', NULL),
(794, 1, 1, 2, '25-SWT-45', 'MUHAMMAD UMAR HASHMI', 'QUDRAT ULLAH', '', '0000-00-00', 'SHARAH-E-TOHEEDIA,MUSTAFABAD NORTH NAZIMABAD HOUSE NO.174-A,KARACHI CENTRAL', '42101-7726145-7', '', 'placeholder.png', '03332347957', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt45', '', '2026-04-13 10:09:03', '2026-05-03 22:44:01', '03197401649', NULL),
(795, 1, 1, 2, '25-SWT-46', 'SYED AREEB HUSAIN ZAIDI', 'SYED ZOHAIB HUSAIN ZAIDI', '', '0000-00-00', 'AHSANABAD GULZAR-E-HIJRI SCHEME 33.', '42401-6385648-3', '', 'placeholder.png', '03312674463', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt46', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '03376208230', NULL),
(796, 1, 1, 2, '25-SWT-47', 'HAROON KHAN', 'ANAM ULLAH KHAN', '', '0000-00-00', 'A-94 ,SUBHANI MUHALLAH PATHAN COLONY  SITE TOWN KARACHI.', '42401-4090945-3', '', 'placeholder.png', '0347-6652013', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt47', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0347-6588322', NULL),
(797, 1, 1, 2, '25-SWT-48', 'SABHEE UDDIN SHAIKH', 'AZIZ UDDIN SHAIKH', '', '0000-00-00', 'R-517.B-1,SHARIFABAD,F.B AREA KARACHI', '42101-6393232-5', '', 'placeholder.png', '03302433492', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt48', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '03333862834', NULL),
(798, 1, 1, 2, '25-SWT-49', 'MUHAMMAD ABDUL HADI', 'ABDUL HAFEEZ AWAN', '', '0000-00-00', 'PLOT 4/32 ,NEAR NOOR MASJID NAZIMABAD.', '42301-7782799-3', '', 'placeholder.png', '03358111972', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt49', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '03358111972', NULL);
INSERT INTO `students` (`id`, `institution_id`, `session_id`, `technology_id`, `roll_no`, `name`, `father_name`, `gender`, `dob`, `address`, `cnic`, `email`, `student_image`, `phone`, `class_name`, `department_id`, `section`, `enrollment_date`, `status`, `suspension_reason`, `username`, `plain_password`, `created_at`, `updated_at`, `parent_phone`, `fee_plan_id`) VALUES
(799, 1, 1, 2, '25-SWT-50', 'EHTISHAM RAZA', 'MUHAMMAD SHAH', '', '0000-00-00', 'HOUSE # 54,CHUSTI NAGAR,GULISTAN-E-JOHAR,BLOCK 10.', '71602-0354118-9', '', 'placeholder.png', '03707505458', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt50', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '03707505458', NULL),
(800, 1, 1, 2, '25-SWT-51', 'GHULAM RAZA', 'GHULAM SHABBAIR', '', '0000-00-00', 'HOUSE # NO A-80,ABDUL RAHIM GOTH,NEW KARACHI.', '42101-0905777-3', '', 'placeholder.png', '0329-3708683', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt51', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0301-2585356', NULL),
(801, 1, 1, 2, '25-SWT-52', 'MUHAMMAD ARMAN', 'ABDUL JBBAR QURESHI', '', '0000-00-00', 'L1842-11E,SEC MUSLIM TOWN,NORTH KARACHI.', '42101-3930123-8', '', 'placeholder.png', '0313-2940263', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt52', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0300-8980104', NULL),
(802, 1, 1, 2, '25-SWT-53', 'ABDUL HADI', 'AJAZ AHMED QURESHI', '', '0000-00-00', 'NORTH KARACHI,SECTOR 3,HOUSE NO L-72.', '42101-3536375-5', '', 'placeholder.png', '03303160258', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt53', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '03303160258', NULL),
(803, 1, 1, 2, '25-SWT-54', 'MUHAMMAD AZAN SIDDIQUI', 'NOOR ISLAM', '', '0000-00-00', 'HOUSE # 1639,SECTOR 15-D ,THORANI GOTH,KARACHI.', '42401-8727753-5', '', 'placeholder.png', '03120028952', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt54', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0315-2579890', NULL),
(804, 1, 1, 2, '25-SWT-55', 'MUHAMMAD NOMAN KHAN', 'MUHAMMAD JAHANGEER IQBAL', '', '0000-00-00', 'H NO: 933/1 ,FAROQABAD GULBHAR NO 1.', '41303-9661285-7', '', 'placeholder.png', '03458205897', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt55', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0333-2402771', NULL),
(805, 1, 1, 2, '25-SWT-56', 'MOHAMMAD RAYYAN', 'MOHAMMAD NAVEED', '', '0000-00-00', 'SEC:5D,FLAT NO 9/1,ZAINAB PLACE NAZIMABAD NO:5 PAPOSH NAGAR KARACHI.', '42101-8594936-9', '', 'placeholder.png', '0370-2485090', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt56', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0313-1026233', NULL),
(806, 1, 1, 2, '25-SWT-57', 'LABIB BIN LAEEQ', 'MUHAMMAD LAEEQ UDDIN QURESHI', '', '0000-00-00', '', '', '', 'placeholder.png', '03311385335', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt57', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '03311385335', NULL),
(807, 1, 1, 2, '25-SWT-58', 'ALI AKBAR', 'GHULAM ASGHAR', '', '0000-00-00', 'FLAT#11-82,SECTOR 5-D,NORTH KARACHI', '42101-5933214-3', '', 'placeholder.png', '03102241968', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt58', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0312-2791751', NULL),
(808, 1, 1, 2, '25-SWT-59', 'MUJTABA SIDDIQUI', 'LAEEQ SIDDIQUI', '', '0000-00-00', '10/L 1428,(ORANGI TOWN) NEAR RABI COLONY', '42401-3516720-3', '', 'placeholder.png', '0314-1144806', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt59', '', '2026-04-13 10:09:04', '2026-05-03 22:44:01', '0321-2090440', NULL),
(809, 1, 1, 2, '25-SWT-60', 'SHAYAN AHMED YAZDANI', 'SHAKEEL AHMED YAZDANI', '', '0000-00-00', '6/63 A LIAQUATABAD KARACHI.', '42101-9621471-5', '', 'placeholder.png', '0311-8304357', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt60', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0300-9212884', NULL),
(810, 1, 1, 2, '25-SWT-61', 'HAROON', 'LAAL MUHAMMAD', '', '0000-00-00', 'NAYA NAZIMABAD BLOCK A,R-179.', '', '', 'placeholder.png', '0344-2913017', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt61', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0327-2004668', NULL),
(811, 1, 1, 2, '25-SWT-62', 'SYED ALIYAN ALI', 'SYED IMRAN ALI', '', '0000-00-00', 'FLAT NO-D-82,HOOR MARKET NAZIMABAD NO-2', '42101-6213060-7', '', 'placeholder.png', '0300-2271183', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt62', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0315-2441812', NULL),
(812, 1, 1, 2, '25-SWT-63', 'MUHAMMAD AYAN NASIR', 'MUHAMMAD NASIR', '', '0000-00-00', 'MADINA TERRACE,BLOCK A,6TH FLAT 606.', '42201-2696169-9', '', 'placeholder.png', '0313-2074780', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt63', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0342-2263752', NULL),
(813, 1, 1, 2, '25-SWT-64', 'MUHAMMAD AYYAN SIDDIQUI', 'ARSHAD ZAMAN', '', '0000-00-00', 'HOUSE NO 138,SEC 11 1/2,BLOCK N,CHISTII NAGAR ORANGI TOWN.', '42101-6791461-1', '', 'placeholder.png', '0316-3774268', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt64', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0316-2668319', NULL),
(814, 1, 1, 2, '25-SWT-65', 'SAYYAD WAQAR HAIDER', 'SAYYAD HAIDER ALI', '', '0000-00-00', 'LIAQUATABAD KARACHI.HNO-17,BLOCK-9.', '42201-9057915-3', '', 'placeholder.png', '0319-8243143', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt65', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0349-2076338', NULL),
(815, 1, 1, 2, '25-SWT-66', 'ABDUL RAFAY NADEEM', 'TARIQ NADEEM', '', '0000-00-00', 'HNO:A/76 ASIF COLONY MANGHOPIR ROAD KARACHI.', '42401-2134624-7', '', 'placeholder.png', '0310-2435695', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt66', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0310-2435695', NULL),
(816, 1, 1, 2, '25-SWT-67', 'HUMAM AHMED', 'KASHIF', '', '0000-00-00', 'A/67, ASIF COLONY MANGHOPIR ROAD,BISMILLAH HOTEL,KARACHI WEST.', '42401-0991732-9', '', 'placeholder.png', '0334-7365320', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt67', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0331-8393371', NULL),
(817, 1, 1, 2, '25-SWT-68', 'MUHAMMAD SAAD', 'MUHAMMAD YOUSUF', '', '0000-00-00', 'B/198 JAHANGIRABAD,NAZIMABAD KARACHI', '42101-2389120-7', '', 'placeholder.png', '0322-2362993', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt68', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0315-2075540', NULL),
(818, 1, 1, 2, '25-SWT-69', 'ABDULLAH', 'ABDUL NASIR', '', '0000-00-00', '27-AL-REHMAN,GARDEN FLAT NO:403-E,SHOE MARKET.', '42301-1770051-1', '', 'placeholder.png', '0316-7945827', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt69', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0311-2774249', NULL),
(819, 1, 1, 2, '25-SWT-70', 'ABDUL MOEEZ SAMAD', 'ABDUL SAMAD', '', '0000-00-00', 'HOUSE NO:672 A5 SHEET:2,STREET:04,SECTOR 1/2-11,MANSOOR  NAGAN ORANGI TOWN KARACHI.', '42401-7504968-7', '', 'placeholder.png', '0370-3211040', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt70', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0313-1072359', NULL),
(820, 1, 1, 2, '25-SWT-71', 'HUZAIF ALI', 'ASIF RAZA ALI', '', '0000-00-00', 'HOUSE NO:34,SECTOR L-1,SURJANI TOWN KARACHI.', '42101-0405350-5', '', 'placeholder.png', '0314-7174852', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swt71', '', '2026-04-13 10:09:05', '2026-05-03 22:44:01', '0315-0004457', NULL),
(821, 1, 1, 2, '25-SWT-72', 'MUHAMMAD HUZAIFA BHATTI', 'MUHAMMAD NADEEM BHATTI', '', '0000-00-00', 'HOUSE NO:H 34/2A,PATEL PARA DARBAN BAZAR,KARACHI NO:5.', '42201-9687399-1', '', 'placeholder.png', '0312-2609275', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt72', '', '2026-04-13 10:09:05', '2026-04-16 06:35:52', '0333-3534827', NULL),
(822, 1, 1, 2, '25-SWT-73', 'SYED ABIS ALI NAQVI', 'SYED SALEEM RAZA NAQVI', '', '0000-00-00', 'SCHEME 33,HOUSE NO A-101,SEC D,SAADAT-E-AMROHA SOCIETY.', '42101-9621359-5', '', 'placeholder.png', '0317-2012978', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt73', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0332-9183832', NULL),
(823, 1, 1, 2, '25-SWT-74', 'AQEEL REHMAN', 'FAZAL REHMAN', '', '0000-00-00', 'OLD QUEEN ROAD NIR,COLONY HOUSE NO D88 KARACHI', '42301-7257812-7', '', 'placeholder.png', '0333-3364873', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt74', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0307-5550064', NULL),
(824, 1, 1, 2, '25-SWT-75', 'SYED AZAM BUKHARI', 'SYED MEHMUD PASHA', '', '0000-00-00', 'L-84,ANAR KALI BANLOWS SECTOR 6D/1,SURJANI TOWN KARACHI', '42401-9184606-9', '', 'placeholder.png', '0315-1046920', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt75', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0333-2110945', NULL),
(825, 1, 1, 2, '25-SWT-76', 'MUHAMMAD UZAIR ARIF', 'ARIF ALI', '', '0000-00-00', 'HOUSE NO:439 BLOCK 06,LIAQUATABAD KARACHI.', '42101-8526396-3', '', 'placeholder.png', '0341-0272244', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt76', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0312-1159321', NULL),
(826, 1, 1, 2, '25-SWT-77', 'MUHAMMAD HASSAN RAZA ATTARI', 'FARHAN AHMED ATTARI', '', '0000-00-00', 'HOUSE NO 706 L,BLOCK 1D,MILLATABAD ORANGI TOWN KARACHI.', '42401-1902798-7', '', 'placeholder.png', '0370-0837123', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt77', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0341-2626124', NULL),
(827, 1, 1, 2, '25-SWT-78', 'SALMAN ABID', 'ABID HUSSAIN', '', '0000-00-00', 'HOUSE NO#92,GALI NO 3,SHAHNAWAZ BHUTTO COLONY NORTH KARACHI SEC1/A-4', '32402-0870268-7', '', 'placeholder.png', '0318-3704338', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt78', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0333-3601411', NULL),
(828, 1, 1, 2, '25-SWT-79', 'ADNAN HASHIM', 'MUHAMMAD HASHIM', '', '0000-00-00', 'HOUSE NO:267,SEC 11 1/2,MUHALLAH BENAZIR COLONY,ORANGI TOWN', '42401-8405328-1', '', 'placeholder.png', '0319-3921084', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt79', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0348-0243546', NULL),
(829, 1, 1, 2, '25-SWT-80', 'MUHAMMAD ABDULLAH', 'MUHAMMAD KALEEM', '', '0000-00-00', 'PLOT#R-50,FLAT#A-2,SECTOR 5C/2,NORTH KARACHI', '42101-5874200-3', '', 'placeholder.png', '0318-3758907', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt80', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0333-2113004', NULL),
(830, 1, 1, 2, '25-SWT-81', 'ALI AHMED KHAN', 'MASHKOOR KHAN', '', '0000-00-00', 'H-N-R-310-SECTOR 5-L-NORTH KARACHI', '42401-5771182-9', '', 'placeholder.png', '0312-8771664', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt81', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '03224-2499255', NULL),
(831, 1, 1, 2, '25-SWT-82', 'RAO MUHAMMAD BILAL', 'MUHAMMAD ALTAF', '', '0000-00-00', 'FLAT#12,IQBAL TERRACE,HADI MARKET,NAZIMABAD#04.', '42101-2328474-5', '', 'placeholder.png', '0310-2412156', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt82', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0309-2263545', NULL),
(832, 1, 1, 2, '25-SWT-83', 'NALEEN ABBAS', 'FARRUKH SHAKEEL', '', '0000-00-00', 'LABOUR SQUARE SITE AREA,KARACHI,FLAT-136,BLOCK X', '12101-6770295-9', '', 'placeholder.png', '0332-0985057', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt83', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0333-9970820', NULL),
(833, 1, 1, 2, '25-SWT-84', 'SAQEEF HAIDER', 'FARRUKH SHAKEEL', '', '0000-00-00', 'LABOUR SQUARE SITE AREA,KARACHI,FLAT-136,BLOCK X', '12101-6760890-9', '', 'placeholder.png', '0335-9131988', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt84', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0333-9970820', NULL),
(834, 1, 1, 2, '25-SWT-85', 'SYED MUHAMMAD TAIB RAZA ATTARI', 'SYED MUHAMMAD FAHEEM', '', '0000-00-00', 'SECTOR 11-L,HOUSE NO:LS-4,(86-2),NORTH KARACHI.', '42201-1568466-1', '', 'placeholder.png', '0315-2188683', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt85', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0300-2442064', NULL),
(835, 1, 1, 2, '25-SWT-86', 'HUNAIN', 'FAISAL AHMED', '', '0000-00-00', 'NEW KARACHI 5E HOUSE NO:142/8', '42101-4130865-1', '', 'placeholder.png', '0314-1274128', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt86', '', '2026-04-13 10:09:06', '2026-04-16 06:35:52', '0310-0080583', NULL),
(836, 1, 1, 2, '25-SWT-87', 'MUHAMMAD ABDULLAH KHAN', 'SHAID ALI KHAN', '', '0000-00-00', 'R-47,BLOCK-B,FAIZAN CITY,NEAR GULSHAN-E-MAYMAR KARACHI.', '42000-6330258-7', '', 'placeholder.png', '0328-2788681', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt87', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0313-1021052', NULL),
(837, 1, 1, 2, '25-SWT-88', 'ABDUL HAMAD', 'MUHAMMAD AKBAR', '', '0000-00-00', 'PLOT NO-51,BLOCKA-3RD,FLOOR NAZIMABAD ROAD,NAGAR NAZIMABAD NO 5.', '35102-0532623-1', '', 'placeholder.png', '0333-3082375', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt88', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0315-8191675', NULL),
(838, 1, 1, 2, '25-SWT-89', 'SHAHZAR HUSSAIN', 'FARHAN', '', '0000-00-00', 'H.NO:663,1-D,ORANGI TOWN,KARACHI', '42401-7010280-9', '', 'placeholder.png', '0300-8212803', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt89', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0300-8212803', NULL),
(839, 1, 1, 2, '25-SWT-90', 'SAAD ABDULLAH', 'ABDUL REHMAN', '', '0000-00-00', 'HOUSE NO:21/11,AURANGABAD NAZIMABAD NO 1,KARACHI.', '42101-8234175-7', '', 'placeholder.png', '0300-9266185', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt90', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0313-2771889', NULL),
(840, 1, 1, 2, '25-SWT-91', 'SYED MASROOR HUSSAIN KAZMI', 'SYED IFTIKHAR HUSSAIN KAZMI', '', '0000-00-00', 'HOUSE NO:72,MOHAMAD TALIB COLONY,BLOCK#2,LIAQUATABAD,KARACHI.', '42101-7283411-1', '', 'placeholder.png', '0313-2147677', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt91', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0311-2477171', NULL),
(841, 1, 1, 2, '25-SWT-92', 'MUHAMMAD ALIYAN NOMAN', 'NOMAN SHARIF', '', '0000-00-00', 'R-79,SECTOR 11-K,NORTH KARACHI', '42101-2831084-3', '', 'placeholder.png', '0310-8429866', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt92', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0310-2461690', NULL),
(842, 1, 1, 2, '25-SWT-93', 'SHEIKH AYAN AHMED', 'IQBAL AHMED', '', '0000-00-00', 'WA-223,WAHEEDABAD GULBAHAR NO-02,KARACHI.', '42101-8818238-5', '', 'placeholder.png', '0311-2819174', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt93', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0314-7057600', NULL),
(843, 1, 1, 2, '25-SWT-94', 'SHAHZAIB AHMED', 'JAWAID AHMED', '', '0000-00-00', 'HNO R-658,1ST FLOOR SHARIFABAD FB AREA BLOCK 1,KARACHI.', '42101-8278813-5', '', 'placeholder.png', '0322-2743482', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt94', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0322-2743481', NULL),
(844, 1, 1, 2, '25-SWT-95', 'MIRZA HASNAIN ZIA BAIG', 'MIRZA ZIA UL ISLAM BAIG', '', '0000-00-00', 'FLAT#110,ALI DOULAT SQUARE BLOCK G,HAIDRY,NORTH NAZIMABAD KARACHI', '42101-2589860-9', '', 'placeholder.png', '0301-2316260', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt95', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0300-2866999', NULL),
(845, 1, 1, 2, '25-SWT-96', 'ABDUL MANNAN SHAHID', 'MUHAMMAD SHAHID', '', '0000-00-00', 'GUL HOUSES-GULISTAN-E-JOHAR,FLAT NO:R-34.', '42201-6092750-5', '', 'placeholder.png', '0331-4831802', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt96', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0313-1117870', NULL),
(846, 1, 1, 2, '25-SWT-97', 'MUHAMMAD MUDASSIR SHAMIM', 'MUHAMMAD SHAMIM', '', '0000-00-00', 'HOUSE NO:R-564-BUFFERZONE 15,A1 NORTH KARACHI.', '42401-3298148-7', '', 'placeholder.png', '0311-3409668', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt97', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '03032606412', NULL),
(847, 1, 1, 2, '25-SWT-98', 'HASHAM GHORI', 'ARIF ZAMEER', '', '0000-00-00', 'ORANGI TOWN,SECTOR 11-E,AWAMI CHOWK,ORANGI KARACHI', '42401-8241754-9', '', 'placeholder.png', '0310-2834604', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt98', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0311-2650041', NULL),
(848, 1, 1, 2, '25-SWT-99', 'FAHEES MUSTAFA', 'ALTAF AHMED', '', '0000-00-00', 'HOUSE NO:L-35,SECTOR:5-C-4,NORTH KARACHI,KARACHI?', '42101-5800856-9', '', 'placeholder.png', '0331-0213596', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt99', '', '2026-04-13 10:09:07', '2026-04-16 06:35:52', '0345-2729579', NULL),
(849, 1, 1, 2, '25-SWT-100', 'AL BAR ALI', 'MUHAMMAD ALI', '', '0000-00-00', 'HNO:5E 20/11,NAZIMABAD NO#5,NEAR BILAL BAKERY.', '42101-9284960-7', '', 'placeholder.png', '0319-2399702', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt100', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0333-3321174', NULL),
(850, 1, 1, 2, '25-SWT-101', 'RAZA HUSSAIN', 'BILAL HUSSAIN', '', '0000-00-00', 'MILLAT COLONY,SECTOR 11-E,H-NO:319,ORANGI TOWN KARACHI.', '42401-7665260-7', '', 'placeholder.png', '0313-3158538', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt101', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0321-8986866', NULL),
(851, 1, 1, 2, '25-SWT-102', 'SHAFIULLAH KHAN', 'SAADULLAH KHAN', '', '0000-00-00', 'HOUSE NO:74,STREET 02,SECTOR 04,HBCHS,NAVAL COLONY,KARACHI.', '38101-4685157-3', '', 'placeholder.png', '0341-5015402', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt102', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0333-2067949', NULL),
(852, 1, 1, 2, '25-SWT-103', 'SUFIYAN AHMED SIDDIQUI', 'MUHAMMAD ALI SIDDIQUI', '', '0000-00-00', 'SAIMA ARABIAN VILLAS,BLOCK C,SHEET 66,HOUSE NO:A:103,SURJANI TOWN KARACHI.', '42201-4807037-5', '', 'placeholder.png', '0319-2985421', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt103', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0333-0218156', NULL),
(853, 1, 1, 2, '25-SWT-104', 'BILAL UZ ZAMAN', 'IRSHAD ALI', '', '0000-00-00', 'H-NO:117-18,SECTOR 5-D,NEW KARACHI.', '42101-6832770-7', '', 'placeholder.png', '0315-3276228', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt104', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0342-0248949', NULL),
(854, 1, 1, 2, '25-SWT-105', 'SYED MUHAMMAD ALI', 'SYED HABIB UR REHMAN', '', '0000-00-00', 'H/NO,A/59,ASIF COLONY MANGHOPIR KARACHI.', '42401-1632900-5', '', 'placeholder.png', '0310-4981103', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt105', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0345-8838953', NULL),
(855, 1, 1, 2, '25-SWT-106', 'ABDUL SAMI KHAN', 'ABDUL MALIK KHAN', '', '0000-00-00', 'GULISTAN-E-JOHAR,BLOCK 12,OWN APARTMENT,FLAT:D-419,KARACHI,SINDH.', '42101-3572697-3', '', 'placeholder.png', '0328-8953976', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt106', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0333-3311105', NULL),
(856, 1, 1, 2, '25-SWT-107', 'FAREES EJAZ', 'MUHAMMAD EJAZ QURESHI', '', '0000-00-00', 'GULISTAN-E-JOHAR,BLOCK 12,OWN APPARTMENT FLAT NO:C-112.', '42101-6446232-5', '', 'placeholder.png', '0311-1202184', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt107', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0313-2557757', NULL),
(857, 1, 1, 2, '25-SWT-108', 'MUHAMMAD SHAHZEB SHOAIB', 'MUHAMMAD SHOAIB SHAHID', '', '0000-00-00', 'GULSHAN-E-SURJANI,HOUSE 108,BLOCK E.', '42101-3981932-9', '', 'placeholder.png', '0310-2646869', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt108', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0333-2226693', NULL),
(858, 1, 1, 2, '25-SWT-109', 'MUHAMMAD SAMEER ALI', 'MUHAMMAD SHAMIM', '', '0000-00-00', 'HOUSE NO 1826,STREET NO 04,SECTOR 11,AREA GHAZIABAD OR ORANGI TOWN,KARACHI.', '36601-5109264-1', '', 'placeholder.png', '0319-2012942', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt109', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0300-2688615', NULL),
(859, 1, 1, 2, '25-SWT-110', 'MUHAMMAD SHAMEER MUMTAZ', 'MUHAMMAD MUMTAZ', '', '0000-00-00', 'HNO 817-E,BLOCK N,STREET 05,SECTOR 11 1/2,SHAH WALIULLAH NAGAR ORANGI TOWN KARACHI.', '42401-2418095-7', '', 'placeholder.png', '0314-8200798', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt110', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0345-6101081', NULL),
(860, 1, 1, 2, '25-SWT-111', 'MUHAMMAD FAZEEL', 'HABEEB MOHSIN', '', '0000-00-00', 'HOUSE#A-415/2,SECTOR 11-E,NORTH KARACHI,SINDH.', '42101-9217322-1', '', 'placeholder.png', '0314-8172197', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt111', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0334-2660283', NULL),
(861, 1, 1, 2, '25-SWT-112', 'ABDUL HADI', 'MUHAMMAD EJAZ', '', '0000-00-00', 'H NO:A-1465,GULSHAN-E-NOOR,SURJANI TOWN.', '42401-4582550-1', '', 'placeholder.png', '0313-2211809', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt112', '', '2026-04-13 10:09:08', '2026-04-16 06:35:52', '0328-2867043', NULL),
(862, 1, 1, 2, '25-SWT-113', 'MUHAMMAD FARDEEN BHATTI', 'AMIR AKBAR', '', '0000-00-00', 'FLAT NO:D-43,AISHA COMPLEX SECTOR 5I,NORTH KARACHI,KARACHI.', '42101-2993016-3', '', 'placeholder.png', '0328-3368691', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt113', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0322-3167254', NULL),
(863, 1, 1, 2, '25-SWT-114', 'ABDUL MUQEET', 'KAMRAN', '', '0000-00-00', 'HOUSE # R-9,RAZI GOTH,GULSHAN-SURJANI.', '42201-2804526-7', '', 'placeholder.png', '0310-2570925', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt114', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0345-6181794', NULL),
(864, 1, 1, 2, '25-SWT-115', 'HAMZA SHAH KHAN', 'TANVEER SHAH KHAN', '', '0000-00-00', 'NORTH NAZIMABAD BLOCK J,C-172,KARACHI.', '45504-4440117-1', '', 'placeholder.png', '0318-2096490', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt115', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0308-2402157', NULL),
(865, 1, 1, 2, '25-SWT-116', 'SALMAN', 'TANVEER', '', '0000-00-00', 'HOUSE#L-153,SECTOR 5-B,SURJANI TOWN.', '42101-9413256-3', '', 'placeholder.png', '0313-3748430', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt116', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0313-3748430', NULL),
(866, 1, 1, 2, '25-SWT-117', 'HAIDER ALI', 'MUHAMMAD ISHAQ', '', '0000-00-00', 'FLAT # 106,E-1,RESIDENT,BISMA CORNER OLD,RIZVIA SOCIETY,NAZIMABAD KARACHI.', '42101-5651739-5', '', 'placeholder.png', '0346-2835836', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt117', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0340-0174280', NULL),
(867, 1, 1, 2, '25-SWT-118', 'MUHAMMAD ATASH AHMED', 'MUHAMMAD ARIF AHMED', '', '0000-00-00', 'HOUSE NO:L-1295,SECTOR 5B-3,NORTH KARACHI,KARACHI CENTRAL.', '42101-1857519-7', '', 'placeholder.png', '0319-8151634', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt118', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0315-8855978', NULL),
(868, 1, 1, 2, '25-SWT-119', 'HAFIZ ABDUL SAMI QADRI', 'GHULAM QADIR QADRI', '', '0000-00-00', 'HOUSE NO:162,SECTOR 13/G,MUHALLA ORANGI TOWN,KARACHI WEST.', '42401-1591612-9', '', 'placeholder.png', '0371-0184416', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt119', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0312-2240916', NULL),
(869, 1, 1, 2, '25-SWT-120', 'ABDUL WAHID', 'MUHAMMAD SALEEM', '', '0000-00-00', 'HOUSE NO:191,SECTOR 13/G,ORANGI TOWN,KARACHI.', '42401-9374776-5', '', 'placeholder.png', '0317-2870169', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt120', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0315-2865218', NULL),
(870, 1, 1, 2, '25-SWT-121', 'BASIT JAWED', 'JAWED IQBAL', '', '0000-00-00', 'HOUSE NO:196,SECTOR 7/C,NEAR IQRA UNIVERSITY.', '42101-2366274-5', '', 'placeholder.png', '0308-2345386', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt121', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0301-6782538', NULL),
(871, 1, 1, 2, '25-SWT-122', 'QAZI MUHAMMAD SHAHEER', 'QAZI MUHAMMAD SHAMIM SIDDIQUI', '', '0000-00-00', 'H-NO 1109,SEC 4-D,SURJANI TOWN', '42101-2708743-9', '', 'placeholder.png', '0310-1024153', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt122', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0300-3670538', NULL),
(872, 1, 1, 2, '25-SWT-123', 'HAMZA HASAN QAZI', 'ARIF HASAN QAZI', '', '0000-00-00', 'F-22/2,FC AREA NEAR ZEENAT SQUAIR.', '42101-2160250-5', '', 'placeholder.png', '0309-1219244', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt123', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0370-8696909', NULL),
(873, 1, 1, 2, '25-SWT-124', 'MUHAMMAD AMANULLAH', 'MUHAMMAD TAHIR', '', '0000-00-00', 'LC-577,SECTOR-4,NORTH KARACHI', '42101-5710832-1', '', 'placeholder.png', '0306-2361270', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt124', '', '2026-04-13 10:09:09', '2026-04-16 06:35:52', '0308-2344226', NULL),
(874, 1, 1, 2, '25-SWT-125', 'HAMMAD AHMED', 'MUHAMMAD ASHFAQUE', '', '0000-00-00', 'HOUSE NO 02,BLOCK 33,ORANGABAD,NAZIMABAD KARACHI CENTRAL.', '42401-3671966-3', '', 'placeholder.png', '0319-7417235', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt125', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0319-7417235', NULL),
(875, 1, 1, 2, '25-SWT-126', 'MUHAMMAD UMAIR', 'MUHAMMAD AMIR', '', '0000-00-00', 'MUHAMMAD AMIR(LATE),UZMA AMIR TOWN KARACHI.', '42401-9744569-3', '', 'placeholder.png', '0312-2760341', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt126', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0312-2760341', NULL),
(876, 1, 1, 2, '25-SWT-127', 'MUHAMMAD MADNI SHAHID', 'SHAHID LATIF', '', '0000-00-00', 'HOUSE NO#E-341,ALSADAF COLONY,ORANGI TOWN,KARACHI.', '42401-4915519-3', '', 'placeholder.png', '0317-0063765', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt127', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0311-2386820', NULL),
(877, 1, 1, 2, '25-SWT-128', 'NEHAL AHMED SIDDIQUI', 'JAMAL AHMED SIDDIQUI', '', '0000-00-00', 'PLOT NO L:547,SECTOE 5-B,SURJANI TOWN KARACHI.', '42501-7565487-9', '', 'placeholder.png', '0312-8846674', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt128', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0300-3523258', NULL),
(878, 1, 1, 2, '25-SWT-129', 'MUHAMMAD HANZALA ATTARI', 'MUHAMMAD SHAFIQ', '', '0000-00-00', 'LIAQUATABAD,BLOCK 6,HOUSE NO:6/670.', '42101-8913076-7', '', 'placeholder.png', '0319-2772805', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt129', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0318-3821827', NULL),
(879, 1, 1, 2, '25-SWT-130', 'MUHAMMAD AREEB', 'AQEEL', '', '0000-00-00', 'HOUSE NO L;799,SECTOR 5-B/1,NORTH KARACHI', '42101-4897061-5', '', 'placeholder.png', '0313-2939075', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt130', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0319-9288263', NULL),
(880, 1, 1, 2, '25-SWT-131', 'AHMED QAMAR', 'MUHAMMAD QAMARUDDIN', '', '0000-00-00', 'HNO:M-305/6,STREET NO 5,SECTOR 11 1/2,MAKHDHOOM SHAN COLONY,ORANGI TOWN,KARACHI.', '42401-7610484-1', '', 'placeholder.png', '0317-1163084', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt131', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0314-2211043', NULL),
(881, 1, 1, 2, '25-SWT-132', 'MUHAMMAD SIKANDER ALI', 'HAKIM ALI', '', '0000-00-00', 'B-27,ABUZAR GHAFFARI TOWN PHASE II,SCHEME 33,KARACHI.', '42101-9990154-1', '', 'placeholder.png', '0310-2833931', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt132', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0314-297004', NULL),
(882, 1, 1, 2, '25-SWT-133', 'MUHAMMAD BILAL SHEIKH', 'MUHAMMAD ABID SHAMIM', '', '0000-00-00', 'G 18/5,FC AREA,LIAQUATABAD KARACHI.', '42101-6683305-1', '', 'placeholder.png', '0335-2155198', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt133', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0314-2443609', NULL),
(883, 1, 1, 2, '25-SWT-134', 'ABDULLAH', 'HAROON ALAM', '', '0000-00-00', 'HOUSE NO:L-150,SECTOR 11A,NORTH KARACHI.', '42101-2659118-1', '', 'placeholder.png', '0325-7073588', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt134', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0316-8903221', NULL),
(884, 1, 1, 2, '25-SWT-135', 'MUHAMMAD OWAIS', 'MUHAMMAD RASHID RAHIM', '', '0000-00-00', 'HOUSE NO-A-33,SECTOR 1-A-2,SHAHNWAWAZ BUHTTO COLONY KARACHI.', '42101-4849707-7', '', 'placeholder.png', '0342-8234152', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt135', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0322-6899104', NULL),
(885, 1, 1, 2, '25-SWT-136', 'MUHAMMAD UZAIR', 'MUHAMMAD RIZWAN', '', '0000-00-00', 'R-520 SHARIFABAD,F.B AREA,B-1 KARACHI.', '42101-7878858-3', '', 'placeholder.png', '0336-0827923', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt136', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0335-2769019', NULL),
(886, 1, 1, 2, '25-SWT-137', 'UMER RAFI', 'RAFI AMIN', '', '0000-00-00', 'A-334,BLOCK D,NORTH NAZIMABAD KARACHI.', '42101-3422856-1', '', 'placeholder.png', '0321-8277333', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt137', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0332-3718486', NULL),
(887, 1, 1, 2, '25-SWT-138', 'SMEER FEROZ', 'FEROZ IMTIAZ', '', '0000-00-00', 'NAZIMABZD NO 5,KARACHI,HOUSE NO 5A,4/17NAZIMABAD KARACHI.', '42101-2560302-5', '', 'placeholder.png', '0313-2688912', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt138', '', '2026-04-13 10:09:10', '2026-04-16 06:35:52', '0333-3380190', NULL),
(888, 1, 1, 2, '25-SWT-139', 'MUHAMMAD KABIR', 'MUHAMMAD SAEED', '', '0000-00-00', '', '', '', 'placeholder.png', '03151087348', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt139', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '03151087348', NULL),
(889, 1, 1, 2, '25-SWT-140', 'MUHAMMAD ZAID JAVAID KHAN', 'JAVAID IQBAL', '', '0000-00-00', 'MADINA CORNER,JAMSHAID ROAD NO 1.', '42000-8018136-7', '', 'placeholder.png', '0335-0254787', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt140', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0336-3049649', NULL),
(890, 1, 1, 2, '25-SWT-141', 'MUHAMMAD MIR HAMZA', 'MUHAMMAD NAEEM', '', '0000-00-00', 'DAD MUHAMMAD PAN HOUSE BAGDADI SAFI LANLAYARI.', '42301-1749309-5', '', 'placeholder.png', '0329-3774310', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt141', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0320-1315230', NULL),
(891, 1, 1, 2, '25-SWT-142', 'SYED AMAN ALI', 'SYED SHAHID ALI', '', '0000-00-00', 'HOUSE NO 1/6,MUHALLAH C-1,AREA LIAQUATABAD CITY KARACHI', '42101-1451504-3', '', 'placeholder.png', '0317-2518547', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt142', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0317-2660892', NULL),
(892, 1, 1, 2, '25-SWT-143', 'ABDUL SAMAD QURESHI', 'MAJID QURESHI', '', '0000-00-00', '2K 9/4 NAZIMABAD BLOCK 2', '42201-2511368-1', '', 'placeholder.png', '0330-2461548', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt143', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0334-3119685', NULL),
(893, 1, 1, 2, '25-SWT-144', 'MUHAMMAD HUNZALA', 'SALMAN KAMAL', '', '0000-00-00', 'HOUSE NO 4-A,MEHTAB COLONY,SOLDIER BAZAR NO#3.', '42201-7926871-3', '', 'placeholder.png', '0321-2376949', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt144', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0332-2152927', NULL),
(894, 1, 1, 2, '25-SWT-145', 'ZUBAIR', 'AKHTAR ISLAM', '', '0000-00-00', 'HOUSE#398,STREET 15,FEROZABAD COLONY,NAZIMABAD,BLOCK#2', '42101-4051039-3', '', 'placeholder.png', '0312-0119941', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625swt145', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0301-2338075', NULL),
(895, 1, 1, 2, '25-ESWT-01', 'AAYAN AHMED', 'RASHEED AHMED', '', '0000-00-00', 'HOUSE NO 1140,STREET 07,SECTOR 11 1/2,GHAZIABAD,ORANGI TOWN KARACHI.', '42401-8284432-1', '', 'placeholder.png', '0315-8655987', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625eswt01', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0315-8655987', NULL),
(896, 1, 1, 2, '25-ESWT-04', 'HAFIZ MUHAMMAD MUZAMMIL', 'SANAWAR HUSSAIN', '', '0000-00-00', 'HOUSE NO#1140,STREET#07,SECTOR 11 1/2,GHAZIABAD ORANGI TOWN KARACHI', '42401-0259297-9', '', 'placeholder.png', '03332464165', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625eswt04', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0315-8655987', NULL),
(897, 1, 1, 2, '25-ESWT-05', 'HAFIZ MUHAMMAD HAMZA', 'SANAWAR HUSSAIN', '', '0000-00-00', '', '', '', 'placeholder.png', '03332464166', '1st', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625eswt05', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '0315-8655988', NULL),
(898, 1, 1, 2, '25-ESWT-II-4', 'EHTISHAM ALI SOLANGI', 'MUSHTAQ ALI SOLANGI', '', '0000-00-00', '', '', '', 'placeholder.png', '03292203515', '2nd', 2, 'B.', '2026-04-13', 'active', NULL, 'std202625eswtii4', '', '2026-04-13 10:09:11', '2026-04-16 06:35:52', '03292203515', NULL),
(899, 1, 1, 9, '25-CH-01', 'MUHAMMAD MUDASSIR', 'MUHAMMAD NASIR UDDIN', '', NULL, 'BABA WILAYAT ALI SHAH COLONY SECTOR 11 1/2 ,KMC-283 ORANGI TOWN', '42401-9021128-9', '', 'placeholder.png', '+923402572594', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch01', '', '2026-04-13 10:13:17', '2026-05-04 09:30:52', '+923162933881', 3),
(900, 1, 1, 9, '25-CH-02', 'MUHAMMAD WAJDAN SIDDIQUI', 'MUHAMMAD ARSHAD SIDDIQUI', 'Male', NULL, '1ST FLOOR,HOUSE NO: 14/22 ,5E ,NAZIMABAD NO 5,KARACHI.', '42101-5940660-9', 'aniqueali28@gmail.com', 'placeholder.png', '+923021125856', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch02', '', '2026-04-13 10:13:17', '2026-05-04 09:30:52', '+923002517346', NULL),
(901, 1, 1, 9, '25-CH-03', 'ZUBAIR AHMED', 'SHAHID AHMED KHAN', '', NULL, 'SHUMAIL TERRACE PLOT NO:3/C-9/3 B,NAZIMABAD NO:3,NEAR ABBASI SHAHEED HOSPITAL', '42301-8108768-5', '', 'placeholder.png', '+923043430619', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch03', '', '2026-04-13 10:13:17', '2026-05-04 09:30:52', '+923000580623', 1),
(902, 1, 1, 9, '25-CH-04', 'MUHAMMAD MUBASHIR SATTAR', 'ABDUL SATTAR', '', '0000-00-00', 'HOUSE NO# 449,KOUSAR NIAZI COLONY BLOCK-H ,NORTH NAZIMABAD .', '42101-9161782-1', '', 'placeholder.png', '03347888308', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch04', '', '2026-04-13 10:13:17', '2026-05-04 09:30:52', '0333-3268252', NULL),
(903, 1, 1, 9, '25-CH-05', 'HAFIZ KASHAN AHMED', 'MUHAMMAD KAMAL YOUSUF', '', '0000-00-00', 'BLOCK#7,HOUSE NO 111-A,LIAQUATABAD KARACHI.', '42101-6911237-3', '', 'placeholder.png', '0322-2404071', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch05', '', '2026-04-13 10:13:17', '2026-05-04 09:30:19', '0324-2627243', NULL),
(904, 1, 1, 9, '25-CH-06', 'MUHAMMAD WAIEED BIN TARIQ', 'TARIQ QAMAR QURESHI', '', '0000-00-00', 'HNO:R-378,SEC 15A-2,BUFFERZONE.', '42101-7809985-1', '', 'placeholder.png', '0331-2239557', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch06', '', '2026-04-13 10:13:17', '2026-05-04 09:30:19', '0336-5442941', NULL),
(905, 1, 1, 9, '25-CH-07', 'AHMAD ALI', 'HABIB AHMAD', '', '0000-00-00', 'HOUSE#74 SEC 51/13,KORANGI#06,KARACHI.', '42201-9994205-5', '', 'placeholder.png', '0315-8417460', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch07', '', '2026-04-13 10:13:17', '2026-05-04 09:30:19', '0316-2629193', NULL),
(908, 1, 1, 9, '25-CH-10', 'MUHAMMAD BASIM HASHMI', 'FAZAL ALEEM HASHMI', '', '0000-00-00', '_________', '42101-5584593-1', '', 'placeholder.png', '0333-2507808', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ch10', '', '2026-04-13 10:13:18', '2026-05-04 09:30:19', '0321-9294410', NULL),
(911, 1, 1, 7, '25-ERAC-01', 'FAHAD ALI KHAN', 'SHOUKAT ALI KHAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923410296312', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625erac01', '', '2026-04-13 10:16:23', '2026-05-03 22:44:01', '+923121116148', NULL),
(912, 1, 1, 7, '25-ERAC-03', 'SAAD AHMED KHAN', 'FARAZ AHMED KHAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923062433945', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625erac03', '', '2026-04-13 10:17:43', '2026-05-03 22:44:01', '+923112219946', NULL),
(913, 1, 1, 7, '25-ERAC-04', 'MURAD KHAN', 'ABDUL HATH KHAN', '', '0000-00-00', '', '', '', 'student_default.png', '+923020279337', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625erac04', '', '2026-04-13 10:18:24', '2026-05-03 22:44:01', '+923422728311', NULL),
(914, 1, 1, 7, '25-ERAC-06', 'MUZAMMIL SALEEM', 'MUHAMMAD SALEEM', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923142351134', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625erac06', '', '2026-04-13 10:19:06', '2026-05-03 22:44:01', '+923152240068', NULL),
(915, 1, 1, 7, '25-ERAC-07', 'MUHAMMAD ABEER', 'MUHAMMAD SALEEM', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923158259299', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625erac07', '', '2026-04-13 10:19:42', '2026-05-03 22:44:01', '+923182282910', NULL),
(916, 1, 1, 7, '25-ERAC-08', 'MUHAMMAD HAMZA', 'MUHAMMAD ISLAM', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923142280341', '1st', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625erac08', '', '2026-04-13 10:20:20', '2026-05-03 22:44:01', '+923102044704', NULL),
(917, 1, 1, 4, '25-MT-II-01', 'IRTIZA SHAHZAD', 'SHAHZAD ABDUL SATTAR', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923113263808', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mtii01', '', '2026-04-13 10:22:11', '2026-05-03 22:44:01', '+923452370265', NULL),
(918, 1, 1, 4, '25-MT-II-02', 'MUHAMMAD AHSAN AYUB', 'MUHAMMAD AYUB', 'Male', '0000-00-00', '', '', '', 'student_default.png', '', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mtii02', '', '2026-04-13 10:25:14', '2026-05-03 22:44:01', '', NULL),
(919, 1, 1, 4, '25-MT-II-03', 'HUMAYYUN MIRZA', 'SHOAIB MIRZA', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923121063986', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mtii03', '', '2026-04-13 10:26:08', '2026-05-03 22:44:01', '+923032588385', NULL),
(920, 1, 1, 4, '25-MT-II-04', 'ABDULLAH BIN ZUBAIR', 'ZUBAIR UR REHMAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923106986393', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625mtii04', '', '2026-04-13 10:26:40', '2026-05-03 22:44:01', '+923022196454', NULL),
(921, 1, 1, 3, '25-ET-II-01', 'MUHAMMAD ABDULLAH KHAN', 'MUHAMMAD KHURSHEED SALEEM', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923152426130', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625etii01', '', '2026-04-13 10:27:11', '2026-05-03 22:44:01', '+923152426130', NULL),
(922, 1, 1, 3, '25-ET-II-02', 'KHUZIMA HAIDAR', 'ABDUL NADEEM ANSARI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923122488394', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625etii02', '', '2026-04-13 10:27:40', '2026-05-03 22:44:01', '+923122488394', NULL),
(923, 1, 1, 3, '25-ET-II-03', 'SHAN SIDDIQUI', 'SHOUKAT ALI SIDDIQUI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923172381776', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625etii03', '', '2026-04-13 10:28:08', '2026-05-03 22:44:01', '+923172381776', NULL),
(924, 1, 1, 3, '25-ET-II-04', 'MUHAMMAD DANIYAL', 'MUHAMMAD SALMAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923132021938', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625etii04', '', '2026-04-13 10:28:49', '2026-05-03 22:44:01', '+923333314997', NULL),
(925, 1, 1, 3, '25-ET-II-05', 'ALI HASSAN', 'NAEEM', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923102915347', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625etii05', '', '2026-04-13 10:29:19', '2026-05-03 22:44:01', '+923193400903', NULL),
(926, 1, 1, 5, '25-CT-II-01', 'MUNEEB AHMED MALICK', 'MURAD ALI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923242174659', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ctii01', '', '2026-04-13 10:30:07', '2026-05-03 22:44:01', '+923178574407', NULL),
(927, 1, 1, 5, '25-CT-II-02', 'SHUJA UR REHMAN', 'ZIA UR REHMAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923442150910', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ctii02', '', '2026-04-13 10:30:42', '2026-05-03 22:44:01', '+923228258167', NULL),
(928, 1, 1, 5, '25-CT-II-03', 'MUHAMMAD MAHBOOB ALAM KHAN', 'MUHAMMAD MAHMOOD ALAM KHAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923333430937', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625ctii03', '', '2026-04-13 10:31:17', '2026-05-03 22:44:01', '+923158298040', NULL),
(929, 1, 1, 8, '25-CIT-II-01', 'MUHAMMAD AHMED', 'MUHAMMAD ASHRAF', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923132696639', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625citii01', '', '2026-04-13 10:32:05', '2026-05-03 22:44:01', '+923132696639', NULL),
(930, 1, 1, 8, '25-CIT-II-02', 'MUHAMMAD MAAZ ADIL SIDDIQUI', 'ADIL JAMAL', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923404615042', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625citii02', '', '2026-04-13 10:32:34', '2026-05-03 22:44:01', '+923404615042', NULL),
(931, 1, 1, 8, '25-CIT-II-03', 'MUHAMMAD NAQI HAIDER', 'HASAN PERVEZ HAIDERY', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923128516242', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625citii03', '', '2026-04-13 10:32:59', '2026-05-03 22:44:01', '+923128516242', NULL),
(932, 1, 1, 8, '25-CIT-II-04', 'MUHAMMAD AZAN ABID', 'ABID NAVEED HUR', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923158988717', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625citii04', '', '2026-04-13 10:33:28', '2026-05-03 22:44:01', '+923337158060', NULL),
(933, 1, 1, 2, '25-SWT-II-01', 'SYED MUHAMMAD ABDULLAH', 'SYED SAJID ALI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923162722995', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii01', '', '2026-04-13 10:35:20', '2026-05-03 22:44:01', '+923144664501', NULL),
(934, 1, 1, 2, '25-SWT-II-03', 'MUHAMMAD ESSA SABIR', 'MUHAMMAD SABIR', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923111232215', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii03', '', '2026-04-13 10:35:53', '2026-05-03 22:44:01', '+923333049858', NULL),
(935, 1, 1, 2, '25-SWT-II-04', 'MUHAMMAD ANEES', 'MUHAMMAD AZHAR', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923242575090', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii04', '', '2026-04-13 10:36:25', '2026-05-03 22:44:01', '+923178715281', NULL),
(936, 1, 1, 2, '25-SWT-II-05', 'UMAIR', 'RAZIQ ZAMAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923197259774', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii05', '', '2026-04-13 10:36:56', '2026-05-03 22:44:01', '+923142221737', NULL),
(937, 1, 1, 2, '25-SWT-II-06', 'MUHAMMAD SAAD RAFIQ', 'MUHAMMAD RAFIQ', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923403492801', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii06', '', '2026-04-13 10:37:24', '2026-05-03 22:44:01', '+923403492801', NULL),
(938, 1, 1, 2, '25-SWT-II-07', 'ZAHIM AHMED KHAN', 'MUHAMMAD RIZWAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923352505711', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii07', '', '2026-04-13 10:37:56', '2026-05-03 22:44:01', '+923352505711', NULL),
(939, 1, 1, 2, '25-SWT-II-08', 'SAIM ALI KHAN', 'ADNAN ALI KHAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923162212618', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii08', '', '2026-04-13 10:38:26', '2026-05-03 22:44:01', '+923121070105', NULL),
(940, 1, 1, 2, '25-SWT-II-09', 'SYED HUZAIFA ZAFAR', 'SYED ZAFAR PERVAIZ', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923104602920', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii09', '', '2026-04-13 10:39:00', '2026-05-03 22:44:01', '+923104602920', NULL),
(941, 1, 1, 2, '25-SWT-II-10', 'SAQIB JAWED', 'JAWED IQBAL', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923082345386', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii10', '', '2026-04-13 10:39:26', '2026-05-03 22:44:01', '+923016782538', NULL),
(942, 1, 1, 2, '25-SWT-II-11', 'MUHAMMAD HAMZA JAMAL', 'JAMAL UDDIN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923112128294', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii11', '', '2026-04-13 10:39:54', '2026-05-03 22:44:01', '+923002806656', NULL),
(943, 1, 1, 2, '25-SWT-II-12', 'HASNAIN ALI FAZLI', 'NAEEM ALI FAZLI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923172911400', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii12', '', '2026-04-13 10:40:20', '2026-05-03 22:44:01', '+923178219501', NULL),
(944, 1, 1, 2, '25-SWT-II-13', 'FARHAN KHAN', 'SAEED KHAN', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923302511780', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii13', '', '2026-04-13 10:41:12', '2026-05-03 22:44:01', '+923302511780', NULL),
(945, 1, 1, 2, '25-SWT-II-14', 'SAQIB', 'KHALIL AHMED', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923003665496', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii14', '', '2026-04-13 10:41:44', '2026-05-03 22:44:01', '+923014094772', NULL),
(946, 1, 1, 2, '25-SWT-II-15', 'SYED TAHA WAQAR', 'SYED WAQAR ALI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923101043470', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625swtii15', '', '2026-04-13 10:42:15', '2026-05-03 22:44:01', '+923152080504', NULL),
(947, 1, 1, 4, '25-EMT-II-01', 'MUHAMMAD TAYYAB SIDDIQUI', 'MUHAMMAD MISBAH SIDDIQUI', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923346021337', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emtii01', '', '2026-04-13 10:43:18', '2026-05-03 22:44:01', '+923215600119', NULL),
(948, 1, 1, 4, '25-EMT-II-02', 'WAJDAN RAZA', 'AHMED RAZA', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923002449150', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emtii02', '', '2026-04-13 10:43:44', '2026-05-03 22:44:01', '+923190462213', NULL),
(949, 1, 1, 4, '25-EMT-II-03', 'MUHAMMAD SADIQ HUSSAIN', 'MURTUZA', 'Male', '0000-00-00', '', '', '', 'student_default.png', '', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625emtii03', '', '2026-04-13 10:44:34', '2026-05-03 22:44:01', '', NULL),
(950, 1, 1, 3, '25-EET-II-01', 'ABDUL SAMI UL HAQ', 'ZEESHAN UL HAQ', 'Male', '0000-00-00', '', '', '', 'student_default.png', '+923141023921', '2nd', 2, 'A.', '2026-04-13', 'active', NULL, 'std202625eetii01', '', '2026-04-13 10:45:03', '2026-05-03 22:44:01', '+923343584080', NULL),
(951, 1, 2, 2, '101', 'Anique Ali', 'Muhammad Rafiq', 'Male', NULL, 'A-108 Jalalabad Nazimabad No.1, Jalalabad', '', '', 'student_default.png', '+923010020668', '2nd', 2, 'A.', '2026-05-04', 'active', NULL, 'std2026101', '', '2026-05-03 21:27:55', '2026-05-03 22:44:01', '+923010020668', 2),
(952, 1, 2, 2, '20', 'Khadija Rafiq', 'Muhammad Rafiq', 'Male', '0000-00-00', 'Nazimabad No.1', '', '', 'student_default.png', '+923010020668', '1st', 2, 'A.', '2026-05-04', 'active', NULL, 'std202620', '', '2026-05-03 22:43:11', '2026-05-03 22:44:01', '+923010020668', 2);

-- --------------------------------------------------------

--
-- Table structure for table `student_fee_allocations`
--

CREATE TABLE `student_fee_allocations` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `fee_structure_id` int(11) NOT NULL,
  `override_amount` decimal(10,2) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_promotion_history`
--

CREATE TABLE `student_promotion_history` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `from_class` varchar(50) DEFAULT NULL,
  `from_section` varchar(50) DEFAULT NULL,
  `to_class` varchar(50) DEFAULT NULL,
  `to_section` varchar(50) DEFAULT NULL,
  `action_type` enum('promote','graduate','demo') DEFAULT 'promote',
  `session_id` int(11) DEFAULT NULL,
  `promotion_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `promoted_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_promotion_history`
--

INSERT INTO `student_promotion_history` (`id`, `institution_id`, `student_id`, `from_class`, `from_section`, `to_class`, `to_section`, `action_type`, `session_id`, `promotion_date`, `promoted_by`) VALUES
(1, 1, 899, '1st', 'A', '2nd', 'A', 'promote', NULL, '2026-04-28 09:05:55', NULL),
(2, 1, 900, '1st', 'A', '2nd', 'A', 'promote', NULL, '2026-04-28 09:07:55', NULL),
(3, 1, 901, '1st', 'A', '2nd', 'A', 'promote', NULL, '2026-04-28 09:07:55', NULL),
(4, 1, 902, '1st', 'A', '2nd', 'A', 'promote', NULL, '2026-04-28 09:07:55', NULL),
(5, 1, 951, '1st', 'A', '2nd', 'A', 'promote', NULL, '2026-05-03 21:36:09', NULL),
(6, 1, 951, '2nd', 'A', '1st', 'A', 'promote', NULL, '2026-05-03 21:37:04', NULL),
(7, 1, 951, '1st', 'A', '2nd', 'A', 'promote', NULL, '2026-05-03 21:37:20', NULL),
(8, 1, 899, '2nd', 'A.', '1st', 'A.', 'promote', NULL, '2026-05-04 09:30:52', NULL),
(9, 1, 900, '2nd', 'A.', '1st', 'A.', 'promote', NULL, '2026-05-04 09:30:52', NULL),
(10, 1, 901, '2nd', 'A.', '1st', 'A.', 'promote', NULL, '2026-05-04 09:30:52', NULL),
(11, 1, 902, '2nd', 'A.', '1st', 'A.', 'promote', NULL, '2026-05-04 09:30:52', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `institution_id` int(11) NOT NULL,
  `subject_name` varchar(100) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(50) DEFAULT NULL,
  `code` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `technology_id`, `institution_id`, `subject_name`, `class_name`, `section`, `code`, `created_at`) VALUES
(11, 2, 1, 'SEO', '1st', 'A.', NULL, '2026-05-04 10:13:04'),
(12, 3, 1, 'tetw', '1st', 'A.', NULL, '2026-05-04 20:25:52');

-- --------------------------------------------------------

--
-- Table structure for table `system_version`
--

CREATE TABLE `system_version` (
  `module` varchar(50) NOT NULL,
  `version` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `technologies`
--

CREATE TABLE `technologies` (
  `id` int(11) NOT NULL,
  `dept_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `coordinator_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `technologies`
--

INSERT INTO `technologies` (`id`, `dept_id`, `name`, `coordinator_id`, `description`, `created_at`, `updated_at`) VALUES
(2, 2, 'Software', 1, '', '2026-04-03 04:50:57', '2026-04-28 08:55:02'),
(3, 2, 'Electrical', NULL, '', '2026-04-03 04:51:01', '2026-04-13 08:42:00'),
(4, 2, 'Mechanical', NULL, '', '2026-04-13 05:44:50', '2026-04-13 08:42:05'),
(5, 2, 'Civil', NULL, '', '2026-04-13 08:41:56', '2026-04-13 08:41:56'),
(6, 2, 'Electronics', NULL, '', '2026-04-13 08:46:29', '2026-04-13 08:46:29'),
(7, 2, 'R.A.C.T', NULL, '', '2026-04-13 08:49:38', '2026-04-13 08:49:38'),
(8, 2, 'C.I.T', NULL, '', '2026-04-13 08:54:01', '2026-04-13 08:54:01'),
(9, 2, 'Chemical', NULL, '', '2026-04-13 10:12:37', '2026-04-13 10:12:37');

-- --------------------------------------------------------

--
-- Table structure for table `timetables`
--

CREATE TABLE `timetables` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT 0,
  `class_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `section` varchar(50) DEFAULT '',
  `subject_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `is_break` tinyint(1) DEFAULT 0,
  `break_label` varchar(50) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `day_of_week` varchar(15) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `room_number` varchar(50) DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `color_code` varchar(10) DEFAULT '#3b82f6',
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `timetables`
--

INSERT INTO `timetables` (`id`, `institution_id`, `session_id`, `class_name`, `department_id`, `section`, `subject_id`, `technology_id`, `is_break`, `break_label`, `staff_id`, `day_of_week`, `start_time`, `end_time`, `room_number`, `created_at`, `color_code`, `created_by`) VALUES
(10, 1, 1, '1st', NULL, 'A.', 11, 2, 0, '', NULL, 'Monday', '09:00:00', '10:00:00', '', '2026-05-04 10:13:04', '#3b82f6', NULL),
(11, 1, 1, '1st', NULL, 'A.', 12, 3, 0, '', NULL, 'Monday', '09:00:00', '10:00:00', '', '2026-05-04 20:25:52', '#3b82f6', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `credits` int(11) DEFAULT 0,
  `institution_id` int(11) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `blocked` tinyint(1) DEFAULT 0,
  `suspension_reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `otp` varchar(6) DEFAULT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `otp_generated_at` int(11) DEFAULT NULL,
  `reputation` int(11) DEFAULT 0,
  `username` varchar(50) DEFAULT NULL,
  `verification_token` varchar(255) DEFAULT NULL,
  `role` enum('admin','principal','teacher','student','parent','staff','institution_admin','hod','coordinator') DEFAULT 'admin',
  `base_salary` decimal(10,2) DEFAULT 0.00,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `is_demo` tinyint(1) DEFAULT 0,
  `permissions` text DEFAULT NULL,
  `two_factor_secret` varchar(255) DEFAULT NULL,
  `two_factor_enabled` tinyint(1) DEFAULT 0,
  `phone` varchar(30) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `cnic` varchar(20) DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT 'male',
  `dob` date DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `employment_type` enum('full_time','part_time','contract') DEFAULT 'full_time',
  `bank_account` varchar(100) DEFAULT NULL,
  `emergency_contact` varchar(50) DEFAULT NULL,
  `subjects` text DEFAULT NULL,
  `qualifications` text DEFAULT NULL,
  `address` text DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `slug`, `email`, `credits`, `institution_id`, `password`, `blocked`, `suspension_reason`, `created_at`, `otp`, `is_verified`, `otp_generated_at`, `reputation`, `username`, `verification_token`, `role`, `base_salary`, `department_id`, `technology_id`, `is_demo`, `permissions`, `two_factor_secret`, `two_factor_enabled`, `phone`, `bio`, `cnic`, `joining_date`, `gender`, `dob`, `designation`, `employment_type`, `bank_account`, `emergency_contact`, `subjects`, `qualifications`, `address`, `profile_photo`) VALUES
(1, 'Administrator', NULL, 'aniqueali000@gmail.com', 0, 1, '$2y$10$vbtbVFON.KLj23ereARmjuSyVf/tgIPFZtDACnOg2Xu5xAoES69Ru', 0, NULL, '2026-03-23 22:36:20', NULL, 1, NULL, 0, 'admin_d69f3', NULL, 'institution_admin', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(357, 'MUHAMMAD NASIR', NULL, NULL, 0, 1, '$2y$10$gACS3lKfZPa6ozte8XDuTOr7wzme8uevOHLT6zjNCNM9yrcyQCdUy', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(358, 'SYED MUHAMMAD MEHDI', NULL, NULL, 0, 1, '$2y$10$i7dyqx4YJfy8xWasNI6GBuI6AQMiJjw8wSudo7oqbRmJd/m.YP3r6', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(359, 'MUHAMMAD RAMZAN', NULL, NULL, 0, 1, '$2y$10$1dR.j6BAXO0gY0bswN1g7.3ozz.LlQrw4S4W2TDIbXQ1G5c93Mgle', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(360, 'MUDASSIR ALI', NULL, NULL, 0, 1, '$2y$10$ZPsNmj.356Ck/dV4C584iO8JBl0JwNaSlMLl7hs2YeHHOPIKoS9Ge', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(361, 'MOHIBULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$cCU5hOBzXw1jhn/daETHqO9ImgR9LOwJhXfi7K.8LVz1U3j1k4gtS', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(362, 'MUHAMMAD ABDULLAH QURESHI', NULL, NULL, 0, 1, '$2y$10$ED3tMLwa/nM1ZqBtKD/bbeQ/P8uFyXX7e9wMUlTbgl7CZvZrgiUq2', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(363, 'HUNAIN MIRZA', NULL, NULL, 0, 1, '$2y$10$mmpn6gwHBOIvm2Wlewtwn.DnUUMP2cqOfrdVV0NOo9R.yoY.GPk72', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(364, 'HASAN ALAM KHAN', NULL, NULL, 0, 1, '$2y$10$KS0ey4WLXOSxtHQH0qcQI.80/LZUsKyQPm/nvmGaAo5oF0obsuT7O', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(365, 'ADNAN', NULL, NULL, 0, 1, '$2y$10$i3yio9PGULmArjldlcNEaeSc8E8LCB8us4zq6RgIY2zLtP7eHceba', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(366, 'AYYAN HUSSAIN', NULL, NULL, 0, 1, '$2y$10$WuOBv91vhdQKoKzoASqlCOHdPTwWqYDr2708tLPDKyD.qanYc7f5e', 0, NULL, '2026-04-13 08:36:37', NULL, 1, NULL, 0, 'std202625et10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(367, 'SHAHMIL SHAHZAD', NULL, NULL, 0, 1, '$2y$10$T546i8BwubwJGzStmRYwMeS3B6H7lEd8HWqV8U6TCKmFy1D8slADe', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(368, 'SABIH ULLAH', NULL, NULL, 0, 1, '$2y$10$b2.GpsmprRGHGZ1uqIgvD.O.HcHqE6NtRRqA4TXM/XQYZSaqqWf42', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(369, 'MUHAMMAD SHERAZ', NULL, NULL, 0, 1, '$2y$10$s8bmNl18bYJ0n79bqNbi1.PMLo/TNCV1O3r2e.M8O3UQeP.VBwybG', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(370, 'MUHAMMAD FARRUKH', NULL, NULL, 0, 1, '$2y$10$CNdbb6RR.8uEtRsi1Zr60e0ym3ghz5JS56v/5Gheuk4uWHajoXXfS', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(371, 'MUHAMMAD SAMEER', NULL, NULL, 0, 1, '$2y$10$xQAJw68eus0Oaiyuqcww5.LkjnUvn3A6UXCoQqEenKihLg3Rdsa1S', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(372, 'MUHAMMAD HUZAIFA', NULL, NULL, 0, 1, '$2y$10$ZzfAwAf8JcFwFluKMIIyUOw84E7lZF9iPdJjNiGgL6549m5.nukvq', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(373, 'MUHAMMAD FURQN', NULL, NULL, 0, 1, '$2y$10$rxLuXOgCCMvXCurYMcmwMeomSwRyjbMqGxCEHDynk/ssQcE62Hp5S', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(374, 'ALI SARFARAZ', NULL, NULL, 0, 1, '$2y$10$vyUvvSi4wtCQVcl7nRVpNuB85.5VZ05VQxSAk.zcUtXi0Le1J6HYi', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(375, 'MUHAMMAD ATIF HUSSAIN', NULL, NULL, 0, 1, '$2y$10$TNn/HA/G9LT5uCwTDh3rSeqTiFmPQpXl3cjC32Jyd1el0Zamwm7.q', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(376, 'MUHAMMAD AFFAN', NULL, NULL, 0, 1, '$2y$10$5MCbzJ5PkfWc90lUrOvP6.s0t5EC2rXAPbnZnsL/4Ho/LFQhg3ngu', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et20', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(377, 'MUHAMMAD RAFAY', NULL, NULL, 0, 1, '$2y$10$b.a58pRYUrBCkx9OjCZfcuKN2RzyaC26u1rFjXZ7LLWEBzCWXRazi', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(378, 'MIRZA SUFYAN BAIG', NULL, NULL, 0, 1, '$2y$10$apwlIvKs44YSCJsOve1UteCp1kGb7NVIkSAt2VpjFVwWbGkQjwbWC', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(379, 'KHAWAJA MUHAMMAD MAAZ', NULL, NULL, 0, 1, '$2y$10$YRkjwhUgSvMEr7h7qnJ0TekwGT8DYudp7snNvr4Z4lbJz7v6LQXk.', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(380, 'SHAHRYAR KHAN', NULL, NULL, 0, 1, '$2y$10$RMYlngIchroFUTIfmeHPt.JiuAppMPsYsQjkFjNZT1cspoihJyrdK', 0, NULL, '2026-04-13 08:36:38', NULL, 1, NULL, 0, 'std202625et25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(381, 'MUHAMMAD HASSAN', NULL, NULL, 0, 1, '$2y$10$y.VWxF6DbuDpmDcdA.MeJuw2Z13hUlqSxxTdRAWc.7Z1eCItUh1su', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(382, 'MUHAMMAD HASSAN', NULL, NULL, 0, 1, '$2y$10$KPxB80kTZde3fk79HS65p.Kq5e.rfYS2JC93tKUqQBio7ykh50rEe', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(383, 'MUHAMMAD TALHA', NULL, NULL, 0, 1, '$2y$10$.ef9qCJ0A2qwzbTtuYoEaef3jRMvP0wf6OcaRZ4GTSAF5qbj2lsWm', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(384, 'HARMIN AHMED', NULL, NULL, 0, 1, '$2y$10$zRytE66TurQ6vW3feJxqYeZzwNI4T.2xn7QppRzCwgcSnfd2kXxP6', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et29', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(385, 'MUHAMMAD AZFAR', NULL, NULL, 0, 1, '$2y$10$IWJbrR/PCHeeBRFvuk0J1ezKc67Jny6SmL/6M6NB6fGAkxPu3wxr6', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(386, 'SYED ABDUL  SAMAD', NULL, NULL, 0, 1, '$2y$10$uARbY2BTIWIsbq2PTxMu2uw8eHyBZ9W052ab7btsynb9LyARdsEu2', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et31', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(387, 'AFFAN AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$cGIJ0Qimn0ypfmeb3E5oLudXV4TWtRWmzbsOl/lX.Sx1HADpDwLOi', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et32', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(388, 'RIZWAN ULLAH', NULL, NULL, 0, 1, '$2y$10$cN9m.2CGJQKfbzluCjERKO.CtdkzAQi39FOeIff6gZVy4pONZYpnm', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et33', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(389, 'MUHAMMAD AHSAN', NULL, NULL, 0, 1, '$2y$10$V4QFmShFLxeojY2T/6LUnOznhvxo2MfCm3zTSZ8z11Z/U0ngKrokS', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et34', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(390, 'MUHAMMAD ESSA', NULL, NULL, 0, 1, '$2y$10$yy/uXU7iG7LWzaX/qHR0COrFUsFStDpgGyQ8cpiPrtptf92g2WIpW', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et35', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(391, 'MUHAMMAD DAYAN', NULL, NULL, 0, 1, '$2y$10$cKXSafafQJT7xWg3TLIzEui0iBlrnVbaT4EmPwIqE4bmmZvUcM16K', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et36', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(392, 'OWAIS SOLANGI', NULL, NULL, 0, 1, '$2y$10$Y/nLAoPqohDWZ.BfbwPkYuDv1c//r5ZnBf7GnzQqns7L6lgXLazr2', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et37', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(393, 'TAHA AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$mKypr6yy3H9ge0HdBpuJ0.0SbqFWmg5FOSSGe87ng8S0MUj5E0bKC', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et38', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(394, 'MUHAMMAD ASHARIB', NULL, NULL, 0, 1, '$2y$10$xBk606dO9/mDhDvsHA0uUODldzUHpk6CaDJoG7TCxkukIHi3B/j1u', 0, NULL, '2026-04-13 08:36:39', NULL, 1, NULL, 0, 'std202625et39', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(395, 'MUHAMMAD KHIZAR', NULL, NULL, 0, 1, '$2y$10$iHt1aTXZh9AWt73Tt2udGeN2JcGdGmy/9xMG9M8DbKGXNY3ExQJ3.', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et40', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(396, 'ASHIR HUSSAIN', NULL, NULL, 0, 1, '$2y$10$s5obz5xyCdkgofWmUaWkIuQN9vmBmTSuh2Je84bQIrRZdo1VQtEv2', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et41', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(397, 'ARMAN', NULL, NULL, 0, 1, '$2y$10$qdeYQbRHO4TVGZb5LE.D5e67DL3odfcFhtRW/zTxRgZulrlRRfkzO', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et42', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(398, 'ABDULLAH', NULL, NULL, 0, 1, '$2y$10$eY6uT97IHeicQkTF4PTeqe0U9uIiqfrQld7MagPiw9vxsvxtuSVqu', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et43', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(399, 'ABDULLAH', NULL, NULL, 0, 1, '$2y$10$EIfH4CL8IlEC2/v34ylYK.C0Qc5IvLQ0kkIOb2vvZbva68PrNtFwK', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et44', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(400, 'FAHEEM UR REHMAN', NULL, NULL, 0, 1, '$2y$10$9qF8XHeAXSyrAiiXg297be59EdeG8QC0ybol9iRVzyzNjAWpXbrfW', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et45', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(401, 'ABDUL HADI SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$xezuOXnQbVWeT71yGrv8YOtaIsV8lh0TB2vwvrqkEMMDwEivpOcRm', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et46', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(402, 'MUHAMMAD AYAN GHOURI', NULL, NULL, 0, 1, '$2y$10$kWr8zeel.vvNr5jUlXK1f.zljI6SiPHHRhOFS9oYIcy.gDYxs3G/2', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et47', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(403, 'SHAN-E-HAIDER', NULL, NULL, 0, 1, '$2y$10$OGbcf00B7X5zBNsfP1uLQemaXuhedYiuos55Dh40uceM3GtqyE2fC', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et48', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(404, 'MUHAMMAD ASIM', NULL, NULL, 0, 1, '$2y$10$NWObERE/tCUr4Yvly8SpX.YcxEGEiaeLkpx.wLS7Aa9N40Cdcu7V6', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et49', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(405, 'MUHAMMAD HASSAN ADNAN', NULL, NULL, 0, 1, '$2y$10$Nq3K.huAvqjWYkyLDi9CROy.ZsvXAzSi8n/FbQrORbNv6fIk8VYWG', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et50', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(406, 'MUBEEN', NULL, NULL, 0, 1, '$2y$10$i17GCybvmKcu0tpTtTRnX.g2eI7i0gU5jhS9EzX8CUH.E0FiGOcIi', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et51', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(407, 'ADNAN QAMAR', NULL, NULL, 0, 1, '$2y$10$N5TMwGAUAaoX6cHY2eAWOetBEjtcCfjo9d.UtRQYrYPa9KVbqKv9u', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et52', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(408, 'MUHAMMAD ARQAM KHAN', NULL, NULL, 0, 1, '$2y$10$Q.i0a9Jf3k1PebCDHBrffewhwgClx1jIsA0zJTjQ8v4hbNRNrSs4.', 0, NULL, '2026-04-13 08:36:40', NULL, 1, NULL, 0, 'std202625et53', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(409, 'MUHAMMAD FAHAD', NULL, NULL, 0, 1, '$2y$10$e.6NGAbmJH3dSAQSsK.m9eolhZGjOl0LyAGAoNXJ/r3QogntaflpS', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et54', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(410, 'TAHA NAZEER', NULL, NULL, 0, 1, '$2y$10$/fVBA92Jae5GcMiUS8MjS.gzUXkJ1Ty1gYBA2Uh/ec.QpHwVyzTRK', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et55', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(411, 'MUNIB AHMED SIDDIQUE', NULL, NULL, 0, 1, '$2y$10$6dWQysbH3WyDvcjddOjeIONz2DPz/oSeNlpe.Mso7/Vgnft4ARL2i', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et56', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(412, 'ABDUL HANNAN', NULL, NULL, 0, 1, '$2y$10$ghNK.S6eHxpYAoxSfX7iJeV7DuZz/zlZXuYgZgQLdnPhPIZxVhgsW', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et57', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(413, 'ABDUL RAFAI', NULL, NULL, 0, 1, '$2y$10$rlHM202ir9urZ5/t2bBv5u9KkqMF53LHyVSv2XNtdIYFQuqIdJboe', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et58', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(414, 'MUHAMMAD AMAN', NULL, NULL, 0, 1, '$2y$10$2Zm1wn1c/fCge4nRbJGe.O.NVWQZ9rjOVWXFpxOdCyA1tLWvKIGbG', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et59', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(415, 'ABDUL SAMAD', NULL, NULL, 0, 1, '$2y$10$e8OlpPE9SgLS9en4qDJHIu6aDhudZSj.K.1D1GH.hJD7aa6WnuVJ2', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et60', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(416, 'SHEHROZ KHAN', NULL, NULL, 0, 1, '$2y$10$3Npfkv3htp/CEye.lZq2nuLuRjTOtA7MySPA1bRSyzPyIaHRlIiMu', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et61', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(417, 'ZAID AHMED', NULL, NULL, 0, 1, '$2y$10$40tpvswqalmi.DNn0Bj8yOgqpG/LxaE0rq2VojqQp458rya6RqKKC', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et62', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(418, 'MUDDASIR IKRAM', NULL, NULL, 0, 1, '$2y$10$nN2y5FJr4V3n.QcN8YcPUe8mAw/eOKbyFReV.tZ/vl7HWwqg3pRrm', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et63', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(419, 'MUHAMMAD AFFAN KHAN', NULL, NULL, 0, 1, '$2y$10$hcgZr1OwcV3P2VokEzmbee.yXXTwrVAEY6/RsaYhlcgDUgHWF1NTu', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et64', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(420, 'GHUFRAN ALI', NULL, NULL, 0, 1, '$2y$10$kUMe9Itl.i1NXKidLDAL/OOKB8Qdlrm0mWKhA4KAAAla3MmEKAmEG', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et65', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(421, 'ANEEQ UR REHMAN', NULL, NULL, 0, 1, '$2y$10$gzbbyUN.GueFOYeXbaaAZOnodLsb5YZqfPGd3NytXKMcF2XaqsB6S', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et66', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(422, 'AHMED ALI', NULL, NULL, 0, 1, '$2y$10$yJxLTWMQKX2Or9UkIOg1fefMRsZWCs6QF6n0KK84JPm8NiFH07dYq', 0, NULL, '2026-04-13 08:36:41', NULL, 1, NULL, 0, 'std202625et67', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(423, 'ALI HURR HUSSAIN', NULL, NULL, 0, 1, '$2y$10$DmPSXG3i9bO4/CqfGIW.W.mGRHqxBngVTzhrgK1/3Ooxijk0wIxU.', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et68', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(424, 'MUHAMMAD MUZAFFAR IQBAL', NULL, NULL, 0, 1, '$2y$10$78WY8LBRQbAvUyrrA8Xj5.RGZIjAdDhGIujLpy9WXm.1jAJxZAJTa', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et69', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(425, 'ZAHEER ABBAS ALI', NULL, NULL, 0, 1, '$2y$10$rzknBCY.OYlwmT9UFcd6ZeMTFuj0RQiQeWpHvSStyD.CgJwiw5ew.', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et70', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(426, 'MUHAMMAD HAMZA ALAM', NULL, NULL, 0, 1, '$2y$10$PcKY7BiHA4B0tF5klokqlepm41jbMg2Lix0kUuPv6uRexNdKkd4eu', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et71', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(427, 'ABDUR RAFAY', NULL, NULL, 0, 1, '$2y$10$uE5TdMv8Rvg0QQooBoTCGOiTny3W4RF5jJ/ZxsFZOxmDHUVFyEKaC', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et72', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(428, 'MUHAMMAD ALI USAIR', NULL, NULL, 0, 1, '$2y$10$6SucxjJmvoYFc7jXTP03pOX6J6lcq6Vn4gZNCI42XAd34NjJP5OIO', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et73', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(429, 'MUHAMMAD SAQIB', NULL, NULL, 0, 1, '$2y$10$L1rT4mRIBQ8L4Jy5fR36CuY.tDRGE6aOa.c/E4lT2UU6d0C0oV9ou', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et74', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(430, 'AHMAD', NULL, NULL, 0, 1, '$2y$10$C1j.JweNLL7fBvlRf2GwI.v6PTcmGUQYjqLYH1th6Unwf27s.1Oxq', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et75', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(431, 'ABDUL BARI BHATTI', NULL, NULL, 0, 1, '$2y$10$RbblE9EJK9IZlVk6hk2DOe4WEvB119RqgYsX/S32b6bH0rtDJdHI.', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et76', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(432, 'MUHAMMAD ABDULLAH IMRAN', NULL, NULL, 0, 1, '$2y$10$PY7Qf7jm9h9MgLSkY0/2luAQBxCwKxppNUGx7xfECU8klad2yGNem', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et77', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(433, 'MUHAMMAD ADEEN RAZA KHAN', NULL, NULL, 0, 1, '$2y$10$aJbHlafgUztO4lqrmH4lt.hehpSZ0nChF13FH5q.rYUei2f9nnJSi', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et78', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(434, 'MUHAMMAD UBAID RAZA', NULL, NULL, 0, 1, '$2y$10$YuDiU1yGCMLA.tt.FgD.JOaruc0b88pUvHQpTydW1z8MYhfetKWWK', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625et79', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(435, 'SIDDIQUE UL LAH', NULL, NULL, 0, 1, '$2y$10$xe6PITRHY1nSWGcY3wNKHe/NcthUuE0w.uvRqzDskNx1ZSdm0V5Oe', 0, NULL, '2026-04-13 08:36:42', NULL, 1, NULL, 0, 'std202625eet01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(436, 'MUNEEB UR REHMAN', NULL, NULL, 0, 1, '$2y$10$Et9b.JC33KOUecqICJ45VeFKrPMooxwA0aq4ixtLmfEtQhfMw2b3q', 0, NULL, '2026-04-13 08:36:43', NULL, 1, NULL, 0, 'std202625eet02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(437, 'HASSAN MOHIUDDIN', NULL, NULL, 0, 1, '$2y$10$9eDxDvvGL9MQV5JQo3VnWO7Sq9JCjvVT1EmnbvV7D4wZlAUfWZM2.', 0, NULL, '2026-04-13 08:36:43', NULL, 1, NULL, 0, 'std202625eet03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(438, 'MUHAMMAD WASEEM', NULL, NULL, 0, 1, '$2y$10$LF8VMJ965irbZCUg3opsRuUBmKxwyRZiAgmMGwrlNBmVn1G7GjZIG', 0, NULL, '2026-04-13 08:36:43', NULL, 1, NULL, 0, 'std202625eet05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(439, 'SHARIQ AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$XNcoAPq3G8f4G1.aARWXjeA1XsdrLIph7.SXBAspVPywfReSKCw2a', 0, NULL, '2026-04-13 08:39:23', NULL, 1, NULL, 0, 'std202625mt01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(440, 'MUHAMMAD FABYAN', NULL, NULL, 0, 1, '$2y$10$tYkIRJEFyLy4kwL.vcSnJO7rt9OGX7va1jWlzD/F9wmoQzqIJ6lBm', 0, NULL, '2026-04-13 08:39:23', NULL, 1, NULL, 0, 'std202625mt02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(441, 'SYED NAHEEL ALI', NULL, NULL, 0, 1, '$2y$10$BYYc39V5QmADp/EdpxztxOz6zS7MayjciBnbq9Ik0L2xGpp9TOBze', 0, NULL, '2026-04-13 08:39:23', NULL, 1, NULL, 0, 'std202625mt03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(442, 'HAMZA WALI QADRI', NULL, NULL, 0, 1, '$2y$10$Uur/H2U8v.4OitbTxe9FmOiyhG8zHxZR/hox8o42ttcmDEipm0/K2', 0, NULL, '2026-04-13 08:39:23', NULL, 1, NULL, 0, 'std202625mt04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(443, 'SYED ZAID ALI', NULL, NULL, 0, 1, '$2y$10$O/GKnHf7gqeZX7JVKI/AGuKHNHYwXVGiED/Vvwsl2MGWcuULpzXA.', 0, NULL, '2026-04-13 08:39:23', NULL, 1, NULL, 0, 'std202625mt05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(444, 'DANIYAL', NULL, NULL, 0, 1, '$2y$10$MSUIbzrPNLocZZr3Y.ruVOwgXrb4MdROEZbAsId0QIDjUKUhh5yx2', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(445, 'ABDUL BASIT', NULL, NULL, 0, 1, '$2y$10$Cd8Vf7CK4Vroy5Fb6QC4qeeb6GloWr96dFndGOI2kNynd7O3TyPEu', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(446, 'ALIYAN', NULL, NULL, 0, 1, '$2y$10$kvW5dQKYSReHAtadEA382eJKwlaX61QNS7pLOLN3UG6wXlLIqtPFS', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(447, 'FAIZAN FAREED', NULL, NULL, 0, 1, '$2y$10$JX5Xe3Bzz1yTGo1XBGMA..9GYJdG8hG/3OJ5Or4WsCyR69TJEYitK', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(448, 'ABDUL HANNAN', NULL, NULL, 0, 1, '$2y$10$mh0fAJUw1GdPLbA2iTmfSeccDSH9PHUOS4K8iZN5jDdA7yT4NqDiy', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(449, 'HAFIZ SYED MUHAMMAD ZAIN UL ABEEDEEN', NULL, NULL, 0, 1, '$2y$10$wG3zFd8Hc2XHiEa3NEKGJeUY3L8b3e3DtyMkEOTyCog9exvcQlkfS', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(450, 'MUHAMMAD ROMAN', NULL, NULL, 0, 1, '$2y$10$613HxIHNQceYYyZHagGo1.xZIqy4bXYgkMAEPcJ/tnUBvVmqKIhMS', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(451, 'FURQAN WAQAR', NULL, NULL, 0, 1, '$2y$10$JBKCpY8L9AXIhtC91jmXFugOHYcrzO7qVwiasOqNrXIsUxWqlGaFq', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(452, 'HAFIZ AMEER HAMZA', NULL, NULL, 0, 1, '$2y$10$oc0CpG1g7e..4gKOM56WV.2ALEAtx8yN2pttxIu0GIPwGq3JZaaYG', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(453, 'BILAWAL AHMED', NULL, NULL, 0, 1, '$2y$10$4qn/3bk3ndVCY/dhan4njuDBzRRAwxqyUrlsxa/5TB/Y1qKO5xq.2', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(454, 'HUNAIN', NULL, NULL, 0, 1, '$2y$10$XqwcQ9mvtOcLu7Z0SHDk8ulgqmGeSC695Fc3PN/6b9huFFXB34tCS', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(455, 'ARMAN KHAN', NULL, NULL, 0, 1, '$2y$10$IkuvdU.ZrmMHC0imJGoD8OtdGfLligdWYVOwTBcW4Xl47rVbgUhSi', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(456, 'RAJA MUHAMMAD SOHAIB', NULL, NULL, 0, 1, '$2y$10$HuGbr7.v88Y68PYxNzjNQOnXTcTm0UySOS/1agXjRveFhQW86zSY2', 0, NULL, '2026-04-13 08:39:24', NULL, 1, NULL, 0, 'std202625mt18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(457, 'HAMZA', NULL, NULL, 0, 1, '$2y$10$jRhuqBtGPVlO4Ho1muRNhuvCp1bDRQqJ6VOtASnpuifrH5IFdMZmC', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(458, 'SYED MUHAMMAD WALI', NULL, NULL, 0, 1, '$2y$10$WmMmMizGgjAfr6C38o6YVur5HDc9L7frQDGxi3T2vYG6ZZqRtI5tG', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt20', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(459, 'ASAD HUSSAIN', NULL, NULL, 0, 1, '$2y$10$0ZAoJzTnX7NX.GB1hkCL1e7I9od718HPdSS.cTPE80EMDQdgCbLRa', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt21', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(460, 'ALI SHAHZAD', NULL, NULL, 0, 1, '$2y$10$6FSJvspvxqPkFkflN76bge.n7SVU2tma2FE4uZdSTIP4iV0jGQt2O', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(461, 'SYED AMMAD AHMAD', NULL, NULL, 0, 1, '$2y$10$n0Cc.dKlhHyM/VL8j6uJkOIh5g51SZ03vI3QK1LStn44BC8fHV3ri', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(462, 'MUHAMMAD TAYYAB HASSAN', NULL, NULL, 0, 1, '$2y$10$hG.eI7tqLb4QEc9nJ8VrU.fSuSuI3VvrTzcr4HS0Tq1QSWu9J7wRm', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(463, 'MUHAMMAD HUNAIN', NULL, NULL, 0, 1, '$2y$10$qekxOj.ufN9iNYMr5.Vp3.5nUquRpB9mrb2Tt6/G5H/fxM3rGkeAu', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(464, 'MUHAMMAD SIDDIQ AHMED', NULL, NULL, 0, 1, '$2y$10$9dSAabjCs5SMzZaZp2nn6e0rN3MSbmBFDv0xtliLjXQ/1AGqfco5K', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(465, 'AHMED RAZA', NULL, NULL, 0, 1, '$2y$10$1y0TptgwjW9ENq9MIOryoO1wpKsgsYclOAJp1fMgAdDkf98zZObNm', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(466, 'MUHAMMAD MUZAMIL', NULL, NULL, 0, 1, '$2y$10$EdTJWui./qCb.sOp/GlMdunO0Lm6amyu96FP7VrY6UivQ44gtiMF6', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(467, 'ZAIN UL ABIDEEN', NULL, NULL, 0, 1, '$2y$10$GXO8cZgiW7i3TIqkJnwyp.uWIx07yY0rByuVH7SOIF8e/48kCTovC', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt29', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(468, 'MUHAMMAD TALHA', NULL, NULL, 0, 1, '$2y$10$NDkcA6O4UVMxowHBaf1UuOWpSdZ6w55p13uba3Ux1OMhXz2gC/4JS', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(469, 'MUHAMMAD USAMN', NULL, NULL, 0, 1, '$2y$10$gwQxNEPDYaGfOMUG0P7cr.uopYg.1hUqWlmPg1H6HXXC57C3CIGNm', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt31', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(470, 'MUHAMMAD ALI', NULL, NULL, 0, 1, '$2y$10$tfxyRamnwuZlp0eQ21WCde.KhID1k0Wr1GrdC5l1GBFly38V3LtCa', 0, NULL, '2026-04-13 08:39:25', NULL, 1, NULL, 0, 'std202625mt32', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(471, 'MUHAMMAD RAZA', NULL, NULL, 0, 1, '$2y$10$FQ22NNnHPDxSSQRSj5mDyOoucKQZza9GOY7X14wdVZqk6A3ylX4Uy', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt33', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(472, 'ABDUL SAMAD', NULL, NULL, 0, 1, '$2y$10$cWJZbNtM7casKx2xh1a6jOuGGojA0VDhmBTlSbTmGxLvjerU5iFQG', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt34', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(473, 'MUHAMMAD HASSAN KHAN', NULL, NULL, 0, 1, '$2y$10$dr4Sev6EJ2JPL.GqflZUnOHKnodNtua4HkNtKXHX6uKt5.p.z6mnC', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt35', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(474, 'MUHAMMAD WASIF ZAFAR', NULL, NULL, 0, 1, '$2y$10$MjDmaGMTdCgzLFFS6OZebuciaiOOWyydupqZVu9/Q0lI.1XUkXCou', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt36', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(475, 'MANAN KHAN', NULL, NULL, 0, 1, '$2y$10$5Rs1dI2ohjpT3UNDzNq4UOT0N20.GwY8I.qSnLCZll.bvQeNlgvx6', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt37', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(476, 'MUHAMMAD HASAN', NULL, NULL, 0, 1, '$2y$10$vlAaWkaiwADjXmCSf3.wUuA/eQiSvYk/hzJCH0vIn18nVvahtzGIy', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt38', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(477, 'ROHAAN AHMED', NULL, NULL, 0, 1, '$2y$10$B1Xt9536dz4g/8QBOVokheEQzEw8stcDppj5Zwh1V9NfUJGHvnE7C', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt39', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(478, 'RAHIM', NULL, NULL, 0, 1, '$2y$10$c0jceW6wgV1sbeKoFJzht.6BlPfXFvDcrVlFqC7sYWeq9wFtHBqx6', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt40', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(479, 'MUHAMMAD SAAD ULLAH', NULL, NULL, 0, 1, '$2y$10$7TC6xayeacLc/kGWIydasu8DkObPiOKP6cTS93sblHrrx5.hyonqO', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt41', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(480, 'ABDUL SAMAD KHAN', NULL, NULL, 0, 1, '$2y$10$0hGjtLO0bLE3mXBGewfD3.AQMjU0NdYsnaf7ELqEvqcScMms4LLeK', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt42', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(481, 'MUHAMMAD SHAHIYAR', NULL, NULL, 0, 1, '$2y$10$cgB7Np6Bkbyb3lDIW8h.zOed0mfEJlUNeqzpLSePmUCbmLSMwblRa', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt43', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(482, 'ZAIN NAWAZ', NULL, NULL, 0, 1, '$2y$10$6rmsmDT8qoOg2qmIJ0TLQushx/8r5OwWUdrGtOIz4wYaepvnsr016', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt44', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(483, 'QAZI MUHAMMAD ZAHEER', NULL, NULL, 0, 1, '$2y$10$PWKVmLwoSFxyBc22zrT5eOMDsHhqKVOpdjwLvzOSGnrgZ2zjvLX1m', 0, NULL, '2026-04-13 08:39:26', NULL, 1, NULL, 0, 'std202625mt45', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(484, 'MUHAMMAD IBRAHIM JAVED', NULL, NULL, 0, 1, '$2y$10$h1P0Vyh8Vj.o2qtJ6OVqjOgjgECWrWo/Tv8aEUHJ9zQ9QRX7PgN6C', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt46', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(485, 'HUZAIFA', NULL, NULL, 0, 1, '$2y$10$kjrRqAX6/F.DUToXbPzCTONQc9tTkwTqBlzCexAfLwRh7ThfuPyFy', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt47', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(486, 'MUHAMMAD HAMZA ULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$N.M6kv9NsBUHNG8oGz1dX.0MoGqdFkL40Ri8Iz/iekvrwKdhFZwOi', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt48', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(487, 'MUBBASHIR AHMED', NULL, NULL, 0, 1, '$2y$10$IhwXE6fuSS3UMiW3d.Y5Y.eUVg3cpljR11eSmqfwLChMSx6q5E2Zu', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt49', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(488, 'HASNAIN ARIF', NULL, NULL, 0, 1, '$2y$10$0.LCrmPF6ZBk66WAUHpPQOoLRk/LeF.TS0IWeq0YzlUCFo64AGK7u', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt50', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(489, 'SYED WASIL ALI', NULL, NULL, 0, 1, '$2y$10$NayOsD6e.qVPbh20ypTxIe519vIPnvhz2vSSbhE2juP0W4zhqxvMm', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt51', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(490, 'SYED TAQI HAIDER', NULL, NULL, 0, 1, '$2y$10$jDeE8QZBYpzbYcYVKWW9CuYku6WOBaUUqcy2B2YNRHm1jwkEb1CZ6', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt52', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(491, 'SUFYAN AHMED', NULL, NULL, 0, 1, '$2y$10$x5GzqFn5RnvIslwcehT7WunDQFBkaAsxkmeU./lq8MRv.5ql4rO2O', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt53', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(492, 'ABDUL AZIZ QURESHI', NULL, NULL, 0, 1, '$2y$10$XaGK7hT0Xs9ME4uC2rFNfubt3JbRUnJAbRybydpEfWfLyGHKUaY7e', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt54', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(493, 'KASHAN', NULL, NULL, 0, 1, '$2y$10$nNdXGSi.hM8jRibANBDT2ueQQZ0DbKzrWW/ki.kdXeP9zZe5gaxJe', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt55', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(494, 'MUHAMMMAD OVAIS', NULL, NULL, 0, 1, '$2y$10$/WSG5ZB747yawFOJXKqxzeCuXLk8DmEmYbtnS1fUaZEMkX1MXHYPK', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt56', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(495, 'MUHAMMAD HUMAIR', NULL, NULL, 0, 1, '$2y$10$nKeX7UfnnKQlBF1WuL29CudjoaoFUw2kPABJ797r4hc1szmlGt0Z6', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt57', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(496, 'MUHAMMAD ANNAS AHMED', NULL, NULL, 0, 1, '$2y$10$G8YT/xbeiP/lR9k.2qHY9u5/45wJ3Z9WylEq5E8JFdA8Xma0qq/sW', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt58', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(497, 'SYED YAHYAH ABDUL REHMAN', NULL, NULL, 0, 1, '$2y$10$hE.gngXWy0P.ocrSQsqcdeMFvvSOpiBdWfUH2bpIUfnehgzyU4wWe', 0, NULL, '2026-04-13 08:39:27', NULL, 1, NULL, 0, 'std202625mt59', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(498, 'MUHAMMAD WASIF', NULL, NULL, 0, 1, '$2y$10$blDxBtDJlKk2rCGntvNE3OOqaz0b1gZuWnjEbfxGzoLgiOTNKSuPC', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt60', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(499, 'MUHAMMAD UMER', NULL, NULL, 0, 1, '$2y$10$4OC/pVCB99JdUHLthwq6.uSuRyQ61qB.tibp6yxTZ6xg4OZe1I9vu', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt61', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(500, 'ABDUL REHMAN', NULL, NULL, 0, 1, '$2y$10$5Dhr6w5E1HX/iRO3P5z8oO.0TUgmvw2uw0Z9ux5.gGWuv6VELNVdq', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt62', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(501, 'RAZI AHMED', NULL, NULL, 0, 1, '$2y$10$qhl1Q1wzRYxSdISgD/CksOy1sIDIWBe7UYOejEEXom43.gfjwjHCi', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt63', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(502, 'MUHAMMAD TALHA JAMIL', NULL, NULL, 0, 1, '$2y$10$4erfEeVitd5bfd.PO4ROAetuQvuswjMTeN/iXMy1Z/MWJp03bgcxa', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt64', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(503, 'MUHAMMAD SHAYAN', NULL, NULL, 0, 1, '$2y$10$eUznv1216RttX5rdaOW5ce3mcyHOdZjARiHkjk9m9etscs.v72gGO', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt65', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(504, 'ABDUL RAHMAN', NULL, NULL, 0, 1, '$2y$10$Dd6jL91PWliP3H8hwDFDfOGlvVjwqLm7M18NGRB3sakQTHYMJfSF.', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt66', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(505, 'MUHAMMAD ALI', NULL, NULL, 0, 1, '$2y$10$Z5UIwcCAzlsmWGJqif72g.qRNGTUjuzQ4l2jLrNKaFJWwEHyyzqJO', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt67', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(506, 'MUHAMMAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$8sMjbMrzh8xCYGSyD02XZOqoMyy.CafO1MZH4pgzH5gIGsfwYLctO', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt68', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(507, 'MUHAMMAD AYAN KHAN QHOURI', NULL, NULL, 0, 1, '$2y$10$QJS6f.S9rVzvAwzk5ABS0uFC9Hxuq.WwuuON1evz8mjJ3TkbJLKq2', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt69', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(508, 'MUHAMMAD MUSAB AHSAN', NULL, NULL, 0, 1, '$2y$10$u6OvnQZzfb2rVvq7Zl3wPed8mFjJeYZBWtcoBXi3aMdeRxMjr8Z7S', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt70', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(509, 'SANAULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$t6WsJ6vgeKR0vbBGuLLBDOG1rHxhPaHLNqSblLYWVaPX8gzXFUHF6', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt71', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(510, 'MAAZ UR REHMAN', NULL, NULL, 0, 1, '$2y$10$iOCgWcKMrEA4K19XG3aUrelPzDbphdTZReVH/uO5T4K6Ab4ZexsGK', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt72', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL);
INSERT INTO `users` (`id`, `name`, `slug`, `email`, `credits`, `institution_id`, `password`, `blocked`, `suspension_reason`, `created_at`, `otp`, `is_verified`, `otp_generated_at`, `reputation`, `username`, `verification_token`, `role`, `base_salary`, `department_id`, `technology_id`, `is_demo`, `permissions`, `two_factor_secret`, `two_factor_enabled`, `phone`, `bio`, `cnic`, `joining_date`, `gender`, `dob`, `designation`, `employment_type`, `bank_account`, `emergency_contact`, `subjects`, `qualifications`, `address`, `profile_photo`) VALUES
(511, 'AYAN', NULL, NULL, 0, 1, '$2y$10$ptYbthadH5pSY0iWJ663q.jQnFxsYa9aHwOFqAHtkuxPUfsZp9JEq', 0, NULL, '2026-04-13 08:39:28', NULL, 1, NULL, 0, 'std202625mt73', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(512, 'DANISH', NULL, NULL, 0, 1, '$2y$10$J4siMl5sDcjqgMuZFSnnsON3lOo63Tmp4EXOoXbYP8otIq0A.I89K', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt74', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(513, 'MUHAMMAD AASHIR', NULL, NULL, 0, 1, '$2y$10$sIZvLWK6GFW4UMlBuZUScuBkPsMXTHk7nMi747oTl.Gg.WTWNj64C', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt75', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(514, 'MUHAMMAD ASHIR', NULL, NULL, 0, 1, '$2y$10$d9ei5/9b6HqNh36418usIO9xlC3oFEmASIf7jpZa/zQxKusigB6s2', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt76', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(515, 'MUHAMMAD HURAIM', NULL, NULL, 0, 1, '$2y$10$IsPjpzWY21WbOrd0r1B0/OmGm4N0CYz7zQq6ImRijOEZzSnMEYZJS', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt77', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(516, 'MUHAMMAD YASEEN', NULL, NULL, 0, 1, '$2y$10$tOEpyhGUOvnTrlTFpS/JDO5C9xUN5QKBA.JmNkBZHSuZ84fbgkMdK', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt79', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(517, 'MUHAMMAD BILAL KHAN', NULL, NULL, 0, 1, '$2y$10$GTEMZgFaIo2LdUizrvwC8eu5SyOtB4zIJ1zRcR32Nb2qFwLWdzLi6', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt80', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(518, 'MUHAMMAD UMER', NULL, NULL, 0, 1, '$2y$10$DqEr3UTaP/gBlA9ZGMMP6Ov2SpQzDR522BUQ4uZsWlSmA5sVdWE7a', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt81', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(519, 'MUHAMMAD RASHID', NULL, NULL, 0, 1, '$2y$10$ufmnLEVM99DBxLHheCKTmuUJtrPit1SrLPfk/EJwEIC096oFrVTf2', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt82', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(520, 'MUHAMMAD SHAHJEE KHAN', NULL, NULL, 0, 1, '$2y$10$91XSMlT4UzbT00auiTNn6ek51DnJKfT8EvJ6.R0CNKp/n4rXY.WAi', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt83', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(521, 'MUHAMMAD QASEEM RAJPUT', NULL, NULL, 0, 1, '$2y$10$LvnefQxJBw2k/yXXzSE9WOmJPeYlulfi9/v.X5OrUpfwks7iHRp7C', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt84', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(522, 'MUHAMMAD ZOHAIB', NULL, NULL, 0, 1, '$2y$10$tKKqehX2wvkNF7dqm2XIA.X0Lpf3ExzaMXWGWZ/VSOzg4f.g1Gli.', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt85', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(523, 'SYED MEHSAN ZAIDI', NULL, NULL, 0, 1, '$2y$10$pLSdK2wpqNpXzzbBDTDvyefrk/Jc.G5sU3uiG35zVOtgujzK.19hm', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt86', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(524, 'SHEIKH ABDULLAH', NULL, NULL, 0, 1, '$2y$10$beLM1l83UD10rrcxnZekT.f4qYjNYaP98.joTq8vPdg4zO1Vvjfna', 0, NULL, '2026-04-13 08:39:29', NULL, 1, NULL, 0, 'std202625mt87', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(525, 'MUHAMMAD SUBHAN KHAN', NULL, NULL, 0, 1, '$2y$10$AJa8iIWsBnVc4UcYx4Kyv.Nv.vAS2qQ8ECVsJr2IzuCAkD/DFuZNa', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt88', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(526, 'ANAS', NULL, NULL, 0, 1, '$2y$10$NMDcVLjl7Is6BCkFDISMY.b5P9LV29WQyPuNrx.63DjQoMjxZ.3ta', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt89', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(527, 'MUHAMMAD MURSALEEN', NULL, NULL, 0, 1, '$2y$10$HeLn.PW1jZ8kp2OCs/5gquSsRYpFlS83jxsgP0I/izPqxf33yCDke', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt90', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(528, 'MUHAMMAD ALI', NULL, NULL, 0, 1, '$2y$10$F0Ragfwux6FrUvA..T7RWedEUlN1P6pu5OwuYdEyve3U1iRzGsM5i', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt91', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(529, 'SYED MOHSIN ALI', NULL, NULL, 0, 1, '$2y$10$dWvKseIX1.f2rq0k0m5My.W/KlseiI5zNLYN2CJeAt5qRfO4PxMLS', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt92', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(530, 'ABDUL HADI', NULL, NULL, 0, 1, '$2y$10$yI45oBcO9ONyoP4P7do81.eEG67oSZ6aC5k3ZGJUyxnMuF0rnvvgu', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt93', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(531, 'MUHAMMAD AMMAD', NULL, NULL, 0, 1, '$2y$10$teb85/7zjVUYBDethoPIHef18rxI/QWcGE4ZkwJqVh64UnyI.xjzG', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt94', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(532, 'ABDULLAH ARSHAD', NULL, NULL, 0, 1, '$2y$10$DMgOYoooul5xtgY7h/66neiiCmB7VFpT721fe3S5B5kfCyQ3VOV8q', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt95', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(533, 'HASAN AHMED QURESHI', NULL, NULL, 0, 1, '$2y$10$nPJUmE3j8bl3Hrw0yovGSei6nfUE5QTU27mgXmDJXupEnPn.RGwNK', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt96', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(534, 'ASHADULLAH', NULL, NULL, 0, 1, '$2y$10$nUN0y.rsxTDV/I7tDoikrOK5LwFXRyf3tyikCCvjo.NMoNo.eNcrK', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt97', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(535, 'ZOHAIB ALI', NULL, NULL, 0, 1, '$2y$10$.YT.nql2zddw08wZUuQqu.c2crLZTLnyVnKqW2vZzofRBDOM7zCBq', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt99', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(536, 'MUHAMMAD OWAIS KHAN', NULL, NULL, 0, 1, '$2y$10$De6.ogsQDLz4icpQ34RWqemaRLooqQ.VfmLnltzTAVHZmWVJ64M2i', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt100', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(537, 'MUHAMMAD NAWAZ KHAN', NULL, NULL, 0, 1, '$2y$10$ceQc1dXDnsUEfaVTB88ES.5Ftx63geNXf71YfiI.aLYL4javQzTTO', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt101', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(538, 'MUHAMMAD BASIM', NULL, NULL, 0, 1, '$2y$10$dgoxH410wYjqC1Lwj3PKB.tBON87lY6SxHBtchpUjAIfsswlYHReK', 0, NULL, '2026-04-13 08:39:30', NULL, 1, NULL, 0, 'std202625mt102', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(539, 'MUHAMMAD WASIF SHAHZAD', NULL, NULL, 0, 1, '$2y$10$ab09.fdhVZAB6uVExNIraOyLJqqGtzCvLkMpRWKxbd.YWPELs6Lru', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt103', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(540, 'KHUZAIMA AHMED', NULL, NULL, 0, 1, '$2y$10$olXJzOOW88NoEnQJs0QKCONSxSWheimbsEYk4gjo1FzA1N.0q4F7.', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt104', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(541, 'MUHAMMAD SHAKIR', NULL, NULL, 0, 1, '$2y$10$y4PXrwCVWRT5vj7Pmfbp6eM/TXNMAfVF8MPIB5WU7ZqVE4gtmFYEu', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt105', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(542, 'MUHAMMAD USMAN SHAIKH', NULL, NULL, 0, 1, '$2y$10$.VXKA53y5NAdXQQpCmXkK.KTenAw7W4qzQJihfGIWQodvkgthbUh2', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt106', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(543, 'UZAIR HUSSAIN', NULL, NULL, 0, 1, '$2y$10$kQk5SYRaQOu3y23.AXhzeuI5O45dL0DvHNP1cvlTZHjbW3J9bQGCi', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt107', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(544, 'MUHAMMAD AHMER', NULL, NULL, 0, 1, '$2y$10$ja7VAQeUwoaJKAw2I6ih2uebLeBMJPtef2KHTtIgOs7kT8A5kS5f2', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt108', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(545, 'MUHAMMAD SAAD ALI', NULL, NULL, 0, 1, '$2y$10$EupzR.O/hoKKVAFRl4kCaOcBsj3BvnkHRNdeJAUtH7aA8J0Zika/a', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt109', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(546, 'MUHAMMAD HASSAM NIYAZ', NULL, NULL, 0, 1, '$2y$10$YuN0NDW2NRv58XfP9.xDjeAYu9pWpTB9qSgFFkJKzpdUr.eZ2iOyW', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt110', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(547, 'MUHAMMAD SHAHZAIB', NULL, NULL, 0, 1, '$2y$10$Ndioq2Mu6tt02P0yaX74d.FjA/G2Ggo0pcdkJFXxHha3TkyREqKb2', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt111', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(548, 'ABDUL HANNAN', NULL, NULL, 0, 1, '$2y$10$cuvrxw29KQnNuJ3ABgSu3uFb1H4/ZcmAF0Rqef6h3dfCbMte.7UQG', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt112', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(549, 'MUHAMMAD ZAID SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$7MpmACloANxOixmGCylS0OuT1veqp5xH/yJUroxeoYmlTqDy60Uoq', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt113', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(550, 'ABDUL REHMAN QURESHI', NULL, NULL, 0, 1, '$2y$10$xZKia9KUny8b3f0vL45HputY5XRIe.R5xmh7cMk.hES82sqvC4y7S', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt114', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(551, 'MUHAMMAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$yDbGHmrjSNfnPEF/KYip5uG08dv8U8fw2ffddG2P/qhBDyyic7w8i', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt115', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(552, 'FAIZAN ALI', NULL, NULL, 0, 1, '$2y$10$.voJmMP3bwodvxbQDmG.8emR.JWi4EpCfI26wEjCBf.L8L64nkPTe', 0, NULL, '2026-04-13 08:39:31', NULL, 1, NULL, 0, 'std202625mt116', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(553, 'MEHMOOD ALI', NULL, NULL, 0, 1, '$2y$10$J1.sKLu6PJT7Q3UmJRG2GOko4SLKH5HAOfOSeXi1xxta9iFehZZO.', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt117', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(554, 'MUHAMMAD NABEEL KHAN', NULL, NULL, 0, 1, '$2y$10$sRXU4/iRBGXG9kih/Z.TMexZUPNH6kDLhotmWd5RqGAKCOi1Ul9si', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt118', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(555, 'MUDASSAR AHMED', NULL, NULL, 0, 1, '$2y$10$yrO2zfdm7ImiijJyYrjPZeskYfel4Emx5MVspeL5bcLzueMusWDE2', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt119', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(556, 'HUBAIB', NULL, NULL, 0, 1, '$2y$10$ZUTXnecsNybS5dVVC45MI.3OfifDggzZ6PQBSi4oLt9ABsIwMl.sK', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt120', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(557, 'DANIYAL', NULL, NULL, 0, 1, '$2y$10$YxUhtlFPJG5sqLQcFpy./.dLwip20FTp6pMmjc2VB5EVOVeP5fPYK', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt121', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(558, 'MUHAMMAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$B5qgpzvX9CgIDRwakMkeIu6iowD0a6jScz9koP5CL2XX48V6GsrWq', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt122', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(559, 'ABDUL RAFAY', NULL, NULL, 0, 1, '$2y$10$xAd2e7XCrO9ZGNMif4Ecr.OTm3yWZ0w5Z5Dkn2AX3g4dZ69B9nWt2', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt123', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(560, 'MUHAMMAD SIKANDER ALI', NULL, NULL, 0, 1, '$2y$10$bL7lX.mbdCX472x7El9/k.q8YCa/4dVsNPXFyvtvuTHY6o7zZTIMG', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt132', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(561, 'MUHAMMAD MIR HAMZA', NULL, NULL, 0, 1, '$2y$10$yOq5pa4TkadAycriMh8vfeJ5dSET19mw7qLvKTNS7Gk/.N0YYysPW', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625mt141', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(562, 'ABDUL MUBDEE KAZI', NULL, NULL, 0, 1, '$2y$10$HqIGxprZ9dvG9BK30wb8XOaPfc2s9i1uLYWJ8Sz4d25/SlXj4qO/u', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625emt01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(563, 'MUHAMMAD RAZA', NULL, NULL, 0, 1, '$2y$10$.KvS0UE4AfMmm4mzjmPSEuekOedAZjkfX5oE4CkGTIV6ZJnIdvBMG', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625emt02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(564, 'FARHAJ ALI', NULL, NULL, 0, 1, '$2y$10$DWbAdUSNI3YBJu8hUMXPz.lkv7JKwwiTzhVXizraikgQvNsfwSId.', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625emt03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(565, 'MUHAMMAD ZAID NAEEM NADEEM', NULL, NULL, 0, 1, '$2y$10$yE/RpscH0AaU017R2fSjFezDRMGeseMpBvZO4kn.Rh9loUn1KbNKS', 0, NULL, '2026-04-13 08:39:32', NULL, 1, NULL, 0, 'std202625emt05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(566, 'MUHAMMAD USMAN SHAIKH', NULL, NULL, 0, 1, '$2y$10$e4fH/VK9JbLa/mBhVFr/QOi3ZzSDETK.6jTlU5iL8R1t6f8q3nXbO', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(567, 'MUHAMMAD AMAAN KHAN', NULL, NULL, 0, 1, '$2y$10$rREOCMNDvhTLy5uA3s9OHuqjjcrJYH6O6OMJNG0aQQ9Ts2ro/B3Be', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(568, 'MUHAMMAD FAHAD', NULL, NULL, 0, 1, '$2y$10$uCr2VxMXIVKeH.d8SHtK9Osz899O8Rd82gGJkN4w7Dgf53RsH0INW', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(569, 'SHERAZ', NULL, NULL, 0, 1, '$2y$10$Lq32I6JI20WajciJW5wc3u/MfNU/PAOV1gbtxyEUNdHxD1hTn3azu', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(570, 'SARJEEL IKRAM', NULL, NULL, 0, 1, '$2y$10$8lYeAUkwNNz127CYJ.AHFO3vGMhow4gfylS.Si7Lp4yWazu5/JkEi', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(571, 'SHAYAN ULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$UW9DjvPahPMYaXSfq0YCO.fNfV/QooRfst8cpT2M/n3pIk1ghADGO', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(572, 'MUHAMMAD ASHAL', NULL, NULL, 0, 1, '$2y$10$.E9qkbOICcLgiMd5nrgRleufCmfXd/k1Cyvffh.8HX8ILbYQVVCtW', 0, NULL, '2026-04-13 08:39:33', NULL, 1, NULL, 0, 'std202625emt13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(573, 'SYED ABID ALI', NULL, NULL, 0, 1, '$2y$10$HKPadtwawNEsoo6fClY9b.1AauQSSs8LJwFcQot5aHrHvqyAAiGkW', 0, NULL, '2026-04-13 08:43:13', NULL, 1, NULL, 0, 'std202625ct01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(574, 'BILAL REHMAN', NULL, NULL, 0, 1, '$2y$10$0oBmVm32Wz9g1IgGOcgEHelzKNe/B9KoiC7FTnFXvdgDuaN8cL9C.', 0, NULL, '2026-04-13 08:43:14', NULL, 1, NULL, 0, 'std202625ct02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(575, 'MUHAMMAD MINHAR ALAM', NULL, NULL, 0, 1, '$2y$10$v1u8ZjHNKaQWWXW.Vjz9k.0A2v39RvUsx0v5lR9cQt8u4VfIDa7Yu', 0, NULL, '2026-04-13 08:43:14', NULL, 1, NULL, 0, 'std202625ct03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(576, 'ABDUL HADI', NULL, NULL, 0, 1, '$2y$10$lmLOhH.JIl42Up6QFy5Puu1wzGwiagR0vh6vKMXJM5F3LBJtHWOO2', 0, NULL, '2026-04-13 08:43:14', NULL, 1, NULL, 0, 'std202625ct04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(577, 'SAMAR ABBAS', NULL, NULL, 0, 1, '$2y$10$3TeiP6pxNMCQVAc2ssmB.uEV/cqJQgmrnSDtzk.zUl5vGbUEhy5Eq', 0, NULL, '2026-04-13 08:43:14', NULL, 1, NULL, 0, 'std202625ct05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(578, 'ISMAIL NAWAZ', NULL, NULL, 0, 1, '$2y$10$LkY5MUE0.t6E89IHxZ0YI.P56lPFKijBv4pgh5C7X8Pra3yYnvUGK', 0, NULL, '2026-04-13 08:43:14', NULL, 1, NULL, 0, 'std202625ct06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(579, 'NASAR AHMED SIDDIQUE', NULL, NULL, 0, 1, '$2y$10$0S4Rc580PO7ATWf.XhvOmeHtuSWbK2rhOeI3OT3p9xFdI3oLqbiIS', 0, NULL, '2026-04-13 08:43:15', NULL, 1, NULL, 0, 'std202625ct07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(580, 'UZAIR KHAN', NULL, NULL, 0, 1, '$2y$10$Q8.Q8KL00TfWYYXXyZbmB./6M0OA64dJRdu6FII9f/h2tYs3r8OUi', 0, NULL, '2026-04-13 08:43:15', NULL, 1, NULL, 0, 'std202625ct08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(581, 'ABDULLAH BIN SOHAIL', NULL, NULL, 0, 1, '$2y$10$awTpoL6wjLVpzdJIFAxMG.LU4tPqQ7J7.6nlOnYuly3Gtt5f1R.OC', 0, NULL, '2026-04-13 08:43:15', NULL, 1, NULL, 0, 'std202625ct09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(582, 'MUHAMMAD AHMED', NULL, NULL, 0, 1, '$2y$10$OoMjzLrE4S5pawxyMAcc7.Q0NZKoMHHsDfq15vqGpcWEDWYtc8yP.', 0, NULL, '2026-04-13 08:43:15', NULL, 1, NULL, 0, 'std202625ct10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(583, 'ABDUL MOIZ', NULL, NULL, 0, 1, '$2y$10$..t9VbO84IAkQ95pAhFwjuwnghGBVUiaUPUkiUJTjZL2EUDJYuRB.', 0, NULL, '2026-04-13 08:43:15', NULL, 1, NULL, 0, 'std202625ct11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(584, 'SYED SOHAIB HUSSAIN', NULL, NULL, 0, 1, '$2y$10$hy.6ZmP2OrHazfMGF.uFwuqfNEPLX4D2au4bNilwIdEhkTMw6v2Ha', 0, NULL, '2026-04-13 08:43:16', NULL, 1, NULL, 0, 'std202625ct12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(585, 'FAIZAN NAZEER', NULL, NULL, 0, 1, '$2y$10$vCQCksagFx8tAXlANFddt.XejWPUrlTqi1Ma2y0ClgC70AfnGDXhu', 0, NULL, '2026-04-13 08:43:16', NULL, 1, NULL, 0, 'std202625ct13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(586, 'EBAD ALI', NULL, NULL, 0, 1, '$2y$10$oYWwnN7Ao6uXAREm73O8ZuifkdD.HyifKNhzzqarMsnrYQgOeV9FO', 0, NULL, '2026-04-13 08:43:16', NULL, 1, NULL, 0, 'std202625ct14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(587, 'SYED MUHAMMAD AHMED', NULL, NULL, 0, 1, '$2y$10$Br1m9FV3MGMRuQ1/l.I6E.ojk04dmP5fYLTvwV.22n1L20IQAqY46', 0, NULL, '2026-04-13 08:43:16', NULL, 1, NULL, 0, 'std202625ct15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(588, 'SYED MUHAMMAD UMAR', NULL, NULL, 0, 1, '$2y$10$mtpcSpe2rpZfjydr7a4Afey4.1h4YYDuuvQtwzYcxZRcAtLme534i', 0, NULL, '2026-04-13 08:43:16', NULL, 1, NULL, 0, 'std202625ct16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(589, 'HASSAN ALI', NULL, NULL, 0, 1, '$2y$10$VWZ/xxeCwe1tHkcJwNysxOrND3IhvNy8TqqVtR1Iwpgrvi3UU7SYa', 0, NULL, '2026-04-13 08:43:16', NULL, 1, NULL, 0, 'std202625ct17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(590, 'MUHAMMAD HASSAN', NULL, NULL, 0, 1, '$2y$10$i73CjPldmSKwdes7Rse1v.b/LP5qJ5SKnKjJOpVPOkQlLg04gOaDi', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(591, 'MUHAMMAD ZAIN', NULL, NULL, 0, 1, '$2y$10$eVYsnmjK7sCyAlmV6pfbp.X6w5BPSGCAoKvLEabHl3jReV1Eo13mW', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(592, 'MUHAMMAD HASNAIN', NULL, NULL, 0, 1, '$2y$10$333GT0r.TYtrCWCA4JYStezjnqfhfGC0jWwJYuZxqqhXmLh3cwrF.', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct20', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(593, 'ABUB KAR SADIQ', NULL, NULL, 0, 1, '$2y$10$vp7abD7fscFb2ChEx576ouR3XAwgHCSXbC9VRaaNzGNZxL5Ho3ueC', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct21', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(594, 'SAJAWAL WALI', NULL, NULL, 0, 1, '$2y$10$r2gAdDBILl/lIdACRl7zLub5hXfi5w2Z4v58W0ipF3CKl1bC5S0Le', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(595, 'SHAIKH MUHMMAD TALHA', NULL, NULL, 0, 1, '$2y$10$iib3ooFEWN0UsvqBRmqDWOR2TsipOV3ptr2IzvWGS0kTgkUJG9n6S', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(596, 'SAMEER UL HAQ', NULL, NULL, 0, 1, '$2y$10$hFu8qEcWCY1hYyaFvC5JaevHLWUjnwf04oOxB4vI.3i8jx5J1Xbte', 0, NULL, '2026-04-13 08:43:17', NULL, 1, NULL, 0, 'std202625ct24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(597, 'ZOHAIB HASSAN', NULL, NULL, 0, 1, '$2y$10$mIEKUZ0ogY4fU1qWqvhNJeqWOcwr6.tBYpHmr1wV4Enr1jlh7Xa86', 0, NULL, '2026-04-13 08:43:18', NULL, 1, NULL, 0, 'std202625ct25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(598, 'MUHAMMAD SHAYAN', NULL, NULL, 0, 1, '$2y$10$M6BNiVRtomGg7UVssLgfi.vHWHNVwtLBqdwxWW7i.8jN01tOFaSPa', 0, NULL, '2026-04-13 08:43:18', NULL, 1, NULL, 0, 'std202625ct26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(599, 'MUHAMMAD SAAD', NULL, NULL, 0, 1, '$2y$10$.XL6wm6kv9Q1ul7qCfbDn.4IvaiBxELalpP2oBkyqnU6D6chEWTLW', 0, NULL, '2026-04-13 08:43:18', NULL, 1, NULL, 0, 'std202625ct27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(600, 'ZUBAIR ARSHAD', NULL, NULL, 0, 1, '$2y$10$E0vOtP/hRMCurCq9/L5wleOOU2WD.asbeMtdQSU/nVYO/sYxnvuWK', 0, NULL, '2026-04-13 08:43:18', NULL, 1, NULL, 0, 'std202625ct28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(601, 'MUBASHIR SHAFIQ', NULL, NULL, 0, 1, '$2y$10$2Du/bVrYQBQe2skIuQ7N5e4R63q1BpRgbtLNjvFEDSrgHYHSwZPdW', 0, NULL, '2026-04-13 08:43:18', NULL, 1, NULL, 0, 'std202625ct29', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(602, 'UBAID ULLAH', NULL, NULL, 0, 1, '$2y$10$7c.HQBXGBDq4HrDV5y.ZU.OJw335.A1ywkujOVSaq2H5k1zPjMcO2', 0, NULL, '2026-04-13 08:43:18', NULL, 1, NULL, 0, 'std202625ct30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(603, 'SAMIULLAH', NULL, NULL, 0, 1, '$2y$10$GYuLwtl0NnIYAjKbPRFA9elw8pehqPcMdQZYzJ4m0K/SmNHxzIqSS', 0, NULL, '2026-04-13 08:43:19', NULL, 1, NULL, 0, 'std202625ect01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(604, 'HARIS', NULL, NULL, 0, 1, '$2y$10$qnoYruicZVQ.AQbIcTfDiO98EwhZrv5YFgEvVV2BI0dI6O4rf55ha', 0, NULL, '2026-04-13 08:43:19', NULL, 1, NULL, 0, 'std202625ect02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(605, 'SYED ABDUL AHAD', NULL, NULL, 0, 1, '$2y$10$YlwT.lVITYaW5oArN7nuDuxv9zqYUqTpXPTEl2Xm2HrYmI5UAnzrm', 0, NULL, '2026-04-13 08:43:19', NULL, 1, NULL, 0, 'std202625ect03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(606, 'MUHAMMAD TAHA', NULL, NULL, 0, 1, '$2y$10$CQNbABbZoRTABTXsXDBH9.KLGeFnMN9EtzA0CPmAVDROffExmsSpm', 0, NULL, '2026-04-13 08:47:49', NULL, 1, NULL, 0, 'std202625elt01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(607, 'DAYYAN KHAN SHERWANI', NULL, NULL, 0, 1, '$2y$10$6FCf3D6e3OUceYDTuqE6MuW5eWt3TAzUp5QFewC4MzTJ3L5eU9l9W', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(608, 'MUHAMMAD ABDUL RAFAY KHAN', NULL, NULL, 0, 1, '$2y$10$gi2eXflHyrVYsH6URrtTrOgpH93pwccro1f6M4H914/05CVwDS22u', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(609, 'MUHAMMAD HASEEB', NULL, NULL, 0, 1, '$2y$10$.JJjvR.dFcG5iXORi/x9J.f3IdhJ/8429/emLbiPoxv.lGk3liboK', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(610, 'TAHIR EAJAZ', NULL, NULL, 0, 1, '$2y$10$sdkANTPDQmM80EgaBeyjGulqAFwVONpRK3fXVQdo.gUEBfx0IoOC.', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(611, 'SHAIKH ABDUL WASAY ALI', NULL, NULL, 0, 1, '$2y$10$9WuBgWKCmJRYiYlnZ5J8ruYrobeLl3mU12Vsgdigadh4fiVC52lGG', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(612, 'HUZAIFA AHMED', NULL, NULL, 0, 1, '$2y$10$cyHBMREOBdKLBHb/xnX4C.IMRYnTR1e.ey43yur8PDfmvk6ePaj2K', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(613, 'MUHAMMAD UBAID', NULL, NULL, 0, 1, '$2y$10$0v/puhkfnHvQl7i5eNTBXOGmbbBALv.sGx6/OHIN3fVTliEHCbwuu', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(614, 'MUHAMMAD ARHAM ASGHAR', NULL, NULL, 0, 1, '$2y$10$vTKd4LlWip8AEIOWPJhdlO5Ksm4dTwC.CQ.TLQWQgMKVBUnzgDIR.', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(615, 'MUHAMMAD AMMAD NAEEM', NULL, NULL, 0, 1, '$2y$10$A3CLIxMPNGdk.dlfB2vgFO/eGcClj3lt3cIFS5q7UCRrVDFf7mEWe', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(616, 'SYED AHAD AHMED', NULL, NULL, 0, 1, '$2y$10$xiMtrF0RW0I2ofy.m1wvp.kDbZI0kOFtt7fJ7xS10LT33BA1ar29O', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(617, 'KHWAJA HASSAN ASKARI ANSARI', NULL, NULL, 0, 1, '$2y$10$yJrQn2ErxsbT6Zc6oD3HSeIkzGxJ8PPW/3uFFcd416K3HWCsrUEhO', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(618, 'SHAIKH ABBAS NADEEM', NULL, NULL, 0, 1, '$2y$10$wiO2.BAyR2PmJg807zNaxeaLizmEDRSEB969kWeEUdhUdp5nmpaFi', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(619, 'MUHAMMAD AYYAN', NULL, NULL, 0, 1, '$2y$10$.owSBpeOwox.lPmGR74AFebMrcosFAaRxr3m6yrg.deAX5DQGSzT2', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(620, 'AHMAD ALI', NULL, NULL, 0, 1, '$2y$10$MCGIT73pccnJesppgCpt4e6zNq54MT99kD4oGfuHEcbm72WBdWZxS', 0, NULL, '2026-04-13 08:47:50', NULL, 1, NULL, 0, 'std202625elt15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(621, 'ASADULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$0e9ZRG/P9/Gj5qtuFeXDg.VbmZ.fd/js1QvodvY6TO0Aj6Zh1V7Vi', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(622, 'MUHAMMAD HUZAIFA', NULL, NULL, 0, 1, '$2y$10$wSgUdXHwtoRduGzYU3NDY.TLY8dVp600toFRXbxY1uJi1PXeaHHh.', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(623, 'MUHAMMAD AHMED', NULL, NULL, 0, 1, '$2y$10$9kXOPvCwOBcGXZDu.YxXOOnPIjkfnssHrTvxxcPU8t/UWTr86XDfS', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(624, 'SHAN ALI', NULL, NULL, 0, 1, '$2y$10$dUlDclPkgzElWpmkrWyB8eCuNiuWvotl.8eW0WWt9n4dRZijTyzoG', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(625, 'MUHAMMAD ARSHIYAN', NULL, NULL, 0, 1, '$2y$10$9Y85rUL7liJC83GPbTwH6u0i3Wn2iJH/At68/17AhMm4pEt.fTKwq', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt20', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(626, 'KHURRAM SHAHZAD', NULL, NULL, 0, 1, '$2y$10$0p3L0gxQNelTXEYFb08Y3OgBeKWumd4ml5bXqPvTeLqeXd9auf4EW', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt21', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(627, 'SYED MUHAMMAD ASKARI NAQUI', NULL, NULL, 0, 1, '$2y$10$JQVXt6DIyh2y2EeChv7TxeD6sM.AEslgzIcUfFezjhQytmhAl6o62', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(628, 'MUHAMMAD NAVEED', NULL, NULL, 0, 1, '$2y$10$eKf8QoWHE4EwsUZzQXnjUetScNPm4SLYcAW1eWR5SQSGtOZJ1alX2', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(629, 'QATEEF', NULL, NULL, 0, 1, '$2y$10$6S/dek9c5iD8t99yg.RdE.ftO4rNONLWstg7tnnMIH29jdUe4L0Eu', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(630, 'MUHAMMAD HASSAN WALI', NULL, NULL, 0, 1, '$2y$10$3fimp3AcNBtt4XJpQyC4xO4xSatgbYJwtco6Sejl6YT0NqKqBHBJW', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(631, 'MUHAMMAD SHUREM', NULL, NULL, 0, 1, '$2y$10$Q6tf7GBcE50FOUsZxI9dxeP0AMwErH3UDSdOUyS4Tvswb9DF.QCMa', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(632, 'HADID BIN NOUSHIR', NULL, NULL, 0, 1, '$2y$10$Fa78BFufX/f5fLKTWd8C7e2gEzXDWav9X7YElCqYoMo9sqig/kvmu', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(633, 'MUHAMMAD SALMAN KHAN', NULL, NULL, 0, 1, '$2y$10$DCbGNdOzfRh8fD71xbt8xeEev0YWRPhtJLkkiOWr9Cf.svmsTCO1C', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(634, 'MUHAMMAD MUSTAFA', NULL, NULL, 0, 1, '$2y$10$N4szQE4UhrZ74UakhsDg0O/Ty.P67CsX7BaaxKHAB9p3A0FpdQ8yu', 0, NULL, '2026-04-13 08:47:51', NULL, 1, NULL, 0, 'std202625elt30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(635, 'MUHAMMAD FASIH', NULL, NULL, 0, 1, '$2y$10$s1X3U8j7Y6XUxKGnyDFlk.j2r9ZZaX7iOKKmJDIP78QV6z9LwTOc2', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt31', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(636, 'AYAN ALI', NULL, NULL, 0, 1, '$2y$10$xGFuKeIMSNzFKfPHY.PePutwmPdxhFOzupOW.baSBGSlqSo.YmB9q', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt32', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(637, 'SYED UMAIR HUSSAIN', NULL, NULL, 0, 1, '$2y$10$l0fb.SM.PzDIeKybRymNpef6Xp26oCfDEEpW/Cldm/lq1KWJ26rFS', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt33', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(638, 'SYED MUHAMMAD FAIZAN ALI SHAH', NULL, NULL, 0, 1, '$2y$10$jnZpTL03W1rDBeuy0aE5C.NIi/XlR90PO48wuywiCGJhh5X6bisDC', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt34', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(639, 'SHOAIB AHMED', NULL, NULL, 0, 1, '$2y$10$0pIID.k/N6BBSKxXrIc2z.07Zkm.qWDCUHxJn42VbosxLTFMJGNwq', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt35', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(640, 'USMAN RAZA', NULL, NULL, 0, 1, '$2y$10$3ANkOc3kAsuSpXT.cXqSqu/zb8ZANYM/867ds.RcZ.svtJlNEeUou', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt36', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(641, 'ASHER ALI', NULL, NULL, 0, 1, '$2y$10$EiuvWjwP8hfO28xRPWgfJOOAqxa5tztN4m2s.NYvdFIjPrZHRfte6', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt37', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(642, 'DANIYAL KHAN', NULL, NULL, 0, 1, '$2y$10$xWvTEk/gsZpPzWn07GtSKeHqPn1Cs2VcrO4Wb.EgxT3.EDAjrVoT.', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625elt38', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(643, 'MUHAMMAD ASKARI', NULL, NULL, 0, 1, '$2y$10$kmL1Va6BuHXAF.Pa.mxOOOzjFD/jbsfyU2fu00oePVYfJ30ItGwTC', 0, NULL, '2026-04-13 08:47:52', NULL, 1, NULL, 0, 'std202625eelt01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(644, 'MUHAMMAD ASIM', NULL, NULL, 0, 1, '$2y$10$VT4YM7p30EtPk89yN0fr/eW6Wd6kQUN4gN1Lj34807OCFuJPLosg6', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(645, 'SYED SUMAIR JAVAID', NULL, NULL, 0, 1, '$2y$10$pj14ztT7TuHMvbbCKlohDer/VIVYldjEWfDLk3zO/zYtwlr2GPfaS', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(646, 'MUHAMMAD MOHSIN', NULL, NULL, 0, 1, '$2y$10$9XUU4XZDfu3WvdSzfrGqJe1taVC97.D5hkA94G2dq5d8poDYlJFUq', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(647, 'USMAN', NULL, NULL, 0, 1, '$2y$10$6Ej8wBe23j1UPprEfhfvHePzbwLNNBXNlBIutRWYO4mjDMgeMPSO.', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(648, 'MUHAMMAD ZOHAIB IQBAL', NULL, NULL, 0, 1, '$2y$10$B2mAZYw0pcH8R3uzO7WY0el9.gJciy5sga1M.NIxYY0mkzMYG3FP.', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(649, 'GHULAM MUSTAFA KHAN LODHI', NULL, NULL, 0, 1, '$2y$10$NIP70ajdnpRECzn.oYWxFe9mV/v4GMdihjq.6GBeuPoaWeWMAQXZe', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(650, 'MUHAMMAD AHMED', NULL, NULL, 0, 1, '$2y$10$xrhnxZbERNqxpbO.1An2V.5KLzVBZt.KrkVNXaFenQ1Gk5tQws98G', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(651, 'MUHAMMAD BILAL', NULL, NULL, 0, 1, '$2y$10$R0mRqkBlmgukkzgqA1S3le/9SVMV4F2NSE.o/rI.kcDlXEJ7BqnWu', 0, NULL, '2026-04-13 08:51:01', NULL, 1, NULL, 0, 'std202625rac08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(652, 'IZHAN SHAH', NULL, NULL, 0, 1, '$2y$10$gGFAje50zguR8y7wgr4K3uR00/HtCdj1VWk9R1ebTcU3Ld/hRsnJe', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(653, 'ABDUL BASIT HUSSAIN', NULL, NULL, 0, 1, '$2y$10$kaU4mF4cCilkJlXv5b2U7evbgoD2qhLmoL3w2Ag99QYVbkecClydC', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(654, 'MUHAMMAD SAAD KHAN', NULL, NULL, 0, 1, '$2y$10$/jbR8lk4MtTay0CTrwgLoeA2x8fXe6q.nKk3NSEuqo35OTCNpgRPO', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(655, 'ANEES UR REHMAN CHOHAN', NULL, NULL, 0, 1, '$2y$10$GESV.x7N4IxQUZwF3M3NxOaM46OsIX5wqgTxxX7y6Yoy/HxeyuNAy', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(656, 'SUFIYAN SHAHID', NULL, NULL, 0, 1, '$2y$10$FQt6mEvB./Zdh9c7OTucMuR48euCdrW0mILOLlxzfIEbraLevDAm.', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(657, 'MUHAMMAD ANUS', NULL, NULL, 0, 1, '$2y$10$kQHQ6o8hIN23aW3EqPWvM.GKEaw3SrTZ8lHmTA0iWPzbrFIJE/2ue', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(658, 'MUHAMMAD AHMED SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$Lm6up2Ns3FEowjDci2XQU.lpyTeFjmirYM3BOzvwyEuvl5xwwK.gC', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(659, 'HASSAN ALI', NULL, NULL, 0, 1, '$2y$10$FLPcNTU10lq11Ni4FOpvF.TzIU0B7EhrWuNai02CqTLVLS6hrYcdG', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(660, 'ABDUL REHMAN', NULL, NULL, 0, 1, '$2y$10$7/f1E0TYlk0HWvgnTGfOY.y06y1EFZTuL13wVOpL1LZGlK1ruxbEq', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(661, 'ABDUL MOEED', NULL, NULL, 0, 1, '$2y$10$OH0L.tHnOcStQ9GcLquwYeSOoKAhkrEDwF32IGWojywHzWCY9Uuzm', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(662, 'MATEE ULLAH', NULL, NULL, 0, 1, '$2y$10$EZkFKCMhBcMajPPqxdLy1eOt23CPuEPyHY66rCvw9iBLjo79f2xca', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(663, 'AL-FAHAD TARIQ KHAN', NULL, NULL, 0, 1, '$2y$10$4Yz42aYwSI/EatVUUrAd2.U/iYw1tvAAfq6d/aUy1FxX7SbK1BF1y', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac20', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(664, 'MUHAMMAD SAIM', NULL, NULL, 0, 1, '$2y$10$5ztms3p8ndxKXSJ6B5goaeWyDdAvgYsP.xs40l/MQrjYAcO5OQP4S', 0, NULL, '2026-04-13 08:51:02', NULL, 1, NULL, 0, 'std202625rac21', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL);
INSERT INTO `users` (`id`, `name`, `slug`, `email`, `credits`, `institution_id`, `password`, `blocked`, `suspension_reason`, `created_at`, `otp`, `is_verified`, `otp_generated_at`, `reputation`, `username`, `verification_token`, `role`, `base_salary`, `department_id`, `technology_id`, `is_demo`, `permissions`, `two_factor_secret`, `two_factor_enabled`, `phone`, `bio`, `cnic`, `joining_date`, `gender`, `dob`, `designation`, `employment_type`, `bank_account`, `emergency_contact`, `subjects`, `qualifications`, `address`, `profile_photo`) VALUES
(665, 'MUHAMMAD MURTAZA ABBAS', NULL, NULL, 0, 1, '$2y$10$QE2jobxQZsG3i0LSD0HxkO16MYh47rMIaNmqnYENKNgNXBWyquKU.', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(666, 'ISRAR AHMED', NULL, NULL, 0, 1, '$2y$10$O1RepTTLxcBatw70J4uUTeZH0LXITql2/Xd1uQF5/w6yKupNwVxnu', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(667, 'MUHAMMAD ZAHID', NULL, NULL, 0, 1, '$2y$10$nQWsmrSlYSOft31OBhiJCe9kfEMKjetELNmY32ZeF5QGcpES3di8u', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(668, 'MUHAMMAD ARHAM SALMAN', NULL, NULL, 0, 1, '$2y$10$UWlLPhVmE3uqN8kN0f7pRu3DoW5f5zE9noz5f60VbaRkCKbph8kzy', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(669, 'MUHAMMAD SAWLLAH', NULL, NULL, 0, 1, '$2y$10$BJwY85.o.JGOCLgTE4OGxumXSZFZtcT1Vyc7RFYB4huzQsaSRYd1O', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(670, 'MUHAMMAD HASHIR KHAN', NULL, NULL, 0, 1, '$2y$10$5kNZqHfojkTzm.EPhD/GfOweTFoi7w6fa3TNf./LFWNajnM7zP.aC', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(671, 'AFTAB GHULAM FAREED', NULL, NULL, 0, 1, '$2y$10$uc/ZvZI0tzNenLUVWZQCauH3YlcC5ZlMQF8UHqx1VksC6R0Rf0kIO', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(672, 'ABDULLAH', NULL, NULL, 0, 1, '$2y$10$Dz7wDYuygrw7UJ.O5AMp9uh58NuBgpa4s.ymIYU/eA4OUMdHIDvj2', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac29', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(673, 'ZOHAIB ALI MURAD', NULL, NULL, 0, 1, '$2y$10$ZGx0/2uw05c.30.iPP/VWe0dxzej.CJJW/UjIqfIhgiYBs227ilOu', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(674, 'SHEHZAD', NULL, NULL, 0, 1, '$2y$10$.GrnPXfIV0MHNPl0EmY9jekjnuTTSuRa9/8WE7ngYzeCBAZfDCYoy', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac31', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(675, 'SHAIKH MUHAMMAD HUZEFA', NULL, NULL, 0, 1, '$2y$10$Zkl3yOXkFSXdPRVxnhOnbuFUbvguklo/ce5sinQamclPKQLIz1OT2', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac32', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(676, 'SYED ANAS ALI', NULL, NULL, 0, 1, '$2y$10$dGblcOsHNfkn8R/UCSrgJ.88srXotYoCUFkTxYG7eR7sE4zlusvNi', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac33', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(677, 'MUHAMMAD USMAN', NULL, NULL, 0, 1, '$2y$10$kdr5NQUl8rosLGeebz/9x.ABsNcC6Q/FZ135u98qPebj2QE7ybtde', 0, NULL, '2026-04-13 08:51:03', NULL, 1, NULL, 0, 'std202625rac34', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(678, 'MUHAMMAD MOIZ', NULL, NULL, 0, 1, '$2y$10$ucXfY9sFEwQZVNmb3LvU4eBa.rEqut/tKD1/vWxn1rpSCsvFK2YKi', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac35', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(679, 'ADEEL', NULL, NULL, 0, 1, '$2y$10$Tt8c3VkmMkQiZtf0fCRm0uDbhq0zxgksUSypy.infLW2Jmg0oAWRi', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac36', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(680, 'YAQOOB', NULL, NULL, 0, 1, '$2y$10$cSge4eN7CMdBamXjlnM34.MEF.yG/bP7EtukfFhlNPrrIg0hQXG02', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac37', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(681, 'SAJID KARIM AZEEMI', NULL, NULL, 0, 1, '$2y$10$pXyIrQv/7/rEY5UflG4ZzuJ6G52rGrlQhb6qotXplE19V4eSYIWu2', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac38', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(682, 'MUHAMMAD HAMZA', NULL, NULL, 0, 1, '$2y$10$JJCZWydgSbujwSkKdjAF2esGoBs.YkNHThp/cSGOtaiXUF6Bg6xd6', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac39', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(683, 'UMAM AHMED HASHMI', NULL, NULL, 0, 1, '$2y$10$Zjr8NQJ0jsZmv90wBEVdx.bRQ7Wz716I0oqk.qjx9pcc04b6LB2I.', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac40', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(684, 'MUHAMMAD ABEER KHAN', NULL, NULL, 0, 1, '$2y$10$YV9nkl60gjsbVyaIhFuhdO5MstK7KOrPY1wuVX8gKf0jEQlPGk4du', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac41', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(685, 'MUHAMMAD SARFARAZ', NULL, NULL, 0, 1, '$2y$10$shiyQnCAILSYxWrX5/KFoO31cMoT0CBtepdFsDbOPN6eY4K2CrpaS', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac42', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(686, 'ABDUL WASAY KHAN', NULL, NULL, 0, 1, '$2y$10$RPdKIgblfmlkEjHHIAq/uuxc510vpDoq/O1j1x2andw9iYXVhI8Em', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac43', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(687, 'MUHAMMAD UMAR', NULL, NULL, 0, 1, '$2y$10$sVeYB0IPr5aM1ahc7lVZDOMQ.1uJaFNDFwche2smRyPXSHdCCzsX.', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac44', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(688, 'MUHAMMAD LUQMAN', NULL, NULL, 0, 1, '$2y$10$frmpDBSXsONIAYn9vhSD9u0uuUdACrgpMqCQz16EH7o9TALGNrcKu', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac45', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(689, 'SHAFIL', NULL, NULL, 0, 1, '$2y$10$Hrj.AppKd5OksLks6GS7KeEJ2ZWg4/GQFLzwo7.3Nl4u9wRCL/2r6', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac46', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(690, 'TAYYAB', NULL, NULL, 0, 1, '$2y$10$IgawfTkgbFRO3dFRoyzbm.dPMW6alsrXSItGx8J3LwQqqv6O1Ehz2', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac47', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(691, 'MUHAMMAD SUFYAN ANSARI', NULL, NULL, 0, 1, '$2y$10$t7pgQd1Gl.bIburs8KWz3eVpLSWO6p6LFaEc73XMUTxZZsoRblVmK', 0, NULL, '2026-04-13 08:51:04', NULL, 1, NULL, 0, 'std202625rac48', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(692, 'KHALID', NULL, NULL, 0, 1, '$2y$10$enkVOBTAbY7HtkWlWvLHBe1smuZr1PCSh4NLdkTsyMhA.zWBWPaOi', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac49', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(693, 'MUHAMMAD SAMI', NULL, NULL, 0, 1, '$2y$10$UrjEJsS2jomTa0wjUlCRpe1xRgPdqpxOaeinNjnaHkQeNRxsY4/Bu', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac50', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(694, 'OBAID', NULL, NULL, 0, 1, '$2y$10$4x1C4XBxgsuDptXPaT4B9ecfvkBuvWZm0jJ2O2qK81.ZwlIhdlwre', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac51', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(695, 'MUHAMMAD TAHA ANSARI', NULL, NULL, 0, 1, '$2y$10$WoqpifDdL7plk1AjxmBWBOj5RUUSb5CKu.XfYH2FyOSo94S/WeBfS', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac52', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(696, 'MUHAMMAD SAIM NADEEM', NULL, NULL, 0, 1, '$2y$10$bj6X5ubXO4Ax2ttq75r8VOEPZ6tvp0l3.fSPvA9vY7o44Ma4DCD4K', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac53', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(697, 'MUHAMMAD HUNAIN', NULL, NULL, 0, 1, '$2y$10$WCibnW5uolgn.3.pBa5w1.wrdGNPnylVNxwDIml619j5Of0WtUVnC', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac54', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(698, 'HAIDER MANZOOR', NULL, NULL, 0, 1, '$2y$10$7UXm7AqfWGlO59dCKjLdIO1nW1up41eucbD1fJ0GQmojQip1Q3qY.', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac55', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(699, 'MUHAMMAD WAJAHAT', NULL, NULL, 0, 1, '$2y$10$0QZkCXol3ldrOUyRU11BtegDShmCU2PrxpoZRFNXjIP2M6CufWZ/W', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac56', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(700, 'MUHAMMAD SHARIQ', NULL, NULL, 0, 1, '$2y$10$3PdgoAU7sVdNFcJEqiJMm.Z.Ns/EOCmyoXYCRQises5ke9du8YREm', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac57', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(701, 'SHAHZAIB SHAH', NULL, NULL, 0, 1, '$2y$10$pTldwqbCxr6DkZtUvuuF.O2ypyClxyMkX2G37w3oFk7SBDeWYHroW', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac58', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(702, 'KALEEM UDDIN ALEEM', NULL, NULL, 0, 1, '$2y$10$0XzoS4oQkfh/XewKYRvgG.SZAIzXMaNWnPFJa26LvG8E2pn3LJOcS', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac59', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(703, 'MUHAMMAD MURTAZA', NULL, NULL, 0, 1, '$2y$10$OgQAUeC2XRKOO2S97E6jb.aqIvDaYkCYPS.TcHbwuWEuIVBwV.Go.', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac60', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(704, 'SHAHARYAR KHAN', NULL, NULL, 0, 1, '$2y$10$sh7V12.QRChPR3/fMk.WMO2tFqoRHPboSs2UfX4X6bfJ0b683Tpwi', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac61', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(705, 'RIZWAN ALI', NULL, NULL, 0, 1, '$2y$10$QDrW2U6mIA4EuS09F8nUe.ymntitE6lL0Hp/SdYXkGPKTHy1MoTb.', 0, NULL, '2026-04-13 08:51:05', NULL, 1, NULL, 0, 'std202625rac62', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(706, 'Fazal Ul Rehman Safwan', NULL, NULL, 0, 1, '$2y$10$2T2lvtTbosRDKureCMjdZe0onhpoL5510ptszQ.2wenGnIVJXBp.m', 0, NULL, '2026-04-13 08:57:52', NULL, 1, NULL, 0, 'std202625rac63', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(707, 'MUHAMMAD ALYAN KHAN', NULL, NULL, 0, 1, '$2y$10$pbyMJm1FbJ8pZJQ6IpbvUOZ5zq/DbLpzJOXEd13ly4xHwJzX7VBLS', 0, 'twst', '2026-04-13 09:00:16', NULL, 1, NULL, 0, 'std202625cit01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(708, 'MUHAMMAD MUZZAMMIL', NULL, NULL, 0, 1, '$2y$10$ZMOT/hN4JGteEau62OHFoeyXkfiz5eXrP9.YZPxwHPMiPQkbl9wSq', 0, 'Testsss', '2026-04-13 09:00:16', NULL, 1, NULL, 0, 'std202625cit02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(709, 'HAMZA ZAHID REHMAN', NULL, NULL, 0, 1, '$2y$10$NRAzleJXf0YSq5OPBbcMjOa7IPnO9Nc4BmalAs/0UIsmL97G51uFi', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(710, 'MUHAMMAD ARSALAN', NULL, NULL, 0, 1, '$2y$10$8wXzcAzuaumhq8PXNHfxceBAQRq2Pj7YbXu3QBfKwczxoYrSmth4u', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(711, 'MUHAMMAD ATEEBUDDIN JAMAL', NULL, NULL, 0, 1, '$2y$10$.HRWt2cWws1PGG8.0Opq2ePaJyHskgLMFkDnBUlpppV8ChlepuCze', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(712, 'MUHAMMAD HASAN KHAN', NULL, NULL, 0, 1, '$2y$10$uMst7Dk8JA1JRotIxArUT.0DKDN/l8D/j0mpNcr/IKv.CdGtezLfm', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(713, 'UZAIR', NULL, NULL, 0, 1, '$2y$10$SUiJUlnkr8UO.fqtig2tA.EiUrsA6uRLDKuZTGxDVMfNNOPPRfy0K', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(714, 'MUHAMMAD UMER', NULL, NULL, 0, 1, '$2y$10$64mmpSR02MUOqH6DvEuMe.4RrsfX1haONRf1uPrSZqmofmOXee446', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(715, 'MUHAMMAD USMAN', NULL, NULL, 0, 1, '$2y$10$4Pk9hpI8eV97g4mb/NBNseL4/uL70Ss10NXgpc8zCrzhIeGIuRKEe', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(716, 'MIRZA AYAAN BAIG', NULL, NULL, 0, 1, '$2y$10$zm7pNVAl6OZ8bYBKCCFF9uJvl1r600CnyouvG7gPcC6NG8DWt8aFS', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(717, 'MUHAMMAD HASSAN', NULL, NULL, 0, 1, '$2y$10$beDePfV8H7W5xBO6AKxq/uVpjnBYyGZhY7NIAvlF9BuG3I5.ZMr8a', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(718, 'YAMAAN ALI KHAN', NULL, NULL, 0, 1, '$2y$10$IQFTZn1G9f9.BzDpeQ7qh.ES/iARu.m3H9M.jOU6OM75ApuGwAeT2', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(719, 'MUHAMMAD QAVI', NULL, NULL, 0, 1, '$2y$10$vxGRuJYApVmTViMxFakCVu5Vqj878KLF3WhDBRMFXh19U7aTT4RMi', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(720, 'MUHAMMAD LARAIB ALI', NULL, NULL, 0, 1, '$2y$10$Hm9OmfChYhCSnsbslKzH9eWq4iF6Cp8v1uuRd016iJi/b7WxdtDt6', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(721, 'WASIQ', NULL, NULL, 0, 1, '$2y$10$HzCTzGchmayXewDfdx8N2OtmTIgMJBM6osGsxZCSBWSqsFHMAvUra', 0, NULL, '2026-04-13 09:00:17', NULL, 1, NULL, 0, 'std202625cit15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(722, 'MUHAMMAD BIN WAQAR IQBAL KHAN', NULL, NULL, 0, 1, '$2y$10$zvbx8TqDTgTXiGEnGPP9VeHNk69Ee98yC23xXkt2y9IFQGpUsZRRe', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(723, 'MUHAMMAD HUSSAIN', NULL, NULL, 0, 1, '$2y$10$MIN7pZWackhp1c53PjxlmuTZUTFf1uOqBn28G2XLzDRHcPCgBGLVS', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(724, 'UMER SHAHZAIB', NULL, NULL, 0, 1, '$2y$10$40.hZ9Oop5cLlWk35c5L0.xiva6Fs8HBqW45Jv4e9WEpTonrukCmC', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(725, 'ALI AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$FxVDxL4b/oO2fliOS3B1EeQxaM90FMd7/2csNdWvIAfMBd/Vvud3.', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(726, 'SYED NAWFAL ALI SHAH', NULL, NULL, 0, 1, '$2y$10$bG3wptIz/bW9DFva4hZoNuc9S9hLq6AcwZ3RCCU1rthDcvuRb7bqK', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit20', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(727, 'MUHAMMAD NEHAL TARIQ', NULL, NULL, 0, 1, '$2y$10$6l1ARH.n9bpki2S0tWq0B.KycFkuWJ6Wgw/KH45JEmkJTEjQI0GPi', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit21', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(728, 'SYED MUDASSIR ALI', NULL, NULL, 0, 1, '$2y$10$y7cbK4Gqck2U.0gkNXkmf.rudd.ER75CRu8jGtImwhAArYvKLEDL6', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(729, 'MUHAMMAD MUSTAFA', NULL, NULL, 0, 1, '$2y$10$41MXbjaRLynPI7MOr1bfUewYHNQWzJ95pDJpdcZc9.1NGel44yX2y', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(730, 'FAIZ KHAN', NULL, NULL, 0, 1, '$2y$10$1h4ydmPRbIwkPkNKNNXyteYyPdi9D2u.IVMUHpZO7rWf2zaVZ5GNG', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(731, 'MIRZA MAAZ BAIG', NULL, NULL, 0, 1, '$2y$10$1r.soTWvia9Q6Frvld5YI.L/xMx0XZz58Ya3TpXX6W1vnIgo/z95S', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(732, 'MUHAMMAD MUSARIB', NULL, NULL, 0, 1, '$2y$10$0qBYUxLePEchpGARbn6Mi.HKgSqdejTj5xIZ0p/NnfxndmqiRShrm', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(733, 'MUHAMMAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$2mijkHKb5pHI1ZqqyrVs7OEHuhGsDAuIcf8eIY1vDEYqyj3ZVKYgO', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(734, 'MUHAMMAD WASIF KHAN', NULL, NULL, 0, 1, '$2y$10$tv.rbBP1/cjKLtYdy1SMIOnzXbN9482BoATzKsH3PWyNgxksM3h7C', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(735, 'ABDUL SAMMAD BALOCH', NULL, NULL, 0, 1, '$2y$10$VhIL/2y5ARx9iRnTSRlNHeQx68L8yQmKMDYxLUafv/IbddYdBREgG', 0, NULL, '2026-04-13 09:00:18', NULL, 1, NULL, 0, 'std202625cit29', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(736, 'BASHIR ALI', NULL, NULL, 0, 1, '$2y$10$J/SkG6/2IWw4uWiQJAAdVuTTb9vCPiDdOVdlUwrYBj7SGF5ZJmwiy', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(737, 'MUHAMMAD ANAS KHAN', NULL, NULL, 0, 1, '$2y$10$1IbYgE/8kMSuNtYssFXcm.GYNtEHa44qhvobkQZH.s5j3rhvjGXlC', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit31', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(738, 'ALI RAZA', NULL, NULL, 0, 1, '$2y$10$wA/mN9A0AsA34/iGMlZjoOzhrH2PAKNuAgqRU3/HQdbutVQcl0KIW', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit32', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(739, 'MUHAMMAD RIZWAN KHAN', NULL, NULL, 0, 1, '$2y$10$iJDl6mbL1j0Y6em/ZkVyPuj3Tjr5yFm4VOhlWQ/qfa6Mys9jn6x4y', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit33', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(740, 'HUZAIFA AHMED ZIA', NULL, NULL, 0, 1, '$2y$10$WB0/jtOqZgR0TH4P6QOTEuHngLLspiCNLnFmoJkfCA9w.Beh2pXpK', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit34', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(741, 'ALI HAIDER', NULL, NULL, 0, 1, '$2y$10$n9RDlEpxNuhv5F0EqeR.POWZ0.5hpuo9Y/LZhY3wDh90F0Thz5V6O', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit35', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(742, 'SYED MUHAMMAD USMAN BUKHARI', NULL, NULL, 0, 1, '$2y$10$UjppVGvIK95aYiNPMWXSruN9spoUkW9gjqzVBDKQerXkQuh7qMX0a', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit36', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(743, 'MUHAMMAD ZAKEER MAQSOOD', NULL, NULL, 0, 1, '$2y$10$VfjA/Ra16hhPU0JhHwtq0e9tRJ0lo5em3Om5yoSqEyekIsed7QUD2', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit37', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(744, 'KAREEM UDDIN SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$Ym0KvTlmEqQbu6l5VgMQQu4Qg.IK7zJChweEQHGrJUtIBl9CxYPBK', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit38', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(745, 'ALI SIFAT', NULL, NULL, 0, 1, '$2y$10$V3xCh3bCzd6rzFbi0Do9h.i.CTFerL1vpf6ct2gIinnoWqRoQZ4ES', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit39', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(746, 'AZAM UDDIN', NULL, NULL, 0, 1, '$2y$10$wHN9/vsKMORBNAQYf1M2MOm0pUgcZU3BefLZctEegR5uuIaAeQH4y', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit40', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(747, 'MUHAMMAD ALI', NULL, NULL, 0, 1, '$2y$10$Jz3p0dFxlgMQDW1LbCKDF.yb6Hp3jgzqq6CjiRe/ptM.gBtRFOQ5K', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit41', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(748, 'MUHAMMAD HASEEB SHAH', NULL, NULL, 0, 1, '$2y$10$jMl4pWr/ngVuACl5odUz7uDdiblKn2LuQ/DQzkRGceOnScghv1zje', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit42', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(749, 'MUHAMMAD ASAAD', NULL, NULL, 0, 1, '$2y$10$d0WIl9imUez2HEqWSd15XO57FEn54Jm.jTG9w2D1qzv6VCnlZ5CZa', 0, NULL, '2026-04-13 09:00:19', NULL, 1, NULL, 0, 'std202625cit43', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(750, 'SYED WAJIH HAIDER', NULL, NULL, 0, 1, '$2y$10$4svpouNTsrsR403mASsPFeErPRZSpdy80HqP.Hy6BvtxdF636ORZK', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit44', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(751, 'MUHAMMAD MOAZZAM SULTANI', NULL, NULL, 0, 1, '$2y$10$PByLW5ssgUhwTDLbS/3SwuB84QnxFOiLbrcHdFGG7Kzeaa0OmAMH6', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit45', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(752, 'MUHAMMAD AYAN', NULL, NULL, 0, 1, '$2y$10$vcfAVhWjzPXjkbc5.xSvGu.qUZPhZIfceAX3zk674jOHXpU7NFC92', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit46', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(753, 'MUHAMMAD TALHA', NULL, NULL, 0, 1, '$2y$10$uLThmaaradhRVbImaJBoMe12yzCwG0zfjwi0qNEEzGRvK.ZTfUuru', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit47', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(754, 'SYED UMER PASHA', NULL, NULL, 0, 1, '$2y$10$QqcYnf77VwWr4SKpCpz9ceudqJysJd1zQbjo662WcBotBNDmAGicS', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit48', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(755, 'ABDUL HADI', NULL, NULL, 0, 1, '$2y$10$OEx8m5zs9D0q0/hoDvaee.So9b//HYtZwyigeePXJthLtcGfxiPUi', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit49', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(756, 'MUHAMMAD RASHID', NULL, NULL, 0, 1, '$2y$10$kP4dDssuZoaSQF4rovJuiO3KRs9RVBFwvT08cQ0GI1N1crvxAQvU.', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit50', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(757, 'ZAIN ALI', NULL, NULL, 0, 1, '$2y$10$WSG1.1y/5lxj.KZ4trLL.OoI410YeSxYt.5aZKUVdpbs7jHSX0rLS', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit51', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(758, 'SHAHMEER AHMED', NULL, NULL, 0, 1, '$2y$10$aRnfiVm9Rbp7WK5EwSDaLOTXkGrlqpBQ1rM8JppICV3p9dhWOksXa', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit52', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(759, 'MUHAMMAD YARIQ KHAN', NULL, NULL, 0, 1, '$2y$10$RswDFDzQEplODWFWmjcEoOZhwCcnVvxK0Ks79e6qoeiugpDJ2dTnG', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit53', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(760, 'MUHAMMAD RAYAN', NULL, NULL, 0, 1, '$2y$10$536g2Rcy4tkC7lzcy6rc8.ilsJ1Yj2Zsm5k.BFTwta6pOFGX6Ayjy', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit54', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(761, 'MUHAMMAD ANAS KHAN', NULL, NULL, 0, 1, '$2y$10$qWKcpp0JAHn9C/JT/1dHuuQ5Plp2kCOANEyXS1B5mtYjSh/A7kRlK', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit55', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(762, 'HAMMAD KAMAL', NULL, NULL, 0, 1, '$2y$10$KzvtxboDwVvmVeX3rk3Y6.kgpvvxFJsvlNOXq6hSpkk1jic1tsz6.', 0, NULL, '2026-04-13 09:00:20', NULL, 1, NULL, 0, 'std202625cit56', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(764, 'MUHAMMAD OWAIS SHOAIB', NULL, NULL, 0, 1, '$2y$10$1UWaGSJNCPLElWp.chER4Of2qH.BwuvcE5pzfs5f5KHFhZuvpfq.y', 0, NULL, '2026-04-13 10:09:00', NULL, 1, NULL, 0, 'std202625swt01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(765, 'MUHAMMAD WA1EL', NULL, NULL, 0, 1, '$2y$10$v18nL.589UcED8suuyvzeePePOrINq7iDT6bSfVopCqwJYiu/C4BO', 0, NULL, '2026-04-13 10:09:00', NULL, 1, NULL, 0, 'std202625swt02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(766, 'MUHAMMAD ARHAM', NULL, NULL, 0, 1, '$2y$10$cV5IAjQ2Nv4UpGgb/j25uOK6dpO03kB7S2S75MrbRRSal1Jym6PDm', 0, NULL, '2026-04-13 10:09:00', NULL, 1, NULL, 0, 'std202625swt03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(767, 'ABDUL REHMAN SAQLAIN', NULL, NULL, 0, 1, '$2y$10$tiSogfNF6EKs3qZ.FQy8W.tUI/.BiiMlZXyL4Hm15f/MLzg1VeSti', 0, NULL, '2026-04-13 10:09:00', NULL, 1, NULL, 0, 'std202625swt04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(768, 'BAZIL ALI', NULL, NULL, 0, 1, '$2y$10$GDWc7Hgl095YB5aSH6fnN.GxRjJYRPQl.hoLi47vVicBOwvS0H0Oy', 0, NULL, '2026-04-13 10:09:00', NULL, 1, NULL, 0, 'std202625swt05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(769, 'MUHAMMAD FRAZ KHAN', NULL, NULL, 0, 1, '$2y$10$UwM9qpGoSODD3rvcCYkgeOhqUvkWXzNdy6IHfzDSwT/qiKNmII/Ra', 0, NULL, '2026-04-13 10:09:00', NULL, 1, NULL, 0, 'std202625swt06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(770, 'MUHAMMAD SUFIAN ZAFAR', NULL, NULL, 0, 1, '$2y$10$I2CTDLcC1mfdNTceIfHFyeAIERClNwyJUGp6iRy8I62ndeuPkqLGK', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(771, 'SAEED AHMED', NULL, NULL, 0, 1, '$2y$10$GGhYt8LHJVc5j4wrllMiROkloi00vnoDmhfQx62../c53G0ZKgHCW', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(772, 'MUHAMMAD HASEEB ULLAH', NULL, NULL, 0, 1, '$2y$10$STsCW/4fvkHxwzrHhT1usOQczl0lSmlLttdvNoUSC11.XfmbDihUi', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(773, 'SYED HAIDER ABBAS NAQVI', NULL, NULL, 0, 1, '$2y$10$DqLMYFyC.iaUBmPKC8ew1OpUNQXe9cYoqs690h0P.ZtTJ6sUoXMeG', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(774, 'SULEMAN AHMED', NULL, NULL, 0, 1, '$2y$10$M1GT4fm7bM4N0TxyL.aY8.qWhRUhaRHpUPD.qWMQc9adTaSfodH7a', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(775, 'HAMZA AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$6luIBVKWv95k/t/waS2ixu9jPCXs/Wzse2zsQdncw7pqpOGAiF1/u', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(776, 'MUHAMMAD UZAIR', NULL, NULL, 0, 1, '$2y$10$Zld.woNUlJCtikUlOcIHJOL0knnZHL5c6VxzGhUnV/QgHc.V5Mdti', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(777, 'MUHAMMAD SALMAN', NULL, NULL, 0, 1, '$2y$10$ecTV1sNmMzeJ21M.ygTGh.8z9cKKAyeu0RNZjqxno/EvOdplb44I2', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(778, 'MUHAMMAD AYAN KHAN', NULL, NULL, 0, 1, '$2y$10$5T4rwihSFG6X7kfXXC.MmeslCadiSuX8NSTzPoZyJWy6z6QXWYV7W', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(779, 'SYED MUHAMMAD ABDUL WASIQ AQEEL', NULL, NULL, 0, 1, '$2y$10$cOuSd3XRq4fhOIrMn1NBoeNY8iGeY3/gp1LjXhiz5xEabtxa6GHWq', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt16', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(780, 'ABDUL HADI SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$Ten84uv5if.CIVsv7fVS/u7YQZ.T7ov4722VYtokEADpEpj5eoE8y', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt17', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(781, 'MUHAMMAD RAZA', NULL, NULL, 0, 1, '$2y$10$UPq/4FtD7gI4QU8sZ8PcZ.DhyfmTZvCHOjttJwN94bEOTiAa4.PeK', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt18', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(782, 'MUHAMMAD MUZAMMIL', NULL, NULL, 0, 1, '$2y$10$iUw4nKOCqBpBfi1Vc104GeJ/9aJHbFv5kjik.kFakLJaJwfFFcCgK', 0, NULL, '2026-04-13 10:09:01', NULL, 1, NULL, 0, 'std202625swt19', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(783, 'MOAZ BIN YOUSUF', NULL, NULL, 0, 1, '$2y$10$KfcW6w/x0sKPGHpC2nv0SukyTcwab/r7WvWSNZ6mwYp92zLCHw5z.', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt21', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(784, 'JUNAID HUSSAIN', NULL, NULL, 0, 1, '$2y$10$ikEqb6qDZd4PMyozPvDROusW0H3jH8h4HXf1qlufajbrDeEtihhGO', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt22', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(785, 'UBAID ULLAH', NULL, NULL, 0, 1, '$2y$10$Ni1uo0QnvMx68IOcu9O9D.yO1fh4CV6Co/WwlgzltLJiNktdPVts.', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt23', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(786, 'ZARAN ALI', NULL, NULL, 0, 1, '$2y$10$rnT.0EegzgwLmiVj8dSn6uMMjod47iOwFCZRJAxKUwwGK5rCRxZVK', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt24', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(787, 'HAFIZ MUHAMAD MINHAAJ SAJID', NULL, NULL, 0, 1, '$2y$10$ib8CJB0tVwv45tFDmHXxc.ZX8NeAPdsUeMOgPzyfNiHA8m44V2PMe', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt25', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(788, 'SAIFULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$x6GegCwjIQyn5Ymo8eJia.zKHNw75Tbqsrzg1yJPLsh0ChcoBJtUK', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt26', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(789, 'MUHAMMAD AHMED SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$eZJ/5WcLnq4x9FBImB0O.ey2R8068n0RCAFfL5NaaQgtQlJ9Ydkue', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt27', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(790, 'SYED SHAHMEER HASAN BUKHARI', NULL, NULL, 0, 1, '$2y$10$4gwmyWVzDwS8uL5JYjlnZuxAfh0nqxLokbr6cKulcZzvfmQcoPiAS', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt28', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(791, 'MUHAMMAD HASSAN', NULL, NULL, 0, 1, '$2y$10$Z568ZuLHmYuAmRRX0CjMker/T9z0LrQ1ZwwtD8noSy65bKzFYEOR.', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt29', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(792, 'ABDUL HADI KHAN', NULL, NULL, 0, 1, '$2y$10$MoN6SoXZpTKx1ShTE6g/NuBXNpf1MPtUxrd5hrFlyrZDQxVj6U79.', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt30', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(793, 'SAAD SULEMAN', NULL, NULL, 0, 1, '$2y$10$HZs04o5StREtgkivtDRxiO.4nM15cnuQ.Gws6QnRGXySJ.yscChXW', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt31', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(794, 'MUHAMMAD MUBASHIR JAMAL', NULL, NULL, 0, 1, '$2y$10$G6tqXQOkj/iliBiy1gNnmeHnKKc.wuvebwgKeTGPcEyqZGEjUI/Be', 0, NULL, '2026-04-13 10:09:02', NULL, 1, NULL, 0, 'std202625swt32', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(795, 'MUHAMMAD FARHAJ AQEEL', NULL, NULL, 0, 1, '$2y$10$jLLIQIy3gPDfaZlGZfHCG.X8HxYGmGSESdIj9fa1fUPgLvhowS9.q', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt33', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(796, 'AREEB UR REHMAN', NULL, NULL, 0, 1, '$2y$10$LCptPwATzXxL6C/85Se8I.J/4VCCNqqqI5iP7llS3TY.H/ErM0Mha', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt34', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(797, 'MUHAMMAD ZAKARYA WASIM', NULL, NULL, 0, 1, '$2y$10$NK0GSh.uIHaCFPxzuvBRCeqR0WzfmMmCQUc0BdkvfSpPWhMo41tUW', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt35', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(798, 'MUHAMMAD NEHYAN ALI ANSARI', NULL, NULL, 0, 1, '$2y$10$CymZh6as9aeOcZ2Yw1vwnOQcCGrPr25dHWfn6rluMiYFAZ71y9vPi', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt36', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(799, 'MUHAMMAD RAHIM ALVI', NULL, NULL, 0, 1, '$2y$10$P4AX10UlfrhCqNZ7EoiT1O47rj9o1FPyWszoI7pwkGfMELAlXU5e.', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt37', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(800, 'UMAR TARIQ', NULL, NULL, 0, 1, '$2y$10$DED22jfs/ZvafE4r/YCCZuNiF5B0pS7Zc4TEoN2lfacHz2rCoBsi.', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt38', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(801, 'MUHAMMAD HUZAIFA ALVI', NULL, NULL, 0, 1, '$2y$10$z24/ry/zxIx4jOQs1Wbtxey0ZGUAn.xMIdpTa9FOZTjboAjAyVhsy', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt39', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(802, 'SYED IMAM ALI RAZA SHAH', NULL, NULL, 0, 1, '$2y$10$Hygx7UsyNTvj4l5uyKZi3u8PjWEJX3.wCCsmzDnhwXk0O434f4jJm', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt40', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(803, 'MUHAMMAD ANAS', NULL, NULL, 0, 1, '$2y$10$yfhlqn5N9V1aDpbCogjgEuLmXz9gwpDoIt1V3o18/zqvYyovrjOtu', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt41', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(804, 'MUHAMMAD HARIB', NULL, NULL, 0, 1, '$2y$10$k1d5yejZRSRUgTZpuGAsV.nQStS0H6SRJpUpn4yQsj.cI7fQJZv.W', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt42', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(805, 'MUHAMMAD SALMAN SAEED', NULL, NULL, 0, 1, '$2y$10$7s2DUyradVh7oYeXz/mahOmfs22KNDtg97v0O3ELMeyf0i73TtNqG', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt43', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(806, 'MUHAMMAD UMER KHAN', NULL, NULL, 0, 1, '$2y$10$gsjb0tajfzpQNEhXCggb8unwLVnZzTNbWvn0DmU0EkGOuM4TJLAEC', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt44', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(807, 'MUHAMMAD UMAR HASHMI', NULL, NULL, 0, 1, '$2y$10$QExrgtqa2jXj/hARe9lopu3hL5y7lPDRS3U2.nyLRJtT47Fb9YHfa', 0, NULL, '2026-04-13 10:09:03', NULL, 1, NULL, 0, 'std202625swt45', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(808, 'SYED AREEB HUSAIN ZAIDI', NULL, NULL, 0, 1, '$2y$10$c8.Q.gPoL2eLxXa2iUBGXOi7egFD81fUuGp73fxaRXoSr6OsZ6PD2', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt46', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(809, 'HAROON KHAN', NULL, NULL, 0, 1, '$2y$10$fwtpwuwcVwJcbAk5I6iDwu3SsoWitySgU0GuaD1cVNg1.37annmNe', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt47', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(810, 'SABHEE UDDIN SHAIKH', NULL, NULL, 0, 1, '$2y$10$tf/yVZeRzBTy8TEoaRr79.1DEQueyVbZOODevIoF6D6TIxpz2QQc.', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt48', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(811, 'MUHAMMAD ABDUL HADI', NULL, NULL, 0, 1, '$2y$10$NwjIzxnh7MDqbM7iyB8JKuxCGCfbnoEmaQqnpy.qImMhXBEnjXTuS', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt49', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(812, 'EHTISHAM RAZA', NULL, NULL, 0, 1, '$2y$10$vwUGecbK5Oda2SOpRxZLvO01RHNlSFRO04PkMAgFsKz9s3bmpuV0m', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt50', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(813, 'GHULAM RAZA', NULL, NULL, 0, 1, '$2y$10$a6Amybcb61NOHHFJRNaRMeV63NhAc/rtJtmZG3EKPY3CI5u4d484u', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt51', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(814, 'MUHAMMAD ARMAN', NULL, NULL, 0, 1, '$2y$10$/eRYvb.ktuOeiWB3Xk6m8.x9DsWoDCZA9ZeKSQpyrlVJ8pk2xI8K2', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt52', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(815, 'ABDUL HADI', NULL, NULL, 0, 1, '$2y$10$PfKzpnFjQDdb7U8U7EO1lOjhAmbHqizMA.IBdJT8X7juaBR92MPga', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt53', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(816, 'MUHAMMAD AZAN SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$Jez5yG4Y/Tr2uI0jY0S/MeHfUcX/9uuGZGPva9Wupjpl4zix5Fp0.', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt54', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(817, 'MUHAMMAD NOMAN KHAN', NULL, NULL, 0, 1, '$2y$10$QiuA3R2aDRykKcw/SLI.b.KUuXkadfm0gyCoHKqabapT7.4ZKZ2LS', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt55', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(818, 'MOHAMMAD RAYYAN', NULL, NULL, 0, 1, '$2y$10$KqESBPXzTCf23ueNSmQovucVM.381W3K3H7qP4A5SVmeHdiP0.uVG', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt56', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(819, 'LABIB BIN LAEEQ', NULL, NULL, 0, 1, '$2y$10$cgid0IQiC0nOGB5423nOx.9/vbMkjmKx5soW2M6A8rX/NuztQkg2y', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt57', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL);
INSERT INTO `users` (`id`, `name`, `slug`, `email`, `credits`, `institution_id`, `password`, `blocked`, `suspension_reason`, `created_at`, `otp`, `is_verified`, `otp_generated_at`, `reputation`, `username`, `verification_token`, `role`, `base_salary`, `department_id`, `technology_id`, `is_demo`, `permissions`, `two_factor_secret`, `two_factor_enabled`, `phone`, `bio`, `cnic`, `joining_date`, `gender`, `dob`, `designation`, `employment_type`, `bank_account`, `emergency_contact`, `subjects`, `qualifications`, `address`, `profile_photo`) VALUES
(820, 'ALI AKBAR', NULL, NULL, 0, 1, '$2y$10$bYJq8qgF7c5oKbeD8it7euTm0sZEZnWG5LMT9CId4fp0M864xCyuG', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt58', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(821, 'MUJTABA SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$7J96MCOyGUIKiLE5HgzZTujfSs06p2tspAzCZeMmj9rZ/6kJ2d6.2', 0, NULL, '2026-04-13 10:09:04', NULL, 1, NULL, 0, 'std202625swt59', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(822, 'SHAYAN AHMED YAZDANI', NULL, NULL, 0, 1, '$2y$10$cxVpiHJd/Uylp80mO4TpS.UeCEX/4Eorm9pB.XjHJ25TQ2xq.8WJS', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt60', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(823, 'HAROON', NULL, NULL, 0, 1, '$2y$10$8CoPGFylDnTKpKxNhlAEy.NV2OuNWNu1WuBAMkBrdl6xtRocoiYY6', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt61', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(824, 'SYED ALIYAN ALI', NULL, NULL, 0, 1, '$2y$10$8ZVaokqKdUu54OkUrgBx5unjfkY7t7DWobDFpJB.dYy65Z/O1ZTCu', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt62', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(825, 'MUHAMMAD AYAN NASIR', NULL, NULL, 0, 1, '$2y$10$adFYjFyTvQ.keF3w4aIEmOCP1pMKu8YpsxrsCuNHaPyQUYhNTaXg2', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt63', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(826, 'MUHAMMAD AYYAN SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$xD4NZ8A1/V9UeUeAs1jkV.zZ4F2lSMn3xoiokwOyYS0v1b.O5H2JS', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt64', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(827, 'SAYYAD WAQAR HAIDER', NULL, NULL, 0, 1, '$2y$10$.BxXFoSTXJFjqZcog1553uCbI1AAtaYPMi5QgkjlQuQWK1AbrFnwS', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt65', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(828, 'ABDUL RAFAY NADEEM', NULL, NULL, 0, 1, '$2y$10$k72qVwDRr7xeYJM.9BLNdeZpFm11gn.IBiTZelaPGMePWnn0FOfgm', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt66', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(829, 'HUMAM AHMED', NULL, NULL, 0, 1, '$2y$10$A/4I5a1UR8NPjjER87jta.XV7Jg56OYcHDMHyuKMavl4k.glbqIoe', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt67', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(830, 'MUHAMMAD SAAD', NULL, NULL, 0, 1, '$2y$10$xZzbY2XBTNtr0Kk.BOqcruPu/k7SinkPLzARnUVxYr5dheyOjlxHO', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt68', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(831, 'ABDULLAH', NULL, NULL, 0, 1, '$2y$10$Atz3Bti0EHdaU15CGgFEr.gIcJ6HT0K97inSH473ju2i2uYCjb71W', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt69', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(832, 'ABDUL MOEEZ SAMAD', NULL, NULL, 0, 1, '$2y$10$BWENnB5yWaizSIXt.JxoL.24GZWw.P9xVHHg4BA405qOCnd7bWP7.', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt70', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(833, 'HUZAIF ALI', NULL, NULL, 0, 1, '$2y$10$KNOFWW5b42/SUlTJOnG3Puhl9nRmSkwqcNhkn47LE6Xu/ozsFzpbO', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt71', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(834, 'MUHAMMAD HUZAIFA BHATTI', NULL, NULL, 0, 1, '$2y$10$xu.z5xiqgx5y43TUhlVAMullXExlroOCyxHp1SJGy3TXTPQEcQ3gK', 0, NULL, '2026-04-13 10:09:05', NULL, 1, NULL, 0, 'std202625swt72', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(835, 'SYED ABIS ALI NAQVI', NULL, NULL, 0, 1, '$2y$10$ea2axo/MqQQII6eDHRbkBunRoQLOJycuBNNYoSV/fLs6CGMtzrXe2', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt73', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(836, 'AQEEL REHMAN', NULL, NULL, 0, 1, '$2y$10$gMgPse97t4yLZ/xgQObwleb8EY497qy/fSIokYlvyA8fuL1D9lGMW', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt74', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(837, 'SYED AZAM BUKHARI', NULL, NULL, 0, 1, '$2y$10$Ex7CbnLKNKgcDfHmbcS/3.hCgWiU4WEFIz4ej7hP1j6lQEHEef5q2', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt75', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(838, 'MUHAMMAD UZAIR ARIF', NULL, NULL, 0, 1, '$2y$10$DSUNnwoR6I5PXSiXYGjpwu9o4/2wj/o90MFdyfeyRs2wiba3MsPeq', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt76', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(839, 'MUHAMMAD HASSAN RAZA ATTARI', NULL, NULL, 0, 1, '$2y$10$NOGPOCXEj9XmDTg9Reql1eVP2shdQXvjWwmF7hwyWf1cHL8dAYoje', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt77', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(840, 'SALMAN ABID', NULL, NULL, 0, 1, '$2y$10$IT/biq6joYq1aYZsG3oc7eyergJo8yVGaTmRYsvD2LGyeCNZ238Dq', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt78', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(841, 'ADNAN HASHIM', NULL, NULL, 0, 1, '$2y$10$7E2lRwVzYv21T3mpB.NR8upImVPnNFZnOQlIG.aNGxFgWD5232UWC', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt79', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(842, 'MUHAMMAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$BHpjMytbFfPU4jAfAX.Yle81.ycy.GiAbClcfsN/yr4AiPIHGgcU6', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt80', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(843, 'ALI AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$3c0nUkZeFDz8CzdllF61euoDuFnV0mX7.t3feSZmtRzTPbWqQSAR2', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt81', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(844, 'RAO MUHAMMAD BILAL', NULL, NULL, 0, 1, '$2y$10$fYqu9SsPRfZPBns9XxD17eqSl7Xs4PpQ7Hr5wXxp1q0FpzBpPZsVG', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt82', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(845, 'NALEEN ABBAS', NULL, NULL, 0, 1, '$2y$10$ERC9pmDoiTk2/UlREcjIlOzbiSPyS0Vr4UVNh2OwTczCgrEZSUrwa', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt83', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(846, 'SAQEEF HAIDER', NULL, NULL, 0, 1, '$2y$10$eQK6QnTkDRzYq4n78iIYeuAk30WhpGBgougJauuVcTCNPeek3qCuS', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt84', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(847, 'SYED MUHAMMAD TAIB RAZA ATTARI', NULL, NULL, 0, 1, '$2y$10$KPQ61PYbvQ0SYSeem8TN5uyh6RiwCFt6NV7tqLebKJv0rh.ufJjMW', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt85', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(848, 'HUNAIN', NULL, NULL, 0, 1, '$2y$10$DBoj8Xl/eeq2nACu/VKfWe/Odc1Zb.Dak3Mw1QWHB2ZXvxKqeeBc.', 0, NULL, '2026-04-13 10:09:06', NULL, 1, NULL, 0, 'std202625swt86', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(849, 'MUHAMMAD ABDULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$3S9GZ6Z5Z4BpjAWMAQzUO.2eSESuUhUQX1zqZOAkt06is0/ugc3C.', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt87', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(850, 'ABDUL HAMAD', NULL, NULL, 0, 1, '$2y$10$j7KJmGnUY0uUUubMrblMvunSkYLuAO.U86LJ5xsPv8uoDizApXqV.', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt88', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(851, 'SHAHZAR HUSSAIN', NULL, NULL, 0, 1, '$2y$10$SZOrrUydOUuLhOrAWJroZ./eCxwjhQwms7EeU3FtRChYIDJngwMTq', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt89', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(852, 'SAAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$3c6c14geaOFEM33uwdEaHOlIQj/l8oHinp37YatyooS0VGiOrzXF.', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt90', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(853, 'SYED MASROOR HUSSAIN KAZMI', NULL, NULL, 0, 1, '$2y$10$G05E8bqJIe9hE3mqft0J6OihUfowiYZ70gYp7E22SUjouksNbHnl.', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt91', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(854, 'MUHAMMAD ALIYAN NOMAN', NULL, NULL, 0, 1, '$2y$10$7Q759MbLURtkPzo7DVwzaOpkn4zNRnFJTdOQF40fl7XhPGBJ4iKEm', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt92', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(855, 'SHEIKH AYAN AHMED', NULL, NULL, 0, 1, '$2y$10$.rhM7AmXw0OjmF1QoXnvC.FF9E9RHBTH/x3c9fM2yl0E4qM7CPI4y', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt93', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(856, 'SHAHZAIB AHMED', NULL, NULL, 0, 1, '$2y$10$AioXJBT4DiUtlPzx3CE2SeEoS8vB395IQNorL0lgm9Ue12AdMf.7y', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt94', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(857, 'MIRZA HASNAIN ZIA BAIG', NULL, NULL, 0, 1, '$2y$10$md3rdczGG9doqbe28EWmSerQT6B6nC8Ce/hPg8NeWkBtjavTcl..G', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt95', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(858, 'ABDUL MANNAN SHAHID', NULL, NULL, 0, 1, '$2y$10$aaGpctUA0u62MMLd9qXD6Oa2CuVfXkG5cO5S/rGZWHdovwKc8EBCe', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt96', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(859, 'MUHAMMAD MUDASSIR SHAMIM', NULL, NULL, 0, 1, '$2y$10$ON0CS/NpBynHjBO5HamCYu89nINV7XaBPF9M8rukleisfVLPnOPSK', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt97', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(860, 'HASHAM GHORI', NULL, NULL, 0, 1, '$2y$10$.QMw1T9CvT1TiEXQEiDMc.auJl/i03XqLsX4wIgcAuCeS3dsjq00u', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt98', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(861, 'FAHEES MUSTAFA', NULL, NULL, 0, 1, '$2y$10$5VLnB88uJMOEy0b.UkDoBeYWLIGMFe3yLsLMG6KBmCsPwK1bELOtG', 0, NULL, '2026-04-13 10:09:07', NULL, 1, NULL, 0, 'std202625swt99', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(862, 'AL BAR ALI', NULL, NULL, 0, 1, '$2y$10$BdmSymum4s6TCVEtJt0DP.5pve8mmRaKjzbp/8XkQMEJbHJbTSfH.', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt100', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(863, 'RAZA HUSSAIN', NULL, NULL, 0, 1, '$2y$10$dkG5IFaWCDObcG4aOnuyFOfbTsFLYhL8B7Qv8QHxRFaBuDFvbnuhm', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt101', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(864, 'SHAFIULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$IoCemBaJSGyXQS3sPGX10Oqezr.wBOsXow5MO2Y4f02uw.qc7sxPm', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt102', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(865, 'SUFIYAN AHMED SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$KdI05lY1nfCtNGZIn3N/XuW1pybZfJr96S9tGXjXmGwf.xMZHlM32', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt103', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(866, 'BILAL UZ ZAMAN', NULL, NULL, 0, 1, '$2y$10$NFXW7FV4mtcjNkc6Cz.DcOzTf8y/A0T.rWBSGEIgd2O3M9AX4ccLq', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt104', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(867, 'SYED MUHAMMAD ALI', NULL, NULL, 0, 1, '$2y$10$KXmPucsvDiq6jvpqTKwGJuZFDi0eCW3LGm.RqwRgIIs/fqiPgLCyG', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt105', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(868, 'ABDUL SAMI KHAN', NULL, NULL, 0, 1, '$2y$10$sSSBTtARoWQv0EGSGEdWTeeFZLdfxF/TedXVLSdGpj7xiRkEYy5mm', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt106', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(869, 'FAREES EJAZ', NULL, NULL, 0, 1, '$2y$10$a0uszpXPT6M2SmSN87s6cux3Q1fvyCznfhmLAVc8U1ZwDK6z19vJu', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt107', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(870, 'MUHAMMAD SHAHZEB SHOAIB', NULL, NULL, 0, 1, '$2y$10$qkv538iAgj1qHfj3KJ08zOOC8MBQ7tN1QUzkfmSd1wkZACEnSllKa', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt108', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(871, 'MUHAMMAD SAMEER ALI', NULL, NULL, 0, 1, '$2y$10$5etOHrCY1gYfpxomCTz2k..z8cMKwAbJKQz1HbPOht/eBRN3/45zy', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt109', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(872, 'MUHAMMAD SHAMEER MUMTAZ', NULL, NULL, 0, 1, '$2y$10$5B2FfBdNEeLs/U7JaJADQeKcpNVnbuFSLij1jeE6By46IJQPRqXY2', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt110', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(873, 'MUHAMMAD FAZEEL', NULL, NULL, 0, 1, '$2y$10$sW05X9rdUlw0gX.i92cAleqzc6zYjRYQ7OvvK.4UMt2fYHeAzjNvC', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt111', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(874, 'ABDUL HADI', NULL, NULL, 0, 1, '$2y$10$2P/zZtVzMMk8KS5w/h3RduU04hEKu8mscM2kxcbMEVG59F0ZdLJPS', 0, NULL, '2026-04-13 10:09:08', NULL, 1, NULL, 0, 'std202625swt112', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(875, 'MUHAMMAD FARDEEN BHATTI', NULL, NULL, 0, 1, '$2y$10$bZNF0WuTyAodp3bNFFhYBu5DlRiUQly/ibcjSVcImem7eunFJye.e', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt113', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(876, 'ABDUL MUQEET', NULL, NULL, 0, 1, '$2y$10$WgSZT5KXvbRXx2VNjPasFuuXXUqXPW1BpxKMoXIDCIQfj9asG951S', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt114', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(877, 'HAMZA SHAH KHAN', NULL, NULL, 0, 1, '$2y$10$XXTHTyAbRL3U5jPJeef5UOlZBK.Wxe2hZDKnj9gtI4hhCuqhQE56W', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt115', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(878, 'SALMAN', NULL, NULL, 0, 1, '$2y$10$e4TY/U1lkU0I0PGxiiGOYuIkuwLHWIfMBHE1f4aF2pDBJBm8LOGRC', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt116', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(879, 'HAIDER ALI', NULL, NULL, 0, 1, '$2y$10$ecNdr.z4qHdfE6a6NeyUbeCsTvD8uIUyRts6BQJtNyQKecguwXHzy', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt117', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(880, 'MUHAMMAD ATASH AHMED', NULL, NULL, 0, 1, '$2y$10$pT3vCmz58e0t9085OEWQweS1UYVmgbUYsKL8EDzvcpDnYPvfY9Ddm', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt118', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(881, 'HAFIZ ABDUL SAMI QADRI', NULL, NULL, 0, 1, '$2y$10$ISIA2Ft1IVNt15nGAXwXjOXjmXzqdlvouWkdUzAHOViQ15IfrqeGi', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt119', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(882, 'ABDUL WAHID', NULL, NULL, 0, 1, '$2y$10$eHvMWKWeV0xx6dr8KCyztOEVFSjyaqK6TRoGeyTHjhbh5w4aW3SE2', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt120', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(883, 'BASIT JAWED', NULL, NULL, 0, 1, '$2y$10$BkR0hbncJFu6ND/mKgwjf./387O84CfrWxXN4dczkIJ6Nz0ujM6ka', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt121', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(884, 'QAZI MUHAMMAD SHAHEER', NULL, NULL, 0, 1, '$2y$10$zxTSjxHuS/JLC6h.GVox3O2.LuR/ZW/B5.ERTSCJXdZ9FF45F8Ama', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt122', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(885, 'HAMZA HASAN QAZI', NULL, NULL, 0, 1, '$2y$10$39wcZ6v3l0EWnWQPHaXV5uzo.tfh8HEEXG4/f2XZflylfzp1wnvju', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt123', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(886, 'MUHAMMAD AMANULLAH', NULL, NULL, 0, 1, '$2y$10$Sg8Z7yIV8YFVoBV/whIVJu5bg6qGU7hJyZqqnlBh.0Y/QuiRTQv/e', 0, NULL, '2026-04-13 10:09:09', NULL, 1, NULL, 0, 'std202625swt124', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(887, 'HAMMAD AHMED', NULL, NULL, 0, 1, '$2y$10$NMINR2U4Or4vLKpqUXk8KeUK.x.CnNZb3gJl2F/psEWB6Flg0XodO', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt125', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(888, 'MUHAMMAD UMAIR', NULL, NULL, 0, 1, '$2y$10$2gqsLXGb19st/Dl9e1m30.03OPZt8lt0LLsA5S4/Xb0A2tzI7lGVu', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt126', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(889, 'MUHAMMAD MADNI SHAHID', NULL, NULL, 0, 1, '$2y$10$7yWD63XtRgj1DPAf4BOV/.O6kMhqoT.biUc.SS/ox9KbG.K4Sn7RG', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt127', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(890, 'NEHAL AHMED SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$izcUEccZhuKu96n36JXTSuOkjucHSujsgqADCwmr6BKlLBRxedL2K', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt128', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(891, 'MUHAMMAD HANZALA ATTARI', NULL, NULL, 0, 1, '$2y$10$ADoVC1uTaZz/1.lWz2xCCeAqPC2l0Q5SRMwJXn3s.Bh.w2rO2zT82', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt129', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(892, 'MUHAMMAD AREEB', NULL, NULL, 0, 1, '$2y$10$YsgQeRcRJbXLHJ3Ae.isTek8UDNClm8ceKinXqbMUSmcVLaDRwP8u', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt130', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(893, 'AHMED QAMAR', NULL, NULL, 0, 1, '$2y$10$qvOpCUvzXESqqXHZOulTK.70g0wGK.izZPPLVIprGW/ZI/A6Kj33q', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt131', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(894, 'MUHAMMAD SIKANDER ALI', NULL, NULL, 0, 1, '$2y$10$co46Ujs8z1.wYzqVDBe3lubnCN1XMyjGy3CP6ZpOQz29Huxn1PXCq', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt132', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(895, 'MUHAMMAD BILAL SHEIKH', NULL, NULL, 0, 1, '$2y$10$p7JtXDQBzCAaP8m.4Buv4e3AF.J63DqBnKkEG0M73L2hIHU8QatFy', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt133', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(896, 'ABDULLAH', NULL, NULL, 0, 1, '$2y$10$dvXNt6ZP0BouolNS91CGI.aYrcW2.0y8Bm96bfRAo4EhJPR4gW7OG', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt134', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(897, 'MUHAMMAD OWAIS', NULL, NULL, 0, 1, '$2y$10$r5knZIjJh0wDWuLUCIbwMumbVl43OrjbxX5XY8087PcCUjarcOnqC', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt135', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(898, 'MUHAMMAD UZAIR', NULL, NULL, 0, 1, '$2y$10$S54aaWxZgrK.Cf4NaEUzr.0HJIt/yPWhmAxII8PkqcvXXOjA9B7RG', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt136', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(899, 'UMER RAFI', NULL, NULL, 0, 1, '$2y$10$O/VRIZrHU4Z3d2.mQcvZMe73CSu6yy2Z7kwCQPh5Cl.SuyYGUAEnm', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt137', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(900, 'SMEER FEROZ', NULL, NULL, 0, 1, '$2y$10$Drz20BnO.1z2Jc8zmIxdG.fTIH.GyMVSX6OZN9SqcStPfkeEpwliW', 0, NULL, '2026-04-13 10:09:10', NULL, 1, NULL, 0, 'std202625swt138', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(901, 'MUHAMMAD KABIR', NULL, NULL, 0, 1, '$2y$10$T3MWw81Ey8yzkSM1T.l.Xew5L06a/bJoo3TSw85yCbSDwjTYaXTr6', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt139', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(902, 'MUHAMMAD ZAID JAVAID KHAN', NULL, NULL, 0, 1, '$2y$10$q/dSNYsWKtotroxM3wQeEeVTzOa/bNpbpCwp9htiermO4IHT3.Y3u', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt140', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(903, 'MUHAMMAD MIR HAMZA', NULL, NULL, 0, 1, '$2y$10$UdE468yJ8Ryxnzn7EP9pKOMub0Y53iUMnYf5lcL67jxVd9znHpRYG', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt141', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(904, 'SYED AMAN ALI', NULL, NULL, 0, 1, '$2y$10$p0WBFDTeEZ/sw9sC4pU5Te0cNZdUj/hcqZqsUPZb34JH0IiDxn1oy', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt142', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(905, 'ABDUL SAMAD QURESHI', NULL, NULL, 0, 1, '$2y$10$HCjVdHxhSK6Larm/FNKQv./kEpwRC3nzNw8DK7I22oszsHSZ8PXsy', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt143', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(906, 'MUHAMMAD HUNZALA', NULL, NULL, 0, 1, '$2y$10$YL5yS0xAAdil1D/g3kUCrOVCW/GvldZ14UOF23/S3arZdU9rgw3lK', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt144', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(907, 'ZUBAIR', NULL, NULL, 0, 1, '$2y$10$Jh1TSB0fCBa/kPhj/ZaMG.8Oej1dvGRvLJcgJx5sKUIX4X/9/ZXRa', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625swt145', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(908, 'AAYAN AHMED', NULL, NULL, 0, 1, '$2y$10$AocDKPBVW.ehAFRxDPo2ZOpCNIJdOHm12TGU6nToV7CfSlmrKZHEq', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625eswt01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(909, 'HAFIZ MUHAMMAD MUZAMMIL', NULL, NULL, 0, 1, '$2y$10$hqqqmocLvbq9ZtjcX/aKp.8j6fsPT7yUH/RIRkp6si/1uJ7XY9hjm', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625eswt04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(910, 'HAFIZ MUHAMMAD HAMZA', NULL, NULL, 0, 1, '$2y$10$BeHHm52bB/8RCqYsNh7QJOrSP8QAEJwQPto84HbIzv84JnbxfGOPS', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625eswt05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(911, 'EHTISHAM ALI SOLANGI', NULL, NULL, 0, 1, '$2y$10$NPC1NDXr.o1Qo.JmkSslduLuxI/pQ1aLbUw7dXVczXhsa9xn4o9Se', 0, NULL, '2026-04-13 10:09:11', NULL, 1, NULL, 0, 'std202625eswtii4', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(912, 'MUHAMMAD MUDASSIR', NULL, NULL, 0, 1, '$2y$10$XNGd.FZ2roGjRG.MG1oBjuFFONhg.P4BfZgtyDftNCcV6mP7GRbIu', 0, NULL, '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(913, 'MUHAMMAD WAJDAN SIDDIQUI', NULL, 'aniqueali28@gmail.com', 0, 1, '$2y$10$Daf0/83zreWt4g7GtuBRLeh6KIH0uNKcZDQsd8iNuXMPpy8xEjLO.', 0, NULL, '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(914, 'ZUBAIR AHMED', NULL, '', 0, 1, '$2y$10$dj66Cj.1m9KW2aaME.tYgOuZT3xScMvanevxGK02eD0UW2lz8ZkAG', 0, NULL, '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(915, 'MUHAMMAD MUBASHIR SATTAR', NULL, NULL, 0, 1, '$2y$10$SAJ347PjXOHlqUTSqixHoODAz6W07s.Uxah0GXwVuKag4J4r432Q2', 0, NULL, '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(916, 'HAFIZ KASHAN AHMED', NULL, NULL, 0, 1, '$2y$10$sFnUksSgKpTgLFHbzehcN.Kjk5TopwTkr37wxIox9WuOELe/Tsdru', 0, 'Test', '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(917, 'MUHAMMAD WAIEED BIN TARIQ', NULL, NULL, 0, 1, '$2y$10$AbobEuq/A8G5ee7kER4Ab.JAB3tJDlspZ5PIFeVwZ2Dcm0cEVKZey', 0, 'Test', '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(918, 'AHMAD ALI', NULL, NULL, 0, 1, '$2y$10$c6D1cR3LQDAQp6nHyPz2wO4xGtJfIOhu.h7XIwODyVdpLWIv1eq16', 0, 'TYest', '2026-04-13 10:13:17', NULL, 1, NULL, 0, 'std202625ch07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(921, 'MUHAMMAD BASIM HASHMI', NULL, NULL, 0, 1, '$2y$10$MNHUvoFZG0S09J/haOBrL.mhsFsdZ75KNMDrE63O.5GmXYwYC1m5e', 0, NULL, '2026-04-13 10:13:18', NULL, 1, NULL, 0, 'std202625ch10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(924, 'FAHAD ALI KHAN', NULL, NULL, 0, 1, '$2y$10$7LZtXPUS809RcU81UjxwfuAmnAnB1InlGZblOToJq/eFhpX3NS4t6', 0, NULL, '2026-04-13 10:16:23', NULL, 1, NULL, 0, 'std202625erac01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(925, 'SAAD AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$d2bRQMmlheWJGfFzjUV1K.cEQ1A/Bs2OuuZfqdgUv0H1uEJO0MgpG', 0, NULL, '2026-04-13 10:17:43', NULL, 1, NULL, 0, 'std202625erac03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(926, 'MURAD KHAN', NULL, NULL, 0, 1, '$2y$10$dj0KVOl5Z1qhKvbA4NzmvOhnH2aObg4OysTYfCImC7qiyJrdWzL.y', 0, NULL, '2026-04-13 10:18:24', NULL, 1, NULL, 0, 'std202625erac04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(927, 'MUZAMMIL SALEEM', NULL, NULL, 0, 1, '$2y$10$rqGiV4F7fIZL0QdTjlsXYO5PmY6rzjPcdvI/1f9y1.h.Jh/2R13rO', 0, NULL, '2026-04-13 10:19:06', NULL, 1, NULL, 0, 'std202625erac06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(928, 'MUHAMMAD ABEER', NULL, NULL, 0, 1, '$2y$10$xRZ3F79AUFi2VfKdbJzYkOZQqpJVkBVduPXFTTNUqrVoArOtCkX5m', 0, NULL, '2026-04-13 10:19:42', NULL, 1, NULL, 0, 'std202625erac07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(929, 'MUHAMMAD HAMZA', NULL, NULL, 0, 1, '$2y$10$AHehvQXfasHGYmPCOqPEuOsryYmvcg.wBLzNWJgHFz0ZqZ6d2IkKG', 0, NULL, '2026-04-13 10:20:20', NULL, 1, NULL, 0, 'std202625erac08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(930, 'IRTIZA SHAHZAD', NULL, NULL, 0, 1, '$2y$10$WAwcyQjG1AugTRFoKyTWOuuWb2OfTy0jVLQyziNzDQ349tUwUrfcS', 0, NULL, '2026-04-13 10:22:11', NULL, 1, NULL, 0, 'std202625mtii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(931, 'MUHAMMAD AHSAN AYUB', NULL, NULL, 0, 1, '$2y$10$PsgLmT3g8n3bqmCjUScaKeXOr7lTDK1Txlvn4JYlQu/PKaZE/9dGq', 0, NULL, '2026-04-13 10:25:14', NULL, 1, NULL, 0, 'std202625mtii02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(932, 'HUMAYYUN MIRZA', NULL, NULL, 0, 1, '$2y$10$xavZIJ3myYU4VGgnpGeJp.O94r/xv2JvnRUWdUy95ENSZN.IxsoB2', 0, NULL, '2026-04-13 10:26:08', NULL, 1, NULL, 0, 'std202625mtii03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(933, 'ABDULLAH BIN ZUBAIR', NULL, NULL, 0, 1, '$2y$10$2bUC21HoEoTRK3Gs9Pc0FuJ2AUYNYDAObkPqfy7a83HiuuKN8Qlsi', 0, NULL, '2026-04-13 10:26:40', NULL, 1, NULL, 0, 'std202625mtii04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(934, 'MUHAMMAD ABDULLAH KHAN', NULL, NULL, 0, 1, '$2y$10$AIF6Yy5gP.h/e5Qn40SKyONKZkvWpgSwPQP7xwzZrFvCuveTIYR6K', 0, NULL, '2026-04-13 10:27:11', NULL, 1, NULL, 0, 'std202625etii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(935, 'KHUZIMA HAIDAR', NULL, NULL, 0, 1, '$2y$10$6B0CPw1jo5ig8IZVB403AOa5Ux/Fq3crkIZ//1vY369WMGp39wEgq', 0, NULL, '2026-04-13 10:27:40', NULL, 1, NULL, 0, 'std202625etii02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(936, 'SHAN SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$9/ct4p4KS/ZdssDDWjX10.Xp90hf.i6ISaOcN1ghS.x.D1ysT5p6O', 0, NULL, '2026-04-13 10:28:08', NULL, 1, NULL, 0, 'std202625etii03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(937, 'MUHAMMAD DANIYAL', NULL, NULL, 0, 1, '$2y$10$M65MvYHqI0ThMsXY0gGsBOvrdoj75hd9SbSeB2Ge/nDG.Tst7gBWm', 0, NULL, '2026-04-13 10:28:49', NULL, 1, NULL, 0, 'std202625etii04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(938, 'ALI HASSAN', NULL, NULL, 0, 1, '$2y$10$mCs4KHAQcCq07AWm/zGvGu9If5p2z2ot/zZuIhujezHO5kc3vHwXm', 0, NULL, '2026-04-13 10:29:19', NULL, 1, NULL, 0, 'std202625etii05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(939, 'MUNEEB AHMED MALICK', NULL, NULL, 0, 1, '$2y$10$IAhlbt3ufUPTsFJTMq99beX62Bh8PxkooWVV0qXXl/6sdybY3DRWe', 0, NULL, '2026-04-13 10:30:07', NULL, 1, NULL, 0, 'std202625ctii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(940, 'SHUJA UR REHMAN', NULL, NULL, 0, 1, '$2y$10$YWyj56sjryjuuApDZmHUgeX.hdXrSzbyal3cXwDIZ7LNMO3xJEzuC', 0, NULL, '2026-04-13 10:30:42', NULL, 1, NULL, 0, 'std202625ctii02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(941, 'MUHAMMAD MAHBOOB ALAM KHAN', NULL, NULL, 0, 1, '$2y$10$7z9AGOFtDDOHdTEy7rTUOOoAgB7vSK/WiqeiMXG3VeFvmnB3OonS6', 0, NULL, '2026-04-13 10:31:17', NULL, 1, NULL, 0, 'std202625ctii03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(942, 'MUHAMMAD AHMED', NULL, NULL, 0, 1, '$2y$10$LZqw8EKpCeldP9Dhjjp11u8J5Sc71jsaWX7VrOOroMxcUyQKSZdAa', 0, NULL, '2026-04-13 10:32:05', NULL, 1, NULL, 0, 'std202625citii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(943, 'MUHAMMAD MAAZ ADIL SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$zdmeRnAfuwgd7na1F27Rw.fBb1.IkgP4jysVuUzhiHrBdxxF/0Pfe', 0, NULL, '2026-04-13 10:32:34', NULL, 1, NULL, 0, 'std202625citii02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(944, 'MUHAMMAD NAQI HAIDER', NULL, NULL, 0, 1, '$2y$10$4TBZEKTNSOnFF3qQpcMfn.bbtPGXF61MJRnKys4ugWj7ksOHEoqxC', 0, NULL, '2026-04-13 10:32:59', NULL, 1, NULL, 0, 'std202625citii03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(945, 'MUHAMMAD AZAN ABID', NULL, NULL, 0, 1, '$2y$10$K/jSpBbh8I5xuQ1P4Hbz0OuYfiSUXpPP5T6mulTIMJlAipz3EibCe', 0, NULL, '2026-04-13 10:33:28', NULL, 1, NULL, 0, 'std202625citii04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(946, 'SYED MUHAMMAD ABDULLAH', NULL, NULL, 0, 1, '$2y$10$6QdEF93ytAdmlfxMRrRKXutYkzmn3wjcV3iLImrKcszfWPzHNpQd6', 0, NULL, '2026-04-13 10:35:20', NULL, 1, NULL, 0, 'std202625swtii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(947, 'MUHAMMAD ESSA SABIR', NULL, NULL, 0, 1, '$2y$10$lbvjSVXHJ.4aVmKQicMpweeo3LJzTKqSE3mJQ5x89w802M1Kavv2q', 0, NULL, '2026-04-13 10:35:53', NULL, 1, NULL, 0, 'std202625swtii03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(948, 'MUHAMMAD ANEES', NULL, NULL, 0, 1, '$2y$10$vRpjJBur8jH9P8UApacOlezqphisCxiKdjId7.eszKBXiZP2.fh06', 0, NULL, '2026-04-13 10:36:25', NULL, 1, NULL, 0, 'std202625swtii04', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(949, 'UMAIR', NULL, NULL, 0, 1, '$2y$10$KLKRrO6kmWUCCIQTh1Es2eeoITU6OSlif79BRdlUK9xQuDFaNg896', 0, NULL, '2026-04-13 10:36:56', NULL, 1, NULL, 0, 'std202625swtii05', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(950, 'MUHAMMAD SAAD RAFIQ', NULL, NULL, 0, 1, '$2y$10$R9rNMxI0fudoHWBewyJdPu7JbNiPnLC8OzhqtmYwNPnKqwgGYBphG', 0, NULL, '2026-04-13 10:37:24', NULL, 1, NULL, 0, 'std202625swtii06', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(951, 'ZAHIM AHMED KHAN', NULL, NULL, 0, 1, '$2y$10$kSCqhs0Q.u/wCkkIkyaFd.G/RPyYpzeuA2J890g35ebVJqRgBtcHa', 0, NULL, '2026-04-13 10:37:56', NULL, 1, NULL, 0, 'std202625swtii07', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(952, 'SAIM ALI KHAN', NULL, NULL, 0, 1, '$2y$10$b7XZQCnDfoazr0xRK0.HRuRxAoBJFokXhV95TApmstdRMNF1YGV76', 0, NULL, '2026-04-13 10:38:26', NULL, 1, NULL, 0, 'std202625swtii08', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(953, 'SYED HUZAIFA ZAFAR', NULL, NULL, 0, 1, '$2y$10$1ciSn/JrFMuEoCHNazrKhuYX.rAKbWlNQ8.Q2QgNryewxpv5kVBxy', 0, NULL, '2026-04-13 10:39:00', NULL, 1, NULL, 0, 'std202625swtii09', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(954, 'SAQIB JAWED', NULL, NULL, 0, 1, '$2y$10$mP/PEaE5OrvowJM.Sn1pEOIuFZR8ddsq5fUkr2fh0ZeCO1dr9DDZ.', 0, NULL, '2026-04-13 10:39:26', NULL, 1, NULL, 0, 'std202625swtii10', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(955, 'MUHAMMAD HAMZA JAMAL', NULL, NULL, 0, 1, '$2y$10$RGGUQpZhuQohZ/xV.tl5VOc36JLM8QojeL8tLTekS5GMtH6Yq0yeq', 0, NULL, '2026-04-13 10:39:54', NULL, 1, NULL, 0, 'std202625swtii11', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(956, 'HASNAIN ALI FAZLI', NULL, NULL, 0, 1, '$2y$10$wPH26ahwzyFlDnMEpbEVkuVDinZ2CPhWhkmSRQOvqsXktkuenNaKe', 0, NULL, '2026-04-13 10:40:20', NULL, 1, NULL, 0, 'std202625swtii12', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(957, 'FARHAN KHAN', NULL, NULL, 0, 1, '$2y$10$a4b3Bhef8ZOdYt1BI83oWOm3C/VTYe7X9tgsbYqRQASACkOOSOtAS', 0, NULL, '2026-04-13 10:41:12', NULL, 1, NULL, 0, 'std202625swtii13', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(958, 'SAQIB', NULL, NULL, 0, 1, '$2y$10$m0JFKg5JPoNCjDn6.bzzkOMNjwWP/4OV6R9Uf6VAnh7vwQXYxRVlu', 0, NULL, '2026-04-13 10:41:44', NULL, 1, NULL, 0, 'std202625swtii14', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(959, 'SYED TAHA WAQAR', NULL, NULL, 0, 1, '$2y$10$/EITMFrgqIE0pCxuE081sur.CJnUlLSJR8.rDNMvW6ECkSG4NStTW', 0, NULL, '2026-04-13 10:42:15', NULL, 1, NULL, 0, 'std202625swtii15', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(960, 'MUHAMMAD TAYYAB SIDDIQUI', NULL, NULL, 0, 1, '$2y$10$91RqLE.EYgdSOCTXsq5C1emrpJMqrLpsdzRJJs3hvhzAP6zaJ4ed6', 0, NULL, '2026-04-13 10:43:18', NULL, 1, NULL, 0, 'std202625emtii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(961, 'WAJDAN RAZA', NULL, NULL, 0, 1, '$2y$10$Ipjh4VY9kEnqRLDXjzJXi.Ehdtu08bTVqqqqg0lg6jUk1L6cZIbbW', 0, NULL, '2026-04-13 10:43:44', NULL, 1, NULL, 0, 'std202625emtii02', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(962, 'MUHAMMAD SADIQ HUSSAIN', NULL, NULL, 0, 1, '$2y$10$08E.VNX1OYTsw.Lw4zCYqucmLXOyviL2RIv/feMU1DdfoXIlvKFwm', 0, NULL, '2026-04-13 10:44:34', NULL, 1, NULL, 0, 'std202625emtii03', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(963, 'ABDUL SAMI UL HAQ', NULL, NULL, 0, 1, '$2y$10$eZWPLLoZXlsfagsdvcYYRufRj/GTMNH4wq3VuCxfO0dObH3rCGL4u', 0, NULL, '2026-04-13 10:45:03', NULL, 1, NULL, 0, 'std202625eetii01', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(965, 'Anique Ali', NULL, NULL, 0, 1, '$2y$10$6dkQ0kHpr34dYgZrLeOD6u07KZXU5KOwFxar9wHED8HHEdG7wGgm.', 0, NULL, '2026-05-03 21:27:55', NULL, 1, NULL, 0, 'std2026101', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(966, 'Khadija Rafiq', NULL, NULL, 0, 1, '$2y$10$oot64CdiiSPCsGZvRN4SM.EcbafC1WsS2iYdaboNck4cwtIx0W0PC', 0, NULL, '2026-05-03 22:43:11', NULL, 1, NULL, 0, 'std202620', NULL, 'student', 0.00, NULL, NULL, 0, NULL, NULL, 0, NULL, NULL, NULL, NULL, 'male', NULL, NULL, 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(967, 'Dr Shahid Saleem', NULL, 'chiraghdr@hotmail.com', 0, 1, '$2y$10$gCR/brg8NEbIHEKXRwajS.QRxjve4KAH8Nwqe4dtVxctKaEsgPlXS', 0, NULL, '2026-05-04 09:36:12', NULL, 1, NULL, 0, 'chiraghdr_35e9d000cc2c', NULL, 'admin', 0.00, 2, NULL, 0, 'students,attendance,edit_past_attendance,performance,homework,online_classes,quizzes,registration_form,registration_records,admit_card_builder,id_card_builder,finance,fee_invoices,departments,manage_classes,subjects,timetable,announcements,institution_profile,staff_management,module_management,audit_logs,sms_monitoring', NULL, 0, '+923353898010', NULL, '', NULL, 'male', NULL, 'Vice Principal', 'full_time', '', '', '', '', '', NULL),
(968, 'Mohsin', NULL, 'mosintalha@gmail.com', 0, 1, '$2y$10$vJtuI.pvq9kdv3gRMHrTNOL7ZdXOv3kW58wNh445LZrt0h13kVJRy', 0, NULL, '2026-05-04 09:37:06', NULL, 1, NULL, 0, 'mosintalha_71cd34619a16', NULL, 'hod', NULL, 2, 8, 0, '', NULL, 0, '331 2501302', NULL, '', NULL, 'male', NULL, '', 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(969, 'shakir', NULL, 's.hussainshah88@gmail.com', 0, 1, '$2y$10$atCdHMNtMVNrVvM1L0KAZe1ntIEgn7Uv5sESLRriHZTJyOlYPLVw2', 0, NULL, '2026-05-05 06:48:51', NULL, 1, NULL, 0, 'shussainsh_d96814b93d8c', NULL, '', NULL, 2, NULL, 0, 'students,finance,fee_invoices,departments,announcements,audit_logs', NULL, 0, '312 2280284', NULL, '', NULL, 'male', NULL, '', 'full_time', NULL, NULL, NULL, NULL, NULL, NULL),
(970, 'RAMLA JAHAN', NULL, 'ramlajahanrj00@gmail.com', 0, 1, '$2y$10$nPkcV/9E6YFU9m7HbhRVaurstEqaSGzA9QmGL9sLQKJLJa4rSFwhK', 0, NULL, '2026-05-05 07:00:17', NULL, 1, NULL, 0, 'ramlajahan_cad210dc1438', NULL, '', 0.00, 2, NULL, 0, 'students,finance,fee_invoices,departments,announcements,audit_logs', NULL, 0, '+923131098545', NULL, '', NULL, 'male', NULL, '', 'full_time', '', '', '', '', '', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `user_technologies`
--

CREATE TABLE `user_technologies` (
  `user_id` int(11) NOT NULL,
  `technology_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_technologies`
--

INSERT INTO `user_technologies` (`user_id`, `technology_id`) VALUES
(357, 3),
(358, 3),
(359, 3),
(360, 3),
(361, 3),
(362, 3),
(363, 3),
(364, 3),
(365, 3),
(366, 3),
(367, 3),
(368, 3),
(369, 3),
(370, 3),
(371, 3),
(372, 3),
(373, 3),
(374, 3),
(375, 3),
(376, 3),
(377, 3),
(378, 3),
(379, 3),
(380, 3),
(381, 3),
(382, 3),
(383, 3),
(384, 3),
(385, 3),
(386, 3),
(387, 3),
(388, 3),
(389, 3),
(390, 3),
(391, 3),
(392, 3),
(393, 3),
(394, 3),
(395, 3),
(396, 3),
(397, 3),
(398, 3),
(399, 3),
(400, 3),
(401, 3),
(402, 3),
(403, 3),
(404, 3),
(405, 3),
(406, 3),
(407, 3),
(408, 3),
(409, 3),
(410, 3),
(411, 3),
(412, 3),
(413, 3),
(414, 3),
(415, 3),
(416, 3),
(417, 3),
(418, 3),
(419, 3),
(420, 3),
(421, 3),
(422, 3),
(423, 3),
(424, 3),
(425, 3),
(426, 3),
(427, 3),
(428, 3),
(429, 3),
(430, 3),
(431, 3),
(432, 3),
(433, 3),
(434, 3),
(435, 3),
(436, 3),
(437, 3),
(438, 3),
(439, 4),
(440, 4),
(441, 4),
(442, 4),
(443, 4),
(444, 4),
(445, 4),
(446, 4),
(447, 4),
(448, 4),
(449, 4),
(450, 4),
(451, 4),
(452, 4),
(453, 4),
(454, 4),
(455, 4),
(456, 4),
(457, 4),
(458, 4),
(459, 4),
(460, 4),
(461, 4),
(462, 4),
(463, 4),
(464, 4),
(465, 4),
(466, 4),
(467, 4),
(468, 4),
(469, 4),
(470, 4),
(471, 4),
(472, 4),
(473, 4),
(474, 4),
(475, 4),
(476, 4),
(477, 4),
(478, 4),
(479, 4),
(480, 4),
(481, 4),
(482, 4),
(483, 4),
(484, 4),
(485, 4),
(486, 4),
(487, 4),
(488, 4),
(489, 4),
(490, 4),
(491, 4),
(492, 4),
(493, 4),
(494, 4),
(495, 4),
(496, 4),
(497, 4),
(498, 4),
(499, 4),
(500, 4),
(501, 4),
(502, 4),
(503, 4),
(504, 4),
(505, 4),
(506, 4),
(507, 4),
(508, 4),
(509, 4),
(510, 4),
(511, 4),
(512, 4),
(513, 4),
(514, 4),
(515, 4),
(516, 4),
(517, 4),
(518, 4),
(519, 4),
(520, 4),
(521, 4),
(522, 4),
(523, 4),
(524, 4),
(525, 4),
(526, 4),
(527, 4),
(528, 4),
(529, 4),
(530, 4),
(531, 4),
(532, 4),
(533, 4),
(534, 4),
(535, 4),
(536, 4),
(537, 4),
(538, 4),
(539, 4),
(540, 4),
(541, 4),
(542, 4),
(543, 4),
(544, 4),
(545, 4),
(546, 4),
(547, 4),
(548, 4),
(549, 4),
(550, 4),
(551, 4),
(552, 4),
(553, 4),
(554, 4),
(555, 4),
(556, 4),
(557, 4),
(558, 4),
(559, 4),
(560, 4),
(561, 4),
(562, 4),
(563, 4),
(564, 4),
(565, 4),
(566, 4),
(567, 4),
(568, 4),
(569, 4),
(570, 4),
(571, 4),
(572, 4),
(573, 5),
(574, 5),
(575, 5),
(576, 5),
(577, 5),
(578, 5),
(579, 5),
(580, 5),
(581, 5),
(582, 5),
(583, 5),
(584, 5),
(585, 5),
(586, 5),
(587, 5),
(588, 5),
(589, 5),
(590, 5),
(591, 5),
(592, 5),
(593, 5),
(594, 5),
(595, 5),
(596, 5),
(597, 5),
(598, 5),
(599, 5),
(600, 5),
(601, 5),
(602, 5),
(603, 5),
(604, 5),
(605, 5),
(606, 6),
(607, 6),
(608, 6),
(609, 6),
(610, 6),
(611, 6),
(612, 6),
(613, 6),
(614, 6),
(615, 6),
(616, 6),
(617, 6),
(618, 6),
(619, 6),
(620, 6),
(621, 6),
(622, 6),
(623, 6),
(624, 6),
(625, 6),
(626, 6),
(627, 6),
(628, 6),
(629, 6),
(630, 6),
(631, 6),
(632, 6),
(633, 6),
(634, 6),
(635, 6),
(636, 6),
(637, 6),
(638, 6),
(639, 6),
(640, 6),
(641, 6),
(642, 6),
(643, 6),
(644, 7),
(645, 7),
(646, 7),
(647, 7),
(648, 7),
(649, 7),
(650, 7),
(651, 7),
(652, 7),
(653, 7),
(654, 7),
(655, 7),
(656, 7),
(657, 7),
(658, 7),
(659, 7),
(660, 7),
(661, 7),
(662, 7),
(663, 7),
(664, 7),
(665, 7),
(666, 7),
(667, 7),
(668, 7),
(669, 7),
(670, 7),
(671, 7),
(672, 7),
(673, 7),
(674, 7),
(675, 7),
(676, 7),
(677, 7),
(678, 7),
(679, 7),
(680, 7),
(681, 7),
(682, 7),
(683, 7),
(684, 7),
(685, 7),
(686, 7),
(687, 7),
(688, 7),
(689, 7),
(690, 7),
(691, 7),
(692, 7),
(693, 7),
(694, 7),
(695, 7),
(696, 7),
(697, 7),
(698, 7),
(699, 7),
(700, 7),
(701, 7),
(702, 7),
(703, 7),
(704, 7),
(705, 7),
(706, 7),
(707, 8),
(708, 8),
(709, 8),
(710, 8),
(711, 8),
(712, 8),
(713, 8),
(714, 8),
(715, 8),
(716, 8),
(717, 8),
(718, 8),
(719, 8),
(720, 8),
(721, 8),
(722, 8),
(723, 8),
(724, 8),
(725, 8),
(726, 8),
(727, 8),
(728, 8),
(729, 8),
(730, 8),
(731, 8),
(732, 8),
(733, 8),
(734, 8),
(735, 8),
(736, 8),
(737, 8),
(738, 8),
(739, 8),
(740, 8),
(741, 8),
(742, 8),
(743, 8),
(744, 8),
(745, 8),
(746, 8),
(747, 8),
(748, 8),
(749, 8),
(750, 8),
(751, 8),
(752, 8),
(753, 8),
(754, 8),
(755, 8),
(756, 8),
(757, 8),
(758, 8),
(759, 8),
(760, 8),
(761, 8),
(762, 8),
(764, 2),
(765, 2),
(766, 2),
(767, 2),
(768, 2),
(769, 2),
(770, 2),
(771, 2),
(772, 2),
(773, 2),
(774, 2),
(775, 2),
(776, 2),
(777, 2),
(778, 2),
(779, 2),
(780, 2),
(781, 2),
(782, 2),
(783, 2),
(784, 2),
(785, 2),
(786, 2),
(787, 2),
(788, 2),
(789, 2),
(790, 2),
(791, 2),
(792, 2),
(793, 2),
(794, 2),
(795, 2),
(796, 2),
(797, 2),
(798, 2),
(799, 2),
(800, 2),
(801, 2),
(802, 2),
(803, 2),
(804, 2),
(805, 2),
(806, 2),
(807, 2),
(808, 2),
(809, 2),
(810, 2),
(811, 2),
(812, 2),
(813, 2),
(814, 2),
(815, 2),
(816, 2),
(817, 2),
(818, 2),
(819, 2),
(820, 2),
(821, 2),
(822, 2),
(823, 2),
(824, 2),
(825, 2),
(826, 2),
(827, 2),
(828, 2),
(829, 2),
(830, 2),
(831, 2),
(832, 2),
(833, 2),
(834, 2),
(835, 2),
(836, 2),
(837, 2),
(838, 2),
(839, 2),
(840, 2),
(841, 2),
(842, 2),
(843, 2),
(844, 2),
(845, 2),
(846, 2),
(847, 2),
(848, 2),
(849, 2),
(850, 2),
(851, 2),
(852, 2),
(853, 2),
(854, 2),
(855, 2),
(856, 2),
(857, 2),
(858, 2),
(859, 2),
(860, 2),
(861, 2),
(862, 2),
(863, 2),
(864, 2),
(865, 2),
(866, 2),
(867, 2),
(868, 2),
(869, 2),
(870, 2),
(871, 2),
(872, 2),
(873, 2),
(874, 2),
(875, 2),
(876, 2),
(877, 2),
(878, 2),
(879, 2),
(880, 2),
(881, 2),
(882, 2),
(883, 2),
(884, 2),
(885, 2),
(886, 2),
(887, 2),
(888, 2),
(889, 2),
(890, 2),
(891, 2),
(892, 2),
(893, 2),
(894, 2),
(895, 2),
(896, 2),
(897, 2),
(898, 2),
(899, 2),
(900, 2),
(901, 2),
(902, 2),
(903, 2),
(904, 2),
(905, 2),
(906, 2),
(907, 2),
(908, 2),
(909, 2),
(910, 2),
(911, 2),
(912, 9),
(913, 9),
(914, 9),
(915, 9),
(916, 9),
(917, 9),
(918, 9),
(921, 9),
(924, 7),
(925, 7),
(926, 7),
(927, 7),
(928, 7),
(929, 7),
(930, 4),
(931, 4),
(932, 4),
(933, 4),
(934, 3),
(935, 3),
(936, 3),
(937, 3),
(938, 3),
(939, 5),
(940, 5),
(941, 5),
(942, 8),
(943, 8),
(944, 8),
(945, 8),
(946, 2),
(947, 2),
(948, 2),
(949, 2),
(950, 2),
(951, 2),
(952, 2),
(953, 2),
(954, 2),
(955, 2),
(956, 2),
(957, 2),
(958, 2),
(959, 2),
(960, 4),
(961, 4),
(962, 4),
(963, 3),
(965, 2),
(966, 2),
(968, 2),
(968, 8);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `academic_sessions`
--
ALTER TABLE `academic_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_session` (`institution_id`,`name`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `admin_logs`
--
ALTER TABLE `admin_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_email` (`admin_email`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_created` (`created_at`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `admit_card_configs`
--
ALTER TABLE `admit_card_configs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `api_tokens`
--
ALTER TABLE `api_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `token_2` (`token`);

--
-- Indexes for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_attendance` (`student_id`,`date`,`subject_id`),
  ADD KEY `idx_date` (`date`),
  ADD KEY `idx_student_date` (`student_id`,`date`),
  ADD KEY `idx_attendance_institution` (`institution_id`),
  ADD KEY `idx_attendance_lookup` (`institution_id`,`class_name`,`section`,`date`);

--
-- Indexes for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `inst_sess_idx` (`institution_id`,`session_id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `exams`
--
ALTER TABLE `exams`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `exam_results`
--
ALTER TABLE `exam_results`
  ADD PRIMARY KEY (`id`),
  ADD KEY `exam_id` (`exam_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `subject_id` (`subject_id`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_expense_entry` (`institution_id`,`title`,`amount`,`expense_date`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `fee_invoices`
--
ALTER TABLE `fee_invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_invoice` (`student_id`,`title`,`due_date`,`institution_id`),
  ADD UNIQUE KEY `idx_token` (`token`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_inst_fkeys` (`institution_id`),
  ADD KEY `idx_student_fkeys` (`student_id`),
  ADD KEY `idx_fi_status` (`institution_id`,`status`),
  ADD KEY `idx_fi_duedate` (`institution_id`,`due_date`);

--
-- Indexes for table `fee_payments`
--
ALTER TABLE `fee_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `fee_plans`
--
ALTER TABLE `fee_plans`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_institution` (`institution_id`),
  ADD KEY `idx_type` (`plan_type`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `fee_plan_items`
--
ALTER TABLE `fee_plan_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_plan_id` (`plan_id`),
  ADD KEY `idx_sort_order` (`sort_order`);

--
-- Indexes for table `fee_structures`
--
ALTER TABLE `fee_structures`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `global_attendance`
--
ALTER TABLE `global_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_id` (`student_id`,`att_date`),
  ADD KEY `idx_att_stats` (`institution_id`,`att_date`,`status`),
  ADD KEY `idx_student_date` (`student_id`,`att_date`),
  ADD KEY `idx_inst_date` (`institution_id`,`att_date`);

--
-- Indexes for table `global_attendance_settings`
--
ALTER TABLE `global_attendance_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `institution_id` (`institution_id`);

--
-- Indexes for table `global_attendance_sms`
--
ALTER TABLE `global_attendance_sms`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `global_attendance_sms_logs`
--
ALTER TABLE `global_attendance_sms_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `homework`
--
ALTER TABLE `homework`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `token` (`token`);

--
-- Indexes for table `homework_submissions`
--
ALTER TABLE `homework_submissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_homework` (`student_id`,`homework_id`),
  ADD KEY `homework_id` (`homework_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_hw_student_submit_status` (`student_id`,`submitted_at`,`status`);

--
-- Indexes for table `id_card_configs`
--
ALTER TABLE `id_card_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inst` (`institution_id`);

--
-- Indexes for table `institutions`
--
ALTER TABLE `institutions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `institution_code` (`institution_code`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_status` (`approval_status`),
  ADD KEY `idx_code` (`institution_code`),
  ADD KEY `idx_inst_demo_created` (`is_demo`,`created_at`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ip_address` (`ip_address`),
  ADD KEY `attempt_time` (`attempt_time`);

--
-- Indexes for table `login_logs`
--
ALTER TABLE `login_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `online_classes`
--
ALTER TABLE `online_classes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `performance`
--
ALTER TABLE `performance`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_student` (`student_id`),
  ADD KEY `idx_subject` (`subject_id`),
  ADD KEY `idx_exam_date` (`exam_date`),
  ADD KEY `idx_perf_inst` (`institution_id`),
  ADD KEY `idx_perf_student_date_inst` (`student_id`,`exam_date`,`institution_id`);

--
-- Indexes for table `plans`
--
ALTER TABLE `plans`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `token` (`token`),
  ADD KEY `idx_token` (`token`);

--
-- Indexes for table `quiz_answers`
--
ALTER TABLE `quiz_answers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `attempt_id` (`attempt_id`),
  ADD KEY `question_id` (`question_id`),
  ADD KEY `idx_attempt_question` (`attempt_id`,`question_id`);

--
-- Indexes for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_quiz` (`student_id`,`quiz_id`),
  ADD KEY `quiz_id` (`quiz_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_quiz_student_submit_status` (`student_id`,`submit_time`,`status`),
  ADD KEY `idx_student_quiz` (`student_id`,`quiz_id`);

--
-- Indexes for table `quiz_questions`
--
ALTER TABLE `quiz_questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `quiz_id` (`quiz_id`);

--
-- Indexes for table `rate_limits`
--
ALTER TABLE `rate_limits`
  ADD PRIMARY KEY (`id`),
  ADD KEY `action_type` (`action_type`,`identifier`);

--
-- Indexes for table `rate_limit_log`
--
ALTER TABLE `rate_limit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_identifier_action` (`identifier`,`action`),
  ADD KEY `idx_attempt_time` (`attempt_time`);

--
-- Indexes for table `reg_form_fields`
--
ALTER TABLE `reg_form_fields`
  ADD PRIMARY KEY (`id`),
  ADD KEY `step_id` (`step_id`);

--
-- Indexes for table `reg_form_steps`
--
ALTER TABLE `reg_form_steps`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `reg_session_configs`
--
ALTER TABLE `reg_session_configs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `session_id` (`session_id`);

--
-- Indexes for table `reg_submissions`
--
ALTER TABLE `reg_submissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reference_id` (`reference_id`);

--
-- Indexes for table `reg_submission_data`
--
ALTER TABLE `reg_submission_data`
  ADD PRIMARY KEY (`id`),
  ADD KEY `submission_id` (`submission_id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `sms_queue`
--
ALTER TABLE `sms_queue`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status` (`status`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `idx_status_source` (`status`,`source`);

--
-- Indexes for table `staff_payroll`
--
ALTER TABLE `staff_payroll`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_roll_per_sess` (`institution_id`,`session_id`,`roll_no`),
  ADD KEY `idx_roll_no` (`roll_no`),
  ADD KEY `idx_class` (`class_name`,`section`),
  ADD KEY `idx_student_institution` (`institution_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `idx_inst_status` (`institution_id`,`status`),
  ADD KEY `fee_plan_id` (`fee_plan_id`);

--
-- Indexes for table `student_fee_allocations`
--
ALTER TABLE `student_fee_allocations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `fee_structure_id` (`fee_structure_id`);

--
-- Indexes for table `student_promotion_history`
--
ALTER TABLE `student_promotion_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_subject` (`institution_id`,`class_name`,`subject_name`);

--
-- Indexes for table `system_version`
--
ALTER TABLE `system_version`
  ADD PRIMARY KEY (`module`);

--
-- Indexes for table `technologies`
--
ALTER TABLE `technologies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `dept_id` (`dept_id`);

--
-- Indexes for table `timetables`
--
ALTER TABLE `timetables`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `idx_teacher_time` (`staff_id`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `idx_timetable_overlap` (`institution_id`,`class_name`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `idx_timetable_teacher` (`institution_id`,`staff_id`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `idx_timetable_room` (`institution_id`,`room_number`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `technology_id` (`technology_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `slug` (`slug`),
  ADD UNIQUE KEY `unique_username` (`username`),
  ADD KEY `idx_institution` (`institution_id`),
  ADD KEY `idx_users_demo_created` (`is_demo`,`created_at`);

--
-- Indexes for table `user_technologies`
--
ALTER TABLE `user_technologies`
  ADD PRIMARY KEY (`user_id`,`technology_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `technology_id` (`technology_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `academic_sessions`
--
ALTER TABLE `academic_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=246;

--
-- AUTO_INCREMENT for table `admin_logs`
--
ALTER TABLE `admin_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=325;

--
-- AUTO_INCREMENT for table `admit_card_configs`
--
ALTER TABLE `admit_card_configs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `api_tokens`
--
ALTER TABLE `api_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `exams`
--
ALTER TABLE `exams`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_results`
--
ALTER TABLE `exam_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `fee_invoices`
--
ALTER TABLE `fee_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3474;

--
-- AUTO_INCREMENT for table `fee_payments`
--
ALTER TABLE `fee_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `fee_plans`
--
ALTER TABLE `fee_plans`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `fee_plan_items`
--
ALTER TABLE `fee_plan_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=105;

--
-- AUTO_INCREMENT for table `fee_structures`
--
ALTER TABLE `fee_structures`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `global_attendance`
--
ALTER TABLE `global_attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1203;

--
-- AUTO_INCREMENT for table `global_attendance_settings`
--
ALTER TABLE `global_attendance_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=157;

--
-- AUTO_INCREMENT for table `global_attendance_sms`
--
ALTER TABLE `global_attendance_sms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `global_attendance_sms_logs`
--
ALTER TABLE `global_attendance_sms_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=263;

--
-- AUTO_INCREMENT for table `homework`
--
ALTER TABLE `homework`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `homework_submissions`
--
ALTER TABLE `homework_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `id_card_configs`
--
ALTER TABLE `id_card_configs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `institutions`
--
ALTER TABLE `institutions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT for table `login_logs`
--
ALTER TABLE `login_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=122;

--
-- AUTO_INCREMENT for table `online_classes`
--
ALTER TABLE `online_classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `performance`
--
ALTER TABLE `performance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `plans`
--
ALTER TABLE `plans`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quizzes`
--
ALTER TABLE `quizzes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `quiz_answers`
--
ALTER TABLE `quiz_answers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `quiz_questions`
--
ALTER TABLE `quiz_questions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `rate_limits`
--
ALTER TABLE `rate_limits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rate_limit_log`
--
ALTER TABLE `rate_limit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=169;

--
-- AUTO_INCREMENT for table `reg_form_fields`
--
ALTER TABLE `reg_form_fields`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `reg_form_steps`
--
ALTER TABLE `reg_form_steps`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `reg_session_configs`
--
ALTER TABLE `reg_session_configs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reg_submissions`
--
ALTER TABLE `reg_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reg_submission_data`
--
ALTER TABLE `reg_submission_data`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sms_queue`
--
ALTER TABLE `sms_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2604;

--
-- AUTO_INCREMENT for table `staff_payroll`
--
ALTER TABLE `staff_payroll`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=953;

--
-- AUTO_INCREMENT for table `student_fee_allocations`
--
ALTER TABLE `student_fee_allocations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_promotion_history`
--
ALTER TABLE `student_promotion_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `technologies`
--
ALTER TABLE `technologies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `timetables`
--
ALTER TABLE `timetables`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=971;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_attendance_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `departments`
--
ALTER TABLE `departments`
  ADD CONSTRAINT `departments_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `exams`
--
ALTER TABLE `exams`
  ADD CONSTRAINT `exams_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `exam_results`
--
ALTER TABLE `exam_results`
  ADD CONSTRAINT `exam_results_ibfk_1` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `exam_results_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `exam_results_ibfk_3` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `expenses`
--
ALTER TABLE `expenses`
  ADD CONSTRAINT `expenses_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_invoices`
--
ALTER TABLE `fee_invoices`
  ADD CONSTRAINT `fee_invoices_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fee_invoices_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_payments`
--
ALTER TABLE `fee_payments`
  ADD CONSTRAINT `fee_payments_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fee_payments_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_plan_items`
--
ALTER TABLE `fee_plan_items`
  ADD CONSTRAINT `fee_plan_items_ibfk_1` FOREIGN KEY (`plan_id`) REFERENCES `fee_plans` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_structures`
--
ALTER TABLE `fee_structures`
  ADD CONSTRAINT `fee_structures_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `homework`
--
ALTER TABLE `homework`
  ADD CONSTRAINT `homework_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `homework_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `homework_submissions`
--
ALTER TABLE `homework_submissions`
  ADD CONSTRAINT `homework_submissions_ibfk_1` FOREIGN KEY (`homework_id`) REFERENCES `homework` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `homework_submissions_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `performance`
--
ALTER TABLE `performance`
  ADD CONSTRAINT `performance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `performance_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD CONSTRAINT `quizzes_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quiz_answers`
--
ALTER TABLE `quiz_answers`
  ADD CONSTRAINT `quiz_answers_ibfk_1` FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `quiz_answers_ibfk_2` FOREIGN KEY (`question_id`) REFERENCES `quiz_questions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD CONSTRAINT `quiz_attempts_ibfk_1` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `quiz_attempts_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quiz_questions`
--
ALTER TABLE `quiz_questions`
  ADD CONSTRAINT `quiz_questions_ibfk_1` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `reg_form_fields`
--
ALTER TABLE `reg_form_fields`
  ADD CONSTRAINT `reg_form_fields_ibfk_1` FOREIGN KEY (`step_id`) REFERENCES `reg_form_steps` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `reg_submission_data`
--
ALTER TABLE `reg_submission_data`
  ADD CONSTRAINT `reg_submission_data_ibfk_1` FOREIGN KEY (`submission_id`) REFERENCES `reg_submissions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_fee_allocations`
--
ALTER TABLE `student_fee_allocations`
  ADD CONSTRAINT `student_fee_allocations_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_fee_allocations_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_fee_allocations_ibfk_3` FOREIGN KEY (`fee_structure_id`) REFERENCES `fee_structures` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `technologies`
--
ALTER TABLE `technologies`
  ADD CONSTRAINT `technologies_ibfk_1` FOREIGN KEY (`dept_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `timetables`
--
ALTER TABLE `timetables`
  ADD CONSTRAINT `timetables_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `timetables_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
