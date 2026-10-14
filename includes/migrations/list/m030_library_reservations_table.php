<?php

return function($conn) {
    return (bool)$conn->query("CREATE TABLE IF NOT EXISTS library_reservations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        book_id INT NOT NULL,
        borrower_type ENUM('student','staff') NOT NULL,
        student_id INT DEFAULT NULL,
        staff_id INT DEFAULT NULL,
        reservation_date DATETIME DEFAULT CURRENT_TIMESTAMP,
        status ENUM('waiting','notified','fulfilled','cancelled') DEFAULT 'waiting',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY institution_status (institution_id, status),
        KEY student_book_status (student_id, book_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
