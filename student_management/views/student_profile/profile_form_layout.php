<?php
/**
 * ScholarAIMS - Student Profile Form Layout Partial
 * 
 * Variables expected:
 * - $student (array)
 * - $display_email (string)
 * - $profilePic (string)
 * - $message (string)
 * - $messageType (string)
 */
?>
<div class="student-profile-page">
<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 profile-breadcrumb-icon"></i> <?php echo htmlspecialchars($student['class_name'] ?? 'Class'); ?>
            <i class="fas fa-chevron-right mx-2 profile-breadcrumb-icon"></i> Profile
        </div>
    </div>
</div>

<div class="row">
    <!-- Left Column: Profile Card -->
    <div class="col-md-4 grid-margin stretch-card">
        <div class="card">
            <div class="card-body text-center">
                <div class="mb-4">
                    <img src="<?php echo $profilePic; ?>" alt="profile" class="img-lg rounded-circle mb-3">
                    <h4><?php echo htmlspecialchars($student['name']); ?></h4>
                    <p class="text-muted mb-0">Student</p>
                </div>
                
                <div class="border-top pt-3 text-start">
                    <div class="row mb-2">
                        <div class="col-5 text-muted">Roll No:</div>
                        <div class="col-7 font-weight-bold"><?php echo htmlspecialchars($student['roll_no']); ?></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-5 text-muted">Class:</div>
                        <div class="col-7 font-weight-bold">
                            <?php echo htmlspecialchars($student['class_name']); ?>
                            <?php if (!empty($student['section'])): ?>
                                <span class="text-secondary fw-normal">(Section <?php echo htmlspecialchars($student['section']); ?>)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!empty($student['department_name'])): ?>
                        <div class="row mb-2">
                            <div class="col-5 text-muted">Program:</div>
                            <div class="col-7 font-weight-bold text-primary"><?php echo htmlspecialchars($student['department_name']); ?></div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($student['technology_name'])): ?>
                        <div class="row mb-2">
                            <div class="col-5 text-muted">Technology:</div>
                            <div class="col-7 font-weight-bold text-info"><?php echo htmlspecialchars($student['technology_name']); ?></div>
                        </div>
                    <?php endif; ?>
                    <div class="row mb-2">
                        <div class="col-5 text-muted">Status:</div>
                        <div class="col-7">
                            <?php 
                                $status = strtolower($student['status'] ?? 'active');
                                $badgeClass = 'badge-success';
                                if ($status === 'graduated') $badgeClass = 'badge-info';
                                if ($status === 'suspended' || $status === 'inactive') $badgeClass = 'badge-danger';
                            ?>
                            <span class="badge <?php echo $badgeClass; ?> rounded-pill px-3"><?php echo ucfirst($status); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Right Column: Details & Edit -->
    <div class="col-md-8 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h4 class="card-title">Personal Details</h4>
                
                <?php if ($message && !isset($_GET['ajax'])): ?>
                    <div class="student-profile-toast d-none" data-message="<?php echo htmlspecialchars($message, ENT_QUOTES); ?>" data-type="<?php echo htmlspecialchars($messageType, ENT_QUOTES); ?>"></div>
                <?php endif; ?>

                <form class="forms-sample" id="formStudentProfile" method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Full Name</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['name']); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Father's Name</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars(strip_tags($student['father_name'] ?? '')); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Academic Program</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['department_name'] ?? 'N/A'); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Technology/Branch</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['technology_name'] ?? 'N/A'); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Email</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($display_email); ?>" disabled>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-sm-3 col-form-label">Phone Number</label>
                        <div class="col-sm-9">
                            <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>" disabled>
                            <small class="text-muted">Contact administration to update your mobile number.</small>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary me-2">Save Changes</button>
                        <button type="button" class="btn btn-light js-btn-load-module" data-module="student_overview.php">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/student_profile.js"></script>
</div>
