# 🎓 ScholarAIMS - School & Student Management System

[![PHP Version](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![Database](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://mysql.com)
[![License](https://img.shields.io/badge/License-MIT-green.svg?style=for-the-badge)](LICENSE)

**ScholarAIMS** is an all-in-one, multi-tenant Academic Information & School Management System engineered to streamline educational institution administration. It provides intuitive management for students, staff, academics, attendance, fees, library, and communications.

---

## ✨ Key Features

### 👨‍🎓 Student Management & Portal
- **Online Student Registration Portal**: Public admissions & registration interface with automated status checking.
- **Student Profiles & Records**: Centralized database for personal details, department, class, and academic history.
- **Admit Cards & ID Cards Builder**: Custom admit card and student ID card design and batch printing.
- **QR Code Attendance**: Mark attendance manually or via automated QR code scanning.

### 📚 Academics & E-Learning
- **Quizzes & Examinations**: Online quiz creation, student submission review, and score analytics.
- **Homework & Assignments**: Assign, track, and grade homework online.
- **Online Classes & Schedules**: Manage timetable schedules and live virtual class links.

### 💳 Fee Management & Financials
- **Fee Structures**: Flexible fee setup per class, department, or session.
- **Challan Generator & Bulk Printing**: Generate and print individual or batch fee challans.
- **Financial Reporting**: Collection reports, outstanding fee tracking, and export utilities.

### 📖 Library Management System
- **Book Cataloging**: Manage book inventory, categories, and availability.
- **Circulation Management**: Track book issues, returns, due dates, and fines.
- **Automated Reminders**: Automated email & SMS reminders for overdue books.
- **Analytics**: Comprehensive borrowing trends and reporting.

### 💼 Staff & Payroll Management
- **Staff Profiles & Roles**: Manage teachers, administrative staff, and custom permissions.
- **Role-Based Access Control (RBAC)**: Fine-grained permissions per module.
- **Payroll & Salary Slips**: Generate salary slips, manage payouts, and export payroll reports.

### 💬 Communication & Notifications
- **SMS Gateway Integration**: Send custom broadcast SMS, automated attendance alerts, and transaction receipts.
- **SMTP Email Client**: Integrated email engine for password resets, admit cards, and notices.

---

## 🛠️ Tech Stack

- **Backend**: PHP 8.x
- **Database**: MySQL / MariaDB
- **Frontend**: HTML5, CSS3, SCSS, JavaScript (jQuery, Bootstrap, Flexy UI)
- **Security**: Password hashing (BCrypt), OTP verification, CAPTCHA generation, CSRF protection, and activity logging.
- **Server Environment**: Apache / Nginx (XAMPP / WAMP / Lamp compatible)

---

## 🚀 Quick Installation Guide

### Prerequisites
- PHP `>= 8.1` with `mysqli`, `pdo`, and `openssl` extensions enabled
- MySQL / MariaDB Database Server
- Apache web server (with `mod_rewrite` enabled)

### Step 1: Clone Repository
```bash
git clone https://github.com/aniqueali29/scholaraims.git
cd scholaraims
```

### Step 2: Configure Environment
Copy `.env.example` (or create a `.env` file) in the root directory:
```env
DB_HOST=localhost
DB_NAME=scholaraims_db
DB_USER=root
DB_PASS=
```

### Step 3: Run Built-in Installer
Open your web browser and navigate to:
```
http://localhost/scholaraims/
```
The automated setup wizard (`install/index.php`) will guide you through database creation, table imports, and administrator account creation.

---

## 📂 Project Structure

```
scholaraims/
├── auth/                 # Authentication, OTP, & Password Reset logic
├── config/               # Application configuration settings
├── connection/           # Database configuration and connection scripts
├── cron/                 # Automated background tasks (e.g. library reminders)
├── includes/             # Shared helpers, SMTP client, app context
├── install/              # Database schema files and setup wizard
├── plugin/               # System plugins and extensions
├── registration-portal/  # Public student admission & verification portal
├── student_management/   # Main Administrative Portal & Dashboards
└── uploads/              # Storage directory for student photos & documents
```

---

## 🔒 Security & Best Practices

- `.env` and sensitive credentials are automatically ignored by Git (`.gitignore`).
- SQL queries utilize prepared statements to guard against SQL injection.
- Role-based authorization checks are enforced on all administrative endpoints.

---

## 📜 License

Distributed under the MIT License. See `LICENSE` for more information.
