<?php
require __DIR__ . '/../../app/admin.php';
$u = admin(); $sid = seller_of($u); daily();
$mine = $sid ? ' AND seller_id = ' . $sid : '';   // an integer from the database, safe to put in the SQL
$count = fn(string $w, array $a = []) => (int) qv("SELECT COUNT(*) FROM orders WHERE test = 0$mine AND $w", $a);
$day = gmdate('Y-m-d H:i:s', strtotime('today')); $month = gmdate('Y-m-d H:i:s', strtotime('first day of this month midnight'));
$money = can('money', $u) || $sid;
$sold = (int) qv('SELECT COALESCE(SUM(total), 0) FROM orders WHERE test = 0 AND ' . SOLD . "$mine AND created_at >= ?", [$month]);
$lowsql = 'SELECT p.slug, p.name, c.name colour, s.size, s.qty FROM stock s JOIN products p ON p.id = s.product_id JOIN colours c ON c.product_id = p.id AND c.ckey = s.ckey
    WHERE s.qty <= COALESCE(s.low_at, ?) AND p.active = 1' . ($sid ? " AND p.seller_id = $sid" : '') . ' ORDER BY s.qty, p.sort LIMIT 30';
$low = can('stock', $u) ? q($lowsql, [(int) setting('low_stock')])->fetchAll() : [];
head('Today', '', $u); ?>
<h1><?= $sid ? 'Hi, ' . h((string) qv('SELECT name FROM sellers WHERE id = ?', [$sid])) : 'Today' ?></h1>
<?php if (can('orders', $u)): ?>
<div class="nums">
  <a href="/admin/orders.php?status=new"><b><?= $count("status = 'new' AND NOT " . NOT_PAID) ?></b>to confirm</a>
  <a href="/admin/orders.php?status=confirmed"><b><?= $count("status = 'confirmed'") ?></b>to ship</a>
  <a href="/admin/orders.php"><b><?= $count('created_at >= ? AND NOT ' . NOT_PAID, [$day]) ?></b>orders today</a>
  <?php if ($money): ?><a href="<?= $sid ? '/admin/earnings.php' : '/admin/reports.php' ?>"><b><?= rs($sold) ?></b>sold this month</a><?php else: ?><a href="/admin/orders.php?status=shipped"><b><?= $count("status = 'shipped'") ?></b>on the way</a><?php endif ?>
</div>
<?php if ($r = $count("status = 'return_asked'")): ?><p class="flash warn"><?= $r ?> <?= $r === 1 ? 'customer wants' : 'customers want' ?> to return an order. <a href="/admin/orders.php?status=return_asked">See returns</a></p><?php endif ?>
<?php foreach (to_do() as $k => [$name, $sql]) if (!($sid && in_array($k, ['refund', 'pay'], true)) && ($c = (int) qv("SELECT COUNT(*) FROM orders o WHERE $sql" . ($sid ? " AND o.seller_id = $sid" : '')))): ?><p class="flash <?= $k === 'late' ? 'bad' : 'warn' ?>"><?= $c ?> <?= ['pay' => $c === 1 ? 'gift is waiting for payment' : 'gifts are waiting for payment', 'late' => $c === 1 ? 'order is late' : 'orders are late', 'swap' => $c === 1 ? 'exchange is ready to send' : 'exchanges are ready to send', 'refund' => $c === 1 ? 'refund to send' : 'refunds to send'][$k] ?>. <a href="/admin/orders.php?need=<?= $k ?>">Show</a></p><?php endif;
if (!$sid && ($h = (int) qv("SELECT COUNT(*) FROM tickets WHERE status = 'open' AND test = 0"))): ?><p class="flash warn"><?= $h ?> <?= $h === 1 ? 'person is' : 'people are' ?> waiting for an answer. <a href="/admin/help.php">Read and answer</a></p><?php endif ?>
<?php endif;
if (!$sid && can('live', $u) && ($n = (int) qv("SELECT COUNT(*) FROM visitors WHERE seen_at > datetime('now', '-2 minutes')"))): ?><p class="flash"><?= $n ?> <?= $n === 1 ? 'person is' : 'people are' ?> on the shop right now. <a href="/admin/live.php">Watch live</a></p><?php endif;
if (!$sid && can('marketing', $u) && ($w = (int) qv('SELECT COUNT(*) FROM waiting'))): ?><p class="flash"><?= $w ?> <?= $w === 1 ? 'person is' : 'people are' ?> waiting for the shop to open. <a href="/admin/waiting.php">See what they want</a></p><?php endif;
if (can('products', $u)):
    $pending = (int) qv("SELECT COUNT(*) FROM products WHERE review = 'pending'" . ($sid ? " AND seller_id = $sid" : ''));
    if ($pending): ?><p class="flash warn"><?= $pending ?> <?= $pending === 1 ? 'product is' : 'products are' ?> waiting for approval. <a href="/admin/products.php?show=pending"><?= $sid ? 'See them' : 'Check them' ?></a></p><?php endif;
    if (!$sid && ($apps = (int) qv("SELECT COUNT(*) FROM sellers WHERE status = 'applied'")) && can('sellers', $u)): ?><p class="flash"><?= $apps ?> <?= $apps === 1 ? 'maker has' : 'makers have' ?> applied to sell here. <a href="/admin/sellers.php?show=applied">Read the applications</a></p><?php endif;
    if (!$sid && ($samples = (int) qv('SELECT COUNT(*) FROM products WHERE sample = 1 AND active = 1'))): ?><p class="flash warn"><?= $samples ?> sample <?= $samples === 1 ? 'product is' : 'products are' ?> still showing in the shop. <a href="/admin/products.php">Replace or hide them</a> before you open.</p><?php endif;
    if (!$sid && ($rv = (int) qv("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"))): ?><p class="flash"><?= $rv ?> new <?= $rv === 1 ? 'review' : 'reviews' ?> to check. <a href="/admin/reviews.php">Read them</a></p><?php endif;
endif;
// what is left before opening day
if (!$sid && can('settings', $u) && setting('shop_open') !== '1'):
    $n = fn(string $sql) => (int) qv($sql); $live = $n('SELECT COUNT(*) FROM products WHERE active = 1'); $uncounted = 0;
    foreach (q('SELECT p.sizes, (SELECT COUNT(*) FROM colours c WHERE c.product_id = p.id) c, (SELECT COUNT(*) FROM stock s WHERE s.product_id = p.id) s FROM products p WHERE p.active = 1') as $r) if ($r['s'] < $r['c'] * max(1, count(json_decode($r['sizes'], true) ?: []))) $uncounted++;
    $todo = [
        ['Real products with real photos, no samples', $live > 0 && !$n('SELECT COUNT(*) FROM products WHERE sample = 1 AND active = 1'), 'products', '/admin/products.php'],
        ['Stock counted for every colour and size', $live > 0 && !$uncounted, 'stock', '/admin/inventory.php?show=off'],
        ['WhatsApp number for customers', setting('support_phone') !== '', 'settings', '/admin/settings.php'],
        ['An address for order emails', setting('notify_email') !== '', 'settings', '/admin/settings.php'],
        ['Business name, address and state for the bills', setting('business_name') !== '' && setting('business_address') !== '' && setting('business_state') !== '', 'settings', '/admin/settings.php'],
        ['Policies filled in, read and published', policies_live(), 'settings', '/admin/settings.php#policies'],
        ['One test order placed and delivered', $n("SELECT COUNT(*) FROM orders WHERE test = 1 AND status = 'delivered'") > 0, 'orders', '/admin/orders.php?kind=test'],
    ];
    if (setting('gstin') !== '') $todo[] = ['GST rate from your CA', setting('gst_rate') !== '', 'settings', '/admin/settings.php']; ?>
<h2>Before you open</h2><ul class="todo"><?php foreach ($todo as [$what, $ok, $area, $url]): ?><li class="<?= $ok ? 'ok' : '' ?>"><?= $ok ? h($what) . '<span class="sr"> (done)</span>' : go($area, $url, $what) ?></li><?php endforeach ?></ul>
<p class="links"><small>While the shop is closed, only a signed-in team member can order, and it counts as a test. Open it in <a href="/admin/settings.php">Settings</a>.</small></p>
<?php endif;
// what is selling today
$best = $money ? q('SELECT i.name, SUM(i.qty) units, SUM(i.unit_price * i.qty) paid FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.test = 0 AND o.' . SOLD . ($sid ? " AND o.seller_id = $sid" : '') . '
    AND o.created_at >= ? GROUP BY i.product_id, i.name ORDER BY units DESC, paid DESC, i.name LIMIT 5', [$day])->fetchAll() : [];
if ($best): ?><h2>Selling most today</h2><ul class="low"><?php foreach ($best as $b): ?>
  <li><?= h($b['name']) ?> <span class="dim"><?= rs((int) $b['paid']) ?></span> <b><?= (int) $b['units'] ?> sold</b></li><?php endforeach ?></ul><?= $sid ? '' : '<p class="links"><a href="/admin/reports.php?range=week">Best sellers for each day</a></p>' ?><?php endif;
if ($low): ?><h2>Running low</h2><ul class="low"><?php foreach ($low as $l): ?>
  <li><a href="/admin/inventory.php?q=<?= h(rawurlencode($l['name'])) ?>"><?= h($l['name']) ?></a> <?= h($l['colour'] . ($l['size'] !== '' ? ', ' . $l['size'] : '')) ?> <b><?= $l['qty'] ? $l['qty'] . ' left' : 'Sold out' ?></b></li><?php endforeach ?></ul><?php endif;
if (can('orders', $u)): ?><h2>Latest orders</h2>
<?php orders_table(q(ORDER_ROW . ($sid ? ' WHERE o.seller_id = ?' : '') . ' ORDER BY o.id DESC LIMIT 10', $sid ? [$sid] : [])->fetchAll()); endif;
foot();
