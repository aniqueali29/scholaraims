<?php
/**
 * ScholarAIMS - Expense & Vendor Management Service
 * FoxPro Finance Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 *
 * Encapsulates:
 * 1. Vendor/Supplier Master (Tenant-scoped, duplicate name prevention, soft deactivation).
 * 2. Multi-Item Supplier Bills & Expense Creation (Header total reconciliation against item sums).
 * 3. Approval Workflow State Machine (draft -> submitted -> approved -> paid).
 * 4. Daybook CPV/BPV Auto-Posting with atomic duplicate locks and rollback on failure.
 * 5. Analytical Reports & Financial Rollups (Approved/Paid operational outflows, pending warnings).
 * 6. Formula-sanitized CSV export.
 */

require_once __DIR__ . '/DaybookService.php';

class ExpenseService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;

    public function __construct(
        mysqli $conn,
        int $institutionId,
        ?int $activeSessionId = null,
        ?DateTimeZone $timezone = null
    ) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->timezone = $timezone ?? new DateTimeZone('Asia/Karachi');
    }

    // =========================================================================
    // 1. VENDOR / SUPPLIER MASTER
    // =========================================================================

    /**
     * Retrieve all vendors for this institution
     */
    public function getVendors(bool $onlyActive = false): array {
        $sql = "
            SELECT 
                v.*,
                COALESCE(e.exp_count, 0) as expense_count,
                COALESCE(e.total_spent, 0.0) as total_spent
            FROM expense_vendors v
            LEFT JOIN (
                SELECT 
                    vendor_id,
                    COUNT(*) as exp_count,
                    COALESCE(SUM(CASE WHEN status IN ('approved', 'paid') THEN amount ELSE 0 END), 0) as total_spent
                FROM expenses
                WHERE institution_id = ? AND vendor_id IS NOT NULL
                GROUP BY vendor_id
            ) e ON e.vendor_id = v.id
            WHERE v.institution_id = ?
        ";
        if ($onlyActive) {
            $sql .= " AND v.is_active = 1";
        }
        $sql .= " ORDER BY v.vendor_name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param("ii", $this->institutionId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $vendors = [];
        while ($row = $res->fetch_assoc()) {
            $vendors[] = $row;
        }
        $stmt->close();
        return $vendors;
    }

    /**
     * Get single vendor by ID
     */
    public function getVendorById(int $id): ?array {
        $stmt = $this->conn->prepare("
            SELECT * FROM expense_vendors 
            WHERE id = ? AND institution_id = ? 
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $vendor = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $vendor ?: null;
    }

    /**
     * Create or update a vendor record
     */
    public function saveVendor(array $data, int $userId = 0): array {
        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $name = trim($data['vendor_name'] ?? '');
        $contactPerson = trim($data['contact_person'] ?? '');
        $phone = trim($data['phone'] ?? '');
        $email = trim($data['email'] ?? '');
        $address = trim($data['address'] ?? '');
        $ntn = trim($data['ntn_tax_number'] ?? '');
        $isActive = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        if ($name === '') {
            return ['status' => 'error', 'message' => 'Vendor / Supplier name is required.'];
        }
        if (mb_strlen($name) > 150) {
            return ['status' => 'error', 'message' => 'Vendor name cannot exceed 150 characters.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'Invalid vendor email address format.'];
        }

        // Duplicate name guard per institution
        $dupStmt = $this->conn->prepare("
            SELECT id FROM expense_vendors 
            WHERE institution_id = ? AND LOWER(TRIM(vendor_name)) = LOWER(TRIM(?)) AND id != ?
            LIMIT 1
        ");
        if ($dupStmt) {
            $dupStmt->bind_param("isi", $this->institutionId, $name, $id);
            $dupStmt->execute();
            $dupRes = $dupStmt->get_result();
            if ($dupRes->num_rows > 0) {
                $dupStmt->close();
                return ['status' => 'error', 'message' => "A vendor named '{$name}' already exists in this institution."];
            }
            $dupStmt->close();
        }

        if ($id > 0) {
            $stmt = $this->conn->prepare("
                UPDATE expense_vendors 
                SET vendor_name = ?, contact_person = ?, phone = ?, email = ?, address = ?, ntn_tax_number = ?, is_active = ?
                WHERE id = ? AND institution_id = ?
            ");
            if (!$stmt) {
                return ['status' => 'error', 'message' => $this->conn->error];
            }
            $stmt->bind_param("ssssssiii", $name, $contactPerson, $phone, $email, $address, $ntn, $isActive, $id, $this->institutionId);
            $ok = $stmt->execute();
            $err = $stmt->error;
            $stmt->close();
            if (!$ok) {
                return ['status' => 'error', 'message' => $err];
            }
            return ['status' => 'success', 'id' => $id, 'message' => 'Vendor updated successfully.'];
        }

        $stmt = $this->conn->prepare("
            INSERT INTO expense_vendors 
                (institution_id, vendor_name, contact_person, phone, email, address, ntn_tax_number, is_active, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            return ['status' => 'error', 'message' => $this->conn->error];
        }
        $stmt->bind_param("issssssii", $this->institutionId, $name, $contactPerson, $phone, $email, $address, $ntn, $isActive, $userId);
        $ok = $stmt->execute();
        $newId = (int)$this->conn->insert_id;
        $err = $stmt->error;
        $stmt->close();
        if (!$ok) {
            return ['status' => 'error', 'message' => $err];
        }
        return ['status' => 'success', 'id' => $newId, 'message' => 'Vendor created successfully.'];
    }

    /**
     * Delete or soft-deactivate a vendor
     */
    public function deleteVendor(int $id, string $userEmail = ''): array {
        $vendor = $this->getVendorById($id);
        if (!$vendor) {
            return ['status' => 'error', 'message' => 'Vendor not found or access denied.'];
        }

        // Check if any expenses are linked to this vendor
        $checkStmt = $this->conn->prepare("
            SELECT COUNT(*) FROM expenses 
            WHERE institution_id = ? AND vendor_id = ?
        ");
        $linkedCount = 0;
        if ($checkStmt) {
            $checkStmt->bind_param("ii", $this->institutionId, $id);
            $checkStmt->execute();
            $checkStmt->bind_result($linkedCount);
            $checkStmt->fetch();
            $checkStmt->close();
        }

        if ($linkedCount > 0) {
            // Soft deactivate to protect historical audit trail
            $stmt = $this->conn->prepare("
                UPDATE expense_vendors 
                SET is_active = 0 
                WHERE id = ? AND institution_id = ?
            ");
            if ($stmt) {
                $stmt->bind_param("ii", $id, $this->institutionId);
                $stmt->execute();
                $stmt->close();
            }
            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "VENDOR_DEACTIVATE", "Deactivated vendor: {$vendor['vendor_name']} (ID: $id, linked to $linkedCount expenses)");
            }
            return [
                'status' => 'success',
                'action' => 'deactivated',
                'message' => "Vendor '{$vendor['vendor_name']}' is linked to {$linkedCount} expense record(s) and was deactivated instead of deleted."
            ];
        }

        // No linked expenses: safe to hard delete
        $stmt = $this->conn->prepare("
            DELETE FROM expense_vendors 
            WHERE id = ? AND institution_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $stmt->close();
        }
        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institutionId, $userEmail, "VENDOR_DELETE", "Deleted vendor: {$vendor['vendor_name']} (ID: $id)");
        }
        return [
            'status' => 'success',
            'action' => 'deleted',
            'message' => "Vendor '{$vendor['vendor_name']}' deleted successfully."
        ];
    }

    // =========================================================================
    // 2. MULTI-ITEM SUPPLIER BILLS & EXPENSE CREATION
    // =========================================================================

    /**
     * Add Expense (supports simple single-line or multi-item vendor bills)
     */
    public function addExpense(
        array $data,
        int $userId = 0,
        string $userEmail = ''
    ): array {
        $title = trim((string)($data['title'] ?? ''));
        $category = trim((string)($data['category'] ?? 'General'));
        $amount = round((float)($data['amount'] ?? 0), 2);
        $expenseDate = trim((string)($data['expense_date'] ?? date('Y-m-d')));
        $description = trim((string)($data['description'] ?? ''));
        $notes = trim((string)($data['notes'] ?? ''));
        $vendorId = !empty($data['vendor_id']) ? (int)$data['vendor_id'] : null;
        $billNumber = !empty($data['bill_number']) ? trim((string)$data['bill_number']) : null;
        $paymentMethod = strtolower(trim((string)($data['payment_method'] ?? 'cash')));
        $status = strtolower(trim((string)($data['status'] ?? 'paid')));
        $autoPostVoucher = !empty($data['auto_post_voucher']);

        // Basic validations
        if ($title === '' || $amount <= 0) {
            return ['status' => 'error', 'message' => 'Valid Title and positive Amount are required.'];
        }
        if (mb_strlen($title) > 255) {
            return ['status' => 'error', 'message' => 'Expense title exceeds maximum length of 255 characters.'];
        }
        $d = DateTime::createFromFormat('Y-m-d', $expenseDate);
        if (!$d || $d->format('Y-m-d') !== $expenseDate) {
            return ['status' => 'error', 'message' => 'Invalid expense date format (YYYY-MM-DD required).'];
        }

        $validMethods = ['cash', 'bank', 'cheque', 'online'];
        if (!in_array($paymentMethod, $validMethods, true)) {
            $paymentMethod = 'cash';
        }

        $validStatuses = ['draft', 'submitted', 'approved', 'rejected', 'paid'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'paid';
        }

        // Validate vendor if supplied
        if ($vendorId !== null) {
            $vendor = $this->getVendorById($vendorId);
            if (!$vendor) {
                return ['status' => 'error', 'message' => 'Selected vendor not found or access denied.'];
            }
        }

        // Validate line items if provided
        $items = $data['items'] ?? [];
        $normalizedItems = [];
        if (is_array($items) && !empty($items)) {
            $itemsTotal = 0.0;
            $sortOrder = 1;
            foreach ($items as $idx => $item) {
                $desc = trim((string)($item['item_description'] ?? $item['description'] ?? ''));
                if ($desc === '') {
                    return ['status' => 'error', 'message' => "Line item #" . ($idx + 1) . " requires a valid description."];
                }
                $itemCat = !empty($item['category']) ? trim((string)$item['category']) : $category;
                $qty = (float)($item['quantity'] ?? 1.0);
                if ($qty <= 0) $qty = 1.0;
                $uprice = (float)($item['unit_price'] ?? 0.0);
                $itemAmt = isset($item['amount']) && (float)$item['amount'] > 0
                    ? round((float)$item['amount'], 2)
                    : round($qty * $uprice, 2);

                if ($itemAmt <= 0) {
                    return ['status' => 'error', 'message' => "Line item #" . ($idx + 1) . " amount must be greater than zero."];
                }

                $itemsTotal += $itemAmt;
                $normalizedItems[] = [
                    'description' => $desc,
                    'category'    => $itemCat,
                    'quantity'    => $qty,
                    'unit_price'  => $uprice > 0 ? $uprice : $itemAmt,
                    'amount'      => $itemAmt,
                    'sort_order'  => $sortOrder++
                ];
            }

            // Line items total must reconcile exactly with header amount
            if (abs($amount - round($itemsTotal, 2)) > 0.01) {
                $formattedHeader = number_format($amount, 2);
                $formattedSum = number_format($itemsTotal, 2);
                return [
                    'status' => 'error',
                    'message' => "Header total ({$formattedHeader}) does not reconcile with the sum of line items ({$formattedSum})."
                ];
            }
        }

        // Database insert with transaction
        $this->conn->begin_transaction();
        try {
            $approvedBy = in_array($status, ['approved', 'paid'], true) && $userId > 0 ? $userId : null;
            $approvedAt = in_array($status, ['approved', 'paid'], true) ? date('Y-m-d H:i:s') : null;
            $paymentDate = ($status === 'paid') ? $expenseDate : null;

            $insertSql = "
                INSERT INTO expenses 
                    (institution_id, session_id, vendor_id, title, bill_number, category, amount, 
                     payment_method, status, approved_by, approved_at, payment_date, expense_date, 
                     description, notes, added_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";
            $stmt = $this->conn->prepare($insertSql);
            if (!$stmt) {
                throw new RuntimeException("Prepare failed: " . $this->conn->error);
            }

            $stmt->bind_param(
                "iiisssdssisssssi",
                $this->institutionId,
                $this->activeSessionId,
                $vendorId,
                $title,
                $billNumber,
                $category,
                $amount,
                $paymentMethod,
                $status,
                $approvedBy,
                $approvedAt,
                $paymentDate,
                $expenseDate,
                $description,
                $notes,
                $userId
            );

            if (!$stmt->execute()) {
                throw new RuntimeException("Execute failed: " . $stmt->error);
            }
            $expenseId = (int)$this->conn->insert_id;
            $stmt->close();

            // Insert line items if present
            if (!empty($normalizedItems)) {
                $itemStmt = $this->conn->prepare("
                    INSERT INTO expense_items 
                        (institution_id, expense_id, item_description, category, quantity, unit_price, amount, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if (!$itemStmt) {
                    throw new RuntimeException("Prepare items failed: " . $this->conn->error);
                }

                foreach ($normalizedItems as $nItem) {
                    $itemStmt->bind_param(
                        "iissdddi",
                        $this->institutionId,
                        $expenseId,
                        $nItem['description'],
                        $nItem['category'],
                        $nItem['quantity'],
                        $nItem['unit_price'],
                        $nItem['amount'],
                        $nItem['sort_order']
                    );
                    if (!$itemStmt->execute()) {
                        throw new RuntimeException("Execute item failed: " . $itemStmt->error);
                    }
                }
                $itemStmt->close();
            }

            // Optional Daybook voucher auto-posting if status is approved/paid
            $postedVoucher = null;
            if ($autoPostVoucher && in_array($status, ['approved', 'paid'], true)) {
                $postRes = $this->postExpenseToDaybookInternal($expenseId, $userId);
                if (!$postRes['success']) {
                    throw new RuntimeException("Daybook voucher posting failed: " . ($postRes['message'] ?? 'Unknown error'));
                }
                $postedVoucher = $postRes;
            }

            $this->conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "EXPENSE_ADD", "Recorded expense: $title (ID: $expenseId, Amount: $amount, Status: $status)");
            }

            $response = [
                'status'     => 'success',
                'id'         => $expenseId,
                'message'    => 'Expense recorded successfully.'
            ];
            if ($postedVoucher) {
                $response['voucher'] = $postedVoucher;
            }
            return $response;

        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Retrieve expense details including line items and vendor info
     */
    public function getExpenseById(int $id): ?array {
        $sql = "
            SELECT 
                e.*,
                v.vendor_name,
                v.phone as vendor_phone,
                v.email as vendor_email,
                v.ntn_tax_number as vendor_ntn,
                u.name as added_by_name,
                appr.name as approved_by_name,
                av.voucher_no,
                vt.type_code as voucher_type
            FROM expenses e
            LEFT JOIN expense_vendors v ON e.vendor_id = v.id
            LEFT JOIN users u ON e.added_by = u.id
            LEFT JOIN users appr ON e.approved_by = appr.id
            LEFT JOIN accounting_vouchers av ON e.voucher_id = av.id
            LEFT JOIN accounting_voucher_types vt ON av.voucher_type_id = vt.id
            WHERE e.id = ? AND e.institution_id = ?
            LIMIT 1
        ";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $id, $this->institutionId);
        $stmt->execute();
        $expense = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$expense) {
            return null;
        }

        // Fetch line items
        $itemsStmt = $this->conn->prepare("
            SELECT * FROM expense_items 
            WHERE expense_id = ? AND institution_id = ? 
            ORDER BY sort_order ASC, id ASC
        ");
        $items = [];
        if ($itemsStmt) {
            $itemsStmt->bind_param("ii", $id, $this->institutionId);
            $itemsStmt->execute();
            $itemRes = $itemsStmt->get_result();
            while ($row = $itemRes->fetch_assoc()) {
                $items[] = $row;
            }
            $itemsStmt->close();
        }
        $expense['items'] = $items;
        return $expense;
    }

    /**
     * Delete expense and associated line items
     */
    public function deleteExpense(int $id, string $userEmail = ''): array {
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                SELECT id, title, voucher_id FROM expenses 
                WHERE id = ? AND institution_id = ? 
                FOR UPDATE
            ");
            if (!$stmt) {
                throw new RuntimeException($this->conn->error);
            }
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res->num_rows === 0) {
                $stmt->close();
                throw new RuntimeException("Expense record not found or access denied.");
            }
            $exp = $res->fetch_assoc();
            $stmt->close();

            // Prevent deletion if linked to a posted voucher
            if (!empty($exp['voucher_id']) && (int)$exp['voucher_id'] > 0) {
                $vCheck = $this->conn->prepare("
                    SELECT voucher_no FROM accounting_vouchers 
                    WHERE id = ? AND institution_id = ? AND status = 'posted'
                ");
                if ($vCheck) {
                    $vCheck->bind_param("ii", $exp['voucher_id'], $this->institutionId);
                    $vCheck->execute();
                    $vRow = $vCheck->get_result()->fetch_assoc();
                    $vCheck->close();
                    if ($vRow) {
                        throw new RuntimeException("Cannot delete expense: Daybook voucher ({$vRow['voucher_no']}) is currently posted for this expense. Please void or cancel the voucher first.");
                    }
                }
            }

            // Delete line items
            $delItems = $this->conn->prepare("DELETE FROM expense_items WHERE expense_id = ? AND institution_id = ?");
            if ($delItems) {
                $delItems->bind_param("ii", $id, $this->institutionId);
                $delItems->execute();
                $delItems->close();
            }

            // Delete expense record
            $delExp = $this->conn->prepare("DELETE FROM expenses WHERE id = ? AND institution_id = ?");
            if (!$delExp) {
                throw new RuntimeException($this->conn->error);
            }
            $delExp->bind_param("ii", $id, $this->institutionId);
            if (!$delExp->execute()) {
                throw new RuntimeException($delExp->error);
            }
            $delExp->close();

            $this->conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "EXPENSE_DELETE", "Deleted expense: {$exp['title']} (ID: $id)");
            }

            return ['status' => 'success', 'message' => 'Expense deleted successfully.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    // =========================================================================
    // 3. APPROVAL WORKFLOW STATE MACHINE
    // =========================================================================

    /**
     * Transition expense status (draft -> submitted -> approved -> paid)
     */
    public function updateStatus(
        int $id,
        string $newStatus,
        int $userId = 0,
        ?string $reason = null,
        bool $autoPostVoucher = false
    ): array {
        $newStatus = strtolower(trim($newStatus));
        $validStatuses = ['draft', 'submitted', 'approved', 'rejected', 'paid'];
        if (!in_array($newStatus, $validStatuses, true)) {
            return ['status' => 'error', 'message' => "Invalid status: '{$newStatus}'."];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("
                SELECT * FROM expenses 
                WHERE id = ? AND institution_id = ? 
                FOR UPDATE
            ");
            if (!$stmt) {
                throw new RuntimeException($this->conn->error);
            }
            $stmt->bind_param("ii", $id, $this->institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res->num_rows === 0) {
                $stmt->close();
                throw new RuntimeException("Expense record not found or access denied.");
            }
            $exp = $res->fetch_assoc();
            $stmt->close();

            $currentStatus = (string)$exp['status'];
            if ($currentStatus === $newStatus) {
                $this->conn->commit();
                return ['status' => 'success', 'message' => "Expense is already in {$newStatus} status.", 'status_code' => $newStatus];
            }

            $allowedTransitions = [
                'draft'     => ['submitted', 'rejected'],
                'submitted' => ['approved', 'rejected', 'draft'],
                'approved'  => ['paid', 'rejected', 'submitted'],
                'rejected'  => ['draft'],
                'paid'      => [],
            ];
            if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
                throw new RuntimeException("Invalid expense status transition: {$currentStatus} to {$newStatus}.");
            }

            $approvedBy = $exp['approved_by'];
            $approvedAt = $exp['approved_at'];
            $paymentDate = $exp['payment_date'];
            $notes = $exp['notes'] ?? '';

            if ($newStatus === 'approved') {
                $approvedBy = $userId > 0 ? $userId : ($approvedBy ?: null);
                $approvedAt = date('Y-m-d H:i:s');
            } elseif ($newStatus === 'paid') {
                if (empty($approvedBy)) {
                    $approvedBy = $userId > 0 ? $userId : null;
                    $approvedAt = date('Y-m-d H:i:s');
                }
                if (empty($paymentDate)) {
                    $paymentDate = date('Y-m-d');
                }
            } elseif ($newStatus === 'rejected' && !empty($reason)) {
                $notes = trim($notes . "\n[Rejection Reason: " . $reason . "]");
            }

            $updStmt = $this->conn->prepare("
                UPDATE expenses 
                SET status = ?, approved_by = ?, approved_at = ?, payment_date = ?, notes = ?
                WHERE id = ? AND institution_id = ?
            ");
            if (!$updStmt) {
                throw new RuntimeException($this->conn->error);
            }
            $updStmt->bind_param("sisssii", $newStatus, $approvedBy, $approvedAt, $paymentDate, $notes, $id, $this->institutionId);
            if (!$updStmt->execute()) {
                throw new RuntimeException($updStmt->error);
            }
            $updStmt->close();

            // Auto-post voucher if requested on approved/paid
            $postedVoucher = null;
            if ($autoPostVoucher && in_array($newStatus, ['approved', 'paid'], true)) {
                $postRes = $this->postExpenseToDaybookInternal($id, $userId);
                if (!$postRes['success']) {
                    throw new RuntimeException("Voucher auto-posting failed: " . ($postRes['message'] ?? 'Unknown error'));
                }
                $postedVoucher = $postRes;
            }

            $this->conn->commit();

            $resp = [
                'status'      => 'success',
                'message'     => "Expense status updated to " . ucfirst($newStatus) . ".",
                'status_code' => $newStatus
            ];
            if ($postedVoucher) {
                $resp['voucher'] = $postedVoucher;
            }
            return $resp;

        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    // =========================================================================
    // 4. DAYBOOK CPV / BPV AUTO-POSTING
    // =========================================================================

    /**
     * Public endpoint to post an approved/paid expense to Daybook accounting
     */
    public function postExpenseToDaybook(int $expenseId, int $userId = 0): array {
        $this->conn->begin_transaction();
        try {
            $result = $this->postExpenseToDaybookInternal($expenseId, $userId);
            if (!$result['success']) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => $result['message']];
            }
            $this->conn->commit();
            return [
                'status'     => 'success',
                'voucher_id' => $result['voucher_id'],
                'voucher_no' => $result['voucher_no'],
                'message'    => "Voucher {$result['voucher_no']} posted to Daybook successfully."
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Internal atomic Daybook voucher poster
     */
    private function postExpenseToDaybookInternal(int $expenseId, int $userId = 0): array {
        // Lock the expense row
        $stmt = $this->conn->prepare("
            SELECT e.*, v.vendor_name 
            FROM expenses e
            LEFT JOIN expense_vendors v ON e.vendor_id = v.id
            WHERE e.id = ? AND e.institution_id = ?
            FOR UPDATE
        ");
        if (!$stmt) {
            return ['success' => false, 'message' => $this->conn->error];
        }
        $stmt->bind_param("ii", $expenseId, $this->institutionId);
        $stmt->execute();
        $expense = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$expense) {
            return ['success' => false, 'message' => 'Expense not found or access denied.'];
        }

        // Duplicate guard: check if already posted in expenses table
        if (!empty($expense['voucher_id']) && (int)$expense['voucher_id'] > 0) {
            $chk = $this->conn->prepare("
                SELECT voucher_no FROM accounting_vouchers 
                WHERE id = ? AND institution_id = ? AND status = 'posted'
            ");
            if ($chk) {
                $chk->bind_param("ii", $expense['voucher_id'], $this->institutionId);
                $chk->execute();
                $vRow = $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($vRow) {
                    return [
                        'success'        => false,
                        'already_posted' => true,
                        'voucher_id'     => (int)$expense['voucher_id'],
                        'voucher_no'     => $vRow['voucher_no'],
                        'message'        => "Daybook voucher ({$vRow['voucher_no']}) has already been posted for this expense."
                    ];
                }
            }
        }

        // Status guard: only approved or paid expenses can be posted
        if (!in_array($expense['status'], ['approved', 'paid'], true)) {
            return [
                'success' => false,
                'message' => "Only approved or paid expenses can be posted to Daybook. Current status: {$expense['status']}."
            ];
        }

        $daybook = new DaybookService($this->conn, $this->institutionId);
        $daybook->ensureDefaultVoucherTypes();

        $paymentMethod = strtolower((string)$expense['payment_method']);
        $amount = round((float)$expense['amount'], 2);
        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Expense amount must be greater than zero.'];
        }

        // Determine voucher type: Cash -> CPV, Bank/Cheque/Online -> BPV
        $voucherType = ($paymentMethod === 'cash') ? 'CPV' : 'BPV';

        // 1. Resolve Credit Account (Payment Source)
        $creditAccount = null;
        if ($voucherType === 'CPV') {
            $creditAccount = $daybook->resolveSystemAccount('cash');
            if (!$creditAccount) {
                $cashAccs = $daybook->getAccounts('asset');
                foreach ($cashAccs as $acc) {
                    if (!empty($acc['is_cash_account'])) {
                        $creditAccount = $acc;
                        break;
                    }
                }
            }
            if (!$creditAccount) {
                // Auto-create default CASH account if none exists
                $cRes = $daybook->saveAccount([
                    'account_code'    => 'CASH-MAIN',
                    'account_name'    => 'Cash in Hand',
                    'account_type'    => 'asset',
                    'normal_balance'  => 'debit',
                    'is_cash_account' => 1
                ]);
                if ($cRes['success']) {
                    $creditAccount = ['id' => $cRes['id'], 'account_name' => 'Cash in Hand'];
                }
            }
        } else {
            $creditAccount = $daybook->resolveSystemAccount('bank');
            if (!$creditAccount) {
                $bankAccs = $daybook->getAccounts('asset');
                foreach ($bankAccs as $acc) {
                    if (!empty($acc['is_bank_account'])) {
                        $creditAccount = $acc;
                        break;
                    }
                }
            }
            if (!$creditAccount) {
                // Auto-create default BANK account if none exists
                $bRes = $daybook->saveAccount([
                    'account_code'    => 'BANK-MAIN',
                    'account_name'    => 'Main Bank Account',
                    'account_type'    => 'asset',
                    'normal_balance'  => 'debit',
                    'is_bank_account' => 1
                ]);
                if ($bRes['success']) {
                    $creditAccount = ['id' => $bRes['id'], 'account_name' => 'Main Bank Account'];
                }
            }
        }

        if (!$creditAccount) {
            return ['success' => false, 'message' => "Unable to resolve payment {$voucherType} asset account."];
        }

        // 2. Resolve Debit Account (Expense Outflow)
        $debitAccount = null;
        $category = trim((string)$expense['category']);
        if ($category !== '') {
            $catStmt = $this->conn->prepare("
                SELECT * FROM accounting_accounts 
                WHERE institution_id = ? AND account_type = 'expense' AND is_active = 1
                  AND (LOWER(account_name) = LOWER(?) OR LOWER(account_code) = LOWER(?))
                LIMIT 1
            ");
            if ($catStmt) {
                $catStmt->bind_param("iss", $this->institutionId, $category, $category);
                $catStmt->execute();
                $debitAccount = $catStmt->get_result()->fetch_assoc();
                $catStmt->close();
            }
        }

        if (!$debitAccount) {
            $debitAccount = $daybook->resolveSystemAccount('expense');
        }

        if (!$debitAccount) {
            $expAccs = $daybook->getAccounts('expense');
            if (!empty($expAccs)) {
                $debitAccount = $expAccs[0];
            }
        }

        if (!$debitAccount) {
            // Auto-create default operational expense account
            $eRes = $daybook->saveAccount([
                'account_code'   => 'EXP-OPERATIONAL',
                'account_name'   => 'General Operating Expenses',
                'account_type'   => 'expense',
                'normal_balance' => 'debit'
            ]);
            if ($eRes['success']) {
                $debitAccount = ['id' => $eRes['id'], 'account_name' => 'General Operating Expenses'];
            }
        }

        if (!$debitAccount) {
            return ['success' => false, 'message' => 'Unable to resolve operational expense account.'];
        }

        // Narration formatting
        $vendorPart = !empty($expense['vendor_name']) ? " | Vendor: {$expense['vendor_name']}" : '';
        $billPart = !empty($expense['bill_number']) ? " | Bill #: {$expense['bill_number']}" : '';
        $narration = "Expense #{$expenseId}: {$expense['title']}{$billPart}{$vendorPart}";
        if (mb_strlen($narration) > 250) {
            $narration = mb_substr($narration, 0, 247) . '...';
        }

        $voucherDate = !empty($expense['payment_date']) ? $expense['payment_date'] : $expense['expense_date'];

        $entries = [
            [
                'account_id' => (int)$debitAccount['id'],
                'debit'      => $amount,
                'credit'     => 0.0,
                'narration'  => $narration
            ],
            [
                'account_id' => (int)$creditAccount['id'],
                'debit'      => 0.0,
                'credit'     => $amount,
                'narration'  => $narration
            ]
        ];

        // Post through DaybookService with atomic lock on source_module & source_id
        $postRes = $daybook->postVoucher(
            $voucherType,
            $voucherDate,
            $entries,
            $narration,
            $userId > 0 ? $userId : null,
            'expense',
            $expenseId,
            false
        );

        if (!$postRes['success']) {
            return $postRes;
        }

        $voucherId = (int)$postRes['voucher_id'];
        $voucherNo = (string)$postRes['voucher_no'];

        // Link voucher back to expense and ensure status is paid
        $upd = $this->conn->prepare("
            UPDATE expenses 
            SET voucher_id = ?, status = 'paid', payment_date = COALESCE(payment_date, ?) 
            WHERE id = ? AND institution_id = ?
        ");
        if (!$upd) {
            return ['success' => false, 'message' => $this->conn->error];
        }
        $upd->bind_param("isii", $voucherId, $voucherDate, $expenseId, $this->institutionId);
        $ok = $upd->execute();
        $upd->close();

        if (!$ok) {
            return ['success' => false, 'message' => 'Failed to link posted voucher ID to expense record.'];
        }

        return [
            'success'    => true,
            'voucher_id' => $voucherId,
            'voucher_no' => $voucherNo
        ];
    }

    // =========================================================================
    // 5. REPORTS & METRICS INTEGRATION
    // =========================================================================

    /**
     * Get comprehensive expense report data
     * Only approved/paid count as operational outflows.
     * Draft/submitted expenses appear as pending risk/warning metrics.
     */
    public function getExpenseReport(
        string $filterPreset = 'this_month',
        string $customStart = '',
        string $customEnd = '',
        ?string $categoryFilter = null,
        ?int $vendorFilter = null
    ): array {
        $today = date('Y-m-d');
        if ($filterPreset === 'today') {
            $startDate = $today;
            $endDate = $today;
        } elseif ($filterPreset === 'this_week') {
            $startDate = date('Y-m-d', strtotime('monday this week'));
            $endDate = date('Y-m-d', strtotime('sunday this week'));
        } elseif ($filterPreset === 'this_year') {
            $startDate = date('Y-01-01');
            $endDate = date('Y-12-31');
        } elseif ($filterPreset === 'all') {
            $startDate = '2000-01-01';
            $endDate = '2099-12-31';
        } elseif ($filterPreset === 'custom' && !empty($customStart) && !empty($customEnd)) {
            $startDate = $customStart;
            $endDate = $customEnd;
        } else {
            $filterPreset = 'this_month';
            $startDate = date('Y-m-01');
            $endDate = date('Y-m-t');
        }

        $category = !empty($categoryFilter) ? trim($categoryFilter) : null;
        $vendorId = !empty($vendorFilter) && (int)$vendorFilter > 0 ? (int)$vendorFilter : null;

        // Base where condition builder
        $buildWhere = function(string $alias = '', bool $onlyApprovedPaid = true) use ($startDate, $endDate, $category, $vendorId) {
            $prefix = $alias !== '' ? "{$alias}." : '';
            $where = " WHERE {$prefix}institution_id = ? AND {$prefix}expense_date BETWEEN ? AND ?";
            $types = "iss";
            $params = [$this->institutionId, $startDate, $endDate];

            if ($onlyApprovedPaid) {
                $where .= " AND {$prefix}status IN ('approved', 'paid')";
            }

            if ($category !== null) {
                $where .= " AND {$prefix}category = ?";
                $types .= "s";
                $params[] = $category;
            }

            if ($vendorId !== null) {
                $where .= " AND {$prefix}vendor_id = ?";
                $types .= "i";
                $params[] = $vendorId;
            }

            return [$where, $types, $params];
        };

        // 1. KPI Summary Metrics (Operational Outflows = approved/paid)
        [$kpiWhere, $kpiTypes, $kpiParams] = $buildWhere('', true);
        $kpiSql = "SELECT
            COUNT(*) as total_count,
            COALESCE(SUM(amount), 0) as total_amount,
            COALESCE(AVG(amount), 0) as avg_amount,
            COALESCE(MAX(amount), 0) as max_amount
            FROM expenses {$kpiWhere}";

        $totalAmount = 0.0;
        $approvedCount = 0;
        $avgAmount = 0.0;
        $maxAmount = 0.0;

        $stmt = $this->conn->prepare($kpiSql);
        if ($stmt) {
            $stmt->bind_param($kpiTypes, ...$kpiParams);
            $stmt->execute();
            $kpiRes = $stmt->get_result()->fetch_assoc();
            $approvedCount = (int)($kpiRes['total_count'] ?? 0);
            $totalAmount = (float)($kpiRes['total_amount'] ?? 0.0);
            $avgAmount = (float)($kpiRes['avg_amount'] ?? 0.0);
            $maxAmount = (float)($kpiRes['max_amount'] ?? 0.0);
            $stmt->close();
        }

        // Pending Expenses Risk / Warning Total
        [$allWhere, $allTypes, $allParams] = $buildWhere('', false);
        $pendingSql = "SELECT
            COUNT(*) as pending_count,
            COALESCE(SUM(amount), 0) as pending_amount
            FROM expenses {$allWhere} AND status IN ('draft', 'submitted')";

        $pendingCount = 0;
        $pendingAmount = 0.0;

        $pStmt = $this->conn->prepare($pendingSql);
        if ($pStmt) {
            $pStmt->bind_param($allTypes, ...$allParams);
            $pStmt->execute();
            $pRes = $pStmt->get_result()->fetch_assoc();
            $pendingCount = (int)($pRes['pending_count'] ?? 0);
            $pendingAmount = (float)($pRes['pending_amount'] ?? 0.0);
            $pStmt->close();
        }

        // Rejected count
        $rejectedSql = "SELECT
            COUNT(*) as rejected_count,
            COALESCE(SUM(amount), 0) as rejected_amount
            FROM expenses {$allWhere} AND status = 'rejected'";

        $rejectedCount = 0;
        $rejectedAmount = 0.0;

        $rStmt = $this->conn->prepare($rejectedSql);
        if ($rStmt) {
            $rStmt->bind_param($allTypes, ...$allParams);
            $rStmt->execute();
            $rRes = $rStmt->get_result()->fetch_assoc();
            $rejectedCount = (int)($rRes['rejected_count'] ?? 0);
            $rejectedAmount = (float)($rRes['rejected_amount'] ?? 0.0);
            $rStmt->close();
        }

        // 2. Category Breakdown (Approved / Paid Outflows)
        [$catWhere, $catTypes, $catParams] = $buildWhere('', true);
        $catSql = "SELECT
            category,
            COUNT(*) as cat_count,
            COALESCE(SUM(amount), 0) as cat_amount
            FROM expenses {$catWhere}
            GROUP BY category ORDER BY cat_amount DESC";

        $categoryBreakdown = [];
        $catStmt = $this->conn->prepare($catSql);
        if ($catStmt) {
            $catStmt->bind_param($catTypes, ...$catParams);
            $catStmt->execute();
            $catRes = $catStmt->get_result();
            while ($row = $catRes->fetch_assoc()) {
                $amt = (float)$row['cat_amount'];
                $pct = $totalAmount > 0 ? round(($amt / $totalAmount) * 100, 1) : 0.0;
                $categoryBreakdown[] = [
                    'category'     => $row['category'] ?: 'Uncategorized',
                    'count'        => (int)$row['cat_count'],
                    'total_amount' => $amt,
                    'percentage'   => $pct,
                ];
            }
            $catStmt->close();
        }

        // 3. 6-Month Spending Trend (Approved / Paid Outflows)
        $trendMonths = [];
        $todayFirst = new DateTime(date('Y-m-01'));
        try {
            $cand = new DateTime($endDate);
            $anchor = ($cand > $todayFirst || $filterPreset === 'all') ? $todayFirst : new DateTime($cand->format('Y-m-01'));
        } catch (Throwable $e) {
            $anchor = $todayFirst;
        }

        for ($i = 5; $i >= 0; $i--) {
            $m = (clone $anchor)->modify("-{$i} month");
            $key = $m->format('Y-m');
            $trendMonths[$key] = [
                'ym'           => $key,
                'month_label'  => $m->format('M Y'),
                'total_amount' => 0.0,
                'count'        => 0,
            ];
        }

        $trendStart = (clone $anchor)->modify("-5 month")->format('Y-m-01');
        $trendEnd = (clone $anchor)->format('Y-m-t');

        $trendSql = "SELECT
            DATE_FORMAT(expense_date, '%Y-%m') as ym,
            COUNT(*) as m_count,
            COALESCE(SUM(amount), 0) as m_amount
            FROM expenses
            WHERE institution_id = ? AND expense_date BETWEEN ? AND ? AND status IN ('approved', 'paid')";

        $trendParams = [$this->institutionId, $trendStart, $trendEnd];
        $trendTypes = "iss";
        if ($category !== null) {
            $trendSql .= " AND category = ?";
            $trendParams[] = $category;
            $trendTypes .= "s";
        }
        if ($vendorId !== null) {
            $trendSql .= " AND vendor_id = ?";
            $trendParams[] = $vendorId;
            $trendTypes .= "i";
        }
        $trendSql .= " GROUP BY ym ORDER BY ym ASC";

        $trendStmt = $this->conn->prepare($trendSql);
        if ($trendStmt) {
            $trendStmt->bind_param($trendTypes, ...$trendParams);
            $trendStmt->execute();
            $trendRes = $trendStmt->get_result();
            while ($tRow = $trendRes->fetch_assoc()) {
                $ymKey = $tRow['ym'];
                if (isset($trendMonths[$ymKey])) {
                    $trendMonths[$ymKey]['total_amount'] = (float)$tRow['m_amount'];
                    $trendMonths[$ymKey]['count'] = (int)$tRow['m_count'];
                }
            }
            $trendStmt->close();
        }
        $monthlyTrend = array_values($trendMonths);

        // 4. Highest Outflows (Top 5 Approved/Paid in period)
        [$topWhere, $topTypes, $topParams] = $buildWhere('e', true);
        $topSql = "SELECT e.*, u.name as added_by_name, v.vendor_name
            FROM expenses e
            LEFT JOIN users u ON e.added_by = u.id
            LEFT JOIN expense_vendors v ON e.vendor_id = v.id
            {$topWhere}
            ORDER BY e.amount DESC, e.id DESC LIMIT 5";

        $topExpenses = [];
        $topStmt = $this->conn->prepare($topSql);
        if ($topStmt) {
            $topStmt->bind_param($topTypes, ...$topParams);
            $topStmt->execute();
            $topRes = $topStmt->get_result();
            while ($row = $topRes->fetch_assoc()) {
                $topExpenses[] = $row;
            }
            $topStmt->close();
        }

        // 5. Full Filtered Expense Records (Includes all statuses for operational tracking)
        [$listWhere, $listTypes, $listParams] = $buildWhere('e', false);
        $expSql = "SELECT 
                e.*, 
                u.name as added_by_name,
                v.vendor_name,
                av.voucher_no,
                vt.type_code as voucher_type,
                COALESCE(i.item_count, 0) as item_count
            FROM expenses e
            LEFT JOIN users u ON e.added_by = u.id
            LEFT JOIN expense_vendors v ON e.vendor_id = v.id
            LEFT JOIN accounting_vouchers av ON e.voucher_id = av.id
            LEFT JOIN accounting_voucher_types vt ON av.voucher_type_id = vt.id
            LEFT JOIN (
                SELECT expense_id, COUNT(*) as item_count 
                FROM expense_items 
                WHERE institution_id = ? 
                GROUP BY expense_id
            ) i ON i.expense_id = e.id
            {$listWhere}
            ORDER BY e.expense_date DESC, e.id DESC";

        $expenses = [];
        $expStmt = $this->conn->prepare($expSql);
        if ($expStmt) {
            $mergedTypes = "i" . $listTypes;
            $mergedParams = array_merge([$this->institutionId], $listParams);
            $expStmt->bind_param($mergedTypes, ...$mergedParams);
            $expStmt->execute();
            $expRes = $expStmt->get_result();
            while ($row = $expRes->fetch_assoc()) {
                $expenses[] = $row;
            }
            $expStmt->close();
        }

        // 6. Distinct Category Catalog
        $categories = [];
        $catListStmt = $this->conn->prepare("SELECT DISTINCT category FROM expenses WHERE institution_id = ? AND category IS NOT NULL AND TRIM(category) != '' ORDER BY category ASC");
        if ($catListStmt) {
            $catListStmt->bind_param("i", $this->institutionId);
            $catListStmt->execute();
            $catListRes = $catListStmt->get_result();
            while ($cRow = $catListRes->fetch_assoc()) {
                $categories[] = $cRow['category'];
            }
            $catListStmt->close();
        }

        // 7. Active Vendors for filtering
        $vendors = $this->getVendors(true);

        return [
            'filter_preset'      => $filterPreset,
            'start_date'         => $startDate,
            'end_date'           => $endDate,
            'category_filter'    => $category,
            'vendor_filter'      => $vendorId,
            'metrics'            => [
                'total_expenses'      => $totalAmount,
                'count'               => $approvedCount,
                'avg_amount'          => $avgAmount,
                'max_amount'          => $maxAmount,
                'pending_count'       => $pendingCount,
                'pending_amount'      => $pendingAmount,
                'rejected_count'      => $rejectedCount,
                'rejected_amount'     => $rejectedAmount,
                'total_entries_count' => count($expenses)
            ],
            'category_breakdown' => $categoryBreakdown,
            'monthly_trend'      => $monthlyTrend,
            'top_expenses'       => $topExpenses,
            'expenses'           => $expenses,
            'categories'         => $categories,
            'vendors'            => $vendors
        ];
    }

    /**
     * Get simple metrics (for dashboard / fee views)
     */
    public function getExpenseMetrics(?int $sessionId = null): array {
        $sess = $sessionId !== null ? $sessionId : ($this->activeSessionId ?? -1);
        $currMonthStart = date('Y-m-01');
        $currMonthEnd = date('Y-m-t');

        $stmt = $this->conn->prepare("SELECT
            COUNT(CASE WHEN status IN ('approved', 'paid') THEN 1 END) as approved_count,
            COALESCE(SUM(CASE WHEN status IN ('approved', 'paid') THEN amount ELSE 0 END), 0) as total_amount,
            COALESCE(SUM(CASE WHEN status IN ('approved', 'paid') AND expense_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) as month_amount,
            COUNT(CASE WHEN status IN ('draft', 'submitted') THEN 1 END) as pending_count,
            COALESCE(SUM(CASE WHEN status IN ('draft', 'submitted') THEN amount ELSE 0 END), 0) as pending_amount
            FROM expenses
            WHERE institution_id = ? AND (session_id = ? OR ? = -1)");

        $total = 0.0;
        $thisMonth = 0.0;
        $count = 0;
        $pendingCount = 0;
        $pendingAmount = 0.0;

        if ($stmt) {
            $stmt->bind_param("ssiii", $currMonthStart, $currMonthEnd, $this->institutionId, $sess, $sess);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $count = (int)($res['approved_count'] ?? 0);
            $total = (float)($res['total_amount'] ?? 0.0);
            $thisMonth = (float)($res['month_amount'] ?? 0.0);
            $pendingCount = (int)($res['pending_count'] ?? 0);
            $pendingAmount = (float)($res['pending_amount'] ?? 0.0);
            $stmt->close();
        }

        return [
            'total_expenses' => $total,
            'this_month'     => $thisMonth,
            'count'          => $count,
            'pending_count'  => $pendingCount,
            'pending_amount' => $pendingAmount
        ];
    }

    /**
     * Export Expenses to CSV with formula injection sanitization and UTF-8 BOM
     */
    public function exportExpensesCsv(array $filters = [], string $institutionName = ''): void {
        $preset = $filters['filter'] ?? 'this_month';
        $start = $filters['start_date'] ?? '';
        $end = $filters['end_date'] ?? '';
        $cat = !empty($filters['category']) ? $filters['category'] : null;
        $vendor = !empty($filters['vendor_id']) ? (int)$filters['vendor_id'] : null;

        $data = $this->getExpenseReport($preset, $start, $end, $cat, $vendor);
        $expenses = $data['expenses'];

        $filename = 'expenses_' . date('Y-m-d') . '.csv';

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: max-age=0');
        }

        $out = fopen('php://output', 'w');

        // UTF-8 BOM for Microsoft Excel compatibility
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

        // CSV Injection Sanitization Helper
        $clean = function($val) {
            $str = (string)($val ?? '');
            if (in_array(substr($str, 0, 1), ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $str;
            }
            return $str;
        };

        // Header Metadata
        fputcsv($out, [$clean($institutionName ?: 'ScholarAIMS'), 'Expense Outflow Report']);
        fputcsv($out, ['Period:', $data['start_date'] . ' to ' . $data['end_date']]);
        fputcsv($out, ['Approved/Paid Outflows:', number_format($data['metrics']['total_expenses'], 2)]);
        fputcsv($out, ['Pending Warnings:', number_format($data['metrics']['pending_amount'], 2) . ' (' . $data['metrics']['pending_count'] . ' bills)']);
        fputcsv($out, []);

        // Column Headers
        fputcsv($out, [
            'ID',
            'Date',
            'Title',
            'Bill #',
            'Vendor / Supplier',
            'Category',
            'Payment Method',
            'Status',
            'Amount',
            'Items Count',
            'Voucher #',
            'Added By',
            'Description'
        ]);

        foreach ($expenses as $exp) {
            fputcsv($out, [
                $exp['id'],
                $exp['expense_date'],
                $clean($exp['title']),
                $clean($exp['bill_number'] ?? ''),
                $clean($exp['vendor_name'] ?? 'None'),
                $clean($exp['category']),
                strtoupper((string)$exp['payment_method']),
                strtoupper((string)$exp['status']),
                number_format((float)$exp['amount'], 2, '.', ''),
                (int)($exp['item_count'] ?? 0),
                $clean($exp['voucher_no'] ?? ''),
                $clean($exp['added_by_name'] ?? 'Staff'),
                $clean($exp['description'] ?? '')
            ]);
        }

        fclose($out);
    }
}



