<div class="d-flex justify-content-between align-items-center mb-4">
    <ul class="nav nav-pills custom-pills" id="quizTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active rounded-pill px-4 py-2 fw-semibold" id="available-tab" data-bs-toggle="pill" data-bs-target="#available-pane" type="button" role="tab">
                <i class="fas fa-tasks me-2"></i>Available Quizzes (<?php echo count($available_quizzes); ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link rounded-pill px-4 py-2 fw-semibold" id="history-tab" data-bs-toggle="pill" data-bs-target="#history-pane" type="button" role="tab">
                <i class="fas fa-history me-2"></i>My History (<?php echo count($completed_quizzes); ?>)
            </button>
        </li>
    </ul>
</div>
