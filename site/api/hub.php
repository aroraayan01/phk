<?php
/* GET, for the shop panel only: this shop's numbers, orders, stock and visitors, as one admin login sees them.
   ?do=summary|orders|stock|live&as=<admin email>&t=<unix time>[&...], signed in the X-Hub-Sign header (app/hub.php).
   Read only. Whatever the panel shows, the login with that email could see here: Team's ticks apply. Seller logins get nothing. */
require __DIR__ . '/../../app/admin.php';
require __DIR__ . '/../../app/hub.php';
header('X-Robots-Tag: noindex');
if (hub_key() === null) json_out(['error' => 'Not found'], 404);
if (!hub_signed('api', (string) ($_SERVER['QUERY_STRING'] ?? ''), (string) ($_SERVER['HTTP_X_HUB_SIGN'] ?? ''), 300)) json_out(['error' => 'Not signed'], 401);

$u = q1("SELECT * FROM users WHERE email = ? AND disabled = 0 AND role IN ('owner', 'staff')", [get('as')]);
if (!$u) json_out(['error' => 'No team login with that email on this shop'], 403);
q("UPDATE users SET seen_at = datetime('now') WHERE id = ?", [$u['id']]);

$sees = ['orders' => can('orders', $u), 'stock' => can('stock', $u), 'live' => can('live', $u), 'money' => can('money', $u)];
$amount = fn(int $rupees) => ['minor' => $rupees * 100, 'cur' => 'INR', 'text' => rs($rupees)];
const HUB_TONE = ['new' => 'new', 'confirmed' => 'act', 'shipped' => 'way', 'delivered' => 'done', 'return_asked' => 'new', 'cancelled' => 'off', 'returned' => 'off'];
const HUB_GROUP = ['act' => "o.status IN ('new', 'confirmed', 'return_asked')", 'wait' => "o.payment = 'upi' AND o.paid_on = '' AND o.status = 'new'",
                   'way' => "o.status = 'shipped'", 'done' => "o.status IN ('delivered', 'cancelled', 'returned')"];
$low = (int) setting('low_stock');
$day = gmdate('Y-m-d H:i:s', strtotime('today'));

switch (get('do')) {
case 'summary':
    $n = fn(string $sql, array $a = []) => (int) qv($sql, $a);
    $todo = [];
    if ($sees['orders']) {
        $todo[] = ['To confirm', $n("SELECT COUNT(*) FROM orders WHERE status = 'new' AND test = 0"), '/admin/orders.php?status=new', true];
        $todo[] = ['To ship', $n("SELECT COUNT(*) FROM orders WHERE status = 'confirmed' AND test = 0"), '/admin/orders.php?status=confirmed', true];
        $todo[] = ['Returns asked', $n("SELECT COUNT(*) FROM orders WHERE status = 'return_asked' AND test = 0"), '/admin/orders.php?status=return_asked', true];
        foreach (to_do() as $k => [$label, $sql]) if ($k !== 'refund' || $sees['money']) $todo[] = [$label, $n("SELECT COUNT(*) FROM orders o WHERE $sql"), '/admin/orders.php?need=' . $k, true];
        $todo[] = ['Questions to answer', $n("SELECT COUNT(*) FROM tickets WHERE status = 'open' AND test = 0"), '/admin/help.php', true];
    }
    if (can('products', $u)) {
        $todo[] = ['Products to approve', $n("SELECT COUNT(*) FROM products WHERE review = 'pending'"), '/admin/products.php?show=pending', true];
        $todo[] = ['Reviews to check', $n("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"), '/admin/reviews.php', true];
    }
    if (can('sellers', $u)) $todo[] = ['Seller applications', $n("SELECT COUNT(*) FROM sellers WHERE status = 'applied'"), '/admin/sellers.php?show=applied', true];
    if (can('marketing', $u)) $todo[] = ['Waiting for the shop to open', $n('SELECT COUNT(*) FROM waiting'), '/admin/waiting.php', false];
    $out = ['open' => setting('shop_open') === '1', 'todo' => array_map(fn($t) => ['label' => $t[0], 'n' => $t[1], 'path' => $t[2], 'hot' => $t[3]], $todo)];
    if ($sees['orders']) $out['orders_today'] = $n('SELECT COUNT(*) FROM orders WHERE test = 0 AND created_at >= ?', [$day]);
    if ($sees['money']) {
        $sum = fn(string $from) => [$amount($n('SELECT COALESCE(SUM(total), 0) FROM orders WHERE test = 0 AND ' . SOLD . ' AND created_at >= ?', [$from]))];
        $out['sales'] = [['Today', $sum($day)], ['Last 7 days', $sum(gmdate('Y-m-d H:i:s', strtotime('-6 days midnight')))], ['This month', $sum(gmdate('Y-m-d H:i:s', strtotime('first day of this month midnight')))]];
        $out['sales_note'] = 'Ordered, not cancelled or returned';
    }
    if ($sees['stock']) {
        $out['low'] = $n('SELECT COUNT(*) FROM stock s JOIN products p ON p.id = s.product_id WHERE s.qty > 0 AND s.qty <= COALESCE(s.low_at, ?) AND p.active = 1', [$low]);
        $out['out'] = $n('SELECT COUNT(*) FROM stock s JOIN products p ON p.id = s.product_id WHERE s.qty = 0 AND p.active = 1');
    }
    if ($sees['live']) $out['live'] = $n("SELECT COUNT(*) FROM visitors WHERE seen_at > datetime('now', '-2 minutes')");
    break;

case 'orders':
    if (!$sees['orders']) json_out(['error' => 'This login cannot see orders'], 403);
    $where = []; $args = [];
    if (isset(HUB_GROUP[get('group')])) $where[] = HUB_GROUP[get('group')];
    if (get('tests') !== '1') $where[] = 'o.test = 0';
    if (($s = get('q')) !== '') { $where[] = '(o.ref LIKE ? OR o.name LIKE ? OR o.phone LIKE ? OR o.city LIKE ? OR o.pincode LIKE ?)'; array_push($args, ...array_fill(0, 5, '%' . $s . '%')); }
    $limit = max(1, min(300, (int) get('limit', '100')));
    $rows = q(ORDER_ROW . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY o.id DESC LIMIT $limit", $args)->fetchAll();
    $out = ['orders' => array_map(fn($o) => ['ref' => $o['ref'], 'at' => strtotime($o['created_at'] . ' UTC'), 'when' => when($o['created_at']), 'name' => $o['name'] . ($o['gift'] ? ' (gift for ' . $o['gift_name'] . ')' : ''),
        'place' => trim($o['city'] . ' ' . $o['pincode']), 'what' => (string) $o['what'] . ($o['seller'] ? ' (seller: ' . $o['seller'] . ')' : ''),
        'total' => $amount((int) $o['total']), 'status' => $o['status'], 'label' => (gift_unpaid($o) && $o['status'] === 'new' ? 'Gift, not paid yet' : STATUSES[$o['status']] ?? $o['status']),
        'tone' => HUB_TONE[$o['status']] ?? 'off', 'test' => (bool) $o['test'], 'path' => '/admin/order.php?ref=' . rawurlencode($o['ref'])], $rows), 'more' => count($rows) === $limit];
    break;

case 'stock':
    if (!$sees['stock']) json_out(['error' => 'This login cannot see stock'], 403);
    $rows = q('SELECT p.name, c.name colour, s.size, s.sku, s.qty, s.low_at FROM stock s JOIN products p ON p.id = s.product_id JOIN colours c ON c.product_id = p.id AND c.ckey = s.ckey
               WHERE s.qty <= COALESCE(s.low_at, ?) AND p.active = 1 ORDER BY s.qty, p.sort, p.name LIMIT 300', [$low])->fetchAll();
    $out = ['items' => array_map(fn($r) => ['name' => $r['name'], 'variant' => trim($r['colour'] . ($r['size'] !== '' ? ', size ' . $r['size'] : '') . ($r['sku'] !== '' ? ', SKU ' . $r['sku'] : '')), 'qty' => (int) $r['qty'],
        'low_at' => $r['low_at'] !== null ? (int) $r['low_at'] : $low, 'path' => '/admin/inventory.php?q=' . rawurlencode($r['name'])], $rows), 'counted' => (int) qv('SELECT COALESCE(SUM(qty), 0) FROM stock')];
    break;

case 'live':
    if (!$sees['live']) json_out(['error' => 'This login cannot see visitors'], 403);
    $names = q('SELECT slug, name FROM products')->fetchAll(PDO::FETCH_KEY_PAIR);
    $where = ['home' => 'Home page', 'checkout' => 'Checkout', 'order' => 'Their order page', 'policy' => 'A policy page', 'category' => 'A category', 'sell' => 'Sell with us', 'help' => 'Help page', 'account' => 'Their account', 'liked' => 'Their liked list'];
    $rows = q("SELECT * FROM visitors WHERE seen_at > datetime('now', '-2 minutes') ORDER BY bag_value DESC, seen_at DESC LIMIT 100")->fetchAll();
    $out = ['now' => count($rows), 'people' => array_map(fn($v) => ['page' => $v['product'] !== '' ? 'Product: ' . ($names[$v['product']] ?? $v['product']) : ($where[$v['page']] ?? ($v['page'] ?: 'A page')),
        'bag' => (int) $v['bag'], 'bag_value' => $v['bag'] ? rs((int) $v['bag_value']) : '', 'checkout' => (bool) $v['checkout'], 'source' => $v['source'], 'device' => $v['device'],
        'since' => max(0, (int) round((time() - strtotime($v['first_at'] . ' UTC')) / 60)), 'extra' => $v['haggles'] ? 'Bargained ' . (int) $v['haggles'] . ((int) $v['haggles'] === 1 ? ' time' : ' times') : ''], $rows),
        'today' => (int) qv('SELECT COUNT(*) FROM visitors WHERE day = ?', [date('Y-m-d')])];
    break;

default: json_out(['error' => 'Unknown request'], 400);
}

json_out($out + ['store' => ['name' => 'Pagal Hai Kya', 'tz' => 'IST', 'now' => date('j M, g:i a')],
                 'me' => ['name' => $u['name'], 'level' => $u['role'] === 'owner' ? 'Owner' : 'Staff', 'read_only' => false], 'sees' => $sees]);
