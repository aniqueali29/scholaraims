-- Migration: 2026_08_14_add_composite_performance_indexes.sql
-- Description: Adds composite performance indexes on students, fee_invoices, reg_submissions, and quizzes for fast multi-tenant filtering.

ALTER TABLE `students` ADD INDEX `idx_inst_class_status` (`institution_id`, `class_name`, `status`);
ALTER TABLE `fee_invoices` ADD INDEX `idx_inst_student_status` (`institution_id`, `student_id`, `status`);
ALTER TABLE `reg_submissions` ADD INDEX `idx_sub_session_status` (`session_id`, `status`);
ALTER TABLE `quizzes` ADD INDEX `idx_quiz_inst_class` (`institution_id`, `class_name`, `session_id`);
