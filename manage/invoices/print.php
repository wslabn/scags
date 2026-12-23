<?php
// Printable invoice. Open it, then use the browser's Print, or "Save as PDF" in the print dialog.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
requireAdmin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT i.*, c.first_name, c.last_name, c.phone, c.email, c.address, c.city, c.state, c.zip
                      FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ?");
$stmt->execute([$id]);
$inv = $stmt->fetch();
if (!$inv) {
    header('Location: ' . APP_URL . '/invoices/index.php');
    exit;
}
$istmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY job_date, id");
$istmt->execute([$id]);
$items = $istmt->fetchAll();
$showLocation = false;
foreach ($items as $it) if ($it['location_name']) $showLocation = true;

$co   = invoiceCompany();
$addr = trim($inv['address'] . ($inv['city'] ? ', ' . $inv['city'] : '') . ($inv['state'] ? ', ' . $inv['state'] : '') . ($inv['zip'] ? ' ' . $inv['zip'] : ''), ', ');
$cols = $showLocation ? 4 : 3;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($inv['invoice_number']) ?> – <?= e($co['name']) ?></title>
<style>
  *{box-sizing:border-box}
  body{font-family:Arial,Helvetica,sans-serif;color:#1b2a3d;margin:0;background:#eef2f7;font-size:14px}
  .bar{max-width:820px;margin:16px auto 0;display:flex;justify-content:space-between;gap:8px;padding:0 8px}
  .bar a,.bar button{font:inherit;padding:8px 14px;border-radius:6px;border:1px solid #0b66d6;background:#0b66d6;color:#fff;cursor:pointer;text-decoration:none}
  .bar a{background:#fff;color:#0b66d6}
  .sheet{max-width:820px;margin:12px auto 32px;background:#fff;padding:40px 44px;box-shadow:0 2px 14px #0002;position:relative}
  .top{display:flex;justify-content:space-between;gap:24px;border-bottom:3px solid #0b66d6;padding-bottom:18px;margin-bottom:22px}
  .co-name{font-size:22px;font-weight:700;color:#031329}
  .muted{color:#5c6b7f}
  h1{margin:0;font-size:28px;letter-spacing:1px;color:#0b66d6;text-align:right}
  .meta{text-align:right;line-height:1.6;margin-top:6px}
  .cols{display:flex;justify-content:space-between;gap:24px;margin-bottom:24px}
  .label{font-size:11px;text-transform:uppercase;letter-spacing:.8px;color:#5c6b7f;margin-bottom:4px}
  table{width:100%;border-collapse:collapse}
  th{background:#f2f6fb;text-align:left;padding:9px 10px;font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:#41536b}
  td{padding:10px;border-bottom:1px solid #e3e9f1;vertical-align:top}
  .r{text-align:right}
  .totals td{border:0;padding:5px 10px}
  .grand td{border-top:2px solid #031329;font-size:17px;font-weight:700;padding-top:10px}
  .notes{margin-top:26px;padding-top:14px;border-top:1px solid #e3e9f1}
  .stamp{position:absolute;right:44px;top:120px;transform:rotate(-12deg);border:4px solid;padding:4px 18px;font-size:30px;font-weight:700;letter-spacing:3px;opacity:.75}
  .stamp.paid{color:#1a8f4a;border-color:#1a8f4a}.stamp.void{color:#8a94a3;border-color:#8a94a3}
  .thanks{margin-top:30px;text-align:center;color:#5c6b7f}
  @media print{body{background:#fff}.bar{display:none}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}}
</style>
</head>
<body>
<div class="bar">
    <a href="<?= APP_URL ?>/invoices/view.php?id=<?= $id ?>">← Back to invoice</a>
    <button onclick="window.print()">Print / Save as PDF</button>
</div>
<div class="sheet">
    <?php if ($inv['status'] === 'draft'): ?><div class="stamp void">DRAFT</div><?php endif; ?>
    <?php if ($inv['status'] === 'paid'): ?><div class="stamp paid">PAID</div><?php endif; ?>
    <?php if ($inv['status'] === 'void'): ?><div class="stamp void">VOID</div><?php endif; ?>

    <div class="top">
        <div>
            <div class="co-name"><?= e($co['name']) ?></div>
            <div class="muted"><?= e($co['location']) ?></div>
            <div class="muted"><?= e($co['phone']) ?><?= $co['email'] ? ' · ' . e($co['email']) : '' ?></div>
        </div>
        <div>
            <h1>INVOICE</h1>
            <div class="meta">
                <strong><?= e($inv['invoice_number']) ?></strong><br>
                <?php if ($inv['status'] === 'draft'): ?>Draft – not yet issued<br><?php else: ?>Date: <?= e(date('M j, Y', strtotime($inv['issue_date']))) ?><br><?php endif; ?>
                <?php if ($inv['due_date']): ?>Due: <?= e(date('M j, Y', strtotime($inv['due_date']))) ?><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="cols">
        <div>
            <div class="label">Bill to</div>
            <strong><?= e(customerDisplayName($inv)) ?></strong><br>
            <?php if ($addr): ?><?= e($addr) ?><br><?php endif; ?>
            <?php if ($inv['phone']): ?><?= e($inv['phone']) ?><br><?php endif; ?>
            <?php if ($inv['email']): ?><?= e($inv['email']) ?><?php endif; ?>
        </div>
        <?php if ($inv['status'] === 'paid'): ?>
        <div class="r">
            <div class="label">Payment received</div>
            <?= e(date('M j, Y', strtotime($inv['paid_date']))) ?><br>
            <?= e($inv['payment_method']) ?><?= $inv['payment_reference'] ? ' · ' . e($inv['payment_reference']) : '' ?>
        </div>
        <?php endif; ?>
    </div>

    <table>
        <thead><tr><th style="width:95px">Date</th><th>Description</th><?php if ($showLocation): ?><th>Location</th><?php endif; ?><th class="r" style="width:110px">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <tr>
                <td><?= $it['job_date'] ? e(date('M j, Y', strtotime($it['job_date']))) : '' ?></td>
                <td><?= e($it['description']) ?><?php if ($it['service_type'] && $it['service_type'] !== $it['description']): ?><div class="muted"><?= e($it['service_type']) ?></div><?php endif; ?></td>
                <?php if ($showLocation): ?><td><?= e($it['location_name'] ?? '') ?></td><?php endif; ?>
                <td class="r"><?= e(money($it['amount'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <table class="totals" style="margin-top:8px">
        <tr><td colspan="<?= $cols - 1 ?>" class="r muted">Subtotal</td><td class="r" style="width:110px"><?= e(money($inv['subtotal'])) ?></td></tr>
        <?php if ((float)$inv['tax_rate'] > 0): ?>
        <tr><td colspan="<?= $cols - 1 ?>" class="r muted">Tax (<?= e(rtrim(rtrim(number_format((float)$inv['tax_rate'], 2), '0'), '.')) ?>%)</td><td class="r"><?= e(money($inv['tax_amount'])) ?></td></tr>
        <?php endif; ?>
        <tr class="grand"><td colspan="<?= $cols - 1 ?>" class="r"><?= $inv['status'] === 'paid' ? 'Total paid' : 'Total due' ?></td><td class="r"><?= e(money($inv['total'])) ?></td></tr>
    </table>

    <?php if ($inv['notes']): ?>
        <div class="notes"><div class="label">Notes</div><?= nl2br(e($inv['notes'])) ?></div>
    <?php endif; ?>
    <div class="thanks">Thank you for your business.</div>
</div>
</body>
</html>
