<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

require_once('../includes/student_security_helpers.php');

$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}
$institution_id = $_SESSION['institution_id'];

// Get Student Class and Section with Security Check
$stmt = $conn->prepare("SELECT class_name, section FROM students WHERE id = ? AND institution_id = ?");
$stmt->bind_param("ii", $student_id, $institution_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    die('<div class="alert alert-danger">Access Denied: Invalid student record.</div>');
}

$student_data = $res->fetch_assoc();
$class_name = $student_data['class_name'] ?? '';
$section = $student_data['section'] ?? '';
$stmt->close();

// Validate Class Name Format (Issue 7.1)
if (!empty($class_name) && !preg_match('/^[A-Za-z0-9\s\-]+$/', $class_name)) {
    die('<div class="alert alert-danger">Invalid class name format detected.</div>');
}

// Get Subjects for this class and section
$subjects = [];
if ($class_name) {
    // Show subjects for this class and (this specific section OR no section at all)
    $sub_q = "SELECT id, subject_name, class_name, section FROM subjects 
              WHERE institution_id = ? AND class_name = ? 
              AND (section = ? OR section = '' OR section IS NULL)
              ORDER BY subject_name";
    $stmt = $conn->prepare($sub_q);
    $stmt->bind_param("iss", $institution_id, $class_name, $section);
    $stmt->execute();
    $res = $stmt->get_result();
    while($row = $res->fetch_assoc()) $subjects[] = $row;
    $stmt->close();
}


?>

<!-- Import Signika Font -->
<link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    body { font-family: 'Signika', sans-serif !important; }
</style>

<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> <?php echo htmlspecialchars($class_name); ?>
            <?php if ($section): ?>
                <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Section <?php echo htmlspecialchars($section); ?>
            <?php endif; ?>
            <i class="fas fa-chevron-right mx-2" style="font-size: 0.7rem;"></i> Subjects
        </div>
    </div>
</div>

<div class="row">
    <?php if(empty($subjects)): ?>
        <div class="col-12 grid-margin stretch-card">
            <div class="card">
                <div class="card-body text-center">
                    <h4 class="card-title text-muted opacity-50">No Subjects Found</h4>
                    <p><?php echo $class_name ? "No subjects are currently listed for your class." : "You have not been assigned to a class yet."; ?></p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <?php foreach($subjects as $sub): 
            // Improved Color Logic (Issue 7.5)
            $colors = ['primary', 'success', 'warning', 'info', 'danger'];
            $colorIndex = crc32($sub['subject_name']) % count($colors);
            $color = $colors[$colorIndex];
        ?>
        <div class="col-md-4 grid-margin stretch-card">
            <div class="card card-<?php echo $color; ?>"> <!-- Using template specific card color classes if available, or just styled -->
                 <!-- Actually template uses card-dark-blue etc. Let's use simple cards with colored headers or just custom style -->
                 <!-- Let's revert to standard card with colored accent -->
                 <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                             <div class="icon-box bg-<?php echo $color; ?> bg-opacity-10 text-<?php echo $color; ?> rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <span class="h4 mb-0 font-weight-bold"><?php echo strtoupper(substr($sub['subject_name'], 0, 1)); ?></span>
                             </div>
                             <div class="badge badge-outline-<?php echo $color; ?>">Active</div>
                        </div>
                        <h4 class="card-title mb-2"><?php echo htmlspecialchars($sub['subject_name']); ?></h4>
                        <div class="d-flex align-items-center gap-2">
                           <p class="text-muted mb-0">Class <?php echo htmlspecialchars($sub['class_name']); ?></p>
                           <?php if (!empty($sub['section'])): ?>
                               <span class="badge bg-info bg-opacity-10 text-info border-info border-opacity-25 rounded-pill px-2" style="font-size: 0.7rem;">
                                   Sec <?php echo htmlspecialchars($sub['section']); ?>
                               </span>
                           <?php endif; ?>
                        </div>
                    </div>
                 </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
