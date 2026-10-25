# ScholarAIMS Skeleton Loading Plan

## Current decision

The blanket generic skeleton rollout was rejected and removed. A shared helper must never guess that an arbitrary request is a form, ledger, dashboard, or table. Until a page has a verified page-owned skeleton, it uses an honest spinner with a specific loading label.

Existing page-owned loaders such as Invoices, Students, and Fee Reports remain intact.

## Non-negotiable rules

1. **Real requests only:** loading UI is shown only while a real request is pending.
2. **Exact DOM ownership:** a skeleton belongs to one page/component and mirrors that component's real desktop and mobile markup.
3. **Never infer a page shape from a route name or generic type.** No global `form`, `ledger`, `details`, or `table` mockup may be injected across unrelated pages.
4. **One loader only:** a component cannot show both a generic loader and its page-owned skeleton.
5. **Preserve settled content:** background refresh and polling keep existing data visible and use a subtle busy state.
6. **Complete lifecycle:** success, empty, error, abort, navigation, and modal close all clear the loading state.
7. **No fake values:** no guessed names, counts, money, rows, status badges, or controls.
8. **Mobile is designed separately:** mobile skeletons follow the real stacked/card layout, not a squeezed desktop table.
9. **Accessible:** use `aria-busy`, `role="status"`, and a readable loading label.
10. **No artificial delay:** content appears immediately when ready.

## Approved existing page-owned skeletons

| Surface | Status | Rule |
| --- | --- | --- |
| Invoices | Keep | Preserve the existing invoice list skeleton; do not prepend another loader. |
| Students directory | Keep | Preserve its own deferred directory loading shell. |
| Student Fee Position / fee reports | Keep | Preserve report-owned loader matching the report layout. |
| Alumni Directory | Implemented | Route-owned loader matches header, KPI cards, filters, card/list results, and mobile stacking. |
| Finance Dashboard | Implemented | Route-owned loader matches header controls, four hero KPIs, analytics panels, and responsive stacking. |
| Fee Management | Implemented | Route-owned loader matches header actions, segmented controls, toolbar, package rows, and mobile cards. |
| Student Admissions | Implemented | Route-owned loader matches the intake header, four KPI cards, funnel, filters, records, and mobile cards. |
| Subject Attendance Records | Implemented | Route-owned loader matches header actions, four summary cards, filter sidebar, records table, and mobile rows. |
| Registration & Examinations Dashboard | Implemented | Route-owned loader matches the welcome hero, quick actions, six KPIs, workflow panels, results, and mobile stacking. |
| Expense Management | Implemented | Route-owned loader matches header actions, expense/vendor tabs, filters, four KPIs, analytics, register, and mobile cards. |
| Staff Payroll & EOBI | Implemented | Route-owned loader matches header action, four KPIs, payroll tabs, monthly register, and mobile cards. |
| Accounting Daybook | Implemented | Route-owned loader matches header action, four KPIs, ledger tabs, balance summaries, voucher rows, and mobile cards. |
| Global Attendance Scanning | Implemented | Route-owned loader matches date controls, four KPIs, scanner, active windows, live logs, and mobile stacking. |
| Student Exit Authorizations | Implemented | Route-owned loader matches header action, four status cards, filters, authorization register, and mobile cards. |
| SBTE Registration Register | Implemented | Route-owned loader matches report actions/tabs, scope, filters, lifecycle summaries, wide register, and mobile cards. |
| SBTE Technology & Class Summary | Implemented | Route-owned loader matches report actions/tabs, scope, filters, lifecycle and fee summaries, wide breakdown, and mobile cards. |
| Admission Collect Fees | Implemented | Route-owned loader matches the voucher lookup, returned student/voucher identity, three totals, collection form, and mobile stacking. |
| Invoice Student Financial Ledger | Implemented | Request-bound modal loader matches the three financial summaries, three ledger tabs, invoice table, and mobile cards; it clears on success or failure. |
| Student Admission Lifecycle | Implemented | Request-bound modal loader matches the lifecycle action grid and responsive two-/one-column layouts; it clears on success or failure. |
| SBTE Registration Modal | Implemented | Request-bound modal loader matches student identity, progress, prerequisite fields, fee round, milestones, and mobile stacking; it clears on success or failure. |
| Expense Bill Details | Implemented | Request-bound modal loader matches four bill facts, vendor/accounting panels, six-column line items, mobile cards, and modal-close cleanup. |
| Payroll Run Details | Implemented | Request-bound bank and cheque schedule loaders match their six- and nine-column registers, open the relevant tab immediately, and become mobile cards. |
| Attendance Session Roster | Implemented | Request-bound loader targets the real inspector container and matches six KPIs, filters, five-column roster, mobile cards, and modal-close cleanup. |
| Exit Authorization Student Lookup | Implemented | Request-bound loader matches the modal's real student result list; no fictitious details screen is introduced. |
| Invoice Voucher Lookup & Collection | Implemented | Request-bound inline loader follows the real voucher lookup request without blocking or fabricating the immediately available payment modal. |
| Student Profile Editor | Implemented | Request-bound modal loader matches the photograph controls, personal fields, placement section, responsive stacking, and modal-close cleanup. |
| Admission Details & Enrollment | Implemented | Request-bound overlay loader matches the enrollment field grid and account-creation notice, including one-column mobile layout and close cleanup. |
| Examination Marks Roster | Implemented | Request-bound table loader renders six exact twelve-column roster rows inside the real table body and preserves the horizontally scrollable mobile layout. |
| Scheduled Billing Preview | Implemented | Request-bound preview exposes the real summary/table region and renders exact eight-column billing rows; error and reset paths clear it safely. |
| Bulk One-off Fee Preview | Implemented | Request-bound preview renders exact six-column eligible-student rows and preserves the existing selectable register layout. |
| Student Performance Entry Roster | Implemented | Request-bound loader matches the quick-fill toolbar and three-column marks roster, including the compact mobile toolbar. |
| Promotion Management Student History | Implemented | Request-bound modal loader renders exact seven-column audit rows for promotions, graduations, and re-admissions. |
| Email Delivery History | Implemented | Request-bound loader mirrors the seven-column lifecycle activity table, pagination controls, responsive mobile cards, and keeps monitoring read-only. |
| SMS/WhatsApp Recipient Search | Implemented | Request-bound loader mirrors the real recipient suggestion rows with identity icon, primary/secondary text, and mobile-safe spacing. |
| Staff Management Editor | Implemented | Request-bound modal loader mirrors the photograph panel, account/role fields, program assignment fields, and responsive personal details grid. |
| Role Permission Editor | Implemented | Request-bound modal loader mirrors the designation field, permissions heading, and two-column permission matrix with one-column mobile stacking. |
| Audit Logs | Implemented | Route-owned loader mirrors the four evidence KPIs, event tabs, filters, five-column audit register, pagination, and mobile cards. |
| System Backups | Implemented | Route-owned loader mirrors the protection banner, two configuration panels, archive controls, seven-column backup register, and mobile stacking. |
| Grading Schemes | Implemented | Request-bound loader mirrors the real three-/two-/one-column scheme cards, category lists, totals, and actions while the schemes request is pending. |
| Manual Examination Events | Implemented | Request-bound loader renders exact eight-column rows inside the existing horizontally scrollable events register. |
| Security Center | Implemented | Route-owned loader mirrors the three live KPIs, session/alert tabs, search toolbar, five-column session register, and mobile session cards. |
| Institution Profile | Implemented | Route-owned loader mirrors the institution hero, seven settings tabs, three branding cards, identification fields, location panel, and responsive stacking. |
| Module Management | Implemented | Route-owned loader mirrors the institution and student-portal module registers, status/access controls, and mobile module cards. |
| Promotion Management | Implemented | Route-owned loader mirrors the paired source/target configuration cards, transition summary, eight-column student preview, and real mobile overflow behavior. |
| Classes & Sections | Implemented | Route-owned loader mirrors the four academic metrics and responsive class-to-section card map with mobile stacking. |
| Academic Subjects | Implemented | Route-owned loader mirrors the four mapping metrics, search/filter toolbar, grouped subject cards, and one-column mobile catalog. |
| Timetable | Implemented | Route-owned loader follows the requested class/teacher schedule or availability heatmap; mobile uses the real single-day tab layout. |
| Library Book Inventory | Implemented | Route-owned loader mirrors the three header actions, catalog filters, eight-column inventory register, and mobile book cards. |
| Homework | Implemented | Route-owned loader mirrors the class/section/program/search controls and six-column assignment register with mobile assignment cards. |
| Online Classes | Implemented | Route-owned loader mirrors the class/section/program/search controls and six-column virtual-session register with mobile session cards. |
| Quizzes | Implemented | Route-owned loader mirrors the class/section/program/search controls and six-column assessment register with mobile quiz cards. |
| Performance Analysis | Implemented | Route-owned loader mirrors four KPIs, filters, analytics, grade distribution, and roster; its live request uses exact six-column roster rows. |
| Main Dashboard | Implemented | Route-owned loader mirrors the shared welcome hero and switches KPI density for executive, faculty, finance, and admissions workspaces; panels stack on mobile. |
| My Approvals | Implemented | Route-owned loader mirrors summary pills, status tabs, search, eight-column approval queue, and mobile approval cards. |
| Admission Form Vouchers | Implemented | Route-owned loader mirrors header actions, ten intake filters, result metadata, eight-column voucher register, pagination, and mobile intake cards. |
| Admission Reports | Implemented | Route-owned loader reads the selected funnel, comparison, or workflow view and mirrors its filters, summaries, and corresponding report tables on desktop and mobile. |
| Library Transactions | Implemented | Route-owned loader mirrors lending actions, status/search controls, seven-column circulation register, pagination, and mobile transaction cards. |
| Library Analytics | Implemented | Route-owned loader mirrors four circulation KPIs, two trend panels, seven-column recent activity, and mobile analytics cards. |
| Library Stock Audits | Implemented | Query-aware route loader renders either the eight-column audit-session register or the live workbench with progress, four KPIs, scanner, filters, and inventory rows. |
| Staff Library Portal | Implemented | Route-owned loader mirrors three personal KPIs, catalog/history tabs, catalog filters, five-column inventory, and mobile book cards. |
| Roll Number Settings | Implemented | Route-owned loader mirrors the three settings tabs, institutional pattern form, live simulator, and removes the simulator column at the page's mobile breakpoint. |
| Admit Card Designer | Implemented | Route-owned loader mirrors the four-tab editor and desktop admit-card preview; tablet/mobile keeps the real editor-only layout because preview is opened in a modal. |
| Student ID Card Designer | Implemented | Route-owned loader mirrors the four-tab editor, two-sided desktop preview, and responsive batch-print panel; mobile follows the real modal-preview workflow. |
| Bulk QR Generator | Implemented | Route-owned loader mirrors the three stacked control cards and desktop A4 sticker canvas; tablet/mobile omits the canvas because the real page exposes it through a modal. |
| Academic Programs | Implemented | Route-owned loader mirrors four overview metrics and nested program-group cards with responsive two-/one-column program tiles. |
| Assessment Setup | Implemented | Route-owned loader mirrors the assessment hero, two workflow tabs, guidance banner, and responsive grading-scheme cards; existing request-bound scheme/event loaders remain authoritative after load. |
| Admission Form Builder | Implemented | Route-owned loader mirrors the step architecture editor and portal-control rail, stacking the control cards below the editor on tablet and mobile. |
| Finance Settings | Implemented | Query-aware route loader mirrors the seven-tab settings shell and selects form, statutory-table, or CSV-import geometry for the requested tab with mobile card/table adaptations. |
| Announcements | Implemented | Route-owned loader mirrors the search/action header, horizontal priority notice cards, pagination, and stacked mobile notice metadata. |
| Email Center | Implemented | Route-owned loader mirrors transport metadata, four lifecycle KPIs, record tabs/search, six-column activity, and mobile delivery cards; request-bound activity loading remains authoritative after mount. |
| SMS & WhatsApp History | Implemented | Query-aware route loader renders either the centered recipient-search landing or the selected recipient summary and message timeline, including the compact mobile timeline. |
| Staff Profile & HR Dossier | Implemented | Query-aware route loader distinguishes the self-service two-column profile studio from an administrator-opened HR dossier with hero facts, four KPIs, and responsive dossier panels. |
| Roles & Permissions | Implemented | Query-aware route loader mirrors four role metrics, role/designation tabs, searchable role cards, the designation register, and their mobile card layouts; the request-bound permission editor remains authoritative after mount. |
| Student Credential Settings | Implemented | Query-aware route loader mirrors the policy tiles and preview, security rules, batch distribution form, or credential lookup register for the selected tab with one-column mobile layouts. |
| Finance Help | Implemented | Route-owned loader mirrors the guide banner, search/expand controls, quick navigation, role shortcuts, and accordion topics with compact mobile stacking. |
| Student Locations | Implemented | Route-owned loader mirrors the four-field location entry form and editable six-column location register; mobile keeps the real horizontally scrollable register behavior. |
| Subject Attendance | Implemented | Query-aware route loader mirrors the default individual-search workflow or selected-class manual roster, three attendance modes, date navigation, and live summary with responsive stacking. |
| Exam & Sessional Marks | Implemented | Route-owned loader mirrors the action header, four result KPIs, four filters, policy legend, and exact twelve-column marks roster while preserving real horizontal mobile overflow. |
| Daily Scan Records | Implemented | Route-owned loader mirrors four attendance KPIs, desktop filter rail, five-column daily log, and pagination; mobile follows the real offcanvas-filter and record-card layout. |
| Staff Management | Implemented | Route-owned loader mirrors the five header filters and seven-column personnel register with avatar, access, program, technology, designation, contact, actions, and responsive staff cards. |
| License Status | Implemented | Route-owned loader mirrors the license overview and health cards, entitlement tiles, technical-details disclosure, activity history, and responsive stacking without exposing real license values. |
| SMS Gateway Diagnostics | Implemented | Route-owned loader mirrors provider metadata, four lifecycle KPIs, worker-health evidence, status filters, seven-column delivery register, and mobile delivery cards without implying delivery success. |
| Homework Submission Review | Implemented | Route-owned loader mirrors assignment metadata, four analytics cards, submission status filters, six-column review register, pagination, and mobile submission cards. |
| Quiz Question Builder | Implemented | Route-owned loader mirrors the settings rail, audience/policy notices, question-builder toolbar, editable question cards, and one-column mobile authoring flow. |
| Quiz Results Dashboard | Implemented | Route-owned loader mirrors quiz metadata, four result KPIs, status/search controls, exact eight-column submission register, pagination, and mobile result cards. |
| Student Performance Detail | Implemented | Route-owned loader mirrors the profile dossier hero, record facts, four KPIs, analytics, academic summary, contextual widgets, attachments, and stacked mobile dossier. |
| Create Student | Implemented | Route-owned loader mirrors the five real admission sections—personal, father, previous academics, placement/fees, and documents—with responsive field grids and mobile actions. |
| Provisional Admission | Implemented | Route-owned loader mirrors candidate and capacity identity, placement fields, roll preview, admission/tuition fee-plan builder, payable summary, and the single-column mobile workflow. |
| Student Fee Account | Implemented | Student-portal request loader mirrors payment guidance, three account totals, the seven-column invoice register, and fee cards on narrow mobile screens. |
| Student Profile | Implemented | Student-portal request loader mirrors the identity summary and editable personal-details form, stacking the two panels and form controls on mobile. |
| Student Subjects | Implemented | Student-portal request loader mirrors the breadcrumb, subject search, responsive three/two/one-column subject cards, and each card's timetable action. |
| Student Timetable | Implemented | Student-portal request loader mirrors the gradient timetable header and seven-day lesson grid using the real four/two/one-column breakpoints. |
| Student Attendance | Implemented | Query-aware student-portal loader mirrors daily or subject mode, four status totals, attendance progress, the matching three/four-column register, pagination, and mobile record cards. |
| Student Performance | Implemented | Student-portal loader mirrors four academic averages, the subject-analysis chart, four-column exam history, and responsive performance cards. |
| Student Homework | Implemented | Student-portal loader mirrors four assignment status totals, the four-column assignment register, row actions, and stacked mobile assignment cards. |
| Student Quizzes | Implemented | Student-portal loader mirrors available/history tabs, examination guidance, the seven-column assessment register, and compact mobile quiz cards. |
| Student Overview Dashboard | Implemented | Module-aware student-portal loader mirrors the welcome hero, four quick metrics, enabled fee/action panels, schedule/notices, and enabled online-class/homework side panels. |
| Student Scan Attendance | Implemented | Student-portal loader mirrors the scanner heading, status, centered camera frame, and request feedback while maintaining a usable full-width mobile scanner. |
| Student Announcements | Implemented | Student-portal loader mirrors the announcement heading and priority-striped notice cards with category metadata, copy, dates, actions, and stacked mobile metadata. |
| Student Online Classes | Implemented | Student-portal loader mirrors four schedule metrics and the four-column class/topic, schedule/platform, status, and action register with mobile class cards. |
| Student Library | Implemented | Student-portal loader mirrors three account totals, catalog/history tabs, search/category controls, the six-column book register, and responsive mobile book cards. |
| Student Quiz Review | Implemented | Student-portal loader mirrors the result banner, four score metrics, question breakdown, and stacked mobile review flow. |
| Fee Reports Workspace | Implemented | Query-aware route loader mirrors the shared report navigation, filters, six totals, and active seven/eight/nine-column register, then hands off to each report's request-bound loader. |
| Fee Invoices Workspace | Implemented | Uses only the existing request-bound invoice skeleton; the duplicate SPA route skeleton was removed so the page never flashes two loaders. |
| Bank Reconciliation Workspace | Implemented | Page-owned loader mirrors the real heading, refresh action, four KPI cards, filters, search, and eleven-column batch register; it clears when the initial batch request settles and has no duplicate SPA route loader. |
| Online Admission Application Details | Implemented | Request-bound modal loader mirrors the real two-column application field cards and collapses to one column on narrow mobile screens. |
| Fee Package Editor | Implemented | Request-bound modal loader mirrors package metadata, fee-line heading/actions, exact eight-field line items, and responsive mobile item cards. |
| Future Payment Arrangement | Implemented | Request-bound modal loader mirrors the policy notice, assigned package, future-term fields, audit reason, and three-column change history with mobile stacking. |
| Assigned Fee Packages | Implemented | Request-bound inline loader mirrors the assigned-package selector, balance context, charge mode, and due-date controls without blocking the rest of the invoice form. |
| Class Section Scope | Implemented | Request-bound modal loader mirrors the technology heading, permitted-selection control, and responsive technology choice cards. |
| Class Student Roster | Implemented | Request-bound modal loader mirrors search, bulk destination/action, section counts, and the five-column assignment register with responsive cards. |
| Accounting Voucher Details | Implemented | Request-bound modal loader mirrors voucher metadata, narration, four-column debit/credit entries, totals, and mobile-safe horizontal table behavior. |
| Program Faculty Roster | Implemented | Request-bound modal loader mirrors the five-column staff, role, program, weekly-load, and contact register with mobile faculty cards. |
| Global Attendance Session Roster | Implemented | Request-bound modal loader mirrors six attendance KPIs, search/status/technology filters, the five-column student register, and responsive mobile cards. |
| Staff Access Controls | Implemented | Request-bound modal loader mirrors the authorization actions, two scope notices, permission jump bar, and responsive permission-card grid. |
| Historical Payroll Search | Implemented | Request-bound loader renders exact ten-column legacy payroll rows inside the existing horizontally scrollable results register. |
| Student Account Statement | Implemented | Request-bound modal loader mirrors three account totals, invoice/payment tabs, the six-column invoice register, and the real mobile stacking/overflow behavior. |
| Payroll Attendance Adjustments | Implemented | Request-bound loader renders exact seven-column adjustment rows with staff, shift, late join, unpaid days, override, notes, and actions widths inside the existing responsive register. |
| Library Stock History | Implemented | Request-bound loader renders exact seven-column stock-ledger rows and preserves the modal's horizontally scrollable mobile table. |
| Library Reservation Queue | Implemented | Request-bound loader renders exact seven-column FIFO queue rows with patron/contact emphasis and preserves the existing mobile overflow behavior. |
| Library Reservation History | Implemented | Request-bound loader renders exact six-column lifecycle audit rows with patron/contact emphasis and preserves the existing mobile overflow behavior. |
| Attendance Records Refresh | Implemented | Request-bound refresh loader renders the exact five-column session log while preserving the route's settled-content behavior and responsive table overflow. |
| Global Scan Records | Implemented | Request-bound refresh loader renders the exact five-column scanner-session register and preserves the existing responsive table behavior. |
| Kiosk Live Logs | Implemented | Initial-request loader renders exact five-column live-scan rows; later polling and manual refreshes keep settled rows visible without skeleton flicker. |
| Student Credential Lookup | Implemented | Search-bound loader renders exact seven-column credential rows with student identity and action widths inside the existing responsive register. |
| Invoice Student Search | Implemented | Search-bound loader mirrors the real two-line student identity results inside the invoice dropdown and clears on success or failure. |
| Command Palette Search | Implemented | Search-bound loader mirrors result icon, title/metadata, and result-type geometry without inventing search values. |
| Attendance Multi-roll Validation | Implemented | Request-bound loader mirrors the multi-roll summary header and validation-result rows with terminal status markers. |
| Quiz Attempt Review | Implemented | Request-bound modal loader mirrors stacked question review cards and clears on success, failure, or modal close. |
| Provisional Admission Modal | Implemented | Request-bound modal loader mirrors the paid-form identity/capacity summary, six placement fields, expected roll number, and assigned admission/tuition fee packages with mobile stacking and close cleanup. |
| Performance Student Picker | Implemented | Request-bound loader mirrors the exact roll, student, and score-entry register; narrow screens retain the same fields in compact student cards. |
| Permanent-delete Dependency Preview | Implemented | Request-bound modal loader mirrors the destructive-action warning, dependency summary, and four verification fields, and clears safely when the modal closes. |
| Student Scan Result | Implemented | Request-bound loader mirrors the centered attendance-result icon, title, and message region without masking the camera scanner. |
| Assigned Staff Members Modal | Implemented | Request-bound modal loader mirrors the search/counter toolbar and five-column personnel, contact, role, department/technology, and status register, with responsive staff cards and close cleanup. |

Bank Reconciliation is active again and uses its page-owned, initial-request loader documented above.

## Maintenance method for future surfaces

1. Capture the real loaded desktop and mobile DOM.
2. Identify only the regions delayed by a real request.
3. Build the skeleton beside that component, using the same grid/breakpoints.
4. Wire it to that request only.
5. Verify slow success, empty response, server error, abort/navigation, and modal close.
6. Verify at desktop and mobile widths before marking the surface complete.

## Completed rollout coverage

1. Finance: collect-fee modal, invoice ledger/details, expense bill details, payroll run details, bank reconciliation.
2. Students/admissions: profile editor, lifecycle, SBTE registration, admission details/enrollment.
3. Attendance: records tables, scan/session details, exit authorization details, kiosk initialization.
4. Registration/examination: registration modal, marks roster, grading setup, report previews.
5. Communication and administration: email/SMS history, staff/role editors, audit logs, backups.

The planned rollout is complete. New async surfaces must follow the same inspection and verification method before receiving a skeleton. A neutral spinner remains the safe fallback when the final geometry is not yet verified.
