<?php
require __DIR__ . '/../../app/admin.php';
$u = admin();
$count = fn(string $w, array $a = []) => (int) qv("SELECT COUNT(*) FROM orders WHERE test = 0 AND $w", $a);
$day = gmdate('Y-m-d H:i:s', strtotime('today')); $month = gmdate('Y-m-d H:i:s', strtotime('first day of this month midnight'));
$sold = (int) qv("SELECT COALESCE(SUM(total), 0) FROM orders WHERE test = 0 AND status NOT IN ('cancelled', 'returned') AND created_at >= ?", [$month]);
$low = q('SELECT p.slug, p.name, c.name colour, s.size, s.qty FROM stock s JOIN products p ON p.id = s.product_id JOIN colours c ON c.product_id = p.id AND c.ckey = s.ckey WHERE s.qty <= 3 AND p.active = 1 ORDER BY s.qty, p.sort')->fetchAll();
$samples = (int) qv('SELECT COUNT(*) FROM products WHERE sample = 1 AND active = 1');
head('Today', '', $u); ?>
<h1>Today</h1>
<div class="nums">
  <a href="/admin/orders.php?status=new"><b><?= $count("status = 'new'") ?></b>to confirm</a>
  <a href="/admin/orders.php?status=confirmed"><b><?= $count("status = 'confirmed'") ?></b>to ship</a>
  <a href="/admin/orders.php"><b><?= $count('created_at >= ?', [$day]) ?></b>orders today</a>
  <a href="/admin/orders.php"><b><?= rs($sold) ?></b>sold this month</a>
</div>
<?php if ($w = (int) qv('SELECT COUNT(*) FROM waiting')): ?><p class="flash"><?= $w ?> <?= $w === 1 ? 'person is' : 'people are' ?> waiting for the shop to open. <a href="/admin/waiting.php">See what they want</a></p><?php endif ?>
<?php if ($samples): ?><p class="flash warn"><?= $samples ?> sample <?= $samples === 1 ? 'product is' : 'products are' ?> still showing in the shop. <a href="/admin/products.php">Replace or hide them</a> before you open.</p><?php endif ?>
<?php if ($low): ?><h2>Running low</h2><ul class="low"><?php foreach ($low as $l): ?>
  <li><a href="/admin/product.php?id=<?= h($l['slug']) ?>"><?= h($l['name']) ?></a> <?= h($l['colour'] . ($l['size'] !== '' ? ', ' . $l['size'] : '')) ?> <b><?= $l['qty'] ? $l['qty'] . ' left' : 'Sold out' ?></b></li><?php endforeach ?></ul><?php endif ?>
<h2>Latest orders</h2>
<?php orders_table(q(ORDER_ROW . ' ORDER BY o.id DESC LIMIT 10')->fetchAll()); foot();
