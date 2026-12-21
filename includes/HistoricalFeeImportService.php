<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/FeePaymentService.php';
require_once __DIR__ . '/FeeInvoiceService.php';
require_once __DIR__ . '/FinancePeriodService.php';
require_once __DIR__ . '/audit_helpers.php';

final class HistoricalFeeImportService
{
    public const HEADER = ['student_id','challan_no','issue_date','due_date','total_amount','paid_amount','payment_date','payment_mode','status'];

    public function __construct(private mysqli $db, private int $tenant, private int $session, private DateTimeZone $zone) {}

    public function import(array $file, int $actor, string $email, array $institution): array
    {
        $validation = validateUploadedFile($file, ['csv'], 2 * 1024 * 1024);
        if (!$validation['valid']) return ['status'=>'error','message'=>$validation['error']];
        if (min($this->tenant, $this->session, $actor) <= 0) return ['status'=>'error','message'=>'Select an active session.'];
        $handle = fopen($file['tmp_name'], 'rb');
        if (!$handle) return ['status'=>'error','message'=>'Cannot read the CSV file.'];
        $transaction = false;
        $line = 1;
        try {
            if (fread($handle, 3) !== "\xEF\xBB\xBF") rewind($handle);
            if (fgetcsv($handle, 0, ',', '"', '') !== self::HEADER) throw new DomainException('Use the downloaded template headings.');
            $today = (new DateTimeImmutable('today', $this->zone))->format('Y-m-d');
            $rows = [];
            while (($fields = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                ++$line;
                if ($fields === [null]) continue;
                if (count($rows) >= 500 || count($fields) !== count(self::HEADER)) throw new DomainException('Use nine fields per row and up to 500 records.');
                [$student,$ref,$issued,$due,$total,$paid,$received,$mode,$state] = array_map('trim', $fields);
                if (!preg_match('/^[1-9]\d{0,9}$/D', $student) || !preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]{0,49}$~D', $ref)
                    || isset($rows[strtolower($ref)])) throw new DomainException('Provide a valid student ID and unique challan number.');
                foreach ([$total,$paid] as $amount) {
                    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $amount)) throw new DomainException('Use nonnegative amounts with up to two decimal places.');
                }
                $total = (float)$total;
                $paid = (float)$paid;
                $state = strtolower($state);
                if ($total <= 0 || $paid > $total || $state !== ($paid == 0 ? 'unpaid' : ($paid == $total ? 'paid' : 'partial'))) {
                    throw new DomainException('Check the total, paid amount and payment status.');
                }
                foreach ($paid > 0 ? [$issued,$due,$received] : [$issued,$due] as $date) {
                    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->zone);
                    if (!$d || $d->format('Y-m-d') !== $date || $date < '1000-01-01') throw new DomainException('Use valid YYYY-MM-DD dates.');
                }
                if ($issued > $today || $due < $issued || ($paid > 0 && ($received < $issued || $received > $today))) {
                    throw new DomainException('Check the issue, due and received dates.');
                }
                if ($paid > 0 ? strtolower($mode) !== 'cash' : ($received !== '' || $mode !== '')) {
                    throw new DomainException('Use cash for receipts, leave unpaid receipt fields blank and reconcile bank payments separately.');
                }
                $rows[strtolower($ref)] = [$line,(int)$student,$ref,$issued,$due,$total,$paid,$received,$state];
            }
            if (!$rows || !feof($handle)) throw new DomainException('Upload a complete CSV with at least one record.');
            $payments = new FeePaymentService($this->db, $this->tenant, $this->session, $this->zone);
            $scope = $this->db->prepare('SELECT id FROM students WHERE institution_id=? AND session_id=? AND id=? FOR UPDATE');
            $existing = $this->db->prepare('SELECT id,student_id,session_id,title,DATE(issued_at) AS issued,due_date,total_amount,paid_amount,status FROM fee_invoices WHERE institution_id=? AND consumer_number=? FOR UPDATE');
            $invoices = new FeeInvoiceService($this->db, $this->tenant, $this->session, $this->zone);
            if (!$this->db->begin_transaction()) throw new RuntimeException();
            $transaction = true;
            $periods = new FinancePeriodService($this->db, $this->tenant);
            $created = $skipped = 0;
            foreach ($rows as [$line,$student,$ref,$issued,$due,$total,$paid,$received,$state]) {
                $scope->bind_param('iii', $this->tenant, $this->session, $student);
                if (!$scope->execute() || !$scope->get_result()->fetch_row()) throw new DomainException('Student unavailable in the active session.');
                $title = 'Historical challan ' . $ref;
                $existing->bind_param('is', $this->tenant, $ref);
                if (!$existing->execute()) throw new RuntimeException();
                $old = $existing->get_result()->fetch_assoc();
                if ($old) {
                    if ((int)$old['student_id'] !== $student || (int)$old['session_id'] !== $this->session || $old['title'] !== $title
                        || $old['issued'] !== $issued || $old['due_date'] !== $due || (float)$old['total_amount'] !== $total
                        || (float)$old['paid_amount'] !== $paid || $old['status'] !== $state) {
                        throw new DomainException('Challan already exists with different details. No records were overwritten.');
                    }
                    if ($paid > 0) {
                        $receipt = $this->db->prepare("SELECT payment_date,payment_method FROM fee_payments WHERE institution_id=? AND invoice_id=? AND status='captured'");
                        $receipt->bind_param('ii', $this->tenant, $old['id']);
                        if (!$receipt->execute()) throw new RuntimeException();
                        $records = $receipt->get_result()->fetch_all(MYSQLI_ASSOC);
                        if (count($records) !== 1 || substr($records[0]['payment_date'],0,10) !== $received || $records[0]['payment_method'] !== 'cash') {
                            throw new DomainException('Existing payment differs from this row.');
                        }
                    }
                    ++$skipped;
                    continue;
                }
                $periods->assertDateOpen($issued);
                if ($paid > 0) $periods->assertDateOpen($received);
                $invoiceId = $invoices->createHistoricalInvoice($student,$ref,$issued,$due,$total,$actor);
                if ($paid > 0) {
                    $result = $payments->recordPayment($invoiceId,$paid,'cash',$actor,$email,$institution,$received,
                        'Historical CSV import',false,null,null,[],['outer_transaction'=>true,'historical_import'=>true]);
                    if (($result['status'] ?? '') !== 'success') throw new DomainException($result['message'] ?? 'Receipt could not be posted.');
                }
                ++$created;
            }
            if (!logAdminAction($this->db,$this->tenant,$email,'IMPORT_HISTORIC_FEES',"Session {$this->session}, imported {$created}, skipped {$skipped}")
                || !$this->db->commit()) throw new RuntimeException();
            return ['status'=>'success','message'=>"Imported {$created} challans. Skipped {$skipped} matching records.",'created'=>$created,'skipped'=>$skipped];
        } catch (Throwable $e) {
            if ($transaction) $this->db->rollback();
            return ['status'=>'error','message'=>"CSV row {$line}. " . ($e instanceof DomainException ? $e->getMessage() : 'Import failed. No changes saved.')];
        } finally {
            fclose($handle);
        }
    }
}
