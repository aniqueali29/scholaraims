<?php
/**
 * View Partial: Question Builder & Quiz Configuration Form (Previous UI Restored)
 */
?>
<div class="container mt-5 pt-4 mb-5">
    <form method="POST" id="quizForm" action="create_quiz.php">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <?php if ($quiz_data): ?>
            <input type="hidden" name="edit_quiz_id" value="<?php echo intval($quiz_data['id']); ?>">
        <?php endif; ?>
        
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
            <div>
                <h2 class="fw-bold text-primary mb-0"><?php echo $quiz_data ? 'Edit Quiz' : 'Create New Quiz'; ?></h2>
            </div>
            <div class="d-grid gap-2 d-sm-flex">
                <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm fw-bold d-flex align-items-center justify-content-center">
                    <i class="fas fa-check me-2"></i><?php echo $quiz_data ? 'Update Quiz' : 'Publish Quiz'; ?>
                </button>
                <a href="#" class="btn-header-outline shadow-sm justify-content-center text-nowrap js-btn-load-module" data-module="quizzes.php" onclick="if(typeof loadModule==='function'){loadModule('quizzes.php');return false;}">
                    <i class="fas fa-arrow-left me-1"></i> Back to Quizzes
                </a>
            </div>
        </div>

        <div class="row g-4">
            <!-- Left Column: Quiz Details Settings -->
            <div class="col-lg-4">
                <div class="glass-panel sticky-top quiz-settings-panel" style="top: 20px;">
                    <h5 class="fw-bold mb-3"><i class="fas fa-cog me-2"></i>Settings</h5>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Quiz Title</label>
                        <input type="text" name="title" class="form-control rounded-pill" value="<?php echo htmlspecialchars($quiz_data['title'] ?? ''); ?>" placeholder="e.g. Weekly Math Test" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Description</label>
                        <textarea name="description" class="form-control rounded-3" rows="3" placeholder="Instructions/Topics..."><?php echo htmlspecialchars($quiz_data['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="mb-3 <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'd-none' : ''; ?>">
                        <label class="form-label small fw-bold text-muted">Department / Program</label>
                        <select name="dept_tech" id="deptTechSelect" class="form-select rounded-pill" <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? '' : 'required'; ?>>
                            <option value="">Select Dept/Prog</option>
                            <?php 
                            $current_dt = ($quiz_data['department_id'] ?? '') . '_' . ($quiz_data['technology_id'] ?? '');
                            foreach ($departments as $dept): 
                                if ($is_restricted_role) {
                                    $has_prog = false;
                                    foreach ($dept['programs'] as $prog) {
                                        if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                                    }
                                    if (!$has_prog) continue;
                                }
                            ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <?php if (!$is_restricted_role): ?>
                                        <option value="<?php echo $dept['id']; ?>_" <?php echo ($current_dt == $dept['id'].'_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($dept['programs'] as $prog): 
                                        if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                                    ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($current_dt == $dept['id'].'_'.$prog['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($prog['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                        <input type="hidden" name="dept_tech" id="deptTechSelectHidden" value="<?php echo (int)($_SESSION['department_id'] ?? 0) . '_' . ($user_tech_ids[0] ?? 0); ?>">
                    <?php endif; ?>

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted">Class</label>
                            <select name="class_name" id="classSelect" class="form-select rounded-pill" required>
                                <option value="">Select</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo ($quiz_data && $quiz_data['class_name'] === $c) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted">Section</label>
                            <select name="section" class="form-select rounded-pill" id="sectionSelect">
                                <option value="">All Sections</option>
                                <?php if ($quiz_data && !empty($quiz_data['section'])): ?>
                                    <option value="<?php echo htmlspecialchars($quiz_data['section']); ?>" selected><?php echo htmlspecialchars($quiz_data['section']); ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted">Subject</label>
                            <select name="subject_id" class="form-select rounded-pill" id="subjectSelect" required>
                                <option value="">Select Subject</option>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?php echo $s['id']; ?>" <?php echo (intval($quiz_data['subject_id'] ?? 0) === intval($s['id'])) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($s['subject_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <hr class="text-muted opacity-25">
                    
                    <?php 
                        $start_date = $quiz_data ? date('Y-m-d', strtotime($quiz_data['start_time'])) : date('Y-m-d');
                        $start_time_val = $quiz_data ? date('H:i', strtotime($quiz_data['start_time'])) : '09:00';
                        $end_date = $quiz_data ? date('Y-m-d', strtotime($quiz_data['end_time'])) : date('Y-m-d');
                        $end_time_val = $quiz_data ? date('H:i', strtotime($quiz_data['end_time'])) : '17:00';
                    ?>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label small fw-bold text-muted">Start Date</label>
                            <input type="date" name="start_date" class="form-control rounded-pill" value="<?php echo $start_date; ?>" required>
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-bold text-muted">Time</label>
                            <input type="time" name="start_time" class="form-control rounded-pill" value="<?php echo $start_time_val; ?>" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label small fw-bold text-muted">End Date</label>
                            <input type="date" name="end_date" class="form-control rounded-pill" value="<?php echo $end_date; ?>" required>
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-bold text-muted">Time</label>
                            <input type="time" name="end_time" class="form-control rounded-pill" value="<?php echo $end_time_val; ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Duration (Minutes)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 rounded-start-pill ps-3"><i class="fas fa-stopwatch text-muted"></i></span>
                            <input type="number" name="duration" class="form-control border-start-0 rounded-end-pill" value="<?php echo intval($quiz_data['duration_minutes'] ?? 30); ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Passing Percentage (%)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 rounded-start-pill ps-3"><i class="fas fa-percent text-muted"></i></span>
                            <input type="number" name="passing_percentage" class="form-control border-start-0 rounded-end-pill" value="<?php echo intval($quiz_data['passing_percentage'] ?? 50); ?>" min="1" max="100" required>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Questions Builder -->
            <div class="col-lg-8">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
                    <h5 class="fw-bold mb-0 text-primary">Questions Builder</h5>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="create_quiz.php?action=download_template" class="btn btn-outline-info btn-sm rounded-pill flex-grow-1" target="_blank">
                            <i class="fas fa-file-csv me-1"></i> Template
                        </a>
                        <button type="button" class="btn btn-primary btn-sm rounded-pill shadow-sm flex-grow-1" id="btnImportCsvTrigger">
                            <i class="fas fa-file-upload me-1"></i> Import CSV
                        </button>
                        <input type="file" id="csvFileInputHidden" style="display: none;" accept=".csv">
                    </div>
                </div>

                <div id="questions-container">
                    <div class="text-center py-5 glass-panel mb-4" id="empty-state" style="<?php echo !empty($existing_questions) ? 'display: none;' : ''; ?>">
                        <i class="fas fa-laptop-code fa-3x text-muted opacity-25 mb-3"></i>
                        <h5 class="text-muted">No questions added yet</h5>
                        <p class="text-muted small">Start adding questions to build your quiz.</p>
                    </div>
                </div>

                <button type="button" class="btn btn-outline-primary rounded-pill w-100 py-3 border-2 border-dashed mb-4" id="btnAddQuestionCard">
                    <i class="fas fa-plus-circle me-2"></i>Add Question
                </button>
            </div>
        </div>
    </form>
</div>

<script>
(function() {
    let questionCount = 0;
    const container = document.getElementById('questions-container');
    const emptyState = document.getElementById('empty-state');

    function escapeHTML(str) {
        return String(str || '').replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
        });
    }

    function reindexQuestions() {
        const cards = container.getElementsByClassName('question-card');
        for (let i = 0; i < cards.length; i++) {
            const card = cards[i];
            const heading = card.querySelector('h6.text-primary');
            if (heading) {
                heading.textContent = `Question ${i + 1}`;
            }
        }
    }

    window.addQuestionCard = function(data = null) {
        if (emptyState) emptyState.style.display = 'none';
        
        const qIndex = questionCount++;
        const idField = data && data.id ? `<input type="hidden" name="questions[${qIndex}][id]" value="${Number(data.id) || 0}">` : '';
        const textVal = escapeHTML(data ? (data.question_text || data.text) : '');
        const optA = escapeHTML(data ? (data.option_a || data.options?.A) : '');
        const optB = escapeHTML(data ? (data.option_b || data.options?.B) : '');
        const optC = escapeHTML(data ? (data.option_c || data.options?.C) : '');
        const optD = escapeHTML(data ? (data.option_d || data.options?.D) : '');
        const marks = Number(data ? data.marks : 1) || 1;
        const correct = (data ? (data.correct_option || data.correct) : 'A') || 'A';

        const html = `
        <div class="question-card" id="q-${qIndex}">
            ${idField}
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-primary mb-0">Question</h6>
                <i class="fas fa-trash-alt remove-btn js-btn-remove-q" data-index="${qIndex}" title="Remove Question" style="cursor: pointer; color: #dc3545;"></i>
            </div>
            
            <div class="mb-3">
                <textarea name="questions[${qIndex}][text]" class="form-control bg-light border-0" rows="2" placeholder="Type your question here..." required>${textVal}</textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="A" ${correct === 'A' ? 'checked' : ''} required>
                            <span class="ms-2">A</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][A]" class="form-control rounded-end" placeholder="Option A" value="${optA}" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="B" ${correct === 'B' ? 'checked' : ''} required>
                            <span class="ms-2">B</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][B]" class="form-control rounded-end" placeholder="Option B" value="${optB}" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="C" ${correct === 'C' ? 'checked' : ''} required>
                            <span class="ms-2">C</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][C]" class="form-control rounded-end" placeholder="Option C" value="${optC}" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="D" ${correct === 'D' ? 'checked' : ''} required>
                            <span class="ms-2">D</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][D]" class="form-control rounded-end" placeholder="Option D" value="${optD}" required>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end align-items-center">
                <label class="small fw-bold text-muted me-2">Marks:</label>
                <input type="number" name="questions[${qIndex}][marks]" class="form-control form-control-sm text-center rounded-pill" style="width: 70px;" value="${marks}" min="1" max="50" required>
            </div>
        </div>
        `;
        
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = html.trim();
        container.appendChild(tempDiv.firstChild);
        reindexQuestions();
    };

    // Add Button Event
    document.getElementById('btnAddQuestionCard')?.addEventListener('click', function() {
        window.addQuestionCard();
    });

    // Remove Question Delegation
    document.addEventListener('click', function(e) {
        const removeBtn = e.target.closest('.js-btn-remove-q');
        if (removeBtn) {
            const index = removeBtn.dataset.index;
            const el = document.getElementById('q-' + index);
            if (el) {
                el.remove();
                reindexQuestions();
                const cards = container.getElementsByClassName('question-card');
                if (cards.length === 0 && emptyState) {
                    emptyState.style.display = 'block';
                }
            }
        }
    });

    // CSV Trigger & Parse
    document.getElementById('btnImportCsvTrigger')?.addEventListener('click', () => {
        document.getElementById('csvFileInputHidden')?.click();
    });

    document.getElementById('csvFileInputHidden')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function(evt) {
            const text = evt.target.result;
            const rows = text.split(/\r\n|\n/);
            let count = 0;

            for (let i = 1; i < rows.length; i++) {
                const row = rows[i].trim();
                if (!row) continue;
                
                const cols = row.match(/(".*?"|[^",]+)(?=\s*,|\s*$)/g) || row.split(',');
                if (cols.length >= 6) {
                    count++;
                    const qData = {
                        id: 0,
                        question_text: cols[0].replace(/^"|"$/g, '').trim(),
                        option_a: cols[1].replace(/^"|"$/g, '').trim(),
                        option_b: cols[2].replace(/^"|"$/g, '').trim(),
                        option_c: cols[3].replace(/^"|"$/g, '').trim(),
                        option_d: cols[4].replace(/^"|"$/g, '').trim(),
                        correct_option: (cols[5].replace(/^"|"$/g, '').trim().toUpperCase() || 'A'),
                        marks: cols[6] ? parseInt(cols[6].replace(/^"|"$/g, '').trim(), 10) : 1
                    };
                    window.addQuestionCard(qData);
                }
            }

            if (count > 0 && typeof window.showToast === 'function') {
                window.showToast(`Imported ${count} questions successfully!`, 'success');
            }
        };
        reader.readAsText(file);
    });

    // Initial populate if edit mode
    <?php if (!empty($existing_questions)): ?>
        const existingData = <?php echo json_encode($existing_questions); ?>;
        existingData.forEach(q => window.addQuestionCard(q));
    <?php else: ?>
        window.addQuestionCard();
    <?php endif; ?>

})();
</script>
