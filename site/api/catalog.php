<?php
/* GET: every product on sale, plus what checkout needs to know. */
require __DIR__ . '/../../app/bootstrap.php';

$colours = $stock = [];
foreach (q('SELECT * FROM colours ORDER BY sort, rowid') as $c) $colours[$c['product_id']][] = $c;
foreach (q('SELECT * FROM stock') as $s) $stock[$s['product_id']][$s['ckey']][$s['size']] = min(9, (int) $s['qty']);   // never show the real count
$names = []; $out = [];
foreach (q('SELECT p.*, (SELECT name FROM sellers WHERE id = p.seller_id) seller FROM products p WHERE ' . ON_SALE . ' ORDER BY p.sort, p.id') as $p) {
    $cs = $colours[$p['id']] ?? [];
    if (!$cs) continue;
    foreach ($cs as $c) $names[$c['ckey']] ??= [$c['name'], $c['hex']];
    $out[] = ['id' => $p['slug'], 'name' => $p['name'], 'what' => $p['what'], 'price' => (int) $p['price'], 'floor' => (int) $p['floor'], 'bg' => $p['bg'], 'says' => $p['says'],
        'size' => $p['size'], 'fits' => $p['fits'], 'eyes' => json_decode($p['eyes']), 'sizes' => json_decode($p['sizes']), 'colours' => array_column($cs, 'ckey'),
        'photos' => array_column($cs, 'img', 'ckey'), 'flat' => array_column(array_filter($cs, fn($c) => $c['flat']), 'ckey'), 'stock' => (object) array_map(fn($x) => (object) $x, $stock[$p['id']] ?? []), 'by' => $p['seller'] ?? ''];
}
json_out(['products' => $out, 'colours' => (object) $names, 'states' => STATES, 'open' => setting('shop_open') === '1', 'admin' => me() !== null, 'policies' => policies_live(), 'waiting' => setting('shop_open') !== '1' && setting('waiting_list') === '1',
    'fee' => (int) setting('delivery_fee'), 'freeOver' => (int) setting('free_over'), 'sell' => setting('sellers_open') === '1',
    'coupons' => (bool) qv("SELECT 1 FROM coupons WHERE active = 1 AND (ends = '' OR ends >= ?) LIMIT 1", [date('Y-m-d')])]);
