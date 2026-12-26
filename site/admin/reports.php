<?php
/* Sales reports for a date range (India days). Test orders are left out. */
require __DIR__ . '/../../app/admin.php';
$u = admin('money');
[$pick, $from, $to] = day_range('month');

// Filters. Everything put into the SQL here is a whole number, a value from our own lists, or quoted by the database.
$all_products = q('SELECT id, name FROM products ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_KEY_PAIR);
$all_cats = q('SELECT id, name || CASE what WHEN \'\' THEN \'\' ELSE \' (\' || what || \')\' END FROM categories ORDER BY sort, id')->fetchAll(PDO::FETCH_KEY_PAIR);
$all_sellers = q("SELECT id, name FROM sellers WHERE status <> 'applied' ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_KEY_PAIR);
$all_coupons = q("SELECT DISTINCT coupon FROM orders WHERE coupon <> '' ORDER BY coupon")->fetchAll(PDO::FETCH_COLUMN);
$stages = ['delivered' => 'Delivered', 'open' => 'Not delivered yet'];
$product = isset($all_products[(int) get('product')]) ? get('product') : ''; $cat = isset($all_cats[(int) get('cat')]) ? get('cat') : '';
$seller = get('seller') === 'own' || isset($all_sellers[(int) get('seller')]) ? get('seller') : ''; $state = in_array(get('state'), STATES, true) ? get('state') : '';
$coupon = in_array(get('coupon'), $all_coupons, true) ? get('coupon') : ''; $stage = isset($stages[get('stage')]) ? get('stage') : '';
$filters = array_filter(compact('product', 'cat', 'seller', 'state', 'coupon', 'stage'), fn($v) => $v !== '');

$oc = ($seller === 'own' ? ' AND o.seller_id IS NULL' : ($seller !== '' ? ' AND o.seller_id = ' . (int) $seller : '')) . ($state !== '' ? ' AND o.state = ' . db()->quote($state) : '') . ($coupon !== '' ? ' AND o.coupon = ' . db()->quote($coupon) : '');
$ic = ($product !== '' ? ' AND i.product_id = ' . (int) $product : '') . ($cat !== '' ? ' AND i.product_id IN (SELECT id FROM products WHERE category_id = ' . (int) $cat . ')' : '');
$whole = $ic === '';   // false: only some items of each order count, so coupons and delivery, which belong to the whole order, are left out
if (!$whole) $oc .= " AND EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id$ic)";
$val = $whole ? 'o.total' : "(SELECT SUM(i.unit_price * i.qty) FROM order_items i WHERE i.order_id = o.id$ic)";
$day = ist('o.created_at'); $basket = "COUNT(DISTINCT CASE o.basket WHEN '' THEN 'o' || o.id ELSE o.basket END)";
$in = "o.test = 0 AND $day BETWEEN ? AND ?$oc"; $r = [$from, $to];
$sold = "$in AND o." . ($stage === 'delivered' ? "status IN ('delivered', 'return_asked')" : ($stage === 'open' ? "status IN ('new', 'confirmed', 'shipped')" : SOLD));

$sum = q1("SELECT $basket baskets, COUNT(*) parcels, COALESCE(SUM($val), 0) total, COALESCE(SUM(o.discount), 0) coupons, COALESCE(SUM(o.delivery), 0) delivery, COALESCE(SUM(o.gift_fee), 0) gifts FROM orders o WHERE $sold", $r);
// the same number of days just before, to compare with
$len = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
$was = (int) qv("SELECT COALESCE(SUM($val), 0) FROM orders o WHERE $sold", [date('Y-m-d', strtotime("$from -$len days")), date('Y-m-d', strtotime("$from -1 day"))]);
$items = q1("SELECT COALESCE(SUM(i.qty), 0) units, COALESCE(SUM(i.list_price * i.qty), 0) sticker, COALESCE(SUM(i.unit_price * i.qty), 0) paid, COALESCE(SUM(i.fee), 0) fees,
    COALESCE(SUM(CASE WHEN o.seller_id IS NULL THEN i.unit_price * i.qty END), 0) own, COALESCE(SUM(CASE WHEN o.seller_id IS NULL THEN i.qty * COALESCE((SELECT cost FROM products p WHERE p.id = i.product_id), 0) END), 0) cost,
    COALESCE(SUM(CASE WHEN o.seller_id IS NULL AND COALESCE((SELECT cost FROM products p WHERE p.id = i.product_id), 0) = 0 THEN i.qty END), 0) nocost
    FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $sold$ic", $r);
$lost = q("SELECT o.status, COUNT(*) n, COALESCE(SUM($val), 0) v FROM orders o WHERE $in AND o.status IN ('cancelled', 'returned') GROUP BY o.status", $r)->fetchAll(PDO::FETCH_UNIQUE);
$refunds = (int) qv("SELECT COALESCE(SUM(o.refund), 0) FROM orders o WHERE o.test = 0 AND o.refunded_on BETWEEN ? AND ?$oc", $r);
$days = q("SELECT $day day, $basket orders, SUM((SELECT SUM(qty) FROM order_items i WHERE i.order_id = o.id$ic)) units, SUM($val) total, SUM(o.discount) coupons FROM orders o WHERE $sold GROUP BY 1 ORDER BY 1 DESC", $r)->fetchAll();
// what sold best on each day: most pieces first, then most money
$best = [];
foreach (q("SELECT $day day, i.name, (SELECT slug FROM products p WHERE p.id = i.product_id) slug, SUM(i.qty) units, SUM(i.unit_price * i.qty) paid FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $sold$ic
    GROUP BY 1, i.product_id, i.name ORDER BY units DESC, paid DESC, i.name", $r) as $x) $best[$x['day']][] = $x;
$products = q("SELECT i.name, (SELECT slug FROM products p WHERE p.id = i.product_id) slug, SUM(i.qty) units, SUM(i.unit_price * i.qty) paid, SUM(i.list_price * i.qty) sticker, SUM(i.unit_price < i.list_price) bargained, COUNT(*) lines
    FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $sold$ic GROUP BY i.product_id, i.name ORDER BY paid DESC", $r)->fetchAll();
$sellers = q("SELECT s.id, s.name, COUNT(DISTINCT o.id) orders, SUM(i.unit_price * i.qty) sales, SUM(i.fee) fees FROM order_items i JOIN orders o ON o.id = i.order_id JOIN sellers s ON s.id = o.seller_id WHERE $sold$ic GROUP BY s.id ORDER BY sales DESC", $r)->fetchAll();
$coupons = q("SELECT o.coupon, $basket n, SUM(o.discount) off FROM orders o WHERE $sold AND o.coupon <> '' GROUP BY o.coupon ORDER BY n DESC", $r)->fetchAll();
$states = q("SELECT o.state, COUNT(*) n, SUM($val) total FROM orders o WHERE $sold GROUP BY o.state ORDER BY total DESC LIMIT 10", $r)->fetchAll();
$safe = fn(string $c) => preg_match('/^[=+\-@]/', $c) ? "'" . $c : $c;   // or Excel would run it as a formula

if (in_array(get('csv'), ['days', 'products'], true)) {
    log_act($u, "Downloaded the $from to $to sales report");
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="sales-' . get('csv') . "-$from-to-$to.csv\"");
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    if (get('csv') === 'days') { fputcsv($f, ['Day', 'Orders', 'Pieces', 'Coupons', 'Sales', 'Best seller', 'Second', 'Third'], ',', '"', ''); foreach ($days as $x) fputcsv($f, [$x['day'], $x['orders'], $x['units'], $whole ? $x['coupons'] : '', $x['total'], ...array_map(fn($b) => $safe("{$b['name']} x {$b['units']}"), array_slice($best[$x['day']] ?? [], 0, 3))], ',', '"', ''); }
    else { fputcsv($f, ['Product', 'Pieces', 'Sales', 'At sticker price', 'Bargained lines', 'Paid vs sticker'], ',', '"', ''); foreach ($products as $x) fputcsv($f, [$safe($x['name']), $x['units'], $x['paid'], $x['sticker'], $x['bargained'], $x['sticker'] ? round($x['paid'] * 100 / $x['sticker']) . '%' : ''], ',', '"', ''); }
    exit;
}
$pct = fn($a, $b) => $b ? round($a * 100 / $b) . '%' : '-';
$dates = $pick !== '' ? ['range' => $pick] : ['from' => $from, 'to' => $to];
$url = fn(array $x, bool $dated = true) => '?' . h(http_build_query(array_filter(array_merge($dated ? $dates : [], $filters, $x), fn($v) => (string) $v !== '')));
$move = $was ? (int) round(($sum['total'] - $was) * 100 / $was) : null;
head('Reports', 'reports', $u); ?>
<h1>Reports</h1>
<nav class="tabs"><?php foreach (ranges() as $k => [$label]): ?><a href="<?= $url(['range' => $k], false) ?>" <?= $pick === (string) $k ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach ?></nav>
<form class="filters"><label class="f"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label><label class="f"><span>To</span><input type="date" name="to" value="<?= h($to) ?>"></label>
  <?= choose('Category', 'cat', $all_cats, $cat, 'All'), choose('Product', 'product', $all_products, $product, 'All'), $all_sellers ? choose('Sold by', 'seller', ['own' => 'The shop itself'] + $all_sellers, $seller, 'Everyone') : '',
    choose('State', 'state', array_combine(STATES, STATES), $state, 'All of India'), $all_coupons ? choose('Coupon', 'coupon', array_combine($all_coupons, $all_coupons), $coupon, 'Any or none') : '', choose('Stage', 'stage', $stages, $stage, 'All sales') ?>
  <div class="row"><button class="btn">Show</button><?php if ($filters): ?><a class="link" href="?<?= h(http_build_query($dates)) ?>">Clear filters</a><?php endif ?></div></form>
<p><b><?= date('j M Y', strtotime($from)) ?></b> to <b><?= date('j M Y', strtotime($to)) ?></b>. Cancelled and returned orders are not counted as sales.<?= $whole ? '' : ' With a product or category chosen, only those items are added up, before coupons and delivery.' ?></p>
<div class="nums">
  <span><b><?= rs((int) $sum['total']) ?></b>sales, <?= (int) $sum['baskets'] ?> <?= (int) $sum['baskets'] === 1 ? 'order' : 'orders' ?><?php if ($move !== null): ?><small class="<?= $move < 0 ? 'down' : 'up' ?>"><?= $move < 0 ? 'Down' : 'Up' ?> <?= abs($move) ?>% on the <?= $len === 1 ? 'day' : "$len days" ?> before</small><?php endif ?></span>
  <span><b><?= $sum['baskets'] ? rs((int) round($sum['total'] / $sum['baskets'])) : '-' ?></b><?= $whole ? 'average order' : 'of these per order' ?></span>
  <span><b><?= (int) $items['units'] ?></b>pieces sold</span>
  <span><b><?= $pct((int) $items['paid'], (int) $items['sticker']) ?></b>of sticker price paid, after bargaining</span>
</div>
<div class="cols">
<section>
  <div class="top"><h2>Best sellers, day by day</h2><a class="btn" href="<?= $url(['csv' => 'days']) ?>">Download</a></div>
  <?php if (!$days): ?><p class="none">No sales in these dates.</p><?php else: ?>
  <div class="scroll"><table><thead><tr><th>Day</th><th>Sold most</th><th class="n">Orders</th><th class="n">Pieces</th><th class="n">Sales</th></tr></thead><tbody><?php foreach ($days as $x): $b = $best[$x['day']] ?? []; ?>
    <tr><td><a class="go" href="<?= $url(['from' => $x['day'], 'to' => $x['day']], false) ?>"><?= date('D j M', strtotime($x['day'])) ?></a></td>
      <td><?php foreach (array_slice($b, 0, 3) as $k => $p): ?><span class="best"><?= $k + 1 ?>. <?= $k ? h($p['name']) : '<b>' . h($p['name']) . '</b>' ?>, <?= (int) $p['units'] ?></span><?php endforeach ?><?= count($b) > 3 ? '<small>and ' . (count($b) - 3) . ' more</small>' : '' ?></td>
      <td class="n"><?= (int) $x['orders'] ?></td><td class="n"><?= (int) $x['units'] ?></td><td class="n"><?= rs((int) $x['total']) ?></td></tr><?php endforeach ?></tbody></table></div>
  <p><small>Ranked by pieces sold. Open a day to see everything that sold on it.</small></p><?php endif ?>
  <div class="card gap"><h2>Where the money went</h2><table class="sums"><tbody>
    <tr><td>Items at sticker price</td><td class="n"><?= rs((int) $items['sticker']) ?></td></tr>
    <tr><td>Given away in bargaining</td><td class="n">-<?= rs((int) $items['sticker'] - (int) $items['paid']) ?></td></tr>
    <?php if ($whole): ?><tr><td>Coupons</td><td class="n">-<?= rs((int) $sum['coupons']) ?></td></tr>
    <tr><td>Delivery charges</td><td class="n">+<?= rs((int) $sum['delivery']) ?></td></tr>
    <?php if ($sum['gifts']): ?><tr><td>Gift packing</td><td class="n">+<?= rs((int) $sum['gifts']) ?></td></tr><?php endif ?>
    <?php endif ?><tr class="sum"><td>Sales</td><td class="n"><?= rs((int) $sum['total']) ?></td></tr>
    <?php if ($sellers): ?><tr><td>Of that, sellers' items</td><td class="n"><?= rs((int) $items['paid'] - (int) $items['own']) ?></td></tr><tr><td>Your commission on them</td><td class="n"><?= rs((int) $items['fees']) ?></td></tr><?php endif ?>
    <?php if ($items['own']): ?><tr><td>Your own items</td><td class="n"><?= rs((int) $items['own']) ?></td></tr>
    <tr><td>Their cost<?= $items['nocost'] ? ' <small>(' . (int) $items['nocost'] . ' pieces have no cost price set)</small>' : '' ?></td><td class="n">-<?= rs((int) $items['cost']) ?></td></tr>
    <tr class="sum"><td>Margin on your own items</td><td class="n"><?= rs((int) $items['own'] - (int) $items['cost']) ?></td></tr><?php endif ?>
    <?php if ($stage === ''): ?><tr><td>Cancelled</td><td class="n"><?= (int) ($lost['cancelled']['n'] ?? 0) ?>, <?= rs((int) ($lost['cancelled']['v'] ?? 0)) ?></td></tr>
    <tr><td>Returned</td><td class="n"><?= (int) ($lost['returned']['n'] ?? 0) ?>, <?= rs((int) ($lost['returned']['v'] ?? 0)) ?></td></tr>
    <?php endif; if ($whole && $stage === ''): ?><tr><td>Refunds sent in these dates</td><td class="n"><?= rs($refunds) ?></td></tr><?php endif ?>
  </tbody></table><p><small>Cost prices are today's, from each product. Margin is before courier, packing and payment costs.</small></p></div>
  <div class="top gap"><h2>By product</h2><a class="btn" href="<?= $url(['csv' => 'products']) ?>">Download</a></div>
  <?php if (!$products): ?><p class="none">No sales in these dates.</p><?php else: ?>
  <div class="scroll"><table><thead><tr><th>Product</th><th class="n">Pieces</th><th class="n">Sales</th><th class="n">Bargained</th><th class="n">Paid vs sticker</th></tr></thead><tbody><?php foreach ($products as $x): ?>
    <tr><td><?= $x['slug'] ? go('products', '/admin/product.php?id=' . $x['slug'], $x['name'], 'go') : h($x['name']) ?></td><td class="n"><?= (int) $x['units'] ?></td><td class="n"><?= rs((int) $x['paid']) ?></td><td class="n"><?= $pct((int) $x['bargained'], (int) $x['lines']) ?></td><td class="n"><?= $pct((int) $x['paid'], (int) $x['sticker']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
</section>
<aside>
  <?php if ($sellers): ?><div class="card"><h2>Sellers</h2><ul class="log"><?php foreach ($sellers as $s): ?><li class="person"><?= go('sellers', '/admin/seller.php?id=' . $s['id'], $s['name']) ?><span><?= rs((int) $s['sales']) ?><br><small>commission <?= rs((int) $s['fees']) ?></small></span></li><?php endforeach ?></ul></div><?php endif ?>
  <div class="card"><h2>Coupons</h2><?php if (!$coupons): ?><p>None used in these dates.</p><?php else: ?><ul class="log"><?php foreach ($coupons as $c): ?><li class="person"><a href="<?= $url(['coupon' => $c['coupon']]) ?>"><?= h($c['coupon']) ?></a><span><?= (int) $c['n'] ?> used, -<?= rs((int) $c['off']) ?></span></li><?php endforeach ?></ul><?php endif ?></div>
  <div class="card"><h2>Top states</h2><?php if (!$states): ?><p>No sales yet.</p><?php else: ?><ul class="log"><?php foreach ($states as $s): ?><li class="person"><a href="<?= $url(['state' => $s['state']]) ?>"><?= h($s['state']) ?></a><span><?= (int) $s['n'] ?>, <?= rs((int) $s['total']) ?></span></li><?php endforeach ?></ul><?php endif ?></div>
</aside>
</div>
<?php foot();
