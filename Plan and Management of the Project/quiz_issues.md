# Quiz System Audit and Issue Register

**Audit date:** 17 October 2026

**Scope:** Quiz creation, scheduling, audience selection, administration, student discovery, attempts, autosave, anti-cheat events, submission, grading, review, analytics, CSV export, authorization, tenant isolation, audit logging, and regression coverage.
**Baseline inspected:** Git branch `4.3.0-dev`; application version `4.4.0-rc20`.

## Verification Evidence

- Traced all quiz controllers, `QuizService`, quiz views/JavaScript, database tables, and current quiz-related tests.
- Reproduced quiz creation against a valid institution/session/class/section/subject audience. Before remediation, section `A` was persisted as `0`.
- Repaired and ran `tests/test_quiz_ownership.php`; exact section persistence, audience authorization, and cross-tenant ownership passed.
- Ran `tests/test_student_and_messaging_audit.php`; every quiz lifecycle/audit scenario passed. A later email-suppression assertion failed outside the quiz scope.
- Ran `tests/test_student_portal_navigation.php`, `tests/test_student_portal_module_access.php`, `tests/test_endpoint_security_guards.php`, and the anonymous/CSRF route-security audit; all passed.
- Ran `tools/audit_modernization.php`; syntax, UI consistency, backup integrity, and restore verification completed at a 100% pass rate.
- Added fail-closed audit failure injection for attempt start, submission, and reset; all three mutations rolled back without partial records.
- Removed the 5,000-row results-export cutoff by reading stable 500-row batches; the dashboard now discloses its 2,000-row interactive-view limit and all export paths include the complete result set.
- `tests/test_academic_lifecycle_and_verification.php` and `tests/test_portals_and_printables_hardening.php` still stop on earlier non-quiz fixture/assertion failures.

## Issue Register

Statuses: **Resolved** = code and proportional check complete; **Active** = confirmed and awaiting an approved policy decision; **Deferred** = valid scale/design limitation intentionally not expanded in this minimal remediation.

| ID | Severity | Status | Finding | Remediation / remaining action |
|---|---|---|---|---|
| QUIZ-001 | Critical | Resolved | Create binding converted section values such as `A` to `0`, silently widening the audience. | Corrected parameter types; exact persistence is covered by `test_quiz_ownership.php`. |
| QUIZ-002 | High | Resolved | Publish failures hid actionable validation and erased the completed form. | Safe validation messages now survive the 303 redirect with bounded form state; internal errors remain generic and logged. |
| QUIZ-003 | High | Resolved | Database title/option limits had no matching application validation. | Added service validation and matching HTML limits. |
| QUIZ-004 | Critical | Resolved | Restricted staff with zero technology assignments listed all quizzes (fail-open). | Restricted empty scope now returns no records. |
| QUIZ-005 | High | Resolved | A restricted actor could edit a known quiz ID outside their original technology scope. | Direct load and locked mutation both authorize the original quiz technology. |
| QUIZ-006 | Medium | Resolved | Department and technology list filters were accepted but ignored. | Added both predicates to the tenant-scoped list query. |
| QUIZ-007 | Critical | Resolved | Several shared reads trusted quiz/attempt IDs without direct tenant predicates. | Added institution joins/predicates to question, portal, saved-answer, analytics, and attempt reads. |
| QUIZ-008 | High | Resolved | Expired `ongoing` attempts could be resumed. | Resume now finalizes an expired attempt and returns completed state. |
| QUIZ-009 | Critical | Resolved | Crafted requests could save answers after the attempt/quiz deadline. | Autosave now enforces ownership, tenant, ongoing state, attempt deadline, and quiz deadline. |
| QUIZ-010 | High | Resolved | A flag request could reference a question outside the attempt quiz or mutate an expired attempt. | Authorization now joins attempt, quiz, and question and enforces the active window. |
| QUIZ-011 | High | Resolved | Violation requests could mutate completed/expired attempts. | The update is restricted to an ongoing, unexpired attempt and fails when no row is updated. |
| QUIZ-012 | Medium | Resolved | Concurrent start requests could collide on the student/quiz unique key. | Duplicate-key races now re-read and return the authorized existing attempt. |
| QUIZ-013 | High | Resolved | Answer selection had no reliable save feedback and could leave the UI inconsistent when persistence failed or rapid selections completed out of order. | Selection feedback is immediate, each question tracks its latest save request, confirmed answers show a saved state, and the prior state is restored on failure. |
| QUIZ-014 | High | Resolved | Submission network errors redirected away from an unsent exam. | The exam stays open and reports the error; redirect occurs only after confirmed submission. |
| QUIZ-015 | Medium | Resolved | View checked `in_progress` while the canonical attempt status is `ongoing`. | Status checks now use `ongoing`, restoring the Resume UI. |
| QUIZ-016 | High | Resolved | Review query/view field names disagreed, hiding the title and selected/correct answers. | Added explicit compatible aliases. |
| QUIZ-017 | Medium | Resolved | History used attempt deadline as submission date; review used nonexistent `completed_at`. | Both views now render `submit_time`. |
| QUIZ-018 | High | Resolved | Admin review accepted an attempt from another quiz within the institution. | Review lookup now requires the currently opened quiz ID. |
| QUIZ-019 | High | Resolved | Raw student fields in CSV allowed spreadsheet formula injection. | Export rows use the existing `sanitizeCsvRow()` helper. |
| QUIZ-020 | High | Resolved | Results CSV was released even if its required audit event failed. | Export now fails closed before headers/data are emitted. |
| QUIZ-021 | High | Resolved | Editing questions/answers/marks after attempts existed could invalidate stored scores. | Quiz mutation is locked once any student attempt exists. |
| QUIZ-022 | High | Resolved | Hard delete cascaded completed academic attempt history. | Delete is transactionally refused when attempts exist. |
| QUIZ-023 | Medium | Resolved | Reset was not directly tenant-scoped and audited requested IDs rather than deleted rows. | Delete joins the tenant-owned quiz and audits the actual affected count. |
| QUIZ-024 | Medium | Resolved | Results UI/export silently capped data at 2,000/5,000 attempts. | Full export/preview now retrieves stable 500-row batches without a row cutoff; the interactive dashboard explicitly discloses its 2,000-row working-set limit instead of presenting partial data as complete. |
| QUIZ-025 | Medium | Resolved | Ownership test fixture violated the active-academic-class trigger before reaching quiz assertions. | Fixture now creates/cleans valid academic classes and an auditable actor. |
| QUIZ-026 | Medium | Resolved | Attempt start, submission, and reset could commit even when their required audit write failed. | All three mutations and their audit events now share a transaction and fail closed; injected audit failures verify complete rollback. |
| QUIZ-027 | Low | Resolved | A quiz composed past its default start time failed with a generic message and lost input. | The exact schedule error and all entered data are now preserved; default time remains unchanged to avoid silently changing teacher intent. |
| QUIZ-028 | Low | Resolved | Quiz validation failures rendered as a large page-level Bootstrap alert instead of using the existing application notification system. | The quiz builder now sends preserved validation messages through the shared `showToast()` notification component. |
| QUIZ-029 | High | Resolved | Student Start/Resume links were canonicalized to `/take-quiz`, but that clean route was missing, so the generic admin-module fallback returned students to the portal overview. | Added the dedicated standalone `/take-quiz` rewrite and made both student actions link to that canonical route directly. |
| QUIZ-030 | High | Resolved | The clean `/take-quiz` page resolved relative CSS, JavaScript, and POST URLs from the application root, leaving the exam unstyled and its controls unable to save or submit. | Standalone exam assets and requests now use installation-aware canonical paths, and the existing toast/confirmation UI dependencies load locally. |
| QUIZ-031 | High | Resolved | Exam autosave, violation, and submit requests omitted the quiz token but the controller resolved the token before handling actions, returning portal HTML that the client attempted to parse as JSON. | POST actions now execute before GET-only quiz resolution, every POST branch returns JSON, and the client rejects non-JSON responses with a safe session message. |
| QUIZ-032 | Medium | Resolved | The exam markup used dedicated class names with no corresponding stylesheet rules, producing raw option text, an unstructured navigator, and poor responsive spacing. | Added a scoped standalone exam-room design covering the sticky header, timer, proctoring notice, answer states, navigator, cards, and mobile layout. |
| QUIZ-033 | Medium | Resolved | The exam claimed full-screen enforcement but never entered or restored full-screen mode, and browsers reject unprompted full-screen calls on page load. | Added a blocking, accessible full-screen entry/resume gate using the native Fullscreen API; exiting after entry records a violation and requires a user gesture to resume, as required by browser security. |
| QUIZ-034 | High | Resolved | One focus/fullscreen loss could be counted twice because blur, visibility, and fullscreen events shared only a fixed two-second debounce; the duplicate could reach the violation limit and close the attempt. | All related browser signals now belong to one focus-loss episode, which resets only after the document is stably visible, focused, and back in fullscreen. |

## Remaining Decisions

No confirmed quiz defect in this audit remains open. True server-side interactive filtering can be considered later if a tenant exceeds the disclosed 2,000-row dashboard working set; exports are already complete.

Resolved rows remain in this file as historical audit evidence.
