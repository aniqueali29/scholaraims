/**
 * ScholarAIMS - Exam & Sessional Marks Interactive Controller
 * Handles roster loading, real-time client-side calculation preview,
 * batch mark saving, status management, and policy updates.
 */

(function () {
    'use strict';

    // State management
    var currentPolicy = null;
    var currentSubject = null;
    var currentSessionId = 0;
    var rosterData = [];
    var activeStatusFilter = 'all';

    // DOM Elements
    var selectSession = document.getElementById('selectSession');
    var selectSubject = document.getElementById('selectSubject');
    var selectPolicy = document.getElementById('selectPolicy');
    var inputSearch = document.getElementById('inputRosterSearch');
    var marksTableBody = document.getElementById('marksTableBody');
    var btnSaveAll = document.getElementById('btnSaveAllMarks');
    var btnSaveBottom = document.getElementById('btnSaveBottom');
    var btnTableSave = document.getElementById('btnTableSaveAll');
    var btnExportCsv = document.getElementById('btnExportCsv');
    var btnOpenPolicy = document.getElementById('btnOpenPolicyModal');
    var formPolicy = document.getElementById('formExamPolicy');
    var policyPresetSelect = document.getElementById('policyPresetSelect');
    var btnAddClearanceRule = document.getElementById('btnAddClearanceRule');
    var clearanceRulesContainer = document.getElementById('clearanceRulesContainer');
    var formWithhold = document.getElementById('formWithholdResult');

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        var input = document.querySelector('input[name="csrf_token"]');
        return input ? input.value : '';
    }

    function notify(msg, type) {
        if (typeof showToast === 'function') {
            showToast(msg, type || 'success');
        } else {
            console.log('[' + (type || 'info') + '] ' + msg);
        }
    }

    function init() {
        if (!selectSubject) return;

        // Clean any previously bound listeners on persistent body
        bindGlobalEvents();

        // Check if session and subject are pre-selected
        if (selectSession && selectSession.value) {
            currentSessionId = parseInt(selectSession.value, 10);
        }

        if (selectSubject && selectSubject.value) {
            loadRoster();
        }
    }

    function bindGlobalEvents() {
        if (selectSession) {
            selectSession.addEventListener('change', function () {
                currentSessionId = parseInt(this.value, 10);
                if (selectSubject && selectSubject.value) {
                    loadRoster();
                }
            });
        }

        if (selectSubject) {
            selectSubject.addEventListener('change', function () {
                loadRoster();
            });
        }

        if (selectPolicy) {
            selectPolicy.addEventListener('change', function () {
                if (selectSubject && selectSubject.value) {
                    loadRoster();
                }
            });
        }

        if (inputSearch) {
            inputSearch.addEventListener('input', function () {
                applyFilters();
            });
        }

        // Status Filter Pills
        var filterPills = document.querySelectorAll('.status-filter-pill');
        filterPills.forEach(function (pill) {
            pill.addEventListener('click', function () {
                filterPills.forEach(function (p) { p.classList.remove('active'); });
                this.classList.add('active');
                activeStatusFilter = this.getAttribute('data-status') || 'all';
                applyFilters();
            });
        });

        // Save All Marks buttons
        [btnSaveAll, btnSaveBottom, btnTableSave].forEach(function (btn) {
            if (btn) {
                btn.addEventListener('click', saveMarks);
            }
        });

        // Open Policy Modal
        if (btnOpenPolicy) {
            btnOpenPolicy.addEventListener('click', function () {
                populatePolicyModal(currentPolicy);
                var modalEl = document.getElementById('modalExamPolicy');
                if (modalEl && window.bootstrap) {
                    var modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    modal.show();
                }
            });
        }

        // Policy Preset Selector
        if (policyPresetSelect) {
            policyPresetSelect.addEventListener('change', function () {
                applyPolicyPreset(this.value);
            });
        }

        if (btnAddClearanceRule) {
            btnAddClearanceRule.addEventListener('click', function () {
                addClearanceRuleRow({});
            });
        }
        if (clearanceRulesContainer) {
            clearanceRulesContainer.addEventListener('click', function (event) {
                var removeButton = event.target.closest('[data-remove-clearance-rule]');
                if (removeButton) {
                    removeButton.closest('.clearance-rule-row').remove();
                }
            });
        }

        // Form Policy Submit
        if (formPolicy) {
            formPolicy.addEventListener('submit', function (e) {
                e.preventDefault();
                submitPolicyForm();
            });
        }

        // Form Withhold Submit
        if (formWithhold) {
            formWithhold.addEventListener('submit', function (e) {
                e.preventDefault();
                submitWithholdForm();
            });
        }

        // Export CSV
        if (btnExportCsv) {
            btnExportCsv.addEventListener('click', exportCsv);
        }

        // Marks Table Live Input Delegation
        if (marksTableBody) {
            marksTableBody.addEventListener('input', function (e) {
                if (e.target.classList.contains('mark-input')) {
                    e.target.classList.add('changed');
                    var tr = e.target.closest('tr');
                    if (tr) {
                        recalculateRow(tr);
                        updateKpisFromDom();
                    }
                }
            });

            marksTableBody.addEventListener('click', function (e) {
                var target = e.target;
                // Toggle Absent
                var btnAbsent = target.closest('.btn-toggle-absent');
                if (btnAbsent) {
                    var tr = btnAbsent.closest('tr');
                    toggleAbsent(tr);
                    return;
                }

                // Withhold Result
                var btnWithhold = target.closest('.btn-withhold-result');
                if (btnWithhold) {
                    var tr = btnWithhold.closest('tr');
                    openWithholdModal(tr);
                    return;
                }

                // Release Withheld
                var btnRelease = target.closest('.btn-release-withheld');
                if (btnRelease) {
                    var tr = btnRelease.closest('tr');
                    releaseWithheld(tr);
                    return;
                }

                // Clear marks
                var btnClear = target.closest('.btn-clear-marks');
                if (btnClear) {
                    var tr = btnClear.closest('tr');
                    clearRowMarks(tr);
                    return;
                }
            });
        }
    }

    function loadRoster() {
        var subjectId = selectSubject ? selectSubject.value : '';
        if (!subjectId) {
            if (marksTableBody) {
                marksTableBody.innerHTML = '<tr id="emptyRowPlaceholder"><td colspan="12" class="text-center py-5 text-muted"><i class="ti ti-file-analytics fs-1 d-block mb-2 opacity-50"></i>Please choose an Academic Session and Subject above to load the student roster.</td></tr>';
            }
            return;
        }

        var policyId = selectPolicy ? selectPolicy.value : '';
        var sessionId = selectSession ? selectSession.value : '';

        // Show loading state
        if (marksTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.showMarksRosterRows(marksTableBody);
        else if (marksTableBody && window.SASkeleton) window.SASkeleton.showRows(marksTableBody, 12, 'Loading student roster and examination records', 6);

        var url = 'exam_results_ajax.php?action=get_roster&session_id=' + encodeURIComponent(sessionId) +
            '&subject_id=' + encodeURIComponent(subjectId) +
            '&policy_id=' + encodeURIComponent(policyId);

        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (marksTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideMarksRosterRows(marksTableBody);
            else if (marksTableBody && window.SASkeleton) window.SASkeleton.hideRows(marksTableBody);
            if (!data.success) {
                notify(data.message || 'Failed to load roster', 'error');
                if (marksTableBody) {
                    marksTableBody.innerHTML = '<tr><td colspan="12" class="text-center py-4 text-danger">' + (data.message || 'Error loading roster') + '</td></tr>';
                }
                return;
            }

            currentPolicy = data.policy;
            currentSubject = data.subject;
            rosterData = data.students || [];

            updateTableHeaders();
            renderRosterRows();
            updateKpisFromDom();
        })
        .catch(function (err) {
            console.error(err);
            if (marksTableBody && window.SAOperationalLoaders) window.SAOperationalLoaders.hideMarksRosterRows(marksTableBody);
            else if (marksTableBody && window.SASkeleton) window.SASkeleton.hideRows(marksTableBody);
            if (marksTableBody) {
                marksTableBody.innerHTML = '<tr><td colspan="12" class="text-center py-4 text-danger">Network error loading subject roster.</td></tr>';
            }
            notify('Network error loading subject roster', 'error');
        });
    }

    function updateTableHeaders() {
        if (!currentPolicy || !currentPolicy.components) return;

        var headerSubjName = document.getElementById('tableHeaderSubjectName');
        if (headerSubjName && currentSubject) {
            headerSubjName.innerHTML = '<span>' + escapeHtml(currentSubject.subject_name) + '</span> ' +
                (currentSubject.code ? '<span class="badge bg-light text-dark border">' + escapeHtml(currentSubject.code) + '</span>' : '') +
                (currentSubject.class_name ? '<span class="text-muted small fw-normal">(' + escapeHtml(currentSubject.class_name) + ')</span>' : '');
        }

        var lblPolicyName = document.getElementById('lblCurrentPolicyName');
        var lblPassPct = document.getElementById('lblCurrentPassPct');
        var lblGraceLimit = document.getElementById('lblCurrentGraceLimit');
        if (lblPolicyName) lblPolicyName.textContent = currentPolicy.name;
        if (lblPassPct) lblPassPct.textContent = parseFloat(currentPolicy.pass_percentage).toFixed(1) + '%';
        if (lblGraceLimit) lblGraceLimit.textContent = parseFloat(currentPolicy.grace_marks_limit).toFixed(1) + ' marks';

        // Update Legend
        var legendEl = document.getElementById('legendComponentsList');
        if (legendEl && currentPolicy.components) {
            var badges = currentPolicy.components.map(function (c) {
                return '<span class="badge bg-primary-subtle text-primary me-1">' +
                    escapeHtml(c.label) + ' (' + parseFloat(c.weight_percentage).toFixed(0) + '%)' +
                    '</span>';
            });
            legendEl.innerHTML = badges.join(' ');
        }

        // Update Column Headers for first 2 components
        var th1 = document.getElementById('thComp1');
        var th2 = document.getElementById('thComp2');
        var comps = currentPolicy.components;

        if (th1 && comps[0]) {
            th1.innerHTML = escapeHtml(comps[0].label) + '<br><small class="text-muted fw-normal">(Max ' +
                parseFloat(comps[0].max_marks).toFixed(0) + ' &bull; ' +
                parseFloat(comps[0].weight_percentage).toFixed(0) + '%)</small>';
        }
        if (th2 && comps[1]) {
            th2.innerHTML = escapeHtml(comps[1].label) + '<br><small class="text-muted fw-normal">(Max ' +
                parseFloat(comps[1].max_marks).toFixed(0) + ' &bull; ' +
                parseFloat(comps[1].weight_percentage).toFixed(0) + '%)</small>';
        }
    }

    function renderRosterRows() {
        if (!marksTableBody) return;
        if (!rosterData || rosterData.length === 0) {
            marksTableBody.innerHTML = '<tr><td colspan="12" class="text-center py-5 text-muted"><i class="ti ti-users-off fs-1 d-block mb-2 opacity-50"></i>No active enrolled students found for this subject and session.</td></tr>';
            updateShowingBadge(0);
            return;
        }

        var comps = (currentPolicy && currentPolicy.components) ? currentPolicy.components : [];
        var comp1Key = comps[0] ? comps[0].component_key : 'sessional';
        var comp2Key = comps[1] ? comps[1].component_key : 'board';
        var comp1Max = comps[0] ? parseFloat(comps[0].max_marks) : 100;
        var comp2Max = comps[1] ? parseFloat(comps[1].max_marks) : 100;

        var html = '';
        rosterData.forEach(function (s, idx) {
            var compMarks = s.component_marks_decoded || {};
            var val1 = compMarks[comp1Key] !== undefined ? compMarks[comp1Key] : (s.sessional_marks !== null ? s.sessional_marks : '');
            var val2 = compMarks[comp2Key] !== undefined ? compMarks[comp2Key] : (s.board_marks !== null ? s.board_marks : '');

            var isAbsent = parseInt(s.is_absent, 10) === 1;
            var isWithheld = parseInt(s.is_withheld, 10) === 1;
            var status = s.status || 'not_entered';
            var rowClass = isAbsent ? 'row-absent' : (isWithheld ? 'row-withheld' : '');

            var weightedPct = s.weighted_percentage !== null ? parseFloat(s.weighted_percentage).toFixed(2) + '%' : '--';
            var graceMarks = parseFloat(s.grace_marks || 0);
            var graceBadge = graceMarks > 0 ? '<span class="badge bg-warning-subtle text-warning">+' + graceMarks.toFixed(1) + '</span>' : '<span class="text-muted">0</span>';
            var finalPct = s.final_percentage !== null ? parseFloat(s.final_percentage).toFixed(2) + '%' : '--';
            var grade = s.grade || '--';

            html += '<tr class="' + rowClass + '" data-student-id="' + s.student_id + '" data-result-id="' + (s.result_id || '') + '" data-status="' + status + '">';
            html += '<td class="text-center text-muted small">' + (idx + 1) + '</td>';
            html += '<td class="fw-semibold font-monospace small">' + escapeHtml(s.roll_no || '--') + '</td>';
            html += '<td>';
            html += '<div class="fw-bold text-dark">' + escapeHtml(s.student_name) + '</div>';
            if (s.father_name) {
                html += '<div class="text-muted fs-7">S/D/O ' + escapeHtml(s.father_name) + '</div>';
            }
            if (isWithheld && s.withheld_reason) {
                html += '<div class="text-danger fs-7 mt-1"><i class="ti ti-lock me-1"></i>' + escapeHtml(s.withheld_reason) + '</div>';
            }
            html += '</td>';

            // Component 1 Input
            html += '<td class="text-center">';
            html += '<input type="number" class="form-control form-control-sm mark-input comp-input-1" ' +
                'data-comp-key="' + escapeHtml(comp1Key) + '" ' +
                'min="0" max="' + comp1Max + '" step="0.5" ' +
                'value="' + (val1 !== '' ? val1 : '') + '" ' +
                (isAbsent ? 'disabled' : '') + ' placeholder="--">';
            html += '</td>';

            // Component 2 Input
            html += '<td class="text-center">';
            html += '<input type="number" class="form-control form-control-sm mark-input comp-input-2" ' +
                'data-comp-key="' + escapeHtml(comp2Key) + '" ' +
                'min="0" max="' + comp2Max + '" step="0.5" ' +
                'value="' + (val2 !== '' ? val2 : '') + '" ' +
                (isAbsent ? 'disabled' : '') + ' placeholder="--">';
            html += '</td>';

            // Weighted Percentage
            html += '<td class="text-center col-weighted fw-medium">' + weightedPct + '</td>';

            // Grace
            html += '<td class="text-center col-grace">' + graceBadge + '</td>';

            // Final Percentage
            html += '<td class="text-center col-final fw-bold">' + finalPct + '</td>';

            // Grade
            html += '<td class="text-center col-grade">' + getGradeBadgeHtml(grade) + '</td>';

            // Status
            html += '<td class="text-center col-status">' + getStatusBadgeHtml(status) + '</td>';

            // Remarks
            html += '<td><input type="text" class="form-control form-control-sm remarks-input" value="' + escapeHtml(s.remarks || '') + '" placeholder="Notes..."></td>';

            // Actions Dropdown
            html += '<td class="text-center">';
            html += '<div class="dropdown">';
            html += '<button class="btn btn-sm btn-light border p-1" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-dots-vertical"></i></button>';
            html += '<ul class="dropdown-menu dropdown-menu-end shadow-sm">';
            if (isAbsent) {
                html += '<li><button class="dropdown-item btn-toggle-absent text-success" type="button"><i class="ti ti-user-check me-2"></i>Mark Present</button></li>';
            } else {
                html += '<li><button class="dropdown-item btn-toggle-absent text-secondary" type="button"><i class="ti ti-user-x me-2"></i>Mark Absent</button></li>';
            }
            if (isWithheld) {
                html += '<li><button class="dropdown-item btn-release-withheld text-primary" type="button"><i class="ti ti-lock-open me-2"></i>Release Result</button></li>';
            } else {
                html += '<li><button class="dropdown-item btn-withhold-result text-danger" type="button"><i class="ti ti-lock me-2"></i>Withhold Result...</button></li>';
            }
            html += '<li><hr class="dropdown-divider"></li>';
            html += '<li><button class="dropdown-item btn-clear-marks text-muted" type="button"><i class="ti ti-eraser me-2"></i>Clear Marks</button></li>';
            html += '</ul>';
            html += '</div>';
            html += '</td>';

            html += '</tr>';
        });

        marksTableBody.innerHTML = html;
        updateShowingBadge(rosterData.length);
    }

    function recalculateRow(tr) {
        if (!currentPolicy || !currentPolicy.components) return;

        var input1 = tr.querySelector('.comp-input-1');
        var input2 = tr.querySelector('.comp-input-2');
        var isAbsent = tr.classList.contains('row-absent');
        var isWithheld = tr.classList.contains('row-withheld');

        var val1 = input1 && input1.value !== '' ? parseFloat(input1.value) : null;
        var val2 = input2 && input2.value !== '' ? parseFloat(input2.value) : null;

        var comp1 = currentPolicy.components[0] || { weight_percentage: 20, max_marks: 100 };
        var comp2 = currentPolicy.components[1] || { weight_percentage: 80, max_marks: 100 };

        var colWeighted = tr.querySelector('.col-weighted');
        var colGrace = tr.querySelector('.col-grace');
        var colFinal = tr.querySelector('.col-final');
        var colGrade = tr.querySelector('.col-grade');
        var colStatus = tr.querySelector('.col-status');

        if (isAbsent) {
            tr.setAttribute('data-status', 'absent');
            if (colWeighted) colWeighted.textContent = '0.00%';
            if (colGrace) colGrace.innerHTML = '<span class="text-muted">0</span>';
            if (colFinal) colFinal.textContent = '0.00%';
            if (colGrade) colGrade.innerHTML = getGradeBadgeHtml('F');
            if (colStatus) colStatus.innerHTML = getStatusBadgeHtml('absent');
            return;
        }

        if (val1 === null || val2 === null) {
            tr.setAttribute('data-status', 'not_entered');
            if (colWeighted) colWeighted.textContent = '--';
            if (colGrace) colGrace.innerHTML = '<span class="text-muted">0</span>';
            if (colFinal) colFinal.textContent = '--';
            if (colGrade) colGrade.innerHTML = getGradeBadgeHtml('--');
            if (colStatus) colStatus.innerHTML = isWithheld ? getStatusBadgeHtml('withheld') : getStatusBadgeHtml('not_entered');
            return;
        }

        // Validate bounds
        val1 = Math.max(0, Math.min(parseFloat(comp1.max_marks), val1));
        val2 = Math.max(0, Math.min(parseFloat(comp2.max_marks), val2));

        var w1 = (val1 / parseFloat(comp1.max_marks)) * parseFloat(comp1.weight_percentage);
        var w2 = (val2 / parseFloat(comp2.max_marks)) * parseFloat(comp2.weight_percentage);
        var weightedSum = w1 + w2;

        var passPct = parseFloat(currentPolicy.pass_percentage) || 40.0;
        var graceLimit = parseFloat(currentPolicy.grace_marks_limit) || 0.0;

        var shortfall = Math.max(0, passPct - weightedSum);
        var graceAwarded = (shortfall > 0 && shortfall <= graceLimit) ? shortfall : 0.0;
        var finalPercentage = Math.min(100.0, weightedSum + graceAwarded);

        var grade = resolveGrade(finalPercentage);
        var status = 'not_entered';

        if (isWithheld) {
            status = 'withheld';
        } else if (graceAwarded > 0) {
            status = 'grace';
        } else if (finalPercentage + 0.0001 >= passPct) {
            status = 'pass';
        } else {
            status = 'fail';
        }

        tr.setAttribute('data-status', status);

        if (colWeighted) colWeighted.textContent = weightedSum.toFixed(2) + '%';
        if (colGrace) {
            colGrace.innerHTML = graceAwarded > 0 ?
                '<span class="badge bg-warning-subtle text-warning">+' + graceAwarded.toFixed(1) + '</span>' :
                '<span class="text-muted">0</span>';
        }
        if (colFinal) colFinal.textContent = finalPercentage.toFixed(2) + '%';
        if (colGrade) colGrade.innerHTML = getGradeBadgeHtml(grade);
        if (colStatus) colStatus.innerHTML = getStatusBadgeHtml(status);
    }

    function resolveGrade(pct) {
        if (pct >= 80.0) return 'A+';
        if (pct >= 70.0) return 'A';
        if (pct >= 60.0) return 'B';
        if (pct >= 50.0) return 'C';
        if (pct >= 40.0) return 'D';
        return 'F';
    }

    function getGradeBadgeHtml(grade) {
        var cls = 'grade-badge ';
        switch (grade) {
            case 'A+': cls += 'grade-a-plus'; break;
            case 'A': cls += 'grade-a'; break;
            case 'B': cls += 'grade-b'; break;
            case 'C': cls += 'grade-c'; break;
            case 'D': cls += 'grade-d'; break;
            case 'F': cls += 'grade-f'; break;
            default: cls += 'bg-light text-muted border'; break;
        }
        return '<span class="' + cls + '">' + escapeHtml(grade) + '</span>';
    }

    function getStatusBadgeHtml(status) {
        switch (status) {
            case 'pass':
                return '<span class="status-badge-pill bg-success-subtle text-success">Pass</span>';
            case 'grace':
                return '<span class="status-badge-pill bg-warning-subtle text-warning">Grace</span>';
            case 'fail':
                return '<span class="status-badge-pill bg-danger-subtle text-danger">Fail</span>';
            case 'absent':
                return '<span class="status-badge-pill bg-secondary-subtle text-secondary">Absent</span>';
            case 'withheld':
                return '<span class="status-badge-pill bg-dark-subtle text-dark">Withheld</span>';
            default:
                return '<span class="status-badge-pill bg-light text-muted border">Not Entered</span>';
        }
    }

    function toggleAbsent(tr) {
        var isAbsent = tr.classList.contains('row-absent');
        var input1 = tr.querySelector('.comp-input-1');
        var input2 = tr.querySelector('.comp-input-2');

        if (isAbsent) {
            tr.classList.remove('row-absent');
            if (input1) input1.disabled = false;
            if (input2) input2.disabled = false;
        } else {
            tr.classList.add('row-absent');
            tr.classList.remove('row-withheld');
            if (input1) input1.disabled = true;
            if (input2) input2.disabled = true;
        }

        recalculateRow(tr);
        updateKpisFromDom();
    }

    function openWithholdModal(tr) {
        var resultId = tr.getAttribute('data-result-id') || '';
        var studentName = tr.querySelector('td:nth-child(3) .fw-bold').textContent || '';

        var modalEl = document.getElementById('modalWithholdResult');
        var inputId = document.getElementById('withholdResultId');
        var lblName = document.getElementById('withholdStudentName');
        var inputReason = document.getElementById('withheldReasonInput');

        if (inputId) inputId.value = resultId;
        if (lblName) lblName.textContent = studentName;
        if (inputReason) inputReason.value = '';

        if (modalEl && window.bootstrap) {
            var modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modal.show();
        }
    }

    function releaseWithheld(tr) {
        var resultId = tr.getAttribute('data-result-id');
        if (!resultId) {
            tr.classList.remove('row-withheld');
            recalculateRow(tr);
            updateKpisFromDom();
            return;
        }

        var formData = new FormData();
        formData.append('action', 'set_status');
        formData.append('result_id', resultId);
        formData.append('status', 'pass');
        formData.append('csrf_token', getCsrfToken());

        fetch('exam_results_ajax.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.success) {
                notify('Result released successfully', 'success');
                tr.classList.remove('row-withheld');
                recalculateRow(tr);
                updateKpisFromDom();
            } else {
                notify(data.message || 'Failed to release result', 'error');
            }
        })
        .catch(function (err) {
            console.error(err);
            notify('Network error', 'error');
        });
    }

    function submitWithholdForm() {
        var resultId = document.getElementById('withholdResultId').value;
        var reason = document.getElementById('withheldReasonInput').value;

        if (!reason.trim()) {
            notify('Please provide a reason for withholding', 'error');
            return;
        }

        if (!resultId) {
            // Unsaved record, just mark locally
            var modalEl = document.getElementById('modalWithholdResult');
            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getInstance(modalEl).hide();
            }
            notify('Result flagged as withheld locally. Please click Save All Marks.', 'info');
            return;
        }

        var formData = new FormData();
        formData.append('action', 'set_status');
        formData.append('result_id', resultId);
        formData.append('status', 'withheld');
        formData.append('reason', reason);
        formData.append('csrf_token', getCsrfToken());

        fetch('exam_results_ajax.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.success) {
                notify('Result withheld successfully', 'success');
                var modalEl = document.getElementById('modalWithholdResult');
                if (modalEl && window.bootstrap) {
                    bootstrap.Modal.getInstance(modalEl).hide();
                }
                loadRoster();
            } else {
                notify(data.message || 'Failed to withhold result', 'error');
            }
        })
        .catch(function (err) {
            console.error(err);
            notify('Network error', 'error');
        });
    }

    function clearRowMarks(tr) {
        var input1 = tr.querySelector('.comp-input-1');
        var input2 = tr.querySelector('.comp-input-2');
        if (input1) { input1.value = ''; input1.classList.add('changed'); }
        if (input2) { input2.value = ''; input2.classList.add('changed'); }
        tr.classList.remove('row-absent');
        tr.classList.remove('row-withheld');
        recalculateRow(tr);
        updateKpisFromDom();
    }

    function saveMarks() {
        var subjectId = selectSubject ? selectSubject.value : '';
        var sessionId = selectSession ? selectSession.value : '';
        var policyId = selectPolicy ? selectPolicy.value : '';

        if (!subjectId || !sessionId) {
            notify('Please select a session and subject first', 'error');
            return;
        }

        var rows = marksTableBody ? marksTableBody.querySelectorAll('tr[data-student-id]') : [];
        if (rows.length === 0) {
            notify('No student rows to save', 'info');
            return;
        }

        var entries = [];
        var comps = (currentPolicy && currentPolicy.components) ? currentPolicy.components : [];
        var comp1Key = comps[0] ? comps[0].component_key : 'sessional';
        var comp2Key = comps[1] ? comps[1].component_key : 'board';

        rows.forEach(function (tr) {
            var studentId = parseInt(tr.getAttribute('data-student-id'), 10);
            var isAbsent = tr.classList.contains('row-absent') ? 1 : 0;
            var isWithheld = tr.classList.contains('row-withheld') ? 1 : 0;
            var remarksInput = tr.querySelector('.remarks-input');
            var remarks = remarksInput ? remarksInput.value.trim() : '';

            var input1 = tr.querySelector('.comp-input-1');
            var input2 = tr.querySelector('.comp-input-2');

            var val1 = input1 && input1.value !== '' ? parseFloat(input1.value) : null;
            var val2 = input2 && input2.value !== '' ? parseFloat(input2.value) : null;

            var components = {};
            if (val1 !== null) components[comp1Key] = val1;
            if (val2 !== null) components[comp2Key] = val2;

            entries.push({
                student_id: studentId,
                is_absent: isAbsent,
                is_withheld: isWithheld,
                remarks: remarks,
                components: components
            });
        });

        // Set button loading state
        var saveBtns = [btnSaveAll, btnSaveBottom, btnTableSave];
        saveBtns.forEach(function (b) {
            if (b) { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Saving...'; }
        });

        var payload = {
            action: 'save_marks',
            session_id: sessionId,
            subject_id: subjectId,
            policy_id: policyId,
            entries: entries,
            csrf_token: getCsrfToken()
        };

        fetch('exam_results_ajax.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            saveBtns.forEach(function (b) {
                if (b) { b.disabled = false; b.innerHTML = '<i class="ti ti-device-floppy me-1"></i> Save All Marks'; }
            });

            if (data.success) {
                notify('Marks successfully saved for ' + (data.updated_count || entries.length) + ' student(s)', 'success');
                // Remove changed highlight
                var changedInputs = marksTableBody.querySelectorAll('.mark-input.changed');
                changedInputs.forEach(function (inp) { inp.classList.remove('changed'); });
                loadRoster();
            } else {
                notify(data.message || 'Failed to save marks', 'error');
            }
        })
        .catch(function (err) {
            saveBtns.forEach(function (b) {
                if (b) { b.disabled = false; b.innerHTML = '<i class="ti ti-device-floppy me-1"></i> Save All Marks'; }
            });
            console.error(err);
            notify('Network error occurred while saving marks', 'error');
        });
    }

    function applyFilters() {
        if (!marksTableBody) return;
        var query = inputSearch ? inputSearch.value.toLowerCase().trim() : '';
        var rows = marksTableBody.querySelectorAll('tr[data-student-id]');
        var visibleCount = 0;

        rows.forEach(function (tr) {
            var status = tr.getAttribute('data-status') || 'not_entered';
            var matchesStatus = (activeStatusFilter === 'all') || (status === activeStatusFilter);

            var text = tr.textContent.toLowerCase();
            var matchesQuery = !query || (text.indexOf(query) !== -1);

            if (matchesStatus && matchesQuery) {
                tr.style.display = '';
                visibleCount++;
            } else {
                tr.style.display = 'none';
            }
        });

        updateShowingBadge(visibleCount);
    }

    function updateKpisFromDom() {
        if (!marksTableBody) return;
        var rows = marksTableBody.querySelectorAll('tr[data-student-id]');
        var total = rows.length;
        var passCount = 0;
        var graceCount = 0;
        var failCount = 0;
        var absentCount = 0;
        var withheldCount = 0;
        var notEnteredCount = 0;

        rows.forEach(function (tr) {
            var status = tr.getAttribute('data-status') || 'not_entered';
            switch (status) {
                case 'pass': passCount++; break;
                case 'grace': graceCount++; break;
                case 'fail': failCount++; break;
                case 'absent': absentCount++; break;
                case 'withheld': withheldCount++; break;
                default: notEnteredCount++; break;
            }
        });

        var totalPassed = passCount + graceCount;
        var evaluated = passCount + graceCount + failCount;
        var passRate = evaluated > 0 ? ((totalPassed / evaluated) * 100).toFixed(1) + '%' : '0%';

        var elTotal = document.getElementById('kpiTotalStudents');
        var elPassed = document.getElementById('kpiPassedCount');
        var elPassRate = document.getElementById('kpiPassRate');
        var elGrace = document.getElementById('kpiGraceCount');
        var elAttention = document.getElementById('kpiNeedsAttentionCount');
        var elAttentionSub = document.getElementById('kpiAttentionSubtext');

        if (elTotal) elTotal.textContent = total;
        if (elPassed) elPassed.textContent = totalPassed;
        if (elPassRate) elPassRate.textContent = passRate;
        if (elGrace) elGrace.textContent = graceCount;
        if (elAttention) elAttention.textContent = failCount + absentCount + withheldCount;
        if (elAttentionSub) elAttentionSub.textContent = failCount + ' fail, ' + absentCount + ' abs, ' + withheldCount + ' w/h';

        // Update Filter Pill Counts
        var pAll = document.getElementById('countPillAll');
        var pPass = document.getElementById('countPillPass');
        var pGrace = document.getElementById('countPillGrace');
        var pFail = document.getElementById('countPillFail');
        var pAbsent = document.getElementById('countPillAbsent');
        var pWithheld = document.getElementById('countPillWithheld');
        var pNotEntered = document.getElementById('countPillNotEntered');

        if (pAll) pAll.textContent = total;
        if (pPass) pPass.textContent = passCount;
        if (pGrace) pGrace.textContent = graceCount;
        if (pFail) pFail.textContent = failCount;
        if (pAbsent) pAbsent.textContent = absentCount;
        if (pWithheld) pWithheld.textContent = withheldCount;
        if (pNotEntered) pNotEntered.textContent = notEnteredCount;
    }

    function updateShowingBadge(count) {
        var badge = document.getElementById('badgeShowingCount');
        if (badge) {
            badge.textContent = 'Showing ' + count + ' student' + (count === 1 ? '' : 's');
        }
    }

    function applyPolicyPreset(presetKey) {
        if (!presetKey) return;
        var nameInput = document.getElementById('policyNameInput');
        var passInput = document.getElementById('policyPassPctInput');
        var graceInput = document.getElementById('policyGraceLimitInput');
        var container = document.getElementById('componentsContainer');

        if (presetKey === 'sessional_board_20_80') {
            if (nameInput) nameInput.value = 'Sessional (20%) + Board Exam (80%)';
            if (passInput) passInput.value = '40.00';
            if (graceInput) graceInput.value = '5.00';
            if (container) {
                container.innerHTML =
                    '<div class="row g-2 align-items-center mb-2 component-row">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="Sessional Marks" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="sessional" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="100"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="20"><span class="input-group-text">%</span></div></div>' +
                    '</div>' +
                    '<div class="row g-2 align-items-center mb-2 component-row">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="Board Exam Marks" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="board" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="100"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="80"><span class="input-group-text">%</span></div></div>' +
                    '</div>';
            }
        } else if (presetKey === 'practical_theory_40_60') {
            if (nameInput) nameInput.value = 'Practical (40%) + Theory (60%)';
            if (passInput) passInput.value = '40.00';
            if (graceInput) graceInput.value = '5.00';
            if (container) {
                container.innerHTML =
                    '<div class="row g-2 align-items-center mb-2 component-row">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="Practical Marks" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="practical" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="100"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="40"><span class="input-group-text">%</span></div></div>' +
                    '</div>' +
                    '<div class="row g-2 align-items-center mb-2 component-row">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="Theory Marks" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="theory" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="100"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="60"><span class="input-group-text">%</span></div></div>' +
                    '</div>';
            }
        } else if (presetKey === 'equal_split_50_50') {
            if (nameInput) nameInput.value = 'Internal (50%) + External (50%)';
            if (passInput) passInput.value = '40.00';
            if (graceInput) graceInput.value = '0.00';
            if (container) {
                container.innerHTML =
                    '<div class="row g-2 align-items-center mb-2 component-row">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="Internal Assessment" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="internal" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="100"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="50"><span class="input-group-text">%</span></div></div>' +
                    '</div>' +
                    '<div class="row g-2 align-items-center mb-2 component-row">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="External Exam" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="external" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="100"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="50"><span class="input-group-text">%</span></div></div>' +
                    '</div>';
            }
        }
    }

    function addClearanceRuleRow(rule) {
        if (!clearanceRulesContainer) return;
        rule = rule || {};
        var group = escapeHtml(rule.rule_group || 'final_exam');
        var label = escapeHtml(rule.fee_head_label || '');
        var planItemId = parseInt(rule.fee_plan_item_id || 0, 10) || 0;
        var required = rule.required_status || 'zero_balance';
        var option = function (value, text) {
            return '<option value="' + value + '"' + (required === value ? ' selected' : '') + '>' + text + '</option>';
        };
        clearanceRulesContainer.insertAdjacentHTML('beforeend',
            '<div class="row g-2 align-items-end mb-2 clearance-rule-row">' +
                '<input type="hidden" class="clearance-plan-item-id" value="' + planItemId + '">' +
                '<div class="col-md-3"><label class="form-label small fw-semibold">Stage</label><input type="text" class="form-control form-control-sm clearance-rule-group" maxlength="80" value="' + group + '" placeholder="final_exam"></div>' +
                '<div class="col-md-5"><label class="form-label small fw-semibold">Fee head label</label><input type="text" class="form-control form-control-sm clearance-rule-label" maxlength="120" value="' + label + '" placeholder="e.g. Project Fee"></div>' +
                '<div class="col-md-3"><label class="form-label small fw-semibold">Required</label><select class="form-select form-select-sm clearance-rule-status">' +
                    option('zero_balance', 'Zero balance') + option('paid', 'Paid in full') + option('not_overdue', 'Not overdue') +
                '</select></div>' +
                '<div class="col-md-1"><button type="button" class="btn btn-sm btn-outline-danger w-100" data-remove-clearance-rule title="Remove clearance rule" aria-label="Remove clearance rule"><i class="ti ti-trash"></i></button></div>' +
            '</div>'
        );
    }

    function populatePolicyModal(policy) {
        var inputId = document.getElementById('policyModalId');
        var inputName = document.getElementById('policyNameInput');
        var inputBoard = document.getElementById('policyBoardLabelInput');
        var inputResult = document.getElementById('policyResultLabelInput');
        var inputPass = document.getElementById('policyPassPctInput');
        var inputGrace = document.getElementById('policyGraceLimitInput');
        var switchDefault = document.getElementById('policyIsDefaultSwitch');
        var titleEl = document.getElementById('modalExamPolicyTitle');
        var container = document.getElementById('componentsContainer');

        if (!policy) {
            if (inputId) inputId.value = '';
            if (inputName) inputName.value = '';
            if (inputBoard) inputBoard.value = 'Board Exam';
            if (inputResult) inputResult.value = 'Final Result';
            if (inputPass) inputPass.value = '40.00';
            if (inputGrace) inputGrace.value = '5.00';
            if (switchDefault) switchDefault.checked = false;
            if (titleEl) titleEl.innerHTML = '<i class="ti ti-settings me-2"></i> Examination &amp; Sessional Policy';
            applyPolicyPreset('sessional_board_20_80');
            if (clearanceRulesContainer) clearanceRulesContainer.innerHTML = '';
            return;
        }

        if (inputId) inputId.value = policy.id || '';
        if (inputName) inputName.value = policy.name || '';
        if (inputBoard) inputBoard.value = policy.board_label || 'Board Exam';
        if (inputResult) inputResult.value = policy.result_label || 'Final Result';
        if (inputPass) inputPass.value = parseFloat(policy.pass_percentage || 40).toFixed(2);
        if (inputGrace) inputGrace.value = parseFloat(policy.grace_marks_limit || 0).toFixed(2);
        if (switchDefault) switchDefault.checked = !!parseInt(policy.is_default, 10);
        if (titleEl) titleEl.innerHTML = '<i class="ti ti-settings me-2"></i> Edit Policy: ' + escapeHtml(policy.name || '');

        if (container && Array.isArray(policy.components) && policy.components.length > 0) {
            var html = '';
            policy.components.forEach(function (c, idx) {
                var cLabel = escapeHtml(c.label || '');
                var cKey = escapeHtml(c.component_key || '');
                var cMax = parseFloat(c.max_marks || 100);
                var cWeight = parseFloat(c.weight_percentage || 0);
                html += '<div class="row g-2 align-items-center mb-2 component-row" data-index="' + idx + '">' +
                    '<div class="col-md-4"><input type="text" class="form-control form-control-sm comp-label" value="' + cLabel + '" required></div>' +
                    '<div class="col-md-3"><input type="text" class="form-control form-control-sm comp-key font-monospace" value="' + cKey + '" required></div>' +
                    '<div class="col-md-2"><div class="input-group input-group-sm"><input type="number" class="form-control comp-max" value="' + cMax + '"><span class="input-group-text">Max</span></div></div>' +
                    '<div class="col-md-3"><div class="input-group input-group-sm"><input type="number" class="form-control comp-weight" value="' + cWeight + '"><span class="input-group-text">%</span></div></div>' +
                    '</div>';
            });
            container.innerHTML = html;
        }
        if (clearanceRulesContainer) {
            clearanceRulesContainer.innerHTML = '';
            (policy.clearance_rules || []).forEach(addClearanceRuleRow);
        }
    }

    function submitPolicyForm() {
        var idField = document.getElementById('policyModalId');
        var policyIdVal = idField ? idField.value.trim() : '';
        var policyIdNum = policyIdVal ? parseInt(policyIdVal, 10) : 0;

        var name = document.getElementById('policyNameInput').value.trim();
        var boardLabel = document.getElementById('policyBoardLabelInput').value.trim() || 'Board Exam';
        var resultLabel = document.getElementById('policyResultLabelInput').value.trim() || 'Final Result';
        var passPct = parseFloat(document.getElementById('policyPassPctInput').value) || 40;
        var graceLimit = parseFloat(document.getElementById('policyGraceLimitInput').value) || 0;
        var isDefault = document.getElementById('policyIsDefaultSwitch').checked ? 1 : 0;

        var rows = document.querySelectorAll('#componentsContainer .component-row');
        var components = [];
        var weightSum = 0;

        rows.forEach(function (r, idx) {
            var label = r.querySelector('.comp-label').value.trim();
            var key = r.querySelector('.comp-key').value.trim();
            var maxMarks = parseFloat(r.querySelector('.comp-max').value) || 100;
            var weight = parseFloat(r.querySelector('.comp-weight').value) || 0;

            weightSum += weight;
            components.push({
                component_key: key || ('comp_' + (idx + 1)),
                label: label || ('Component ' + (idx + 1)),
                max_marks: maxMarks,
                weight_percentage: weight,
                sort_order: idx + 1
            });
        });

        if (Math.abs(weightSum - 100.0) > 0.01) {
            notify('Component weights must total exactly 100% (currently ' + weightSum.toFixed(0) + '%)', 'error');
            return;
        }

        var payload = {
            action: 'save_policy',
            id: policyIdNum,
            policy_id: policyIdNum,
            name: name,
            board_label: boardLabel,
            result_label: resultLabel,
            pass_percentage: passPct,
            grace_marks_limit: graceLimit,
            is_default: isDefault,
            components: components,
            clearance_rules: [],
            csrf_token: getCsrfToken()
        };

        document.querySelectorAll('#clearanceRulesContainer .clearance-rule-row').forEach(function (row) {
            var label = row.querySelector('.clearance-rule-label').value.trim();
            if (!label) return;
            payload.clearance_rules.push({
                rule_group: row.querySelector('.clearance-rule-group').value.trim() || 'default',
                fee_head_label: label,
                fee_plan_item_id: parseInt(row.querySelector('.clearance-plan-item-id').value || 0, 10) || null,
                required_status: row.querySelector('.clearance-rule-status').value,
                is_active: 1
            });
        });

        var btnSubmit = document.getElementById('btnSavePolicySubmit');
        if (btnSubmit) { btnSubmit.disabled = true; }

        fetch('exam_results_ajax.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (btnSubmit) { btnSubmit.disabled = false; }
            if (data.success) {
                notify('Exam policy saved successfully', 'success');
                var modalEl = document.getElementById('modalExamPolicy');
                if (modalEl && window.bootstrap) {
                    var modalInstance = bootstrap.Modal.getInstance(modalEl);
                    if (modalInstance) {
                        modalInstance.hide();
                    }
                }
                var savedPolicyId = data.policy_id || data.id;
                // Update or append dropdown option
                if (selectPolicy && savedPolicyId) {
                    var existingOpt = selectPolicy.querySelector('option[value="' + savedPolicyId + '"]');
                    if (existingOpt) {
                        existingOpt.textContent = name;
                        existingOpt.selected = true;
                    } else {
                        var opt = document.createElement('option');
                        opt.value = savedPolicyId;
                        opt.textContent = name;
                        opt.selected = true;
                        selectPolicy.appendChild(opt);
                    }
                }
                loadRoster();
            } else {
                notify(data.message || 'Failed to save policy', 'error');
            }
        })
        .catch(function (err) {
            if (btnSubmit) { btnSubmit.disabled = false; }
            console.error(err);
            notify('Network error saving policy', 'error');
        });
    }

    function exportCsv() {
        var subjectId = selectSubject ? selectSubject.value : '';
        var sessionId = selectSession ? selectSession.value : '';
        var policyId = selectPolicy ? selectPolicy.value : '';

        if (!subjectId || !sessionId) {
            notify('Please select a subject to export', 'error');
            return;
        }

        var form = document.createElement('form');
        form.method = 'POST';
        form.action = 'exam_results_ajax.php';
        form.style.display = 'none';

        var fields = {
            action: 'export_csv',
            session_id: sessionId,
            subject_id: subjectId,
            policy_id: policyId,
            csrf_token: getCsrfToken()
        };

        for (var k in fields) {
            if (fields.hasOwnProperty(k)) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = fields[k];
                form.appendChild(input);
            }
        }

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // Initialize on DOMContentLoaded and support SPA re-init
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // SPA Router re-init hook
    window.initExamResultsModule = init;
})();
