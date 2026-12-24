<?php
/* POST {id, colour, size, email}: tell me when this is back. One email, then it is forgotten. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in(); $s = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
if (too_many('alert', 15, 60)) json_out(['error' => 'Bahut baar try kar liya. Thodi der baad aa.'], 429);
$email = clip($s('email'), 120); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['error' => 'Yeh email sahi nahi lag raha.'], 422);
$p = q1('SELECT p.id, p.sizes FROM products p JOIN colours c ON c.product_id = p.id AND c.ckey = ? WHERE p.slug = ? AND ' . ON_SALE, [$s('colour'), $s('id')]);
if (!$p || (($z = array_map('strval', json_decode($p['sizes'], true) ?: [])) ? !in_array($s('size'), $z, true) : $s('size') !== '')) json_out(['error' => 'Yeh cheez ab dukaan mein nahi hai.'], 404);
$qty = qv('SELECT qty FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$p['id'], $s('colour'), $s('size')]);   // no row: not counted, so it can be bought
if ($qty === false || $qty > 0) json_out(['error' => 'Yeh toh abhi hai. Page phir se khol.'], 409);
q('INSERT INTO stock_alerts (product_id, ckey, size, email) VALUES (?, ?, ?, ?) ON CONFLICT DO NOTHING', [$p['id'], $s('colour'), $s('size'), $email]); note_attempt('alert');
json_out(['done' => true]);
