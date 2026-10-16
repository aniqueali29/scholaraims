<div class="welcome-card">
    <div class="row align-items-center"><div class="col-md-8">
        <h1>Hello, <?php echo htmlspecialchars($student['name'] ?? 'Student'); ?>!</h1>
        <?php if (isStudentPortalModuleEnabled('online_classes', $institution) && !empty($overview['online_classes'])): ?>
            <p>You have <strong><?php echo count($overview['online_classes']); ?></strong> online classes scheduled for today. Don't miss out!</p>
        <?php else: ?><p>Your next class is starting soon. Ready to learn something new today?</p><?php endif; ?>
        <?php if (isStudentPortalModuleEnabled('timetable', $institution)): ?>
            <button class="btn btn-hero js-btn-load-module" data-module="student_timetables.php">View Schedule</button>
        <?php endif; ?>
    </div></div>
</div>
