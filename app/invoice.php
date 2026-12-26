<?php
/* The invoice for one parcel, for the admin page and the customer's own copy. Issued by whoever sells it: the shop, or the seller.
   Numbers run per financial year and never repeat: PHK/26-27/0001. What it says is saved with the number, so later changes
   to settings, sellers or the order never change an invoice that was already made.
   Prices include GST, so each line's tax is taken out of its price. Same state: CGST + SGST. Different states: IGST. */
require_once __DIR__ . '/bootstrap.php';
const INVOICED = ['confirmed', 'shipped', 'delivered', 'return_asked', 'returned'];

// Everything on it except the customer's address, which the shop may still correct before it ships.
function invoice_data(array $o): array
{
    $s = $o['seller_id'] ? q1('SELECT * FROM sellers WHERE id = ?', [$o['seller_id']]) : null;
    $items = q('SELECT name, what, colour, size, hsn, qty, unit_price, gst FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
    foreach ($items as &$i) if ($i['gst'] === '') $i['gst'] = setting('gst_rate');
    return ['from' => $s ? ['name' => $s['name'], 'address' => $s['address'], 'gstin' => $s['gstin'], 'state' => $s['state'], 'phone' => $s['phone']]
        : ['name' => setting('business_name') ?: 'Pagal Hai Kya', 'address' => setting('business_address'), 'gstin' => setting('gstin'), 'state' => setting('business_state'), 'phone' => setting('support_phone')],
        'items' => $items, 'discount' => (int) $o['discount'], 'delivery' => (int) $o['delivery'], 'gift' => (int) $o['gift_fee'], 'total' => (int) $o['total']];
}
// The saved invoice, made now if there is none. Test orders get no number.
function invoice(array $o): array
{
    if ($o['test']) return ['number' => 'SAMPLE', 'at' => gmdate('Y-m-d H:i:s')] + invoice_data($o);
    $row = q1('SELECT * FROM invoices WHERE order_id = ?', [$o['id']]);
    if (!$row || $row['data'] === '') $row = transact(function () use ($o) {
        if (!q1('SELECT 1 FROM invoices WHERE order_id = ?', [$o['id']])) {
            $y = (int) date('y'); $fy = date('n') >= 4 ? sprintf('%02d-%02d', $y, $y + 1) : sprintf('%02d-%02d', $y - 1, $y);
            $head = setting('invoice_prefix') . ($o['seller_id'] ? '-S' . $o['seller_id'] : '') . "/$fy/";
            $n = (int) qv('SELECT COUNT(*) FROM invoices WHERE number LIKE ?', [$head . '%']) + 1;
            q('INSERT INTO invoices (order_id, number) VALUES (?, ?)', [$o['id'], $head . str_pad((string) $n, 4, '0', STR_PAD_LEFT)]);
        }
        q("UPDATE invoices SET data = ? WHERE order_id = ? AND data = ''", [json_encode(invoice_data($o), JSON_UNESCAPED_UNICODE), $o['id']]);
        return q1('SELECT * FROM invoices WHERE order_id = ?', [$o['id']]);
    });
    return ['number' => $row['number'], 'at' => $row['at']] + json_decode($row['data'], true);
}
// A part taken out for a return is on the invoice of the order it came from.
// (a replacement sent in an exchange is on the bill of what it replaced)
function invoiced_order(array $o): array
{
    for ($i = 0; $i < 20 && ($up = $o['split_from'] ?: $o['exchange_of']) !== ''; $i++) { $from = q1('SELECT * FROM orders WHERE ref = ?', [$up]); if (!$from) break; $o = $from; }
    return $o;
}

function money(float $n): string
{
    [$w, $p] = explode('.', number_format(abs($n), 2, '.', '')); $last = substr($w, -3); $rest = substr($w, 0, -3);
    return ($n < 0 ? '-' : '') . '₹' . ($rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' : '') . $last . '.' . $p;
}
function invoice_paper(array $o, array $inv): void
{
    $from = $inv['from']; $rate = fn(string $g) => $g === '' ? null : (float) $g;
    $taxed = $from['gstin'] !== '' && array_filter($inv['items'], fn($i) => $rate($i['gst']) !== null);
    $same = $from['state'] !== '' && $from['state'] === $o['state'];
    // spread the coupon over the lines by their price, so each line's taxable value is right
    $gross = array_map(fn($i) => $i['unit_price'] * $i['qty'], $inv['items']); $left = $inv['discount']; $all = max(1, array_sum($gross)); $lines = [];
    foreach ($inv['items'] as $n => $i) {
        $off = $n === count($inv['items']) - 1 ? $left : (int) floor($inv['discount'] * $gross[$n] / $all); $left -= $off;
        $lines[] = ['what' => "{$i['name']}, {$i['what']} ({$i['colour']}" . ($i['size'] !== '' ? ", size {$i['size']}" : '') . ')', 'hsn' => $i['hsn'] ?: '4202', 'qty' => (int) $i['qty'], 'unit' => (int) $i['unit_price'], 'off' => $off, 'amount' => $gross[$n] - $off, 'rate' => $rate($i['gst'])];
    }
    // delivery and gift packing go with the goods, at the highest rate among them
    $top = max(array_map(fn($l) => $l['rate'] ?? 0, $lines) ?: [0]);
    foreach (['Gift packing' => $inv['gift'] ?? 0, 'Delivery charges' => $inv['delivery']] as $what => $amt) if ($amt) $lines[] = ['what' => $what, 'hsn' => '', 'qty' => 1, 'unit' => $amt, 'off' => 0, 'amount' => $amt, 'rate' => $top];
    $t = ['taxable' => 0.0, 'tax' => 0.0, 'cgst' => 0.0];
    foreach ($lines as &$l) { $r = $taxed ? ($l['rate'] ?? 0) : 0; $l['taxable'] = round($l['amount'] * 100 / (100 + $r), 2); $l['tax'] = round($l['amount'] - $l['taxable'], 2); $l['cgst'] = round($l['tax'] / 2, 2); foreach ($t as $k => $_) $t[$k] += $l[$k]; }
    unset($l); ?>
<article class="card invoice">
  <div class="inv-top"><div><h2><?= h($from['name']) ?></h2><p><?= nl2br(h($from['address'])) ?><?= $from['state'] !== '' ? '<br>' . h($from['state']) : '' ?><?= $from['gstin'] !== '' ? '<br>GSTIN <b>' . h($from['gstin']) . '</b>' : '' ?><?= $from['phone'] !== '' ? '<br>+91 ' . h($from['phone']) : '' ?></p></div>
    <div class="n"><h2><?= $taxed ? 'Tax invoice' : 'Bill of supply' ?></h2><p>No. <b><?= h($inv['number']) ?></b><br>Date <?= h(when($inv['at'], 'j M Y')) ?><br>Order <?= h($o['ref']) ?>, <?= when($o['created_at'], 'j M Y') ?></p></div></div>
  <div class="inv-to"><p><?php if ($o['gift']): ?><small>Bill to</small><br><b><?= h($o['name']) ?></b><br>+91 <?= h($o['phone']) ?><br><small>Ship to</small><br><b><?= h($o['gift_name']) ?></b><?php else: ?><small>Bill and ship to</small><br><b><?= h($o['name']) ?></b><?php endif ?><br><?= h($o['line']) ?><?= $o['landmark'] !== '' ? ', near ' . h($o['landmark']) : '' ?><br><?= h($o['city']) ?>, <?= h($o['state']) ?> <?= h($o['pincode']) ?><br>+91 <?= h($o['gift'] ? $o['gift_phone'] : $o['phone']) ?></p>
    <p class="n"><small>Place of supply</small><br><b><?= h($o['state']) ?></b><br><small>Payment</small><br><?= h(PAYMENTS[$o['payment']] ?? $o['payment']) ?></p></div>
  <div class="scroll"><table class="inv"><thead><tr><th>Item</th><th>HSN</th><th class="n">Qty</th><th class="n">Price</th><?= $inv['discount'] ? '<th class="n">Discount</th>' : '' ?><?php if ($taxed): ?><th class="n">Taxable value</th><th class="n">GST</th><?= $same ? '<th class="n">CGST</th><th class="n">SGST</th>' : '<th class="n">IGST</th>' ?><?php endif ?><th class="n">Amount</th></tr></thead><tbody>
  <?php foreach ($lines as $l): ?><tr><td><?= h($l['what']) ?></td><td><?= h($l['hsn']) ?></td><td class="n"><?= $l['qty'] ?></td><td class="n"><?= money($l['unit']) ?></td><?= $inv['discount'] ? '<td class="n">' . ($l['off'] ? '-' . money($l['off']) : '') . '</td>' : '' ?>
    <?php if ($taxed): ?><td class="n"><?= money($l['taxable']) ?></td><td class="n"><?= $l['rate'] === null ? '-' : rtrim(rtrim(number_format($l['rate'], 2), '0'), '.') . '%' ?></td><?= $same ? '<td class="n">' . money($l['cgst']) . '</td><td class="n">' . money($l['tax'] - $l['cgst']) . '</td>' : '<td class="n">' . money($l['tax']) . '</td>' ?><?php endif ?>
    <td class="n"><?= money($l['amount']) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <table class="sums inv-sum"><tbody>
    <?php if ($taxed): ?><tr><td>Taxable value</td><td class="n"><?= money($t['taxable']) ?></td></tr><?= $same ? '<tr><td>CGST</td><td class="n">' . money($t['cgst']) . '</td></tr><tr><td>SGST</td><td class="n">' . money($t['tax'] - $t['cgst']) . '</td></tr>' : '<tr><td>IGST</td><td class="n">' . money($t['tax']) . '</td></tr>' ?><?php endif ?>
    <tr class="sum"><td>Total</td><td class="n"><?= money((float) $inv['total']) ?></td></tr></tbody></table>
  <p><small><?= $taxed ? 'Prices include GST. ' : '' ?>This is a computer-generated invoice.</small></p>
  <p class="sign">For <?= h($from['name']) ?><br><br><small>Authorised signatory</small></p>
</article>
<?php }
