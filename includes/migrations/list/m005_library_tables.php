<?php
/**
 * m005_library_tables.php
 * Creates library module tables through the controlled migration path.
 */
return function($conn) {
    $queries = [
        "CREATE TABLE IF NOT EXISTS `library_books` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `author` VARCHAR(255) DEFAULT NULL,
            `isbn` VARCHAR(50) DEFAULT NULL,
            `publisher` VARCHAR(255) DEFAULT NULL,
            `category` VARCHAR(100) DEFAULT NULL,
            `location_rack` VARCHAR(100) DEFAULT NULL,
            `total_qty` INT NOT NULL DEFAULT 1,
            `available_qty` INT NOT NULL DEFAULT 1,
            `donated_by` VARCHAR(255) DEFAULT NULL,
            `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS `library_transactions` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `institution_id` INT NOT NULL,
            `book_id` INT NOT NULL,
            `borrower_type` ENUM('student', 'staff') NOT NULL,
            `student_id` INT DEFAULT NULL,
            `staff_id` INT DEFAULT NULL,
            `issue_date` DATE NOT NULL,
            `due_date` DATE NOT NULL,
            `return_date` DATE DEFAULT NULL,
            `status` ENUM('issued', 'returned', 'overdue', 'lost') DEFAULT 'issued',
            `fine_amount` DECIMAL(10,2) DEFAULT 0.00,
            `lost_penalty_fee` DECIMAL(10,2) DEFAULT 0.00,
            `notes` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
            FOREIGN KEY (`book_id`) REFERENCES `library_books` (`id`) ON DELETE CASCADE,
            FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
            FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            error_log('[MIGRATION m005] ' . $conn->error . ' SQL=' . $sql);
            return false;
        }
    }

    return true;
};
