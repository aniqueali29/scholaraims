# ScholarAIMS Library Module — Scale-Up Guide for Antigravity

## Purpose

This guide describes how to evolve the existing Library Inventory module for institutions with thousands of physical books. It is a build guide, not a request to rewrite the Library module. Preserve existing workflows and add capabilities in small, testable stages.

The main objective is to let staff find, audit, issue, return, reserve, import, and report on books quickly while keeping every record strictly isolated to its institution.

---

## Read Before Changing Code

Read these project documents first:

1. `AGENTS.md`
2. `docs/PROJECT_CONTEXT.md`
3. `docs/DEVELOPMENT_WORKFLOW.md`
4. `security.md`
5. `issue.md`

Non-negotiables:

- Follow `Controller → Service Layer → View Partials`.
- Keep SQL, validation, stock changes, and transactions in `includes/LibraryService.php`.
- Scope **every** read and write by `institution_id`.
- Use prepared statements, CSRF validation for writes, and custom toast/smart-confirm UI; never native browser dialogs.
- Use local assets only. Do not add CDN dependencies.
- Add migrations through `includes/migrations/list/`; do not modify existing historical migrations.
- Do not rewrite working issuing, returning, lost-book, penalty, or reservation logic while adding features.

---

## Existing Module Map

| Area | Current entry point | Main responsibility |
|---|---|---|
| Book Inventory | `student_management/library_books.php` | Books list, add/edit/delete, filters, export |
| Transactions | `student_management/library_transactions.php` | Issue, return, lost books, overdue and fine workflows |
| Analytics | `student_management/library_analytics.php` | Library KPIs and reports |
| Student Library | `student_management/student_library.php` | Student catalog, borrowing history, reservation request |
| Domain service | `includes/LibraryService.php` | Queries, stock mutation, reservations, analytics |
| Inventory views | `student_management/views/library/books/` | Header, toolbar, table, add/edit modals |
| Transaction views | `student_management/views/library/transactions/` | Header, toolbar, table, issue/return modals |
| Client scripts | `student_management/assets/js/library_books.js`, `library_transactions.js`, `student_library.js` | UI behavior and AJAX |
| Styles | `student_management/assets/css/library.css` | Library UI styles |

### Existing data model

The current core tables are created by `includes/migrations/list/m005_library_tables.php`:

- `library_books`: title, author, ISBN, publisher, year, category, rack, total/available quantity, price, source details.
- `library_transactions`: book, borrower, issue/due/return dates, status, fine and lost-penalty information.
- `library_reservations`: created by `includes/migrations/list/m030_library_reservations_table.php`.

Do not treat a row in `library_books` as one physical copy. It currently represents a title/stock record with `total_qty` and `available_qty`. Any copy-level feature must be designed deliberately rather than silently changing that behavior.

---

## Product Direction for Large Inventories

Implement in this order. Each phase is independently useful and should be released only after its tests pass.

### Phase 1 — Find books quickly

**Goal:** A librarian can locate any catalog entry in seconds.

Add to the inventory toolbar:

- One search box that matches title, author, ISBN, publisher, rack, and category.
- Search submits on **Enter** or the existing search control; do not query on every keypress.
- Filter chips/selects for category, rack, source, and stock state: Available, Low stock, Out of stock.
- Sort options: title A–Z/Z–A, newest/oldest, ISBN, rack, available quantity, and last updated.
- Result count: e.g. `Showing 1–50 of 12,480 titles`.
- Page size options: 25, 50, 100 (retain the current selection in the URL).
- Clear filters action.

Implementation notes:

- Keep pagination and filters server-side. Never fetch thousands of rows to filter in the browser.
- Preserve filters, sort, page, and page size in the query string.
- Whitelist sort columns/directions; never interpolate raw user input into `ORDER BY`.
- Add an empty-state message that distinguishes “no books exist” from “no books match these filters.”

Suggested index migration after measuring the current query plan:

```sql
CREATE INDEX idx_library_books_institution_title ON library_books (institution_id, title);
CREATE INDEX idx_library_books_institution_isbn ON library_books (institution_id, isbn);
CREATE INDEX idx_library_books_institution_category ON library_books (institution_id, category);
CREATE INDEX idx_library_books_institution_rack ON library_books (institution_id, location_rack);
```

Use `EXPLAIN` against representative production-like data before and after. Do not add speculative indexes blindly.

### Phase 2 — Bulk work and safe imports

**Goal:** Staff should not edit thousands of items one row at a time.

Add row checkboxes and a bulk-action bar, initially supporting:

- Export selected records.
- Change category.
- Change rack/location.
- Adjust stock with a mandatory reason.
- Archive selected records only if they have no active issues or reservations.

Add CSV/XLSX import with a two-step flow:

1. Upload and map columns; validate without writing.
2. Show a preview with row-by-row errors and duplicate warnings, then allow confirmed import.

Validation rules:

- Title is required.
- Quantities must be non-negative integers and `available_qty <= total_qty`.
- ISBN must be normalized before comparison.
- Detect duplicate ISBN within the uploaded file and against the same institution catalog.
- Do not overwrite an existing record by default. Offer an explicit “update matched ISBNs” mode later, with a preview.
- Process imports in bounded batches and report success/failure counts.

Every bulk write needs CSRF validation, authorization, an institution filter, a transaction where appropriate, and an audit record.

### Phase 3 — Barcode/ISBN-first desk workflow

**Goal:** Issue and return operations should work through a scanner with minimal typing.

Add an input that supports a USB barcode scanner (keyboard-like input) and manual ISBN entry:

- Enter/scan ISBN → resolve one book record.
- Show title, rack, availability, and active borrower state before any mutation.
- Staff chooses Issue, Return, Mark Lost, or Open Details from that result.
- Scanner errors must be explicit: not found, ambiguous ISBN, no copies available, borrower already holds this title.

Keep barcode data compatible with current ISBN values first. Do not create a new barcode system until copy-level tracking is approved.

### Phase 4 — Inventory control and reservations

**Goal:** Prevent stock drift and make unavailable books manageable.

Add:

- Low-stock threshold per book or a global default; show “needs replenishment” filter.
- Stock adjustment history: old quantity, new quantity, reason, acting user, timestamp.
- Reservation queue details: position, requester, created date, expiry/fulfillment status.
- On return, notify the earliest valid reservation and set a defined collection window.
- A clear rule for reservations when there are multiple copies available.

Current student reservation flow already exists through `LibraryService::reserveBookForStudent()`. Extend it in the service layer, not by duplicating reservation SQL in controllers or JavaScript.

### Phase 5 — Physical stock audit

**Goal:** Reconcile shelves against the system inventory.

Build a stock-take session feature:

- Create session for selected racks/categories.
- Scan books during the session.
- Show scanned, missing, unexpected, duplicate-scan, and damaged lists.
- Do not alter inventory automatically on scan; require reviewed reconciliation.
- Apply approved adjustments transactionally and retain a permanent audit trail.

This is the point at which copy-level records may become valuable. Treat that as a separate approved design decision.

---

## Recommended UI Shape

### Inventory toolbar

```text
[ Search title / author / ISBN / rack ] [ Category ] [ Rack ] [ Stock ]
[ Sort ] [ 50 / page ]                         [ Clear ] [ Export ] [ Add Book ]
Showing 1–50 of 12,480 titles                  [ Bulk actions, when selected ]
```

### Inventory table columns

Keep the default table focused:

1. Book title and author
2. ISBN / identifier
3. Category
4. Rack
5. Availability
6. Price/source
7. Actions

Move secondary information (publisher, notes, full source details, full reservation list, audit history) into a right-side detail drawer or a details modal. This avoids a table with too many columns.

### Book details drawer/modal

Show:

- Full bibliographic details.
- Stock summary: total, available, issued, reserved, low-stock threshold.
- Current loans and reservation queue.
- Transaction timeline.
- Purchase/source details.
- Audit history.

Use tabs only when needed; keep the initial summary visible without switching tabs.

---

## Copy-Level Tracking: Decision Gate

Do **not** add a `library_book_copies` table just because the inventory is large. The current title-and-quantity model is sufficient for search, basic stock control, issuing, return, reservations, imports, and reports.

Approve copy-level tracking only when the institution needs one or more of:

- A unique barcode for every physical copy.
- Per-copy condition, acquisition date, or shelf movement history.
- Multiple copies of the same ISBN at different racks.
- Missing/damaged audit reconciliation per copy.
- Different loan status for individual copies beyond the current quantity model.

If approved later, create a new migration and preserve the existing `library_books` table as the bibliographic/title record. Add `library_book_copies` with `institution_id`, `book_id`, barcode, rack, condition, status, acquisition details, and timestamps. Migrate stock quantities carefully and never silently break existing transactions.

---

## Service-Layer Requirements

Controllers may only:

- authorize the request,
- verify CSRF for state changes,
- normalize basic request input,
- call `LibraryService`, and
- render/return the result.

`LibraryService` owns:

- all SQL,
- tenant scoping,
- pagination calculations,
- duplicate detection,
- stock locks and updates,
- import validation/execution,
- reservation ordering,
- audit-log writes, and
- business-rule errors.

For stock-changing operations, use a database transaction and lock the relevant book row (`SELECT ... FOR UPDATE`) before verifying and changing `available_qty`. Existing issue/return flows already demonstrate this pattern; reuse it.

---

## Security and Data Integrity Checklist

- Every query includes `institution_id = ?`.
- Every state-changing request verifies CSRF.
- Every AJAX response is JSON with clear success/error messages.
- Validate files before import; do not trust filename extension or MIME alone.
- Enforce a sensible file-size limit and reject formulas/macros where the import format requires it.
- Escape all values in views.
- Never allow deletion of a title with active `issued` transactions or active reservations.
- Avoid N+1 queries in inventory, detail, and report screens.
- Use pagination with a maximum allowed page size.
- Log stock adjustments, imports, destructive operations, and reservation fulfillment.

---

## Testing Expectations

For each phase, add targeted tests in `playwright/specs/` plus appropriate service tests if that convention exists for the feature.

Minimum E2E coverage:

- Search only runs after Enter/search action, not on every keypress.
- Filters, sort, pagination, and page size preserve their URL state.
- Search is institution-isolated.
- Bulk actions affect only selected books in the current institution.
- Import preview rejects invalid quantity, duplicate ISBN, and malformed rows without writes.
- Confirmed import creates only valid records and reports rejected records.
- Scanner/ISBN lookup handles not-found and out-of-stock cases.
- Reservation action opens confirmation and submits with CSRF.
- Issue/return preserves correct available quantity under repeated actions.
- A user without library permissions cannot perform staff library actions.

Use `E2E_TEST_` or `DEV_TEST_` data and remove it during teardown. Do not run destructive tests against ordinary library records.

---

## Suggested Delivery Plan & Implementation Status

| Milestone | Deliverable | Status | Verified Automated Suites |
|---|---|---|---|
| **1** | **Advanced server-side search, multi-field filters, whitelisted sort, pagination, export limits** | ✅ **COMPLETED** | `tests/test_library_catalog_filters.php` (28/28)<br>`specs/25_library_catalog_filters.spec.js` (4/4) |
| **2** | **Bulk selection, category/rack relocation, stock invariants, safe 0-transaction deletion, 2-step CSV import** | ✅ **COMPLETED** | `tests/test_library_bulk_and_import.php` (42/42)<br>`specs/26_library_bulk_and_import.spec.js` (3/3) |
| **3** | **Low-stock controls, stock adjustment audit history, reservation queue detail & auto-promotion** | ✅ **COMPLETED** | `tests/test_library_inventory_controls.php` (33/33)<br>`specs/27_library_inventory_controls.spec.js` (3/3) |
| **4** | **Barcode / ISBN desk scanner workflow & fast-track circulation desk** | ✅ **COMPLETED** | `tests/test_library_desk_scanner.php` (28/28)<br>`specs/28_library_desk_scanner.spec.js` (3/3) |
| **5** | **Physical stock-take & shelf audit reconciliation sessions** | ✅ **COMPLETED** | `tests/test_library_stock_audit.php` (28/28)<br>`specs/29_library_stock_audit.spec.js` (3/3) |
| **6** | Optional copy-level barcode inventory (decision gate) | ⏳ *Under review* | Schema migration & copy tests |

---

## Implemented Milestone Details

### Milestone 1 — Server-Side Catalog Search & Navigation (Completed)
- **Multi-Field Server Search**: Queries title, author, ISBN, publisher, category, and rack in prepared statement with `institution_id` filter.
- **Filter Controls**: Category, shelf rack, acquisition source, stock status (`all`, `available`, `low_stock`, `out_of_stock`).
- **Whitelisted Sorting & Server Pagination**: Safe `ORDER BY` mapping, page clamping, and adjustable page sizes (10, 25, 50, 100).
- **Export Memory Protection**: PDF exports capped at 2,000 records to protect DOMPDF renderers; CSV streaming allows 50,000+ records.

### Milestone 2 — Bulk Operations & Safe Two-Step CSV Import (Completed)
- **Floating Glassmorphic Action Bar**: Appears on row selection (`#selectAllBooks`, `.js-book-checkbox`) with count badge and action buttons.
- **Bulk Relocation & Category Assignment**: Batch category and shelf rack updates with tenant isolation and audit logging.
- **Stock Invariant Enforcement**:
  - Deduct mode rejects deductions that reduce total stock below currently borrowed copies (`currTotal - amount >= borrowed`).
  - Set mode validates `amount >= borrowed` and retains available stock integrity (`available_qty = amount - borrowed`).
  - Strict invariant verification: `total_qty >= available_qty >= 0`.
  - Concurrency safety: acquires row locks (`SELECT ... FOR UPDATE`) inside active transactions.
- **Strict 0-Transaction & 0-Reservation Deletion Policy**:
  - Rejects deletion if any historical transaction (`issued`, `returned`, `lost`, `overdue`) or reservation exists to protect cascaded fine/loan audit trails.
  - Only books with 0 transactions and 0 reservations can be deleted.
- **Hardened Two-Step CSV Catalog Import**:
  - **Step 1 Validation**: Extension/MIME whitelist, 5 MB file size limit, 5,000 row batch limit, UTF-8 BOM removal, duplicate ISBN detection, formula injection defense (`=`, `+`, `-`, `@` sanitized).
  - **Step 2 Confirmed Import**: Strict server-side re-validation (never trusts client JSON payload), concurrency lock via `SELECT ... FOR UPDATE`, and duplicate strategies (`skip` vs `update_stock`).

### Milestone 3 — Low-Stock Controls, Stock Audit History & Reservation Queue (Completed)
- **Configurable Low-Stock Thresholds**:
  - Added `low_stock_threshold INT NOT NULL DEFAULT 2` with index `idx_lib_books_low_stock` via migration `m033_library_inventory_controls_and_audit.php`.
  - Catalog query dynamically triggers low-stock pills and filters when `available_qty <= COALESCE(NULLIF(low_stock_threshold, 0), 2) AND available_qty > 0`.
  - Add & Edit book modals expose the threshold setting per title.
- **Dedicated Stock Adjustment Audit Log (`library_stock_adjustments`)**:
  - Captures every stock mutation: initial insertion, manual edits, bulk stock adjustments (`add`, `deduct`, `set`), and batch CSV imports.
  - Records delta ($\pm$ qty), previous/new total quantities, previous/new available quantities, mandatory audit reason, and authenticated actor email.
  - Interactive Stock Movement Audit Trail modal (`#stockHistoryModal`) with chronological timeline.
- **FIFO Reservation Queue & Auto-Notification on Return**:
  - Added `notified_at DATETIME NULL` and `expires_at DATETIME NULL` with index `idx_lib_resv_queue` to `library_reservations`.
  - Reservation queue viewer (`#reservationQueueModal`) renders ordered FIFO positions (`#1`, `#2`, `#3`...), patron details, active countdown timer for the 48-hour holding window, and staff cancellation actions.
  - Automatic queue promotion: marking a book returned (`returnBook()` or `handleBulkAction('mark_returned')`) automatically notifies the earliest waiting patron and activates the 48-hour holding window.
  - Auto-succession: cancelling an active `notified` reservation automatically notifies the next waiting patron in line.

### Milestone 4 — Barcode / ISBN Desk Scanner Workflow & Fast-Track Circulation (Completed)
- **Dual Live Scanner Stream**:
  - High-speed scanner listeners for USB barcode scanners (Enter terminator) and manual keyboard entry for Book ISBN/ID and Patron Roll No/Staff ID.
  - Real-time catalog and borrower resolution without page reloads.
- **Instant Book Intelligence & Patron Loan Cards**:
  - Displays title, rack, category, availability, active loan counts, and reservation priority queue alerts.
  - Displays patron active loans, max borrowing limits, overdue alerts, and unpaid fines.
  - 1-Click Fast-Track Returns directly within the scanner workstation modal.
- **Transactional Desk Checkout**:
  - `LibraryService::quickDeskIssue()` enforces available stock, row locks (`SELECT ... FOR UPDATE`), duplicate loan prevention, and reservation priority.
  - Automatically fulfills active reservations when the queued patron borrows their held copy.
  - Decrements `available_qty` and records an immutable stock adjustment audit entry.

### Milestone 5 — Physical Stock-Take & Shelf Audit Reconciliation Sessions (Completed)
- **Scoped Audit Sessions (`library_audit_sessions` & `library_audit_session_items`)**:
  - Migration `m034_library_stock_audit_sessions.php` adds session and item tables with tenant isolation.
  - Allows scoping audits to a specific shelf rack, category, or entire catalog with an initial expected quantity snapshot.
- **Non-Destructive Live Scanner Terminal**:
  - USB scanner stream tracks scanned copies without altering live inventory during the physical count.
  - Dynamically classifies items as `matched`, `missing`, `surplus`, `unexpected` (uncataloged barcodes), or `damaged`.
  - Dynamic KPI cards, progress bar, and category tabs (`all`, `missing`, `matched`, `surplus`, `unexpected`, `damaged`).
- **Safe Transactional Reconciliation (`reconcileAuditDiscrepancies`)**:
  - Reviews discrepancies and applies verified physical counts with row locks (`SELECT ... FOR UPDATE`).
  - Writes permanent stock adjustment audit entries to `library_stock_adjustments`.
  - Marks the session as `completed` with full audit traceability.



---

## Definition of Done for Any Library Feature

- Fits the existing service-layer architecture.
- Is scoped by institution in all reads and writes.
- Has CSRF/RBAC coverage for writes.
- Does not regress issuing, return, lost, fine, export, or student reservation flows.
- Has responsive UI behavior for desktop and narrow screens.
- Has targeted automated coverage and manual verification notes.
- Uses only local assets and custom confirmation/toast UI.
- Includes a migration only when schema changes are necessary.

Keep the implementation boring, incremental, and reversible. Scale comes from indexed server-side queries and reliable workflows—not from loading the whole library into the browser.

