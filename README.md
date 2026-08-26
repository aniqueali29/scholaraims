# 🎓 ScholarAIMS - Complete School & Student Management System

[![PHP Version](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![Database](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://mysql.com)
[![License](https://img.shields.io/badge/License-Commercial-blue.svg?style=for-the-badge)](#-license)

**ScholarAIMS** is an enterprise-grade, multi-tenant Academic Information & School Management System built with PHP & MySQL. Designed for modern educational institutions, it offers complete administrative control—from attendance scanning and online learning to library management, fee accounting, and real-time security auditing.

---

<div align="center">
  <img src="student_management/assets/img/scholaraims_logo.png" alt="ScholarAIMS Logo" width="220">
</div>

- **Session-Aware Management**: Easily switch between academic sessions (e.g., `2025–2026`).
- **Live Executive Dashboard**: Real-time stats on total students, global daily attendance, active assessments, monthly fee collections, pending dues, and SMS gateway health.

---

## ⚡ Comprehensive Feature Breakdown

### 📊 1. Core Management & Attendance Engine
- **Academic Session Control**: Scope data, reports, and attendance by academic session.
- **Student Information System (SIS)**: Detailed profiles, admission tracking, document attachments, and student lifecycle management.
- **Subject-Wise Attendance**: Track attendance per class subject with historical logs.
- **Card Scanning Attendance**: Real-time attendance logging via **QR Code, RFID, or Barcode card scanners**.
- **Daily Scan Records**: Live stream of student arrivals/check-ins.
- **Frequent Absentee Tracking**: Automatic 30-day absentee tracking and alerts.

### 🎓 2. Academics & E-Learning
- **Homework Manager**: Create, distribute, and grade student homework assignments online.
- **Online Classes**: Schedule and host live virtual classrooms with direct meeting links.
- **Quizzes & Online Assessments**: Build digital quizzes, conduct online exams, and evaluate student performance instantly.

### 🪪 3. ID Cards & QR Code Printing
- **Student ID Card Builder**: Design, customize, and print digital student ID cards.
- **Bulk QR Generator**: Batch generate QR codes for student ID cards, admit cards, and instant scanning.

### 📚 4. Library Manager
- **Library Analytics**: Visual metrics on book circulation, popular genres, and overdue trends.
- **Book Inventory**: Catalog books with ISBN, author, category, and available copies.
- **Book Transactions**: Record book checkouts, returns, due dates, and fine calculations.
- **Dedicated Library Portal**: Student & staff self-service portal to search and reserve books.

### 💰 5. Finance & Accounts
- **Fee & Expense Management**: Define custom fee structures, track operational expenses, and record payments.
- **Invoices & Challan Printing**: Generate individual or bulk printable fee challans/invoices.
- **Fee Reports**: In-depth reporting on monthly collections, pending dues, and financial health.

### 🏫 6. Institutional Setup
- **Departments**: Configure academic departments and faculties.
- **Class & Section Management**: Manage grade levels, sections, and student capacity.
- **Subjects**: Assign core and elective subjects to classes.
- **Master Timetable**: Interactive schedule builder for teachers, classes, and time slots.

### 📢 7. Communication Hub
- **Announcements**: Broadcast campus-wide notices and announcements to students, parents, and staff.
- **Communication Logs**: Unified SMS and email delivery history with recipient-level timelines.

### ⚙️ 8. System Settings, Security & Intelligence
- **Institution Profile**: Customize school logo, address, headers, and contact information.
- **Staff Management**: Personnel records, teacher assignments, and staff profiles.
- **Role Configuration (RBAC)**: Fine-grained, permission-based access control per role.
- **Module Configuration**: Enable or disable specific system modules dynamically.
- **License Intelligence**: License key verification, activation status, and tier monitoring.
- **SMS Monitoring Console**: Live background SMS queue status, gateway health, and retry worker.
- **Audit Logs**: System-wide security audit trail tracking user actions, IP addresses, and session timestamps.

---

## 🛠️ Tech Stack & Architecture

| Layer | Technology |
| :--- | :--- |
| **Backend** | PHP 8.1+ (Object-Oriented Architecture) |
| **Database** | MySQL / MariaDB (Prepared Statements & Indexed Schemas) |
| **Frontend** | HTML5, CSS3, JavaScript, jQuery, Bootstrap 5 UI Architecture |
| **Hardware Integration** | QR Code, Barcode & RFID Scanner Support |
| **Notifications** | Native SMTP Mailer & HTTP REST SMS Gateway Integration |
| **Security** | Password Hashing (BCrypt), RBAC, CSRF Protection, Input Sanitization, Audit Logs |

---

## 🚀 Quick Setup & Installation

### 1. Requirements
- Web Server: Apache / Nginx (XAMPP, WAMP, LAMP compatible)
- PHP: `>= 8.1` (`mysqli`, `pdo`, `openssl`, `gd`, `curl` extensions enabled)
- Database: MySQL `5.7+` or MariaDB `10.4+`

### 2. Installation Steps
1. **Clone the repository**:
   ```bash
   git clone https://github.com/aniqueali29/scholaraims.git
   cd scholaraims
   ```
2. **Configure environment**:
   Create a `.env` file in the root directory:
   ```env
   DB_HOST=localhost
   DB_NAME=scholaraims_db
   DB_USER=root
   DB_PASS=
   ```
3. **Launch Setup Wizard**:
   Navigate to `http://localhost/scholaraims/` in your browser. The built-in installation wizard (`install/index.php`) will configure the database tables and set up your initial Administrator account.

---

## 📁 Repository Structure

```
scholaraims/
├── auth/                 # Login, 2FA, OTP, Password Reset logic
├── config/               # System & Database configuration
├── connection/           # Database connections & raw SQL scripts
├── cron/                 # Background cron scripts (library reminders, SMS workers)
├── includes/             # Core helpers, Security, SMTP client, Session manager
├── install/              # Database schema dump & automated installer wizard
├── plugin/               # System plugins & extensions
├── registration-portal/  # Public student admission & admit card portal
├── student_management/   # Administrative portal, modules, and API endpoints
│   ├── api/              # Live update APIs & search endpoints
│   ├── assets/           # CSS, JS, SCSS, Vendors, and Themes
│   └── settings/         # Staff, Role, and Module administration
└── uploads/              # Document storage & student photo uploads
```

---

## 📜 License

ScholarAIMS is commercial software with license-key activation and central license verification. Distribution, resale, modification, and production use are governed by the commercial license terms provided with the customer package or purchase agreement.
