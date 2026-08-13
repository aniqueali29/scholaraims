<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id']) || empty($_SESSION['email'])) {
    http_response_code(401);
    exit("Access Denied: Please login.");
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];
$institution_name = $institution['institution_name'];

// PERMISSION CHECK
if (!checkPermission('attendance')) {
     http_response_code(403);
     exit("Access Denied: You do not have permission.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed.");
}

// CSRF CHECK
if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    exit("Access Denied: Invalid Security Token. Please return to the dashboard and try again.");
}

$format = $_POST['format'] ?? 'csv';
if (!in_array($format, ['csv', 'pdf'], true)) {
    http_response_code(400);
    exit("Invalid export format.");
}
$start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : '2000-01-01';
$end_date = !empty($_POST['end_date']) ? $_POST['end_date'] : '2050-12-31';
$subject_id = intval($_POST['subject_id'] ?? 0);
$class_name = $_POST['class_name'] ?? '';
$section = $_POST['section'] ?? '';
$student_id = intval($_POST['student_id'] ?? 0);

function attendance_export_cell($value) {
    $value = str_replace(["\r", "\n", "\t"], ' ', (string)$value);
    if (preg_match('/^[=+\-@]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

// SESSION FILTER (Respect Global Session)
$session_id = $institution['active_session_id'] ?? 0;

// Build Query
$where = "a.institution_id = ? AND a.date BETWEEN ? AND ?";
$params = [$institution_id, $start_date, $end_date];
$types = "iss";

if ($session_id > 0) {
    $where .= " AND a.session_id = ?";
    $params[] = $session_id;
    $types .= "i";
}
if ($subject_id > 0) {
    $where .= " AND a.subject_id = ?";
    $params[] = $subject_id;
    $types .= "i";
}
if (!empty($class_name)) {
    $where .= " AND a.class_name = ?";
    $params[] = $class_name;
    $types .= "s";
}
if (!empty($section)) {
    $where .= " AND a.section = ?";
    $params[] = $section;
    $types .= "s";
}
if ($student_id > 0) {
    $where .= " AND a.student_id = ?";
    $params[] = $student_id;
    $types .= "i";
}

$query = "SELECT 
            a.date,
            a.class_name,
            a.section,
            s.name as student_name,
            s.roll_no,
            sub.subject_name,
            a.status,
            a.check_in_time,
            u.name as marked_by_name,
            a.remarks
          FROM attendance a
          JOIN students s ON a.student_id = s.id
          LEFT JOIN subjects sub ON a.subject_id = sub.id
          LEFT JOIN users u ON a.marked_by = u.id
          WHERE $where
          ORDER BY a.date DESC, a.class_name ASC, s.roll_no ASC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

if ($format === 'csv') {
    $filename = "attendance_raw_" . date('Y-m-d_H-i') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date', 'Class', 'Section', 'Roll No', 'Student Name', 'Subject', 'Status', 'Check-in', 'Marked By', 'Remarks']);
    
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            attendance_export_cell($row['date']),
            attendance_export_cell($row['class_name']),
            attendance_export_cell($row['section']),
            attendance_export_cell($row['roll_no']),
            attendance_export_cell($row['student_name']),
            attendance_export_cell($row['subject_name'] ?? 'Manual/General'),
            attendance_export_cell(ucfirst($row['status'])),
            attendance_export_cell($row['check_in_time'] ?: '--'),
            attendance_export_cell($row['marked_by_name'] ?: 'System'),
            attendance_export_cell($row['remarks'])
        ]);
    }
    fclose($output);
    exit;
} else if ($format === 'pdf') {
    // Printable HTML version
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Attendance Export - <?php echo htmlspecialchars($institution_name); ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <style nonce="<?= CSP_NONCE ?>">
            @media print {
                .no-print { display: none; }
                @page { margin: 1cm; }
            }
            body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 12px; }
            .header-info { border-bottom: 2px solid #333; margin-bottom: 20px; padding-bottom: 10px; }
            table { width: 100%; border-collapse: collapse; }
            th { background-color: #f8f9fa !important; -webkit-print-color-adjust: exact; }
            .status-present { color: #198754; font-weight: bold; }
            .status-absent { color: #dc3545; font-weight: bold; }
            .status-late { color: #fd7e14; font-weight: bold; }
        </style>
    </head>
    <body>
        <div class="container-fluid py-4">
            <div class="no-print mb-4 text-center">
                <div class="alert alert-info">
                    Generating print view. If print dialog doesn't open automatically, press <b>Ctrl+P</b>.
                    <br>
                    <button class="btn btn-primary mt-2" data-export-action="print">Open Print Dialog</button>
                    <button class="btn btn-secondary mt-2" data-export-action="close">Close Window</button>
                </div>
            </div>

            <div class="header-info d-flex justify-content-between align-items-end">
                <div>
                    <h2 class="mb-1"><?php echo htmlspecialchars($institution_name); ?></h2>
                    <h4 class="text-muted mb-0">Attendance Raw Records</h4>
                </div>
                <div class="text-end">
                    <?php if($student_id > 0): 
                        // Fetch student name for header
                        $st_stmt = $conn->prepare("SELECT name, roll_no FROM students WHERE id = ?");
                        $st_stmt->bind_param("i", $student_id);
                        $st_stmt->execute();
                        $student_info = $st_stmt->get_result()->fetch_assoc();
                        if($student_info):
                    ?>
                        <p class="mb-0"><b>Student:</b> <?php echo htmlspecialchars($student_info['name']); ?> (<?php echo htmlspecialchars($student_info['roll_no']); ?>)</p>
                    <?php endif; endif; ?>
                    <p class="mb-0"><b>Period:</b> <?php echo htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8'); ?> to <?php echo htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="mb-0 text-muted">Generated on: <?php echo date('Y-m-d H:i'); ?></p>
                </div>
            </div>

            <table class="table table-bordered table-striped table-sm">
                <thead>
                    <tr>
                        <th width="80">Date</th>
                        <th width="60">Class</th>
                        <th width="80">Roll No</th>
                        <th>Student Name</th>
                        <th>Subject</th>
                        <th width="70">Status</th>
                        <th width="70">Check-in</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    if ($result->num_rows === 0) {
                        echo "<tr><td colspan='7' class='text-center py-4'>No records found for the selected filters.</td></tr>";
                    } else {
                        while ($row = $result->fetch_assoc()) {
                            $status = strtolower((string)$row['status']);
                            $statusClass = in_array($status, ['present', 'absent', 'late'], true) ? 'status-' . $status : '';
                            echo "<tr>
                                    <td>" . htmlspecialchars($row['date']) . "</td>
                                    <td>" . htmlspecialchars($row['class_name']) . " " . htmlspecialchars($row['section']) . "</td>
                                    <td>" . htmlspecialchars($row['roll_no']) . "</td>
                                    <td><b>" . htmlspecialchars($row['student_name']) . "</b></td>
                                    <td>" . htmlspecialchars($row['subject_name'] ?? 'Manual') . "</td>
                                    <td><span class='{$statusClass}'>" . ucfirst(htmlspecialchars($row['status'])) . "</span></td>
                                    <td>" . htmlspecialchars($row['check_in_time'] ?: '--') . "</td>
                                  </tr>";
                        }
                    }
                    ?>
                </tbody>
            </table>
            
            <div class="mt-4 text-center text-muted small">
                End of Report
            </div>
        </div>
        <script nonce="<?= CSP_NONCE ?>">
            window.addEventListener('load', () => window.print());
            document.addEventListener('click', (event) => {
                const button = event.target.closest('[data-export-action]');
                if (!button) return;
                event.preventDefault();
                if (button.dataset.exportAction === 'print') window.print();
                if (button.dataset.exportAction === 'close') window.close();
            });
        </script>
    </body>
    </html>
    <?php
    exit;
} else {
    die("Invalid format specified.");
}
