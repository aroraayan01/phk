<?php
/* The invoice for one order (one parcel). Issued by whoever sells it: the shop, or the seller.
   Numbers run per financial year and never repeat: PHK/26-27/0001. A number is given the first time the invoice is opened.
   Prices include GST, so each line's tax is taken out of its price. Same state: CGST + SGST. Different states: IGST. */
require __DIR__ . '/../../app/admin.php';
$u = admin('orders'); $sid = seller_of($u);
$o = q1('SELECT * FROM orders WHERE ref = ?', [get('ref')]);
if (!$o || ($sid && (int) $o['seller_id'] !== $sid)) { flash('That order was not found.', 'bad'); redirect('/admin/orders.php'); }
if (!$o['test'] && !in_array($o['status'], ['confirmed', 'shipped', 'delivered', 'return_asked', 'returned'], true)) { flash('An invoice is made once the order is confirmed.', 'bad'); redirect('/admin/order.php?ref=' . $o['ref']); }
$seller = $o['seller_id'] ? q1('SELECT * FROM sellers WHERE id = ?', [$o['seller_id']]) : null;
$from = $seller ? ['name' => $seller['name'], 'address' => $seller['address'], 'gstin' => $seller['gstin'], 'state' => $seller['state'], 'phone' => $seller['phone']]
    : ['name' => setting('business_name') ?: 'Pagal Hai Kya', 'address' => setting('business_address'), 'gstin' => setting('gstin'), 'state' => setting('business_state'), 'phone' => setting('support_phone')];

$inv = q1('SELECT * FROM invoices WHERE order_id = ?', [$o['id']]);
if (!$inv && !$o['test']) $inv = transact(function () use ($o, $seller, $u) {
    if ($x = q1('SELECT * FROM invoices WHERE order_id = ?', [$o['id']])) return $x;
    $y = (int) date('y'); $fy = date('n') >= 4 ? sprintf('%02d-%02d', $y, $y + 1) : sprintf('%02d-%02d', $y - 1, $y);
    $head = setting('invoice_prefix') . ($seller ? '-S' . $seller['id'] : '') . "/$fy/";
    $n = (int) qv('SELECT COUNT(*) FROM invoices WHERE number LIKE ?', [$head . '%']) + 1;
    q('INSERT INTO invoices (order_id, number) VALUES (?, ?)', [$o['id'], $head . str_pad((string) $n, 4, '0', STR_PAD_LEFT)]);
    log_act($u, "Made invoice $head" . str_pad((string) $n, 4, '0', STR_PAD_LEFT) . " for {$o['ref']}", '/admin/invoice.php?ref=' . $o['ref']);
    return q1('SELECT * FROM invoices WHERE order_id = ?', [$o['id']]);
});

$items = q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
$rate = fn(string $g) => $g === '' ? null : (float) $g;
$taxed = $from['gstin'] !== '' && array_filter($items, fn($i) => $rate($i['gst'] !== '' ? $i['gst'] : setting('gst_rate')) !== null);
$same = $from['state'] !== '' && $from['state'] === $o['state'];
// spread the coupon over the lines by their price, so each line's taxable value is right
$gross = array_map(fn($i) => $i['unit_price'] * $i['qty'], $items); $left = (int) $o['discount']; $all = max(1, array_sum($gross));
$lines = [];
foreach ($items as $n => $i) {
    $off = $n === count($items) - 1 ? $left : (int) floor($o['discount'] * $gross[$n] / $all); $left -= $off;
    $lines[] = ['what' => "{$i['name']}, {$i['what']} ({$i['colour']}" . ($i['size'] !== '' ? ", size {$i['size']}" : '') . ')', 'hsn' => $i['hsn'] ?: '4202', 'qty' => (int) $i['qty'], 'unit' => (int) $i['unit_price'], 'off' => $off, 'amount' => $gross[$n] - $off, 'rate' => $rate($i['gst'] !== '' ? $i['gst'] : setting('gst_rate'))];
}
// delivery goes with the goods, at the highest rate among them
if ($o['delivery']) $lines[] = ['what' => 'Delivery charges', 'hsn' => '', 'qty' => 1, 'unit' => (int) $o['delivery'], 'off' => 0, 'amount' => (int) $o['delivery'], 'rate' => max(array_map(fn($l) => $l['rate'] ?? 0, $lines) ?: [0])];
$t = ['taxable' => 0.0, 'tax' => 0.0, 'cgst' => 0.0];
foreach ($lines as &$l) { $r = $taxed ? ($l['rate'] ?? 0) : 0; $l['taxable'] = round($l['amount'] * 100 / (100 + $r), 2); $l['tax'] = round($l['amount'] - $l['taxable'], 2); $l['cgst'] = round($l['tax'] / 2, 2); $t['taxable'] += $l['taxable']; $t['tax'] += $l['tax']; $t['cgst'] += $l['cgst']; }
unset($l);
function money(float $n): string { $s = number_format(abs($n), 2, '.', ''); [$w, $p] = explode('.', $s); $last = substr($w, -3); $rest = substr($w, 0, -3);
    return ($n < 0 ? '-' : '') . '₹' . ($rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' : '') . $last . '.' . $p; }
$gaps = array_filter(['GSTIN' => $from['gstin'], 'state' => $from['state'], 'address' => $from['address']], fn($v) => $v === '');
head('Invoice ' . ($inv['number'] ?? $o['ref']), 'orders', $u); ?>
<div class="top noprint"><h1>Invoice</h1><div class="row"><a class="btn" href="/admin/order.php?ref=<?= h($o['ref']) ?>">Back to the order</a><button class="btn red" onclick="print()">Print or save as PDF</button></div></div>
<?php if ($gaps): ?><p class="flash warn noprint">Missing on this invoice: <?= h(implode(', ', array_keys($gaps))) ?>. <?= $seller ? 'Fill them in on the seller\'s page.' : 'Fill them in under Settings, Business.' ?><?= !$from['gstin'] ? ' Without a GSTIN it is a bill of supply, with no tax shown.' : '' ?></p><?php endif ?>
<?php if ($o['test']): ?><p class="flash warn noprint">Test order: this is a sample and has no invoice number.</p><?php endif ?>
<?php if ($o['status'] === 'returned'): ?><p class="flash warn noprint">This order came back. Ask your accountant whether to issue a credit note against this invoice.</p><?php endif ?>
<article class="card invoice">
  <div class="inv-top"><div><h2><?= h($from['name']) ?></h2><p><?= nl2br(h($from['address'])) ?><?= $from['state'] !== '' ? '<br>' . h($from['state']) : '' ?><?= $from['gstin'] !== '' ? '<br>GSTIN <b>' . h($from['gstin']) . '</b>' : '' ?><?= $from['phone'] !== '' ? '<br>+91 ' . h($from['phone']) : '' ?></p></div>
    <div class="n"><h2><?= $taxed ? 'Tax invoice' : 'Bill of supply' ?></h2><p>No. <b><?= h($inv['number'] ?? 'SAMPLE') ?></b><br>Date <?= h(when($inv['at'] ?? gmdate('Y-m-d H:i:s'), 'j M Y')) ?><br>Order <?= h($o['ref']) ?>, <?= when($o['created_at'], 'j M Y') ?></p></div></div>
  <div class="inv-to"><p><small>Bill and ship to</small><br><b><?= h($o['name']) ?></b><br><?= h($o['line']) ?><?= $o['landmark'] !== '' ? ', near ' . h($o['landmark']) : '' ?><br><?= h($o['city']) ?>, <?= h($o['state']) ?> <?= h($o['pincode']) ?><br>+91 <?= h($o['phone']) ?></p>
    <p class="n"><small>Place of supply</small><br><b><?= h($o['state']) ?></b><br><small>Payment</small><br><?= h(PAYMENTS[$o['payment']] ?? $o['payment']) ?></p></div>
  <div class="scroll"><table class="inv"><thead><tr><th>Item</th><th>HSN</th><th class="n">Qty</th><th class="n">Price</th><?= $o['discount'] ? '<th class="n">Discount</th>' : '' ?><?php if ($taxed): ?><th class="n">Taxable value</th><th class="n">GST</th><?= $same ? '<th class="n">CGST</th><th class="n">SGST</th>' : '<th class="n">IGST</th>' ?><?php endif ?><th class="n">Amount</th></tr></thead><tbody>
  <?php foreach ($lines as $l): ?><tr><td><?= h($l['what']) ?></td><td><?= h($l['hsn']) ?></td><td class="n"><?= $l['qty'] ?></td><td class="n"><?= money($l['unit']) ?></td><?= $o['discount'] ? '<td class="n">' . ($l['off'] ? '-' . money($l['off']) : '') . '</td>' : '' ?>
    <?php if ($taxed): ?><td class="n"><?= money($l['taxable']) ?></td><td class="n"><?= $l['rate'] === null ? '-' : rtrim(rtrim(number_format($l['rate'], 2), '0'), '.') . '%' ?></td><?= $same ? '<td class="n">' . money($l['cgst']) . '</td><td class="n">' . money($l['tax'] - $l['cgst']) . '</td>' : '<td class="n">' . money($l['tax']) . '</td>' ?><?php endif ?>
    <td class="n"><?= money($l['amount']) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <table class="sums inv-sum"><tbody>
    <?php if ($taxed): ?><tr><td>Taxable value</td><td class="n"><?= money($t['taxable']) ?></td></tr><?= $same ? '<tr><td>CGST</td><td class="n">' . money($t['cgst']) . '</td></tr><tr><td>SGST</td><td class="n">' . money($t['tax'] - $t['cgst']) . '</td></tr>' : '<tr><td>IGST</td><td class="n">' . money($t['tax']) . '</td></tr>' ?><?php endif ?>
    <tr class="sum"><td>Total</td><td class="n"><?= money((float) $o['total']) ?></td></tr></tbody></table>
  <p><small><?= $taxed ? 'Prices include GST. ' : '' ?>This is a computer-generated invoice.</small></p>
  <p class="sign">For <?= h($from['name']) ?><br><br><small>Authorised signatory</small></p>
</article>
<?php foot();
