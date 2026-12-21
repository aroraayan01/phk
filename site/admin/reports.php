<?php
/* Sales reports for a date range (India days). Test orders are left out. */
require __DIR__ . '/../../app/admin.php';
$u = admin('money');
$d = fn($s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) ? $s : null;
$presets = ['today' => ['Today', 'today', 'today'], 'week' => ['Last 7 days', '-6 days', 'today'], 'month' => ['This month', 'first day of this month', 'today'],
    'last' => ['Last month', 'first day of last month', 'last day of last month'], 'fy' => ['This financial year', (date('n') >= 4 ? date('Y') : date('Y') - 1) . '-04-01', 'today']];
$pick = get('range', $d(get('from')) ? '' : 'month');
[$from, $to] = isset($presets[$pick]) ? [date('Y-m-d', strtotime($presets[$pick][1])), date('Y-m-d', strtotime($presets[$pick][2]))] : [$d(get('from')) ?? date('Y-m-01'), $d(get('to')) ?? date('Y-m-d')];
if ($to < $from) [$from, $to] = [$to, $from];
$ist = "date(o.created_at, '+5 hours', '+30 minutes')";
$in = "o.test = 0 AND $ist BETWEEN ? AND ?"; $r = [$from, $to];
$sold = "$in AND o." . SOLD;

$sum = q1("SELECT COUNT(DISTINCT CASE o.basket WHEN '' THEN 'o' || o.id ELSE o.basket END) baskets, COUNT(*) parcels, COALESCE(SUM(o.total), 0) total, COALESCE(SUM(o.discount), 0) coupons, COALESCE(SUM(o.delivery), 0) delivery FROM orders o WHERE $sold", $r);
$items = q1("SELECT COALESCE(SUM(i.qty), 0) units, COALESCE(SUM(i.list_price * i.qty), 0) sticker, COALESCE(SUM(i.unit_price * i.qty), 0) paid, COALESCE(SUM(i.fee), 0) fees,
    COALESCE(SUM(CASE WHEN o.seller_id IS NULL THEN i.unit_price * i.qty END), 0) own, COALESCE(SUM(CASE WHEN o.seller_id IS NULL THEN i.qty * COALESCE((SELECT cost FROM products p WHERE p.id = i.product_id), 0) END), 0) cost,
    COALESCE(SUM(CASE WHEN o.seller_id IS NULL AND COALESCE((SELECT cost FROM products p WHERE p.id = i.product_id), 0) = 0 THEN i.qty END), 0) nocost
    FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $sold", $r);
$lost = q("SELECT o.status, COUNT(*) n, COALESCE(SUM(o.total), 0) v FROM orders o WHERE $in AND o.status IN ('cancelled', 'returned') GROUP BY o.status", $r)->fetchAll(PDO::FETCH_UNIQUE);
$refunds = (int) qv("SELECT COALESCE(SUM(refund), 0) FROM orders WHERE test = 0 AND refunded_on BETWEEN ? AND ?", $r);
$days = q("SELECT $ist day, COUNT(DISTINCT CASE o.basket WHEN '' THEN 'o' || o.id ELSE o.basket END) orders, SUM((SELECT SUM(qty) FROM order_items i WHERE i.order_id = o.id)) units,
    SUM(o.total) total, SUM(o.discount) coupons FROM orders o WHERE $sold GROUP BY 1 ORDER BY 1 DESC", $r)->fetchAll();
$products = q("SELECT i.name, (SELECT slug FROM products p WHERE p.id = i.product_id) slug, SUM(i.qty) units, SUM(i.unit_price * i.qty) paid, SUM(i.list_price * i.qty) sticker, SUM(i.unit_price < i.list_price) bargained, COUNT(*) lines
    FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $sold GROUP BY i.product_id, i.name ORDER BY paid DESC", $r)->fetchAll();
$sellers = q("SELECT s.id, s.name, COUNT(DISTINCT o.id) orders, SUM(i.unit_price * i.qty) sales, SUM(i.fee) fees FROM order_items i JOIN orders o ON o.id = i.order_id JOIN sellers s ON s.id = o.seller_id WHERE $sold GROUP BY s.id ORDER BY sales DESC", $r)->fetchAll();
$coupons = q("SELECT o.coupon, COUNT(DISTINCT CASE o.basket WHEN '' THEN 'o' || o.id ELSE o.basket END) n, SUM(o.discount) off, SUM(o.total) total FROM orders o WHERE $sold AND o.coupon <> '' GROUP BY o.coupon ORDER BY n DESC", $r)->fetchAll();
$states = q("SELECT o.state, COUNT(*) n, SUM(o.total) total FROM orders o WHERE $sold GROUP BY o.state ORDER BY total DESC LIMIT 10", $r)->fetchAll();

if (in_array(get('csv'), ['days', 'products'], true)) {
    log_act($u, "Downloaded the $from to $to sales report");
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="sales-' . get('csv') . "-$from-to-$to.csv\"");
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    if (get('csv') === 'days') { fputcsv($f, ['Day', 'Orders', 'Pieces', 'Coupons', 'Sales'], ',', '"', ''); foreach ($days as $x) fputcsv($f, [$x['day'], $x['orders'], $x['units'], $x['coupons'], $x['total']], ',', '"', ''); }
    else { fputcsv($f, ['Product', 'Pieces', 'Sales', 'At sticker price', 'Bargained lines', 'Paid vs sticker'], ',', '"', ''); foreach ($products as $x) fputcsv($f, [preg_match('/^[=+\-@]/', $x['name']) ? "'" . $x['name'] : $x['name'], $x['units'], $x['paid'], $x['sticker'], $x['bargained'], $x['sticker'] ? round($x['paid'] * 100 / $x['sticker']) . '%' : ''], ',', '"', ''); }
    exit;
}
$pct = fn($a, $b) => $b ? round($a * 100 / $b) . '%' : '-';
$url = fn(array $x) => '?' . h(http_build_query(array_merge(isset($presets[$pick]) ? ['range' => $pick] : ['from' => $from, 'to' => $to], $x)));
head('Reports', 'reports', $u); ?>
<h1>Reports</h1>
<nav class="tabs"><?php foreach ($presets as $k => [$label]): ?><a href="?range=<?= $k ?>" <?= $pick === $k ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach ?></nav>
<form class="find row"><label class="f"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label><label class="f"><span>To</span><input type="date" name="to" value="<?= h($to) ?>"></label><button class="btn">Show</button></form>
<p><b><?= date('j M Y', strtotime($from)) ?></b> to <b><?= date('j M Y', strtotime($to)) ?></b>. Cancelled and returned orders are not counted as sales.</p>
<div class="nums">
  <span><b><?= rs((int) $sum['total']) ?></b>sales, <?= (int) $sum['baskets'] ?> <?= (int) $sum['baskets'] === 1 ? 'order' : 'orders' ?></span>
  <span><b><?= $sum['baskets'] ? rs((int) round($sum['total'] / $sum['baskets'])) : '-' ?></b>average order</span>
  <span><b><?= (int) $items['units'] ?></b>pieces sold</span>
  <span><b><?= $pct((int) $items['paid'], (int) $items['sticker']) ?></b>of sticker price paid, after bargaining</span>
</div>
<div class="cols">
<section>
  <div class="card"><h2>Where the money went</h2><table class="sums"><tbody>
    <tr><td>Items at sticker price</td><td class="n"><?= rs((int) $items['sticker']) ?></td></tr>
    <tr><td>Given away in bargaining</td><td class="n">-<?= rs((int) $items['sticker'] - (int) $items['paid']) ?></td></tr>
    <tr><td>Coupons</td><td class="n">-<?= rs((int) $sum['coupons']) ?></td></tr>
    <tr><td>Delivery charges</td><td class="n">+<?= rs((int) $sum['delivery']) ?></td></tr>
    <tr class="sum"><td>Sales</td><td class="n"><?= rs((int) $sum['total']) ?></td></tr>
    <?php if ($sellers): ?><tr><td>Of that, sellers' items</td><td class="n"><?= rs((int) $items['paid'] - (int) $items['own']) ?></td></tr><tr><td>Your commission on them</td><td class="n"><?= rs((int) $items['fees']) ?></td></tr><?php endif ?>
    <?php if ($items['own']): ?><tr><td>Your own items</td><td class="n"><?= rs((int) $items['own']) ?></td></tr>
    <tr><td>Their cost<?= $items['nocost'] ? ' <small>(' . (int) $items['nocost'] . ' pieces have no cost price set)</small>' : '' ?></td><td class="n">-<?= rs((int) $items['cost']) ?></td></tr>
    <tr class="sum"><td>Margin on your own items</td><td class="n"><?= rs((int) $items['own'] - (int) $items['cost']) ?></td></tr><?php endif ?>
    <tr><td>Cancelled</td><td class="n"><?= (int) ($lost['cancelled']['n'] ?? 0) ?>, <?= rs((int) ($lost['cancelled']['v'] ?? 0)) ?></td></tr>
    <tr><td>Returned</td><td class="n"><?= (int) ($lost['returned']['n'] ?? 0) ?>, <?= rs((int) ($lost['returned']['v'] ?? 0)) ?></td></tr>
    <tr><td>Refunds sent in these dates</td><td class="n"><?= rs($refunds) ?></td></tr>
  </tbody></table><p><small>Cost prices are today's, from each product. Margin is before courier, packing and payment costs.</small></p></div>
  <div class="top gap"><h2>By product</h2><a class="btn" href="<?= $url(['csv' => 'products']) ?>">Download</a></div>
  <?php if (!$products): ?><p class="none">No sales in these dates.</p><?php else: ?>
  <div class="scroll"><table><thead><tr><th>Product</th><th class="n">Pieces</th><th class="n">Sales</th><th class="n">Bargained</th><th class="n">Paid vs sticker</th></tr></thead><tbody><?php foreach ($products as $x): ?>
    <tr><td><?= $x['slug'] ? '<a class="go" href="/admin/product.php?id=' . h($x['slug']) . '">' . h($x['name']) . '</a>' : h($x['name']) ?></td><td class="n"><?= (int) $x['units'] ?></td><td class="n"><?= rs((int) $x['paid']) ?></td><td class="n"><?= $pct((int) $x['bargained'], (int) $x['lines']) ?></td><td class="n"><?= $pct((int) $x['paid'], (int) $x['sticker']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
  <div class="top gap"><h2>By day</h2><a class="btn" href="<?= $url(['csv' => 'days']) ?>">Download</a></div>
  <?php if (!$days): ?><p class="none">No sales in these dates.</p><?php else: ?>
  <div class="scroll"><table><thead><tr><th>Day</th><th class="n">Orders</th><th class="n">Pieces</th><th class="n">Sales</th></tr></thead><tbody><?php foreach ($days as $x): ?>
    <tr><td><?= date('D j M', strtotime($x['day'])) ?></td><td class="n"><?= (int) $x['orders'] ?></td><td class="n"><?= (int) $x['units'] ?></td><td class="n"><?= rs((int) $x['total']) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
</section>
<aside>
  <?php if ($sellers): ?><div class="card"><h2>Sellers</h2><ul class="log"><?php foreach ($sellers as $s): ?><li class="person"><a href="/admin/seller.php?id=<?= $s['id'] ?>"><?= h($s['name']) ?></a><span><?= rs((int) $s['sales']) ?><br><small>commission <?= rs((int) $s['fees']) ?></small></span></li><?php endforeach ?></ul></div><?php endif ?>
  <div class="card"><h2>Coupons</h2><?php if (!$coupons): ?><p>None used in these dates.</p><?php else: ?><ul class="log"><?php foreach ($coupons as $c): ?><li class="person"><b><?= h($c['coupon']) ?></b><span><?= (int) $c['n'] ?> used, -<?= rs((int) $c['off']) ?></span></li><?php endforeach ?></ul><?php endif ?></div>
  <div class="card"><h2>Top states</h2><?php if (!$states): ?><p>No sales yet.</p><?php else: ?><ul class="log"><?php foreach ($states as $s): ?><li class="person"><span><?= h($s['state']) ?></span><span><?= (int) $s['n'] ?>, <?= rs((int) $s['total']) ?></span></li><?php endforeach ?></ul><?php endif ?></div>
</aside>
</div>
<?php foot();
