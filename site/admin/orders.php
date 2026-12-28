<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('orders'); $sid = seller_of($u);
$status = isset(STATUSES[get('status')]) ? get('status') : ''; $find = get('q'); $page = max(1, (int) get('page', '1')); $per = 50;
$where = ['1']; $args = [];
if ($sid) { $where[] = 'o.seller_id = ?'; $args[] = $sid; }
[$pick, $from, $to] = day_range('all');
if ($from !== '') { $where[] = ist('o.created_at') . ' BETWEEN ? AND ?'; array_push($args, $from, $to); }
$sellers = $sid ? [] : q("SELECT id, name FROM sellers WHERE status <> 'applied' ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_KEY_PAIR);
$seller = !$sid && (get('seller') === 'own' || isset($sellers[(int) get('seller')])) ? get('seller') : '';
if ($seller === 'own') $where[] = 'o.seller_id IS NULL'; elseif ($seller !== '') { $where[] = 'o.seller_id = ?'; $args[] = (int) $seller; }
$state = in_array(get('state'), STATES, true) ? get('state') : ''; if ($state !== '') { $where[] = 'o.state = ?'; $args[] = $state; }
$kinds = ['real' => 'Real orders', 'test' => 'Test orders']; $kind = isset($kinds[get('kind')]) ? get('kind') : ''; if ($kind !== '') $where[] = 'o.test = ' . ($kind === 'test' ? 1 : 0);
$needs = to_do(); if ($sid) unset($needs['refund'], $needs['pay']); $need = isset($needs[get('need')]) ? get('need') : ''; if ($need !== '') $where[] = '(' . $needs[$need][1] . ')';
$prods = q('SELECT id, name FROM products' . ($sid ? ' WHERE seller_id = ?' : '') . ' ORDER BY name COLLATE NOCASE', $sid ? [$sid] : [])->fetchAll(PDO::FETCH_KEY_PAIR);
$product = isset($prods[(int) get('product')]) ? get('product') : ''; if ($product !== '') { $where[] = 'EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id AND i.product_id = ?)'; $args[] = (int) $product; }
if ($find !== '') { $like = '%' . addcslashes($find, '%_\\') . '%'; $where[] = "(o.ref LIKE ? ESCAPE '\\' OR o.name LIKE ? ESCAPE '\\' OR o.phone LIKE ? ESCAPE '\\' OR o.gift_name LIKE ? ESCAPE '\\' OR o.gift_phone LIKE ? ESCAPE '\\' OR o.city LIKE ? ESCAPE '\\' OR o.pincode LIKE ? ESCAPE '\\' OR o.coupon LIKE ? ESCAPE '\\')"; array_push($args, ...array_fill(0, 8, $like)); }
// the numbers on the tabs follow the other filters, so they are counted before the status is added
$counts = q('SELECT o.status, COUNT(*) FROM orders o WHERE ' . implode(' AND ', $where) . ' GROUP BY o.status', $args)->fetchAll(PDO::FETCH_KEY_PAIR);
if ($status !== '') { $where[] = 'o.status = ?'; $args[] = $status; }
$sql = ' WHERE ' . implode(' AND ', $where);

if (get('csv') === '1') {
    log_act($u, 'Downloaded orders' . ($status ? ' (' . STATUSES[$status] . ')' : '') . ($find !== '' ? " matching \"$find\"" : '') . ($from !== '' ? ", $from to $to" : ''));
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Order', 'Placed', 'Status', 'Test', 'Name', 'Phone', ...($sid ? [] : ['Email']), 'Address', 'Landmark', 'City', 'State', 'Pincode', 'Items', 'Subtotal', 'Coupon', 'Discount', 'Delivery', 'Gift packing', 'Total', 'Payment', 'Paid on', 'Courier', 'Tracking', 'Seller', 'Refunded', 'Gift for', 'Their phone', 'Card says'], ',', '"', '');
    foreach (q(ORDER_ROW . $sql . ' ORDER BY o.id DESC', $args) as $o) {
        $row = [$o['ref'], when($o['created_at'], 'Y-m-d H:i'), STATUSES[$o['status']], $o['test'] ? 'yes' : '', ...($sid && $o['gift'] ? ['', ''] : [$o['name'], $o['phone']]), ...($sid ? [] : [$o['email']]), $o['line'], $o['landmark'], $o['city'], $o['state'], $o['pincode'], $o['what'], $o['subtotal'], $o['coupon'], $o['discount'], $o['delivery'], $o['gift_fee'], $o['total'], PAYMENTS[$o['payment']], $o['paid_on'], $o['courier'], $o['tracking'], $o['seller'] ?? '', $o['refund'] ?: '', $o['gift_name'], $o['gift_phone'], $o['gift_note']];
        // a cell starting with = + - @ would run as a formula in Excel
        fputcsv($f, array_map(fn($c) => preg_match('/^[=+\-@\t\r]/', (string) $c) ? "'" . $c : $c, $row), ',', '"', '');
    }
    exit;
}
$total = (int) qv("SELECT COUNT(*) FROM orders o$sql", $args);
$worth = can('money', $u) || $sid ? (int) qv("SELECT COALESCE(SUM(o.total), 0) FROM orders o$sql AND o.test = 0 AND o." . SOLD, $args) : null;
$rows = q(ORDER_ROW . $sql . ' ORDER BY o.id DESC LIMIT ' . $per . ' OFFSET ' . ($page - 1) * $per, $args)->fetchAll();
$dates = $pick === 'all' ? [] : ($pick !== '' ? ['range' => $pick] : ['from' => $from, 'to' => $to]);
$filters = array_filter(['q' => $find, 'product' => $product, 'seller' => $seller, 'state' => $state, 'kind' => $kind, 'need' => $need] + $dates, fn($v) => $v !== '');
$url = fn(array $x) => '?' . h(http_build_query(array_filter(array_merge(['status' => $status], $filters, $x), fn($v) => $v !== '')));
head('Orders', 'orders', $u); ?>
<div class="top"><h1>Orders</h1><a class="btn" href="<?= $url(['csv' => '1']) ?>">Download for Excel</a></div>
<nav class="tabs"><a href="<?= $url(['status' => '']) ?>" <?= $status === '' ? 'aria-current="page"' : '' ?>>All <?= array_sum($counts) ?></a><?php foreach (STATUSES as $k => $v): ?>
  <a href="<?= $url(['status' => $k]) ?>" <?= $status === $k ? 'aria-current="page"' : '' ?>><?= $v ?> <?= $counts[$k] ?? 0 ?></a><?php endforeach ?></nav>
<form class="filters"><input type="hidden" name="status" value="<?= h($status) ?>">
  <label class="f"><span>Search</span><input type="search" name="q" value="<?= h($find) ?>" placeholder="Order, name, phone, city"></label>
  <label class="f"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label><label class="f"><span>To</span><input type="date" name="to" value="<?= h($to) ?>"></label>
  <?= choose('Product', 'product', $prods, $product, 'All'), $sellers ? choose('Sold by', 'seller', ['own' => 'The shop itself'] + $sellers, $seller, 'Everyone') : '', choose('State', 'state', array_combine(STATES, STATES), $state, 'All of India'), $sid ? '' : choose('Kind', 'kind', $kinds, $kind, 'Real and test'), choose('Needs you', 'need', array_map(fn($n) => $n[0], $needs), $need, 'Any') ?>
  <div class="row"><button class="btn">Show</button><?php if ($filters): ?><a class="link" href="?<?= h(http_build_query(array_filter(['status' => $status]))) ?>">Clear filters</a><?php endif ?></div></form>
<?php if ($filters): ?><p><b><?= $total ?></b> <?= $total === 1 ? 'order' : 'orders' ?><?= $worth !== null ? ', <b>' . rs($worth) . '</b> without test, cancelled and returned ones' : '' ?>.</p><?php endif ?>
<?php orders_table($rows);
if ($total > $per): ?><p class="pages"><?php if ($page > 1): ?><a href="<?= $url(['page' => $page - 1]) ?>">Newer</a><?php endif ?> Page <?= $page ?> of <?= ceil($total / $per) ?> <?php if ($page * $per < $total): ?><a href="<?= $url(['page' => $page + 1]) ?>">Older</a><?php endif ?></p><?php endif;
foot();
