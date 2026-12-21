<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('orders'); $sid = seller_of($u);
$status = isset(STATUSES[get('status')]) ? get('status') : ''; $find = get('q'); $page = max(1, (int) get('page', '1')); $per = 50;
$where = ['1']; $args = [];
if ($sid) { $where[] = 'o.seller_id = ?'; $args[] = $sid; }
if ($status !== '') { $where[] = 'o.status = ?'; $args[] = $status; }
if ($find !== '') { $like = '%' . addcslashes($find, '%_\\') . '%'; $where[] = "(o.ref LIKE ? ESCAPE '\\' OR o.name LIKE ? ESCAPE '\\' OR o.phone LIKE ? ESCAPE '\\' OR o.city LIKE ? ESCAPE '\\')"; array_push($args, $like, $like, $like, $like); }
$sql = ' WHERE ' . implode(' AND ', $where);

if (get('csv') === '1') {
    log_act($u, 'Downloaded orders' . ($status ? ' (' . STATUSES[$status] . ')' : '') . ($find !== '' ? " matching \"$find\"" : ''));
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Order', 'Placed', 'Status', 'Test', 'Name', 'Phone', 'Email', 'Address', 'Landmark', 'City', 'State', 'Pincode', 'Items', 'Subtotal', 'Coupon', 'Discount', 'Delivery', 'Total', 'Payment', 'Courier', 'Tracking', 'Seller', 'Refunded'], ',', '"', '');
    foreach (q(ORDER_ROW . $sql . ' ORDER BY o.id DESC', $args) as $o) {
        $row = [$o['ref'], when($o['created_at'], 'Y-m-d H:i'), STATUSES[$o['status']], $o['test'] ? 'yes' : '', $o['name'], $o['phone'], $o['email'], $o['line'], $o['landmark'], $o['city'], $o['state'], $o['pincode'], $o['what'], $o['subtotal'], $o['coupon'], $o['discount'], $o['delivery'], $o['total'], PAYMENTS[$o['payment']], $o['courier'], $o['tracking'], $o['seller'] ?? '', $o['refund'] ?: ''];
        // a cell starting with = + - @ would run as a formula in Excel
        fputcsv($f, array_map(fn($c) => preg_match('/^[=+\-@\t\r]/', (string) $c) ? "'" . $c : $c, $row), ',', '"', '');
    }
    exit;
}
$counts = q('SELECT status, COUNT(*) FROM orders' . ($sid ? ' WHERE seller_id = ?' : '') . ' GROUP BY status', $sid ? [$sid] : [])->fetchAll(PDO::FETCH_KEY_PAIR);
$total = (int) qv("SELECT COUNT(*) FROM orders o$sql", $args);
$rows = q(ORDER_ROW . $sql . ' ORDER BY o.id DESC LIMIT ' . $per . ' OFFSET ' . ($page - 1) * $per, $args)->fetchAll();
$url = fn(array $x) => '?' . h(http_build_query(array_filter(array_merge(['status' => $status, 'q' => $find], $x), fn($v) => $v !== '')));
head('Orders', 'orders', $u); ?>
<div class="top"><h1>Orders</h1><a class="btn" href="<?= $url(['csv' => '1']) ?>">Download for Excel</a></div>
<nav class="tabs"><a href="<?= $url(['status' => '']) ?>" <?= $status === '' ? 'aria-current="page"' : '' ?>>All <?= array_sum($counts) ?></a><?php foreach (STATUSES as $k => $v): ?>
  <a href="<?= $url(['status' => $k]) ?>" <?= $status === $k ? 'aria-current="page"' : '' ?>><?= $v ?> <?= $counts[$k] ?? 0 ?></a><?php endforeach ?></nav>
<form class="find"><input type="hidden" name="status" value="<?= h($status) ?>"><input type="search" name="q" value="<?= h($find) ?>" placeholder="Order number, name, phone or city" aria-label="Search orders"><button class="btn">Search</button></form>
<?php orders_table($rows);
if ($total > $per): ?><p class="pages"><?php if ($page > 1): ?><a href="<?= $url(['page' => $page - 1]) ?>">Newer</a><?php endif ?> Page <?= $page ?> of <?= ceil($total / $per) ?> <?php if ($page * $per < $total): ?><a href="<?= $url(['page' => $page + 1]) ?>">Older</a><?php endif ?></p><?php endif;
foot();
