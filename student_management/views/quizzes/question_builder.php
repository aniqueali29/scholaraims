<?php
/**
 * View Partial: Question Builder & Quiz Configuration Form (Previous UI Restored)
 */
require_once __DIR__ . '/../layout/page_header.php';
?>
<div class="sa-module-page">
    <?php if (!empty($error)): ?>
        <script nonce="<?= CSP_NONCE; ?>">
        if (typeof window.showToast === 'function') {
            window.showToast(<?php echo json_encode($error, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, 'error');
        }
        </script>
    <?php endif; ?>
    <form method="POST" id="quizForm" data-native-submit action="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/create_quiz.php' . ($is_editing_quiz ? '?edit_id=' . intval($quiz_data['id']) : ''), ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <?php if ($is_editing_quiz): ?>
            <input type="hidden" name="edit_quiz_id" value="<?php echo intval($quiz_data['id']); ?>">
        <?php endif; ?>
        
        <?php ob_start(); ?>
            <button type="submit" id="publishQuizButton" class="btn btn-success rounded-pill px-3 px-md-4 py-2 shadow-sm fw-bold d-inline-flex align-items-center justify-content-center text-nowrap">
                <i class="fas fa-check me-2"></i><?php echo $is_editing_quiz ? 'Update Quiz' : 'Publish Quiz'; ?>
            </button>
        <?php $quizBuilderActions = ob_get_clean(); ?>
        <?php renderPageHeader([
            'title' => $is_editing_quiz ? 'Edit Quiz' : 'Create New Quiz',
            'subtitle' => 'Configure quiz details, questions, marks, timing, and assigned students.',
            'actions' => $quizBuilderActions,
            'breadcrumb' => [
                ['html' => '<button type="button" class="btn btn-link text-primary text-decoration-none fw-semibold js-btn-load-module p-0 align-baseline" data-module="quizzes.php"><i class="fas fa-arrow-left me-1"></i> Quizzes</button>'],
                ['label' => $is_editing_quiz ? 'Edit Quiz' : 'Create Quiz'],
            ],
        ]); ?>

        <div class="row g-4">
            <!-- Left Column: Quiz Details Settings -->
            <div class="col-lg-4">
                <div class="glass-panel sticky-top quiz-settings-panel" style="top: 20px;">
                    <h5 class="fw-bold mb-3"><i class="fas fa-cog me-2"></i>Settings</h5>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Quiz Title</label>
                        <input type="text" name="title" class="form-control rounded-pill" value="<?php echo htmlspecialchars($quiz_data['title'] ?? ''); ?>" placeholder="e.g. Weekly Math Test" maxlength="255" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Description</label>
                        <textarea name="description" class="form-control rounded-3" rows="3" placeholder="Instructions/Topics..." maxlength="65535"><?php echo htmlspecialchars($quiz_data['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="mb-3 <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'd-none' : ''; ?>">
                        <label class="form-label small fw-bold text-muted">Program Group / Program</label>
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

                    <div id="quizAudiencePreview" class="quiz-audience-preview mb-3" role="status" aria-live="polite">
                        <i class="fas fa-users" aria-hidden="true"></i>
                        <span>Select a program and class to check recipients.</span>
                    </div>

                    <?php if ($active_session_id > 0): ?>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Grade Event</label>
                        <select name="assessment_event_id" class="form-select rounded-pill" required <?php echo empty($grade_events) ? 'disabled' : ''; ?>>
                            <option value=""><?php echo empty($grade_events) && $is_editing_quiz && empty($quiz_data['assessment_event_id']) ? 'Legacy quiz — not graded' : (empty($grade_events) ? 'Configure grading first' : 'Select grade event'); ?></option>
                            <?php foreach ($grade_events as $event): ?>
                                <option value="<?php echo (int)$event['id']; ?>" <?php echo (int)($quiz_data['assessment_event_id'] ?? 0) === (int)$event['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($event['scheme_name'] . ' · ' . $event['category_name'] . ' · ' . $event['title'] . ' (' . (float)$event['max_marks'] . ' marks)'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text"><?php echo empty($grade_events)
                            ? ($is_editing_quiz && empty($quiz_data['assessment_event_id'])
                                ? 'This existing quiz can be updated without grading. Configure grading to map future quiz scores.'
                                : 'No active grade event exists for this academic session.')
                            : 'Completed, non-disqualified scores publish to this grade event.'; ?></div>
                    </div>
                    <?php endif; ?>

                    <hr class="text-muted opacity-25">
                    
                    <?php 
                        $defaultQuizStart = (new DateTimeImmutable('now'))->modify('+15 minutes');
                        $defaultQuizEnd = $defaultQuizStart->modify('+1 day');
                        $start_date = $quiz_data ? date('Y-m-d', strtotime($quiz_data['start_time'])) : $defaultQuizStart->format('Y-m-d');
                        $start_time_val = $quiz_data ? date('H:i', strtotime($quiz_data['start_time'])) : $defaultQuizStart->format('H:i');
                        $end_date = $quiz_data ? date('Y-m-d', strtotime($quiz_data['end_time'])) : $defaultQuizEnd->format('Y-m-d');
                        $end_time_val = $quiz_data ? date('H:i', strtotime($quiz_data['end_time'])) : $defaultQuizEnd->format('H:i');
                    ?>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label small fw-bold text-muted">Start Date</label>
                            <input type="date" name="start_date" class="form-control rounded-pill" min="<?php echo date('Y-m-d'); ?>" value="<?php echo $start_date; ?>" required>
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
                            <input type="number" name="duration" class="form-control border-start-0 rounded-end-pill" value="<?php echo intval($quiz_data['duration_minutes'] ?? 30); ?>" min="1" max="480" required>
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
                        <a href="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/create_quiz.php?action=download_template', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-info btn-sm rounded-pill flex-grow-1" download="quiz_questions_template.csv">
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

<script nonce="<?= CSP_NONCE; ?>">
(function() {
    let questionCount = 0;
    const container = document.getElementById('questions-container');
    const emptyState = document.getElementById('empty-state');
    const quizSections = <?php echo json_encode($class_sections, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const quizSubjects = <?php echo json_encode($subjects, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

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
        const correct = data ? String(data.correct_option || data.correct || '').trim().toUpperCase() : 'A';

        const html = `
        <div class="question-card" id="q-${qIndex}">
            ${idField}
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-primary mb-0">Question</h6>
                <i class="fas fa-trash-alt remove-btn js-btn-remove-q" data-index="${qIndex}" title="Remove Question" style="cursor: pointer; color: #dc3545;"></i>
            </div>
            
            <div class="mb-3">
                <textarea name="questions[${qIndex}][text]" class="form-control bg-light border-0" rows="2" maxlength="65535" placeholder="Type your question here..." required>${textVal}</textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="A" ${correct === 'A' ? 'checked' : ''} required>
                            <span class="ms-2">A</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][A]" class="form-control rounded-end" placeholder="Option A" value="${optA}" maxlength="255" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="B" ${correct === 'B' ? 'checked' : ''} required>
                            <span class="ms-2">B</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][B]" class="form-control rounded-end" placeholder="Option B" value="${optB}" maxlength="255" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="C" ${correct === 'C' ? 'checked' : ''} required>
                            <span class="ms-2">C</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][C]" class="form-control rounded-end" placeholder="Option C" value="${optC}" maxlength="255" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="input-group option-group">
                        <div class="input-group-text bg-transparent border-0 fw-bold text-muted">
                            <input class="form-check-input mt-0" type="radio" name="questions[${qIndex}][correct]" value="D" ${correct === 'D' ? 'checked' : ''} required>
                            <span class="ms-2">D</span>
                        </div>
                        <input type="text" name="questions[${qIndex}][options][D]" class="form-control rounded-end" placeholder="Option D" value="${optD}" maxlength="255" required>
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

    function parseQuizCsv(text) {
        const records = [];
        let record = [];
        let field = '';
        let quoted = false;
        for (let i = 0; i < text.length; i++) {
            const char = text[i];
            if (quoted) {
                if (char === '"' && text[i + 1] === '"') {
                    field += '"';
                    i++;
                } else if (char === '"') {
                    quoted = false;
                } else {
                    field += char;
                }
            } else if (char === '"') {
                quoted = true;
            } else if (char === ',') {
                record.push(field);
                field = '';
            } else if (char === '\n') {
                record.push(field);
                records.push(record);
                record = [];
                field = '';
            } else if (char !== '\r') {
                field += char;
            }
        }
        if (quoted) throw new Error('The CSV contains an unclosed quoted field.');
        if (field !== '' || record.length > 0) {
            record.push(field);
            records.push(record);
        }
        return records;
    }

    document.getElementById('csvFileInputHidden')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function(evt) {
            const text = evt.target.result;
            let rows;
            try {
                rows = parseQuizCsv(text);
            } catch (error) {
                if (typeof window.showToast === 'function') window.showToast(error.message || 'The CSV could not be parsed.', 'error');
                return;
            }
            let count = 0;

            for (let i = 1; i < rows.length; i++) {
                const cols = rows[i];
                if (!cols.some(value => String(value).trim() !== '')) continue;
                if (cols.length >= 6) {
                    count++;
                    const qData = {
                        id: 0,
                        question_text: String(cols[0]).trim(),
                        option_a: String(cols[1]).trim(),
                        option_b: String(cols[2]).trim(),
                        option_c: String(cols[3]).trim(),
                        option_d: String(cols[4]).trim(),
                        correct_option: String(cols[5]).trim().toUpperCase(),
                        marks: cols[6] ? parseInt(String(cols[6]).trim(), 10) : 1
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

    const classSelect = document.getElementById('classSelect');
    const sectionSelect = document.getElementById('sectionSelect');
    const subjectSelect = document.getElementById('subjectSelect');
    const deptTechSelect = document.getElementById('deptTechSelect') || document.getElementById('deptTechSelectHidden');
    const publishButton = document.getElementById('publishQuizButton');
    const normalize = value => String(value || '').replace(/^Class\s+/i, '').trim().toLowerCase();

    function audienceParts() {
        const [departmentId = '', technologyId = ''] = String(deptTechSelect?.value || '').split('_');
        return { departmentId, technologyId };
    }

    function loadQuizSections(selected = '') {
        const { departmentId, technologyId } = audienceParts();
        const sections = [...new Set(quizSections.filter(item => {
            return normalize(item.class_name) === normalize(classSelect?.value)
                && (!departmentId || Number(item.department_id) === Number(departmentId))
                && (!technologyId || Number(item.technology_id) === Number(technologyId));
        }).map(item => item.section).filter(Boolean))];
        sectionSelect.replaceChildren(new Option('All Sections', ''));
        sections.forEach(section => sectionSelect.add(new Option(`Section ${section}`, section, false, section === selected)));
    }

    function loadQuizSubjects(selected = '') {
        const { technologyId } = audienceParts();
        const section = sectionSelect?.value || '';
        const matches = quizSubjects.filter(subject => {
            return normalize(subject.class_name) === normalize(classSelect?.value)
                && (!technologyId || !subject.technology_id || Number(subject.technology_id) === Number(technologyId))
                && (!section || !subject.section || normalize(subject.section) === normalize(section));
        });
        subjectSelect.replaceChildren(new Option(classSelect?.value ? 'Select Subject' : 'Select Class First', ''));
        matches.forEach(subject => subjectSelect.add(new Option(subject.subject_name, subject.id, false, Number(subject.id) === Number(selected))));
    }

    let audienceTimer = null;
    function queueQuizAudiencePreview() {
        clearTimeout(audienceTimer);
        audienceTimer = setTimeout(updateQuizAudiencePreview, 180);
    }

    async function updateQuizAudiencePreview() {
        const preview = document.getElementById('quizAudiencePreview');
        if (!preview || !publishButton) return;
        const data = new FormData(document.getElementById('quizForm'));
        data.set('action', 'preview_quiz_audience');
        for (const key of [...data.keys()]) if (key.startsWith('questions[')) data.delete(key);
        preview.classList.remove('is-valid', 'is-invalid');
        preview.querySelector('span').textContent = 'Checking selected audience...';
        try {
            const response = await fetch('create_quiz.php?ajax=1', { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const result = await response.json();
            preview.classList.add(result.success ? 'is-valid' : 'is-invalid');
            preview.querySelector('span').textContent = result.success
                ? `${result.count} active student${Number(result.count) === 1 ? '' : 's'} will receive this quiz.`
                : (result.message || 'No active students match this quiz audience.');
            publishButton.disabled = !result.success;
        } catch (error) {
            preview.classList.add('is-invalid');
            preview.querySelector('span').textContent = 'Could not verify the audience. Please try again.';
            publishButton.disabled = true;
        }
    }

    classSelect?.addEventListener('change', function() {
        loadQuizSections();
        loadQuizSubjects();
        queueQuizAudiencePreview();
    });
    deptTechSelect?.addEventListener('change', function() {
        loadQuizSections();
        loadQuizSubjects();
        queueQuizAudiencePreview();
    });
    sectionSelect?.addEventListener('change', function() {
        loadQuizSubjects();
        queueQuizAudiencePreview();
    });
    document.getElementById('quizForm')?.addEventListener('submit', function(event) {
        if (this.checkValidity() && publishButton) {
            const questions = Array.from(container.querySelectorAll('.question-card')).map(card => ({
                id: Number(card.querySelector('input[type="hidden"][name$="[id]"]')?.value || 0),
                text: card.querySelector('textarea[name$="[text]"]')?.value || '',
                options: {
                    A: card.querySelector('input[name$="[options][A]"]')?.value || '',
                    B: card.querySelector('input[name$="[options][B]"]')?.value || '',
                    C: card.querySelector('input[name$="[options][C]"]')?.value || '',
                    D: card.querySelector('input[name$="[options][D]"]')?.value || ''
                },
                correct: card.querySelector('input[type="radio"][name$="[correct]"]:checked')?.value || '',
                marks: Number(card.querySelector('input[name$="[marks]"]')?.value || 0)
            }));
            let payload = this.querySelector('input[name="questions_json"]');
            if (!payload) {
                payload = document.createElement('input');
                payload.type = 'hidden';
                payload.name = 'questions_json';
                this.appendChild(payload);
            }
            payload.value = JSON.stringify(questions);
            this.querySelectorAll('[name^="questions["]').forEach(field => { field.disabled = true; });
            // This write uses the controller's native 303 response. Do not let the
            // shell's delegated AJAX handler race the browser navigation.
            event.stopPropagation();
            publishButton.disabled = true;
            publishButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Publishing...';
        }
    });

    loadQuizSections(<?php echo json_encode($quiz_data['section'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
    loadQuizSubjects(<?php echo json_encode($quiz_data['subject_id'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
    queueQuizAudiencePreview();

    // Initial populate if edit mode
    <?php if (!empty($existing_questions)): ?>
        const existingData = <?php echo json_encode($existing_questions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        existingData.forEach(q => window.addQuestionCard(q));
    <?php else: ?>
        window.addQuestionCard();
    <?php endif; ?>

})();
</script>
