<?php
/* The invoice for one order (one parcel). A number is given the first time it is opened. See app/invoice.php. */
require __DIR__ . '/../../app/admin.php'; require __DIR__ . '/../../app/invoice.php';
$u = admin('orders'); $sid = seller_of($u);
$asked = q1('SELECT * FROM orders WHERE ref = ?', [get('ref')]);
if (!$asked || ($sid && (int) $asked['seller_id'] !== $sid)) { flash('That order was not found.', 'bad'); redirect('/admin/orders.php'); }
if (!$asked['test'] && !in_array($asked['status'], INVOICED, true)) { flash('An invoice is made once the order is confirmed.', 'bad'); redirect('/admin/order.php?ref=' . $asked['ref']); }
$o = invoiced_order($asked); $new = !$o['test'] && !qv('SELECT 1 FROM invoices WHERE order_id = ?', [$o['id']]);
$inv = invoice($o); $from = $inv['from'];
if ($new) log_act($u, "Made invoice {$inv['number']} for {$o['ref']}", '/admin/invoice.php?ref=' . $o['ref']);
$gaps = array_filter(['GSTIN' => $from['gstin'], 'state' => $from['state'], 'address' => $from['address']], fn($v) => $v === '');
head('Invoice ' . $inv['number'], 'orders', $u); ?>
<div class="top noprint"><h1>Invoice</h1><div class="row"><a class="btn" href="/admin/order.php?ref=<?= h($asked['ref']) ?>">Back to the order</a><button class="btn red" onclick="print()">Print or save as PDF</button></div></div>
<?php if ($asked['id'] !== $o['id']): ?><p class="flash noprint"><?= h($asked['ref']) ?> is the part that came back from <?= h($o['ref']) ?>. This invoice covers both. Ask your accountant about a credit note for the part.</p><?php endif ?>
<?php if ($gaps): ?><p class="flash warn noprint">Missing on this invoice: <?= h(implode(', ', array_keys($gaps))) ?>. <?= $o['seller_id'] ? 'Fill them in on the seller\'s page' : 'Fill them in under Settings, Business' ?> for the next ones; an invoice that was already made stays as it is.<?= !$from['gstin'] ? ' Without a GSTIN it is a bill of supply, with no tax shown.' : '' ?></p><?php endif ?>
<?php if ($o['test']): ?><p class="flash warn noprint">Test order: this is a sample and has no invoice number.</p><?php endif ?>
<?php if ($o['status'] === 'returned'): ?><p class="flash warn noprint">This order came back. Ask your accountant whether to issue a credit note against this invoice.</p><?php endif;
invoice_paper($o, $inv); foot();
