<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
require_once __DIR__ . '/../lib/invoice_email.php';
requireAdmin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);

function loadInvoice(PDO $db, int $id): ?array {
    $stmt = $db->prepare("SELECT i.*, c.first_name, c.last_name, c.type AS ctype, c.phone, c.email, c.address, c.city, c.state, c.zip
                          FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

$inv = loadInvoice($db, $id);
if (!$inv) {
    header('Location: ' . APP_URL . '/invoices/index.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $err    = null;
    $done   = '';
    switch ($action) {
        case 'mark_paid':
            $err  = markInvoicePaid($db, $id, trim($_POST['paid_date'] ?? ''), trim($_POST['payment_method'] ?? ''), trim($_POST['payment_reference'] ?? ''));
            $done = 'Invoice marked paid. All jobs on it are now paid.';
            break;
        case 'reopen':
            $err  = reopenInvoice($db, $id);
            $done = 'Invoice marked unpaid. Its jobs are back to invoiced.';
            break;
        case 'void':
            $err  = voidInvoice($db, $id);
            $done = 'Invoice voided. Its jobs are back to complete and can be invoiced again.';
            break;
        case 'delete':
            $err = deleteInvoice($db, $id);
            if ($err === null) {
                flash('success', 'Invoice deleted.');
                header('Location: ' . APP_URL . '/invoices/index.php');
                exit;
            }
            break;
        case 'send_email':
            $sendTo = trim($_POST['to_email'] ?? '');
            $err    = sendInvoiceEmail($db, $id, $sendTo, (string)($_POST['message'] ?? ''), isset($_POST['copy_office']), (int)currentUser()['id']);
            if ($err === null) {
                flash('success', 'Invoice emailed to ' . $sendTo . '.');
                header('Location: ' . APP_URL . '/invoices/view.php?id=' . $id);
                exit;
            }
            $err = 'The email was not sent: ' . $err;
            break;
        case 'save_draft':
        case 'add_jobs':
            // Line amounts typed in the form: amount[itemId] on a draft, amount[jobId] when adding jobs
            $cents = [];
            $source = $action === 'add_jobs' ? ($_POST['job'] ?? []) : ($_POST['amount'] ?? []);
            foreach ($source as $key => $on) {
                $raw = trim($_POST['amount'][$key] ?? '');
                if ($raw === '' || !is_numeric($raw) || (float)$raw < 0) { $err = 'Enter a valid amount for every line.'; break; }
                $cents[(int)$key] = toCents($raw);
            }
            if ($err !== null) break;
            if ($action === 'add_jobs') {
                $err  = addJobsToDraft($db, $id, $cents);
                $done = 'Jobs added to the draft.';
                break;
            }
            $taxIn = trim($_POST['tax_rate'] ?? '0');
            if (!is_numeric($taxIn)) { $err = 'Enter a tax rate (0 for none).'; break; }
            $err  = saveDraftDetails($db, $id, $cents, (float)$taxIn, (string)($_POST['notes'] ?? ''));
            $done = 'Draft saved.';
            if ($err === null && isset($_POST['remove_item'])) {
                $err  = removeDraftItem($db, $id, (int)$_POST['remove_item']);
                $done = 'Job removed from the draft. It is back in Ready to bill.';
            }
            break;
        case 'issue':
            $err  = issueInvoice($db, $id, trim($_POST['issue_date'] ?? ''), trim($_POST['due_date'] ?? ''));
            $done = 'Invoice issued. Its jobs are now marked invoiced.';
            break;
        case 'issue_email':
            $err = issueInvoice($db, $id, trim($_POST['issue_date'] ?? ''), trim($_POST['due_date'] ?? ''));
            if ($err === null) {
                $sendTo  = trim($_POST['to_email'] ?? '');
                $mailErr = sendInvoiceEmail($db, $id, $sendTo, (string)($_POST['message'] ?? ''), isset($_POST['copy_office']), (int)currentUser()['id']);
                if ($mailErr === null) {
                    flash('success', 'Invoice issued and emailed to ' . $sendTo . '.');
                } else {
                    flash('success', 'Invoice issued. Its jobs are now marked invoiced.');
                    flash('warning', 'The email was not sent: ' . $mailErr . ' You can resend it from this page.');
                }
                header('Location: ' . APP_URL . '/invoices/view.php?id=' . $id);
                exit;
            }
            break;
        case 'discard':
            $err = discardDraft($db, $id);
            if ($err === null) {
                flash('success', 'Draft discarded. Its jobs are back in Ready to bill.');
                header('Location: ' . APP_URL . '/invoices/index.php');
                exit;
            }
            break;
        case 'update':
            $err  = updateInvoiceDetails($db, $id, trim($_POST['issue_date'] ?? ''), trim($_POST['due_date'] ?? ''),
                                         is_numeric($_POST['tax_rate'] ?? '') ? (float)$_POST['tax_rate'] : -1, (string)($_POST['notes'] ?? ''));
            $done = 'Invoice updated.';
            break;
        default:
            $err = 'Unknown action.';
    }
    if ($err === null && $done !== '') {
        flash('success', $done);
        header('Location: ' . APP_URL . '/invoices/view.php?id=' . $id);
        exit;
    }
    if ($err) $errors[] = $err;
    $inv = loadInvoice($db, $id);   // show current state after a failed action
}

$istmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY job_date, id");
$istmt->execute([$id]);
$items = $istmt->fetchAll();
$showLocation = false;
foreach ($items as $it) if ($it['location_name']) $showLocation = true;

[$label, $color] = invoiceStatusBadge($inv);
$emailLog   = invoiceEmailLog($db, $id);
[$emailLabel, $emailColor] = invoiceEmailBadge($emailLog[0]['status'] ?? null);
$isDraft    = $inv['status'] === 'draft';
$canEmail   = in_array($inv['status'], ['open', 'paid'], true);
$eligible   = $isDraft ? invoiceableJobs($db, (int)$inv['customer_id']) : [];
$defaultDue = date('Y-m-d', strtotime('+' . INVOICE_DEFAULT_TERMS_DAYS . ' days'));
$pageTitle  = $inv['invoice_number'];
$successMsg = flash('success');
$warningMsg = flash('warning');
$isOpen     = $inv['status'] === 'open';
$addr       = trim($inv['address'] . ($inv['city'] ? ', ' . $inv['city'] : '') . ($inv['state'] ? ', ' . $inv['state'] : '') . ($inv['zip'] ? ' ' . $inv['zip'] : ''), ', ');

include __DIR__ . '/../layout.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h4 class="mb-0">
        <?= e($inv['invoice_number']) ?>
        <span class="badge bg-<?= $color ?> ms-1" style="font-size:0.6em;vertical-align:middle"><?= e($label) ?></span>
    </h4>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_URL ?>/invoices/print.php?id=<?= $id ?>" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Print / PDF</a>
        <?php if ($canEmail): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#emailModal"><i class="bi bi-envelope"></i> Email Invoice</button>
        <?php endif; ?>
        <?php if ($isDraft): ?>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#issueEmailModal" <?= $items ? '' : 'disabled' ?>><i class="bi bi-send"></i> Issue &amp; Email</button>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#issueModal" <?= $items ? '' : 'disabled' ?>><i class="bi bi-check2-circle"></i> Issue Only</button>
            <form method="post" class="d-inline" onsubmit="return confirm('Discard this draft? The jobs stay complete and go back to Ready to bill.')">
                <input type="hidden" name="action" value="discard">
                <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Discard Draft</button>
            </form>
        <?php endif; ?>
        <?php if ($isOpen): ?>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#paidModal"><i class="bi bi-cash-coin"></i> Mark Paid</button>
            <form method="post" class="d-inline" onsubmit="return confirm('Void this invoice? Its jobs go back to complete so they can be invoiced again.')">
                <input type="hidden" name="action" value="void">
                <button class="btn btn-outline-danger btn-sm"><i class="bi bi-slash-circle"></i> Void</button>
            </form>
        <?php elseif ($inv['status'] === 'paid'): ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Mark this invoice unpaid? Its jobs go back to invoiced.')">
                <input type="hidden" name="action" value="reopen">
                <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise"></i> Mark Unpaid</button>
            </form>
        <?php elseif ($inv['status'] === 'void'): ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Permanently delete this voided invoice?')">
                <input type="hidden" name="action" value="delete">
                <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Delete</button>
            </form>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/invoices/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
    </div>
</div>

<?php if ($successMsg): ?><div class="alert alert-success"><?= e($successMsg) ?></div><?php endif; ?>
<?php if ($warningMsg): ?><div class="alert alert-warning"><?= e($warningMsg) ?></div><?php endif; ?>
<?php if ($isDraft): ?>
    <div class="alert alert-info">
        <i class="bi bi-hourglass-split"></i> <strong>Draft.</strong> This invoice is being held and has not been billed. Its jobs are still
        <strong>complete</strong>, it is not counted as outstanding, and it has no due date until you issue it.
        Add more jobs and change amounts below, then <strong>Issue &amp; Email</strong> or <strong>Issue Only</strong> when you are ready to bill.
    </div>
<?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <?php if ($isDraft): ?>
        <form method="post" class="mb-4">
            <input type="hidden" name="action" value="save_draft">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Jobs in this draft</strong>
                    <span class="text-muted small">Amounts and tax can be changed until it is issued</span>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($items)): ?>
                        <p class="text-muted p-3 mb-0">No jobs in this draft yet. Add jobs below, or discard the draft.</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead class="table-light">
                                <tr><th>Date</th><th>Description</th><?php if ($showLocation): ?><th>Location</th><?php endif; ?><th style="width:140px" class="text-end">Amount</th><th style="width:44px"></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td class="text-nowrap"><?= $it['job_date'] ? e(date('M j, Y', strtotime($it['job_date']))) : '–' ?></td>
                                    <td><?= e($it['description']) ?><?php if ($it['service_type'] && $it['service_type'] !== $it['description']): ?><div class="text-muted small"><?= e($it['service_type']) ?></div><?php endif; ?></td>
                                    <?php if ($showLocation): ?><td><?= e($it['location_name'] ?? '–') ?></td><?php endif; ?>
                                    <td><input type="number" step="0.01" min="0" name="amount[<?= (int)$it['id'] ?>]" class="form-control form-control-sm text-end" value="<?= e($it['amount']) ?>"></td>
                                    <td><button type="submit" name="remove_item" value="<?= (int)$it['id'] ?>" class="btn btn-sm btn-outline-danger" title="Remove from this draft">&times;</button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end text-muted">Subtotal</td><td class="text-end"><?= e(money($inv['subtotal'])) ?></td><td></td></tr>
                                <tr><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end text-muted align-middle">Sales tax %</td>
                                    <td><input type="number" name="tax_rate" step="0.01" min="0" max="100" class="form-control form-control-sm text-end" value="<?= e($inv['tax_rate']) ?>"></td><td></td></tr>
                                <?php if ((float)$inv['tax_rate'] > 0): ?>
                                <tr><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end text-muted">Tax</td><td class="text-end"><?= e(money($inv['tax_amount'])) ?></td><td></td></tr>
                                <?php endif; ?>
                                <tr class="fw-bold fs-5"><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end">Total</td><td class="text-end"><?= e(money($inv['total'])) ?></td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <?php endif; ?>
                    <div class="p-3 border-top">
                        <?php if (empty($items)): ?><input type="hidden" name="tax_rate" value="<?= e($inv['tax_rate']) ?>"><?php endif; ?>
                        <label class="form-label">Notes <span class="text-muted small">(shown on the invoice)</span></label>
                        <textarea name="notes" class="form-control mb-2" rows="2"><?= e($inv['notes'] ?? '') ?></textarea>
                        <button class="btn btn-primary btn-sm">Save Draft</button>
                    </div>
                </div>
            </div>
        </form>

        <form method="post" class="mb-4">
            <input type="hidden" name="action" value="add_jobs">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white"><strong>Add more jobs</strong> <span class="text-muted small">completed jobs for this customer that are not on an invoice</span></div>
                <div class="card-body p-0">
                    <?php if (empty($eligible)): ?>
                        <p class="text-muted p-3 mb-0">No other completed jobs are waiting to be billed for this customer.</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light"><tr><th style="width:40px"></th><th>Date</th><th>Job</th><th>Location</th><th style="width:140px" class="text-end">Amount</th></tr></thead>
                            <tbody>
                            <?php foreach ($eligible as $j): $jid = (int)$j['id']; ?>
                                <tr>
                                    <td><input type="checkbox" class="form-check-input" name="job[<?= $jid ?>]" value="1"></td>
                                    <td class="text-nowrap"><?= $j['scheduled_date'] ? e(date('M j, Y', strtotime($j['scheduled_date']))) : '–' ?></td>
                                    <td class="fw-semibold"><?= e($j['job_name'] ?: $j['service_type']) ?></td>
                                    <td><?= e($j['location_name'] ?? '–') ?></td>
                                    <td><input type="number" step="0.01" min="0" name="amount[<?= $jid ?>]" class="form-control form-control-sm text-end" value="<?= e($j['price'] !== null ? number_format((float)$j['price'], 2, '.', '') : '0.00') ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 border-top"><button class="btn btn-outline-primary btn-sm"><i class="bi bi-plus-lg"></i> Add Selected Jobs</button></div>
                    <?php endif; ?>
                </div>
            </div>
        </form>
        <?php else: ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white"><strong>Jobs on this invoice</strong></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Date</th><th>Description</th><?php if ($showLocation): ?><th>Location</th><?php endif; ?><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td class="text-nowrap"><?= $it['job_date'] ? e(date('M j, Y', strtotime($it['job_date']))) : '–' ?></td>
                                <td>
                                    <?= e($it['description']) ?>
                                    <?php if ($it['service_type'] && $it['service_type'] !== $it['description']): ?>
                                        <div class="text-muted small"><?= e($it['service_type']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if ($showLocation): ?><td><?= e($it['location_name'] ?? '–') ?></td><?php endif; ?>
                                <td class="text-end"><?= e(money($it['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end text-muted">Subtotal</td><td class="text-end"><?= e(money($inv['subtotal'])) ?></td></tr>
                            <?php if ((float)$inv['tax_rate'] > 0): ?>
                            <tr><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end text-muted">Tax (<?= e(rtrim(rtrim(number_format((float)$inv['tax_rate'], 2), '0'), '.')) ?>%)</td><td class="text-end"><?= e(money($inv['tax_amount'])) ?></td></tr>
                            <?php endif; ?>
                            <tr class="fw-bold fs-5"><td colspan="<?= $showLocation ? 3 : 2 ?>" class="text-end">Total</td><td class="text-end"><?= e(money($inv['total'])) ?></td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <?php endif; ?>

        <?php if ($isOpen): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Edit details</strong></div>
            <div class="card-body">
                <form method="post" class="row g-3">
                    <input type="hidden" name="action" value="update">
                    <div class="col-md-4"><label class="form-label">Invoice date</label>
                        <input type="date" name="issue_date" class="form-control" value="<?= e($inv['issue_date']) ?>"></div>
                    <div class="col-md-4"><label class="form-label">Due date</label>
                        <input type="date" name="due_date" class="form-control" value="<?= e($inv['due_date'] ?? '') ?>"></div>
                    <div class="col-md-4"><label class="form-label">Sales tax %</label>
                        <input type="number" name="tax_rate" class="form-control" step="0.01" min="0" max="100" value="<?= e($inv['tax_rate']) ?>"></div>
                    <div class="col-12"><label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"><?= e($inv['notes'] ?? '') ?></textarea></div>
                    <div class="col-12"><button class="btn btn-primary btn-sm">Save Changes</button>
                        <span class="text-muted small ms-2">To change which jobs are billed, void this invoice and create a new one.</span></div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white"><strong>Bill to</strong></div>
            <div class="card-body">
                <div class="fw-semibold">
                    <a href="<?= APP_URL ?>/customers/view.php?id=<?= (int)$inv['customer_id'] ?>" class="text-decoration-none"><?= e(customerDisplayName($inv)) ?></a>
                </div>
                <?php if ($addr): ?><div class="text-muted small"><?= e($addr) ?></div><?php endif; ?>
                <?php if ($inv['phone']): ?><div class="small"><a href="tel:<?= e($inv['phone']) ?>"><?= e($inv['phone']) ?></a></div><?php endif; ?>
                <?php if ($inv['email']): ?><div class="small"><a href="mailto:<?= e($inv['email']) ?>"><?= e($inv['email']) ?></a></div><?php endif; ?>
            </div>
        </div>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Details</strong></div>
            <div class="card-body">
                <dl class="mb-0">
                    <?php if ($isDraft): ?>
                        <dt class="text-muted small">Created</dt><dd><?= e(date('M j, Y', strtotime($inv['created_at']))) ?></dd>
                        <dt class="text-muted small">Invoice and due dates</dt><dd class="text-muted">Set when you issue it</dd>
                    <?php else: ?>
                    <dt class="text-muted small">Invoice date</dt><dd><?= e(date('M j, Y', strtotime($inv['issue_date']))) ?></dd>
                    <dt class="text-muted small">Due date</dt><dd><?= $inv['due_date'] ? e(date('M j, Y', strtotime($inv['due_date']))) : '–' ?></dd>
                    <?php endif; ?>
                    <?php if ($inv['status'] === 'paid'): ?>
                        <dt class="text-muted small">Paid</dt>
                        <dd><?= e(date('M j, Y', strtotime($inv['paid_date']))) ?> · <?= e($inv['payment_method']) ?><?= $inv['payment_reference'] ? ' · ' . e($inv['payment_reference']) : '' ?></dd>
                    <?php endif; ?>
                    <?php if ($inv['notes'] && !$isOpen && !$isDraft): ?>
                        <dt class="text-muted small">Notes</dt><dd class="mb-0"><?= nl2br(e($inv['notes'])) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Email</strong>
                <span class="badge bg-<?= $emailColor ?>"><?= e($emailLabel) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($emailLog)): ?>
                    <p class="text-muted small p-3 mb-0">This invoice has not been emailed.</p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($emailLog as $row): ?>
                    <li class="list-group-item py-2">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div class="small">
                                <div class="fw-semibold"><?= $row['status'] === 'sent' ? 'Sent to' : 'Failed to send to' ?> <?= e($row['to_email']) ?></div>
                                <div class="text-muted"><?= e(date('M j, Y g:i A', strtotime($row['created_at']))) ?><?= $row['sent_by_name'] ? ' · ' . e($row['sent_by_name']) : '' ?></div>
                                <?php if ($row['error']): ?><div class="text-danger mt-1"><?= e($row['error']) ?></div><?php endif; ?>
                            </div>
                            <span class="badge bg-<?= $row['status'] === 'sent' ? 'success' : 'danger' ?>"><?= $row['status'] === 'sent' ? 'Sent' : 'Failed' ?></span>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canEmail): ?>
<div class="modal fade" id="emailModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="send_email">
            <div class="modal-header">
                <h5 class="modal-title">Email <?= e($inv['invoice_number']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">To</label>
                    <input type="email" name="to_email" class="form-control" required maxlength="150"
                           value="<?= e($_POST['to_email'] ?? $inv['email'] ?? '') ?>" placeholder="customer@example.com">
                    <?php if (empty($inv['email'])): ?>
                        <div class="form-text text-warning">No email address is saved for this customer. Enter one here; it is not saved to the customer.</div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label">Message <span class="text-muted small">(optional, shown above the invoice)</span></label>
                    <textarea name="message" class="form-control" rows="3" placeholder="Thanks for choosing us. Please let us know if you have any questions."><?= e($_POST['message'] ?? '') ?></textarea>
                </div>
                <?php $officeCopy = invoiceCompany()['email']; if ($officeCopy): ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="copy_office" id="copyOffice" value="1" checked>
                    <label class="form-check-label" for="copyOffice">Send a copy to <?= e($officeCopy) ?></label>
                </div>
                <?php endif; ?>
                <div class="form-text mt-2">The invoice is sent in the body of the email. It may take up to 10 seconds.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send"></i> Send Email</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($isDraft): ?>
<?php $issueDefault = $_POST['issue_date'] ?? date('Y-m-d'); $dueDefault = $_POST['due_date'] ?? $defaultDue; ?>
<div class="modal fade" id="issueModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="issue">
            <div class="modal-header"><h5 class="modal-title">Issue <?= e($inv['invoice_number']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="mb-3">This bills <strong><?= e(money($inv['total'])) ?></strong>. The <?= count($items) ?> job<?= count($items) === 1 ? '' : 's' ?> become <strong>invoiced</strong> and the invoice counts as outstanding. It is <strong>not</strong> emailed; you can email it later.</p>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Invoice date</label><input type="date" name="issue_date" class="form-control" value="<?= e($issueDefault) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Due date</label><input type="date" name="due_date" class="form-control" value="<?= e($dueDefault) ?>"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success btn-sm">Issue Invoice</button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="issueEmailModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="issue_email">
            <div class="modal-header"><h5 class="modal-title">Issue &amp; email <?= e($inv['invoice_number']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="mb-3">This bills <strong><?= e(money($inv['total'])) ?></strong>, marks the jobs <strong>invoiced</strong>, and emails the invoice to the customer.</p>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Invoice date</label><input type="date" name="issue_date" class="form-control" value="<?= e($issueDefault) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Due date</label><input type="date" name="due_date" class="form-control" value="<?= e($dueDefault) ?>"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email to</label>
                    <input type="email" name="to_email" class="form-control" required maxlength="150" value="<?= e($_POST['to_email'] ?? $inv['email'] ?? '') ?>" placeholder="customer@example.com">
                    <?php if (empty($inv['email'])): ?><div class="form-text text-warning">No email address is saved for this customer. Enter one here; it is not saved to the customer.</div><?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label">Message <span class="text-muted small">(optional)</span></label>
                    <textarea name="message" class="form-control" rows="3" placeholder="Thanks for choosing us. Please let us know if you have any questions."><?= e($_POST['message'] ?? '') ?></textarea>
                </div>
                <?php $officeCopy = invoiceCompany()['email']; if ($officeCopy): ?>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="copy_office" id="copyOffice2" value="1" checked><label class="form-check-label" for="copyOffice2">Send a copy to <?= e($officeCopy) ?></label></div>
                <?php endif; ?>
                <div class="form-text mt-2">If the email cannot be sent, the invoice is still issued and you can resend it from its page.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send"></i> Issue &amp; Send</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($isOpen): ?>
<div class="modal fade" id="paidModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="mark_paid">
            <div class="modal-header">
                <h5 class="modal-title">Mark <?= e($inv['invoice_number']) ?> paid</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Payment of <strong><?= e(money($inv['total'])) ?></strong>. This marks all <?= count($items) ?> job<?= count($items) === 1 ? '' : 's' ?> on the invoice as paid.</p>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Date received</label>
                        <input type="date" name="paid_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Method</label>
                        <select name="payment_method" class="form-select" required>
                            <?php foreach (INVOICE_PAYMENT_METHODS as $m): ?><option><?= e($m) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="col-12"><label class="form-label">Reference <span class="text-muted small">(optional, such as a check number)</span></label>
                        <input type="text" name="payment_reference" class="form-control" maxlength="100"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check-circle"></i> Mark Paid</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
