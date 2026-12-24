-- Load only into the disposable MariaDB fixture after install/schema.sql.
USE DEV_TEST_reports;
START TRANSACTION;
SET @today=DATE(UTC_TIMESTAMP()+INTERVAL 5 HOUR);
INSERT INTO institutions (id,institution_name,email,approval_status) VALUES
(1,'DEV_TEST_College','college@example.test','approved'),(2,'DEV_TEST_Other','other@example.test','approved');
INSERT INTO users (id,name,email,institution_id,password,is_verified,role,permissions) VALUES
(1,'DEV_TEST_Admin','admin@example.test',1,'!',1,'super_admin','all'),
(2,'DEV_TEST_Restricted','staff@example.test',1,'!',1,'staff','attendance_scan_records'),
(3,'DEV_TEST_Other','other@example.test',2,'!',1,'super_admin','all');
INSERT INTO academic_sessions (id,institution_id,name,is_active,session_name) VALUES
(1,1,'DEV_TEST_2026',1,'DEV_TEST_2026'),(2,2,'DEV_TEST_OTHER',1,'DEV_TEST_OTHER');
INSERT INTO students (id,institution_id,session_id,roll_no,name) VALUES
(1,1,1,'DEV_TEST_1','DEV_TEST_Student'),(2,2,2,'DEV_TEST_2','DEV_TEST_Other');
INSERT INTO admission_form_vouchers (id,institution_id,session_id,token,candidate_name,issue_date,due_date)
VALUES (1,1,1,'DEV_TEST_1','DEV_TEST_Applicant',@today,@today);
INSERT INTO fee_invoices (id,institution_id,session_id,student_id,title,due_date,total_amount,paid_amount,status)
VALUES (1,1,1,1,'DEV_TEST_Tuition',@today-INTERVAL 3 DAY,1000,250,'partial');
INSERT INTO fee_payments (id,institution_id,session_id,invoice_id,amount,payment_date,status)
VALUES (1,1,1,1,250,@today,'captured'),(2,1,1,1,500,@today,'voided');
INSERT INTO global_attendance (id,institution_id,session_id,student_id,att_date,status)
VALUES (1,1,1,1,@today,'present'),(2,2,2,2,@today,'late');
INSERT INTO library_books (id,institution_id,title) VALUES (1,1,'DEV_TEST_Book'),(2,2,'DEV_TEST_Other_Book');
INSERT INTO library_transactions (institution_id,book_id,borrower_type,student_id,staff_id,issue_date,due_date,status,return_date) VALUES
(1,1,'student',1,NULL,@today-INTERVAL 7 DAY,@today-INTERVAL 1 DAY,'issued',NULL),
(1,1,'student',1,NULL,@today-INTERVAL 7 DAY,@today,'returned',@today),
(2,2,'student',2,NULL,@today-INTERVAL 7 DAY,@today,'issued',NULL),
(1,1,'staff',NULL,2,@today-INTERVAL 7 DAY,@today,'issued',NULL),
(1,1,'staff',NULL,1,@today-INTERVAL 7 DAY,@today,'issued',NULL);
COMMIT;
