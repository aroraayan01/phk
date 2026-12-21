<?php
/* POST: {phone, items: [{id, price}]}. Join the list for opening day. The same number again just updates it. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
if (setting('shop_open') === '1' || setting('waiting_list') !== '1') json_out(['error' => 'List abhi band hai.'], 409);
if (too_many('waiting', 30, 60)) json_out(['error' => 'Bahut baar ho gaya. Ek ghante baad try kar.'], 429);
$phone = mobile(is_string($in['phone'] ?? null) ? $in['phone'] : '');
if ($phone === '') json_out(['error' => '10 digit ka mobile number daal.'], 422);
$want = [];
foreach (array_slice(is_array($in['items'] ?? null) ? $in['items'] : [], 0, 30) as $i) {
    $p = is_array($i) && is_string($i['id'] ?? null) ? q1('SELECT p.slug, p.price FROM products p WHERE p.slug = ? AND ' . ON_SALE, [$i['id']]) : null;
    if ($p) $want[$p['slug']] = max(1, min((int) $p['price'], (int) ($i['price'] ?? 0)));
}
note_attempt('waiting');
q("INSERT INTO waiting (phone, items) VALUES (?, ?) ON CONFLICT(phone) DO UPDATE SET items = excluded.items, at = datetime('now')", [$phone, json_encode((object) $want)]);
json_out(['done' => true]);
