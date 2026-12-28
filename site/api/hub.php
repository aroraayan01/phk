<?php
/* For the shop panel only (app/hub.php has the key and the signature).
   GET  ?do=summary|orders|order|stock|report|customers|inbox|live&as=<team email>&t=<unix time>[&...]   reads
   POST ?do=move|note|stock&as=&t=&n=<once>, JSON body                                                  changes
   Signed in X-Hub-Sign: the query string, and for a POST a newline and the body. A POST works once.
   The shop answers as its own team login with that email (Team's ticks apply; sellers get nothing), and every change
   goes through the same functions as the admin's own pages (order_move, stock_move). */
require __DIR__ . '/../../app/admin.php';
require __DIR__ . '/../../app/hub.php';
header('X-Robots-Tag: noindex');
if (hub_key() === null) json_out(['error' => 'Not found'], 404);
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$body = $isPost ? (string) file_get_contents('php://input', false, null, 0, 200000) : '';
if (!hub_signed('api', (string) ($_SERVER['QUERY_STRING'] ?? '') . ($isPost ? "\n" . $body : ''), (string) ($_SERVER['HTTP_X_HUB_SIGN'] ?? ''), 300)) json_out(['error' => 'Not signed'], 401);
if ($isPost && !hub_once(get('n'))) json_out(['error' => 'That was already done'], 409);
$in = $isPost ? (json_decode($body, true) ?: []) : [];
$v = fn(string $k, string $d = '') => isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : $d;

$u = q1("SELECT * FROM users WHERE email = ? AND disabled = 0 AND role IN ('owner', 'staff')", [get('as')]);
if (!$u) json_out(['error' => 'No team login with that email on this shop'], 403);
q("UPDATE users SET seen_at = datetime('now') WHERE id = ?", [$u['id']]);

$sees = ['orders' => can('orders', $u), 'stock' => can('stock', $u), 'live' => can('live', $u), 'money' => can('money', $u), 'customers' => can('customers', $u)];
$need = function (string $what) use ($sees) { if (!($sees[$what] ?? false)) json_out(['error' => 'This login cannot see ' . $what], 403); };
$amount = fn(int $rupees) => ['minor' => $rupees * 100, 'cur' => 'INR', 'text' => rs($rupees)];
$img = fn(?string $p) => $p ? 'https://pagalhaikya.com/' . ltrim($p, '/') : '';
const HUB_TONE = ['new' => 'new', 'confirmed' => 'act', 'shipped' => 'way', 'delivered' => 'done', 'return_asked' => 'new', 'cancelled' => 'off', 'returned' => 'off'];
const HUB_GROUP = ['act' => "o.status IN ('new', 'confirmed', 'return_asked') AND NOT " . NOT_PAID, 'wait' => "o.payment IN ('upi', 'online') AND o.paid_on = '' AND o.status = 'new'",
                   'way' => "o.status = 'shipped'", 'done' => "o.status IN ('delivered', 'cancelled', 'returned')"];
$low = (int) setting('low_stock');
$day = fn(string $s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) ? $s : '';
$utc = fn(string $d) => gmdate('Y-m-d H:i:s', strtotime($d . ' 00:00:00'));   // start of an India day, in UTC
$order = function (string $ref) { $o = q1('SELECT * FROM orders WHERE ref = ?', [strtoupper($ref)]); return $o ?: json_out(['error' => 'No order ' . $ref], 404); };
$today = gmdate('Y-m-d H:i:s', strtotime('today'));

switch (get('do')) {
case 'summary':
    $n = fn(string $sql, array $a = []) => (int) qv($sql, $a);
    $todo = [];
    if ($sees['orders']) {
        $todo[] = ['To confirm', $n("SELECT COUNT(*) FROM orders WHERE status = 'new' AND test = 0 AND NOT " . NOT_PAID), '/admin/orders.php?status=new', true];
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
    if ($sees['orders']) $out['orders_today'] = $n('SELECT COUNT(*) FROM orders WHERE test = 0 AND created_at >= ? AND NOT ' . NOT_PAID, [$today]);
    if ($sees['money']) {
        $sum = fn(string $from) => [$amount($n('SELECT COALESCE(SUM(total), 0) FROM orders WHERE test = 0 AND ' . SOLD . ' AND created_at >= ?', [$from]))];
        $out['sales'] = [['Today', $sum($today)], ['Last 7 days', $sum($utc(date('Y-m-d', strtotime('-6 days'))))], ['This month', $sum($utc(date('Y-m-01')))]];
        $out['sales_note'] = 'Ordered, not cancelled or returned';
        $days = []; for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = ['orders' => 0, 'minor' => 0];
        foreach (q('SELECT ' . ist('created_at') . ' d, COUNT(*) n, SUM(total) v FROM orders WHERE test = 0 AND ' . SOLD . ' AND created_at >= ? GROUP BY d', [$utc(array_key_first($days))]) as $r)
            if (isset($days[$r['d']])) $days[$r['d']] = ['orders' => (int) $r['n'], 'minor' => (int) $r['v'] * 100];
        $out['days'] = ['cur' => 'INR', 'rows' => array_map(fn($d, $r) => ['day' => $d] + $r, array_keys($days), $days)];
    }
    if ($sees['stock']) {
        $out['low'] = $n('SELECT COUNT(*) FROM stock s JOIN products p ON p.id = s.product_id WHERE s.qty > 0 AND s.qty <= COALESCE(s.low_at, ?) AND p.active = 1', [$low]);
        $out['out'] = $n('SELECT COUNT(*) FROM stock s JOIN products p ON p.id = s.product_id WHERE s.qty = 0 AND p.active = 1');
    }
    if ($sees['live']) $out['live'] = $n("SELECT COUNT(*) FROM visitors WHERE seen_at > datetime('now', '-2 minutes')");
    if ($sees['orders']) $out['asked'] = $n("SELECT COUNT(*) FROM tickets WHERE status = 'open' AND test = 0") + $n("SELECT COUNT(*) FROM orders WHERE status = 'return_asked' AND test = 0");
    break;

case 'orders':
    $need('orders');
    $where = []; $args = [];
    if (isset(HUB_GROUP[get('group')])) $where[] = HUB_GROUP[get('group')];
    if (get('tests') !== '1') $where[] = 'o.test = 0';
    if (($s = get('q')) !== '') { $where[] = '(o.ref LIKE ? OR o.name LIKE ? OR o.phone LIKE ? OR o.city LIKE ? OR o.pincode LIKE ?)'; array_push($args, ...array_fill(0, 5, '%' . $s . '%')); }
    if ($f = $day(get('from'))) { $where[] = 'o.created_at >= ?'; $args[] = $utc($f); }
    if ($t = $day(get('to'))) { $where[] = 'o.created_at < ?'; $args[] = $utc(date('Y-m-d', strtotime($t . ' +1 day'))); }
    $limit = max(1, min(300, (int) get('limit', '100')));
    $rows = q(ORDER_ROW . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY o.id DESC LIMIT $limit", $args)->fetchAll();
    $out = ['orders' => array_map(fn($o) => ['ref' => $o['ref'], 'at' => strtotime($o['created_at'] . ' UTC'), 'when' => when($o['created_at']), 'name' => $o['name'] . ($o['gift'] ? ' (gift for ' . $o['gift_name'] . ')' : ''),
        'place' => trim($o['city'] . ' ' . $o['pincode']), 'what' => (string) $o['what'] . ($o['seller'] ? ' (seller: ' . $o['seller'] . ')' : ''),
        'total' => $amount((int) $o['total']), 'status' => $o['status'], 'label' => (unpaid($o) && $o['status'] === 'new' ? ($o['payment'] === 'online' ? 'Not paid yet' : 'Gift, not paid yet') : STATUSES[$o['status']] ?? $o['status']),
        'tone' => HUB_TONE[$o['status']] ?? 'off', 'test' => (bool) $o['test'], 'path' => '/admin/order.php?ref=' . rawurlencode($o['ref'])], $rows), 'more' => count($rows) === $limit];
    break;

case 'order':
    $need('orders');
    $o = $order(get('ref')); $id = (int) $o['id']; $gift = (bool) $o['gift'];
    $items = q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetchAll();
    $totals = [['Items at the price agreed', rs((int) $o['subtotal'])]];
    if ($o['discount']) $totals[] = ['Coupon ' . $o['coupon'], '-' . rs((int) $o['discount'])];
    $totals[] = ['Delivery', $o['delivery'] ? rs((int) $o['delivery']) : 'Free'];
    if ($o['gift_fee']) $totals[] = ['Gift packing', rs((int) $o['gift_fee'])];
    $totals[] = [$o['payment'] === 'cod' ? 'Collect in cash' : 'Total', rs((int) $o['total']), true];
    if ($o['refund']) $totals[] = ['Refunded on ' . date('j M Y', strtotime($o['refunded_on'])), rs((int) $o['refund'])];
    $moves = [];
    foreach (MOVES[$o['status']] as $to) {
        if ($to === 'return_asked') continue;   // choosing which pieces come back happens in the shop's admin
        if (is_back($o['status'], $to)) { $moves[] = ['to' => $to, 'label' => 'Move back to ' . strtolower(STATUSES[$to]), 'kind' => 'back', 'fields' => [], 'confirm' => '']; continue; }
        $f = match ($to) { 'shipped' => ['courier' => $o['courier'], 'tracking' => $o['tracking'], 'eta' => $o['eta'] >= date('Y-m-d') ? $o['eta'] : '', 'track_url' => $o['track_url']],
                           'returned' => ['restock' => $o['return_reason'] !== 'damaged'], 'cancelled' => ['why' => ''], default => [] };
        $refuse = $to === 'delivered' && $o['status'] === 'return_asked';
        $moves[] = ['to' => $to, 'label' => $refuse ? 'Refuse the return' : MARK[$to], 'kind' => in_array($to, ['cancelled', 'returned'], true) || $refuse ? 'danger' : 'main',
            'fields' => $refuse ? ['why' => '', 'why_needed' => true] : $f, 'confirm' => in_array($to, ['cancelled', 'returned'], true) ? MARK[$to] . '?' : ''];
    }
    $notices = [];
    if ($o['test']) $notices[] = ['warn', 'Test order: placed while the shop was closed or by the team. Left out of reports.'];
    if ($o['payment'] === 'online' && unpaid($o) && $o['status'] === 'new') $notices[] = ['warn', 'Waiting for ' . rs(gift_due($o)) . ' to be paid online. If it is not paid by ' . date('g:i a', pay_until($o)) . ', it cancels itself.'];
    if (gift_unpaid($o) && $o['status'] === 'new') $notices[] = ['warn', 'Gift: waiting for ' . rs(gift_due($o)) . ' by UPI before it can be confirmed. Record the payment in the Pagal Hai Kya admin.'];
    if ($o['status'] === 'return_asked') $notices[] = ['warn', 'The customer wants to return it' . ($o['return_reason'] !== '' ? ': ' . (RETURN_WHY[$o['return_reason']] ?? $o['return_reason']) : '') . ($o['want'] === 'exchange' ? ', and wants an exchange' : '') . '.'];
    if (in_array($o['status'], ['delivered'], true)) $notices[] = ['info', 'If the customer wants to return it, start the return in the Pagal Hai Kya admin: it asks which pieces are coming back.'];
    if (can_refund($o) && !$o['refund'] && $sees['money']) $notices[] = ['warn', 'Refund due: ' . rs(refund_due($o)) . ($o['refund_to'] !== '' ? ' to UPI ' . $o['refund_to'] : ', no UPI ID given yet') . '. Record it in the Pagal Hai Kya admin.'];
    $for = $gift ? ['name' => $o['gift_name'], 'phone' => $o['gift_phone']] : ['name' => $o['name'], 'phone' => $o['phone']];
    $out = ['order' => ['ref' => $o['ref'], 'status' => $o['status'], 'label' => STATUSES[$o['status']], 'tone' => HUB_TONE[$o['status']], 'when' => when($o['created_at']), 'test' => (bool) $o['test'],
        'where' => $o['seller_id'] ? 'Shipped by seller ' . qv('SELECT name FROM sellers WHERE id = ?', [$o['seller_id']]) : 'Pagal Hai Kya', 'payment' => PAYMENTS[$o['payment']] ?? $o['payment'],
        'items' => array_map(fn($i) => ['name' => $i['name'] . ' ' . $i['what'], 'detail' => trim($i['colour'] . ($i['size'] !== '' ? ', size ' . $i['size'] : '') . ($i['unit_price'] < $i['list_price'] ? ' · bargained from ' . rs((int) $i['list_price']) : '')),
            'qty' => (int) $i['qty'], 'each' => rs((int) $i['unit_price']), 'total' => rs((int) $i['unit_price'] * (int) $i['qty']), 'img' => $img($i['img'])], $items),
        'totals' => $totals,
        'customer' => ['name' => $for['name'] . ($gift ? ' (gets the gift)' : ''), 'phone' => $for['phone'], 'tel' => '+91' . $for['phone'], 'whatsapp' => 'https://wa.me/91' . $for['phone'] . '?text=' . rawurlencode(wa_text($o)), 'email' => $o['email'],
            'address' => array_values(array_filter([$o['line'] . ($o['landmark'] !== '' ? ', near ' . $o['landmark'] : ''), $o['city'] . ', ' . $o['state'] . ' ' . $o['pincode']])),
            'bought_by' => $gift ? $o['name'] . ', ' . $o['phone'] : '', 'gift_note' => $gift ? $o['gift_note'] : '', 'past' => (int) qv('SELECT COUNT(*) FROM orders WHERE phone = ? AND id <> ? AND test = 0', [$o['phone'], $id])],
        'shipping' => array_values(array_filter([$o['courier'], $o['tracking'] !== '' ? 'Tracking ' . $o['tracking'] : '', $o['eta'] !== '' ? 'Should arrive by ' . date('j M', strtotime($o['eta'])) : ''])),
        'note' => $o['note'], 'notices' => $notices, 'moves' => $moves, 'can_email' => false, 'message_hint' => 'The customer sees this on their order page, and gets an email when it moves forward.',
        'events' => array_map(fn($e) => ['when' => when($e['at']), 'label' => $e['kind'] === 'paid' ? 'Payment recorded' : ($e['kind'] === 'note' ? 'Note' : (STATUSES[$e['status']] ?? $e['status'])), 'note' => $e['note'], 'by' => $e['by_who']],
            q('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC', [$id])->fetchAll()),
        'links' => [['Invoice', '/admin/invoice.php?ref=' . rawurlencode($o['ref'])], ['Packing slip, refund, payment, return, address and the rest', '/admin/order.php?ref=' . rawurlencode($o['ref'])]],
        'path' => '/admin/order.php?ref=' . rawurlencode($o['ref'])]];
    break;

case 'move':
    $need('orders');
    $o = $order($v('ref')); $to = $v('to');
    if ($v('was') !== '' && $v('was') !== $o['status']) json_out(['error' => "{$o['ref']} has moved on since you opened it. Look again."], 409);
    if ($to === 'return_asked') json_out(['error' => 'Start a return in the Pagal Hai Kya admin: it asks which pieces are coming back.'], 400);
    if ($err = order_move($o, $to, $u, $in)) json_out(['error' => $err], 400);
    $out = ['done' => 'Order ' . strtolower(STATUSES[$to]) . '.'];
    break;

case 'note':
    $need('orders');
    $o = $order($v('ref'));
    q('UPDATE orders SET note = ? WHERE id = ?', [mb_substr($v('note'), 0, 2000), $o['id']]);
    log_act($u, "Changed the private note on {$o['ref']} (shop panel)", '/admin/order.php?ref=' . $o['ref']);
    $out = ['done' => 'Note saved.'];
    break;

case 'stock':
    $need('stock');
    if (!$isPost) {   // every colour and size of every product, as on Admin > Stock
        $sold = [];
        foreach (q("SELECT i.product_id, i.ckey, i.size, SUM(i.qty) n FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.test = 0 AND o." . SOLD . " AND o.created_at > datetime('now', '-30 days') GROUP BY 1, 2, 3") as $r) $sold["{$r['product_id']}|{$r['ckey']}|{$r['size']}"] = (int) $r['n'];
        $stock = [];
        foreach (q('SELECT * FROM stock') as $s) $stock["{$s['product_id']}|{$s['ckey']}|{$s['size']}"] = $s;
        $items = [];
        foreach (q('SELECT p.id, p.name, p.sizes, p.active, c.ckey, c.name colour, c.img FROM products p JOIN colours c ON c.product_id = p.id ORDER BY p.sort, p.id, c.sort') as $r)
            foreach (json_decode($r['sizes'], true) ?: [''] as $size) {
                $k = "{$r['id']}|{$r['ckey']}|$size"; $s = $stock[$k] ?? null;
                $items[] = ['key' => $k, 'name' => $r['name'], 'variant' => trim($r['colour'] . ($size !== '' ? ', size ' . $size : '') . (($s['sku'] ?? '') !== '' ? ', SKU ' . $s['sku'] : '')), 'qty' => $s ? (int) $s['qty'] : null,
                    'low_at' => $s && $s['low_at'] !== null ? (int) $s['low_at'] : $low, 'sold30' => $sold[$k] ?? 0, 'img' => $img($r['img']), 'hidden' => !$r['active'], 'path' => '/admin/inventory.php?q=' . rawurlencode($r['name'])];
            }
        $out = ['items' => $items, 'why' => ['received' => 'Stock received', 'count' => 'Counted again', 'damaged' => 'Damaged or lost', 'returned' => 'Came back from a customer', 'other' => 'Other'], 'can_change' => true];
        break;
    }
    $why = ['received' => 'Stock received', 'count' => 'Counted again', 'damaged' => 'Damaged or lost', 'returned' => 'Came back from a customer', 'other' => 'Other'][$v('why')] ?? 'Other';
    $label = $why . ($v('note') !== '' ? ': ' . clip($v('note'), 120) : ''); $done = 0;
    transact(function () use ($in, $label, $u, &$done) {
        foreach (array_slice(is_array($in['rows'] ?? null) ? $in['rows'] : [], 0, 2000) as $r) {
            if (!is_array($r) || !is_numeric($r['count'] ?? null)) continue;
            [$pid, $ck, $sz] = array_pad(explode('|', (string) ($r['key'] ?? ''), 3), 3, '');
            if (!qv('SELECT 1 FROM colours WHERE product_id = ? AND ckey = ?', [(int) $pid, $ck])) continue;
            $count = max(0, min(99999, (int) $r['count'])); $was = isset($r['was']) && is_numeric($r['was']) ? (int) $r['was'] : null;
            $row = q1('SELECT qty FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [(int) $pid, $ck, $sz]);
            if (!$row) { q('INSERT INTO stock (product_id, ckey, size, qty) VALUES (?, ?, ?, 0)', [(int) $pid, $ck, $sz]); $was = 0; }
            if ($was !== null && $count !== $was) { stock_move((int) $pid, $ck, $sz, $count - $was, $label, '', $u['name'] . ' (shop panel)'); $done++; }   // the difference, so sales meanwhile still count
        }
    });
    if ($done) log_act($u, "Changed stock ($done " . ($done === 1 ? 'change' : 'changes') . "): $label (shop panel)", '/admin/inventory.php');
    $out = ['done' => $done ? 'Stock saved.' : 'Nothing changed.', 'changed' => $done];
    break;

case 'report':
    $need('money');
    $to = $day(get('to')) ?: date('Y-m-d'); $from = $day(get('from')) ?: date('Y-m-d', strtotime($to . ' -29 days'));
    $range = [$utc($from), $utc(date('Y-m-d', strtotime($to . ' +1 day')))];
    $w = 'o.test = 0 AND o.' . SOLD . ' AND o.created_at >= ? AND o.created_at < ?';
    $t = q1("SELECT COUNT(*) n, COALESCE(SUM(o.total), 0) v FROM orders o WHERE $w", $range);
    $days = []; for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) $days[$d] = ['orders' => 0, 'minor' => 0];
    foreach (q('SELECT ' . ist('o.created_at') . " d, COUNT(*) n, SUM(o.total) v FROM orders o WHERE $w GROUP BY d", $range) as $r) if (isset($days[$r['d']])) $days[$r['d']] = ['orders' => (int) $r['n'], 'minor' => (int) $r['v'] * 100];
    $out = ['from' => $from, 'to' => $to, 'note' => 'Ordered and not cancelled or returned, at the bargained price. Test orders left out.',
        'totals' => [['orders' => (int) $t['n'], 'sales' => $amount((int) $t['v']), 'average' => $amount((int) round($t['v'] / max(1, $t['n'])))]],
        'pieces' => (int) qv("SELECT COALESCE(SUM(i.qty), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $w", $range),
        'cancelled' => (int) qv("SELECT COUNT(*) FROM orders o WHERE o.test = 0 AND o.status IN ('cancelled', 'returned') AND o.created_at >= ? AND o.created_at < ?", $range),
        'days' => ['cur' => 'INR', 'rows' => array_map(fn($d, $r) => ['day' => $d] + $r, array_keys($days), $days)],
        'top' => array_map(fn($r) => ['name' => $r['name'], 'pieces' => (int) $r['n'], 'sales' => rs((int) $r['v'])], q("SELECT i.name, SUM(i.qty) n, SUM(i.unit_price * i.qty) v FROM order_items i JOIN orders o ON o.id = i.order_id WHERE $w GROUP BY i.name ORDER BY n DESC, v DESC LIMIT 10", $range)->fetchAll()),
        'places' => array_map(fn($r) => ['name' => $r['state'], 'orders' => (int) $r['n']], q("SELECT o.state, COUNT(*) n FROM orders o WHERE $w GROUP BY o.state ORDER BY n DESC LIMIT 8", $range)->fetchAll()),
        'path' => '/admin/reports.php?' . http_build_query(['from' => $from, 'to' => $to])];
    break;

case 'customers':
    $need('customers');
    $s = get('q'); $limit = max(1, min(300, (int) get('limit', '100')));
    $rows = q("SELECT o.phone, (SELECT x.name FROM orders x WHERE x.phone = o.phone ORDER BY x.id DESC LIMIT 1) name, (SELECT x.city FROM orders x WHERE x.phone = o.phone ORDER BY x.id DESC LIMIT 1) city,
                      (SELECT x.email FROM orders x WHERE x.phone = o.phone AND x.email <> '' ORDER BY x.id DESC LIMIT 1) email, COUNT(*) n, SUM(CASE WHEN o." . SOLD . " THEN o.total ELSE 0 END) v, MAX(o.created_at) last
               FROM orders o WHERE o.test = 0" . ($s !== '' ? ' AND (o.name LIKE ? OR o.phone LIKE ? OR o.email LIKE ? OR o.city LIKE ?)' : '') . " GROUP BY o.phone ORDER BY last DESC LIMIT $limit", $s !== '' ? array_fill(0, 4, "%$s%") : [])->fetchAll();
    $out = ['customers' => array_map(fn($r) => ['name' => $r['name'], 'phone' => $r['phone'], 'email' => (string) $r['email'], 'place' => $r['city'], 'orders' => (int) $r['n'], 'spent' => rs((int) $r['v']),
        'spent_minor' => (int) $r['v'] * 100, 'cur' => 'INR', 'last' => when($r['last']), 'at' => strtotime($r['last'] . ' UTC'), 'path' => '/admin/customers.php?q=' . rawurlencode($r['phone'])], $rows), 'more' => count($rows) === $limit];
    break;

case 'inbox':
    $need('orders');
    $items = [];
    foreach (q("SELECT t.*, (SELECT text FROM ticket_msgs m WHERE m.ticket_id = t.id ORDER BY m.id DESC LIMIT 1) last FROM tickets t WHERE t.status = 'open' AND t.test = 0 ORDER BY t.last_at DESC LIMIT 100") as $t)
        $items[] = ['kind' => 'Question: ' . (TOPICS_EN[$t['topic']] ?? $t['topic']), 'ref' => $t['ref'], 'name' => $t['name'], 'text' => clip((string) $t['last'], 240), 'when' => when($t['last_at']), 'at' => strtotime($t['last_at'] . ' UTC'),
            'order' => $t['order_ref'], 'path' => '/admin/help.php?id=' . $t['id']];
    foreach (q("SELECT * FROM orders WHERE status = 'return_asked' AND test = 0 ORDER BY id DESC LIMIT 100") as $o)
        $items[] = ['kind' => 'Wants to return' . ($o['want'] === 'exchange' ? ' (exchange)' : ''), 'ref' => $o['ref'], 'name' => $o['name'], 'text' => RETURN_WHY[$o['return_reason']] ?? $o['return_reason'],
            'when' => when((string) qv("SELECT at FROM order_events WHERE order_id = ? AND status = 'return_asked' ORDER BY id DESC LIMIT 1", [$o['id']]) ?: $o['created_at']), 'at' => strtotime((qv("SELECT at FROM order_events WHERE order_id = ? AND status = 'return_asked' ORDER BY id DESC LIMIT 1", [$o['id']]) ?: $o['created_at']) . ' UTC'),
            'order' => $o['ref'], 'path' => '/admin/order.php?ref=' . rawurlencode($o['ref'])];
    $out = ['items' => $items];
    break;

case 'live':
    $need('live');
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
