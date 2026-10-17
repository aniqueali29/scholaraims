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

    function postExamAction(endpoint, formData) {
        return fetch(endpoint, { method: 'POST', body: formData, credentials: 'same-origin' })
            .then(async response => {
                const contentType = response.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    throw new Error('The exam session could not be verified. Please reload and try again.');
                }
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'The request failed.');
                return result;
            });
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
        const endTime = new Date(config.endTime).getTime();
        const durationMinutes = config.durationMinutes || 30;
        const violationLimit = config.violationLimit || 3;
        let currentQuestion = 1;
        const totalQuestions = config.totalQuestions || 1;

        const timerEl = document.getElementById('examCountdown');
        const bubbles = document.querySelectorAll('.q-nav-bubble');
        const questionCards = document.querySelectorAll('.exam-question-slide');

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
                const optCard = this;
                const qSlide = optCard.closest('.exam-question-slide');
                if (!qSlide) return;

                const questionId = qSlide.dataset.questionId;
                const selectedOpt = optCard.dataset.opt;

                const qNum = qSlide.dataset.qNum;
                const bubble = document.querySelector(`.q-nav-bubble[data-q="${qNum}"]`);

                // Save to server
                const fd = new FormData();
                fd.append('action', 'save_answer');
                fd.append('csrf_token', getCsrfToken());
                fd.append('attempt_id', attemptId);
                fd.append('question_id', questionId);
                fd.append('option', selectedOpt);

                postExamAction(examEndpoint, fd)
                    .then(res => {
                        if (res.status !== 'success') throw new Error(res.message || 'Answer was not saved.');
                        qSlide.querySelectorAll('.exam-option-card').forEach(c => c.classList.remove('selected'));
                        optCard.classList.add('selected');
                        if (bubble) bubble.classList.add('answered');
                    })
                    .catch(error => notify(error.message || 'Answer was not saved. Please try again.', 'error'));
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

        // Anti-Cheat Tab-Switch & Blur Detection
        let isTabSwitching = false;
        function handleViolation() {
            if (isTabSwitching) return;
            isTabSwitching = true;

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
                .catch(error => notify(error.message || 'The violation could not be recorded.', 'error'))
                .finally(() => {
                    setTimeout(() => { isTabSwitching = false; }, 2000);
                });
        }

        if (typeof $ !== 'undefined') {
            $(document).on('visibilitychange.examRoom', function () {
                if (document.visibilityState === 'hidden') {
                    handleViolation();
                }
            });

            $(window).on('blur.examRoom', function () {
                handleViolation();
            });
        }

        // Submit Action
        window.submitExam = function () {
            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm('Submit Assessment', 'Are you sure you want to finish and submit your quiz?', () => autoSubmitExam(false));
            } else {
                autoSubmitExam(false);
            }
        };

        let submissionInFlight = false;
        function autoSubmitExam(forced) {
            if (submissionInFlight) return;
            submissionInFlight = true;

            const fd = new FormData();
            fd.append('action', 'submit_quiz');
            fd.append('csrf_token', getCsrfToken());
            fd.append('attempt_id', attemptId);
            if (forced) fd.append('forced_timeout', '1');

            postExamAction(examEndpoint, fd)
                .then(res => {
                    if (res.status === 'success') {
                        if (window._examTimerInterval) clearInterval(window._examTimerInterval);
                        if (typeof $ !== 'undefined') {
                            $(document).off('.examRoom');
                            $(window).off('.examRoom');
                        }
                        const returnUrl = document.body.dataset.quizReturnUrl || 'student_portal.php#quizzes';
                        window.location.href = `${returnUrl}?msg=submitted&score=${encodeURIComponent(res.score)}`;
                    } else {
                        submissionInFlight = false;
                        notify(res.message || 'Error submitting quiz.', 'error');
                    }
                })
                .catch(error => {
                    submissionInFlight = false;
                    notify(error.message || 'The quiz could not be submitted. Check your connection and try again.', 'error');
                });
        }
    };

})();
