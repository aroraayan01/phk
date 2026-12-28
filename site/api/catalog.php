<?php
/* GET: every category and product on sale, plus what checkout needs to know. */
require __DIR__ . '/../../app/bootstrap.php';

$colours = $stock = [];
foreach (q('SELECT * FROM colours ORDER BY sort, rowid') as $c) $colours[$c['product_id']][] = $c;
foreach (q('SELECT * FROM stock') as $s) $stock[$s['product_id']][$s['ckey']][$s['size']] = min(9, (int) $s['qty']);   // never show the real count
$more = []; foreach (q('SELECT * FROM photos ORDER BY sort, id') as $x) $more[$x['product_id']][] = [$x['img'], (int) $x['flat']];
$cats = q('SELECT * FROM categories WHERE active = 1 ORDER BY sort, id')->fetchAll();
$slugOf = array_column($cats, 'slug', 'id');
$names = []; $out = []; $in = [];
$stars = q("SELECT product_id, ROUND(AVG(stars), 1) avg, COUNT(*) n FROM reviews WHERE status = 'shown' GROUP BY product_id")->fetchAll(PDO::FETCH_UNIQUE);
foreach (q('SELECT p.*, (SELECT name FROM sellers WHERE id = p.seller_id) seller FROM products p WHERE ' . ON_SALE . ' ORDER BY p.sort, p.id') as $p) {
    $cs = $colours[$p['id']] ?? [];
    if (!$cs) continue;
    foreach ($cs as $c) $names[$c['ckey']] ??= [$c['name'], $c['hex']];
    $cat = $slugOf[$p['category_id']] ?? '';
    if ($cat !== '') $in[$cat][] = (int) $p['price'];
    $out[] = ['id' => $p['slug'], 'name' => $p['name'], 'what' => $p['what'], 'price' => (int) $p['price'], 'floor' => (int) $p['floor'], 'bg' => $p['bg'], 'says' => $p['says'],
        'size' => $p['size'], 'fits' => $p['fits'], 'eyes' => json_decode($p['eyes']), 'sizes' => json_decode($p['sizes']), 'colours' => array_column($cs, 'ckey'),
        'photos' => array_column($cs, 'img', 'ckey'), 'flat' => array_column(array_filter($cs, fn($c) => $c['flat'] == 1), 'ckey'), 'photo' => array_column(array_filter($cs, fn($c) => $c['flat'] == 2), 'ckey'), 'stock' => (object) array_map(fn($x) => (object) $x, $stock[$p['id']] ?? []),
        'by' => $p['seller'] ?? '', 'cat' => $cat, 'more' => $more[$p['id']] ?? [], 'origin' => $p['origin'], 'material' => $p['material']] + (isset($stars[$p['id']]) ? ['stars' => (float) $stars[$p['id']]['avg'], 'reviews' => (int) $stars[$p['id']]['n']] : []);
}
// a category shows only while something in it is on sale
$categories = [];
foreach ($cats as $c) if (!empty($in[$c['slug']]) && $c['img'] !== '')
    $categories[] = ['id' => $c['slug'], 'name' => $c['name'], 'what' => $c['what'], 'says' => $c['says'], 'bg' => $c['bg'], 'img' => $c['img'], 'flat' => $c['flat'] == 1, 'photo' => $c['flat'] == 2, 'eyes' => json_decode($c['eyes']),
        'help' => $c['size_help'], 'count' => count($in[$c['slug']]), 'from' => min($in[$c['slug']])];
json_out(['categories' => $categories, 'products' => $out, 'colours' => (object) $names, 'states' => STATES, 'open' => setting('shop_open') === '1', 'admin' => me() !== null, 'policies' => policies_live(), 'waiting' => setting('shop_open') !== '1' && setting('waiting_list') === '1',
    'fee' => (int) setting('delivery_fee'), 'freeOver' => (int) setting('free_over'), 'gift' => (int) setting('gift_fee'), 'giftUpi' => setting('upi_id') !== '', 'online' => pay_online(), 'pretend' => pay_online() && !cf_keys()['live'], 'days' => delivery_days(), 'noPins' => array_values(array_filter(array_map('trim', explode(',', setting('blocked_pins'))))), 'sell' => setting('sellers_open') === '1',
    'coupons' => (bool) qv("SELECT 1 FROM coupons WHERE active = 1 AND (ends = '' OR ends >= ?) LIMIT 1", [date('Y-m-d')])]);
