<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/email_service.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

function libraryTransactionsJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryTransactionsJson(['success' => false, 'message' => 'Authentication required.'], 401);
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('library')) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryTransactionsJson(['success' => false, 'message' => 'Access denied.'], 403);
    }
    echo "<div class='alert alert-danger'>Access denied.</div>";
    exit;
}

// --- ACTION HANDLERS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) {
        ob_clean();
        header('Content-Type: application/json');
    }

    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryTransactionsJson(['success' => false, 'message' => 'Security token invalid.'], 403);
    }

    $action = $_POST['action'];

    // 1. ISSUE/CHECKOUT BOOK
    if ($action === 'issue_book') {
        $book_id = intval($_POST['book_id'] ?? 0);
        $borrower_type = $_POST['borrower_type'] ?? 'student';
        $student_id = isset($_POST['student_id']) && !empty($_POST['student_id']) ? intval($_POST['student_id']) : null;
        $staff_id = isset($_POST['staff_id']) && !empty($_POST['staff_id']) ? intval($_POST['staff_id']) : null;
        $issue_date = $_POST['issue_date'] ?? date('Y-m-d');
        $due_date = $_POST['due_date'] ?? '';

        if ($book_id <= 0 || empty($due_date)) {
            echo json_encode(['success' => false, 'message' => 'Book and Return Due Date are required.']);
            exit;
        }

        if ($borrower_type === 'student' && !$student_id) {
            echo json_encode(['success' => false, 'message' => 'Please select a student borrower.']);
            exit;
        }
        if ($borrower_type === 'staff' && !$staff_id) {
            echo json_encode(['success' => false, 'message' => 'Please select a staff borrower.']);
            exit;
        }

        // Verify book availability
        $b_stmt = $conn->prepare("SELECT title, available_qty FROM library_books WHERE id = ? AND institution_id = ?");
        $b_stmt->bind_param("ii", $book_id, $inst_id);
        $b_stmt->execute();
        $book = $b_stmt->get_result()->fetch_assoc();
        $b_stmt->close();

        if (!$book) {
            echo json_encode(['success' => false, 'message' => 'Book not found in library inventory.']);
            exit;
        }

        if ($book['available_qty'] <= 0) {
            echo json_encode(['success' => false, 'message' => 'Book currently out of stock.']);
            exit;
        }

        // Insert Transaction
        $stmt = $conn->prepare("INSERT INTO library_transactions (institution_id, book_id, borrower_type, student_id, staff_id, issue_date, due_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'issued')");
        $stmt->bind_param("iisiiss", $inst_id, $book_id, $borrower_type, $student_id, $staff_id, $issue_date, $due_date);

        if ($stmt->execute()) {
            // Deduct available stock
            $stmt_stock = $conn->prepare("UPDATE library_books SET available_qty = available_qty - 1 WHERE id = ? AND institution_id = ?");
            $stmt_stock->bind_param("ii", $book_id, $inst_id);
            $stmt_stock->execute();
            $stmt_stock->close();

            // Fetch borrower details to send Checkout Email Notification
            $recipient_email = '';
            $recipient_name = '';
            
            if ($borrower_type === 'student' && $student_id) {
                $stmt_s = $conn->prepare("SELECT name, email FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
                $stmt_s->bind_param("ii", $student_id, $inst_id);
                $stmt_s->execute();
                $q = $stmt_s->get_result();
                if ($q && $s_row = $q->fetch_assoc()) {
                    $recipient_email = $s_row['email'];
                    $recipient_name = $s_row['name'];
                }
                $stmt_s->close();
            } else if ($borrower_type === 'staff' && $staff_id) {
                $stmt_u = $conn->prepare("SELECT name, email FROM users WHERE id = ? AND institution_id = ? LIMIT 1");
                $stmt_u->bind_param("ii", $staff_id, $inst_id);
                $stmt_u->execute();
                $q = $stmt_u->get_result();
                if ($q && $u_row = $q->fetch_assoc()) {
                    $recipient_email = $u_row['email'];
                    $recipient_name = $u_row['name'];
                }
                $stmt_u->close();
            }

            // Dispatch notification email
            if (!empty($recipient_email)) {
                $inst_name = $institution['institution_name'] ?? 'ScholarAims Library';
                $subject = "📚 Book Checked Out - " . $book['title'];
                $body = "Dear **$recipient_name**,\n\nYou have successfully checked out the following book from **$inst_name**:\n\n"
                    . "📖 **Title:** " . $book['title'] . "\n"
                    . "📅 **Date Borrowed:** " . date('F j, Y', strtotime($issue_date)) . "\n"
                    . "⏳ **Return Deadline:** " . date('F j, Y', strtotime($due_date)) . "\n\n"
                    . "Please make sure to return the book on or before the due date to avoid any overdue fines.\n\nThank you!";
                EmailService::sendCustomEmail($recipient_email, $subject, $body, $inst_name);
            }

            logAdminAction($conn, $inst_id, $_SESSION['email'] ?? 'Unknown Admin', "LIBRARY_BOOK_ISSUE", "Issued '{$book['title']}' to $borrower_type ID: " . ($student_id ?: $staff_id));
            echo json_encode(['success' => true, 'message' => 'Book issued successfully. Checkout notification email sent.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }

    // 2. RETURN BOOK
    if ($action === 'return_book') {
        $tx_id = intval($_POST['id'] ?? 0);
        $fine_amount = floatval($_POST['fine_amount'] ?? 0.00);
        $notes = trim($_POST['notes'] ?? '');
        $return_date = date('Y-m-d');

        if ($tx_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid Transaction ID.']);
            exit;
        }

        // Fetch transaction details
        $tx_stmt = $conn->prepare("SELECT book_id, status, borrower_type, student_id, staff_id FROM library_transactions WHERE id = ? AND institution_id = ?");
        $tx_stmt->bind_param("ii", $tx_id, $inst_id);
        $tx_stmt->execute();
        $tx = $tx_stmt->get_result()->fetch_assoc();
        $tx_stmt->close();

        if (!$tx) {
            echo json_encode(['success' => false, 'message' => 'Transaction record not found.']);
            exit;
        }

        if ($tx['status'] === 'returned') {
            echo json_encode(['success' => false, 'message' => 'Book already marked as returned.']);
            exit;
        }

        // Update transaction
        $stmt = $conn->prepare("UPDATE library_transactions SET return_date = ?, fine_amount = ?, status = 'returned', notes = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sdsii", $return_date, $fine_amount, $notes, $tx_id, $inst_id);

        if ($stmt->execute()) {
            if ($tx['status'] !== 'lost') {
                $conn->query("UPDATE library_books SET available_qty = available_qty + 1 WHERE id = {$tx['book_id']}");
                
                // Fetch Book details early
                $book_title = 'Library Book';
                $bq = $conn->query("SELECT title FROM library_books WHERE id = {$tx['book_id']} LIMIT 1");
                if ($bq && $brow = $bq->fetch_assoc()) $book_title = $brow['title'];

                // --- RESERVATION WAITLIST NOTIFICATION ---
                $res_q = $conn->query("SELECT id, borrower_type, student_id, staff_id FROM library_reservations WHERE book_id = {$tx['book_id']} AND status = 'waiting' ORDER BY reservation_date ASC LIMIT 1");
                if ($res_q && $res_row = $res_q->fetch_assoc()) {
                    $conn->query("UPDATE library_reservations SET status = 'notified' WHERE id = {$res_row['id']}");
                    $res_email = ''; $res_name = '';
                    if ($res_row['borrower_type'] === 'student' && $res_row['student_id']) {
                        $q2 = $conn->query("SELECT name, email FROM students WHERE id = {$res_row['student_id']}");
                        if ($q2 && $s2 = $q2->fetch_assoc()) { $res_email = $s2['email']; $res_name = $s2['name']; }
                    } else if ($res_row['borrower_type'] === 'staff' && $res_row['staff_id']) {
                        $q2 = $conn->query("SELECT name, email FROM users WHERE id = {$res_row['staff_id']}");
                        if ($q2 && $u2 = $q2->fetch_assoc()) { $res_email = $u2['email']; $res_name = $u2['name']; }
                    }
                    if (!empty($res_email)) {
                        $inst_name = $institution['institution_name'] ?? 'ScholarAims Library';
                        $sub = "🛎️ Your Reserved Book is Available!";
                        $bdy = "Dear **$res_name**,\n\nGood news! The book you reserved (**$book_title**) has just been returned to the library and is now available for you to pick up.\n\nPlease visit the library soon to check it out, as waitlisted books are held on a first-come, first-serve basis.\n\nThank you!";
                        EmailService::sendCustomEmail($res_email, $sub, $bdy, $inst_name);
                    }
                }
            } else {
                // Fetch Book details if lost
                $book_title = 'Library Book';
                $bq = $conn->query("SELECT title FROM library_books WHERE id = {$tx['book_id']} LIMIT 1");
                if ($bq && $brow = $bq->fetch_assoc()) $book_title = $brow['title'];
            }

            // Fetch borrower details
            $recipient_email = '';
            $recipient_name = '';
            
            if ($tx['borrower_type'] === 'student' && $tx['student_id']) {
                $q = $conn->query("SELECT name, email FROM students WHERE id = {$tx['student_id']} LIMIT 1");
                if ($q && $s_row = $q->fetch_assoc()) {
                    $recipient_email = $s_row['email'];
                    $recipient_name = $s_row['name'];
                }
            } else if ($tx['borrower_type'] === 'staff' && $tx['staff_id']) {
                $q = $conn->query("SELECT name, email FROM users WHERE id = {$tx['staff_id']} LIMIT 1");
                if ($q && $u_row = $q->fetch_assoc()) {
                    $recipient_email = $u_row['email'];
                    $recipient_name = $u_row['name'];
                }
            }

            // Dispatch notification email
            if (!empty($recipient_email)) {
                $inst_name = $institution['institution_name'] ?? 'ScholarAims Library';
                $subject = "✅ Book Returned - " . $book_title;
                $body = "Dear **$recipient_name**,\n\nWe have successfully received your returned book at **$inst_name**:\n\n"
                    . "📖 **Title:** " . $book_title . "\n"
                    . "📅 **Date Returned:** " . date('F j, Y', strtotime($return_date)) . "\n";
                
                if ($fine_amount > 0) {
                    $body .= "💰 **Overdue Fine Paid:** PKR " . number_format($fine_amount, 2) . "\n\n";
                } else {
                    $body .= "\n";
                }
                
                if (!empty($notes)) {
                    $body .= "📝 **Notes:** " . $notes . "\n\n";
                }
                
                $body .= "Thank you for using the library services!";
                EmailService::sendCustomEmail($recipient_email, $subject, $body, $inst_name);
            }

            logAdminAction($conn, $inst_id, $_SESSION['email'] ?? 'Unknown Admin', "LIBRARY_BOOK_RETURN", "Marked transaction ID: $tx_id as returned.");
            echo json_encode(['success' => true, 'message' => 'Book successfully returned to inventory catalog. Return receipt emailed.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }

    // 3. MARK AS LOST WITH PENALTY FEE
    if ($action === 'lost_book') {
        $tx_id = intval($_POST['id'] ?? 0);
        $penalty_fee = floatval($_POST['lost_penalty_fee'] ?? 0.00);
        $notes = trim($_POST['notes'] ?? '');

        if ($tx_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid Transaction ID.']);
            exit;
        }

        // Fetch transaction and book details
        $tx_stmt = $conn->prepare("SELECT t.*, b.title FROM library_transactions t JOIN library_books b ON t.book_id = b.id WHERE t.id = ? AND t.institution_id = ?");
        $tx_stmt->bind_param("ii", $tx_id, $inst_id);
        $tx_stmt->execute();
        $tx = $tx_stmt->get_result()->fetch_assoc();
        $tx_stmt->close();

        if (!$tx) {
            echo json_encode(['success' => false, 'message' => 'Transaction record not found.']);
            exit;
        }

        // Update transaction status to lost and post penalty fee
        $stmt = $conn->prepare("UPDATE library_transactions SET status = 'lost', lost_penalty_fee = ?, notes = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("dsii", $penalty_fee, $notes, $tx_id, $inst_id);

        if ($stmt->execute()) {
            // Deduct book total inventory (book is lost permanently)
            $conn->query("UPDATE library_books SET total_qty = GREATEST(0, total_qty - 1) WHERE id = {$tx['book_id']}");

            // Fetch borrower email details to send Lost Book penalty notification
            $recipient_email = '';
            $recipient_name = '';

            if ($tx['borrower_type'] === 'student' && $tx['student_id']) {
                $q = $conn->query("SELECT name, email FROM students WHERE id = {$tx['student_id']} LIMIT 1");
                if ($q && $s_row = $q->fetch_assoc()) {
                    $recipient_email = $s_row['email'];
                    $recipient_name = $s_row['name'];
                }
            } else if ($tx['borrower_type'] === 'staff' && $tx['staff_id']) {
                $q = $conn->query("SELECT name, email FROM users WHERE id = {$tx['staff_id']} LIMIT 1");
                if ($q && $u_row = $q->fetch_assoc()) {
                    $recipient_email = $u_row['email'];
                    $recipient_name = $u_row['name'];
                }
            }

            // Dispatch alert email
            if (!empty($recipient_email)) {
                $inst_name = $institution['institution_name'] ?? 'ScholarAims Library';
                $subject = "🚨 Library Notification: Lost Book & Penalty Fine Charged";
                $body = "Dear **$recipient_name**,\n\nThis email is to notify you that the library book checked out by you has been marked as **LOST**:\n\n"
                    . "📖 **Book Title:** " . $tx['title'] . "\n"
                    . "📅 **Checkout Date:** " . date('F j, Y', strtotime($tx['issue_date'])) . "\n"
                    . "⏳ **Due Date:** " . date('F j, Y', strtotime($tx['due_date'])) . "\n\n"
                    . "⚠️ **Lost Penalty Fine Charged:** PKR " . number_format($penalty_fee, 2) . "\n\n"
                    . "Please visit the library reception desk immediately to settle this penalty and restore your regular borrow privileges.\n\nThank you for your cooperation.";
                EmailService::sendCustomEmail($recipient_email, $subject, $body, $inst_name);
            }

            logAdminAction($conn, $inst_id, $_SESSION['email'] ?? 'Unknown Admin', "LIBRARY_BOOK_LOST", "Marked book '{$tx['title']}' as lost by borrower (Penalty Fine: PKR $penalty_fee)");
            echo json_encode(['success' => true, 'message' => 'Book marked as lost. Penalty invoice created and borrower email dispatched.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }
}

// --- LOAD DROPDOWNS & FILTER DATA ---
// 1. Available Books
$avail_books_res = $conn->query("SELECT id, title, available_qty FROM library_books WHERE institution_id = $inst_id AND available_qty > 0 ORDER BY title ASC");
$avail_books = [];
while ($row = $avail_books_res->fetch_assoc()) {
    $avail_books[] = $row;
}

// 2. Students List
$students_res = $conn->query("SELECT id, name, roll_no FROM students WHERE institution_id = $inst_id ORDER BY name ASC");
$students = [];
while ($row = $students_res->fetch_assoc()) {
    $students[] = $row;
}

// 3. Staff List
$staff_res = $conn->query("SELECT id, name, email FROM users WHERE institution_id = $inst_id AND role != 'student' ORDER BY name ASC");
$staff = [];
while ($row = $staff_res->fetch_assoc()) {
    $staff[] = $row;
}

// 4. Fetch Transactions List
$tx_res = $conn->query("SELECT t.*, b.title, b.isbn, b.price,
                               s.name as student_name, s.roll_no as student_roll,
                               u.name as staff_name, u.email as staff_email
                        FROM library_transactions t
                        JOIN library_books b ON t.book_id = b.id
                        LEFT JOIN students s ON t.student_id = s.id
                        LEFT JOIN users u ON t.staff_id = u.id
                        WHERE t.institution_id = $inst_id
                        ORDER BY t.created_at DESC");
?>

<style nonce="<?php echo CSP_NONCE; ?>">
    .tx-badge {
        font-weight: 800;
        font-size: 0.7rem;
        padding: 4px 10px;
        border-radius: 20px;
        text-transform: uppercase;
    }
    .badge-tx-issued {
        background: rgba(99, 102, 241, 0.1);
        color: #6366f1;
    }
    .badge-tx-returned {
        background: rgba(16, 185, 129, 0.1);
        color: #10b981;
    }
    .badge-tx-overdue {
        background: rgba(239, 68, 68, 0.1);
        color: #ef4444;
    }
    .badge-tx-lost {
        background: rgba(245, 158, 11, 0.1);
        color: #f59e0b;
    }
</style>

<div class="container-fluid p-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="m-0 fw-800 text-slate-800" style="font-size: 1.6rem; letter-spacing: -0.02em;">Library Transactions</h4>
            <p class="text-muted small m-0">Issue books, register returns, and manage loss penalties and borrower logs</p>
        </div>
        <div>
            <button class="btn btn-primary-saas px-4 py-2" id="btnOpenIssueModal">
                <i class="ti ti-arrows-left-right me-2 fs-5"></i> Issue / Checkout Book
            </button>
        </div>
    </div>

    <!-- Ledger Table Container -->
    <div class="custom-table-container p-4">
        <div class="table-responsive">
            <table class="table align-middle m-0">
                <thead>
                    <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                        <th style="padding: 15px 10px;">Book Borrowed</th>
                        <th style="padding: 15px 10px;">Borrower Details</th>
                        <th style="padding: 15px 10px;">Borrower Type</th>
                        <th style="padding: 15px 10px;">Checkout / Due Date</th>
                        <th style="padding: 15px 10px;">Return Date</th>
                        <th style="padding: 15px 10px; text-align: center;">Status</th>
                        <th style="padding: 15px 10px; text-align: right;">Penalty Fines (PKR)</th>
                        <th style="padding: 15px 10px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($tx_res && $tx_res->num_rows > 0): ?>
                        <?php while ($tx = $tx_res->fetch_assoc()): 
                            // Determine status dynamically if it's issued but due date passed
                            $status = $tx['status'];
                            if ($status === 'issued' && strtotime($tx['due_date']) < time()) {
                                $status = 'overdue';
                            }
                        ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 15px 10px;">
                                    <span class="fw-800 text-slate-800 d-block small"><?php echo htmlspecialchars($tx['title']); ?></span>
                                    <span class="text-muted font-monospace small" style="font-size: 0.75rem;">ISBN: <?php echo htmlspecialchars($tx['isbn'] ?: 'N/A'); ?></span>
                                </td>
                                <td style="padding: 15px 10px;">
                                    <?php if ($tx['borrower_type'] === 'student'): ?>
                                        <span class="fw-800 text-slate-800 d-block small"><?php echo htmlspecialchars($tx['student_name']); ?></span>
                                        <span class="text-muted small" style="font-size: 0.75rem;">Roll No: <?php echo htmlspecialchars($tx['student_roll']); ?></span>
                                    <?php else: ?>
                                        <span class="fw-800 text-slate-800 d-block small"><?php echo htmlspecialchars($tx['staff_name']); ?></span>
                                        <span class="text-muted small" style="font-size: 0.75rem;">Email: <?php echo htmlspecialchars($tx['staff_email']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 15px 10px;">
                                    <span class="badge rounded-pill <?php echo $tx['borrower_type'] === 'student' ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-700'; ?> px-2 py-1 small" style="font-size: 0.65rem; font-weight: 700; text-transform: uppercase;">
                                        <?php echo $tx['borrower_type']; ?>
                                    </span>
                                </td>
                                <td style="padding: 15px 10px;" class="small fw-700 text-slate-600">
                                    <span class="d-block">Out: <?php echo date('Y-m-d', strtotime($tx['issue_date'])); ?></span>
                                    <span class="text-danger">Due: <?php echo date('Y-m-d', strtotime($tx['due_date'])); ?></span>
                                </td>
                                <td style="padding: 15px 10px;" class="small fw-800 text-success">
                                    <?php echo $tx['return_date'] ? date('Y-m-d', strtotime($tx['return_date'])) : '—'; ?>
                                </td>
                                <td style="padding: 15px 10px; text-align: center;">
                                    <span class="tx-badge badge-tx-<?php echo $status; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                                <td style="padding: 15px 10px; text-align: right;" class="small fw-800 text-slate-800">
                                    <?php 
                                        if ($status === 'lost') {
                                            echo "<span class='text-danger'>PKR " . number_format($tx['lost_penalty_fee'], 2) . " (Lost)</span>";
                                        } else {
                                            echo "PKR " . number_format($tx['fine_amount'], 2);
                                        }
                                    ?>
                                </td>
                                <td style="padding: 15px 10px; text-align: right;">
                                    <div class="d-flex align-items-center justify-content-end gap-2">
                                        <?php if ($tx['status'] === 'issued'): ?>
                                            <button class="btn btn-sm btn-light-success py-1 px-3 fw-800 js-btn-open-return-modal" style="border-radius: 8px; font-size: 0.75rem;" data-tx="<?php echo htmlspecialchars(json_encode($tx)); ?>">
                                                Return Book
                                            </button>
                                            <button class="btn btn-sm btn-light-warning py-1 px-3 fw-800 js-btn-open-lost-modal" style="border-radius: 8px; font-size: 0.75rem;" data-tx="<?php echo htmlspecialchars(json_encode($tx)); ?>">
                                                Mark Lost
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">Closed Ledger</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center p-5 text-muted">
                                <i class="ti ti-arrows-left-right mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
                                No borrow log transactions found in the system.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ISSUE BOOK CHECKOUT MODAL -->
<div class="modal fade" id="issueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 24px; border: none;">
            <div class="modal-header px-4 py-3 border-bottom d-flex align-items-center justify-content-between">
                <h5 class="modal-title fw-800 text-slate-800">Issue Book to Borrower</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="issueForm" data-ajax-self="1">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="issue_book">
                
                <div class="modal-body p-4 row g-3">
                    <div class="col-12">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Select Book *</label>
                        <select name="book_id" id="issueBookSelect" class="form-select-saas" required>
                            <option value="">-- Choose Book in Stock --</option>
                            <?php foreach ($avail_books as $b): ?>
                                <option value="<?php echo $b['id']; ?>">
                                    <?php echo htmlspecialchars($b['title']); ?> (Available: <?php echo $b['available_qty']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Borrower Type</label>
                        <select name="borrower_type" id="borrowerTypeSelect" class="form-select-saas">
                            <option value="student">Student Member</option>
                            <option value="staff">Staff Member</option>
                        </select>
                    </div>

                    <!-- Student Select Dropdown -->
                    <div class="col-12" id="studentSelectionContainer">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Select Student *</label>
                        <select name="student_id" id="issueStudentSelect" class="form-select-saas">
                            <option value="">-- Search / Select Student --</option>
                            <?php foreach ($students as $s): ?>
                                <option value="<?php echo $s['id']; ?>">
                                    <?php echo htmlspecialchars($s['name']); ?> (Roll: <?php echo htmlspecialchars($s['roll_no']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Staff Select Dropdown -->
                    <div class="col-12 d-none" id="staffSelectionContainer">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Select Staff Member *</label>
                        <select name="staff_id" id="issueStaffSelect" class="form-select-saas">
                            <option value="">-- Search / Select Staff --</option>
                            <?php foreach ($staff as $st): ?>
                                <option value="<?php echo $st['id']; ?>">
                                    <?php echo htmlspecialchars($st['name']); ?> (Email: <?php echo htmlspecialchars($st['email']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Issue Date</label>
                        <input type="date" name="issue_date" id="issueDateInput" class="form-control-saas" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Return Due Date *</label>
                        <input type="date" name="due_date" id="dueDateInput" class="form-control-saas" value="<?php echo date('Y-m-d', strtotime('+14 days')); ?>" required>
                    </div>
                </div>
                
                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-light font-weight-bold" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
                    <button type="submit" class="btn btn-primary-saas px-4 py-2" id="checkoutBtn">Issue Book</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- RETURN BOOK CONSOLIDATION MODAL -->
<div class="modal fade" id="returnModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 24px; border: none;">
            <div class="modal-header px-4 py-3 border-bottom d-flex align-items-center justify-content-between">
                <h5 class="modal-title fw-800 text-slate-800">Return Loan Book</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="returnForm" data-ajax-self="1">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="return_book">
                <input type="hidden" name="id" id="returnTxId" value="">
                
                <div class="modal-body p-4 row g-3">
                    <div class="col-12">
                        <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1">Returning Book:</span>
                        <h6 id="returnBookTitle" class="fw-800 text-slate-800 m-0">Book Title</h6>
                    </div>
                    
                    <div class="col-12">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Add Overdue Fine (Optional)</label>
                        <input type="number" name="fine_amount" id="returnFineAmount" class="form-control-saas" min="0" step="0.01" value="0.00">
                    </div>

                    <div class="col-12">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Notes / Return Status</label>
                        <select id="returnNotesSelect" class="form-select form-control-saas mb-2">
                            <option value="Returned in perfect condition">Returned in perfect condition</option>
                            <option value="Returned with minor wear">Returned with minor wear</option>
                            <option value="Returned damaged">Returned damaged</option>
                            <option value="Pages missing">Pages missing</option>
                            <option value="Custom">Other (Custom)</option>
                        </select>
                        <textarea name="notes" id="returnNotes" class="form-control-saas" rows="3" placeholder="Please specify custom notes..." style="display: none;"></textarea>
                    </div>
                </div>
                
                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-light font-weight-bold" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
                    <button type="submit" class="btn btn-success px-4 py-2" id="returnSubmitBtn" style="border-radius: 10px;">Process Return</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- LOST BOOK PENALTY MODAL -->
<div class="modal fade" id="lostModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 24px; border: none; box-shadow: 0 20px 40px rgba(220, 38, 38, 0.15);">
            <div class="modal-header px-4 py-3 border-bottom d-flex align-items-center justify-content-between" style="background: rgba(239, 68, 68, 0.02);">
                <h5 class="modal-title fw-800 text-danger"><i class="ti ti-circle-x me-1"></i> Mark Book as Lost</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="lostForm" data-ajax-self="1">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="lost_book">
                <input type="hidden" name="id" id="lostTxId" value="">
                
                <div class="modal-body p-4 row g-3">
                    <div class="col-12">
                        <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1">Lost Book Title:</span>
                        <h6 id="lostBookTitle" class="fw-800 text-slate-800 m-0">Book Title</h6>
                        <span class="text-muted small" id="lostBookPriceLabel">Original price: PKR 0.00</span>
                    </div>
                    
                    <div class="col-12">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Penalty Fine Amount (PKR) *</label>
                        <input type="number" name="lost_penalty_fee" id="lostPenaltyFee" class="form-control-saas" min="0" step="0.01" required>
                        <span class="text-muted small d-block mt-1" style="font-size: 0.7rem;">Enter penalty amount to charge. Recommend 1.5x of original book value.</span>
                    </div>

                    <div class="col-12">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Loss Explanation / Notes</label>
                        <textarea name="notes" id="lostNotes" class="form-control-saas" rows="3" placeholder="e.g. Borrower reported book lost on commute. Penalty charged."></textarea>
                    </div>
                </div>
                
                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-light font-weight-bold" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
                    <button type="submit" class="btn btn-danger px-4 py-2" id="lostSubmitBtn" style="border-radius: 10px;">Charge Penalty & Log Loss</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function toggleBorrowerFields() {
        const type = $('#borrowerTypeSelect').val();
        if (type === 'student') {
            $('#studentSelectionContainer').removeClass('d-none');
            $('#issueStudentSelect').prop('required', true);
            $('#staffSelectionContainer').addClass('d-none');
            $('#issueStaffSelect').prop('required', false).val('');
        } else {
            $('#studentSelectionContainer').addClass('d-none');
            $('#issueStudentSelect').prop('required', false).val('');
            $('#staffSelectionContainer').removeClass('d-none');
            $('#issueStaffSelect').prop('required', true);
        }
    }

    function openIssueModal() {
        $('#issueForm')[0].reset();
        toggleBorrowerFields();
        $('#issueModal').modal('show');
    }

    function openReturnModal(tx) {
        $('#returnForm')[0].reset();
        toggleCustomNotes(document.getElementById('returnNotesSelect').value);
        $('#returnTxId').val(tx.id);
        $('#returnBookTitle').text(tx.title);
        $('#returnModal').modal('show');
    }

    function openLostModal(tx) {
        $('#lostForm')[0].reset();
        $('#lostTxId').val(tx.id);
        $('#lostBookTitle').text(tx.title);
        
        // Calculate penalty recommendation (1.5x price)
        const price = parseFloat(tx.price || 0.00);
        const penalty = (price > 0 ? (price * 1.5) : 500.00).toFixed(2);
        
        $('#lostBookPriceLabel').text('Original book value: PKR ' + price.toFixed(2));
        $('#lostPenaltyFee').val(penalty);
        $('#lostModal').modal('show');
    }

    function saveIssue(e) {
        e.preventDefault();
        const btn = $('#checkoutBtn');
        btn.prop('disabled', true).html('Processing... <span class="spinner-border spinner-border-sm ms-1"></span>');

        $.ajax({
            url: 'library_transactions.php',
            type: 'POST',
            data: $('#issueForm').serialize(),
            dataType: 'json',
            success: function(res) {
                btn.prop('disabled', false).html('Issue Book');
                if (res.success) {
                    $('#issueModal').modal('hide');
                    window.showToast(res.message, 'success');
                    setTimeout(() => { loadModule('library_transactions.php'); }, 600);
                } else {
                    window.showToast(res.message || 'Error checking out book', 'error');
                }
            },
            error: function() {
                btn.prop('disabled', false).html('Issue Book');
                window.showToast('System Error: Unable to checkout book', 'error');
            }
        });
    }

    function saveReturn(e) {
        e.preventDefault();
        const btn = $('#returnSubmitBtn');
        btn.prop('disabled', true).html('Processing... <span class="spinner-border spinner-border-sm ms-1"></span>');

        $.ajax({
            url: 'library_transactions.php',
            type: 'POST',
            data: $('#returnForm').serialize(),
            dataType: 'json',
            success: function(res) {
                btn.prop('disabled', false).html('Process Return');
                if (res.success) {
                    $('#returnModal').modal('hide');
                    window.showToast(res.message, 'success');
                    setTimeout(() => { loadModule('library_transactions.php'); }, 600);
                } else {
                    window.showToast(res.message || 'Error processing book return', 'error');
                }
            },
            error: function() {
                btn.prop('disabled', false).html('Process Return');
                window.showToast('System Error: Unable to return book', 'error');
            }
        });
    }

    function saveLost(e) {
        e.preventDefault();
        const btn = $('#lostSubmitBtn');
        btn.prop('disabled', true).html('Charging Penalty... <span class="spinner-border spinner-border-sm ms-1"></span>');

        $.ajax({
            url: 'library_transactions.php',
            type: 'POST',
            data: $('#lostForm').serialize(),
            dataType: 'json',
            success: function(res) {
                btn.prop('disabled', false).html('Charge Penalty & Log Loss');
                if (res.success) {
                    $('#lostModal').modal('hide');
                    window.showToast(res.message, 'success');
                    setTimeout(() => { loadModule('library_transactions.php'); }, 600);
                } else {
                    window.showToast(res.message || 'Error logging lost book details', 'error');
                }
            },
            error: function() {
                btn.prop('disabled', false).html('Charge Penalty & Log Loss');
                window.showToast('System Error: Unable to log loss details', 'error');
            }
        });
    }

    // CSP Event Listener Bindings for library_transactions.php
    document.getElementById('btnOpenIssueModal')?.addEventListener('click', function() {
        if (typeof openIssueModal === 'function') openIssueModal();
    });
    document.getElementById('issueForm')?.addEventListener('submit', function(e) {
        if (typeof saveIssue === 'function') saveIssue(e);
    });
    document.getElementById('borrowerTypeSelect')?.addEventListener('change', function() {
        if (typeof toggleBorrowerFields === 'function') toggleBorrowerFields();
    });
    document.getElementById('returnForm')?.addEventListener('submit', function(e) {
        if (typeof saveReturn === 'function') saveReturn(e);
    });
    document.getElementById('returnNotesSelect')?.addEventListener('change', function() {
        if (typeof toggleCustomNotes === 'function') toggleCustomNotes(this.value);
    });
    document.getElementById('lostForm')?.addEventListener('submit', function(e) {
        if (typeof saveLost === 'function') saveLost(e);
    });

    document.addEventListener('click', function(e) {
        const retBtn = e.target.closest('.js-btn-open-return-modal');
        if (retBtn) {
            try {
                const txData = JSON.parse(retBtn.dataset.tx);
                if (typeof openReturnModal === 'function') openReturnModal(txData);
            } catch(err) {}
            return;
        }

        const lostBtn = e.target.closest('.js-btn-open-lost-modal');
        if (lostBtn) {
            try {
                const txData = JSON.parse(lostBtn.dataset.tx);
                if (typeof openLostModal === 'function') openLostModal(txData);
            } catch(err) {}
            return;
        }
    });
</script>
