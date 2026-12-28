<?php
/* POST: look up an order by {token}, or by {ref, phone}.
   {token, cancel: true} cancels it, until it ships. {token, return: {reason, note, upi, items: {item id: how many}}} asks to send it, or some of it, back after delivery.
   With return.swap: {colour, size} they want another one instead of the money. {token, keep: true} takes a return request back. {token, upi} saves where the refund should go. */
require __DIR__ . '/../../app/invoice.php';
$in = api_in();
$s = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
if (too_many('track', 12, 15)) json_out(['error' => 'Bahut baar try kar liya. 15 minute baad aa.'], 429);

if ($s('token') !== '') $o = q1('SELECT * FROM orders WHERE token = ?', [$s('token')]);
else {
    $ref = strtoupper($s('ref')); if (!str_starts_with($ref, 'PHK-')) $ref = 'PHK-' . $ref;
    $o = q1('SELECT * FROM orders WHERE ref = ? AND phone = ?', [$ref, substr((string) preg_replace('/\D/', '', $s('phone')), -10)]);
}
if (!$o) { note_attempt('track'); json_out(['error' => 'Order nahi mila. Number phir se dekh.'], 404); }

if (($in['cancel'] ?? false) === true) {
    if (!in_array($o['status'], ['new', 'confirmed'], true)) json_out(['error' => 'Ab cancel nahi hoga. Order nikal chuka hai.'], 409);
    if ($err = move_order((int) $o['id'], 'cancelled', 'Customer')) json_out(['error' => $err], 409);
    if ($o['payment'] === 'online' && $o['paid_on'] === '') pay_close($o);   // closes the payment page. If the money had just come, it is written down and refunded
    $o = q1('SELECT * FROM orders WHERE id = ?', [$o['id']]);
    send_mail(setting('notify_email'), "Order {$o['ref']} cancelled by the customer", "{$o['name']}, {$o['phone']}\n");
    if ($o['seller_id'] && ($e = qv('SELECT email FROM sellers WHERE id = ?', [$o['seller_id']]))) send_mail((string) $e, "Order {$o['ref']} was cancelled", "The customer cancelled it. Don't ship it.\n");
}
if (is_array($in['return'] ?? null)) {
    $r = $in['return']; $why = is_string($r['reason'] ?? null) ? $r['reason'] : '';
    if (!in_array($why, return_options($o), true)) json_out(['error' => 'Is order ka return ab nahi ho sakta. WhatsApp kar, dekhte hain.'], 409);
    $upi = clip(is_string($r['upi'] ?? null) ? $r['upi'] : '', 60);
    if ($upi !== '' && !upi_ok($upi)) json_out(['error' => 'UPI ID aisa hota hai: naam@bank', 'fields' => ['upi' => 'UPI ID aisa hota hai: naam@bank']], 422);
    // another colour or size instead of the money: one kind of thing at a time, and it has to be in stock
    $swap = is_array($r['swap'] ?? null) ? [is_string($r['swap']['colour'] ?? null) ? $r['swap']['colour'] : '', is_string($r['swap']['size'] ?? null) ? $r['swap']['size'] : ''] : null;
    if ($swap) {
        $lines = q('SELECT * FROM order_items WHERE order_id = ?', [$o['id']])->fetchAll();
        if (is_array($r['items'] ?? null)) { foreach ($lines as &$l) $l['qty'] = min((int) $l['qty'], max(0, (int) (is_scalar($r['items'][$l['id']] ?? 0) ? $r['items'][$l['id']] ?? 0 : 0))); unset($l); $lines = array_values(array_filter($lines, fn($l) => $l['qty'] > 0)); }
        if (count($lines) !== 1) json_out(['error' => 'Badalne ke liye ek baar mein ek cheez chun.'], 422);
        if (is_string($no = swap_for($lines[0], ...$swap))) json_out(['error' => $no], 409);
    }
    $note = clip(is_string($r['note'] ?? null) ? $r['note'] : '', 300);
    // only some pieces: they become an order of their own, and the rest stays delivered
    if (is_array($r['items'] ?? null)) {
        $part = split_order((int) $o['id'], array_map(fn($n) => is_scalar($n) ? (int) $n : 0, $r['items']), 'Customer');
        if (!$part) json_out(['error' => 'Kya wapas karna hai, woh chun.'], 422);
        $o = q1('SELECT * FROM orders WHERE id = ?', [$part]);
    }
    if ($err = move_order((int) $o['id'], 'return_asked', 'Customer', RETURN_WHY[$why] . ($note !== '' ? ": $note" : ''))) json_out(['error' => $err], 409);
    q('UPDATE orders SET return_reason = ?, refund_to = ?, want = ?, want_ckey = ?, want_size = ? WHERE id = ?', [$why, $upi, $swap ? 'exchange' : '', $swap[0] ?? '', $swap[1] ?? '', $o['id']]);
    $o = q1('SELECT * FROM orders WHERE id = ?', [$o['id']]);
    $msg = "{$o['name']}, {$o['phone']}\nReason: " . RETURN_WHY[$why] . ($note !== '' ? "\n$note" : '') . ($swap ? "\nWants an exchange, not the money back." : '') . "\n\nhttps://pagalhaikya.com/admin/order.php?ref={$o['ref']}\n";
    send_mail(setting('notify_email'), "Return asked for {$o['ref']}", $msg);
    if ($o['seller_id'] && ($e = qv('SELECT email FROM sellers WHERE id = ?', [$o['seller_id']]))) send_mail((string) $e, "Return asked for {$o['ref']}", $msg);
}
if (($in['keep'] ?? false) === true) {
    if ($o['status'] !== 'return_asked' || return_moving((int) $o['id'])) json_out(['error' => 'Return nikal chuka hai. Ab WhatsApp kar.'], 409);
    if ($err = move_order((int) $o['id'], 'delivered', 'Customer', 'The customer decided to keep it', true, 'kept')) json_out(['error' => $err], 409);
    q("UPDATE orders SET want = '', want_ckey = '', want_size = '', return_reason = '' WHERE id = ?", [$o['id']]); $o = q1('SELECT * FROM orders WHERE id = ?', [$o['id']]);
    send_mail(setting('notify_email'), "Return called off, {$o['ref']}", "{$o['name']} is keeping it.\n\nhttps://pagalhaikya.com/admin/order.php?ref={$o['ref']}\n");
    if ($o['seller_id'] && ($e = qv('SELECT email FROM sellers WHERE id = ?', [$o['seller_id']]))) send_mail((string) $e, "Return called off, {$o['ref']}", "The customer is keeping it.\n");
}
if (is_string($in['upi'] ?? null)) {
    if (!upi_open($o)) json_out(['error' => 'Is order ka refund ab nahi badlega.'], 409);
    if (!upi_ok($s('upi'))) json_out(['error' => 'UPI ID aisa hota hai: naam@bank'], 422);
    q('UPDATE orders SET refund_to = ? WHERE id = ?', [$s('upi'), $o['id']]); $o['refund_to'] = $s('upi');
    q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', 'Changed the UPI ID for the refund', 'Customer')", [$o['id'], $o['status']]);
}
$others = $o['basket'] !== '' ? q("SELECT ref, token, status, split_from <> '' part FROM orders WHERE basket = ? AND id <> ? ORDER BY id", [$o['basket'], $o['id']])->fetchAll() : [];
$id = (int) $o['id']; $done = $o['status'] === 'delivered' && !$o['test'];
$why = $o['status'] === 'cancelled' ? q1("SELECT note, by_who FROM order_events WHERE order_id = ? AND status = 'cancelled' ORDER BY id DESC LIMIT 1", [$id]) : null;
$rated = $done ? q('SELECT product_id, stars, text, reply FROM reviews WHERE order_ref = ?', [$o['ref']])->fetchAll(PDO::FETCH_UNIQUE) : [];
$items = [];
foreach (q('SELECT i.id, i.product_id, i.name, i.what, i.colour, i.size, i.img, i.qty, i.unit_price price, i.ckey, p.slug, p.id alive FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ? ORDER BY i.id', [$id]) as $i) {
    $pid = $i['product_id']; $first = $pid !== null && !in_array($pid, array_column($items, 'pid'), true);   // two colours of one thing get one review
    $items[] = ['id' => (int) $i['id'], 'pid' => $pid, 'canReview' => $done && $first && $i['alive'] !== null && !isset($rated[$pid]), 'review' => $first ? ($rated[$pid] ?? null) : null] + array_diff_key($i, ['product_id' => 1, 'alive' => 1]);
}
// the UPI ID is shown back with its middle hidden, because the link to this page can be forwarded
$mask = $o['refund_to'] !== '' ? preg_replace('/(?<=^..).*(?=@)/', '***', $o['refund_to']) : '';
$swap = $o['want'] === 'exchange' ? (string) qv('SELECT c.name FROM order_items i JOIN colours c ON c.product_id = i.product_id AND c.ckey = ? WHERE i.order_id = ?', [$o['want_ckey'], $id]) . ($o['want_size'] !== '' ? ", {$o['want_size']}" : '') : '';
$sib = fn(string $ref) => $ref !== '' ? q1('SELECT ref, token FROM orders WHERE ref = ?', [$ref]) : null;
json_out(['journey' => journey($o), 'link' => $o['status'] === 'shipped' || $o['status'] === 'delivered' ? courier_link($o) : '', 'eta' => eta_say($o), 'late' => $o['eta'] !== '' && eta_say($o) !== 'aaj' && $o['eta'] < date('Y-m-d') && in_array($o['status'], ['new', 'confirmed', 'shipped'], true),
    'canKeep' => $o['status'] === 'return_asked' && !return_moving($id), 'upi' => $mask, 'canUpi' => upi_open($o), 'swap' => $swap, 'replaces' => $sib($o['exchange_of']), 'replacedBy' => $sib($o['exchange_ref']),
    'ref' => $o['ref'], 'token' => $o['token'], 'status' => $o['status'], 'placed' => when($o['created_at']), 'courier' => $o['courier'], 'tracking' => $o['tracking'],
    'name' => $o['name'], 'address' => implode(', ', array_filter([$o['line'], $o['landmark'], $o['city'], $o['state'] . ' ' . $o['pincode']])), 'phone' => $o['phone'],
    'subtotal' => (int) $o['subtotal'], 'coupon' => $o['coupon'], 'discount' => (int) $o['discount'], 'delivery' => (int) $o['delivery'], 'total' => (int) $o['total'],
    'support' => setting('support_phone'), 'test' => (bool) $o['test'], 'by' => $o['seller_id'] ? (string) qv('SELECT name FROM sellers WHERE id = ?', [$o['seller_id']]) : '',
    'others' => $others, 'canReturn' => return_options($o), 'returnReason' => $o['return_reason'],
    'refund' => (int) $o['refund'], 'refundOn' => $o['refunded_on'] !== '' ? date('j M Y', strtotime($o['refunded_on'])) : '',
    'why' => $why && $why['by_who'] !== 'Customer' ? $why['note'] : '', 'byShop' => $why && !in_array($why['by_who'], ['Customer', TIME_OVER], true), 'refused' => $o['status'] === 'delivered' ? return_refused($id) : null, 'part' => $o['split_from'],
    'refundDue' => refund_by($o) !== '', 'refundDays' => max(1, (int) setting('refund_days')), 'cod' => $o['payment'] === 'cod', 'paid' => was_paid($o),
    'gift' => $o['gift'] ? ['name' => $o['gift_name'], 'phone' => $o['gift_phone'], 'note' => $o['gift_note'], 'fee' => (int) $o['gift_fee']] : null,
    'online' => pay_of($o) !== null,
    'pay' => unpaid($o) && $o['status'] === 'new' ? ['amount' => gift_due($o)] + ($o['payment'] === 'online' ? ['online' => true, 'until' => date('g:i a', pay_until($o)), 'cash' => !$o['gift']] : ['upi' => setting('upi_id')]) : null,
    'bill' => !$o['test'] && $o['status'] !== 'confirmed' && in_array($o['status'], INVOICED, true) && was_paid($o), 'items' => array_map(fn($i) => array_diff_key($i, ['pid' => 1]), $items)]);
