/**
 * ScholarAIMS - Academic & LMS Quiz Engine Client Logic
 * Handles Exam Room Countdown, Real-Time Answer Autosave,
 * Anti-Cheat Tab-Switch Detection, and Results Management.
 */

(function () {
    'use strict';

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    }

    function notify(message, type = 'error') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function postExamAction(endpoint, formData, timeoutMs = 15000) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), timeoutMs);
        return fetch(endpoint, { method: 'POST', body: formData, credentials: 'same-origin', signal: controller.signal })
            .then(async response => {
                const contentType = response.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    throw new Error('The exam session could not be verified. Please reload and try again.');
                }
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'The request failed.');
                return result;
            })
            .catch(error => {
                if (controller.signal.aborted) {
                    throw new Error('The exam request timed out. Check your connection and try again.');
                }
                throw error;
            })
            .finally(() => clearTimeout(timeout));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXAM ROOM ENGINE (`take_quiz.php`)
    // ─────────────────────────────────────────────────────────────────────────
    window.initExamRoom = function (config) {
        if (!config || !config.attemptId) return;

        // Teardown previous listeners & timers for Exam Room
        if (typeof $ !== 'undefined') {
            $(document).off('.examRoom');
            $(window).off('.examRoom');
        }
        if (window._examTimerInterval) {
            clearInterval(window._examTimerInterval);
            window._examTimerInterval = null;
        }

        const attemptId = config.attemptId;
        const examEndpoint = document.body.dataset.quizEndpoint || 'take-quiz';
        const endTime = Number(config.deadlineEpochMs);
        const durationMinutes = config.durationMinutes || 30;
        const violationLimit = config.violationLimit || 3;
        let currentQuestion = 1;
        const totalQuestions = config.totalQuestions || 1;

        const timerEl = document.getElementById('examCountdown');
        const bubbles = document.querySelectorAll('.q-nav-bubble');
        const questionCards = document.querySelectorAll('.exam-question-slide');
        const fullscreenGate = document.getElementById('examFullscreenGate');
        const fullscreenButton = document.getElementById('examFullscreenBtn');
        const enterFullscreenButton = document.getElementById('examEnterFullscreenBtn');
        const selectionVersions = new WeakMap();
        const answerSaveQueues = new Map();
        let fullscreenEntered = false;
        let examFinished = false;
        let acceptingAnswers = true;

        function setFullscreenGate(visible) {
            if (!fullscreenGate) return;
            fullscreenGate.classList.toggle('is-visible', visible);
            document.body.classList.toggle('exam-gated', visible);
        }

        async function enterFullscreen() {
            if (document.fullscreenElement) {
                setFullscreenGate(false);
                return;
            }
            if (!document.documentElement.requestFullscreen) {
                setFullscreenGate(false);
                notify('Full-screen mode is not supported by this browser.', 'warning');
                return;
            }
            try {
                await document.documentElement.requestFullscreen();
                fullscreenEntered = true;
                setFullscreenGate(false);
            } catch (error) {
                setFullscreenGate(true);
                notify('Select “Enter Full Screen” to continue the assessment.', 'warning');
            }
        }

        if (!document.fullscreenEnabled) setFullscreenGate(false);
        [fullscreenButton, enterFullscreenButton].forEach(button => {
            if (button) button.addEventListener('click', enterFullscreen);
        });

        // Navigation
        window.goToQuestion = function (num) {
            if (num < 1 || num > totalQuestions) return;
            currentQuestion = num;
            questionCards.forEach(c => c.style.display = 'none');
            const target = document.getElementById(`qSlide_${num}`);
            if (target) target.style.display = 'block';

            bubbles.forEach(b => b.classList.remove('active'));
            const activeBubble = document.querySelector(`.q-nav-bubble[data-q="${num}"]`);
            if (activeBubble) activeBubble.classList.add('active');

            window.scrollTo({ top: 0, behavior: 'smooth' });
        };

        // Delegated Exam Room Action Listener
        if (typeof $ !== 'undefined') {
            $(document).on('click.examRoom', '[data-exam-action]', function (e) {
                const action = this.dataset.examAction;
                if (action === 'submit') {
                    e.preventDefault();
                    window.submitExam();
                } else if (action === 'prev') {
                    e.preventDefault();
                    window.goToQuestion(currentQuestion - 1);
                } else if (action === 'next') {
                    e.preventDefault();
                    window.goToQuestion(currentQuestion + 1);
                } else if (action === 'go-to') {
                    e.preventDefault();
                    const q = parseInt(this.dataset.q || '1', 10);
                    window.goToQuestion(q);
                }
            });

            // Option Click & Real-Time Save
            $(document).on('click.examRoom', '.exam-option-card', function () {
                if (!acceptingAnswers) return;
                const optCard = this;
                const qSlide = optCard.closest('.exam-question-slide');
                if (!qSlide) return;

                const questionId = qSlide.dataset.questionId;
                const selectedOpt = optCard.dataset.opt;

                const qNum = qSlide.dataset.qNum;
                const bubble = document.querySelector(`.q-nav-bubble[data-q="${qNum}"]`);
                const optionCards = Array.from(qSlide.querySelectorAll('.exam-option-card'));
                const previousCard = optionCards.find(card => card.classList.contains('selected')) || null;
                const requestVersion = (selectionVersions.get(qSlide) || 0) + 1;
                selectionVersions.set(qSlide, requestVersion);

                optionCards.forEach(card => {
                    card.classList.remove('selected', 'is-saving', 'is-saved');
                    card.setAttribute('aria-checked', 'false');
                });
                optCard.classList.add('selected', 'is-saving');
                optCard.setAttribute('aria-checked', 'true');
                if (bubble) bubble.classList.add('answered');

                // Save to server
                const fd = new FormData();
                fd.append('action', 'save_answer');
                fd.append('csrf_token', getCsrfToken());
                fd.append('attempt_id', attemptId);
                fd.append('question_id', questionId);
                fd.append('option', selectedOpt);

                const previousSave = answerSaveQueues.get(qSlide) || Promise.resolve();
                const saveRequest = previousSave.catch(() => {}).then(() => postExamAction(examEndpoint, fd)).then(res => {
                    if (res.status !== 'success') throw new Error(res.message || 'Answer was not saved.');
                    return res;
                });
                answerSaveQueues.set(qSlide, saveRequest);

                saveRequest
                    .then(res => {
                        if (selectionVersions.get(qSlide) !== requestVersion) return;
                        optCard.classList.remove('is-saving');
                        optCard.classList.add('is-saved');
                    })
                    .catch(error => {
                        if (selectionVersions.get(qSlide) !== requestVersion) return;
                        optionCards.forEach(card => {
                            card.classList.remove('selected', 'is-saving', 'is-saved');
                            card.setAttribute('aria-checked', 'false');
                        });
                        if (previousCard) {
                            previousCard.classList.add('selected');
                            previousCard.setAttribute('aria-checked', 'true');
                        } else if (bubble) {
                            bubble.classList.remove('answered');
                        }
                        notify(error.message || 'Answer was not saved. Please try again.', 'error');
                    });
            });
        }

        // Live Countdown Timer
        function updateTimer() {
            const now = Date.now();
            const diff = endTime - now;

            if (diff <= 0) {
                if (timerEl) timerEl.innerText = "00:00";
                autoSubmitExam(true);
                return;
            }

            const minutes = Math.floor(diff / (1000 * 60));
            const seconds = Math.floor((diff % (1000 * 60)) / 1000);
            const timeStr = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;

            if (timerEl) {
                timerEl.innerText = timeStr;
                if (minutes < 2) {
                    timerEl.classList.add('urgent');
                }
            }
        }

        window._examTimerInterval = setInterval(updateTimer, 1000);
        updateTimer();

        // Treat blur, visibility, and fullscreen signals as one focus-loss episode.
        let violationEpisodeActive = false;
        let violationRecoveryTimer = null;

        function scheduleViolationRecovery() {
            if (violationRecoveryTimer) clearTimeout(violationRecoveryTimer);
            if (!violationEpisodeActive
                || document.visibilityState !== 'visible'
                || !document.hasFocus()
                || (fullscreenEntered && !document.fullscreenElement)) return;

            violationRecoveryTimer = setTimeout(() => {
                if (document.visibilityState === 'visible'
                    && document.hasFocus()
                    && (!fullscreenEntered || document.fullscreenElement)) {
                    violationEpisodeActive = false;
                }
            }, 1500);
        }

        function handleViolation() {
            if (!fullscreenEntered || examFinished || violationEpisodeActive) return;
            violationEpisodeActive = true;
            if (violationRecoveryTimer) clearTimeout(violationRecoveryTimer);

            const fd = new FormData();
            fd.append('action', 'record_violation');
            fd.append('csrf_token', getCsrfToken());
            fd.append('attempt_id', attemptId);

            postExamAction(examEndpoint, fd)
                .then(data => {
                    if (data.status !== 'success') throw new Error(data.message || 'The violation could not be recorded.');
                    if (data.disqualified) {
                        notify("Disqualified: You exceeded the allowed tab-switching limit.", 'error');
                        if (typeof $ !== 'undefined') {
                            $(document).off('.examRoom');
                            $(window).off('.examRoom');
                        }
                        if (window._examTimerInterval) clearInterval(window._examTimerInterval);
                        setTimeout(() => window.location.reload(), 1200);
                    } else if (typeof window.showToast === 'function') {
                        window.showToast(`Warning: Tab switch recorded (${data.violations_count}/${data.violation_limit})`, 'warning');
                    }
                })
                .catch(error => notify(error.message || 'The violation could not be recorded.', 'error'));
        }

        document.addEventListener('fullscreenchange', function () {
            const isFullscreen = Boolean(document.fullscreenElement);
            if (fullscreenButton) {
                fullscreenButton.innerHTML = isFullscreen
                    ? '<i class="fas fa-compress me-1"></i> Full Screen Active'
                    : '<i class="fas fa-expand me-1"></i> Full Screen';
            }
            if (fullscreenEntered && !isFullscreen && !examFinished) {
                setFullscreenGate(true);
                handleViolation();
            } else if (isFullscreen) {
                scheduleViolationRecovery();
            }
        });

        if (typeof $ !== 'undefined') {
            $(document).on('visibilitychange.examRoom', function () {
                if (document.visibilityState === 'hidden') {
                    handleViolation();
                } else {
                    scheduleViolationRecovery();
                }
            });

            $(window).on('blur.examRoom', function () {
                handleViolation();
            });

            $(window).on('focus.examRoom', function () {
                scheduleViolationRecovery();
            });
        }

        // Submit Action
        window.submitExam = function () {
            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm('Submit Assessment', 'Are you sure you want to finish and submit your quiz?', () => autoSubmitExam(false));
            } else {
                autoSubmitExam();
            }
        };

        let submissionInFlight = false;
        function waitForAnswerSaves(maxWaitMs) {
            const pendingSaves = Array.from(answerSaveQueues.values());
            if (pendingSaves.length === 0) return Promise.resolve({ timedOut: false, results: [] });

            return new Promise(resolve => {
                let settled = false;
                const timer = setTimeout(() => {
                    settled = true;
                    resolve({ timedOut: true, results: [] });
                }, maxWaitMs);

                Promise.allSettled(pendingSaves).then(results => {
                    if (settled) return;
                    clearTimeout(timer);
                    resolve({ timedOut: false, results });
                });
            });
        }

        async function autoSubmitExam(forceTimeout = false) {
            if (submissionInFlight) return;
            submissionInFlight = true;
            acceptingAnswers = false;

            const saveOutcome = await waitForAnswerSaves(5000);
            if (!forceTimeout && (saveOutcome.timedOut || saveOutcome.results.some(result => result.status === 'rejected'))) {
                submissionInFlight = false;
                acceptingAnswers = true;
                notify(saveOutcome.timedOut
                    ? 'Your latest answer is still saving. Check your connection and submit again.'
                    : 'Your latest answer was not saved. Review the highlighted question and submit again.', 'error');
                return;
            }

            const fd = new FormData();
            fd.append('action', 'submit_quiz');
            fd.append('csrf_token', getCsrfToken());
            fd.append('attempt_id', attemptId);

            postExamAction(examEndpoint, fd)
                .then(res => {
                    if (res.status === 'success') {
                        examFinished = true;
                        if (window._examTimerInterval) clearInterval(window._examTimerInterval);
                        if (typeof $ !== 'undefined') {
                            $(document).off('.examRoom');
                            $(window).off('.examRoom');
                        }
                        const returnUrl = document.body.dataset.quizReturnUrl || 'student_portal.php#quizzes';
                        window.location.href = `${returnUrl}?msg=submitted&score=${encodeURIComponent(res.score)}`;
                    } else {
                        submissionInFlight = false;
                        if (!forceTimeout) acceptingAnswers = true;
                        notify(res.message || 'Error submitting quiz.', 'error');
                    }
                })
                .catch(error => {
                    submissionInFlight = false;
                    if (!forceTimeout) acceptingAnswers = true;
                    notify(error.message || 'The quiz could not be submitted. Check your connection and try again.', 'error');
                });
        }
    };

})();
