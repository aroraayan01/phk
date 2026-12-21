<?php
/* Customers: everyone who ordered, one row per mobile number. Test orders are left out. */
require __DIR__ . '/../../app/admin.php';
$u = admin('customers');
$find = get('q'); $sort = in_array(get('sort'), ['spent', 'orders'], true) ? get('sort') : 'last'; $page = max(1, (int) get('page', '1')); $per = 100;
$having = ''; $args = [];
if ($find !== '') { $like = '%' . addcslashes($find, '%_\\') . '%'; $having = " HAVING phone LIKE ? ESCAPE '\\' OR name LIKE ? ESCAPE '\\' OR city LIKE ? ESCAPE '\\'"; $args = [$like, $like, $like]; }
$sql = "SELECT phone, (SELECT name FROM orders x WHERE x.phone = o.phone AND x.test = 0 ORDER BY id DESC LIMIT 1) name, (SELECT city || ', ' || state FROM orders x WHERE x.phone = o.phone AND x.test = 0 ORDER BY id DESC LIMIT 1) city,
    (SELECT email FROM orders x WHERE x.phone = o.phone AND x.test = 0 AND email <> '' ORDER BY id DESC LIMIT 1) email,
    COUNT(DISTINCT CASE basket WHEN '' THEN 'o' || id ELSE basket END) orders, SUM(CASE WHEN status IN ('delivered', 'return_asked') THEN total ELSE 0 END) spent,
    SUM(status = 'cancelled') cancelled, SUM(status = 'returned') returned, MIN(created_at) first, MAX(created_at) last
    FROM orders o WHERE test = 0 GROUP BY phone$having";
$order = ['last' => 'last DESC', 'spent' => 'spent DESC', 'orders' => 'orders DESC, last DESC'][$sort];
if (get('csv') === '1') {
    log_act($u, 'Downloaded the customer list');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="customers-' . date('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF"); fputcsv($f, ['Name', 'Phone', 'Email', 'City', 'Orders', 'Spent (delivered)', 'Cancelled', 'Returned', 'First order', 'Last order'], ',', '"', '');
    foreach (q("$sql ORDER BY $order", $args) as $c) fputcsv($f, array_map(fn($x) => preg_match('/^[=+\-@\t\r]/', (string) $x) ? "'" . $x : $x, [$c['name'], '+91 ' . $c['phone'], $c['email'], $c['city'], $c['orders'], $c['spent'], $c['cancelled'], $c['returned'], when($c['first'], 'Y-m-d'), when($c['last'], 'Y-m-d')]), ',', '"', '');
    exit;
}
$total = (int) qv("SELECT COUNT(*) FROM ($sql)", $args);
$rows = q("$sql ORDER BY $order LIMIT $per OFFSET " . ($page - 1) * $per, $args)->fetchAll();
$repeat = (int) qv("SELECT COUNT(*) FROM (SELECT phone FROM orders WHERE test = 0 AND status <> 'cancelled' GROUP BY phone HAVING COUNT(DISTINCT CASE basket WHEN '' THEN 'o' || id ELSE basket END) > 1)");
$url = fn(array $x) => '?' . h(http_build_query(array_filter(array_merge(['q' => $find, 'sort' => $sort === 'last' ? '' : $sort], $x), fn($v) => $v !== '')));
head('Customers', 'customers', $u); ?>
<div class="top"><h1>Customers</h1><a class="btn" href="<?= $url(['csv' => '1']) ?>">Download for Excel</a></div>
<p><?= $total ?> <?= $total === 1 ? 'customer' : 'customers' ?><?= $find === '' && $repeat ? ", $repeat came back for more" : '' ?>. One row per mobile number. Anyone who cancelled or sent things back more than once is marked, so you can call before you ship cash on delivery.</p>
<form class="find"><input type="hidden" name="sort" value="<?= h($sort === 'last' ? '' : $sort) ?>"><input type="search" name="q" value="<?= h($find) ?>" placeholder="Name, phone or city" aria-label="Search customers"><button class="btn">Search</button></form>
<nav class="tabs"><a href="<?= $url(['sort' => '']) ?>" <?= $sort === 'last' ? 'aria-current="page"' : '' ?>>Latest</a><a href="<?= $url(['sort' => 'spent']) ?>" <?= $sort === 'spent' ? 'aria-current="page"' : '' ?>>Spent most</a><a href="<?= $url(['sort' => 'orders']) ?>" <?= $sort === 'orders' ? 'aria-current="page"' : '' ?>>Most orders</a></nav>
<?php if (!$rows): ?><p class="none">No customers yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Customer</th><th class="n">Orders</th><th class="n">Spent</th><th>Last order</th></tr></thead><tbody><?php foreach ($rows as $c): $risk = $c['cancelled'] + $c['returned'] >= 2; ?>
  <tr><td><?= can('orders', $u) ? '<a class="go" href="/admin/orders.php?q=' . h($c['phone']) . '">' . h($c['name']) . '</a>' : '<b>' . h($c['name']) . '</b>' ?><?= $risk ? ' <span class="pill cancelled">' . ($c['cancelled'] + $c['returned']) . ' cancelled or returned</span>' : '' ?>
      <br><small>+91 <?= h($c['phone']) ?> · <?= h($c['city']) ?><?= $c['email'] ? ' · ' . h($c['email']) : '' ?></small></td>
    <td class="n"><?= (int) $c['orders'] ?></td><td class="n"><?= rs((int) $c['spent']) ?></td><td><small><?= when($c['last'], 'j M Y') ?></small></td></tr><?php endforeach ?></tbody></table></div>
<?php endif;
if ($total > $per): ?><p class="pages"><?php if ($page > 1): ?><a href="<?= $url(['page' => $page - 1]) ?>">Back</a><?php endif ?> Page <?= $page ?> of <?= ceil($total / $per) ?> <?php if ($page * $per < $total): ?><a href="<?= $url(['page' => $page + 1]) ?>">Next</a><?php endif ?></p><?php endif;
foot();
