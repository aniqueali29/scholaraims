-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Aug 30, 2026 at 08:52 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `scholaraims`
--

-- --------------------------------------------------------

--
-- Table structure for table `student_notifications`
--

CREATE TABLE `student_notifications` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `source_type` varchar(32) NOT NULL,
  `source_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` varchar(500) NOT NULL DEFAULT '',
  `route` varchar(100) NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `read_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_student_source` (`student_id`,`source_type`,`source_id`),
  KEY `idx_student_notifications_unread` (`institution_id`,`student_id`,`is_read`,`created_at`),
  KEY `idx_student_notifications_source` (`institution_id`,`source_type`,`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_accounts`
--

CREATE TABLE `accounting_accounts` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `account_code` varchar(40) NOT NULL,
  `account_name` varchar(120) NOT NULL,
  `account_type` enum('asset','liability','equity','income','expense') NOT NULL,
  `normal_balance` enum('debit','credit') NOT NULL DEFAULT 'debit',
  `opening_balance` decimal(14,2) NOT NULL DEFAULT 0.00,
  `is_cash_account` tinyint(1) NOT NULL DEFAULT 0,
  `is_bank_account` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_account_mappings`
--

CREATE TABLE `accounting_account_mappings` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `mapping_key` varchar(50) NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_voucher_types`
--

CREATE TABLE `accounting_voucher_types` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `type_code` varchar(10) NOT NULL,
  `label` varchar(80) NOT NULL,
  `prefix` varchar(20) NOT NULL,
  `affects_cashbook` tinyint(1) NOT NULL DEFAULT 0,
  `affects_bankbook` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_voucher_sequences`
--

CREATE TABLE `accounting_voucher_sequences` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `type_code` varchar(10) NOT NULL,
  `fiscal_year` varchar(20) NOT NULL,
  `next_seq` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_vouchers`
--

CREATE TABLE `accounting_vouchers` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `voucher_type_id` int(10) unsigned NOT NULL,
  `voucher_no` varchar(60) NOT NULL,
  `voucher_date` date NOT NULL,
  `fiscal_year` varchar(20) NOT NULL,
  `description` text DEFAULT NULL,
  `source_module` varchar(40) DEFAULT NULL,
  `source_id` int(10) unsigned DEFAULT NULL,
  `status` enum('draft','posted','void') NOT NULL DEFAULT 'posted',
  `created_by` int(10) unsigned DEFAULT NULL,
  `posted_at` timestamp NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_ledger_entries`
--

CREATE TABLE `accounting_ledger_entries` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `voucher_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `entry_date` date NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `debit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `credit` decimal(14,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `academic_risk_settings`
--

CREATE TABLE `academic_risk_settings` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `enable_min_average` tinyint(1) NOT NULL DEFAULT 1,
  `min_average_source` enum('baseline','custom') NOT NULL DEFAULT 'baseline',
  `custom_min_average` decimal(5,2) DEFAULT NULL,
  `enable_failed_subjects` tinyint(1) NOT NULL DEFAULT 1,
  `failed_subjects_threshold` int(11) NOT NULL DEFAULT 2,
  `enable_min_attendance` tinyint(1) NOT NULL DEFAULT 1,
  `min_attendance_source` enum('institutional','custom') NOT NULL DEFAULT 'institutional',
  `custom_min_attendance` decimal(5,2) DEFAULT NULL,
  `enable_decline` tinyint(1) NOT NULL DEFAULT 0,
  `decline_threshold` decimal(5,2) NOT NULL DEFAULT 10.00,
  `enable_missing_assessments` tinyint(1) NOT NULL DEFAULT 0,
  `missing_assessments_threshold` int(11) NOT NULL DEFAULT 3,
  `trigger_mode` enum('any','min_2','all') NOT NULL DEFAULT 'any',
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `session_name` varchar(50) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `academic_class_sections`
--

CREATE TABLE `academic_class_sections` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(10) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `academic_classes`
--

CREATE TABLE `academic_classes` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `academic_year_no` tinyint(3) unsigned DEFAULT NULL,
  `sequence_no` smallint(5) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admit_card_configs`
--

CREATE TABLE `admit_card_configs` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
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
  `logo_style` varchar(20) DEFAULT 'normal',
  `show_watermark` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `audience` enum('all','students','parents','teachers') DEFAULT 'all',
  `target_class` varchar(50) DEFAULT 'all',
  `priority` varchar(20) DEFAULT 'info',
  `category` varchar(50) DEFAULT 'General',
  `attachment_path` varchar(255) DEFAULT NULL,
  `show_login_popup` tinyint(1) NOT NULL DEFAULT 0,
  `popup_delay_seconds` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `api_tokens`
--

CREATE TABLE `api_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assessment_events`
--

CREATE TABLE `assessment_events` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `academic_session_id` int(11) NOT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `max_marks` decimal(6,2) NOT NULL DEFAULT 100.00,
  `date_conducted` date DEFAULT NULL,
  `status` enum('Active','Closed') DEFAULT 'Active',
  `created_by` int(11) DEFAULT NULL,
  `source_type` varchar(20) NOT NULL DEFAULT 'manual',
  `source_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `lecture_start` char(5) NOT NULL DEFAULT '',
  `late_requested_at` datetime DEFAULT NULL,
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `subject_id` int(11) NOT NULL DEFAULT 0,
  `class_name` varchar(50) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `eligible_count` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('present','absent','late','excused') DEFAULT 'present',
  `check_in_time` time DEFAULT NULL,
  `marked_by` int(11) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_sessions`
--

CREATE TABLE `attendance_sessions` (
  `lecture_start` char(5) NOT NULL DEFAULT '',
  `schedule_shift` varchar(20) NOT NULL DEFAULT '',
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(50) DEFAULT NULL,
  `subject_id` int(11) NOT NULL DEFAULT 0,
  `technology_id` int(11) DEFAULT NULL,
  `eligible_count` int(10) UNSIGNED DEFAULT NULL,
  `timetable_start` time DEFAULT NULL,
  `timetable_end` time DEFAULT NULL,
  `timetable_override` tinyint(1) NOT NULL DEFAULT 0,
  `token` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `created_by` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `backup_jobs`
--

CREATE TABLE `backup_jobs` (
  `id` int(11) NOT NULL,
  `job_token` varchar(64) NOT NULL,
  `backup_lock` varchar(100) DEFAULT NULL,
  `type` varchar(30) DEFAULT 'daily',
  `status` varchar(30) DEFAULT 'pending',
  `current_stage` varchar(50) DEFAULT 'initializing',
  `progress` int(11) DEFAULT 0,
  `file_path` varchar(255) DEFAULT NULL,
  `file_size` bigint(20) DEFAULT 0,
  `checksum_sha256` varchar(64) DEFAULT NULL,
  `drive_file_id` varchar(100) DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `backup_settings`
--

CREATE TABLE `backup_settings` (
  `id` int(11) NOT NULL DEFAULT 1,
  `enabled` tinyint(1) DEFAULT 1,
  `frequency` varchar(20) DEFAULT 'daily',
  `preferred_time` varchar(10) DEFAULT '02:00',
  `include_db` tinyint(1) DEFAULT 1,
  `include_uploads` tinyint(1) DEFAULT 1,
  `include_code` tinyint(1) DEFAULT 0,
  `retention_daily` int(11) DEFAULT 7,
  `retention_weekly` int(11) DEFAULT 4,
  `retention_monthly` int(11) DEFAULT 3,
  `gdrive_connected` tinyint(1) DEFAULT 0,
  `gdrive_client_id` varchar(255) DEFAULT NULL,
  `gdrive_client_secret` varchar(255) DEFAULT NULL,
  `gdrive_email` varchar(150) DEFAULT NULL,
  `gdrive_refresh_token` text DEFAULT NULL,
  `gdrive_quota_used` bigint(20) DEFAULT 0,
  `gdrive_quota_total` bigint(20) DEFAULT 0,
  `last_backup_at` datetime DEFAULT NULL,
  `last_backup_status` varchar(20) DEFAULT 'none',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `archived_at` datetime DEFAULT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `hod_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Organizational department master for staff. This is intentionally
-- separate from academic programs stored in `departments`.
--

CREATE TABLE `staff_departments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `source_role_id` int(11) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `code` varchar(30) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_departments_name` (`institution_id`,`name`),
  UNIQUE KEY `uq_staff_departments_source_role` (`institution_id`,`source_role_id`),
  KEY `idx_staff_departments_active` (`institution_id`,`is_active`,`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `email_logs`
--

CREATE TABLE `email_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `message_id` char(36) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `recipient` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `template_key` varchar(100) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'failed',
  `provider_status` varchar(30) DEFAULT NULL,
  `provider_message_id` varchar(255) DEFAULT NULL,
  `tracking_mode` varchar(20) NOT NULL DEFAULT 'unknown',
  `error_message` text DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `bounced_at` datetime DEFAULT NULL,
  `compliance_status` varchar(30) DEFAULT NULL,
  `compliance_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `email_queue`
--

CREATE TABLE `email_queue` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `message_id` char(36) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `recipient` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `template_key` varchar(100) NOT NULL,
  `channel` varchar(30) NOT NULL DEFAULT 'GENERAL',
  `policy_version` varchar(20) NOT NULL DEFAULT 'v1',
  `business_type` varchar(64) DEFAULT NULL,
  `business_id` varchar(100) DEFAULT NULL,
  `recipient_owner_type` varchar(32) DEFAULT NULL,
  `recipient_owner_id` bigint(20) UNSIGNED DEFAULT NULL,
  `idempotency_key` varchar(128) DEFAULT NULL,
  `body_html` mediumtext NOT NULL,
  `priority` varchar(20) NOT NULL DEFAULT 'normal',
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `claim_token` char(64) DEFAULT NULL,
  `lease_expires_at` datetime DEFAULT NULL,
  `delivery_started_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `scheduled_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `provider_message_id` varchar(255) DEFAULT NULL,
  `tracking_mode` varchar(20) NOT NULL DEFAULT 'unknown',
  `final_confirmation_due_at` datetime DEFAULT NULL,
  `accepted_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `bounced_at` datetime DEFAULT NULL,
  `dead_letter_reason` varchar(1000) DEFAULT NULL,
  `compliance_status` varchar(30) DEFAULT NULL,
  `compliance_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `email_template_overrides`
--

CREATE TABLE `email_template_overrides` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `institution_id` int(11) NOT NULL,
  `template_key` varchar(100) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `intro` text NOT NULL,
  `note` text DEFAULT NULL,
  `button_text` varchar(100) DEFAULT NULL,
  `button_url` text DEFAULT NULL,
  `updated_by` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `exam_policies`
--

CREATE TABLE `exam_policies` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `name` varchar(120) NOT NULL DEFAULT 'Default Exam Policy',
  `board_label` varchar(120) NOT NULL DEFAULT 'Examination Board',
  `result_label` varchar(80) NOT NULL DEFAULT 'Result',
  `pass_percentage` decimal(5,2) NOT NULL DEFAULT 40.00,
  `grace_marks_limit` decimal(6,2) NOT NULL DEFAULT 0.00,
  `is_default` tinyint(1) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `exam_policy_components`
--

CREATE TABLE `exam_policy_components` (
  `id` int(10) unsigned NOT NULL,
  `policy_id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `component_key` varchar(40) NOT NULL,
  `label` varchar(100) NOT NULL,
  `weight_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  `max_marks` decimal(8,2) NOT NULL DEFAULT 100.00,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admit_card_clearance_rules`
--

CREATE TABLE `admit_card_clearance_rules` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `policy_id` int(10) unsigned DEFAULT NULL,
  `rule_group` varchar(80) NOT NULL DEFAULT 'default',
  `fee_head_label` varchar(120) NOT NULL,
  `fee_plan_item_id` int(10) unsigned DEFAULT NULL,
  `required_status` enum('paid','not_overdue','zero_balance') NOT NULL DEFAULT 'zero_balance',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `examination_results`
--

CREATE TABLE `examination_results` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `academic_session_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `policy_id` int(10) unsigned DEFAULT NULL,
  `sessional_marks` decimal(6,2) DEFAULT NULL,
  `board_marks` decimal(6,2) DEFAULT NULL,
  `theory_marks` decimal(6,2) DEFAULT NULL,
  `practical_marks` decimal(6,2) DEFAULT NULL,
  `component_marks` longtext DEFAULT NULL,
  `raw_percentage` decimal(5,2) DEFAULT NULL,
  `weighted_percentage` decimal(5,2) DEFAULT NULL,
  `grace_marks` decimal(5,2) NOT NULL DEFAULT 0.00,
  `final_percentage` decimal(5,2) DEFAULT NULL,
  `grade` varchar(10) DEFAULT NULL,
  `status` enum('not_entered','pass','fail','grace','absent','withheld') NOT NULL DEFAULT 'not_entered',
  `is_absent` tinyint(1) NOT NULL DEFAULT 0,
  `is_withheld` tinyint(1) NOT NULL DEFAULT 0,
  `withheld_reason` varchar(255) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `entered_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_sbte_registrations`
--

CREATE TABLE IF NOT EXISTS sbte_dispatch_corrections (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    registration_id BIGINT UNSIGNED NOT NULL,
    revision CHAR(64) NOT NULL,
    before_json LONGTEXT NOT NULL,
    proposed_json LONGTEXT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_by INT NOT NULL,
    requested_at DATETIME NOT NULL,
    state ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
    decided_by INT NULL,
    decided_at DATETIME NULL,
    decision_note VARCHAR(500) NULL,
    pending_registration BIGINT UNSIGNED GENERATED ALWAYS AS (IF(state='pending',registration_id,NULL)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sbte_pending (institution_id,pending_registration),
    KEY ix_sbte_queue (institution_id,state,id),
    KEY ix_sbte_requester (institution_id,requested_by,id),
    CHECK (state NOT IN ('approved','rejected') OR decided_by<>requested_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_sbte_registrations` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `academic_session_id` int(11) NOT NULL,
  `registration_form_number` varchar(100) DEFAULT NULL,
  `form_issue_date` date DEFAULT NULL,
  `total_fees` decimal(12,2) DEFAULT NULL,
  `received_date` date DEFAULT NULL,
  `challan_number` varchar(100) DEFAULT NULL,
  `form_returned_date` date DEFAULT NULL,
  `sbte_forward_date` date DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sbte_student_session` (`institution_id`,`student_id`,`academic_session_id`),
  KEY `idx_sbte_session` (`institution_id`,`academic_session_id`),
  KEY `idx_sbte_registration_no` (`institution_id`,`registration_form_number`),
  KEY `idx_sbte_challan_no` (`institution_id`,`challan_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_sbte_fee_entries`
--

CREATE TABLE `student_sbte_fee_entries` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `registration_id` bigint(20) UNSIGNED NOT NULL,
  `sequence_no` tinyint(3) UNSIGNED NOT NULL,
  `fee_type` enum('registration','late_fee') NOT NULL DEFAULT 'late_fee',
  `amount` decimal(12,2) DEFAULT NULL,
  `bank_submission_date` date DEFAULT NULL,
  `challan_number` varchar(100) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sbte_fee_round` (`institution_id`,`registration_id`,`sequence_no`),
  KEY `idx_sbte_fee_registration` (`institution_id`,`registration_id`),
  KEY `idx_sbte_fee_challan` (`institution_id`,`challan_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `vendor_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `bill_number` varchar(100) DEFAULT NULL,
  `category` varchar(100) DEFAULT 'General',
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','bank','cheque','online') NOT NULL DEFAULT 'cash',
  `status` enum('draft','submitted','approved','rejected','paid') NOT NULL DEFAULT 'paid',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `voucher_id` int(11) DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `expense_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `added_by` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expense_vendors`
--

CREATE TABLE `expense_vendors` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `vendor_name` varchar(150) NOT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `ntn_tax_number` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expense_items`
--

CREATE TABLE `expense_items` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `expense_id` int(11) NOT NULL,
  `item_description` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_concession_policies`
--

CREATE TABLE `fee_concession_policies` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `fee_plan_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `discount_type` enum('fixed','percent') NOT NULL DEFAULT 'fixed',
  `discount_value` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount_scope` enum('package','tuition') NOT NULL DEFAULT 'package',
  `payment_condition` enum('none','lump_sum') NOT NULL DEFAULT 'none',
  `academic_year_no` tinyint(3) unsigned DEFAULT NULL,
  `session_id` int(11) DEFAULT NULL,
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL,
  `reason` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Authority-approved fee concessions
--

CREATE TABLE `fee_exemptions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `admission_id` int(11) NOT NULL,
  `status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `active_request_key` varchar(100) GENERATED ALWAYS AS (case when `status` = 'pending' then concat(`institution_id`,'_',`student_id`,'_',`session_id`) else NULL end) STORED,
  `requested_concession_type` enum('Quarter','Half','Full','Exempted','None') NOT NULL DEFAULT 'Exempted',
  `previous_concession_type` varchar(50) DEFAULT NULL,
  `amendment_snapshot` json DEFAULT NULL,
  `requested_fee_scope` enum('admission','tuition','both') DEFAULT NULL,
  `adjustment_mode` enum('standard','paid_advance_two_months','paid_mixed_three_months','paid_mixed_first_month','future_amendment','settled_reversal','paid_lump_sum_10') NOT NULL DEFAULT 'standard',
  `reason` varchar(500) NOT NULL,
  `authority_reference` varchar(150) NOT NULL,
  `external_reference` varchar(150) DEFAULT NULL,
  `requested_by_user_id` int(11) DEFAULT NULL,
  `approved_by_user_id` int(11) DEFAULT NULL,
  `rejected_by_user_id` int(11) DEFAULT NULL,
  `rejection_reason` varchar(500) DEFAULT NULL,
  `cancelled_by_user_id` int(11) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` varchar(500) DEFAULT NULL,
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `approved_at` datetime DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fee_exemption_active_request` (`active_request_key`),
  KEY `idx_fee_exemption_queue` (`institution_id`,`status`,`requested_at`),
  KEY `idx_fee_exemption_admission` (`institution_id`,`admission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_exemption_assignees`
--

CREATE TABLE `fee_exemption_assignees` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `exemption_id` bigint(20) unsigned NOT NULL,
  `approver_user_id` int(11) NOT NULL,
  `assigned_by_user_id` int(11) DEFAULT NULL,
  `assignment_status` enum('pending','completed','closed') NOT NULL DEFAULT 'pending',
  `closure_reason` enum('reassigned','peer_decided','legacy_unknown','request_cancelled') DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fee_exemption_assignee` (`institution_id`,`exemption_id`,`approver_user_id`),
  KEY `idx_fee_exemption_assignee_lookup` (`institution_id`,`approver_user_id`,`assignment_status`),
  KEY `idx_fee_exemption_assignee_exemption` (`institution_id`,`exemption_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_invoices`
--

CREATE TABLE `finance_follow_up_cases` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `student_name` varchar(150) NOT NULL,
  `roll_no` varchar(100) DEFAULT NULL,
  `issue_type` varchar(40) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'open',
  `note` text NOT NULL,
  `assigned_to_user_id` int(11) DEFAULT NULL,
  `follow_up_date` date DEFAULT NULL,
  `active_key` varchar(100) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_finance_follow_up_active` (`institution_id`,`active_key`),
  KEY `idx_finance_follow_up_student` (`institution_id`,`student_id`,`updated_at`),
  KEY `idx_finance_follow_up_queue` (`institution_id`,`status`,`follow_up_date`),
  KEY `idx_finance_follow_up_assignee` (`institution_id`,`assigned_to_user_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `finance_follow_up_events` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `case_id` bigint(20) UNSIGNED NOT NULL,
  `event_type` varchar(30) NOT NULL,
  `from_status` varchar(30) DEFAULT NULL,
  `to_status` varchar(30) NOT NULL,
  `note` text NOT NULL,
  `assigned_to_user_id` int(11) DEFAULT NULL,
  `follow_up_date` date DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_finance_follow_up_event_case` (`institution_id`,`case_id`,`created_at`),
  CONSTRAINT `fk_finance_follow_up_event_case` FOREIGN KEY (`case_id`) REFERENCES `finance_follow_up_cases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_invoices` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `fee_plan_id` int(11) DEFAULT NULL,
  `installment_group_id` int(10) unsigned DEFAULT NULL,
  `installment_no` tinyint(3) unsigned DEFAULT NULL,
  `installment_count` tinyint(3) unsigned DEFAULT NULL,
  `academic_year_no` tinyint(3) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `due_date` date NOT NULL,
  `issued_at` datetime DEFAULT NULL,
  `issued_by` int(11) DEFAULT NULL,
  `billing_run_key` varchar(64) DEFAULT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `discount_amount` decimal(10,2) DEFAULT 0.00,
  `discount_reason` varchar(255) DEFAULT NULL,
  `paid_amount` decimal(10,2) DEFAULT 0.00,
  `status` enum('paid','partial','unpaid','overdue','cancelled','exempted') DEFAULT 'unpaid',
  `active_identity_due_date` date GENERATED ALWAYS AS (CASE WHEN `status` = 'cancelled' THEN NULL ELSE `due_date` END) STORED,
  `consumer_number` varchar(50) DEFAULT NULL,
  `challan_sequence_no` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `token` varchar(64) DEFAULT NULL,
  `email_sent` tinyint(1) DEFAULT 0,
  `late_fee_applied` tinyint(1) DEFAULT 0,
  `late_fee_amount` decimal(10,2) DEFAULT 0.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserves every superseded bank-facing voucher identity while the financial invoice remains unchanged.
CREATE TABLE `fee_voucher_reissues` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `old_consumer_number` varchar(50) DEFAULT NULL,
  `new_consumer_number` varchar(50) NOT NULL,
  `old_token` varchar(64) DEFAULT NULL,
  `new_token` varchar(64) NOT NULL,
  `old_due_date` date NOT NULL,
  `new_due_date` date NOT NULL,
  `reason` varchar(500) NOT NULL,
  `reissued_by_user_id` int(11) DEFAULT NULL,
  `reissued_by_email` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fee_voucher_reissue_new_ref` (`institution_id`,`new_consumer_number`),
  UNIQUE KEY `uq_fee_voucher_reissue_new_token` (`new_token`),
  KEY `idx_fee_voucher_reissue_invoice` (`institution_id`,`invoice_id`,`created_at`),
  KEY `idx_fee_voucher_reissue_student` (`institution_id`,`student_id`),
  KEY `idx_fee_voucher_reissue_old_ref` (`institution_id`,`old_consumer_number`),
  KEY `idx_fee_voucher_reissue_old_token` (`old_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FoxPro installment snapshots are audit-only and do not alter live invoice/payment totals.
CREATE TABLE `fee_legacy_year_balances` (
  `id` bigint(20) unsigned NOT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `source_hash` char(64) NOT NULL,
  `source_record_index` int(10) unsigned NOT NULL,
  `legacy_roll_no` varchar(64) NOT NULL,
  `academic_year_no` tinyint(3) unsigned NOT NULL,
  `annual_ceiling` decimal(12,2) NOT NULL DEFAULT 0.00,
  `recorded_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `retained_credit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `imported_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_legacy_installments` (
  `id` bigint(20) unsigned NOT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `source_hash` char(64) NOT NULL,
  `source_record_index` int(10) unsigned NOT NULL,
  `legacy_roll_no` varchar(64) NOT NULL,
  `installment_no` tinyint(3) unsigned NOT NULL,
  `academic_year_no` tinyint(3) unsigned NOT NULL,
  `legacy_date` date DEFAULT NULL,
  `challan_number` varchar(50) DEFAULT NULL,
  `paid_flag` tinyint(1) NOT NULL DEFAULT 0,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_date` date DEFAULT NULL,
  `payment_time` varchar(10) DEFAULT NULL,
  `cashier_code` varchar(50) DEFAULT NULL,
  `imported_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_challan_sequences`
--

CREATE TABLE `emergency_receipt_sequences` (
  `institution_id` int(11) NOT NULL,
  `sequence_year` smallint(5) unsigned NOT NULL,
  `next_sequence` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`institution_id`,`sequence_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `emergency_receipt_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `batch_code` varchar(40) NOT NULL,
  `serial_start` int(10) unsigned NOT NULL,
  `serial_end` int(10) unsigned NOT NULL,
  `quantity` smallint(5) unsigned NOT NULL,
  `status` enum('open','closed') NOT NULL DEFAULT 'open',
  `assigned_to` varchar(120) DEFAULT NULL,
  `assigned_to_user_id` int(11) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `issued_by` int(11) DEFAULT NULL,
  `printed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`), UNIQUE KEY `uq_emergency_batch_code` (`institution_id`,`batch_code`),
  KEY `idx_emergency_batches_status` (`institution_id`,`status`,`created_at`),
  KEY `idx_emergency_batch_custodian` (`institution_id`,`assigned_to_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `emergency_receipt_batch_custody` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `batch_id` bigint(20) unsigned NOT NULL,
  `from_user_id` int(11) DEFAULT NULL,
  `to_user_id` int(11) NOT NULL,
  `transferred_by` int(11) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `transferred_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_emergency_custody_batch` (`institution_id`,`batch_id`,`transferred_at`),
  CONSTRAINT `fk_emergency_custody_batch` FOREIGN KEY (`batch_id`) REFERENCES `emergency_receipt_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `emergency_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL, `batch_id` bigint(20) unsigned NOT NULL,
  `receipt_code` varchar(40) NOT NULL, `verification_code` char(12) NOT NULL,
  `status` enum('available','reconciled','void','lost') NOT NULL DEFAULT 'available',
  `student_id` int(11) DEFAULT NULL, `handwritten_roll_no` varchar(64) DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL, `received_date` date DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL, `reconciled_by` int(11) DEFAULT NULL,
  `fee_purpose` varchar(120) DEFAULT NULL,
  `handwritten_fee_description` varchar(255) DEFAULT NULL,
  `target_kind` enum('invoice','assignment','unapplied','form_voucher') DEFAULT NULL,
  `target_id` int(11) DEFAULT NULL,
  `payer_name` varchar(150) DEFAULT NULL,
  `payer_relationship` varchar(40) DEFAULT NULL,
  `payer_cnic` varchar(25) DEFAULT NULL,
  `payer_phone` varchar(30) DEFAULT NULL,
  `payer_signature_ref` varchar(120) DEFAULT NULL,
  `reconciled_at` datetime DEFAULT NULL, `voided_by` int(11) DEFAULT NULL,
  `void_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`), UNIQUE KEY `uq_emergency_receipt_code` (`institution_id`,`receipt_code`),
  KEY `idx_emergency_receipts_batch` (`institution_id`,`batch_id`,`status`),
  KEY `idx_emergency_receipts_student` (`institution_id`,`student_id`,`received_date`),
  KEY `idx_emergency_receipt_target` (`institution_id`,`target_kind`,`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_fee_credits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL, `session_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL, `emergency_receipt_id` bigint(20) unsigned DEFAULT NULL,
  `source_type` enum('emergency_receipt','bank_suspense') NOT NULL DEFAULT 'emergency_receipt',
  `source_id` bigint(20) unsigned DEFAULT NULL, `source_reference` varchar(150) DEFAULT NULL,
  `original_amount` decimal(12,2) NOT NULL, `available_amount` decimal(12,2) NOT NULL,
  `status` enum('open','partial','allocated','refunded') NOT NULL DEFAULT 'open',
  `allocation_state` enum('pending','applied','attention') NOT NULL DEFAULT 'pending',
  `allocation_message` varchar(500) DEFAULT NULL,
  `allocation_attempted_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`), UNIQUE KEY `uq_student_credit_receipt` (`institution_id`,`emergency_receipt_id`),
  UNIQUE KEY `uq_student_credit_source` (`institution_id`,`source_type`,`source_id`),
  KEY `idx_student_fee_credits_open` (`institution_id`,`student_id`,`status`,`available_amount`),
  KEY `idx_credit_allocation_state` (`institution_id`,`allocation_state`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_fee_credit_applications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL, `credit_id` bigint(20) unsigned NOT NULL,
  `fee_payment_id` int(11) NOT NULL, `amount` decimal(12,2) NOT NULL,
  `applied_by` int(11) DEFAULT NULL, `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reversed_by` int(11) DEFAULT NULL, `reversed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_credit_application_payment` (`institution_id`,`fee_payment_id`),
  KEY `idx_credit_applications_credit` (`institution_id`,`credit_id`,`reversed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_collection_reconciliations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `student_credit_id` bigint(20) unsigned DEFAULT NULL,
  `emergency_receipt_id` bigint(20) unsigned DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `original_amount` decimal(12,2) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `status` enum('active','reversed') NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reversed_at` datetime DEFAULT NULL,
  `reversed_by` int(11) DEFAULT NULL,
  `reversal_reason` varchar(500) DEFAULT NULL,
  `supersedes_id` bigint(20) unsigned DEFAULT NULL,
  `superseded_by_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_collection_active_credit` (`institution_id`,`student_credit_id`,`status`),
  KEY `idx_collection_active_receipt` (`institution_id`,`emergency_receipt_id`,`status`),
  KEY `idx_collection_reconciliation_student` (`institution_id`,`student_id`,`session_id`),
  CONSTRAINT `fk_collection_reconciliation_credit` FOREIGN KEY (`student_credit_id`) REFERENCES `student_fee_credits` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_collection_reconciliation_receipt` FOREIGN KEY (`emergency_receipt_id`) REFERENCES `emergency_receipts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Direct captured-payment ownership for legacy-voucher source corrections
--

CREATE TABLE `fee_collection_reconciliation_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `reconciliation_id` bigint(20) unsigned NOT NULL,
  `fee_payment_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `released_at` datetime DEFAULT NULL,
  `released_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_collection_active_payment` (`institution_id`,`fee_payment_id`,`released_at`),
  KEY `idx_collection_reconciliation_payment_parent` (`institution_id`,`reconciliation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_collection_reconciliation_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `reconciliation_id` bigint(20) unsigned NOT NULL,
  `source_kind` enum('emergency_voucher','local_voucher') NOT NULL,
  `reference_no` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `received_date` date NOT NULL,
  `sort_order` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_collection_reconciliation_reference` (`institution_id`,`reconciliation_id`,`reference_no`),
  KEY `idx_collection_reconciliation_line_date` (`institution_id`,`received_date`),
  CONSTRAINT `fk_collection_reconciliation_line_parent` FOREIGN KEY (`reconciliation_id`) REFERENCES `fee_collection_reconciliations` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fee_collection_source_claims` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `reconciliation_line_id` bigint(20) unsigned NOT NULL,
  `source_kind` enum('emergency_voucher','local_voucher') NOT NULL,
  `reference_no` varchar(100) NOT NULL,
  `received_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_collection_source_claim_line` (`institution_id`,`reconciliation_line_id`),
  UNIQUE KEY `uq_collection_source_claim_identity` (`institution_id`,`source_kind`,`reference_no`,`received_date`),
  CONSTRAINT `fk_collection_source_claim_line` FOREIGN KEY (`reconciliation_line_id`) REFERENCES `fee_collection_reconciliation_lines` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `fee_challan_sequences`
--

CREATE TABLE `fee_challan_sequences` (
  `id` int(10) unsigned NOT NULL,
  `institution_id` int(10) unsigned NOT NULL,
  `scope_key` varchar(80) NOT NULL,
  `next_seq` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `external_reference` varchar(150) DEFAULT NULL,
  `verification_source` varchar(40) NOT NULL DEFAULT 'manual_collection',
  `request_key` varchar(96) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `status` enum('captured','voided') DEFAULT 'captured',
  `notes` text DEFAULT NULL,
  `payer_name` varchar(150) DEFAULT NULL,
  `payer_relationship` varchar(40) DEFAULT NULL,
  `payer_cnic` varchar(25) DEFAULT NULL,
  `payer_phone` varchar(30) DEFAULT NULL,
  `payer_signature_ref` varchar(120) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Canonical payment-reference ownership across payment domains
--

CREATE TABLE IF NOT EXISTS `payment_reference_registry` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `reference_key` varchar(150) NOT NULL,
  `reference_display` varchar(150) NOT NULL,
  `source_type` enum('fee_payment','admission_form_voucher') NOT NULL,
  `source_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payment_reference_registry_scope` (`institution_id`,`reference_key`),
  KEY `idx_payment_reference_registry_source` (`institution_id`,`source_type`,`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------


--
-- Table structure for table `fee_plans`
--

CREATE TABLE `fee_plans` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `short_code` varchar(12) DEFAULT NULL,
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

-- --------------------------------------------------------

--
-- Table structure for table `fee_plan_items`
--

CREATE TABLE `fee_plan_items` (
  `id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `fee_head_id` int(11) DEFAULT NULL,
  `label` varchar(255) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `installment_no` tinyint(3) unsigned DEFAULT NULL,
  `academic_year_no` tinyint(3) unsigned DEFAULT NULL,
  `skip_for_direct_entry` tinyint(1) NOT NULL DEFAULT 0,
  `notes` varchar(500) DEFAULT NULL,
  `is_mandatory` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_structures`
--

CREATE TABLE `fee_structures` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `fee_head_id` int(11) DEFAULT NULL,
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
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_heads`
--

CREATE TABLE `fee_heads` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `head_code` varchar(50) DEFAULT NULL,
  `title` varchar(150) NOT NULL,
  `category_type` enum('tuition_academic','other_auxiliary','sbte_board') NOT NULL DEFAULT 'tuition_academic',
  `default_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_invoice_items`
--

CREATE TABLE `fee_invoice_items` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `fee_plan_item_id` int(11) DEFAULT NULL,
  `fee_head_id` int(11) DEFAULT NULL,
  `fee_head_code` varchar(50) DEFAULT NULL,
  `fee_head_title` varchar(255) NOT NULL,
  `category_type` enum('tuition_academic','other_auxiliary','sbte_board') NOT NULL DEFAULT 'tuition_academic',
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `class_name` varchar(50) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `eligible_count` int(10) UNSIGNED DEFAULT NULL,
  `att_date` date NOT NULL,
  `checkin_time` time DEFAULT NULL,
  `checkout_time` time DEFAULT NULL,
  `checkout_is_administrative` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('present','absent','late','leave') DEFAULT 'present',
  `absence_alert_sent` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Provisioned offline attendance kiosk devices
--

CREATE TABLE `attendance_kiosk_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int NOT NULL,
  `session_id` int DEFAULT NULL,
  `device_name` varchar(120) NOT NULL,
  `token_hash` char(64) DEFAULT NULL,
  `pairing_token_hash` char(64) DEFAULT NULL,
  `pairing_expires_at` datetime DEFAULT NULL,
  `paired_at` datetime DEFAULT NULL,
  `credential_expires_at` datetime DEFAULT NULL,
  `credential_rotated_at` datetime DEFAULT NULL,
  `previous_token_hash` char(64) DEFAULT NULL,
  `previous_token_expires_at` datetime DEFAULT NULL,
  `status` enum('active','revoked') NOT NULL DEFAULT 'active',
  `created_by` int DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `last_sync_attempt_at` datetime DEFAULT NULL,
  `last_successful_sync_at` datetime DEFAULT NULL,
  `last_error_code` varchar(64) DEFAULT NULL,
  `consecutive_sync_failures` int unsigned NOT NULL DEFAULT 0,
  `last_clock_skew_seconds` int DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_kiosk_token` (`token_hash`),
  UNIQUE KEY `uq_attendance_kiosk_pairing_token` (`pairing_token_hash`),
  KEY `idx_attendance_kiosk_devices` (`institution_id`,`status`,`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Durable local-first gate scan event ledger
--

CREATE TABLE `attendance_kiosk_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int NOT NULL,
  `session_id` int DEFAULT NULL,
  `device_id` bigint unsigned DEFAULT NULL,
  `event_uuid` varchar(64) NOT NULL,
  `roll_no` varchar(100) NOT NULL,
  `captured_at` datetime NOT NULL,
  `status` enum('pending','processed','rejected') NOT NULL DEFAULT 'pending',
  `result_json` longtext DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_kiosk_event` (`institution_id`,`event_uuid`),
  KEY `idx_attendance_kiosk_pending` (`institution_id`,`status`,`captured_at`),
  KEY `idx_attendance_kiosk_session` (`institution_id`,`session_id`,`captured_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `global_attendance_settings`
--

CREATE TABLE `global_attendance_settings` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `enable_scanning` tinyint(1) DEFAULT 1,
  `scanner_class_name` text NOT NULL,
  `checkin_start` time DEFAULT NULL,
  `checkin_end` time DEFAULT NULL,
  `late_starts_at` time DEFAULT '08:00:00',
  `checkout_start` time DEFAULT NULL,
  `checkout_end` time DEFAULT NULL,
  `messaging_mode` enum('sms','whatsapp') DEFAULT 'sms',
  `enable_sms` tinyint(1) DEFAULT 0,
  `twilio_sid` varchar(100) DEFAULT NULL,
  `twilio_token` text DEFAULT NULL,
  `twilio_phone` varchar(50) DEFAULT NULL,
  `twilio_whatsapp_sid` varchar(100) DEFAULT NULL,
  `twilio_whatsapp_token` text DEFAULT NULL,
  `twilio_whatsapp_phone` varchar(50) DEFAULT NULL,
  `twilio_whatsapp_content_sid` varchar(100) DEFAULT NULL,
  `sms_template_checkout` text DEFAULT NULL,
  `sms_template_checkin` text DEFAULT NULL,
  `sms_template_absent` text DEFAULT NULL,
  `last_absence_alert_date` date DEFAULT NULL,
  `messaging_service` enum('twilio','smsgate_cloud','smsgate_local') DEFAULT 'twilio',
  `auto_send_sms` tinyint(1) DEFAULT 0,
  `enable_sms_checkin` tinyint(1) DEFAULT 1,
  `enable_sms_checkout` tinyint(1) DEFAULT 1,
  `enable_sms_absent` tinyint(1) DEFAULT 1,
  `sms_template_announcement` text DEFAULT NULL,
  `enable_sms_announcement` tinyint(1) DEFAULT 1,
  `sms_template_fees` text DEFAULT NULL,
  `enable_sms_fees` tinyint(1) DEFAULT 1,
  `sms_batch_size` int(11) DEFAULT 10,
  `sms_batch_delay` int(11) DEFAULT 1500,
  `sms_require_consent` tinyint(1) NOT NULL DEFAULT 1,
  `sms_daily_segment_limit` int(10) UNSIGNED NOT NULL DEFAULT 10000,
  `sms_max_segments_per_message` smallint(5) UNSIGNED NOT NULL DEFAULT 6,
  `sms_default_country_calling_code` varchar(5) NOT NULL DEFAULT '92',
  `sms_timezone` varchar(64) NOT NULL DEFAULT 'Asia/Karachi',
  `sms_quiet_hours_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `sms_quiet_start` time NOT NULL DEFAULT '21:00:00',
  `sms_quiet_end` time NOT NULL DEFAULT '07:00:00',
  `late_fee_type` enum('fixed','percentage') DEFAULT 'fixed',
  `late_fee_value` decimal(10,2) DEFAULT 0.00,
  `late_fee_grace_days` int(11) DEFAULT 0,
  `late_fee_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `late_fee_apply_on_print` tinyint(1) NOT NULL DEFAULT 0,
  `admission_collect_form_vouchers_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `admission_collect_shift_transfer_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `admission_collect_student_invoices_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `manual_bank_verification_mode` enum('direct','reconciliation') NOT NULL DEFAULT 'direct',
  `provisional_admission_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `provisional_seat_hold_hours` int(10) unsigned NOT NULL DEFAULT 72,
  `admission_form_voucher_due_date` date DEFAULT NULL,
  `admission_package_due_date` date DEFAULT NULL,
  `tuition_first_due_date` date DEFAULT NULL,
  `shift_transfer_due_date` date DEFAULT NULL,
  `technology_transfer_due_date` date DEFAULT NULL,
  `one_off_invoice_due_date` date DEFAULT NULL,
  `bulk_invoice_due_date` date DEFAULT NULL,
  `small_payment_due_days` smallint(5) unsigned NOT NULL DEFAULT 4,
  `small_payment_counted_weekdays` char(7) NOT NULL DEFAULT '1111111',
  `small_payment_closure_dates` text DEFAULT NULL,
  `lifecycle_transfer_auto_cancel_days` smallint(5) unsigned NOT NULL DEFAULT 0,
  `invoice_due_days` smallint(5) unsigned NOT NULL DEFAULT 10,
  `allow_historical_fee_receipts` tinyint(1) NOT NULL DEFAULT 0,
  `billing_cycle_start_month` tinyint(3) unsigned NOT NULL DEFAULT 7,
  `billing_final_settlement_month` tinyint(3) unsigned NOT NULL DEFAULT 4,
  `billing_default_due_days` smallint(5) unsigned NOT NULL DEFAULT 15,
  `billing_final_settlement_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `billing_catch_up_policy` varchar(32) NOT NULL DEFAULT 'one_current_charge',
  `smsgate_username` varchar(100) DEFAULT NULL,
  `smsgate_password` text DEFAULT NULL,
  `smsgate_local_ip` varchar(50) DEFAULT NULL,
  `smsgate_local_port` int(11) DEFAULT 8080,
  `smsgate_allow_insecure_lan` tinyint(1) NOT NULL DEFAULT 0,
  `smsgate_device_id` varchar(100) DEFAULT NULL,
  `smsgate_cloud_url` varchar(255) DEFAULT 'api.sms-gate.app:443',
  `auto_mark_absent` tinyint(1) DEFAULT 0,
  `absent_process_time` time DEFAULT '18:00:00',
  `working_days` varchar(255) DEFAULT 'Mon,Tue,Wed,Thu,Fri,Sat',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `scan_debounce_seconds` int(11) DEFAULT 3,
  `scan_result_popup_seconds` int(11) NOT NULL DEFAULT 3,
  `usb_strip_leading_zeros` tinyint(1) DEFAULT 1,
  `sound_tone` varchar(50) DEFAULT 'crystal_beep',
  `camera_facing_mode` varchar(50) DEFAULT 'user'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Optional weekday-specific gate timing overrides
--

CREATE TABLE `attendance_day_schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `weekday` enum('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL,
  `checkin_start` time NOT NULL,
  `checkin_end` time NOT NULL,
  `late_starts_at` time NOT NULL,
  `checkout_start` time NOT NULL,
  `checkout_end` time NOT NULL,
  `absent_process_time` time NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_attendance_day_schedule` (`institution_id`,`weekday`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `global_attendance_sms`
--

CREATE TABLE attendance_gate_schedule_history (
    id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
    institution_id int(11) NOT NULL,
    replaced_at_utc datetime NOT NULL,
    schedule_json longtext NOT NULL,
    KEY idx_gate_schedule_history (institution_id, replaced_at_utc, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE holidays (
    id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
    institution_id int(11) NOT NULL,
    holiday_date date NOT NULL,
    UNIQUE KEY uq_attendance_holiday (institution_id, holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `global_attendance_sms` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `twilio_sid` varchar(255) DEFAULT NULL,
  `twilio_token` varchar(255) DEFAULT NULL,
  `twilio_phone` varchar(50) DEFAULT NULL,
  `enable_sms` tinyint(1) DEFAULT 0,
  `message_template` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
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
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grading_categories`
--

CREATE TABLE `grading_categories` (
  `id` int(11) NOT NULL,
  `scheme_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `weight_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  `aggregation_method` enum('Simple Average','Marks-Weighted Average') DEFAULT 'Simple Average',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grading_schemes`
--

CREATE TABLE `grading_schemes` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `status` enum('Draft','Active','Archived') DEFAULT 'Draft',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grading_scheme_assignments`
--

CREATE TABLE `grading_scheme_assignments` (
  `id` int(11) NOT NULL,
  `scheme_id` int(11) NOT NULL,
  `academic_session_id` int(11) NOT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `class_name` varchar(100) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `assessment_event_id` int(11) DEFAULT NULL,
  `total_marks` decimal(6,2) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `id_card_configs`
--

CREATE TABLE `student_id_card_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `status` enum('printed','delivered') NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_by` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_id_card_student_session` (`institution_id`,`student_id`,`session_id`),
  KEY `idx_id_card_status` (`institution_id`,`session_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_credential_slip_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `status` enum('printed','delivered') NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_by` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_credential_slip_student_session` (`institution_id`,`student_id`,`session_id`),
  KEY `idx_credential_slip_status` (`institution_id`,`session_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `id_card_configs` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `card_title` varchar(100) DEFAULT 'STUDENT ID CARD',
  `validity_label` varchar(50) DEFAULT 'Valid up to',
  `roll_label` varchar(50) NOT NULL DEFAULT 'Roll No.',
  `father_label` varchar(50) NOT NULL DEFAULT 'Father Name',
  `program_group_label` varchar(50) NOT NULL DEFAULT 'Program Group',
  `technology_label` varchar(50) NOT NULL DEFAULT 'Technology',
  `session_label` varchar(50) NOT NULL DEFAULT 'Session',
  `show_photo` tinyint(1) DEFAULT 1,
  `show_qr` tinyint(1) DEFAULT 1,
  `show_logo` tinyint(1) DEFAULT 1,
  `show_watermark` tinyint(1) NOT NULL DEFAULT 1,
  `watermark_size` int(11) NOT NULL DEFAULT 145,
  `watermark_opacity` int(11) NOT NULL DEFAULT 12,
  `card_height` int(11) NOT NULL DEFAULT 358,
  `card_width` int(11) NOT NULL DEFAULT 480,
  `logo_style` varchar(20) DEFAULT 'normal',
  `show_roll` tinyint(1) DEFAULT 1,
  `show_father_name` tinyint(1) NOT NULL DEFAULT 1,
  `show_department` tinyint(1) DEFAULT 1,
  `show_program` tinyint(1) DEFAULT 1,
  `show_front_session` tinyint(1) NOT NULL DEFAULT 1,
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
  `back_terms` text DEFAULT '1. This card is non-transferable.\n2. Loss must be reported immediately.',
  `back_details_heading` varchar(100) NOT NULL DEFAULT 'IMPORTANT Details',
  `issue_date_label` varchar(50) NOT NULL DEFAULT 'Date Issue',
  `address_label` varchar(50) NOT NULL DEFAULT 'Address',
  `student_phone_label` varchar(50) NOT NULL DEFAULT 'Phone Cell',
  `parent_phone_label` varchar(50) NOT NULL DEFAULT 'Parent Cell',
  `terms_heading` varchar(100) NOT NULL DEFAULT 'Instructions / Terms',
  `website_label` varchar(50) NOT NULL DEFAULT 'Website',
  `website_text` varchar(255) NOT NULL DEFAULT '',
  `college_no_label` varchar(50) NOT NULL DEFAULT 'College Cell',
  `college_no_text` varchar(100) NOT NULL DEFAULT '',
  `college_whatsapp_label` varchar(50) NOT NULL DEFAULT 'College WhatsApp',
  `college_whatsapp_text` varchar(100) NOT NULL DEFAULT '',
  `show_back_blood` tinyint(1) DEFAULT 1,
  `show_back_session` tinyint(1) DEFAULT 1,
  `show_back_dates` tinyint(1) DEFAULT 1,
  `show_back_address` tinyint(1) DEFAULT 1,
  `show_back_phone` tinyint(1) DEFAULT 1,
  `show_student_phone` tinyint(1) NOT NULL DEFAULT 1,
  `show_parent_phone` tinyint(1) NOT NULL DEFAULT 1,
  `expiry_months` int(11) DEFAULT 12,
  `back_footer_bg_color` varchar(20) DEFAULT '#1e3a8a',
  `back_footer_text_color` varchar(20) DEFAULT '#ffffff',
  `show_back_fees` tinyint(1) DEFAULT 0,
  `fee_filter_title` varchar(100) DEFAULT '',
  `back_footer_text` varchar(255) DEFAULT 'This card is the property of the institution.',
  `signature_label` varchar(100) DEFAULT 'Principal / Controller',
  `footer_text` varchar(255) DEFAULT 'If found, please return to the institution.',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `logo_small_path` varchar(255) DEFAULT NULL,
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
  `challan_copy_labels` text DEFAULT NULL,
  `challan_line_padding` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `challan_serial_pattern` varchar(120) DEFAULT NULL,
  `challan_sequence_scope` enum('invoice','institution','year','session') NOT NULL DEFAULT 'invoice',
  `active_session_id` int(11) DEFAULT -1,
  `registration_fee` decimal(10,2) DEFAULT 0.00,
  `lifecycle_shift_transfer_fee` decimal(10,2) NOT NULL DEFAULT 3000.00,
  `lifecycle_technology_transfer_fee` decimal(10,2) NOT NULL DEFAULT 3000.00,
  `bank_details` text DEFAULT NULL,
  `support_link` varchar(255) DEFAULT 'https://wa.me/923010020668',
  `is_registration_active` tinyint(1) DEFAULT 1,
  `enable_registration_payment` tinyint(1) DEFAULT 1,
  `has_pro_sms_addon` tinyint(1) DEFAULT 0,
  `academic_shifts` text DEFAULT NULL,
  `enabled_modules` text DEFAULT NULL,
  `student_portal_modules` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `library_books`
--

CREATE TABLE `library_books` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `author` varchar(255) DEFAULT NULL,
  `isbn` varchar(50) DEFAULT NULL,
  `publisher` varchar(255) DEFAULT NULL,
  `publish_year` varchar(50) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `location_rack` varchar(100) DEFAULT NULL,
  `total_qty` int(11) NOT NULL DEFAULT 1,
  `available_qty` int(11) NOT NULL DEFAULT 1,
  `low_stock_threshold` int(11) NOT NULL DEFAULT 2,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `book_source` varchar(50) DEFAULT NULL,
  `source_detail` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `library_reservations`
--

CREATE TABLE `library_reservations` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `book_id` int(11) NOT NULL,
  `borrower_type` enum('student','staff') NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `reservation_date` datetime DEFAULT current_timestamp(),
  `status` enum('waiting','notifying','notified','fulfilled','cancelled') DEFAULT 'waiting',
  `notified_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `library_stock_adjustments`
--

CREATE TABLE `library_stock_adjustments` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `book_id` int(11) NOT NULL,
  `adjustment_mode` enum('add','deduct','set','import','initial','manual_edit') NOT NULL,
  `quantity_adjusted` int(11) NOT NULL,
  `previous_total_qty` int(11) NOT NULL,
  `new_total_qty` int(11) NOT NULL,
  `previous_available_qty` int(11) NOT NULL,
  `new_available_qty` int(11) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `adjusted_by` varchar(191) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `library_transactions`
--

CREATE TABLE `library_transactions` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `book_id` int(11) NOT NULL,
  `borrower_type` enum('student','staff') NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `return_date` date DEFAULT NULL,
  `last_reminder_sent` datetime DEFAULT NULL,
  `status` enum('issued','returned','overdue','lost') DEFAULT 'issued',
  `fine_amount` decimal(10,2) DEFAULT 0.00,
  `lost_penalty_fee` decimal(10,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `location` varchar(100) DEFAULT 'Unknown',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `login_time` datetime DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `assessment_event_id` int(11) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `exam_type` varchar(50) NOT NULL,
  `exam_name` varchar(100) DEFAULT NULL,
  `marks` decimal(5,2) NOT NULL,
  `max_marks` decimal(5,2) NOT NULL,
  `percentage` decimal(5,2) DEFAULT NULL,
  `grade` varchar(5) DEFAULT NULL,
  `exam_date` date DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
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
  `session_id` int(11) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `section` varchar(50) DEFAULT '0',
  `class_name` varchar(50) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `assessment_event_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `duration_minutes` int(11) NOT NULL DEFAULT 60,
  `total_marks` int(11) NOT NULL DEFAULT 100,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `passing_percentage` int(11) DEFAULT 50,
  `violation_limit` int(11) DEFAULT 2,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quiz_answers`
--

CREATE TABLE `quiz_answers` (
  `id` int(11) NOT NULL,
  `attempt_id` int(11) NOT NULL,
  `quiz_id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `selected_option` enum('A','B','C','D') DEFAULT NULL,
  `is_correct` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_flagged` tinyint(1) DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quiz_attempts`
--

CREATE TABLE `quiz_attempts` (
  `id` int(11) NOT NULL,
  `quiz_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `student_name_snapshot` varchar(255) DEFAULT NULL,
  `roll_no_snapshot` varchar(100) DEFAULT NULL,
  `class_name_snapshot` varchar(50) DEFAULT NULL,
  `section_snapshot` varchar(50) DEFAULT NULL,
  `session_id_snapshot` int(11) DEFAULT NULL,
  `department_id_snapshot` int(11) DEFAULT NULL,
  `technology_id_snapshot` int(11) DEFAULT NULL,
  `score` decimal(5,2) DEFAULT 0.00,
  `status` varchar(50) DEFAULT 'ongoing',
  `completion_reason` enum('manual','expired','disqualified') DEFAULT NULL,
  `start_time` datetime DEFAULT current_timestamp(),
  `submit_time` datetime DEFAULT NULL,
  `end_time` datetime DEFAULT NULL,
  `violations_count` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quiz_violation_events`
--

CREATE TABLE `quiz_violation_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `institution_id` int(11) NOT NULL,
  `quiz_id` int(11) DEFAULT NULL,
  `attempt_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `quiz_title_snapshot` varchar(255) NOT NULL,
  `student_name_snapshot` varchar(255) DEFAULT NULL,
  `roll_no_snapshot` varchar(100) DEFAULT NULL,
  `event_type` varchar(50) NOT NULL DEFAULT 'focus_loss',
  `violation_number` int(11) NOT NULL,
  `violation_limit` int(11) NOT NULL,
  `terminal_outcome` enum('recorded','disqualified') NOT NULL DEFAULT 'recorded',
  `occurred_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `marks` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rate_limits`
--

CREATE TABLE `rate_limits` (
  `id` int(11) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `identifier` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rate_limit_log`
--

CREATE TABLE `rate_limit_log` (
  `id` int(11) NOT NULL,
  `identifier` varchar(255) NOT NULL,
  `action` varchar(100) NOT NULL,
  `attempt_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `logic_rules` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reg_form_steps`
--

CREATE TABLE `reg_form_steps` (
  `id` int(11) NOT NULL,
  `inst_id` int(11) NOT NULL,
  `step_number` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reg_session_configs`
--

CREATE TABLE `reg_session_configs` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `is_registration_open` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reg_submissions`
--

CREATE TABLE `reg_submissions` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `reference_id` varchar(20) NOT NULL,
  `status` enum('pending','under_review','approved','enrolled','rejected','withdrawn','duplicate') NOT NULL DEFAULT 'pending',
  `document_status` enum('pending','complete','verified','failed') NOT NULL DEFAULT 'pending',
  `assigned_to_user_id` int(11) DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `payment_status` varchar(20) DEFAULT 'Unpaid',
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_proof` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT 0.00,
  `evaluation_score` decimal(5,2) DEFAULT 0.00,
  `student_id` int(11) DEFAULT NULL,
  `enrolled_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reg_submission_data`
--

CREATE TABLE `reg_submission_data` (
  `id` int(11) NOT NULL,
  `submission_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `field_value` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admission_activity`
--

CREATE TABLE `admission_activity` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `submission_id` int(11) NOT NULL,
  `event_type` varchar(40) NOT NULL,
  `message` varchar(2000) NOT NULL,
  `actor_email` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_admission_activity_timeline` (`institution_id`,`submission_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Canonical append-only authentication and session security events
--

CREATE TABLE `authentication_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) DEFAULT NULL,
  `scope` varchar(30) NOT NULL DEFAULT 'platform_unresolved',
  `actor_category` varchar(30) NOT NULL DEFAULT 'unknown',
  `user_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `role_snapshot` varchar(50) DEFAULT NULL,
  `identifier_masked` varchar(255) NOT NULL,
  `identifier_snapshot` varchar(255) DEFAULT NULL,
  `identifier_hash` char(64) NOT NULL,
  `event_type` varchar(50) NOT NULL,
  `authentication_stage` varchar(30) NOT NULL DEFAULT 'password',
  `outcome` varchar(20) NOT NULL,
  `reason_code` varchar(64) NOT NULL,
  `ip_address` varchar(45) NOT NULL DEFAULT '0.0.0.0',
  `user_agent` varchar(512) NOT NULL DEFAULT 'Unknown',
  `session_hash` char(64) DEFAULT NULL,
  `request_id` varchar(64) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  `source_table` varchar(40) DEFAULT NULL,
  `source_id` bigint(20) DEFAULT NULL,
  `legal_hold` tinyint(1) NOT NULL DEFAULT 0,
  `subject_ref` char(64) DEFAULT NULL,
  `integrity_hash` char(64) DEFAULT NULL,
  `integrity_version` varchar(32) DEFAULT 'v4',
  `provenance_status` varchar(32) DEFAULT 'live_canonical',
  PRIMARY KEY (`id`),
  KEY `idx_auth_inst_created` (`institution_id`,`created_at`,`id`),
  KEY `idx_auth_identifier_recent` (`identifier_hash`,`outcome`,`created_at`),
  KEY `idx_auth_ip_recent` (`ip_address`,`outcome`,`created_at`),
  KEY `idx_auth_category_created` (`institution_id`,`actor_category`,`created_at`),
  KEY `idx_auth_event_created` (`institution_id`,`event_type`,`outcome`,`created_at`),
  KEY `idx_auth_request` (`request_id`),
  KEY `idx_auth_retention` (`institution_id`,`legal_hold`,`created_at`,`id`),
  KEY `idx_auth_subject_ref` (`institution_id`,`subject_ref`),
  KEY `idx_auth_integrity` (`institution_id`,`integrity_hash`),
  UNIQUE KEY `uq_auth_source` (`institution_id`,`source_table`,`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Live authenticated login-session registry
--

CREATE TABLE `active_login_sessions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `owner_user_id` int(11) NOT NULL,
  `owner_student_id` int(11) DEFAULT NULL,
  `effective_user_id` int(11) DEFAULT NULL,
  `effective_student_id` int(11) DEFAULT NULL,
  `session_key_hash` char(64) NOT NULL,
  `device_key_hash` char(64) NOT NULL,
  `role_snapshot` varchar(50) NOT NULL,
  `ip_address` varchar(45) NOT NULL DEFAULT '0.0.0.0',
  `user_agent` varchar(512) NOT NULL DEFAULT 'Unknown',
  `device_label` varchar(150) NOT NULL DEFAULT 'Unknown device',
  `location_country_code` char(2) DEFAULT NULL,
  `location_country` varchar(100) DEFAULT NULL,
  `location_region` varchar(150) DEFAULT NULL,
  `location_city` varchar(150) DEFAULT NULL,
  `location_latitude` decimal(10,7) DEFAULT NULL,
  `location_longitude` decimal(10,7) DEFAULT NULL,
  `location_source` varchar(40) DEFAULT NULL,
  `authenticated_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `ended_at` datetime DEFAULT NULL,
  `end_reason` varchar(40) DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_by_user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_active_login_session_key` (`session_key_hash`),
  KEY `idx_active_login_owner` (`institution_id`,`owner_user_id`,`ended_at`,`last_seen_at`),
  KEY `idx_active_login_activity` (`institution_id`,`ended_at`,`last_seen_at`),
  KEY `idx_active_login_device` (`institution_id`,`owner_user_id`,`device_key_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Durable automatic security alerts
--

CREATE TABLE `security_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `alert_type` varchar(50) NOT NULL,
  `severity` enum('notice','warning','critical') NOT NULL DEFAULT 'warning',
  `subject_user_id` int(11) DEFAULT NULL,
  `subject_student_id` int(11) DEFAULT NULL,
  `identifier_masked` varchar(255) NOT NULL DEFAULT 'unknown',
  `ip_address` varchar(45) NOT NULL DEFAULT '0.0.0.0',
  `device_label` varchar(150) DEFAULT NULL,
  `location_country_code` char(2) DEFAULT NULL,
  `location_country` varchar(100) DEFAULT NULL,
  `location_region` varchar(150) DEFAULT NULL,
  `location_city` varchar(150) DEFAULT NULL,
  `location_latitude` decimal(10,7) DEFAULT NULL,
  `location_longitude` decimal(10,7) DEFAULT NULL,
  `occurrence_count` int(10) unsigned NOT NULL DEFAULT 1,
  `first_detected_at` datetime NOT NULL,
  `last_detected_at` datetime NOT NULL,
  `dedupe_key` char(64) NOT NULL,
  `status` enum('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
  `acknowledged_at` datetime DEFAULT NULL,
  `acknowledged_by_user_id` int(11) DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `resolved_by_user_id` int(11) DEFAULT NULL,
  `email_state` varchar(30) NOT NULL DEFAULT 'pending',
  `email_message_id` varchar(64) DEFAULT NULL,
  `email_queued_at` datetime DEFAULT NULL,
  `evidence_type` varchar(40) DEFAULT NULL,
  `evidence_id` bigint(20) unsigned DEFAULT NULL,
  `metadata_json` longtext DEFAULT NULL,
  `legal_hold` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_alert_dedupe` (`institution_id`,`dedupe_key`),
  KEY `idx_security_alert_status` (`institution_id`,`status`,`last_detected_at`,`id`),
  KEY `idx_security_alert_subject` (`institution_id`,`subject_user_id`,`last_detected_at`),
  KEY `idx_security_alert_email` (`email_state`,`last_detected_at`,`id`),
  KEY `idx_security_alert_retention` (`institution_id`,`legal_hold`,`last_detected_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Per-recipient lifecycle for security alert email
--

CREATE TABLE `security_alert_deliveries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `security_alert_id` bigint(20) unsigned NOT NULL,
  `recipient_hash` char(64) NOT NULL,
  `email_message_id` varchar(64) DEFAULT NULL,
  `delivery_state` varchar(30) NOT NULL DEFAULT 'pending',
  `queued_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_alert_recipient` (`security_alert_id`,`recipient_hash`),
  KEY `idx_security_alert_delivery_message` (`institution_id`,`email_message_id`),
  KEY `idx_security_alert_delivery_state` (`delivery_state`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Canonical append-only business and security audit events
--

CREATE TABLE `audit_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `actor_category` varchar(20) NOT NULL,
  `actor_user_id` int(11) DEFAULT NULL,
  `actor_student_id` int(11) DEFAULT NULL,
  `actor_name_snapshot` varchar(150) NOT NULL,
  `actor_identifier_snapshot` varchar(255) DEFAULT NULL,
  `actor_identifier_masked` varchar(255) NOT NULL,
  `actor_role_snapshot` varchar(50) DEFAULT NULL,
  `action_code` varchar(100) NOT NULL,
  `module` varchar(50) NOT NULL,
  `target_type` varchar(50) DEFAULT NULL,
  `target_id` varchar(100) DEFAULT NULL,
  `target_label` varchar(255) DEFAULT NULL,
  `outcome` varchar(20) NOT NULL DEFAULT 'success',
  `severity` varchar(10) NOT NULL DEFAULT 'info',
  `retention_class` varchar(30) NOT NULL DEFAULT 'operational',
  `legal_hold` tinyint(1) NOT NULL DEFAULT 0,
  `summary` varchar(500) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `changes_json` longtext DEFAULT NULL,
  `metadata_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL DEFAULT '0.0.0.0',
  `user_agent` varchar(512) NOT NULL DEFAULT 'Unknown',
  `request_id` varchar(64) NOT NULL,
  `idempotency_key` varchar(128) DEFAULT NULL,
  `integrity_hash` varchar(64) DEFAULT NULL,
  `integrity_version` varchar(32) DEFAULT 'v4',
  `source_table` varchar(40) DEFAULT NULL,
  `source_id` bigint(20) DEFAULT NULL,
  `subject_ref` char(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audit_source` (`institution_id`,`source_table`,`source_id`),
  UNIQUE KEY `uq_audit_idempotency` (`institution_id`,`idempotency_key`),
  KEY `idx_audit_inst_category_created` (`institution_id`,`actor_category`,`created_at`,`id`),
  KEY `idx_audit_inst_action_created` (`institution_id`,`action_code`,`created_at`,`id`),
  KEY `idx_audit_actor_created` (`institution_id`,`actor_user_id`,`created_at`),
  KEY `idx_audit_target` (`institution_id`,`target_type`,`target_id`),
  KEY `idx_audit_request` (`request_id`),
  KEY `idx_audit_retention` (`institution_id`,`legal_hold`,`retention_class`,`created_at`,`id`),
  KEY `idx_audit_subject_ref` (`institution_id`,`subject_ref`),
  KEY `idx_audit_integrity` (`institution_id`,`integrity_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_redaction_manifest` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `event_table` varchar(50) NOT NULL,
  `event_id` bigint(20) unsigned NOT NULL,
  `dpa_reference` varchar(64) NOT NULL,
  `operator_user_id` int(11) NOT NULL,
  `before_hash` char(64) NOT NULL,
  `after_hash` char(64) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_manifest_inst_dpa` (`institution_id`,`dpa_reference`),
  KEY `idx_manifest_event` (`event_table`,`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_ledger_checkpoints` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `store_table` varchar(50) NOT NULL DEFAULT 'audit_events',
  `first_id` bigint(20) unsigned NOT NULL,
  `last_id` bigint(20) unsigned NOT NULL,
  `record_count` int(11) unsigned NOT NULL,
  `checkpoint_hash` char(64) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_checkpoint_range` (`institution_id`,`store_table`,`first_id`,`last_id`),
  KEY `idx_checkpoint_inst` (`institution_id`,`store_table`,`last_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_ledger_state` (
  `institution_id` int(11) NOT NULL,
  `store_table` varchar(50) NOT NULL DEFAULT 'audit_events',
  `checkpoint_count` bigint(20) unsigned NOT NULL,
  `last_checkpoint_id` bigint(20) unsigned NOT NULL,
  `last_checkpoint_hash` char(64) NOT NULL,
  `state_signature` char(64) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`institution_id`,`store_table`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_integrity_migration_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `audit_event_id` bigint(20) unsigned NOT NULL,
  `institution_id` int(11) NOT NULL,
  `previous_version` varchar(32) DEFAULT NULL,
  `previous_hash` varchar(64) DEFAULT NULL,
  `new_version` varchar(32) DEFAULT NULL,
  `new_hash` varchar(64) DEFAULT NULL,
  `migration_status` enum('verified_and_upgraded','legacy_unverified','already_current','mismatched','failed') NOT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `migrated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_mig_event` (`audit_event_id`),
  KEY `idx_audit_mig_inst` (`institution_id`),
  KEY `idx_audit_mig_status` (`migration_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_writer_health` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int NOT NULL,
  `failure_source` varchar(50) NOT NULL,
  `error_code` int NOT NULL DEFAULT '0',
  `failure_count` bigint unsigned NOT NULL DEFAULT '1',
  `first_failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `recovered_at` timestamp NULL DEFAULT NULL,
  `last_request_id` varchar(64) DEFAULT NULL,
  `last_error_summary` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audit_writer_failure` (`institution_id`,`failure_source`,`error_code`),
  KEY `idx_audit_writer_open` (`institution_id`,`recovered_at`,`last_failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_retention_policies` (
  `institution_id` int(11) NOT NULL,
  `operational_days` smallint unsigned NOT NULL DEFAULT 730,
  `critical_days` smallint unsigned NOT NULL DEFAULT 2555,
  `student_activity_days` smallint unsigned NOT NULL DEFAULT 365,
  `authentication_days` smallint unsigned NOT NULL DEFAULT 540,
  `batch_size` smallint unsigned NOT NULL DEFAULT 1000,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`institution_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `announcement_broadcast_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `announcement_id` int(11) NOT NULL,
  `messaging_mode` enum('sms','whatsapp') DEFAULT NULL,
  `send_email` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','processing','completed','failed','canceled') NOT NULL DEFAULT 'pending',
  `student_cursor` int(11) NOT NULL DEFAULT 0,
  `user_cursor` int(11) NOT NULL DEFAULT 0,
  `student_done` tinyint(1) NOT NULL DEFAULT 0,
  `queued_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `duplicate_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `skipped_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `last_error_code` varchar(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_announcement_broadcast` (`institution_id`,`announcement_id`),
  KEY `idx_announcement_broadcast_due` (`institution_id`,`status`,`updated_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `announcement_popup_acknowledgements` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `announcement_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `login_session_hash` char(64) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `first_presented_at` datetime NOT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `viewed_seconds` smallint(5) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_announcement_popup_login` (`institution_id`,`announcement_id`,`user_id`,`login_session_hash`),
  KEY `idx_announcement_popup_pending` (`institution_id`,`user_id`,`login_session_hash`,`acknowledged_at`,`announcement_id`),
  KEY `idx_announcement_popup_announcement` (`institution_id`,`announcement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admission_form_vouchers`
--

CREATE TABLE IF NOT EXISTS `admission_form_vouchers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `voucher_no` varchar(50) DEFAULT NULL,
  `token` varchar(64) NOT NULL,
  `candidate_name` varchar(150) NOT NULL,
  `candidate_name_at_issue` varchar(150) DEFAULT NULL,
  `father_name` varchar(150) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 1000.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_reference` varchar(150) DEFAULT NULL,
  `payment_notes` varchar(500) DEFAULT NULL,
  `status` enum('unpaid','paid','cancelled') NOT NULL DEFAULT 'unpaid',
  `workflow_status` enum('form_issued','form_paid','waitlisted','provisional','converted','expired','cancelled') NOT NULL DEFAULT 'form_issued',
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  `waitlisted_at` datetime DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `legacy_source` varchar(100) DEFAULT NULL,
  `legacy_record_no` int(11) DEFAULT NULL,
  `legacy_form_no` varchar(50) DEFAULT NULL,
  `source_cohort` varchar(20) DEFAULT NULL,
  `is_historical` tinyint(1) NOT NULL DEFAULT 0,
  `fee_verified` tinyint(1) NOT NULL DEFAULT 0,
  `superseded_fee_invoice_id` int(11) DEFAULT NULL,
  `created_by` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_admission_form_voucher_inst_no` (`institution_id`,`voucher_no`),
  UNIQUE KEY `uniq_admission_form_voucher_token` (`token`),
  UNIQUE KEY `uq_afv_inst_payment_ref` (`institution_id`,`payment_reference`),
  UNIQUE KEY `uniq_afv_inst_legacy` (`institution_id`,`legacy_source`,`legacy_record_no`),
  KEY `idx_admission_form_voucher_status` (`institution_id`,`status`,`created_at`),
  KEY `idx_admission_form_voucher_session` (`institution_id`,`session_id`),
  KEY `idx_admission_form_voucher_student` (`institution_id`,`student_id`),
  KEY `idx_afv_workflow_queue` (`institution_id`,`session_id`,`technology_id`,`workflow_status`,`waitlisted_at`),
  KEY `idx_afv_legacy_form_no` (`institution_id`,`legacy_form_no`),
  KEY `idx_afv_is_historical` (`institution_id`,`is_historical`),
  UNIQUE KEY `uq_afv_superseded_invoice` (`institution_id`,`superseded_fee_invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `admission_form_voucher_reissues` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `voucher_id` int(10) unsigned NOT NULL,
  `old_voucher_no` varchar(50) NOT NULL,
  `new_voucher_no` varchar(50) NOT NULL,
  `old_token` varchar(64) NOT NULL,
  `new_token` varchar(64) NOT NULL,
  `old_due_date` date NOT NULL,
  `new_due_date` date NOT NULL,
  `reason` varchar(500) NOT NULL,
  `reissued_by_user_id` int(11) DEFAULT NULL,
  `reissued_by_email` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_afv_reissue_new_no` (`institution_id`,`new_voucher_no`),
  UNIQUE KEY `uq_afv_reissue_new_token` (`new_token`),
  KEY `idx_afv_reissue_voucher` (`institution_id`,`voucher_id`,`created_at`),
  KEY `idx_afv_reissue_old_no` (`institution_id`,`old_voucher_no`),
  KEY `idx_afv_reissue_old_token` (`old_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `default_designation` varchar(100) DEFAULT NULL,
  `is_system` tinyint(4) DEFAULT 0,
  `is_department_head` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_designations`
--

CREATE TABLE `staff_designations` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `normalized_name` varchar(150) NOT NULL,
  `recommended_role` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `source` enum('system','manual','imported') NOT NULL DEFAULT 'manual',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Table structure for table `schema_version`
--

CREATE TABLE `schema_version` (
  `id` int(11) NOT NULL,
  `version` varchar(50) NOT NULL,
  `migration_name` varchar(255) NOT NULL,
  `executed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sms_queue`
--

CREATE TABLE `sms_queue` (
  `id` int(11) NOT NULL,
  `message_uuid` char(36) DEFAULT NULL,
  `idempotency_key` char(64) DEFAULT NULL,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `recipient_user_id` int(11) DEFAULT NULL,
  `recipient_name_snapshot` varchar(150) DEFAULT NULL,
  `source` varchar(50) DEFAULT 'general',
  `business_type` varchar(50) DEFAULT NULL,
  `business_id` varchar(100) DEFAULT NULL,
  `template_key` varchar(100) DEFAULT NULL,
  `template_version` varchar(32) DEFAULT NULL,
  `provider_template_id` varchar(100) DEFAULT NULL,
  `phone_number` varchar(25) NOT NULL,
  `message` text NOT NULL,
  `segment_count` smallint(5) UNSIGNED NOT NULL DEFAULT 1,
  `consent_basis` varchar(32) DEFAULT NULL,
  `messaging_mode` enum('sms','whatsapp','email') DEFAULT 'sms',
  `email_to` varchar(255) DEFAULT NULL,
  `email_subject` varchar(500) DEFAULT NULL,
  `status` enum('pending','processing','provider_accepted','delivered','sent','retry','failed','dead_letter','uncertain','blocked','canceled') NOT NULL DEFAULT 'pending',
  `priority` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `provider` varchar(32) DEFAULT NULL,
  `provider_config_ciphertext` text DEFAULT NULL,
  `provider_config_fingerprint` char(64) DEFAULT NULL,
  `provider_message_id` varchar(191) DEFAULT NULL,
  `reconciliation_attempts` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `reconciliation_last_at` datetime DEFAULT NULL,
  `reconciliation_next_at` datetime DEFAULT NULL,
  `provider_last_status` varchar(64) DEFAULT NULL,
  `provider_last_status_at` datetime DEFAULT NULL,
  `attempts` tinyint(4) DEFAULT 0,
  `claim_token` char(64) DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL,
  `lease_expires_at` datetime DEFAULT NULL,
  `delivery_started_at` datetime DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `safe_error_code` varchar(64) DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `next_attempt_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `processed_at` timestamp NULL DEFAULT NULL,
  `accepted_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `failed_at` datetime DEFAULT NULL,
  `canceled_at` datetime DEFAULT NULL,
  `content_redacted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `messaging_consents` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `institution_id` int(11) NOT NULL,
  `phone_number` varchar(16) NOT NULL,
  `channel` enum('sms','whatsapp') NOT NULL,
  `status` enum('granted','denied','revoked') NOT NULL,
  `legal_basis` varchar(32) NOT NULL DEFAULT 'consent',
  `source` varchar(50) NOT NULL DEFAULT 'manual',
  `actor_email` varchar(255) DEFAULT NULL,
  `granted_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

CREATE TABLE `email_suppressions` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `recipient` varchar(254) NOT NULL,
  `reason` varchar(50) NOT NULL,
  `source` varchar(50) NOT NULL,
  `allow_essential` tinyint(1) NOT NULL DEFAULT 0,
  `details` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_suppression_recipient` (`institution_id`,`recipient`),
  KEY `idx_email_suppression_reason` (`institution_id`,`reason`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messaging_suppressions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `institution_id` int(11) NOT NULL,
  `phone_number` varchar(16) NOT NULL,
  `channel` enum('sms','whatsapp') NOT NULL,
  `reason` varchar(100) NOT NULL,
  `source` varchar(50) NOT NULL DEFAULT 'manual',
  `actor_email` varchar(255) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messaging_daily_usage` (
  `institution_id` int(11) NOT NULL,
  `usage_date` date NOT NULL,
  `channel` enum('sms','whatsapp') NOT NULL,
  `segments_used` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sms_delivery_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `institution_id` int(11) NOT NULL,
  `sms_queue_id` int(11) NOT NULL,
  `event_type` varchar(40) NOT NULL,
  `provider_event_id` varchar(191) DEFAULT NULL,
  `safe_code` varchar(64) DEFAULT NULL,
  `safe_detail` varchar(500) DEFAULT NULL,
  `occurred_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sms_worker_heartbeats` (
  `worker_key` varchar(64) NOT NULL,
  `owner_token` char(64) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'idle',
  `started_at` datetime DEFAULT NULL,
  `heartbeat_at` datetime NOT NULL,
  `last_finished_at` datetime DEFAULT NULL,
  `last_error` varchar(500) DEFAULT NULL,
  `processed_total` bigint(20) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_password_tokens`
--

CREATE TABLE `staff_password_tokens` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `institution_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `purpose` varchar(20) NOT NULL DEFAULT 'reset',
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_settings`
--

CREATE TABLE `payroll_settings` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `basic_rate_percent` decimal(5,2) NOT NULL DEFAULT 63.00,
  `house_rate_percent` decimal(5,2) NOT NULL DEFAULT 17.00,
  `medical_rate_percent` decimal(5,2) NOT NULL DEFAULT 10.00,
  `conveyance_rate_percent` decimal(5,2) NOT NULL DEFAULT 5.00,
  `default_bank_name` varchar(100) DEFAULT NULL,
  `enable_excess_leave_deduction` tinyint(1) NOT NULL DEFAULT 1,
  `enable_late_joining_deduction` tinyint(1) NOT NULL DEFAULT 1,
  `salary_day_divisor` int(10) UNSIGNED NOT NULL DEFAULT 30,
  `paid_leave_allowance_per_month` decimal(5,2) NOT NULL DEFAULT 0.00,
  `deduction_basis` enum('gross_salary','basic_salary') NOT NULL DEFAULT 'gross_salary',
  `allow_manual_override` tinyint(1) NOT NULL DEFAULT 1,
  `enable_income_tax_withholding` tinyint(1) NOT NULL DEFAULT 1,
  `enable_sessi` tinyint(1) NOT NULL DEFAULT 1,
  `tax_calculation_basis` enum('taxable_gross','basic_salary') NOT NULL DEFAULT 'taxable_gross',
  `annualization_mode` enum('monthly_x12') NOT NULL DEFAULT 'monthly_x12',
  `allow_tax_manual_override` tinyint(1) NOT NULL DEFAULT 1,
  `tax_effective_from` date NOT NULL DEFAULT '1970-01-01',
  `tax_effective_to` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_tax_slabs`
--

CREATE TABLE `payroll_tax_slabs` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `fiscal_year` varchar(20) NOT NULL,
  `slab_name` varchar(100) NOT NULL,
  `annual_income_from` decimal(12,2) NOT NULL DEFAULT 0.00,
  `annual_income_to` decimal(12,2) DEFAULT NULL,
  `fixed_tax_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `rate_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `excess_over_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `effective_from` date NOT NULL DEFAULT '1970-01-01',
  `effective_to` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_sessi_policies`
--

CREATE TABLE `payroll_sessi_policies` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `policy_name` varchar(100) NOT NULL,
  `contribution_basis` enum('fixed','gross_salary','basic_salary') NOT NULL DEFAULT 'fixed',
  `employee_rate_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `employer_rate_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `employee_fixed_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `employer_fixed_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `wage_ceiling` decimal(10,2) DEFAULT NULL,
  `effective_from` date NOT NULL DEFAULT '1970-01-01',
  `effective_to` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_eobi_slabs`
--

CREATE TABLE `payroll_eobi_slabs` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `slab_name` varchar(100) NOT NULL,
  `minimum_wage` decimal(10,2) NOT NULL,
  `employee_rate_percent` decimal(5,2) DEFAULT 1.00,
  `employer_rate_percent` decimal(5,2) DEFAULT 5.00,
  `contribution_basis` enum('fixed','minimum_wage','gross_salary') NOT NULL DEFAULT 'fixed',
  `employee_fixed_amount` decimal(10,2) NOT NULL,
  `employer_fixed_amount` decimal(10,2) NOT NULL,
  `effective_from` date NOT NULL DEFAULT '1970-01-01',
  `effective_to` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------


-- --------------------------------------------------------

--
-- Table structure for table `staff_loan_accounts`
--

CREATE TABLE `staff_loan_accounts` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `loan_type` enum('loan','advance') NOT NULL DEFAULT 'loan',
  `reference_no` varchar(40) NOT NULL,
  `principal_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `monthly_installment` decimal(12,2) NOT NULL DEFAULT 0.00,
  `recovered_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `issued_date` date NOT NULL,
  `status` enum('active','paused','settled','cancelled') NOT NULL DEFAULT 'active',
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_loan_recoveries`
--

CREATE TABLE `staff_loan_recoveries` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `loan_account_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `payroll_run_id` int(10) UNSIGNED DEFAULT NULL,
  `recovery_date` date NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `recovery_type` enum('payroll','manual','adjustment') NOT NULL DEFAULT 'manual',
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `staff_salary_structures`
--

CREATE TABLE `staff_salary_structures` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `employee_code` varchar(50) DEFAULT NULL,
  `gross_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `basic_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `house_rent` decimal(12,2) NOT NULL DEFAULT 0.00,
  `medical_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `conveyance_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `utility_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `evening_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `special_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `eobi_slab_id` int(10) UNSIGNED DEFAULT NULL,
  `is_eobi_exempt` tinyint(1) DEFAULT 0,
  `is_sessi_active` tinyint(1) DEFAULT 0,
  `sessi_amount` decimal(10,2) DEFAULT 0.00,
  `is_pf_active` tinyint(1) DEFAULT 0,
  `pf_rate_percent` decimal(5,2) DEFAULT 0.00,
  `disbursement_mode` enum('Bank','Cash','Cheque') DEFAULT 'Bank',
  `bank_name` varchar(100) DEFAULT NULL,
  `bank_account_no` varchar(50) DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_payroll_runs`
--

CREATE TABLE `staff_payroll_runs` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `payroll_month` varchar(20) NOT NULL,
  `payroll_year` int(11) NOT NULL,
  `month_number` tinyint(4) NOT NULL,
  `run_date` date NOT NULL,
  `total_staff_count` int(11) NOT NULL DEFAULT 0,
  `total_gross_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_deductions_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_net_payable` decimal(14,2) NOT NULL DEFAULT 0.00,
  `total_eobi_employee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_eobi_employer` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_sessi_employee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_sessi_employer` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('draft','finalized','disbursed') DEFAULT 'draft',
  `created_by` int(10) UNSIGNED NOT NULL,
  `finalized_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_payroll_items`
--

CREATE TABLE `staff_payroll_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `payroll_run_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `employee_code` varchar(50) DEFAULT NULL,
  `staff_name` varchar(150) NOT NULL,
  `cnic_no` varchar(20) DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `disbursement_mode` enum('Bank','Cash','Cheque') DEFAULT 'Bank',
  `bank_account_no` varchar(50) DEFAULT NULL,
  `morning_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
  `basic_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `house_rent` decimal(12,2) NOT NULL DEFAULT 0.00,
  `medical_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `conveyance_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `utility_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `evening_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `special_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `arrears` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bonus` decimal(12,2) NOT NULL DEFAULT 0.00,
  `period_load` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
  `eobi_employee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `eobi_employer` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sessi_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sessi_employer` decimal(10,2) NOT NULL DEFAULT 0.00,
  `income_tax` decimal(10,2) NOT NULL DEFAULT 0.00,
  `provident_fund` decimal(10,2) NOT NULL DEFAULT 0.00,
  `provident_fund_employer` decimal(10,2) NOT NULL DEFAULT 0.00,
  `loan_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `excess_leave_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `late_joining_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `other_deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_deductions` decimal(12,2) NOT NULL DEFAULT 0.00,
  `net_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_payroll_month_adjustments`
--

CREATE TABLE `staff_payroll_month_adjustments` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `payroll_month` varchar(20) NOT NULL,
  `payroll_year` int(11) NOT NULL,
  `excess_leave_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `casual_leave_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `medical_leave_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `earned_leave_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `absent_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `morning_excess_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `evening_excess_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `late_joining_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `late_joining_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `manual_excess_leave_deduction` decimal(10,2) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_bank_letters`
--

CREATE TABLE `payroll_bank_letters` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `letter_no` varchar(50) NOT NULL,
  `payroll_run_id` int(10) UNSIGNED NOT NULL,
  `payroll_month` varchar(20) NOT NULL,
  `payroll_year` int(11) NOT NULL,
  `bank_name` varchar(100) NOT NULL,
  `branch_name` varchar(100) DEFAULT NULL,
  `account_no` varchar(50) DEFAULT NULL,
  `cheque_no` varchar(50) DEFAULT NULL,
  `cheque_date` date DEFAULT NULL,
  `letter_date` date NOT NULL,
  `staff_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `total_amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `scope` enum('all','special','regular') NOT NULL DEFAULT 'all',
  `signatory_title` varchar(100) DEFAULT 'Principal / Authorized Officer',
  `signatory_1` varchar(100) DEFAULT NULL,
  `signatory_2` varchar(100) DEFAULT NULL,
  `status` enum('draft','issued','cancelled') NOT NULL DEFAULT 'issued',
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_pf_policies`
--

CREATE TABLE `payroll_pf_policies` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `policy_name` varchar(100) NOT NULL,
  `employee_rate_percent` decimal(5,2) NOT NULL DEFAULT 10.00,
  `employer_matching_rate_percent` decimal(5,2) NOT NULL DEFAULT 10.00,
  `calculation_basis` enum('basic_salary','gross_salary') NOT NULL DEFAULT 'basic_salary',
  `effective_from` date NOT NULL DEFAULT '1970-01-01',
  `effective_to` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `legacy_payroll_archive`
--

CREATE TABLE `legacy_payroll_archive` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED DEFAULT NULL,
  `source_table` varchar(40) NOT NULL DEFAULT 'salary3',
  `supcode` varchar(30) DEFAULT NULL,
  `employee_code` varchar(50) DEFAULT NULL,
  `staff_name` varchar(150) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `cnic_no` varchar(25) DEFAULT NULL,
  `payroll_month` varchar(25) NOT NULL,
  `payroll_year` int(11) NOT NULL,
  `month_number` tinyint(4) DEFAULT 0,
  `disbursement_mode` varchar(30) DEFAULT 'Bank',
  `bank_account_no` varchar(50) DEFAULT NULL,
  `basic_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `house_rent` decimal(12,2) NOT NULL DEFAULT 0.00,
  `medical_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `conveyance_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `utility_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `morning_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
  `evening_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `special_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `arrears` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bonus` decimal(12,2) NOT NULL DEFAULT 0.00,
  `period_load` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_gross` decimal(14,2) NOT NULL DEFAULT 0.00,
  `eobi_employee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `eobi_employer` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sessi_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `income_tax` decimal(10,2) NOT NULL DEFAULT 0.00,
  `provident_fund` decimal(10,2) NOT NULL DEFAULT 0.00,
  `loan_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `excess_leave_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `late_joining_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `other_deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_deductions` decimal(14,2) NOT NULL DEFAULT 0.00,
  `net_salary` decimal(14,2) NOT NULL DEFAULT 0.00,
  `loan_balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `casual_leaves` decimal(5,2) NOT NULL DEFAULT 0.00,
  `earned_leaves` decimal(5,2) NOT NULL DEFAULT 0.00,
  `medical_leaves` decimal(5,2) NOT NULL DEFAULT 0.00,
  `absent_days` decimal(5,2) NOT NULL DEFAULT 0.00,
  `is_special` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payroll_staff_legacy_aliases`
--

CREATE TABLE `payroll_staff_legacy_aliases` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED NOT NULL,
  `legacy_source` varchar(50) NOT NULL DEFAULT 'foxpro',
  `legacy_code_type` enum('SUPCODE','EMP_ID') NOT NULL,
  `legacy_code` varchar(50) NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_expense_advances`
--

CREATE TABLE `staff_expense_advances` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `staff_id` int(10) UNSIGNED DEFAULT NULL,
  `recipient_name` varchar(150) NOT NULL,
  `recipient_type` enum('staff','outsider') NOT NULL DEFAULT 'staff',
  `department` varchar(100) DEFAULT NULL,
  `purpose` varchar(255) NOT NULL,
  `advance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `advance_date` date NOT NULL,
  `advance_voucher_no` varchar(50) DEFAULT NULL,
  `expense_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `expense_date` date DEFAULT NULL,
  `expense_voucher_no` varchar(50) DEFAULT NULL,
  `refund_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `refund_date` date DEFAULT NULL,
  `refund_voucher_no` varchar(50) DEFAULT NULL,
  `balance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('open','adjusted','settled') NOT NULL DEFAULT 'open',
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roll_number_configurations`
--

CREATE TABLE `roll_number_configurations` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL DEFAULT 'Default Pattern',
  `is_default` tinyint(1) DEFAULT 1,
  `format_template` varchar(255) NOT NULL DEFAULT '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}',
  `default_program_code` varchar(20) NOT NULL DEFAULT 'GEN',
  `shift_template_map` text DEFAULT NULL,
  `advance_shared_counter` tinyint(1) NOT NULL DEFAULT 0,
  `shift_code_map` text DEFAULT NULL,
  `admission_type_code_map` text DEFAULT NULL,
  `class_code_map` text DEFAULT NULL,
  `old_roll_template` varchar(255) NOT NULL DEFAULT '{YEAR_2}-{TECH_CODE2}T-{SEQ}',
  `old_roll_template_direct` varchar(255) NOT NULL DEFAULT '{YEAR_2}-{TECH_CODE2}T-II-{SEQ}',
  `reset_scope` enum('institution','session','program_session','tech_shift_session') DEFAULT 'tech_shift_session',
  `seq_padding` int(10) UNSIGNED DEFAULT 1,
  `starting_seq` int(10) UNSIGNED DEFAULT 1,
  `allow_manual_override` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roll_number_sequences`
--

CREATE TABLE `roll_number_sequences` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution_id` int(10) UNSIGNED NOT NULL,
  `config_id` int(10) UNSIGNED NOT NULL,
  `scope_key` varchar(100) NOT NULL,
  `current_seq` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) DEFAULT NULL,
  `session_id` int(11) DEFAULT 0,
  `technology_id` int(11) DEFAULT NULL,
  `roll_no` varchar(64) NOT NULL,
  `old_roll_no` varchar(64) DEFAULT NULL,
  `admission_form_no` varchar(50) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `father_name` varchar(255) DEFAULT NULL,
  `father_cnic` varchar(20) DEFAULT NULL,
  `father_profession` varchar(100) DEFAULT NULL,
  `religion` varchar(50) DEFAULT NULL,
  `nationality` varchar(50) DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `place_of_birth` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `permanent_address` text DEFAULT NULL,
  `domicile_province` varchar(100) DEFAULT NULL,
  `domicile_city` varchar(100) DEFAULT NULL,
  `domicile_district` varchar(100) DEFAULT NULL,
  `domicile_town` varchar(100) DEFAULT NULL,
  `residential_province` varchar(100) DEFAULT NULL,
  `residential_city` varchar(100) DEFAULT NULL,
  `residential_area` varchar(150) DEFAULT NULL,
  `ssc_exam_passed` varchar(50) DEFAULT NULL,
  `ssc_board` varchar(100) DEFAULT NULL,
  `ssc_roll_no` varchar(50) DEFAULT NULL,
  `ssc_passing_year` varchar(10) DEFAULT NULL,
  `ssc_marks_obtained` varchar(20) DEFAULT NULL,
  `ssc_total_marks` varchar(20) DEFAULT NULL,
  `ssc_grade` varchar(50) DEFAULT NULL,
  `ssc_letter_grade` varchar(10) DEFAULT NULL,
  `previous_academic_record_status` enum('complete','pending') NOT NULL DEFAULT 'pending',
  `docs_provisional_certificate` tinyint(1) NOT NULL DEFAULT 0,
  `docs_marks_sheet` tinyint(1) NOT NULL DEFAULT 0,
  `docs_photographs` tinyint(1) NOT NULL DEFAULT 0,
  `docs_cnic_bform` tinyint(1) NOT NULL DEFAULT 0,
  `docs_migration_certificate` tinyint(1) NOT NULL DEFAULT 0,
  `cnic` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `student_image` varchar(255) DEFAULT 'placeholder.png',
  `phone` varchar(20) DEFAULT NULL,
  `class_name` varchar(50) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `section` varchar(10) DEFAULT NULL,
  `enrollment_date` date DEFAULT NULL,
  `admission_type` enum('regular','direct_2nd_year','transfer','readmission') DEFAULT 'regular',
  `shift` varchar(20) DEFAULT 'Morning',
  `status` enum('active','pending_payment','pending_confirmation','inactive','suspended','graduated') DEFAULT 'active',
  `suspension_reason` text DEFAULT NULL,
  `username` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `parent_phone` varchar(20) DEFAULT NULL,
  `parent_email` varchar(255) DEFAULT NULL,
  `fee_plan_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_location_options`
--

CREATE TABLE `student_location_options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `province` varchar(100) NOT NULL,
  `city` varchar(100) NOT NULL DEFAULT '',
  `district` varchar(100) NOT NULL DEFAULT '',
  `area` varchar(150) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_location_hierarchy` (`institution_id`,`province`,`city`,`district`,`area`),
  KEY `idx_student_location_institution_active` (`institution_id`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

CREATE TABLE `email_worker_heartbeats` (
  `worker_key` varchar(64) NOT NULL,
  `owner_token` char(64) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'idle',
  `started_at` datetime DEFAULT NULL,
  `heartbeat_at` datetime NOT NULL,
  `last_finished_at` datetime DEFAULT NULL,
  `last_wake_requested_at` datetime DEFAULT NULL,
  `last_retention_at` datetime DEFAULT NULL,
  `last_error` varchar(1000) DEFAULT NULL,
  `processed_total` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `retention_rows_total` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `last_audit_failure_at` datetime DEFAULT NULL,
  `audit_failures_total` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`worker_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `email_delivery_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_id` char(36) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `attempt_no` smallint(5) UNSIGNED NOT NULL,
  `state` varchar(30) NOT NULL,
  `response_code` varchar(20) DEFAULT NULL,
  `provider_message_id` varchar(255) DEFAULT NULL,
  `safe_error` varchar(1000) DEFAULT NULL,
  `started_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_attempt` (`message_id`,`attempt_no`),
  KEY `idx_email_attempt_inst_started` (`institution_id`,`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `email_provider_events` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider` varchar(30) NOT NULL,
  `provider_event_id` varchar(100) NOT NULL,
  `message_id` char(36) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `event_type` varchar(30) NOT NULL,
  `recipient` varchar(254) NOT NULL,
  `reason` varchar(1000) DEFAULT NULL,
  `payload_hash` char(64) NOT NULL,
  `occurred_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_provider_event` (`provider`,`provider_event_id`),
  KEY `idx_email_event_message` (`message_id`,`occurred_at`),
  KEY `idx_email_event_inst_type` (`institution_id`,`event_type`,`occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_fee_plan_assignments`
--

CREATE TABLE `student_fee_plan_assignments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL,
  `admission_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `fee_plan_id` int(11) NOT NULL,
  `financial_purpose` enum('admission','tuition','other') NOT NULL DEFAULT 'other',
  `billing_mode` varchar(20) NOT NULL DEFAULT 'annual',
  `installment_count` tinyint(3) unsigned DEFAULT NULL,
  `defer_tuition_until_admission_paid` tinyint(1) NOT NULL DEFAULT 0,
  `first_installment_amount` decimal(12,2) DEFAULT NULL,
  `second_installment_amount` decimal(12,2) DEFAULT NULL,
  `recurring_amount` decimal(12,2) DEFAULT NULL,
  `interval_months` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `academic_year_no` tinyint(3) unsigned DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `first_due_date` date DEFAULT NULL,
  `promise_due_date` date DEFAULT NULL,
  `arrangement_notes` varchar(500) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `active_unique_key` varchar(100) GENERATED ALWAYS AS (if(`status` = 'active',concat(`institution_id`,'_',`student_id`,'_',`fee_plan_id`),NULL)) STORED,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sfpa_active_student_plan` (`active_unique_key`),
  KEY `idx_sfpa_inst_student` (`institution_id`,`student_id`),
  KEY `idx_sfpa_inst_plan` (`institution_id`,`fee_plan_id`),
  KEY `idx_sfpa_inst_session` (`institution_id`,`session_id`),
  KEY `idx_sfpa_inst_status` (`institution_id`,`status`),
  KEY `idx_sfpa_inst_year` (`institution_id`,`academic_year_no`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `action_type` enum('promote','graduate','demo','readmit') DEFAULT 'promote',
  `session_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `promotion_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `promoted_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subject_catalog` (
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `subject_name` varchar(100) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `subject_type` varchar(20) NOT NULL DEFAULT 'theory',
  `credit_hours` tinyint(3) unsigned DEFAULT NULL,
  `weekly_periods` tinyint(3) unsigned DEFAULT NULL,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `institution_id` int(11) NOT NULL,
  `catalog_id` int(11) DEFAULT NULL,
  `subject_name` varchar(100) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `section` varchar(50) DEFAULT NULL,
  `code` varchar(20) DEFAULT NULL,
  `subject_type` varchar(20) DEFAULT NULL,
  `credit_hours` tinyint(3) unsigned DEFAULT NULL,
  `weekly_periods` tinyint(3) unsigned DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `system_version`
--

CREATE TABLE `system_version` (
  `module` varchar(50) NOT NULL,
  `version` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `technologies`
--

CREATE TABLE `technologies` (
  `id` int(11) NOT NULL,
  `archived_at` datetime DEFAULT NULL,
  `dept_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `coordinator_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `seat_capacity` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `timetables`
--

CREATE TABLE `timetables` (
  `schedule_shift` varchar(20) NOT NULL DEFAULT '',
  `id` int(11) NOT NULL,
  `institution_id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `class_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `section` varchar(50) NOT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `technology_id` int(11) DEFAULT NULL,
  `is_break` tinyint(1) NOT NULL DEFAULT 0,
  `break_label` varchar(50) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `day_of_week` varchar(15) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `room_number` varchar(50) DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `color_code` varchar(10) DEFAULT '#3b82f6',
  `created_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  CONSTRAINT `chk_timetables_session` CHECK (`session_id` > 0),
  CONSTRAINT `chk_timetables_section` CHECK (TRIM(`section`) <> ''),
  CONSTRAINT `chk_timetables_technology` CHECK (`technology_id` IS NULL OR `technology_id` > 0),
  CONSTRAINT `chk_timetables_day` CHECK (`day_of_week` IN ('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')),
  CONSTRAINT `chk_timetables_time_range` CHECK (`end_time` > `start_time`),
  CONSTRAINT `chk_timetables_break_shape` CHECK (`is_break` IN (0,1) AND ((`is_break` = 1 AND `subject_id` IS NULL) OR (`is_break` = 0 AND `subject_id` IS NOT NULL)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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
  `force_password_change` tinyint(1) NOT NULL DEFAULT 0,
  `last_password_change` timestamp NULL DEFAULT NULL,
  `blocked` tinyint(1) DEFAULT 0,
  `suspension_reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `otp` varchar(6) DEFAULT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `otp_generated_at` int(11) DEFAULT NULL,
  `reputation` int(11) DEFAULT 0,
  `username` varchar(50) DEFAULT NULL,
  `verification_token` varchar(255) DEFAULT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'staff',
  `base_salary` decimal(10,2) DEFAULT 0.00,
  `department_id` int(11) DEFAULT NULL,
  `staff_department_id` int(11) DEFAULT NULL,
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
  `employment_type` enum('full_time','part_time','contract') DEFAULT NULL,
  `staff_status` enum('active','inactive','left') NOT NULL DEFAULT 'active',
  `bank_account` varchar(100) DEFAULT NULL,
  `emergency_contact` varchar(50) DEFAULT NULL,
  `subjects` text DEFAULT NULL,
  `qualifications` text DEFAULT NULL,
  `address` text DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `profile_lock_level` enum('none','admin','super_admin') NOT NULL DEFAULT 'none',
  `profile_locked_by` int(11) DEFAULT NULL,
  `profile_locked_at` datetime DEFAULT NULL,
  `profile_lock_reason` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `default_session_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_email_change_requests`
--

CREATE TABLE `student_email_change_requests` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `new_email` varchar(255) NOT NULL,
  `otp_hash` varchar(255) DEFAULT NULL,
  `status` enum('pending_delivery','pending','verified','expired','cancelled') NOT NULL DEFAULT 'pending_delivery',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_student_email_change_pending` (`institution_id`,`student_id`,`user_id`,`status`,`expires_at`),
  KEY `idx_student_email_change_verified` (`institution_id`,`student_id`,`user_id`,`status`,`verified_at`),
  KEY `idx_student_email_change_email` (`institution_id`,`new_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_technologies`
--

CREATE TABLE `user_technologies` (
  `user_id` int(11) NOT NULL,
  `technology_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_credential_settings`
--

CREATE TABLE `student_credential_settings` (
  `institution_id` int(10) unsigned NOT NULL,
  `password_pattern` enum('prefix_roll','roll_number','dob','fixed','random_memorable','random_hex') NOT NULL DEFAULT 'prefix_roll',
  `password_prefix` varchar(30) NOT NULL DEFAULT 'Std@',
  `fixed_password` varchar(100) NOT NULL DEFAULT 'Scholar@123',
  `dob_format` varchar(20) NOT NULL DEFAULT 'dmY',
  `roll_transform` enum('raw','clean','upper','lower') NOT NULL DEFAULT 'raw',
  `username_prefix` varchar(20) NOT NULL DEFAULT 'std',
  `username_pattern` enum('prefix_year_roll','tech_full_year_roll','tech_short_year_roll','roll_only','custom') NOT NULL DEFAULT 'tech_short_year_roll',
  `allow_roll_login` tinyint(1) NOT NULL DEFAULT 1,
  `force_password_change` tinyint(1) NOT NULL DEFAULT 1,
  `allow_portal_self_service` tinyint(1) NOT NULL DEFAULT 1,
  `min_password_length` int(10) unsigned NOT NULL DEFAULT 6,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`institution_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `accounting_accounts`
--
ALTER TABLE `accounting_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_accounting_account_code` (`institution_id`,`account_code`),
  ADD KEY `idx_accounting_accounts_inst_type` (`institution_id`,`account_type`,`is_active`);

--
-- Indexes for table `accounting_voucher_types`
--
ALTER TABLE `accounting_voucher_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_accounting_voucher_type` (`institution_id`,`type_code`);

--
-- Indexes for table `accounting_voucher_sequences`
--
ALTER TABLE `accounting_voucher_sequences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_accounting_voucher_sequence` (`institution_id`,`type_code`,`fiscal_year`);

--
-- Indexes for table `accounting_account_mappings`
--
ALTER TABLE `accounting_account_mappings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_inst_mapping_key` (`institution_id`,`mapping_key`),
  ADD KEY `idx_accounting_mappings_account` (`institution_id`,`account_id`);

--
-- Indexes for table `accounting_vouchers`
--
ALTER TABLE `accounting_vouchers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_accounting_voucher_no` (`institution_id`,`voucher_no`),
  ADD KEY `idx_accounting_vouchers_daybook` (`institution_id`,`voucher_date`,`status`),
  ADD KEY `idx_acc_vouchers_inst_date_id` (`institution_id`,`voucher_date`,`id`),
  ADD UNIQUE KEY `uniq_accounting_vouchers_source` (`institution_id`,`source_module`,`source_id`);

--
-- Indexes for table `accounting_ledger_entries`
--
ALTER TABLE `accounting_ledger_entries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_accounting_entries_voucher` (`institution_id`,`voucher_id`),
  ADD KEY `idx_accounting_entries_account_date` (`institution_id`,`account_id`,`entry_date`),
  ADD KEY `idx_entries_inst_acc_date_cover` (`institution_id`,`account_id`,`entry_date`,`debit`,`credit`),
  ADD KEY `idx_entries_inst_date_acc` (`institution_id`,`entry_date`,`account_id`,`debit`,`credit`);

--
-- Indexes for table `academic_risk_settings`
--
ALTER TABLE `academic_risk_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_inst_session` (`institution_id`,`session_id`),
  ADD KEY `idx_inst` (`institution_id`);

--
-- Indexes for table `academic_sessions`
--
ALTER TABLE `academic_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_session` (`institution_id`,`name`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `academic_class_sections`
--
ALTER TABLE `academic_class_sections`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_academic_class_section` (`institution_id`,`class_name`,`section`),
  ADD KEY `idx_academic_class_sections_inst_active` (`institution_id`,`is_active`,`class_name`);

--
-- Indexes for table `academic_classes`
--
ALTER TABLE `academic_classes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_academic_class` (`institution_id`,`class_name`),
  ADD UNIQUE KEY `uq_academic_classes_inst_id` (`institution_id`,`id`),
  ADD KEY `idx_academic_classes_inst_active` (`institution_id`,`is_active`,`class_name`),
  ADD KEY `idx_academic_classes_inst_year` (`institution_id`,`is_active`,`academic_year_no`,`sequence_no`,`class_name`);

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
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admit_card_configs_institution` (`institution_id`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `idx_ann_inst_created` (`institution_id`,`created_at`),
  ADD KEY `idx_ann_inst_session_created` (`institution_id`,`session_id`,`created_at`);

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
-- Indexes for table `assessment_events`
--
ALTER TABLE `assessment_events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_assessment_event_source` (`institution_id`,`source_type`,`source_id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_attendance_session_student_subject_date` (`institution_id`,`session_id`,`student_id`,`subject_id`,`date`,`lecture_start`),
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
-- Indexes for table `backup_jobs`
--
ALTER TABLE `backup_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `job_token` (`job_token`),
  ADD UNIQUE KEY `backup_lock` (`backup_lock`),
  ADD KEY `status` (`status`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `backup_settings`
--
ALTER TABLE `backup_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `email_logs`
--
ALTER TABLE `email_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_email_logs_message` (`institution_id`,`message_id`),
  ADD KEY `idx_email_logs_message_id` (`message_id`,`created_at`),
  ADD KEY `idx_email_logs_institution_created` (`institution_id`,`created_at`),
  ADD KEY `idx_email_logs_status_created` (`status`,`created_at`),
  ADD KEY `idx_email_logs_recipient_created` (`recipient`,`created_at`);

--
-- Indexes for table `email_queue`
--
ALTER TABLE `email_queue`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_email_queue_message_id` (`message_id`),
  ADD UNIQUE KEY `uq_email_queue_idempotency` (`institution_id`,`idempotency_key`),
  ADD KEY `idx_email_queue_status_schedule` (`status`,`scheduled_at`),
  ADD KEY `idx_email_queue_institution_created` (`institution_id`,`created_at`),
  ADD KEY `idx_email_queue_priority` (`priority`),
  ADD KEY `idx_email_queue_lease` (`status`,`lease_expires_at`),
  ADD KEY `idx_email_queue_tracking_due` (`status`,`tracking_mode`,`final_confirmation_due_at`);

--
-- Indexes for table `email_template_overrides`
--
ALTER TABLE `email_template_overrides`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_email_template_institution_key` (`institution_id`,`template_key`),
  ADD KEY `idx_email_template_institution` (`institution_id`);

--
-- Indexes for table `exam_policies`
--
ALTER TABLE `exam_policies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_exam_policies_inst_default` (`institution_id`,`is_default`,`is_active`);

--
-- Indexes for table `exam_policy_components`
--
ALTER TABLE `exam_policy_components`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_exam_policy_component` (`policy_id`,`component_key`),
  ADD KEY `idx_exam_components_inst_policy` (`institution_id`,`policy_id`);

--
-- Indexes for table `admit_card_clearance_rules`
--
ALTER TABLE `admit_card_clearance_rules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admit_rules_inst_policy` (`institution_id`,`policy_id`,`is_active`),
  ADD KEY `idx_admit_rules_fee_item` (`fee_plan_item_id`);

--
-- Indexes for table `examination_results`
--
ALTER TABLE `examination_results`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_exam_result` (`institution_id`,`academic_session_id`,`student_id`,`subject_id`),
  ADD KEY `idx_exam_result_session_subject` (`institution_id`,`academic_session_id`,`subject_id`,`status`),
  ADD KEY `idx_exam_result_student` (`institution_id`,`student_id`),
  ADD KEY `idx_exam_result_policy` (`policy_id`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_expense_entry` (`institution_id`,`title`,`amount`,`expense_date`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `idx_inst_vendor` (`institution_id`,`vendor_id`),
  ADD KEY `idx_inst_status` (`institution_id`,`status`),
  ADD KEY `idx_inst_exp_date` (`institution_id`,`expense_date`),
  ADD KEY `idx_voucher_id` (`voucher_id`);

--
-- Indexes for table `expense_vendors`
--
ALTER TABLE `expense_vendors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_inst_vendor_name` (`institution_id`,`vendor_name`),
  ADD KEY `idx_inst_vendor_active` (`institution_id`,`is_active`);

--
-- Indexes for table `expense_items`
--
ALTER TABLE `expense_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_expense_id` (`institution_id`,`expense_id`),
  ADD KEY `idx_expense_id` (`expense_id`);

--
-- Indexes for table `fee_concession_policies`
--
ALTER TABLE `fee_concession_policies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_fee_concession_policy_name` (`institution_id`,`fee_plan_id`,`name`),
  ADD KEY `idx_fee_concession_policy_plan` (`fee_plan_id`),
  ADD KEY `idx_fee_concession_policy_active` (`institution_id`,`is_active`),
  ADD KEY `idx_fee_discount_policy_session` (`institution_id`,`session_id`,`is_active`,`effective_from`,`effective_to`);

--
-- Indexes for table `fee_invoices`
--
ALTER TABLE `fee_invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_active_invoice` (`student_id`,`title`,`active_identity_due_date`,`institution_id`),
  ADD UNIQUE KEY `idx_token` (`token`),
  ADD UNIQUE KEY `uniq_fee_invoice_consumer_number` (`institution_id`,`consumer_number`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_inst_fkeys` (`institution_id`),
  ADD KEY `idx_student_fkeys` (`student_id`),
  ADD KEY `idx_fi_status` (`institution_id`,`status`),
  ADD KEY `idx_fi_duedate` (`institution_id`,`due_date`),
  ADD KEY `idx_inst_student_status` (`institution_id`,`student_id`,`status`),
  ADD KEY `idx_fi_inst_sess_id` (`institution_id`,`session_id`,`id`),
  ADD KEY `idx_fi_inst_sess_status_id` (`institution_id`,`session_id`,`status`,`id`),
  ADD KEY `idx_fi_installment_group` (`institution_id`,`installment_group_id`,`installment_no`),
  ADD KEY `idx_fee_invoice_billing_run` (`institution_id`,`billing_run_key`),
  ADD KEY `idx_fi_dashboard_created` (`institution_id`,`created_at`);

ALTER TABLE `fee_legacy_year_balances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_legacy_year_source` (`institution_id`,`source_hash`,`source_record_index`,`academic_year_no`),
  ADD KEY `idx_legacy_year_student` (`institution_id`,`student_id`,`academic_year_no`),
  ADD KEY `student_id` (`student_id`);

ALTER TABLE `fee_legacy_installments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_legacy_installment_source` (`institution_id`,`source_hash`,`source_record_index`,`installment_no`),
  ADD KEY `idx_legacy_installment_student` (`institution_id`,`student_id`,`academic_year_no`,`installment_no`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `fee_challan_sequences`
--
ALTER TABLE `fee_challan_sequences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_challan_sequence_scope` (`institution_id`,`scope_key`);

--
-- Indexes for table `fee_payments`
--
ALTER TABLE `fee_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `idx_fee_pay_inst_date` (`institution_id`,`payment_date`),
  ADD KEY `idx_fee_pay_dashboard_date` (`institution_id`,`status`,`payment_date`),
  ADD KEY `idx_fee_pay_dashboard_recent` (`institution_id`,`status`,`created_at`,`id`),
  ADD KEY `idx_fee_pay_dashboard_method` (`institution_id`,`status`,`payment_method`,`amount`),
  ADD KEY `idx_fee_payment_verification_source` (`institution_id`,`verification_source`,`status`),
  ADD UNIQUE KEY `uq_fee_payment_request_key` (`institution_id`,`request_key`),
  ADD UNIQUE KEY `uq_inst_txref` (`institution_id`,`transaction_ref`);


--
-- Indexes for table `fee_plans`
--
ALTER TABLE `fee_plans`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_institution` (`institution_id`),
  ADD KEY `idx_fee_plans_short_code` (`institution_id`,`short_code`),
  ADD KEY `idx_type` (`plan_type`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `fee_plan_items`
--
ALTER TABLE `fee_plan_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_plan_id` (`plan_id`),
  ADD KEY `idx_fee_plan_items_fee_head_id` (`fee_head_id`),
  ADD KEY `idx_sort_order` (`sort_order`);

--
-- Indexes for table `fee_structures`
--
ALTER TABLE `fee_structures`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `idx_fee_structures_fee_head` (`institution_id`,`fee_head_id`),
  ADD KEY `idx_fee_structures_fee_head_id` (`fee_head_id`);

--
-- Indexes for table `fee_heads`
--
ALTER TABLE `fee_heads`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_fee_heads_inst_code` (`institution_id`, `head_code`),
  ADD UNIQUE KEY `uk_fee_heads_inst_title` (`institution_id`, `title`),
  ADD KEY `idx_inst_category` (`institution_id`, `category_type`),
  ADD KEY `idx_inst_active` (`institution_id`, `is_active`);

--
-- Indexes for table `fee_invoice_items`
--
ALTER TABLE `fee_invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_invoice` (`institution_id`, `invoice_id`),
  ADD KEY `idx_inst_category` (`institution_id`, `category_type`),
  ADD KEY `idx_inst_head_title` (`institution_id`, `fee_head_title`),
  ADD KEY `idx_invoice_id` (`invoice_id`),
  ADD KEY `idx_fee_plan_item_id` (`fee_plan_item_id`),
  ADD KEY `idx_fee_invoice_items_fee_head` (`institution_id`,`fee_head_id`),
  ADD KEY `idx_fee_invoice_items_fee_head_id` (`fee_head_id`);

--
-- Indexes for table `global_attendance`
--
ALTER TABLE `global_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_id` (`student_id`,`att_date`),
  ADD KEY `idx_att_stats` (`institution_id`,`att_date`,`status`),
  ADD KEY `idx_student_date` (`student_id`,`att_date`),
  ADD KEY `idx_inst_date` (`institution_id`,`att_date`),
  ADD KEY `idx_ga_session` (`session_id`);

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
-- Indexes for table `grading_categories`
--
ALTER TABLE `grading_categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `scheme_id` (`scheme_id`);

--
-- Indexes for table `grading_schemes`
--
ALTER TABLE `grading_schemes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`);

--
-- Indexes for table `grading_scheme_assignments`
--
ALTER TABLE `grading_scheme_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `scheme_id` (`scheme_id`);

--
-- Indexes for table `homework`
--
ALTER TABLE `homework`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `token` (`token`),
  ADD KEY `fk_hw_assess_evt` (`assessment_event_id`);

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
-- Indexes for table `library_books`
--
ALTER TABLE `library_books`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `idx_library_books_inst_title` (`institution_id`, `title`),
  ADD KEY `idx_library_books_inst_isbn` (`institution_id`, `isbn`),
  ADD KEY `idx_library_books_inst_category` (`institution_id`, `category`),
  ADD KEY `idx_library_books_inst_rack` (`institution_id`, `location_rack`),
  ADD KEY `idx_lib_books_low_stock` (`institution_id`, `low_stock_threshold`, `available_qty`);

--
-- Indexes for table `library_reservations`
--
ALTER TABLE `library_reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lib_resv_queue` (`institution_id`, `book_id`, `status`, `reservation_date`);

--
-- Indexes for table `library_stock_adjustments`
--
ALTER TABLE `library_stock_adjustments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_book_created` (`institution_id`, `book_id`, `created_at`),
  ADD KEY `idx_inst_created` (`institution_id`, `created_at`);

--
-- Indexes for table `library_transactions`
--
ALTER TABLE `library_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `book_id` (`book_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `staff_id` (`staff_id`);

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
  ADD KEY `idx_perf_student_date_inst` (`student_id`,`exam_date`,`institution_id`),
  ADD KEY `fk_perf_assess_evt` (`assessment_event_id`),
  ADD KEY `fk_perf_cat` (`category_id`);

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
  ADD UNIQUE KEY `uq_quizzes_token` (`token`),
  ADD KEY `idx_quiz_inst_class` (`institution_id`,`class_name`,`session_id`),
  ADD KEY `fk_quiz_assess_evt` (`assessment_event_id`);

--
-- Indexes for table `quiz_answers`
--
ALTER TABLE `quiz_answers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_attempt_question` (`attempt_id`,`question_id`),
  ADD KEY `attempt_id` (`attempt_id`),
  ADD KEY `question_id` (`question_id`),
  ADD KEY `idx_quiz_answer_attempt_quiz` (`attempt_id`,`quiz_id`),
  ADD KEY `idx_quiz_answer_question_quiz` (`question_id`,`quiz_id`);

--
-- Indexes for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_quiz_attempt_id_quiz` (`id`,`quiz_id`),
  ADD UNIQUE KEY `unique_student_quiz` (`student_id`,`quiz_id`),
  ADD KEY `quiz_id` (`quiz_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_quiz_student_submit_status` (`student_id`,`submit_time`,`status`),
  ADD KEY `idx_student_quiz` (`student_id`,`quiz_id`);

--
-- Indexes for table `quiz_violation_events`
--
ALTER TABLE `quiz_violation_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_quiz_violation_tenant_attempt` (`institution_id`,`attempt_id`,`occurred_at`),
  ADD KEY `idx_quiz_violation_expiry` (`expires_at`),
  ADD KEY `fk_quiz_violation_quiz` (`quiz_id`),
  ADD KEY `fk_quiz_violation_attempt` (`attempt_id`),
  ADD KEY `fk_quiz_violation_student` (`student_id`);

--
-- Indexes for table `quiz_questions`
--
ALTER TABLE `quiz_questions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_quiz_question_id_quiz` (`id`,`quiz_id`),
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
  ADD KEY `step_id` (`step_id`),
  ADD KEY `idx_reg_fields_step_sort` (`step_id`,`sort_order`);

--
-- Indexes for table `reg_form_steps`
--
ALTER TABLE `reg_form_steps`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reg_steps_inst_step` (`inst_id`,`step_number`);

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
  ADD UNIQUE KEY `reference_id` (`reference_id`),
  ADD KEY `idx_sub_session_status` (`session_id`,`status`),
  ADD KEY `idx_reg_submission_student` (`student_id`),
  ADD KEY `idx_reg_submission_archive` (`session_id`,`archived_at`,`status`),
  ADD KEY `idx_reg_submission_assignee` (`session_id`,`assigned_to_user_id`,`status`),
  ADD KEY `idx_reg_submission_tech` (`session_id`,`technology_id`,`status`);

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
-- Indexes for table `staff_designations`
--
ALTER TABLE `staff_designations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inst_norm_designation` (`institution_id`, `normalized_name`),
  ADD KEY `idx_inst_designation_active` (`institution_id`, `is_active`),
  ADD KEY `idx_inst_recommended_role` (`institution_id`, `recommended_role`);

--
-- Indexes for table `schema_version`
--
ALTER TABLE `schema_version`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `version` (`version`);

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
  ADD UNIQUE KEY `uq_sms_queue_message_uuid` (`message_uuid`),
  ADD UNIQUE KEY `uq_sms_queue_idempotency` (`institution_id`,`idempotency_key`),
  ADD KEY `status` (`status`),
  ADD KEY `institution_id` (`institution_id`),
  ADD KEY `idx_status_source` (`status`,`source`),
  ADD KEY `idx_sms_queue_claim_due` (`institution_id`,`status`,`next_attempt_at`,`scheduled_at`,`id`),
  ADD KEY `idx_sms_queue_priority_due` (`institution_id`,`status`,`priority`,`next_attempt_at`,`scheduled_at`,`id`),
  ADD KEY `idx_sms_queue_lease` (`status`,`lease_expires_at`),
  ADD KEY `idx_sms_queue_provider_id` (`provider`,`provider_message_id`),
  ADD KEY `idx_sms_queue_recipient_user` (`institution_id`,`recipient_user_id`,`id`),
  ADD KEY `idx_sms_queue_reconcile_due` (`institution_id`,`status`,`reconciliation_next_at`,`accepted_at`,`id`);

ALTER TABLE `sms_delivery_events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sms_provider_event` (`provider_event_id`),
  ADD KEY `idx_sms_events_queue` (`institution_id`,`sms_queue_id`,`occurred_at`);

ALTER TABLE `sms_worker_heartbeats`
  ADD PRIMARY KEY (`worker_key`);

ALTER TABLE `messaging_consents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_messaging_consent_recipient` (`institution_id`,`phone_number`,`channel`),
  ADD KEY `idx_messaging_consent_status` (`institution_id`,`channel`,`status`);

ALTER TABLE `messaging_suppressions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_messaging_suppression_recipient` (`institution_id`,`phone_number`,`channel`),
  ADD KEY `idx_messaging_suppression_active` (`institution_id`,`channel`,`expires_at`);

ALTER TABLE `messaging_daily_usage`
  ADD PRIMARY KEY (`institution_id`,`usage_date`,`channel`);

--
-- Indexes for table `staff_password_tokens`
--
ALTER TABLE `staff_password_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_staff_password_token_hash` (`token_hash`),
  ADD KEY `idx_staff_password_user_active` (`institution_id`,`user_id`,`used_at`),
  ADD KEY `idx_staff_password_expiry` (`expires_at`);

--
-- Indexes for table `staff_payroll`
--
ALTER TABLE `staff_payroll`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `payroll_eobi_slabs`
--
ALTER TABLE `payroll_eobi_slabs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst` (`institution_id`),
  ADD KEY `idx_inst_active_effective` (`institution_id`,`is_active`,`effective_from`,`effective_to`);

--
-- Indexes for table `payroll_settings`
--
ALTER TABLE `payroll_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_inst_payroll_settings` (`institution_id`);

--
-- Indexes for table `payroll_tax_slabs`
--
ALTER TABLE `payroll_tax_slabs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_tax_slabs` (`institution_id`,`fiscal_year`,`is_active`),
  ADD KEY `idx_inst_tax_range` (`institution_id`,`is_active`,`annual_income_from`);

--
-- Indexes for table `payroll_sessi_policies`
--
ALTER TABLE `payroll_sessi_policies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_sessi` (`institution_id`,`is_active`,`effective_from`,`effective_to`);


--
-- Indexes for table `staff_loan_accounts`
--
ALTER TABLE `staff_loan_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_staff_loan_reference` (`institution_id`,`reference_no`),
  ADD KEY `idx_staff_loan_staff_status` (`institution_id`,`staff_id`,`status`),
  ADD KEY `idx_staff_loan_institution` (`institution_id`);

--
-- Indexes for table `staff_loan_recoveries`
--
ALTER TABLE `staff_loan_recoveries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_staff_recovery_loan` (`institution_id`,`loan_account_id`),
  ADD KEY `idx_staff_recovery_staff` (`institution_id`,`staff_id`),
  ADD KEY `idx_staff_recovery_run` (`institution_id`,`payroll_run_id`);

--
-- Indexes for table `staff_salary_structures`
--
ALTER TABLE `staff_salary_structures`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_inst_staff` (`institution_id`,`staff_id`),
  ADD KEY `idx_inst` (`institution_id`);

--
-- Indexes for table `staff_payroll_runs`
--
ALTER TABLE `staff_payroll_runs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_inst_month_year` (`institution_id`,`payroll_month`,`payroll_year`),
  ADD KEY `idx_inst` (`institution_id`),
  ADD KEY `idx_payroll_runs_inst_year_month` (`institution_id`,`payroll_year`,`month_number`);

--
-- Indexes for table `staff_payroll_items`
--
ALTER TABLE `staff_payroll_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst` (`institution_id`),
  ADD KEY `idx_run` (`payroll_run_id`),
  ADD KEY `idx_staff` (`staff_id`);

--
-- Indexes for table `staff_payroll_month_adjustments`
--
ALTER TABLE `staff_payroll_month_adjustments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_staff_month_adj` (`institution_id`,`staff_id`,`payroll_month`,`payroll_year`),
  ADD KEY `idx_inst_month_year` (`institution_id`,`payroll_month`,`payroll_year`);

--
-- Indexes for table `payroll_bank_letters`
--
ALTER TABLE `payroll_bank_letters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_inst_bank_letter` (`institution_id`, `letter_no`),
  ADD KEY `idx_inst_run_letter` (`institution_id`, `payroll_run_id`),
  ADD KEY `idx_inst_letter_date` (`institution_id`, `letter_date`);

--
-- Indexes for table `payroll_pf_policies`
--
ALTER TABLE `payroll_pf_policies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_pf_active` (`institution_id`, `is_active`, `effective_from`);

--
-- Indexes for table `legacy_payroll_archive`
--
ALTER TABLE `legacy_payroll_archive`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_legacy_inst_staff_id` (`institution_id`, `staff_id`),
  ADD KEY `idx_legacy_inst_year_month` (`institution_id`, `payroll_year`, `month_number`),
  ADD KEY `idx_legacy_inst_staff` (`institution_id`, `staff_name`),
  ADD KEY `idx_legacy_inst_code` (`institution_id`, `employee_code`),
  ADD KEY `idx_legacy_inst_supcode` (`institution_id`, `supcode`);

--
-- Indexes for table `payroll_staff_legacy_aliases`
--
ALTER TABLE `payroll_staff_legacy_aliases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_inst_source_codetype_code` (`institution_id`, `legacy_source`, `legacy_code_type`, `legacy_code`),
  ADD KEY `idx_inst_staff` (`institution_id`, `staff_id`);

--
-- Indexes for table `staff_expense_advances`
--
ALTER TABLE `staff_expense_advances`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst_advance_staff` (`institution_id`, `staff_id`),
  ADD KEY `idx_inst_advance_status` (`institution_id`, `status`),
  ADD KEY `idx_inst_advance_date` (`institution_id`, `advance_date`);

--
-- Indexes for table `roll_number_configurations`
--
ALTER TABLE `roll_number_configurations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_inst` (`institution_id`),
  ADD KEY `idx_inst_def` (`institution_id`,`is_default`);

--
-- Indexes for table `roll_number_sequences`
--
ALTER TABLE `roll_number_sequences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_inst_config_scope` (`institution_id`,`config_id`,`scope_key`),
  ADD KEY `idx_inst` (`institution_id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_roll_per_sess` (`institution_id`,`session_id`,`roll_no`),
  ADD UNIQUE KEY `uq_inst_student` (`institution_id`,`id`),
  ADD KEY `idx_roll_no` (`roll_no`),
  ADD KEY `idx_class` (`class_name`,`section`),
  ADD KEY `idx_student_institution` (`institution_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `idx_inst_status` (`institution_id`,`status`),
  ADD KEY `fee_plan_id` (`fee_plan_id`),
  ADD KEY `idx_inst_class_status` (`institution_id`,`class_name`,`status`),
  ADD KEY `idx_students_inst_prev_acad` (`institution_id`,`previous_academic_record_status`);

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
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_sph_inst_tech` (`institution_id`,`technology_id`),
  ADD KEY `idx_sph_inst_student_action_date` (`institution_id`,`student_id`,`action_type`,`promotion_date`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_subject` (`institution_id`,`class_name`,`subject_name`,`section`,`technology_id`),
  ADD KEY `idx_subject_catalog` (`institution_id`,`catalog_id`),
  ADD KEY `idx_subject_teacher` (`institution_id`,`teacher_id`),
  ADD KEY `idx_subject_archive` (`institution_id`,`is_archived`);

ALTER TABLE `subject_catalog`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_subject_catalog_inst_id` (`institution_id`,`id`),
  ADD UNIQUE KEY `uq_subject_catalog_name` (`institution_id`,`subject_name`),
  ADD UNIQUE KEY `uq_subject_catalog_code` (`institution_id`,`code`),
  ADD KEY `idx_subject_catalog_active` (`institution_id`,`is_archived`);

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
  ADD KEY `idx_timetable_overlap` (`institution_id`,`session_id`,`technology_id`,`class_name`,`section`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `idx_timetable_teacher` (`institution_id`,`session_id`,`staff_id`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `idx_timetable_room` (`institution_id`,`session_id`,`room_number`,`day_of_week`,`start_time`,`end_time`),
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
  ADD KEY `idx_users_staff_department` (`institution_id`,`staff_department_id`),
  ADD KEY `idx_users_inst_staff_status` (`institution_id`,`staff_status`),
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
-- AUTO_INCREMENT for table `accounting_accounts`
--
ALTER TABLE `accounting_accounts`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `accounting_voucher_types`
--
ALTER TABLE `accounting_voucher_types`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `accounting_voucher_sequences`
--
ALTER TABLE `accounting_voucher_sequences`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `accounting_vouchers`
--
ALTER TABLE `accounting_vouchers`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `accounting_account_mappings`
--
ALTER TABLE `accounting_account_mappings`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `accounting_ledger_entries`
--
ALTER TABLE `accounting_ledger_entries`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `academic_risk_settings`
--
ALTER TABLE `academic_risk_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `academic_sessions`
--
ALTER TABLE `academic_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `academic_class_sections`
--
ALTER TABLE `academic_class_sections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `academic_classes`
--
ALTER TABLE `academic_classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `admin_logs`
--
ALTER TABLE `admin_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `admit_card_configs`
--
ALTER TABLE `admit_card_configs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_tokens`
--
ALTER TABLE `api_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `assessment_events`
--
ALTER TABLE `assessment_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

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
-- AUTO_INCREMENT for table `backup_jobs`
--
ALTER TABLE `backup_jobs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_logs`
--
ALTER TABLE `email_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_queue`
--
ALTER TABLE `email_queue`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_template_overrides`
--
ALTER TABLE `email_template_overrides`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_policies`
--
ALTER TABLE `exam_policies`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_policy_components`
--
ALTER TABLE `exam_policy_components`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `admit_card_clearance_rules`
--
ALTER TABLE `admit_card_clearance_rules`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `examination_results`
--
ALTER TABLE `examination_results`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expense_vendors`
--
ALTER TABLE `expense_vendors`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expense_items`
--
ALTER TABLE `expense_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_concession_policies`
--
ALTER TABLE `fee_concession_policies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_invoices`
--
ALTER TABLE `fee_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `fee_legacy_year_balances`
  MODIFY `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT;

ALTER TABLE `fee_legacy_installments`
  MODIFY `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_challan_sequences`
--
ALTER TABLE `fee_challan_sequences`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_payments`
--
ALTER TABLE `fee_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;


--
-- AUTO_INCREMENT for table `fee_plans`
--
ALTER TABLE `fee_plans`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_plan_items`
--
ALTER TABLE `fee_plan_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_structures`
--
ALTER TABLE `fee_structures`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_heads`
--
ALTER TABLE `fee_heads`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `fee_invoice_items`
--
ALTER TABLE `fee_invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `global_attendance`
--
ALTER TABLE `global_attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `global_attendance_settings`
--
ALTER TABLE `global_attendance_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `global_attendance_sms`
--
ALTER TABLE `global_attendance_sms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `global_attendance_sms_logs`
--
ALTER TABLE `global_attendance_sms_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grading_categories`
--
ALTER TABLE `grading_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grading_schemes`
--
ALTER TABLE `grading_schemes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grading_scheme_assignments`
--
ALTER TABLE `grading_scheme_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `homework`
--
ALTER TABLE `homework`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `homework_submissions`
--
ALTER TABLE `homework_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `id_card_configs`
--
ALTER TABLE `id_card_configs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `institutions`
--
ALTER TABLE `institutions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `library_books`
--
ALTER TABLE `library_books`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `library_reservations`
--
ALTER TABLE `library_reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `library_stock_adjustments`
--
ALTER TABLE `library_stock_adjustments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `library_transactions`
--
ALTER TABLE `library_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_logs`
--
ALTER TABLE `login_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `online_classes`
--
ALTER TABLE `online_classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quiz_answers`
--
ALTER TABLE `quiz_answers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quiz_violation_events`
--
ALTER TABLE `quiz_violation_events`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quiz_questions`
--
ALTER TABLE `quiz_questions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rate_limits`
--
ALTER TABLE `rate_limits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rate_limit_log`
--
ALTER TABLE `rate_limit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reg_form_fields`
--
ALTER TABLE `reg_form_fields`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reg_form_steps`
--
ALTER TABLE `reg_form_steps`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_designations`
--
ALTER TABLE `staff_designations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schema_version`
--
ALTER TABLE `schema_version`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sms_queue`
--
ALTER TABLE `sms_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `sms_delivery_events`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `messaging_consents`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `messaging_suppressions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_password_tokens`
--
ALTER TABLE `staff_password_tokens`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_payroll`
--
ALTER TABLE `staff_payroll`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_eobi_slabs`
--
ALTER TABLE `payroll_eobi_slabs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_settings`
--
ALTER TABLE `payroll_settings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_tax_slabs`
--
ALTER TABLE `payroll_tax_slabs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_sessi_policies`
--
ALTER TABLE `payroll_sessi_policies`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;


--
-- AUTO_INCREMENT for table `staff_loan_accounts`
--
ALTER TABLE `staff_loan_accounts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_loan_recoveries`
--
ALTER TABLE `staff_loan_recoveries`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_salary_structures`
--
ALTER TABLE `staff_salary_structures`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_payroll_runs`
--
ALTER TABLE `staff_payroll_runs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_payroll_items`
--
ALTER TABLE `staff_payroll_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_payroll_month_adjustments`
--
ALTER TABLE `staff_payroll_month_adjustments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_bank_letters`
--
ALTER TABLE `payroll_bank_letters`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_pf_policies`
--
ALTER TABLE `payroll_pf_policies`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `legacy_payroll_archive`
--
ALTER TABLE `legacy_payroll_archive`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payroll_staff_legacy_aliases`
--
ALTER TABLE `payroll_staff_legacy_aliases`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_expense_advances`
--
ALTER TABLE `staff_expense_advances`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roll_number_configurations`
--
ALTER TABLE `roll_number_configurations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roll_number_sequences`
--
ALTER TABLE `roll_number_sequences`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_fee_allocations`
--
ALTER TABLE `student_fee_allocations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_promotion_history`
--
ALTER TABLE `student_promotion_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `subject_catalog`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `technologies`
--
ALTER TABLE `technologies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `timetables`
--
ALTER TABLE `timetables`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

ALTER TABLE `student_id_card_status`
  ADD CONSTRAINT `fk_id_card_status_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

ALTER TABLE `student_credential_slip_status`
  ADD CONSTRAINT `fk_credential_slip_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_staff_department` FOREIGN KEY (`staff_department_id`) REFERENCES `staff_departments` (`id`) ON DELETE SET NULL;

ALTER TABLE `staff_departments`
  ADD CONSTRAINT `fk_staff_departments_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_staff_departments_source_role` FOREIGN KEY (`source_role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT;

--
-- Kiosk references require the session, user and institution indexes above.
--
ALTER TABLE `attendance_kiosk_devices`
  ADD CONSTRAINT `fk_attendance_kiosk_device_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_attendance_kiosk_device_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_attendance_kiosk_device_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `attendance_kiosk_events`
  ADD CONSTRAINT `fk_attendance_kiosk_event_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_attendance_kiosk_event_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_attendance_kiosk_event_device` FOREIGN KEY (`device_id`) REFERENCES `attendance_kiosk_devices` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `attendance_day_schedules`
--
ALTER TABLE `attendance_gate_schedule_history`
  ADD CONSTRAINT `fk_gate_schedule_history_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `attendance_day_schedules`
  ADD CONSTRAINT `fk_attendance_day_schedule_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_email_change_requests`
--
ALTER TABLE `student_email_change_requests`
  ADD CONSTRAINT `fk_student_email_change_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_student_email_change_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_student_email_change_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `audit_events`
--
ALTER TABLE `audit_events`
  ADD CONSTRAINT `fk_audit_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `admit_card_configs`
--
ALTER TABLE `admit_card_configs`
  ADD CONSTRAINT `fk_admit_card_configs_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `assessment_events`
--
ALTER TABLE `assessment_events`
  ADD CONSTRAINT `assessment_events_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `assessment_events_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `grading_categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `fk_attendance_student_retain` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_attendance_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `global_attendance`
--
ALTER TABLE `global_attendance`
  ADD CONSTRAINT `fk_ga_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_ga_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_ga_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Constraints for table `departments`
--
ALTER TABLE `departments`
  ADD CONSTRAINT `departments_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `email_logs`
--
ALTER TABLE `email_logs`
  ADD CONSTRAINT `fk_email_logs_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `email_queue`
--
ALTER TABLE `email_queue`
  ADD CONSTRAINT `fk_email_queue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `email_suppressions`
  ADD CONSTRAINT `fk_email_suppression_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `sms_queue`
  ADD CONSTRAINT `fk_sms_queue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `sms_delivery_events`
  ADD CONSTRAINT `fk_sms_event_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sms_event_queue` FOREIGN KEY (`sms_queue_id`) REFERENCES `sms_queue` (`id`) ON DELETE CASCADE;

ALTER TABLE `messaging_consents`
  ADD CONSTRAINT `fk_messaging_consent_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `messaging_suppressions`
  ADD CONSTRAINT `fk_messaging_suppression_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `messaging_daily_usage`
  ADD CONSTRAINT `fk_messaging_usage_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `email_delivery_attempts`
--
ALTER TABLE `email_delivery_attempts`
  ADD CONSTRAINT `fk_email_attempt_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `email_provider_events`
--
ALTER TABLE `email_provider_events`
  ADD CONSTRAINT `fk_email_event_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `expenses`
--
ALTER TABLE `expenses`
  ADD CONSTRAINT `expenses_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_concession_policies`
--
ALTER TABLE `fee_concession_policies`
  ADD CONSTRAINT `fee_concession_policies_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fee_concession_policies_ibfk_2` FOREIGN KEY (`fee_plan_id`) REFERENCES `fee_plans` (`id`) ON DELETE CASCADE;

ALTER TABLE `fee_exemptions`
  ADD CONSTRAINT `fk_fee_exemption_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_fee_exemption_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_fee_exemption_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_fee_exemption_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE RESTRICT;

ALTER TABLE `fee_exemption_assignees`
  ADD CONSTRAINT `fk_fee_exemption_assignee_inst` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fee_exemption_assignee_exemption` FOREIGN KEY (`exemption_id`) REFERENCES `fee_exemptions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fee_exemption_assignee_approver` FOREIGN KEY (`approver_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_fee_exemption_assignee_assigned_by` FOREIGN KEY (`assigned_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `fee_invoices`
--
ALTER TABLE `fee_invoices`
  ADD CONSTRAINT `fee_invoices_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fee_invoices_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

ALTER TABLE `fee_voucher_reissues`
  ADD CONSTRAINT `fk_fee_voucher_reissue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fee_voucher_reissue_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_fee_voucher_reissue_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT;

ALTER TABLE `fee_legacy_year_balances`
  ADD CONSTRAINT `fk_legacy_year_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_legacy_year_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

ALTER TABLE `fee_legacy_installments`
  ADD CONSTRAINT `fk_legacy_installment_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_legacy_installment_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_payments`
--
ALTER TABLE `fee_payments`
  ADD CONSTRAINT `fee_payments_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fee_payments_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE CASCADE;

CREATE TABLE IF NOT EXISTS payment_reference_conflicts (
    institution_id INT NOT NULL,
    reference_key VARCHAR(150) NOT NULL,
    source_type ENUM('fee_payment','admission_form_voucher') NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    reference_display VARCHAR(150) NOT NULL,
    detected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    review_status ENUM('pending','reviewed') NOT NULL DEFAULT 'pending',
    PRIMARY KEY (institution_id,reference_key,source_type,source_id),
    CONSTRAINT fk_reference_conflict_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `payment_reference_registry`
  ADD CONSTRAINT `fk_payment_reference_registry_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `fee_collection_reconciliation_payments`
  ADD CONSTRAINT `fk_collection_reconciliation_payment_parent` FOREIGN KEY (`reconciliation_id`) REFERENCES `fee_collection_reconciliations` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_collection_reconciliation_payment_record` FOREIGN KEY (`fee_payment_id`) REFERENCES `fee_payments` (`id`) ON DELETE RESTRICT;


--
-- Constraints for table `fee_plan_items`
--
ALTER TABLE `fee_plan_items`
  ADD CONSTRAINT `fee_plan_items_ibfk_1` FOREIGN KEY (`plan_id`) REFERENCES `fee_plans` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_structures`
--
ALTER TABLE `fee_structures`
  ADD CONSTRAINT `fee_structures_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fee_structures_fee_head` FOREIGN KEY (`fee_head_id`) REFERENCES `fee_heads` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `fee_heads`
--
ALTER TABLE `fee_heads`
  ADD CONSTRAINT `fee_heads_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `fee_invoice_items`
--
ALTER TABLE `fee_invoice_items`
  ADD CONSTRAINT `fee_invoice_items_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fee_invoice_items_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fee_invoice_items_fee_head` FOREIGN KEY (`fee_head_id`) REFERENCES `fee_heads` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `grading_categories`
--
ALTER TABLE `grading_categories`
  ADD CONSTRAINT `grading_categories_ibfk_1` FOREIGN KEY (`scheme_id`) REFERENCES `grading_schemes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `grading_schemes`
--
ALTER TABLE `grading_schemes`
  ADD CONSTRAINT `grading_schemes_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `grading_scheme_assignments`
--
ALTER TABLE `grading_scheme_assignments`
  ADD CONSTRAINT `grading_scheme_assignments_ibfk_1` FOREIGN KEY (`scheme_id`) REFERENCES `grading_schemes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `homework`
--
ALTER TABLE `homework`
  ADD CONSTRAINT `fk_hw_assess_evt` FOREIGN KEY (`assessment_event_id`) REFERENCES `assessment_events` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `homework_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `homework_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `homework_submissions`
--
ALTER TABLE `homework_submissions`
  ADD CONSTRAINT `homework_submissions_ibfk_1` FOREIGN KEY (`homework_id`) REFERENCES `homework` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `homework_submissions_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `library_books`
--
ALTER TABLE `library_books`
  ADD CONSTRAINT `library_books_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `library_transactions`
--
ALTER TABLE `library_transactions`
  ADD CONSTRAINT `library_transactions_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `library_transactions_ibfk_2` FOREIGN KEY (`book_id`) REFERENCES `library_books` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `library_transactions_ibfk_3` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `library_transactions_ibfk_4` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `performance`
--
ALTER TABLE `performance`
  ADD CONSTRAINT `fk_perf_assess_evt` FOREIGN KEY (`assessment_event_id`) REFERENCES `assessment_events` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_perf_cat` FOREIGN KEY (`category_id`) REFERENCES `grading_categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `performance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `performance_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD CONSTRAINT `fk_quiz_assess_evt` FOREIGN KEY (`assessment_event_id`) REFERENCES `assessment_events` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `quizzes_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quiz_answers`
--
ALTER TABLE `quiz_answers`
  ADD CONSTRAINT `quiz_answers_ibfk_1` FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `quiz_answers_ibfk_2` FOREIGN KEY (`question_id`) REFERENCES `quiz_questions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quiz_answer_attempt_quiz` FOREIGN KEY (`attempt_id`,`quiz_id`) REFERENCES `quiz_attempts` (`id`,`quiz_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quiz_answer_question_quiz` FOREIGN KEY (`question_id`,`quiz_id`) REFERENCES `quiz_questions` (`id`,`quiz_id`) ON DELETE CASCADE;

--
-- Constraints for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD CONSTRAINT `quiz_attempts_ibfk_1` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quiz_attempt_student_retained` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `quiz_violation_events`
--
ALTER TABLE `quiz_violation_events`
  ADD CONSTRAINT `fk_quiz_violation_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quiz_violation_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_quiz_violation_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_quiz_violation_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL;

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
-- Constraints for table `reg_form_steps`
--
ALTER TABLE `reg_form_steps`
  ADD CONSTRAINT `fk_reg_steps_institution` FOREIGN KEY (`inst_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `reg_submissions`
--
ALTER TABLE `reg_submissions`
  ADD CONSTRAINT `fk_reg_submission_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_reg_submission_assignee` FOREIGN KEY (`assigned_to_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_reg_submission_tech` FOREIGN KEY (`technology_id`) REFERENCES `technologies` (`id`) ON DELETE SET NULL;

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
-- Constraints for table `admission_activity`
--
ALTER TABLE `admission_activity`
  ADD CONSTRAINT `fk_admission_activity_submission` FOREIGN KEY (`submission_id`) REFERENCES `reg_submissions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `admission_form_vouchers`
--
ALTER TABLE `admission_form_vouchers`
  ADD UNIQUE KEY `uq_afv_inst_id` (`institution_id`,`id`),
  ADD CONSTRAINT `fk_afv_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_afv_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_afv_technology` FOREIGN KEY (`technology_id`) REFERENCES `technologies` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_afv_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_afv_superseded_invoice` FOREIGN KEY (`superseded_fee_invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT;

ALTER TABLE `admission_form_voucher_reissues`
  ADD CONSTRAINT `fk_afv_reissue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_afv_reissue_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `admission_form_vouchers` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `student_location_options`
--
ALTER TABLE `student_location_options`
  ADD CONSTRAINT `fk_student_location_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `timetables`
--
ALTER TABLE `timetables`
  ADD CONSTRAINT `timetables_ibfk_1` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_timetables_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_timetables_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_timetables_technology` FOREIGN KEY (`technology_id`) REFERENCES `technologies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_timetables_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;

ALTER TABLE `subject_catalog`
  ADD CONSTRAINT `fk_subject_catalog_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;

ALTER TABLE `subjects`
  ADD CONSTRAINT `fk_subject_catalog_mapping` FOREIGN KEY (`institution_id`,`catalog_id`) REFERENCES `subject_catalog` (`institution_id`,`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
SET FOREIGN_KEY_CHECKS = 1;

--
-- Constraints for table `staff_loan_recoveries`
--
ALTER TABLE `staff_loan_recoveries`
  ADD CONSTRAINT `fk_staff_loan_recoveries_account` FOREIGN KEY (`loan_account_id`) REFERENCES `staff_loan_accounts` (`id`) ON DELETE CASCADE;

-- --------------------------------------------------------
-- Table structure for table `student_admissions`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `student_admissions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `roll_number` VARCHAR(50) NOT NULL,
  `admission_form_no` VARCHAR(50) NULL,
  `provisional_reference` VARCHAR(50) NULL,
  `academic_session_id` INT NOT NULL,
  `department_id` INT NOT NULL,
  `technology_id` INT NULL,
  `academic_class_id` INT NULL,
  `class_name` VARCHAR(50) NOT NULL,
  `section_id` INT NULL,
  `section` VARCHAR(50) NULL,
  `admission_type` VARCHAR(50) NOT NULL DEFAULT 'regular',
  `shift` VARCHAR(20) NOT NULL DEFAULT 'Morning',
  `status` VARCHAR(50) NOT NULL DEFAULT 'active',
  `admission_date` DATE NOT NULL,
  `seat_reserved_at` DATETIME NULL,
  `seat_reserved_until` DATETIME NULL,
  `confirmed_at` DATETIME NULL,
  `concession_type` VARCHAR(50) NULL DEFAULT 'None',
  `freeze_date` DATE NULL,
  `expected_resume_date` DATE NULL,
  `resume_date` DATE NULL,
  `cancellation_date` DATE NULL,
  `cancellation_reason` TEXT NULL,
  `previous_admission_id` INT NULL,
  `legacy_source` VARCHAR(100) NULL,
  `legacy_record_no` INT NULL,
  `legacy_import_key` VARCHAR(120) NOT NULL,
  `remarks` TEXT NULL,
  `created_by_user_id` INT NULL,
  `updated_by_user_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `active_roll_unique` VARCHAR(120) GENERATED ALWAYS AS (
      IF(`status` = 'active', CONCAT(`institution_id`, '-', `academic_session_id`, '-', `roll_number`), NULL)
  ) STORED,
  `active_student_unique` VARCHAR(80) GENERATED ALWAYS AS (
      IF(`status` = 'active', CONCAT(`institution_id`, '-', `student_id`), NULL)
  ) STORED,
  INDEX `idx_inst_roll` (`institution_id`, `roll_number`),
  INDEX `idx_inst_session_roll` (`institution_id`, `academic_session_id`, `roll_number`),
  UNIQUE KEY `uq_active_roll` (`active_roll_unique`),
  UNIQUE KEY `uq_sa_one_active_student` (`active_student_unique`),
  UNIQUE KEY `uq_inst_import_key` (`institution_id`, `legacy_import_key`),
  UNIQUE KEY `uq_sa_inst_provisional_ref` (`institution_id`, `provisional_reference`),
  INDEX `idx_student` (`student_id`),
  INDEX `idx_sa_inst_student_date_id` (`institution_id`, `student_id`, `admission_date`, `id`),
  INDEX `idx_sa_inst_student_status_session_id` (`institution_id`, `student_id`, `status`, `academic_session_id`, `id`),
  INDEX `idx_sa_student_session_status` (`institution_id`, `student_id`, `academic_session_id`, `status`, `id`),
  INDEX `idx_sa_inst_status_tech_session_student` (`institution_id`,`status`,`technology_id`,`academic_session_id`,`student_id`),
  INDEX `idx_session` (`academic_session_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_tech` (`technology_id`),
  INDEX `idx_sa_inst_class_id` (`institution_id`, `academic_class_id`),
  INDEX `idx_sa_provisional_expiry` (`institution_id`, `academic_session_id`, `technology_id`, `status`, `seat_reserved_until`),
  INDEX `idx_prev_adm` (`previous_admission_id`),
  CONSTRAINT `fk_sa_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sa_session` FOREIGN KEY (`academic_session_id`) REFERENCES `academic_sessions` (`id`),
  CONSTRAINT `fk_sa_academic_class` FOREIGN KEY (`institution_id`, `academic_class_id`) REFERENCES `academic_classes` (`institution_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `student_fee_plan_assignments`
  ADD CONSTRAINT `fk_sfpa_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT;

-- --------------------------------------------------------
-- Table structure for table `student_admission_status_history`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `student_admission_status_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `admission_id` INT NOT NULL,
  `action_type` VARCHAR(50) NOT NULL,
  `status_before` VARCHAR(50) NOT NULL,
  `status_after` VARCHAR(50) NOT NULL,
  `effective_date` DATE NOT NULL,
  `reason` VARCHAR(255) NULL,
  `remarks` TEXT NULL,
  `old_roll_number` VARCHAR(50) NULL,
  `new_roll_number` VARCHAR(50) NULL,
  `old_session_id` INT NULL,
  `new_session_id` INT NULL,
  `old_department_id` INT NULL,
  `new_department_id` INT NULL,
  `old_technology_id` INT NULL,
  `new_technology_id` INT NULL,
  `old_shift` VARCHAR(20) NULL,
  `new_shift` VARCHAR(20) NULL,
  `old_admission_type` VARCHAR(50) NULL,
  `new_admission_type` VARCHAR(50) NULL,
  `changed_by_user_id` INT NULL,
  `legacy_source` VARCHAR(100) NULL,
  `legacy_record_no` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_inst_adm` (`institution_id`, `admission_id`),
  INDEX `idx_student` (`student_id`),
  INDEX `idx_action` (`action_type`),
  INDEX `idx_effective_date` (`effective_date`),
  INDEX `idx_sash_inst_action_date_student` (`institution_id`,`action_type`,`effective_date`,`student_id`),
  CONSTRAINT `fk_sash_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sash_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `student_admission_roll_history`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `student_admission_roll_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `admission_id` INT NOT NULL,
  `old_roll_number` VARCHAR(50) NOT NULL,
  `new_roll_number` VARCHAR(50) NOT NULL,
  `change_type` VARCHAR(50) NOT NULL,
  `effective_date` DATE NOT NULL,
  `reason` VARCHAR(255) NULL,
  `remarks` TEXT NULL,
  `legacy_source` VARCHAR(100) NULL,
  `legacy_record_no` INT NULL,
  `changed_by_user_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_inst_new_roll` (`institution_id`, `new_roll_number`),
  INDEX `idx_inst_old_roll` (`institution_id`, `old_roll_number`),
  INDEX `idx_admission` (`admission_id`),
  INDEX `idx_student` (`student_id`),
  CONSTRAINT `fk_sarh_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sarh_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `student_transfer_requests`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `student_transfer_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `admission_id` INT NOT NULL,
  `invoice_id` INT NULL,
  `transfer_type` VARCHAR(30) NOT NULL DEFAULT 'shift',
  `old_shift` VARCHAR(20) NULL,
  `new_shift` VARCHAR(20) NULL,
  `old_department_id` INT NULL,
  `new_department_id` INT NULL,
  `old_technology_id` INT NULL,
  `new_technology_id` INT NULL,
  `fee_package_change_snapshot` LONGTEXT NULL,
  `package_difference_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `old_roll_number` VARCHAR(50) NULL,
  `new_roll_number` VARCHAR(50) NULL,
  `effective_date` DATE NOT NULL,
  `reason` VARCHAR(255) NULL,
  `remarks` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending_payment',
  `requested_by_user_id` INT NULL,
  `completed_by_user_id` INT NULL,
  `completed_at` DATETIME NULL,
  `pending_scope_key` TINYINT GENERATED ALWAYS AS (CASE WHEN `status` = 'pending_payment' THEN 1 ELSE NULL END) STORED,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_str_inst_status` (`institution_id`, `status`),
  KEY `idx_str_inst_student` (`institution_id`, `student_id`),
  KEY `idx_str_inst_admission` (`institution_id`, `admission_id`),
  KEY `idx_str_inst_invoice` (`institution_id`, `invoice_id`),
  UNIQUE KEY `uniq_str_pending_admission` (`institution_id`, `admission_id`, `transfer_type`, `pending_scope_key`),
  CONSTRAINT `fk_str_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_str_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_str_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `student_admission_refunds`
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `student_admission_refunds` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `admission_id` INT NOT NULL,
  `payment_id` INT NULL,
  `invoice_id` INT NULL,
  `student_credit_id` BIGINT UNSIGNED NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `refund_date` DATE NOT NULL,
  `refund_method` VARCHAR(50) NOT NULL DEFAULT 'cheque',
  `reference_no` VARCHAR(100) NULL,
  `reason` TEXT NULL,
  `legacy_source` VARCHAR(50) NULL,
  `legacy_record_no` INT NULL,
  `legacy_field` VARCHAR(50) NULL,
  `legacy_original_amount` DECIMAL(10,2) NULL,
  `legacy_import_key` VARCHAR(120) NOT NULL,
  `approved_by_user_id` INT NULL,
  `created_by_user_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_inst_admission` (`institution_id`, `admission_id`),
  UNIQUE KEY `uq_refund_import_key` (`institution_id`, `legacy_import_key`),
  INDEX `idx_student` (`student_id`),
  INDEX `idx_refund_date` (`refund_date`),
  INDEX `idx_refund_student_credit` (`institution_id`, `student_credit_id`),
  CONSTRAINT `fk_sar_inst_student` FOREIGN KEY (`institution_id`, `student_id`) REFERENCES `students` (`institution_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sar_admission` FOREIGN KEY (`admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sar_student_credit` FOREIGN KEY (`student_credit_id`) REFERENCES `student_fee_credits` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `student_admission_refund_allocations` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `refund_id` INT NOT NULL,
  `payment_id` INT NOT NULL,
  `invoice_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_refund_payment_allocation` (`institution_id`, `refund_id`, `payment_id`),
  KEY `idx_refund_allocation_payment` (`institution_id`, `payment_id`),
  KEY `idx_refund_allocation_invoice` (`institution_id`, `invoice_id`),
  CONSTRAINT `fk_refund_allocation_refund` FOREIGN KEY (`refund_id`) REFERENCES `student_admission_refunds` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_refund_allocation_payment` FOREIGN KEY (`payment_id`) REFERENCES `fee_payments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_refund_allocation_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_admission_credit_transfers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `source_admission_id` INT NOT NULL,
  `target_admission_id` INT NOT NULL,
  `source_invoice_id` INT NOT NULL,
  `target_invoice_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `transfer_date` DATE NOT NULL,
  `reason` VARCHAR(500) NOT NULL,
  `request_key` VARCHAR(96) NOT NULL,
  `created_by_user_id` INT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admission_credit_request` (`institution_id`,`request_key`),
  KEY `idx_admission_credit_student` (`institution_id`,`student_id`,`transfer_date`),
  KEY `idx_admission_credit_source` (`institution_id`,`source_admission_id`),
  KEY `idx_admission_credit_target` (`institution_id`,`target_admission_id`),
  KEY `idx_admission_credit_source_invoice` (`institution_id`,`source_invoice_id`),
  KEY `idx_admission_credit_target_invoice` (`institution_id`,`target_invoice_id`),
  CONSTRAINT `fk_admission_credit_source_admission` FOREIGN KEY (`source_admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_admission_credit_target_admission` FOREIGN KEY (`target_admission_id`) REFERENCES `student_admissions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_admission_credit_source_invoice` FOREIGN KEY (`source_invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_admission_credit_target_invoice` FOREIGN KEY (`target_invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_admission_credit_transfer_allocations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `transfer_id` BIGINT UNSIGNED NOT NULL,
  `target_invoice_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admission_credit_allocation` (`institution_id`,`transfer_id`,`target_invoice_id`),
  KEY `idx_admission_credit_allocation_invoice` (`institution_id`,`target_invoice_id`),
  CONSTRAINT `fk_admission_credit_allocation_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `student_admission_credit_transfers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_admission_credit_allocation_invoice` FOREIGN KEY (`target_invoice_id`) REFERENCES `fee_invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_period_controls` (
  `institution_id` int(11) NOT NULL,
  `closed_through_date` date DEFAULT NULL,
  `close_reason` varchar(500) DEFAULT NULL,
  `closed_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`institution_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fee_orphan_counter_receipts`
--

CREATE TABLE IF NOT EXISTS `fee_orphan_counter_receipts` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `source_file` VARCHAR(60) NOT NULL,
  `dbf_sno` INT DEFAULT NULL,
  `voucher_no` VARCHAR(60) DEFAULT NULL,
  `roll_no` VARCHAR(60) DEFAULT NULL,
  `payer_name` VARCHAR(150) NOT NULL,
  `father_name` VARCHAR(150) DEFAULT NULL,
  `technology` VARCHAR(50) DEFAULT NULL,
  `shift` VARCHAR(20) DEFAULT NULL,
  `class` VARCHAR(50) DEFAULT NULL,
  `term` VARCHAR(50) DEFAULT NULL,
  `fee_category` VARCHAR(150) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_date` DATE DEFAULT NULL,
  `payment_method` VARCHAR(30) NOT NULL DEFAULT 'Cash',
  `daybook_voucher_id` INT UNSIGNED DEFAULT NULL,
  `legacy_import_key` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_orphan_key` (`institution_id`, `legacy_import_key`),
  KEY `idx_orphan_inst_file` (`institution_id`, `source_file`),
  KEY `idx_orphan_roll` (`institution_id`, `roll_no`),
  KEY `idx_orphan_date` (`institution_id`, `payment_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `legacy_exam_roster`
--

CREATE TABLE IF NOT EXISTS `legacy_exam_roster` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `source_file` VARCHAR(60) NOT NULL,
  `student_id` INT DEFAULT NULL,
  `roll_no` VARCHAR(60) NOT NULL,
  `candidate_name` VARCHAR(150) NOT NULL,
  `receipt_no` VARCHAR(60) DEFAULT NULL,
  `sbte_roll_no` VARCHAR(60) DEFAULT NULL,
  `registration_no` VARCHAR(60) DEFAULT NULL,
  `reg_date` DATE DEFAULT NULL,
  `exam_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `exam_date` DATE DEFAULT NULL,
  `result_date` DATE DEFAULT NULL,
  `marks_obtained` DECIMAL(8,2) DEFAULT NULL,
  `status` VARCHAR(30) DEFAULT 'enrolled',
  `legacy_import_key` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_exam_roster_key` (`institution_id`, `legacy_import_key`),
  KEY `idx_exam_student` (`institution_id`, `student_id`),
  KEY `idx_exam_roll` (`institution_id`, `roll_no`),
  KEY `idx_exam_file` (`institution_id`, `source_file`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `legacy_vouchers_v102`
--

CREATE TABLE IF NOT EXISTS `legacy_vouchers_v102` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `source_file` VARCHAR(60) NOT NULL DEFAULT 'VOUCHER102.dbf',
  `sno` INT DEFAULT NULL,
  `vno` VARCHAR(60) DEFAULT NULL,
  `voucher_year` INT DEFAULT NULL,
  `challan_no` VARCHAR(60) DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount1` DECIMAL(12,2) DEFAULT NULL,
  `amount2` DECIMAL(12,2) DEFAULT NULL,
  `amount3` DECIMAL(12,2) DEFAULT NULL,
  `amount4` DECIMAL(12,2) DEFAULT NULL,
  `amount5` DECIMAL(12,2) DEFAULT NULL,
  `amount6` DECIMAL(12,2) DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `description1` VARCHAR(255) DEFAULT NULL,
  `print_status` VARCHAR(50) DEFAULT NULL,
  `legacy_import_key` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_v102_key` (`institution_id`, `legacy_import_key`),
  KEY `idx_v102_inst_vno` (`institution_id`, `vno`),
  KEY `idx_v102_inst_cno` (`institution_id`, `challan_no`),
  KEY `idx_v102_inst_year` (`institution_id`, `voucher_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `legacy_staff_tax_leaves`
--

CREATE TABLE IF NOT EXISTS `legacy_staff_tax_leaves` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `institution_id` INT NOT NULL,
  `source_file` VARCHAR(60) NOT NULL DEFAULT 'tax_leaves.DBF',
  `staff_id` INT UNSIGNED DEFAULT NULL,
  `supcode` VARCHAR(30) DEFAULT NULL,
  `employee_code` VARCHAR(50) DEFAULT NULL,
  `staff_name` VARCHAR(150) NOT NULL,
  `payroll_month` VARCHAR(30) NOT NULL,
  `payroll_year` INT NOT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  `designation` VARCHAR(100) DEFAULT NULL,
  `total_salary` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `net_salary` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `loan_advance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_loan` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `loan_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `casual_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `medical_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `earned_leaves` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `legacy_import_key` VARCHAR(120) NOT NULL,
  `raw_data` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_tax_leaves_key` (`institution_id`, `legacy_import_key`),
  KEY `idx_tax_leaves_staff` (`institution_id`, `staff_id`),
  KEY `idx_tax_leaves_ym` (`institution_id`, `payroll_year`, `payroll_month`),
  KEY `idx_tax_leaves_supcode` (`institution_id`, `supcode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `student_exit_authorizations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `session_id` INT DEFAULT NULL,
  `student_id` INT NOT NULL,
  `authorization_type` ENUM('temporary','emergency','recurring') NOT NULL DEFAULT 'temporary',
  `reason` VARCHAR(255) NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `valid_from` DATETIME NOT NULL,
  `valid_until` DATETIME DEFAULT NULL,
  `allowed_start_time` TIME DEFAULT NULL,
  `allowed_end_time` TIME DEFAULT NULL,
  `allowed_weekdays` VARCHAR(20) DEFAULT NULL,
  `expected_return_at` DATETIME DEFAULT NULL,
  `status` ENUM('active','used','revoked') NOT NULL DEFAULT 'active',
  `created_by` INT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_by` INT DEFAULT NULL,
  `revoked_at` DATETIME DEFAULT NULL,
  `revocation_reason` VARCHAR(255) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exit_auth_student_active` (`institution_id`,`student_id`,`status`,`valid_from`,`valid_until`),
  KEY `idx_exit_auth_session_status` (`institution_id`,`session_id`,`status`,`valid_from`),
  CONSTRAINT `fk_exit_auth_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exit_auth_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `student_exit_authorization_uses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `authorization_id` BIGINT UNSIGNED NOT NULL,
  `student_id` INT NOT NULL,
  `attendance_id` INT DEFAULT NULL,
  `used_date` DATE NOT NULL,
  `checkout_time` TIME NOT NULL,
  `verified_by` INT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_exit_auth_use_moment` (`authorization_id`,`used_date`,`checkout_time`),
  KEY `idx_exit_use_student_date` (`institution_id`,`student_id`,`used_date`),
  CONSTRAINT `fk_exit_use_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exit_use_authorization` FOREIGN KEY (`authorization_id`) REFERENCES `student_exit_authorizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exit_use_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `fee_bank_scroll_batches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `uploaded_by` INT NOT NULL,
  `approved_by` INT DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `source_sha256` CHAR(64) DEFAULT NULL,
  `bank_name` VARCHAR(100) DEFAULT NULL,
  `statement_date` DATE DEFAULT NULL,
  `batch_kind` ENUM('statement','manual_daily') NOT NULL DEFAULT 'statement',
  `open_group_key` CHAR(64) DEFAULT NULL,
  `status` ENUM('uploaded','reviewed','posted','failed') NOT NULL DEFAULT 'uploaded',
  `total_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `matched_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `exception_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `posted_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `resolved_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `closed_at` DATETIME DEFAULT NULL,
  `closed_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bank_scroll_source` (`institution_id`,`source_sha256`),
  UNIQUE KEY `uq_bank_manual_open_group` (`institution_id`,`open_group_key`),
  KEY `idx_inst_scroll_batch` (`institution_id`,`created_at`),
  KEY `idx_batch_status` (`institution_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fee_bank_scroll_rows` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL,
  `row_number` INT UNSIGNED NOT NULL,
  `reference_no` VARCHAR(100) NOT NULL,
  `reference_key` VARCHAR(100) DEFAULT NULL,
  `bank_transaction_id` VARCHAR(150) DEFAULT NULL,
  `bank_transaction_key` CHAR(64) DEFAULT NULL,
  `paid_amount` DECIMAL(12,2) NOT NULL,
  `paid_date` DATE DEFAULT NULL,
  `raw_payload` TEXT DEFAULT NULL,
  `matched_invoice_id` INT DEFAULT NULL,
  `matched_admission_form_voucher_id` INT UNSIGNED DEFAULT NULL,
  `match_status` ENUM('matched','partial','duplicate','unmatched','invalid','posted','resolved') NOT NULL DEFAULT 'unmatched',
  `exception_reason` VARCHAR(255) DEFAULT NULL,
  `posted_payment_id` INT DEFAULT NULL,
  `reversed_by` INT DEFAULT NULL,
  `reversed_at` DATETIME DEFAULT NULL,
  `reversal_reason` VARCHAR(500) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bank_scroll_row` (`institution_id`,`batch_id`,`row_number`),
  UNIQUE KEY `uq_bank_scroll_payment` (`institution_id`,`posted_payment_id`),
  UNIQUE KEY `uq_bank_transaction_key` (`institution_id`,`bank_transaction_key`),
  KEY `idx_inst_batch` (`institution_id`,`batch_id`),
  KEY `idx_batch_match_status` (`batch_id`,`match_status`),
  KEY `idx_inst_matched_inv` (`institution_id`,`matched_invoice_id`),
  KEY `idx_bank_row_form_voucher` (`institution_id`,`matched_admission_form_voucher_id`),
  KEY `idx_inst_reference_key` (`institution_id`,`reference_key`,`paid_amount`,`paid_date`),
  KEY `idx_inst_dup_lookup` (`institution_id`,`reference_no`,`paid_amount`,`paid_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fee_payment_suspense` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL,
  `bank_scroll_row_id` INT UNSIGNED NOT NULL,
  `external_reference` VARCHAR(150) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `original_paid_date` DATE NOT NULL,
  `status` ENUM('pending','applied','refunded','credited','rejected') NOT NULL DEFAULT 'pending',
  `resolution_type` ENUM('invoice','existing_payment','student_credit','split','refund','rejected') DEFAULT NULL,
  `target_invoice_id` INT DEFAULT NULL,
  `target_student_id` INT DEFAULT NULL,
  `student_credit_id` BIGINT UNSIGNED DEFAULT NULL,
  `posted_payment_id` INT DEFAULT NULL,
  `ledger_posting_date` DATE DEFAULT NULL,
  `resolution_date` DATE DEFAULT NULL,
  `resolution_method` VARCHAR(40) DEFAULT NULL,
  `resolution_reference` VARCHAR(150) DEFAULT NULL,
  `resolution_reason` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `resolved_by` INT DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fee_suspense_row` (`institution_id`,`bank_scroll_row_id`),
  KEY `idx_fee_suspense_queue` (`institution_id`,`status`,`created_at`),
  KEY `idx_fee_suspense_payment` (`institution_id`,`posted_payment_id`),
  KEY `idx_fee_suspense_student_credit` (`institution_id`,`student_credit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fee_bank_scroll_allocations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `institution_id` INT NOT NULL, `bank_scroll_row_id` INT UNSIGNED NOT NULL,
  `allocation_type` ENUM('payment','student_credit','refund','rejected') NOT NULL, `amount` DECIMAL(12,2) NOT NULL,
  `payment_id` INT DEFAULT NULL, `student_credit_id` BIGINT UNSIGNED DEFAULT NULL, `notes` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_bank_row_payment_allocation` (`institution_id`,`bank_scroll_row_id`,`payment_id`),
  UNIQUE KEY `uq_bank_row_credit_allocation` (`institution_id`,`bank_scroll_row_id`,`student_credit_id`),
  KEY `idx_bank_row_allocations` (`institution_id`,`bank_scroll_row_id`,`allocation_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fee_bank_deposit_claims` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL, `session_id` INT DEFAULT NULL, `invoice_id` INT NOT NULL, `student_id` INT NOT NULL,
  `claimed_amount` DECIMAL(12,2) NOT NULL, `verified_amount` DECIMAL(12,2) DEFAULT NULL, `difference_amount` DECIMAL(12,2) DEFAULT NULL,
  `payment_method` VARCHAR(50) NOT NULL, `deposit_reference` VARCHAR(100) NOT NULL, `reference_key` VARCHAR(100) NOT NULL,
  `claim_date` DATE NOT NULL, `status` ENUM('pending','verified','short','excess','rejected') NOT NULL DEFAULT 'pending',
  `bank_scroll_row_id` INT UNSIGNED DEFAULT NULL, `posted_payment_id` INT DEFAULT NULL, `request_key` VARCHAR(96) DEFAULT NULL,
  `notes` VARCHAR(500) DEFAULT NULL, `resolution_reason` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL, `resolved_by` INT DEFAULT NULL, `resolved_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_bank_claim_request` (`institution_id`,`request_key`),
  UNIQUE KEY `uq_bank_claim_row` (`institution_id`,`bank_scroll_row_id`), KEY `idx_bank_claim_queue` (`institution_id`,`status`,`claim_date`),
  KEY `idx_bank_claim_invoice` (`institution_id`,`invoice_id`,`status`), KEY `idx_bank_claim_reference` (`institution_id`,`reference_key`,`claim_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admission_form_bank_claims` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `institution_id` INT NOT NULL, `session_id` INT DEFAULT NULL, `voucher_id` INT UNSIGNED NOT NULL,
  `claimed_amount` DECIMAL(12,2) NOT NULL, `payment_method` VARCHAR(50) NOT NULL,
  `deposit_reference` VARCHAR(100) NOT NULL, `reference_key` VARCHAR(100) NOT NULL, `claim_date` DATE NOT NULL,
  `status` ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending', `bank_scroll_row_id` INT UNSIGNED DEFAULT NULL,
  `request_key` VARCHAR(96) DEFAULT NULL, `notes` VARCHAR(500) DEFAULT NULL, `resolution_reason` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL, `resolved_by` INT DEFAULT NULL, `resolved_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_form_bank_claim_request` (`institution_id`,`request_key`),
  UNIQUE KEY `uq_form_bank_claim_row` (`institution_id`,`bank_scroll_row_id`), KEY `idx_form_bank_claim_queue` (`institution_id`,`status`,`claim_date`),
  KEY `idx_form_bank_claim_voucher` (`institution_id`,`voucher_id`,`status`), KEY `idx_form_bank_claim_reference` (`institution_id`,`reference_key`,`claim_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `fee_invoices` ADD UNIQUE KEY `uq_fee_invoice_inst_id` (`institution_id`,`id`);
ALTER TABLE `fee_payments` ADD UNIQUE KEY `uq_fee_payment_inst_id` (`institution_id`,`id`);
ALTER TABLE `fee_bank_scroll_rows` ADD UNIQUE KEY `uq_bank_scroll_row_inst_id` (`institution_id`,`id`);
ALTER TABLE `fee_bank_deposit_claims`
  ADD CONSTRAINT `fk_bank_claim_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bank_claim_invoice` FOREIGN KEY (`institution_id`,`invoice_id`) REFERENCES `fee_invoices` (`institution_id`,`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bank_claim_student` FOREIGN KEY (`institution_id`,`student_id`) REFERENCES `students` (`institution_id`,`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bank_claim_row` FOREIGN KEY (`bank_scroll_row_id`) REFERENCES `fee_bank_scroll_rows` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_bank_claim_payment` FOREIGN KEY (`institution_id`,`posted_payment_id`) REFERENCES `fee_payments` (`institution_id`,`id`) ON DELETE RESTRICT;
ALTER TABLE `admission_form_bank_claims`
  ADD CONSTRAINT `fk_form_bank_claim_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_form_bank_claim_voucher` FOREIGN KEY (`institution_id`,`voucher_id`) REFERENCES `admission_form_vouchers` (`institution_id`,`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_form_bank_claim_row` FOREIGN KEY (`bank_scroll_row_id`) REFERENCES `fee_bank_scroll_rows` (`id`) ON DELETE RESTRICT;
ALTER TABLE `active_login_sessions`
  ADD CONSTRAINT `fk_active_login_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_active_login_owner` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_active_login_effective_user` FOREIGN KEY (`effective_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_active_login_revoker` FOREIGN KEY (`revoked_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `security_alerts`
  ADD CONSTRAINT `fk_security_alert_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_security_alert_subject` FOREIGN KEY (`subject_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_security_alert_ack_user` FOREIGN KEY (`acknowledged_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_security_alert_resolve_user` FOREIGN KEY (`resolved_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `security_alert_deliveries`
  ADD CONSTRAINT `fk_security_alert_delivery_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_security_alert_delivery_alert` FOREIGN KEY (`security_alert_id`) REFERENCES `security_alerts` (`id`) ON DELETE CASCADE;

CREATE TABLE IF NOT EXISTS academic_policies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    code VARCHAR(40) NOT NULL,
    family VARCHAR(32) NOT NULL DEFAULT 'examination',
    PRIMARY KEY (id),
    UNIQUE KEY uq_policy_tenant (institution_id,id),
    UNIQUE KEY uq_policy_code (institution_id,family,code),
    CONSTRAINT fk_academic_policy_owner FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_policy_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    policy_id INT UNSIGNED NOT NULL,
    version_no INT UNSIGNED NOT NULL,
    author_id INT NOT NULL,
    evaluator VARCHAR(40) NOT NULL,
    definition_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    state ENUM('draft','submitted','approved','rejected','superseded') NOT NULL DEFAULT 'draft',
    simulation_json LONGTEXT NULL,
    review_digest CHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_policy_version_tenant (institution_id,id),
    UNIQUE KEY uq_policy_version_number (institution_id,policy_id,version_no),
    KEY idx_policy_review_queue (institution_id,state,id),
    CONSTRAINT fk_policy_version_owner FOREIGN KEY (institution_id,policy_id) REFERENCES academic_policies(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_policy_reviews (
    institution_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    reviewer_id INT NOT NULL,
    decision ENUM('approved','rejected') NOT NULL,
    reason VARCHAR(500) NOT NULL,
    review_digest CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (institution_id,version_id),
    CONSTRAINT fk_policy_review_owner FOREIGN KEY (institution_id,version_id) REFERENCES academic_policy_versions(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_policy_assignments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    technology_id INT NOT NULL DEFAULT 0,
    session_id INT NOT NULL DEFAULT 0,
    subject_id INT NOT NULL DEFAULT 0,
    starts_on DATE NOT NULL,
    ends_before DATE NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    withdrawn_at DATETIME NULL,
    withdrawn_by INT NULL,
    PRIMARY KEY (id),
    KEY idx_apa_scope (institution_id,withdrawn_at,technology_id,session_id,subject_id,starts_on),
    KEY idx_apa_version (institution_id,version_id),
    CONSTRAINT fk_apa_version FOREIGN KEY (institution_id,version_id)
        REFERENCES academic_policy_versions(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_policy_pilots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    technology_id INT NOT NULL,
    session_id INT NOT NULL,
    subject_id INT NOT NULL,
    starts_on DATE NOT NULL,
    ends_before DATE NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    state ENUM('pending','approved','rejected','stopped') NOT NULL DEFAULT 'pending',
    requested_by INT NOT NULL,
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    reason VARCHAR(500) NULL,
    stopped_by INT NULL,
    stopped_at DATETIME NULL,
    stop_reason VARCHAR(500) NULL,
    KEY idx_pilot_scope (institution_id,session_id,technology_id,subject_id,state),
    CONSTRAINT fk_pilot_version FOREIGN KEY (institution_id,version_id)
        REFERENCES academic_policy_versions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_cycles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    session_id INT NOT NULL,
    code VARCHAR(40) NOT NULL,
    exam_type VARCHAR(24) NOT NULL,
    term VARCHAR(60) NOT NULL,
    timezone VARCHAR(64) NOT NULL,
    registration_from DATE NOT NULL,
    registration_until DATE NOT NULL,
    evidence_cutoff DATE NOT NULL,
    reference_day DATE NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cycle_code (institution_id,session_id,code),
    UNIQUE KEY uq_cycle_id (institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_papers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    subject_id INT NOT NULL,
    technology_id INT NOT NULL,
    sitting VARCHAR(40) NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    state ENUM('pending','frozen','rejected') NOT NULL DEFAULT 'pending',
    binding_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewer_id INT NULL,
    reviewed_at DATETIME NULL,
    reason VARCHAR(500) NULL,
    current_sitting VARCHAR(40) GENERATED ALWAYS AS (IF(state='rejected',NULL,sitting)) STORED,
    UNIQUE KEY uq_paper_scope (institution_id,cycle_id,subject_id,technology_id,current_sitting),
    UNIQUE KEY uq_paper_id (institution_id,cycle_id,id),
    CONSTRAINT fk_paper_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id),
    CONSTRAINT fk_paper_version FOREIGN KEY (institution_id,version_id) REFERENCES academic_policy_versions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_schedule_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    starts_utc DATETIME NOT NULL,
    ends_utc DATETIME NOT NULL,
    room VARCHAR(50) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    invigilator_id INT NOT NULL,
    created_by INT NOT NULL,
    created_utc DATETIME NOT NULL,
    revoked_by INT NULL,
    revoked_utc DATETIME NULL,
    active_paper INT UNSIGNED GENERATED ALWAYS AS (IF(revoked_utc IS NULL,paper_id,NULL)) STORED,
    UNIQUE KEY uq_schedule_paper (institution_id,active_paper),
    KEY ix_exam_overlap (institution_id,revoked_utc,starts_utc,ends_utc),
    CONSTRAINT fk_schedule_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id),
    CONSTRAINT chk_exam_time CHECK (ends_utc>starts_utc AND capacity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_slot_rooms (
    institution_id INT NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    position_no INT UNSIGNED NOT NULL,
    room VARCHAR(50) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    PRIMARY KEY (institution_id,slot_id,position_no),
    UNIQUE KEY uq_exam_slot_room (institution_id,slot_id,room),
    KEY ix_exam_room_booking (institution_id,room,slot_id),
    CONSTRAINT fk_room_slot FOREIGN KEY (slot_id) REFERENCES exam_schedule_slots(id) ON DELETE CASCADE,
    CHECK (capacity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_slot_duties (
    institution_id INT NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    position_no INT UNSIGNED NOT NULL,
    staff_id INT NOT NULL,
    PRIMARY KEY (institution_id,slot_id,staff_id),
    KEY ix_exam_duty_booking (institution_id,staff_id,slot_id),
    CONSTRAINT fk_duty_room FOREIGN KEY (institution_id,slot_id,position_no)
        REFERENCES exam_slot_rooms(institution_id,slot_id,position_no) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_slot_seats (
    institution_id INT NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    position_no INT UNSIGNED NOT NULL,
    seat_no INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (institution_id,slot_id,candidate_id),
    UNIQUE KEY uq_exam_room_seat (institution_id,slot_id,position_no,seat_no),
    CONSTRAINT fk_seat_room FOREIGN KEY (institution_id,slot_id,position_no)
        REFERENCES exam_slot_rooms(institution_id,slot_id,position_no) ON DELETE CASCADE,
    CHECK (seat_no>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_candidates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    admission_id INT NOT NULL,
    UNIQUE KEY uq_candidate_student (institution_id,cycle_id,student_id),
    UNIQUE KEY uq_candidate_admission (institution_id,cycle_id,admission_id),
    UNIQUE KEY uq_candidate_id (institution_id,cycle_id,id),
    CONSTRAINT fk_candidate_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_paper_roster (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    enrollment_json LONGTEXT NOT NULL,
    PRIMARY KEY (institution_id,paper_id,revision,candidate_id),
    CONSTRAINT fk_roster_candidate FOREIGN KEY (institution_id,cycle_id,candidate_id) REFERENCES exam_candidates(institution_id,cycle_id,id),
    CONSTRAINT fk_roster_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    candidate_id INT UNSIGNED NOT NULL,
    stage VARCHAR(32) NOT NULL,
    revision INT UNSIGNED NOT NULL,
    status VARCHAR(32) NOT NULL,
    actor_id INT NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_decision (institution_id,paper_id,roster_revision,candidate_id,stage,revision),
    UNIQUE KEY uq_decision_id (institution_id,id),
    CONSTRAINT fk_decision_roster FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    attempt_no INT UNSIGNED NOT NULL DEFAULT 1,
    current_revision INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_exam_attempt (institution_id,paper_id,roster_revision,candidate_id,attempt_no),
    UNIQUE KEY uq_attempt_id (institution_id,id),
    CONSTRAINT fk_attempt_roster FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_result_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    attempt_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    entry_decision_id BIGINT UNSIGNED NOT NULL,
    previous_digest CHAR(64) NOT NULL,
    state ENUM('draft','submitted','verified','returned') NOT NULL,
    actor_id INT NOT NULL,
    marker_id INT NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    result_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    UNIQUE KEY uq_attempt_revision (institution_id,attempt_id,revision),
    UNIQUE KEY uq_exam_revision_id (institution_id,id),
    CONSTRAINT fk_revision_attempt FOREIGN KEY (institution_id,attempt_id) REFERENCES exam_attempts(institution_id,id),
    CONSTRAINT fk_revision_decision FOREIGN KEY (institution_id,entry_decision_id) REFERENCES academic_decisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_permit_controls (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    state ENUM('pending','active','stopped') NOT NULL,
    actor_id INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    paper_digest CHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permit_control (institution_id,paper_id,revision),
    CONSTRAINT fk_permit_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_permits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    control_revision INT UNSIGNED NOT NULL,
    entry_decision_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    serial VARCHAR(64) NOT NULL,
    action ENUM('issue','reprint','revoke','replace') NOT NULL,
    actor_id INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    request_key CHAR(36) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permit_change (institution_id,paper_id,candidate_id,revision),
    UNIQUE KEY uq_permit_retry (institution_id,request_key,candidate_id),
    CONSTRAINT fk_permit_control FOREIGN KEY (institution_id,paper_id,control_revision)
        REFERENCES exam_permit_controls(institution_id,paper_id,revision),
    CONSTRAINT fk_permit_member FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id),
    CONSTRAINT fk_permit_entry FOREIGN KEY (institution_id,entry_decision_id) REFERENCES academic_decisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_entry_exceptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    roster_revision INT UNSIGNED NOT NULL DEFAULT 1,
    rule_key VARCHAR(32) NOT NULL,
    evidence_digest CHAR(64) NOT NULL,
    source_decision_id BIGINT UNSIGNED NOT NULL,
    expires_on DATE NOT NULL,
    requested_by INT NOT NULL,
    justification VARCHAR(500) NOT NULL,
    evidence_reference VARCHAR(120) NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    state ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT DEFAULT NULL,
    review_reason VARCHAR(500) DEFAULT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    revoked_by INT DEFAULT NULL,
    revoked_at TIMESTAMP NULL DEFAULT NULL,
    revoke_reason VARCHAR(500) DEFAULT NULL,
    KEY idx_exception_scope (institution_id,paper_id,candidate_id,rule_key,id),
    CONSTRAINT fk_exception_member FOREIGN KEY (institution_id,paper_id,roster_revision,candidate_id)
        REFERENCES exam_paper_roster(institution_id,paper_id,revision,candidate_id),
    CONSTRAINT fk_exception_source FOREIGN KEY (institution_id,source_decision_id) REFERENCES academic_decisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_cycle_authority (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    mode ENUM('pending','managed','paused','cancelled') NOT NULL,
    effective_at DATETIME NOT NULL,
    scope_digest CHAR(64) NOT NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    approved_by INT NULL,
    review_reason VARCHAR(500) NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (institution_id,cycle_id,revision),
    CONSTRAINT fk_authority_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_publications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    previous_id BIGINT UNSIGNED NULL,
    state ENUM('pending','published','rejected') NOT NULL DEFAULT 'pending',
    manifest_digest CHAR(64) NOT NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    decided_by INT NULL,
    decision_reason VARCHAR(500) NULL,
    decided_at DATETIME NULL,
    UNIQUE KEY uq_publication_scope (institution_id,cycle_id,id),
    UNIQUE KEY uq_publication_revision (institution_id,cycle_id,revision),
    CONSTRAINT fk_publication_cycle FOREIGN KEY (institution_id,cycle_id) REFERENCES exam_cycles(institution_id,id),
    CONSTRAINT fk_publication_prev FOREIGN KEY (institution_id,cycle_id,previous_id) REFERENCES exam_publications(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_publication_items (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    result_revision_id BIGINT UNSIGNED NOT NULL,
    held TINYINT(1) NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    PRIMARY KEY (institution_id,publication_id,paper_id,candidate_id),
    CONSTRAINT fk_manifest_publication FOREIGN KEY (institution_id,cycle_id,publication_id) REFERENCES exam_publications(institution_id,cycle_id,id),
    CONSTRAINT fk_manifest_candidate FOREIGN KEY (institution_id,cycle_id,candidate_id) REFERENCES exam_candidates(institution_id,cycle_id,id),
    CONSTRAINT fk_manifest_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id),
    CONSTRAINT fk_manifest_result FOREIGN KEY (institution_id,result_revision_id) REFERENCES exam_result_revisions(institution_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_current_publications (
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (institution_id,cycle_id),
    CONSTRAINT fk_current_publication FOREIGN KEY (institution_id,cycle_id,publication_id) REFERENCES exam_publications(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_enrollment_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    review_id BIGINT UNSIGNED NOT NULL,
    target_id INT NOT NULL,
    state ENUM('open','pending','approved','rejected') NOT NULL DEFAULT 'open',
    version INT UNSIGNED NOT NULL DEFAULT 0,
    decision ENUM('retain','reverse') NULL,
    evidence CHAR(64) NULL,
    requested_by INT NULL,
    decided_by INT NULL,
    history_json LONGTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_enrollment_review (institution_id,review_id),
    KEY ix_enrollment_state (institution_id,state,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_release_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    candidate_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    resolution VARCHAR(500) NULL,
    UNIQUE KEY uq_release_review (institution_id,cycle_id,publication_id,candidate_id),
    CONSTRAINT fk_release_review_candidate FOREIGN KEY (institution_id,cycle_id,candidate_id) REFERENCES exam_candidates(institution_id,cycle_id,id),
    CONSTRAINT fk_release_review_publication FOREIGN KEY (institution_id,cycle_id,publication_id) REFERENCES exam_publications(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_policy_conversions (
    institution_id INT NOT NULL,
    source_id INT UNSIGNED NOT NULL,
    source_digest CHAR(64) NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    mapping_json LONGTEXT NOT NULL,
    mapping_digest CHAR(64) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (institution_id,source_id,source_digest),
    UNIQUE KEY uq_exam_conversion_version (institution_id,version_id),
    CONSTRAINT fk_exam_conversion_version FOREIGN KEY (institution_id,version_id) REFERENCES academic_policy_versions(institution_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_roster_additions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    admission_id INT NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    digest CHAR(64) NOT NULL,
    requested_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    state ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    decided_by INT NULL,
    decision_reason VARCHAR(500) NULL,
    decided_at DATETIME NULL,
    open_admission INT GENERATED ALWAYS AS (IF(state='rejected',NULL,admission_id)) STORED,
    UNIQUE KEY uq_exam_roster_addition (institution_id,paper_id,open_admission),
    KEY idx_exam_addition_cycle (institution_id,cycle_id,state),
    CONSTRAINT fk_exam_addition_paper FOREIGN KEY (institution_id,cycle_id,paper_id) REFERENCES exam_papers(institution_id,cycle_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_mark_windows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    paper_id INT UNSIGNED NOT NULL,
    marker_id INT NOT NULL,
    opened_by INT NOT NULL,
    starts_utc DATETIME NOT NULL,
    ends_utc DATETIME NOT NULL,
    revoked_by INT NULL,
    revoked_utc DATETIME NULL,
    active_paper INT UNSIGNED GENERATED ALWAYS AS (IF(revoked_utc IS NULL,paper_id,NULL)) STORED,
    UNIQUE KEY uq_exam_active_window (institution_id,active_paper),
    KEY ix_exam_marker (institution_id,marker_id,revoked_utc,ends_utc),
    CHECK (starts_utc < ends_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS exam_impact_jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    actor_id INT NOT NULL,
    version_id INT UNSIGNED NOT NULL,
    scope_json TEXT NOT NULL,
    state ENUM('queued','running','checking','complete','stale','cancelled') NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    processed INT UNSIGNED NOT NULL DEFAULT 0,
    checkpoint_json MEDIUMTEXT NULL,
    summary_json TEXT NULL,
    created_utc DATETIME NOT NULL,
    updated_utc DATETIME NOT NULL,
    active_actor INT GENERATED ALWAYS AS (IF(state IN ('queued','running','checking'),actor_id,NULL)) STORED,
    UNIQUE KEY uq_exam_impact_active (institution_id,active_actor),
    KEY ix_exam_impact_owner (institution_id,actor_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_workspace_preferences (
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    preference_key VARCHAR(48) NOT NULL,
    value_json MEDIUMTEXT NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (institution_id,user_id,preference_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_transfer_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    direction ENUM('import','export') NOT NULL,
    label VARCHAR(100) NOT NULL,
    state ENUM('running','completed','failed','generated','requested','partial') NOT NULL,
    created_utc DATETIME NOT NULL,
    updated_utc DATETIME NOT NULL,
    INDEX ix_staff_tasks (institution_id,user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_report_schedules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    session_id INT NOT NULL,
    report_type VARCHAR(32) NOT NULL,
    frequency VARCHAR(10) NOT NULL,
    day_number TINYINT UNSIGNED NOT NULL,
    local_time CHAR(5) NOT NULL,
    timezone VARCHAR(64) NOT NULL,
    notify_email TINYINT NOT NULL DEFAULT 0,
    enabled TINYINT NOT NULL DEFAULT 1,
    next_utc DATETIME NOT NULL,
    definition_json TEXT NULL,
    group_id BIGINT UNSIGNED NULL,
    INDEX ix_report_due (institution_id,enabled,next_utc),
    INDEX ix_report_owner (institution_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_report_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    schedule_id BIGINT UNSIGNED NOT NULL,
    report_type VARCHAR(32) NOT NULL,
    created_utc DATETIME NOT NULL,
    state VARCHAR(16) NOT NULL,
    details VARCHAR(180) NOT NULL,
    snapshot MEDIUMTEXT,
    mail_state VARCHAR(48) DEFAULT NULL,
    mail_id VARCHAR(80) DEFAULT NULL,
    report_title VARCHAR(80) NULL,
    INDEX ix_report_history (institution_id,user_id,id),
    INDEX ix_report_cleanup (institution_id,created_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_report_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id INT NOT NULL,
    user_id INT NOT NULL,
    name VARCHAR(60) NOT NULL,
    members_json TEXT NOT NULL,
    UNIQUE KEY uq_report_group (institution_id,user_id,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_report_shares (
    institution_id INT NOT NULL,
    group_id BIGINT UNSIGNED NOT NULL,
    run_id BIGINT UNSIGNED NOT NULL,
    recipient_id INT NOT NULL,
    PRIMARY KEY (institution_id,recipient_id,run_id),
    INDEX ix_report_share_group (institution_id,group_id,recipient_id),
    FOREIGN KEY (run_id) REFERENCES staff_report_runs(id) ON DELETE CASCADE,
    FOREIGN KEY (group_id) REFERENCES staff_report_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
