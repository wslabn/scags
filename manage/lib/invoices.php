<?php
// Invoicing logic. One invoice bills one customer for one or more jobs.
//   create  -> as a DRAFT: held, not yet owed; its jobs stay "complete" and it is not counted as outstanding.
//              Drafts can be edited, can take more jobs, and are issued (billed) when you are ready.
//   issue   -> a draft becomes a real, unpaid invoice with invoice/due dates; its jobs become "invoiced"
//   (an invoice can also be created and issued in one step)
//   paid    -> the invoice and ALL of its jobs become "paid"
//   reopen  -> a paid invoice goes back to unpaid; its jobs go back to "invoiced"
//   void    -> an unpaid invoice is cancelled; its jobs go back to "complete" and can be re-billed
//   delete  -> only voided invoices can be removed
// Every change runs in a single transaction, so a job and its invoice never disagree.
// Each function returns an error message string (or ['error' => ...]) on failure, null/['id' => ...] on success.

const INVOICE_PAYMENT_METHODS = ['Cash', 'Check', 'Card', 'Bank transfer', 'Other'];
const INVOICE_DEFAULT_TERMS_DAYS = 15;

// Company details shown at the top of a printed invoice. Edit here to change them.
function invoiceCompany(): array {
    return [
        'name'     => APP_NAME,
        'location' => 'Plant City, Florida',
        'phone'    => '(813) 750-0807',
        'email'    => defined('NOTIFY_EMAIL') ? NOTIFY_EMAIL : '',
    ];
}

function money($amount): string {
    return '$' . number_format((float)$amount, 2);
}

function toCents($value): int {
    return (int)round(((float)$value) * 100);
}

function centsToDecimal(int $cents): string {
    return number_format($cents / 100, 2, '.', '');
}

function customerDisplayName(array $c): string {
    return trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
}

function validDate(?string $d): bool {
    if ($d === null || $d === '') return false;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

// [label, bootstrap colour] for an invoice row. Unpaid invoices past their due date show as overdue.
function invoiceStatusBadge(array $inv): array {
    if ($inv['status'] === 'draft') return ['Draft', 'info'];
    if ($inv['status'] === 'paid') return ['Paid', 'success'];
    if ($inv['status'] === 'void') return ['Void', 'secondary'];
    if (!empty($inv['due_date']) && $inv['due_date'] < date('Y-m-d')) return ['Overdue', 'danger'];
    return ['Unpaid', 'warning text-dark'];
}

// The invoice a job is currently on (unpaid or paid), or null. Voided invoices release their jobs.
function jobInvoice(PDO $db, int $jobId): ?array {
    $stmt = $db->prepare("SELECT i.* FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id
                          WHERE ii.job_id = ? AND i.status <> 'void' LIMIT 1");
    $stmt->execute([$jobId]);
    return $stmt->fetch() ?: null;
}

// Jobs for a customer that can go on a new invoice: complete (or marked invoiced by hand
// before invoicing existed) and not already on an invoice.
function invoiceableJobs(PDO $db, int $customerId): array {
    $stmt = $db->prepare("
        SELECT j.*, l.name AS location_name
        FROM jobs j
        LEFT JOIN locations l ON l.id = j.location_id
        WHERE j.customer_id = ?
          AND j.status IN ('complete','invoiced')
          AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)
        ORDER BY j.scheduled_date, j.id
    ");
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

// Add job rows to an invoice. $jobs come from a locked SELECT; $amounts is [jobId => cents].
function insertInvoiceItems(PDO $db, int $invoiceId, array $jobs, array $amounts): void {
    $item = $db->prepare("INSERT INTO invoice_items (invoice_id, job_id, description, service_type, job_date, location_name, amount)
                          VALUES (?,?,?,?,?,?,?)");
    foreach ($jobs as $j) {
        $item->execute([
            $invoiceId, $j['id'], $j['job_name'] ?: $j['service_type'], $j['service_type'],
            $j['scheduled_date'], $j['location_name'], centsToDecimal((int)$amounts[$j['id']]),
        ]);
    }
}

// Lock and fetch jobs that can go on an invoice for this customer (complete, or marked invoiced
// by hand, and not already on an invoice). Must run inside a transaction.
function lockEligibleJobs(PDO $db, int $customerId, array $jobIds): array {
    $in   = implode(',', array_fill(0, count($jobIds), '?'));
    $stmt = $db->prepare("
        SELECT j.*, l.name AS location_name
        FROM jobs j
        LEFT JOIN locations l ON l.id = j.location_id
        WHERE j.id IN ($in) AND j.customer_id = ? AND j.status IN ('complete','invoiced')
          AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)
        FOR UPDATE
    ");
    $stmt->execute(array_merge($jobIds, [$customerId]));
    return $stmt->fetchAll();
}

const INVOICE_JOB_ERROR = 'One or more selected jobs cannot be invoiced. They may belong to another customer, not be complete, or already be on an invoice.';

// Recalculate subtotal, tax and total from the line items. Run inside a transaction.
function recalcInvoice(PDO $db, int $id): void {
    $stmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM invoice_items WHERE invoice_id = ?");
    $stmt->execute([$id]);
    $subC = toCents($stmt->fetchColumn());
    $stmt = $db->prepare("SELECT tax_rate FROM invoices WHERE id = ?");
    $stmt->execute([$id]);
    $taxC = (int)round($subC * (float)$stmt->fetchColumn() / 100);
    $db->prepare("UPDATE invoices SET subtotal=?, tax_amount=?, total=? WHERE id=?")
       ->execute([centsToDecimal($subC), centsToDecimal($taxC), centsToDecimal($subC + $taxC), $id]);
}

// $amounts: [jobId => cents]. Returns ['id' => invoiceId] or ['error' => message].
// $draft = true holds the invoice: jobs stay "complete", no due date, not counted as outstanding.
// $draft = false issues it immediately: jobs become "invoiced".
function createInvoice(PDO $db, int $customerId, array $amounts, string $issueDate, ?string $dueDate,
                       float $taxRate, string $notes, ?int $userId, bool $draft = false): array {
    if (!$customerId)            return ['error' => 'Please select a customer.'];
    if (!$amounts)               return ['error' => 'Select at least one job to invoice.'];
    if (!validDate($issueDate))  return ['error' => 'Enter a valid invoice date.'];
    if (!$draft && $dueDate !== null && $dueDate !== '' && !validDate($dueDate)) return ['error' => 'Enter a valid due date.'];
    if ($taxRate < 0 || $taxRate > 100) return ['error' => 'Tax rate must be between 0 and 100.'];
    foreach ($amounts as $c) {
        if ($c < 0) return ['error' => 'Amounts cannot be negative.'];
    }

    $jobIds = array_map('intval', array_keys($amounts));
    try {
        $db->beginTransaction();

        // Lock the jobs so two people cannot invoice the same job at once.
        $jobs = lockEligibleJobs($db, $customerId, $jobIds);
        if (count($jobs) !== count($jobIds)) {
            $db->rollBack();
            return ['error' => INVOICE_JOB_ERROR];
        }

        $due = ($draft || $dueDate === null || $dueDate === '') ? null : $dueDate;
        $ins = $db->prepare("INSERT INTO invoices
            (invoice_number, customer_id, issue_date, due_date, status, subtotal, tax_rate, tax_amount, total, notes, created_by)
            VALUES (?,?,?,?,?, 0,?,0,0,?,?)");
        $ins->execute([
            'TMP-' . bin2hex(random_bytes(6)), $customerId, $issueDate, $due, $draft ? 'draft' : 'open',
            number_format($taxRate, 2, '.', ''), trim($notes) ?: null, $userId,
        ]);
        $invoiceId = (int)$db->lastInsertId();
        $db->prepare("UPDATE invoices SET invoice_number = ? WHERE id = ?")
           ->execute([sprintf('INV-%04d', $invoiceId), $invoiceId]);

        insertInvoiceItems($db, $invoiceId, $jobs, $amounts);
        recalcInvoice($db, $invoiceId);
        if (!$draft) {
            $in = implode(',', array_fill(0, count($jobIds), '?'));
            $db->prepare("UPDATE jobs SET status = 'invoiced' WHERE id IN ($in)")->execute($jobIds);
        }

        $db->commit();
        return ['id' => $invoiceId];
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('createInvoice failed: ' . $e->getMessage());
        return ['error' => 'Could not create the invoice. Nothing was changed.'];
    }
}

// Fetch an invoice row with a lock, inside the caller's transaction.
function lockInvoice(PDO $db, int $id): ?array {
    $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? FOR UPDATE");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function setInvoiceJobStatus(PDO $db, int $invoiceId, string $status): void {
    $db->prepare("UPDATE jobs j JOIN invoice_items ii ON ii.job_id = j.id SET j.status = ? WHERE ii.invoice_id = ?")
       ->execute([$status, $invoiceId]);
}

// Change dates, tax and notes of an unpaid invoice. Line items stay as they are.
function updateInvoiceDetails(PDO $db, int $id, string $issueDate, ?string $dueDate, float $taxRate, string $notes): ?string {
    if (!validDate($issueDate)) return 'Enter a valid invoice date.';
    if ($dueDate !== null && $dueDate !== '' && !validDate($dueDate)) return 'Enter a valid due date.';
    if ($taxRate < 0 || $taxRate > 100) return 'Tax rate must be between 0 and 100.';
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $id);
        if (!$inv || $inv['status'] !== 'open') { $db->rollBack(); return 'Only unpaid invoices can be edited.'; }
        $subC = toCents($inv['subtotal']);
        $taxC = (int)round($subC * $taxRate / 100);
        $db->prepare("UPDATE invoices SET issue_date=?, due_date=?, tax_rate=?, tax_amount=?, total=?, notes=? WHERE id=?")
           ->execute([$issueDate, ($dueDate === null || $dueDate === '') ? null : $dueDate,
                      number_format($taxRate, 2, '.', ''), centsToDecimal($taxC), centsToDecimal($subC + $taxC),
                      trim($notes) ?: null, $id]);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('updateInvoiceDetails failed: ' . $e->getMessage());
        return 'Could not update the invoice.';
    }
}

// Mark the invoice paid and every job on it paid.
function markInvoicePaid(PDO $db, int $id, string $paidDate, string $method, string $reference): ?string {
    if (!validDate($paidDate)) return 'Enter a valid payment date.';
    if (!in_array($method, INVOICE_PAYMENT_METHODS, true)) return 'Choose a payment method.';
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $id);
        if (!$inv || $inv['status'] !== 'open') { $db->rollBack(); return 'Only unpaid invoices can be marked paid.'; }
        $db->prepare("UPDATE invoices SET status='paid', paid_date=?, payment_method=?, payment_reference=? WHERE id=?")
           ->execute([$paidDate, $method, trim($reference) ?: null, $id]);
        setInvoiceJobStatus($db, $id, 'paid');
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('markInvoicePaid failed: ' . $e->getMessage());
        return 'Could not mark the invoice paid. Nothing was changed.';
    }
}

// Undo a payment entered by mistake: invoice back to unpaid, jobs back to invoiced.
function reopenInvoice(PDO $db, int $id): ?string {
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $id);
        if (!$inv || $inv['status'] !== 'paid') { $db->rollBack(); return 'Only paid invoices can be marked unpaid.'; }
        $db->prepare("UPDATE invoices SET status='open', paid_date=NULL, payment_method=NULL, payment_reference=NULL WHERE id=?")->execute([$id]);
        setInvoiceJobStatus($db, $id, 'invoiced');
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('reopenInvoice failed: ' . $e->getMessage());
        return 'Could not reopen the invoice. Nothing was changed.';
    }
}

// Cancel an unpaid invoice. Its jobs go back to "complete" and can be billed again.
function voidInvoice(PDO $db, int $id): ?string {
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $id);
        if (!$inv || $inv['status'] !== 'open') { $db->rollBack(); return 'Only unpaid invoices can be voided. Mark a paid invoice unpaid first.'; }
        setInvoiceJobStatus($db, $id, 'complete');
        $db->prepare("UPDATE invoice_items SET job_id = NULL WHERE invoice_id = ?")->execute([$id]);
        $db->prepare("UPDATE invoices SET status='void' WHERE id=?")->execute([$id]);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('voidInvoice failed: ' . $e->getMessage());
        return 'Could not void the invoice. Nothing was changed.';
    }
}

// Remove a voided invoice for good.
function deleteInvoice(PDO $db, int $id): ?string {
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $id);
        if (!$inv || $inv['status'] !== 'void') { $db->rollBack(); return 'Only voided invoices can be deleted.'; }
        $db->prepare("DELETE FROM invoices WHERE id = ?")->execute([$id]);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('deleteInvoice failed: ' . $e->getMessage());
        return 'Could not delete the invoice.';
    }
}

// ---- Drafts ----

// Add more completed jobs to a draft. $amounts: [jobId => cents].
function addJobsToDraft(PDO $db, int $invoiceId, array $amounts): ?string {
    if (!$amounts) return 'Select at least one job to add.';
    foreach ($amounts as $c) if ($c < 0) return 'Amounts cannot be negative.';
    $jobIds = array_map('intval', array_keys($amounts));
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $invoiceId);
        if (!$inv || $inv['status'] !== 'draft') { $db->rollBack(); return 'Jobs can only be added to a draft invoice.'; }
        $jobs = lockEligibleJobs($db, (int)$inv['customer_id'], $jobIds);
        if (count($jobs) !== count($jobIds)) { $db->rollBack(); return INVOICE_JOB_ERROR; }
        insertInvoiceItems($db, $invoiceId, $jobs, $amounts);
        recalcInvoice($db, $invoiceId);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('addJobsToDraft failed: ' . $e->getMessage());
        return 'Could not add the jobs. Nothing was changed.';
    }
}

// Take one job off a draft. The job stays complete and goes back to the ready-to-bill list.
function removeDraftItem(PDO $db, int $invoiceId, int $itemId): ?string {
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $invoiceId);
        if (!$inv || $inv['status'] !== 'draft') { $db->rollBack(); return 'Jobs can only be removed from a draft invoice.'; }
        $db->prepare("DELETE FROM invoice_items WHERE id = ? AND invoice_id = ?")->execute([$itemId, $invoiceId]);
        recalcInvoice($db, $invoiceId);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('removeDraftItem failed: ' . $e->getMessage());
        return 'Could not remove the job.';
    }
}

// Save line amounts ([itemId => cents]), tax rate and notes on a draft.
function saveDraftDetails(PDO $db, int $invoiceId, array $itemAmounts, float $taxRate, string $notes): ?string {
    if ($taxRate < 0 || $taxRate > 100) return 'Tax rate must be between 0 and 100.';
    foreach ($itemAmounts as $c) if ($c < 0) return 'Amounts cannot be negative.';
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $invoiceId);
        if (!$inv || $inv['status'] !== 'draft') { $db->rollBack(); return 'Only a draft invoice can be edited here.'; }
        $upd = $db->prepare("UPDATE invoice_items SET amount = ? WHERE id = ? AND invoice_id = ?");
        foreach ($itemAmounts as $itemId => $cents) $upd->execute([centsToDecimal((int)$cents), (int)$itemId, $invoiceId]);
        $db->prepare("UPDATE invoices SET tax_rate = ?, notes = ? WHERE id = ?")
           ->execute([number_format($taxRate, 2, '.', ''), trim($notes) ?: null, $invoiceId]);
        recalcInvoice($db, $invoiceId);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('saveDraftDetails failed: ' . $e->getMessage());
        return 'Could not save the draft.';
    }
}

// Turn a draft into a real, unpaid invoice. Its jobs become "invoiced".
function issueInvoice(PDO $db, int $invoiceId, string $issueDate, ?string $dueDate): ?string {
    if (!validDate($issueDate)) return 'Enter a valid invoice date.';
    if ($dueDate !== null && $dueDate !== '' && !validDate($dueDate)) return 'Enter a valid due date.';
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $invoiceId);
        if (!$inv || $inv['status'] !== 'draft') { $db->rollBack(); return 'Only a draft invoice can be issued.'; }
        $count = $db->prepare("SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ?");
        $count->execute([$invoiceId]);
        if (!$count->fetchColumn()) { $db->rollBack(); return 'Add at least one job before issuing the invoice.'; }
        $db->prepare("UPDATE invoices SET status='open', issue_date=?, due_date=? WHERE id=?")
           ->execute([$issueDate, ($dueDate === null || $dueDate === '') ? null : $dueDate, $invoiceId]);
        setInvoiceJobStatus($db, $invoiceId, 'invoiced');
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('issueInvoice failed: ' . $e->getMessage());
        return 'Could not issue the invoice. Nothing was changed.';
    }
}

// Throw a draft away. Its jobs stay complete and return to the ready-to-bill list.
function discardDraft(PDO $db, int $invoiceId): ?string {
    try {
        $db->beginTransaction();
        $inv = lockInvoice($db, $invoiceId);
        if (!$inv || $inv['status'] !== 'draft') { $db->rollBack(); return 'Only a draft invoice can be discarded.'; }
        $db->prepare("DELETE FROM invoices WHERE id = ?")->execute([$invoiceId]);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('discardDraft failed: ' . $e->getMessage());
        return 'Could not discard the draft.';
    }
}

// A customer's drafts, newest first.
function customerDrafts(PDO $db, int $customerId): array {
    $stmt = $db->prepare("SELECT i.*, (SELECT COUNT(*) FROM invoice_items ii WHERE ii.invoice_id = i.id) AS item_count
                          FROM invoices i WHERE i.customer_id = ? AND i.status = 'draft' ORDER BY i.id DESC");
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

// Everything waiting to be billed, one row per customer: completed jobs that are not on any
// invoice yet, plus drafts that have not been issued.
function readyToBillSummary(PDO $db): array {
    return $db->query("
        SELECT c.id, c.first_name, c.last_name,
          (SELECT COUNT(*) FROM jobs j WHERE j.customer_id = c.id AND j.status = 'complete'
              AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)) AS job_count,
          (SELECT COALESCE(SUM(j.price),0) FROM jobs j WHERE j.customer_id = c.id AND j.status = 'complete'
              AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)) AS job_total,
          (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id AND i.status = 'draft') AS draft_count,
          (SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE i.customer_id = c.id AND i.status = 'draft') AS draft_total
        FROM customers c
        HAVING job_count > 0 OR draft_count > 0
        ORDER BY c.first_name, c.last_name
    ")->fetchAll();
}

// Does this customer have any invoices (including voided ones)? Used to block deleting the customer.
function customerHasInvoices(PDO $db, int $customerId): bool {
    $stmt = $db->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = ?");
    $stmt->execute([$customerId]);
    return (bool)$stmt->fetchColumn();
}
