<?php
/* GET ?p=slug: the reviews of a product that the shop has checked.
   POST {token, item, stars, text}: a customer reviews something they received. It shows up once the shop has read it. */
require __DIR__ . '/../../app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = q("SELECT r.name, r.city, r.stars, r.text, r.reply, r.at FROM reviews r JOIN products p ON p.id = r.product_id WHERE p.slug = ? AND r.status = 'shown' ORDER BY r.text = '', r.id DESC LIMIT 50", [get('p')])->fetchAll();
    json_out(['reviews' => array_map(fn($r) => ['at' => when($r['at'], 'M Y')] + $r, $rows)]);
}
$in = api_in();
if (too_many('track', 12, 15) || too_many('review', 20, 60)) json_out(['error' => 'Bahut baar try kar liya. Thodi der baad aa.'], 429);
$o = is_string($in['token'] ?? null) && $in['token'] !== '' ? q1('SELECT * FROM orders WHERE token = ?', [$in['token']]) : null;
if (!$o) { note_attempt('track'); json_out(['error' => 'Order nahi mila.'], 404); }
if ($o['status'] !== 'delivered' || $o['test']) json_out(['error' => 'Order pahunchne ke baad bata.'], 409);
$i = q1('SELECT i.product_id, i.name FROM order_items i JOIN products p ON p.id = i.product_id WHERE i.id = ? AND i.order_id = ?', [(int) (is_scalar($in['item'] ?? null) ? $in['item'] : 0), $o['id']]);
if (!$i) json_out(['error' => 'Yeh cheez ab dukaan mein nahi hai.'], 409);
$stars = is_scalar($in['stars'] ?? null) ? (int) $in['stars'] : 0; $text = clip(is_string($in['text'] ?? null) ? $in['text'] : '', 600);
if ($stars < 1 || $stars > 5) json_out(['error' => 'Kitne star? 1 se 5 tak chun.'], 422);
// only the first name and the city are shown
$new = q('INSERT INTO reviews (product_id, order_ref, name, city, stars, text) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING', [$i['product_id'], $o['ref'], explode(' ', $o['name'])[0], $o['city'], $stars, $text])->rowCount();
if (!$new) json_out(['error' => 'Iske baare mein tu bata chuka hai.'], 409);
note_attempt('review');
send_mail(setting('notify_email'), "New review: {$i['name']}, $stars out of 5", ($text !== '' ? "$text\n\n" : '') . "{$o['name']}, order {$o['ref']}\n\nhttps://pagalhaikya.com/admin/reviews.php\n");
json_out(['done' => true]);
