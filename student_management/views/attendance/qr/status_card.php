    <div class="card">
        <?php if (isset($success)): ?>
            <div class="success-header">
                <div class="icon-box"><i class="fas fa-check-circle"></i></div>
                <h4 class="mb-0 fw-bold">Success!</h4>
            </div>
            <div class="card-body p-4 text-center">
                <p class="fs-5 text-muted mb-4"><?php echo htmlspecialchars($success); ?></p>
                <a href="student_portal.php" class="btn btn-success rounded-pill w-100 py-2 fw-bold">Go to Dashboard</a>
            </div>
            <script nonce="<?= CSP_NONCE ?>">
                // Auto-redirect after 3 seconds
                setTimeout(function() { window.location.href = 'student_portal.php'; }, 3000);
            </script>
        <?php else: ?>
            <div class="error-header">
                <div class="icon-box"><i class="fas fa-times-circle"></i></div>
                <h4 class="mb-0 fw-bold">Failed</h4>
            </div>
            <div class="card-body p-4 text-center">
                <p class="fs-5 text-muted mb-4"><?php echo htmlspecialchars($error); ?></p>
                <a href="student_portal.php" class="btn btn-outline-danger rounded-pill w-100 py-2 fw-bold">Return to Dashboard</a>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>
