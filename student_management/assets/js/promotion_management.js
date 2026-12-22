/**
 * ScholarAIMS - Promotion Management Controller Logic
 * Full workspace orchestrator: cascading sections, client validation, modal execution, history.
 * Zero native browser dialogs (alert/confirm/prompt).
 */

(function () {
    'use strict';

    // State
    let currentAction = 'promote'; // 'promote', 'graduate', 'readmit'
    let selectedStudentIds = new Set();
    let currentStudentMap = new Map();

    const classSectionsMap = window.scholarConfiguredClassSections || {};
    const sourceClassSectionsMap = window.scholarSourceClassSections || {};
    const preloadedIds = Array.isArray(window.scholarPreloadedStudentIds) ? window.scholarPreloadedStudentIds : [];

    // DOM Elements
    const elements = {
        // Mode buttons
        modeBtnPromote: document.getElementById('modeBtnPromote'),
        modeBtnGraduate: document.getElementById('modeBtnGraduate'),
        modeBtnReadmit: document.getElementById('modeBtnReadmit'),
        // Notice boxes
        alumniNoticeBox: document.getElementById('alumniNoticeBox'),
        readmitNoticeBox: document.getElementById('readmitNoticeBox'),
        targetClassSectionFields: document.getElementById('targetClassSectionFields'),
        // Target inputs
        targetSession: document.getElementById('targetSession'),
        targetClass: document.getElementById('targetClass'),
        targetSection: document.getElementById('targetSection'),
        targetSectionHelp: document.getElementById('targetSectionHelp'),
        completionDate: document.getElementById('completionDate'),
        completionRemarks: document.getElementById('completionRemarks'),
        // Source inputs
        sourceSession: document.getElementById('sourceSession'),
        sourceStatus: document.getElementById('sourceStatus'),
        sourceClass: document.getElementById('sourceClass'),
        sourceSection: document.getElementById('sourceSection'),
        sourceTechnology: document.getElementById('sourceTechnology'),
        sourceSearch: document.getElementById('sourceSearch'),
        sourceSearchClear: document.getElementById('sourceSearchClear'),
        btnFilterStudents: document.getElementById('btnFilterStudents'),
        btnResetFilters: document.getElementById('btnResetFilters'),
        filterStatusText: document.getElementById('filterStatusText'),
        // Table & Selection
        masterSelectCheckbox: document.getElementById('masterSelectCheckbox'),
        btnSelectAllVisible: document.getElementById('btnSelectAllVisible'),
        btnDeselectAllVisible: document.getElementById('btnDeselectAllVisible'),
        tableTotalCount: document.getElementById('tableTotalCount'),
        selectedCountText: document.getElementById('selectedCountText'),
        totalCountText: document.getElementById('totalCountText'),
        studentTableBody: document.getElementById('studentTableBody'),
        // Summary bar
        summarySelectedCount: document.getElementById('summarySelectedCount'),
        summaryFromBadge: document.getElementById('summaryFromBadge'),
        summaryToBadge: document.getElementById('summaryToBadge'),
        summarySessionBadge: document.getElementById('summarySessionBadge'),
        summaryWarningMsg: document.getElementById('summaryWarningMsg'),
        summaryWarningText: document.getElementById('summaryWarningText'),
        btnOpenConfirmModal: document.getElementById('btnOpenConfirmModal'),
        btnExecuteText: document.getElementById('btnExecuteText'),
        // Confirm Modal
        promotionConfirmModal: document.getElementById('promotionConfirmModal'),
        modalFromText: document.getElementById('modalFromText'),
        modalFromSessionText: document.getElementById('modalFromSessionText'),
        modalToText: document.getElementById('modalToText'),
        modalToSessionText: document.getElementById('modalToSessionText'),
        modalSelectedCount: document.getElementById('modalSelectedCount'),
        modalActionTypeBadge: document.getElementById('modalActionTypeBadge'),
        modalStudentChips: document.getElementById('modalStudentChips'),
        btnExecutePromotion: document.getElementById('btnExecutePromotion'),
        btnExecuteModalText: document.getElementById('btnExecuteModalText'),
        modalActionIcon: document.getElementById('modalActionIcon'),
        // History Modal
        btnOpenHistoryModal: document.getElementById('btnOpenHistoryModal'),
        promotionHistoryModal: document.getElementById('promotionHistoryModal'),
        btnRefreshHistory: document.getElementById('btnRefreshHistory'),
        historyLoadingSpinner: document.getElementById('historyLoadingSpinner'),
        historyTableContainer: document.getElementById('historyTableContainer'),
        historyTableBody: document.getElementById('historyTableBody')
    };

    /**
     * Escape HTML helper
     */
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Get Current CSRF Token
     */
    function getCsrfToken() {
        return window.scholarPromotionCsrfToken || window.currentCsrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    /**
     * Toast notification helper
     */
    function notify(message, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type || 'info');
        } else {
            console.log(`[${type || 'info'}] ${message}`);
        }
    }

    function updateSourceSearchClear() {
        if (!elements.sourceSearchClear || !elements.sourceSearch) return;
        elements.sourceSearchClear.classList.toggle('d-none', elements.sourceSearch.value.trim() === '');
    }

    function clearStudentPreview(message) {
        currentStudentMap.clear();
        selectedStudentIds.clear();

        if (elements.tableTotalCount) elements.tableTotalCount.textContent = '0';
        if (elements.totalCountText) elements.totalCountText.textContent = '0';
        if (elements.selectedCountText) elements.selectedCountText.textContent = '0';
        if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = false;

        if (elements.studentTableBody) {
            elements.studentTableBody.innerHTML = `
                <tr id="emptyTableRow">
                    <td colspan="8">
                        <div class="pm-empty-state">
                            <i class="ti ti-users pm-empty-icon d-block"></i>
                            <h6 class="text-dark fw-bold mb-1">No Students Loaded</h6>
                            <p class="text-muted small mb-0">${escapeHtml(message || 'Use the source filters above and click "Filter Students" to preview matching students for transition.')}</p>
                        </div>
                    </td>
                </tr>
            `;
        }

        updateSummaryAndValidation();
    }

    function updateSourceSections() {
        const cls = elements.sourceClass ? elements.sourceClass.value.trim() : '';
        const secSelect = elements.sourceSection;
        if (!secSelect) return;

        secSelect.innerHTML = '<option value="">-- All Sections --</option>';
        if (!cls) {
            Object.values(sourceClassSectionsMap).flat().forEach(sec => {
                if (!sec || Array.from(secSelect.options).some(opt => opt.value === sec)) return;
                const opt = document.createElement('option');
                opt.value = sec;
                opt.textContent = sec;
                secSelect.appendChild(opt);
            });
            return;
        }

        const configured = sourceClassSectionsMap[cls] || [];
        configured.forEach(sec => {
            const opt = document.createElement('option');
            opt.value = sec;
            opt.textContent = sec;
            secSelect.appendChild(opt);
        });
    }

    /**
     * 1. Initialize Cascading Sections for Selected Target Class
     */
    function updateTargetSections() {
        const cls = elements.targetClass ? elements.targetClass.value.trim() : '';
        const secSelect = elements.targetSection;
        if (!secSelect) return;

        secSelect.innerHTML = '';

        if (!cls) {
            secSelect.innerHTML = '<option value="">-- Select Target Class First --</option>';
            if (elements.targetSectionHelp) {
                elements.targetSectionHelp.textContent = 'Configured sections for selected class.';
            }
            updateSummaryAndValidation();
            return;
        }

        const configured = classSectionsMap[cls] || [];

        if (Array.isArray(configured) && configured.length > 0) {
            secSelect.innerHTML = '<option value="">-- Select Section --</option>';
            configured.forEach(sec => {
                const opt = document.createElement('option');
                opt.value = sec;
                opt.textContent = 'Section ' + sec;
                secSelect.appendChild(opt);
            });
            if (elements.targetSectionHelp) {
                elements.targetSectionHelp.textContent = `${configured.length} configured section(s) available.`;
            }
        } else {
            // No configured sections for this class -> only "No Section"
            secSelect.innerHTML = '<option value="">No Section</option>';
            if (elements.targetSectionHelp) {
                elements.targetSectionHelp.textContent = 'Class has no configured sections (No Section).';
            }
        }

        updateSummaryAndValidation();
    }

    /**
     * 2. Action Type Mode Switching
     */
    function setActionMode(action) {
        currentAction = action;

        // Update button states
        [elements.modeBtnPromote, elements.modeBtnGraduate, elements.modeBtnReadmit].forEach(btn => {
            if (!btn) return;
            btn.setAttribute('aria-pressed', String(btn.dataset.action === action));
            if (btn.dataset.action === action) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });

        // Toggle UI sections based on mode
        if (action === 'graduate') {
            if (elements.targetClassSectionFields) elements.targetClassSectionFields.classList.add('d-none');
            if (elements.alumniNoticeBox) elements.alumniNoticeBox.classList.remove('d-none');
            if (elements.readmitNoticeBox) elements.readmitNoticeBox.classList.add('d-none');
            if (elements.btnExecuteText) elements.btnExecuteText.textContent = 'Review graduation';
            if (elements.modalActionTypeBadge) {
                elements.modalActionTypeBadge.textContent = 'Alumni Graduation';
                elements.modalActionTypeBadge.className = 'badge bg-purple text-white small';
            }
            if (elements.modalActionIcon) {
                elements.modalActionIcon.className = 'badge bg-purple text-white rounded-circle p-2';
                elements.modalActionIcon.innerHTML = '<i class="ti ti-certificate fs-5"></i>';
            }
        } else if (action === 'readmit') {
            if (elements.targetClassSectionFields) elements.targetClassSectionFields.classList.remove('d-none');
            if (elements.alumniNoticeBox) elements.alumniNoticeBox.classList.add('d-none');
            if (elements.readmitNoticeBox) elements.readmitNoticeBox.classList.remove('d-none');
            if (elements.btnExecuteText) elements.btnExecuteText.textContent = 'Review readmission';
            if (elements.modalActionTypeBadge) {
                elements.modalActionTypeBadge.textContent = 'Student Re-Admission';
                elements.modalActionTypeBadge.className = 'badge bg-warning text-dark small';
            }
            if (elements.modalActionIcon) {
                elements.modalActionIcon.className = 'badge bg-warning text-dark rounded-circle p-2';
                elements.modalActionIcon.innerHTML = '<i class="ti ti-rotate fs-5"></i>';
            }
        } else {
            // Promote
            if (elements.targetClassSectionFields) elements.targetClassSectionFields.classList.remove('d-none');
            if (elements.alumniNoticeBox) elements.alumniNoticeBox.classList.add('d-none');
            if (elements.readmitNoticeBox) elements.readmitNoticeBox.classList.add('d-none');
            if (elements.btnExecuteText) elements.btnExecuteText.textContent = 'Review promotion';
            if (elements.modalActionTypeBadge) {
                elements.modalActionTypeBadge.textContent = 'Class Promotion';
                elements.modalActionTypeBadge.className = 'badge bg-success text-white small';
            }
            if (elements.modalActionIcon) {
                elements.modalActionIcon.className = 'badge bg-success text-white rounded-circle p-2';
                elements.modalActionIcon.innerHTML = '<i class="ti ti-arrow-up-circle fs-5"></i>';
            }
        }

        updateProjectedDestinationBadges();
        updateSummaryAndValidation();
    }

    /**
     * 3. Update Projected Destination Column in Table
     */
    function updateProjectedDestinationBadges() {
        const rows = document.querySelectorAll('#studentTableBody tr.student-row');
        const targetClassVal = elements.targetClass ? elements.targetClass.value.trim() : '';
        const targetSecVal = elements.targetSection ? elements.targetSection.value.trim() : '';

        rows.forEach(row => {
            const badge = row.querySelector('.projected-badge');
            if (!badge) return;

            if (currentAction === 'graduate') {
                badge.className = 'badge bg-secondary text-white projected-badge';
                badge.textContent = 'Alumni (Graduated)';
            } else if (targetClassVal) {
                badge.className = 'badge bg-primary text-white projected-badge';
                badge.textContent = targetClassVal + (targetSecVal ? ' - ' + targetSecVal : '');
            } else {
                badge.className = 'badge bg-light text-muted border projected-badge';
                badge.textContent = 'Pending Target Class';
            }
        });
    }

    /**
     * 4. Real-time Summary Bar & Validation
     */
    function updateSummaryAndValidation() {
        const count = selectedStudentIds.size;
        if (elements.summarySelectedCount) elements.summarySelectedCount.textContent = count;
        if (elements.selectedCountText) elements.selectedCountText.textContent = count;

        const targetClassVal = elements.targetClass ? elements.targetClass.value.trim() : '';
        const targetSecVal = elements.targetSection ? elements.targetSection.value.trim() : '';
        const targetSessionOpt = elements.targetSession?.options[elements.targetSession.selectedIndex];
        const targetSessionName = targetSessionOpt && targetSessionOpt.value ? targetSessionOpt.text.replace(/\s*\(Current Active\)/, '') : 'None Selected';

        // From Source label
        let fromLabel = 'All classes';
        if (count > 0) {
            const sampleIds = Array.from(selectedStudentIds);
            const classesSeen = new Set();
            sampleIds.forEach(id => {
                const s = currentStudentMap.get(id);
                if (s && s.class_name) {
                    classesSeen.add(s.class_name + (s.section ? ' - ' + s.section : ''));
                }
            });
            if (classesSeen.size === 1) {
                fromLabel = Array.from(classesSeen)[0];
            } else if (classesSeen.size > 1) {
                fromLabel = `${classesSeen.size} Classes`;
            }
        }
        if (elements.summaryFromBadge) elements.summaryFromBadge.textContent = fromLabel;

        // To Destination label
        let toLabel = 'Select Target Class';
        if (currentAction === 'graduate') {
            toLabel = 'Alumni Directory (Graduated)';
        } else if (targetClassVal) {
            toLabel = targetClassVal + (targetSecVal ? ' - ' + targetSecVal : '');
        }
        if (elements.summaryToBadge) elements.summaryToBadge.textContent = toLabel;

        // Session badge
        if (elements.summarySessionBadge) {
            elements.summarySessionBadge.textContent = 'Target Session: ' + targetSessionName;
        }

        // Validation Rules
        let isValid = true;
        let warningText = '';

        if (count === 0) {
            isValid = false;
            warningText = 'Select at least one student to continue.';
        } else if (currentAction === 'graduate' && (!elements.completionDate || !elements.completionDate.value)) {
            isValid = false;
            warningText = 'Please enter the official completion date.';
        } else if (currentAction !== 'graduate') {
            if (!elements.targetSession || !elements.targetSession.value) {
                isValid = false;
                warningText = 'Please select a target academic session.';
            } else if (!targetClassVal) {
                isValid = false;
                warningText = 'Please select a target class.';
            } else {
                // Check if class has sections but none selected
                const configured = classSectionsMap[targetClassVal] || [];
                if (Array.isArray(configured) && configured.length > 0 && !targetSecVal) {
                    isValid = false;
                    warningText = `Class '${targetClassVal}' requires a target section to be selected.`;
                }
            }
        }

        // Display Warning or Ready State
        if (elements.summaryWarningMsg) {
            if (!isValid && count > 0) {
                elements.summaryWarningMsg.classList.remove('d-none');
                if (elements.summaryWarningText) elements.summaryWarningText.textContent = warningText;
            } else if (count === 0) {
                elements.summaryWarningMsg.classList.remove('d-none');
                if (elements.summaryWarningText) elements.summaryWarningText.textContent = warningText;
            } else {
                elements.summaryWarningMsg.classList.add('d-none');
            }
        }

        // Action Button State
        if (elements.btnOpenConfirmModal) {
            elements.btnOpenConfirmModal.disabled = !isValid;
        }
    }

    /**
     * 5. Filter & Fetch Students via AJAX
     */
    function filterStudents() {
        if (!elements.btnFilterStudents) return;

        const origBtnText = elements.btnFilterStudents.innerHTML;
        elements.btnFilterStudents.disabled = true;
        elements.btnFilterStudents.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Loading...';

        if (elements.filterStatusText) {
            elements.filterStatusText.innerHTML = '<span class="text-primary"><i class="ti ti-loader me-1"></i>Searching student directory...</span>';
        }

        const formData = new FormData();
        formData.append('action', 'preview_students');
        formData.append('session_id', elements.sourceSession ? elements.sourceSession.value : 'all');
        formData.append('status', elements.sourceStatus ? elements.sourceStatus.value : 'active');
        formData.append('class_name', elements.sourceClass ? elements.sourceClass.value : '');
        formData.append('section', elements.sourceSection ? elements.sourceSection.value : '');
        formData.append('technology_id', elements.sourceTechnology ? elements.sourceTechnology.value : '');
        formData.append('search', elements.sourceSearch ? elements.sourceSearch.value.trim() : '');

        fetch('promotion_management.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            elements.btnFilterStudents.disabled = false;
            elements.btnFilterStudents.innerHTML = origBtnText;

            if (data.status === 'success') {
                renderStudentTable(data.students || []);
                if (elements.filterStatusText) {
                    elements.filterStatusText.innerHTML = `<span class="text-success"><i class="ti ti-check me-1"></i>Loaded ${data.students ? data.students.length : 0} student(s).</span>`;
                }
            } else {
                notify(data.message || 'Failed to load students.', 'error');
                if (elements.filterStatusText) {
                    elements.filterStatusText.innerHTML = `<span class="text-danger"><i class="ti ti-alert-triangle me-1"></i>${escapeHtml(data.message)}</span>`;
                }
            }
        })
        .catch(err => {
            elements.btnFilterStudents.disabled = false;
            elements.btnFilterStudents.innerHTML = origBtnText;
            console.error('Filter students failed:', err);
            notify('Error communicating with server.', 'error');
        });
    }

    /**
     * 6. Render Student Preview Table
     */
    function renderStudentTable(students) {
        if (!elements.studentTableBody) return;

        currentStudentMap.clear();
        selectedStudentIds.clear();

        if (elements.tableTotalCount) elements.tableTotalCount.textContent = students.length;
        if (elements.totalCountText) elements.totalCountText.textContent = students.length;

        if (!students || students.length === 0) {
            elements.studentTableBody.innerHTML = `
                <tr id="emptyTableRow">
                    <td colspan="8">
                        <div class="pm-empty-state">
                            <i class="ti ti-users-off pm-empty-icon d-block"></i>
                            <h6 class="text-dark fw-bold mb-1">No Matching Students Found</h6>
                            <p class="text-muted small mb-0">No student records match the active filter criteria. Try adjusting session, class, or status filters.</p>
                        </div>
                    </td>
                </tr>
            `;
            if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = false;
            updateSummaryAndValidation();
            return;
        }

        let html = '';
        students.forEach(st => {
            const id = Number(st.id);
            currentStudentMap.set(id, st);
            // Default to UNCHECKED on fresh filter for safety

            let stBadge = 'pm-status-active';
            if (st.status === 'suspended') stBadge = 'pm-status-suspended';
            else if (st.status === 'graduated') stBadge = 'pm-status-graduated';

            const firstLetter = (st.name || 'S').trim().charAt(0).toUpperCase();

            html += `
                <tr class="student-row" 
                    data-id="${id}"
                    data-name="${escapeHtml(st.name || '')}"
                    data-roll="${escapeHtml(st.roll_no || '')}"
                    data-class="${escapeHtml(st.class_name || '')}"
                    data-section="${escapeHtml(st.section || '')}"
                    data-session-id="${st.session_id || 0}"
                    data-session-name="${escapeHtml(st.session_name || '')}"
                    data-technology="${escapeHtml(st.technology_name || '')}"
                    data-status="${escapeHtml(st.status || 'active')}">
                    <td class="text-center" data-label="Select">
                        <input type="checkbox" class="form-check-input student-row-checkbox" value="${id}">
                    </td>
                    <td data-label="Student">
                        <div class="d-flex align-items-center gap-2">
                            <div class="pm-avatar">${escapeHtml(firstLetter)}</div>
                            <div>
                                <div class="fw-bold text-dark">${escapeHtml(st.name)}</div>
                                <div class="text-muted small">ID: #${id}</div>
                            </div>
                        </div>
                    </td>
                    <td class="fw-semibold text-secondary" data-label="Roll number">${escapeHtml(st.roll_no || '—')}</td>
                    <td data-label="Class & section">
                        <span class="badge bg-light text-dark border">
                            ${escapeHtml(st.class_name || 'No Class')}${st.section ? ' - ' + escapeHtml(st.section) : ''}
                        </span>
                    </td>
                    <td data-label="Session"><span class="text-muted small">${escapeHtml(st.session_name || 'N/A')}</span></td>
                    <td data-label="Program"><span class="text-muted small">${escapeHtml(st.technology_name || 'General')}</span></td>
                    <td data-label="Status">
                        <span class="pm-status-pill ${stBadge}">
                            ${escapeHtml(st.status ? st.status.charAt(0).toUpperCase() + st.status.slice(1) : 'Active')}
                        </span>
                    </td>
                    <td data-label="Destination">
                        <span class="badge bg-primary text-white projected-badge">Pending Selection</span>
                    </td>
                </tr>
            `;
        });

        elements.studentTableBody.innerHTML = html;
        if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = false;

        updateProjectedDestinationBadges();
        updateSummaryAndValidation();
    }

    /**
     * 7. Populate and Open Confirmation Modal
     */
    function openConfirmModal() {
        const count = selectedStudentIds.size;
        if (count === 0) {
            notify('Please select at least one student.', 'warning');
            return;
        }

        const targetClassVal = elements.targetClass ? elements.targetClass.value.trim() : '';
        const targetSecVal = elements.targetSection ? elements.targetSection.value.trim() : '';
        const targetSessionOpt = elements.targetSession?.options[elements.targetSession.selectedIndex];
        const targetSessionName = targetSessionOpt ? targetSessionOpt.text.replace(/\s*\(Current Active\)/, '') : 'N/A';

        // From source breakdown
        const sampleIds = Array.from(selectedStudentIds);
        const classesSeen = new Set();
        const sessionsSeen = new Set();

        sampleIds.forEach(id => {
            const st = currentStudentMap.get(id);
            if (st) {
                if (st.class_name) classesSeen.add(st.class_name + (st.section ? ' - ' + st.section : ''));
                if (st.session_name) sessionsSeen.add(st.session_name);
            }
        });

        const fromClassesStr = Array.from(classesSeen).join(', ') || 'Current Classes';
        const fromSessionsStr = Array.from(sessionsSeen).join(', ') || 'Current Sessions';

        if (elements.modalFromText) elements.modalFromText.textContent = fromClassesStr;
        if (elements.modalFromSessionText) elements.modalFromSessionText.textContent = 'Session: ' + fromSessionsStr;

        // Target breakdown
        if (currentAction === 'graduate') {
            if (elements.modalToText) elements.modalToText.textContent = 'Alumni List (Graduated Status)';
            if (elements.modalToSessionText) elements.modalToSessionText.textContent = 'Academic Lifecycle: Completed';
            if (elements.btnExecuteModalText) elements.btnExecuteModalText.textContent = `Graduate ${count} Student(s)`;
        } else if (currentAction === 'readmit') {
            if (elements.modalToText) elements.modalToText.textContent = targetClassVal + (targetSecVal ? ' - ' + targetSecVal : '');
            if (elements.modalToSessionText) elements.modalToSessionText.textContent = 'Session: ' + targetSessionName;
            if (elements.btnExecuteModalText) elements.btnExecuteModalText.textContent = `Re-Admit ${count} Student(s)`;
        } else {
            if (elements.modalToText) elements.modalToText.textContent = targetClassVal + (targetSecVal ? ' - ' + targetSecVal : '');
            if (elements.modalToSessionText) elements.modalToSessionText.textContent = 'Session: ' + targetSessionName;
            if (elements.btnExecuteModalText) elements.btnExecuteModalText.textContent = `Promote ${count} Student(s)`;
        }

        if (elements.modalSelectedCount) elements.modalSelectedCount.textContent = count;

        // Populate student chips
        if (elements.modalStudentChips) {
            let chipsHtml = '';
            sampleIds.forEach(id => {
                const st = currentStudentMap.get(id);
                if (st) {
                    chipsHtml += `<span class="pm-student-chip">${escapeHtml(st.roll_no ? st.roll_no + ' - ' : '')}${escapeHtml(st.name)}</span>`;
                }
            });
            elements.modalStudentChips.innerHTML = chipsHtml;
        }

        // Open modal
        const modal = bootstrap.Modal.getOrCreateInstance(elements.promotionConfirmModal);
        modal.show();
    }

    /**
     * 8. Execute Promotion via AJAX
     */
    function executePromotion() {
        const count = selectedStudentIds.size;
        if (count === 0) return;

        const btn = elements.btnExecutePromotion;
        if (!btn) return;

        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Processing...';

        const formData = new FormData();
        formData.append('action', 'apply_promotion');
        formData.append('csrf_token', getCsrfToken());
        formData.append('action_type', currentAction);
        formData.append('target_class', elements.targetClass ? elements.targetClass.value.trim() : '');
        formData.append('target_section', elements.targetSection ? elements.targetSection.value.trim() : '');
        formData.append('target_session', elements.targetSession ? elements.targetSession.value : '');
        formData.append('completion_date', elements.completionDate ? elements.completionDate.value : '');
        formData.append('completion_remarks', elements.completionRemarks ? elements.completionRemarks.value.trim() : '');

        Array.from(selectedStudentIds).forEach(id => {
            formData.append('student_ids[]', id);
        });

        fetch('promotion_management.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = origHtml;

            if (data.status === 'success') {
                // Close modal
                const modal = bootstrap.Modal.getInstance(elements.promotionConfirmModal);
                if (modal) modal.hide();

                notify(data.message || 'Promotion successfully processed.', 'success');

                // Refresh table
                filterStudents();
            } else {
                notify(data.message || 'Promotion failed.', 'error');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = origHtml;
            console.error('Execute promotion error:', err);
            notify('Server communication error during promotion execution.', 'error');
        });
    }

    /**
     * 9. Load and Display Promotion Audit History
     */
    function loadPromotionHistory() {
        if (!elements.historyTableBody) return;

        if (elements.historyTableContainer) elements.historyTableContainer.classList.remove('d-none');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showPromotionHistoryRows(elements.historyTableBody);
        else if (window.SASkeleton) window.SASkeleton.showRows(elements.historyTableBody, 7, 'Loading promotion audit history', 6);

        const formData = new FormData();
        formData.append('action', 'get_history');
        formData.append('limit', '100');

        fetch('promotion_management.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(elements.historyTableBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(elements.historyTableBody);

            if (data.status === 'success') {
                const logs = data.history || [];
                if (logs.length === 0) {
                    elements.historyTableBody.innerHTML = `
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                <i class="ti ti-file-text fs-4 d-block mb-1 text-muted"></i>
                                No promotion history records found.
                            </td>
                        </tr>
                    `;
                    return;
                }

                let html = '';
                logs.forEach(log => {
                    let actBadge = '<span class="badge bg-success text-white">Promoted</span>';
                    if (log.action_type === 'graduate') {
                        actBadge = '<span class="badge bg-purple text-white">Graduated</span>';
                    } else if (log.action_type === 'readmit') {
                        actBadge = '<span class="badge bg-warning text-dark">Re-Admitted</span>';
                    }

                    const fromStr = `${escapeHtml(log.from_class || '—')}${log.from_section ? ' - ' + escapeHtml(log.from_section) : ''}`;
                    const toStr = log.action_type === 'graduate' ? 'Alumni' : `${escapeHtml(log.to_class || '—')}${log.to_section ? ' - ' + escapeHtml(log.to_section) : ''}`;

                    html += `
                        <tr>
                            <td class="text-nowrap small text-muted">${escapeHtml(log.promotion_date || '—')}</td>
                            <td><span class="fw-bold text-dark">${escapeHtml(log.student_name)}</span></td>
                            <td class="text-secondary small fw-semibold">${escapeHtml(log.roll_no)}</td>
                            <td>${actBadge}</td>
                            <td class="small">
                                <span class="badge bg-light text-dark border">${fromStr}</span>
                                <i class="ti ti-arrow-right mx-1 text-muted"></i>
                                <span class="badge bg-primary text-white">${toStr}</span>
                            </td>
                            <td class="small text-muted">${escapeHtml(log.session_name || 'N/A')}</td>
                            <td class="small text-muted">${escapeHtml(log.promoted_by || 'Admin')}</td>
                        </tr>
                    `;
                });
                elements.historyTableBody.innerHTML = html;
            } else {
                elements.historyTableBody.innerHTML = `<tr><td colspan="7" class="text-danger text-center py-4">${escapeHtml(data.message)}</td></tr>`;
            }
        })
        .catch(err => {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(elements.historyTableBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(elements.historyTableBody);
            console.error('History load error:', err);
            elements.historyTableBody.innerHTML = '<tr><td colspan="7" class="text-danger text-center py-4">Error loading history logs.</td></tr>';
        });
    }

    /**
     * 10. Bind Event Listeners
     */
    function bindEvents() {
        // Mode buttons
        if (elements.modeBtnPromote) elements.modeBtnPromote.addEventListener('click', () => setActionMode('promote'));
        if (elements.modeBtnGraduate) elements.modeBtnGraduate.addEventListener('click', () => setActionMode('graduate'));
        if (elements.modeBtnReadmit) elements.modeBtnReadmit.addEventListener('click', () => setActionMode('readmit'));

        // Target Class change -> Cascades sections
        if (elements.targetClass) elements.targetClass.addEventListener('change', updateTargetSections);
        if (elements.sourceClass) elements.sourceClass.addEventListener('change', updateSourceSections);

        // Target Section & Session change -> updates validation
        if (elements.targetSection) elements.targetSection.addEventListener('change', () => {
            updateProjectedDestinationBadges();
            updateSummaryAndValidation();
        });
        if (elements.targetSession) elements.targetSession.addEventListener('change', updateSummaryAndValidation);

        // Filter button
        if (elements.btnFilterStudents) elements.btnFilterStudents.addEventListener('click', filterStudents);

        // Reset filter button
        if (elements.btnResetFilters) {
            elements.btnResetFilters.addEventListener('click', () => {
                if (elements.sourceClass) elements.sourceClass.value = '';
                if (elements.sourceSection) elements.sourceSection.value = '';
                updateSourceSections();
                if (elements.sourceTechnology) elements.sourceTechnology.value = '';
                if (elements.sourceSearch) elements.sourceSearch.value = '';
                updateSourceSearchClear();
                if (elements.sourceStatus) elements.sourceStatus.value = 'active';
                filterStudents();
            });
        }

        // Quick search debounce on Enter
        if (elements.sourceSearch) {
            elements.sourceSearch.addEventListener('input', updateSourceSearchClear);
            elements.sourceSearch.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    filterStudents();
                }
            });
        }
        if (elements.sourceSearchClear) {
            elements.sourceSearchClear.addEventListener('click', () => {
                if (!elements.sourceSearch) return;
                elements.sourceSearch.value = '';
                updateSourceSearchClear();
                clearStudentPreview('Search cleared. Click "Filter Students" to load the full matching roster again.');
                if (elements.filterStatusText) {
                    elements.filterStatusText.innerHTML = '<span class="text-muted"><i class="ti ti-info-circle me-1"></i>Search cleared. Filter again to load students.</span>';
                }
                elements.sourceSearch.focus();
            });
        }

        // Master checkbox in table header
        if (elements.masterSelectCheckbox) {
            elements.masterSelectCheckbox.addEventListener('change', (e) => {
                const checked = e.target.checked;
                const checkboxes = document.querySelectorAll('.student-row-checkbox');
                checkboxes.forEach(cb => {
                    cb.checked = checked;
                    const id = Number(cb.value);
                    const row = cb.closest('tr.student-row');
                    if (checked) {
                        selectedStudentIds.add(id);
                        if (row) row.classList.add('selected');
                    } else {
                        selectedStudentIds.delete(id);
                        if (row) row.classList.remove('selected');
                    }
                });
                updateSummaryAndValidation();
            });
        }

        // Select All / Deselect All Visible Buttons
        if (elements.btnSelectAllVisible) {
            elements.btnSelectAllVisible.addEventListener('click', () => {
                if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = true;
                const checkboxes = document.querySelectorAll('.student-row-checkbox');
                checkboxes.forEach(cb => {
                    cb.checked = true;
                    selectedStudentIds.add(Number(cb.value));
                    const row = cb.closest('tr.student-row');
                    if (row) row.classList.add('selected');
                });
                updateSummaryAndValidation();
            });
        }

        if (elements.btnDeselectAllVisible) {
            elements.btnDeselectAllVisible.addEventListener('click', () => {
                if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = false;
                const checkboxes = document.querySelectorAll('.student-row-checkbox');
                checkboxes.forEach(cb => {
                    cb.checked = false;
                    selectedStudentIds.delete(Number(cb.value));
                    const row = cb.closest('tr.student-row');
                    if (row) row.classList.remove('selected');
                });
                updateSummaryAndValidation();
            });
        }

        // Row checkbox click delegation
        if (elements.studentTableBody) {
            elements.studentTableBody.addEventListener('change', (e) => {
                if (e.target && e.target.classList.contains('student-row-checkbox')) {
                    const cb = e.target;
                    const id = Number(cb.value);
                    const row = cb.closest('tr.student-row');
                    if (cb.checked) {
                        selectedStudentIds.add(id);
                        if (row) row.classList.add('selected');
                    } else {
                        selectedStudentIds.delete(id);
                        if (row) row.classList.remove('selected');
                        if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = false;
                    }
                    updateSummaryAndValidation();
                }
            });
        }

        // Open Confirm Modal Button
        if (elements.btnOpenConfirmModal) {
            elements.btnOpenConfirmModal.addEventListener('click', openConfirmModal);
        }

        // Confirm & Execute Button in Modal
        if (elements.btnExecutePromotion) {
            elements.btnExecutePromotion.addEventListener('click', executePromotion);
        }

        // Promotion History Modal Button
        if (elements.btnOpenHistoryModal) {
            elements.btnOpenHistoryModal.addEventListener('click', () => {
                const modal = bootstrap.Modal.getOrCreateInstance(elements.promotionHistoryModal);
                modal.show();
                loadPromotionHistory();
            });
        }

        if (elements.btnRefreshHistory) {
            elements.btnRefreshHistory.addEventListener('click', loadPromotionHistory);
        }
    }

    /**
     * 11. Initial Page Load Execution
     */
    function init() {
        bindEvents();

        // 1. If preloaded students injected via window.scholarPreloadedStudents (launched from Students page)
        if (Array.isArray(window.scholarPreloadedStudents) && window.scholarPreloadedStudents.length > 0) {
            window.scholarPreloadedStudents.forEach(st => {
                const id = Number(st.id);
                if (id > 0) {
                    currentStudentMap.set(id, st);
                    selectedStudentIds.add(id);
                }
            });
            if (elements.tableTotalCount) elements.tableTotalCount.textContent = window.scholarPreloadedStudents.length;
            if (elements.totalCountText) elements.totalCountText.textContent = window.scholarPreloadedStudents.length;
            if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = true;
        } else {
            // 2. Fallback: If preloaded students exist in table from server-side render
            const rows = document.querySelectorAll('#studentTableBody tr.student-row');
            if (rows.length > 0) {
                rows.forEach(row => {
                    const id = Number(row.getAttribute('data-id'));
                    if (id > 0) {
                        selectedStudentIds.add(id);
                        currentStudentMap.set(id, {
                            id: id,
                            name: row.getAttribute('data-name') || row.querySelector('.fw-bold.text-dark')?.textContent.trim() || '',
                            roll_no: row.getAttribute('data-roll') || row.querySelector('.fw-semibold.text-secondary')?.textContent.trim() || '',
                            class_name: row.getAttribute('data-class') || '',
                            section: row.getAttribute('data-section') || '',
                            session_id: Number(row.getAttribute('data-session-id')) || 0,
                            session_name: row.getAttribute('data-session-name') || '',
                            technology_name: row.getAttribute('data-technology') || '',
                            status: row.getAttribute('data-status') || 'active'
                        });
                    }
                });
                if (elements.tableTotalCount) elements.tableTotalCount.textContent = rows.length;
                if (elements.totalCountText) elements.totalCountText.textContent = rows.length;
                if (elements.masterSelectCheckbox) elements.masterSelectCheckbox.checked = true;
            }
        }

        updateTargetSections();
        updateProjectedDestinationBadges();
        updateSourceSearchClear();
        updateSummaryAndValidation();
    }

    // Run on script execution
    init();
})();
