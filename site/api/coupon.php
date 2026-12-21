<?php
/* POST: {code, phone, items: [{id, price, qty}]}. What the coupon takes off this bag, before the order is placed. The order itself checks again. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
if (too_many('coupon', 20, 15)) json_out(['error' => 'Bahut coupon try kar liye. 15 minute baad aa.'], 429);
$code = strtoupper(clip(is_string($in['code'] ?? null) ? $in['code'] : '', 30));
if ($code === '') json_out(['error' => 'Coupon code likh.'], 422);
$lines = [];
foreach (array_slice(is_array($in['items'] ?? null) ? $in['items'] : [], 0, 30) as $i) {
    $p = is_array($i) && is_string($i['id'] ?? null) ? q1('SELECT p.price, p.floor FROM products p WHERE p.slug = ? AND ' . ON_SALE, [$i['id']]) : null;
    if ($p) $lines[] = [(int) $p['price'], max((int) $p['floor'], min((int) $p['price'], (int) ($i['price'] ?? 0))), max(1, min(9, (int) ($i['qty'] ?? 1)))];
}
if (!$lines) json_out(['error' => 'Thaila khaali hai.'], 422);
$r = coupon_discount($code, $lines, setting('shop_open') === '1' ? mobile(is_string($in['phone'] ?? null) ? $in['phone'] : '') : '');
if (is_string($r)) { note_attempt('coupon'); json_out(['error' => $r], 422); }
json_out(['code' => (string) qv('SELECT code FROM coupons WHERE code = ?', [$code]), 'off' => $r]);
