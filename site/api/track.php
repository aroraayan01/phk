<?php
/* POST: look up an order by {token}, or by {ref, phone}. {token, cancel: true} cancels it, until it ships. */
require __DIR__ . '/../../app/bootstrap.php';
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
    $o['status'] = 'cancelled';
    send_mail(setting('notify_email'), "Order {$o['ref']} cancelled by the customer", "{$o['name']}, {$o['phone']}\n");
}
json_out(['ref' => $o['ref'], 'token' => $o['token'], 'status' => $o['status'], 'placed' => when($o['created_at']), 'courier' => $o['courier'], 'tracking' => $o['tracking'],
    'name' => $o['name'], 'address' => implode(', ', array_filter([$o['line'], $o['landmark'], $o['city'], $o['state'] . ' ' . $o['pincode']])), 'phone' => $o['phone'],
    'subtotal' => (int) $o['subtotal'], 'delivery' => (int) $o['delivery'], 'total' => (int) $o['total'], 'support' => setting('support_phone'), 'test' => (bool) $o['test'],
    'items' => q('SELECT name, what, colour, size, img, qty, unit_price price FROM order_items WHERE order_id = ?', [$o['id']])->fetchAll()]);
