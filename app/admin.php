<?php
/* The frame around every admin page. */
require __DIR__ . '/bootstrap.php';

function head(string $title, string $on = '', ?array $u = null): void
{
    header('X-Frame-Options: DENY'); header('Cache-Control: no-store'); header('Referrer-Policy: same-origin');
    $nav = []; $new = $asked = 0;
    if ($u) {
        pay_sweep_later();
        $sid = seller_of($u);
        $new = can('orders', $u) ? (int) qv("SELECT COUNT(*) FROM orders WHERE status IN ('new', 'return_asked') AND test = 0 AND NOT " . NOT_PAID . ($sid ? ' AND seller_id = ?' : ''), $sid ? [$sid] : []) : 0;
        $asked = !$sid && can('orders', $u) ? (int) qv("SELECT COUNT(*) FROM tickets WHERE status = 'open' AND test = 0") : 0;
        if ($sid) $nav = ['' => 'Today', 'orders' => 'Orders', 'products' => 'Products', 'inventory' => 'Stock', 'earnings' => 'Payments', 'account' => 'Account'];
        else {
            $show = ['' => ['Today', ''], 'orders' => ['Orders', 'orders'], 'help' => ['Help', 'orders'], 'products' => ['Products', 'products'], 'inventory' => ['Stock', 'stock'], 'customers' => ['Customers', 'customers'],
                'sellers' => ['Sellers', 'sellers'], 'coupons' => ['Coupons', 'marketing'], 'live' => ['Live', 'live'], 'reports' => ['Reports', 'money'], 'settings' => ['Settings', 'settings'], 'team' => ['Team', 'team']];
            // the opening-day list only matters while the shop is shut, or while numbers are still on it
            if (setting('shop_open') !== '1' || qv('SELECT 1 FROM waiting LIMIT 1')) $show = array_slice($show, 0, 10, true) + ['waiting' => ['Waiting list', 'marketing']] + $show;
            foreach ($show as $k => [$label, $area]) if ($area === '' || can($area, $u)) $nav[$k] = $label;
        }
    }
    echo '<!doctype html><html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">',
        '<title>', h($title), ' | Pagal Hai Kya admin</title><link rel="icon" href="/img/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/img/brand/apple-touch-icon.png">',
        '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>',
        '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&display=swap">',
        '<link rel="stylesheet" href="/css/admin.css"></head><body class="', $u ? 'in' : 'out', '">';
    if ($u) {
        echo '<header class="bar"><a class="logo" href="/admin/"><img src="/img/brand/phk-logo.svg" alt="" width="559" height="377">pagal hai kya<b>?</b></a><nav>';
        foreach ($nav as $k => $v) echo '<a href="/admin/', $k === '' ? '' : "$k.php", '"', $k === $on ? ' aria-current="page"' : '', '>', $v, $k === 'orders' && $new ? " <i>$new</i>" : ($k === 'help' && $asked ? " <i>$asked</i>" : ''), '</a>';
        echo '</nav><div class="who">', $sid ? '<span>' . h((string) qv('SELECT name FROM sellers WHERE id = ?', [$sid])) . '</span>' : '<a href="/admin/account.php" title="Your account">' . h($u['name']) . '</a>',
            '<a href="/" target="_blank" rel="noopener">View shop</a><form method="post" action="/admin/logout.php">', csrf_field(), '<button>Sign out</button></form></div></header>';
        if (setting('shop_open') !== '1') echo '<p class="strip">The shop is closed. Customers can look and bargain but cannot order. Orders you place now are test orders.', can('settings', $u) ? ' <a href="/admin/settings.php">Open the shop</a>' : '', '</p>';
        if ($sid && qv("SELECT status FROM sellers WHERE id = ?", [$sid]) === 'paused') echo '<p class="strip">Your shop is paused, so your products are not showing. Talk to the Pagal Hai Kya team.</p>';
    }
    echo '<main>';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) echo '<p class="flash ', h($type), '" role="status">', h($msg), '</p>';
    unset($_SESSION['flash']);
}
function foot(): void { echo '</main></body></html>'; }
// A link, or just the words when this login cannot open that page.
function go(string $area, string $url, string $label, string $class = ''): string { return can($area) ? '<a' . ($class !== '' ? " class=\"$class\"" : '') . ' href="' . h($url) . '">' . h($label) . '</a>' : ($class !== '' ? '<b>' . h($label) . '</b>' : h($label)); }
function pill(string $s): string { return '<span class="pill ' . h($s) . '">' . h(STATUSES[$s] ?? $s) . '</span>'; }
function field(string $label, string $name, $value, string $attrs = '', string $hint = ''): string
{
    return '<label class="f"><span>' . $label . '</span><input name="' . $name . '" value="' . h($value) . '" ' . $attrs . '>' . ($hint !== '' ? "<small>$hint</small>" : '') . '</label>';
}
// Orders that need somebody: [name, SQL on orders o]. The refund line is can_refund() and was_paid() written as SQL.
function to_do(): array
{
    $today = date('Y-m-d');
    return ['pay' => ['Gift to be paid', "o.test = 0 AND o.payment = 'upi' AND o.paid_on = '' AND o.status = 'new'"], 'late' => ['Late', "o.test = 0 AND o.eta <> '' AND o.eta < '$today' AND o.status IN ('new', 'confirmed', 'shipped')"],
        'swap' => ['Exchange to send', "o.test = 0 AND o.status = 'returned' AND o.want = 'exchange' AND o.exchange_ref = '' AND o.refund = 0"],
        'refund' => ['Refund to send', "o.test = 0 AND o.status IN ('returned', 'cancelled') AND o.refund = 0 AND o.want = '' AND o.exchange_ref = '' AND (o.payment = 'exchange' OR o.paid_on <> '' OR o.payment = 'cod' AND EXISTS (SELECT 1 FROM order_events e WHERE e.order_id = o.id AND e.status = 'delivered'
            AND e.id > COALESCE((SELECT MAX(id) FROM order_events x WHERE x.order_id = o.id AND x.status IN ('confirmed', 'shipped')), 0)))"]];
}
function orders_table(array $rows): void
{
    if (!$rows) { echo '<p class="none">No orders here yet.</p>'; return; }
    echo '<div class="scroll"><table><thead><tr><th>Order</th><th>Customer</th><th>Items</th><th class="n">Total</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $o) {
        echo '<tr><td><a class="go" href="/admin/order.php?ref=', h($o['ref']), '">', h($o['ref']), '</a>', $o['test'] ? ' <span class="pill test">Test</span>' : '', $o['gift'] ? ' <span class="pill gift">Gift</span>' : '', '<br><small>', when($o['created_at']), '</small></td>',
            '<td>', h($o['gift'] && me()['role'] === 'seller' ? $o['gift_name'] : $o['name']), '<br><small>', h($o['city']), '</small></td><td>', h($o['what']), $o['seller'] ? '<br><small>Seller: ' . h($o['seller']) . '</small>' : '', '</td><td class="n">', rs((int) $o['total']), '</td><td>', pill($o['status']), $o['status'] === 'new' && unpaid($o) ? '<br><small>Not paid yet</small>' : '', '</td></tr>';
    }
    echo '</tbody></table></div>';
}
/* ------------------------------------------------------ dates and filters, shared by Reports, Orders and Visitors */

// Orders and visits are stored in UTC; a "day" in the admin is always an India day.
function ist(string $col): string { return "date($col, '+5 hours', '+30 minutes')"; }
function ranges(): array
{
    return ['today' => ['Today', 'today', 'today'], 'yesterday' => ['Yesterday', 'yesterday', 'yesterday'], 'week' => ['Last 7 days', '-6 days', 'today'], '30' => ['Last 30 days', '-29 days', 'today'],
        'month' => ['This month', 'first day of this month', 'today'], 'last' => ['Last month', 'first day of last month', 'last day of last month'],
        'fy' => ['This financial year', (date('n') >= 4 ? date('Y') : date('Y') - 1) . '-04-01', 'today']];
}
/* The dates asked for in the address: ?range=week, or ?from=...&to=... Returns [name of the range or '', from, to].
   $default is a range name, or 'all' for no limit (then from and to are empty). */
function day_range(string $default, array $only = []): array
{
    $all = ranges(); if ($only) $all = array_intersect_key($all, array_flip($only));
    $d = function (string $s): string { $t = DateTime::createFromFormat('!Y-m-d', $s); return $t && $t->format('Y-m-d') === $s ? $s : ''; };
    $of = fn(string $k) => [date('Y-m-d', strtotime($all[$k][1])), date('Y-m-d', strtotime($all[$k][2]))];
    $from = $d(get('from')); $to = $d(get('to'));
    if ($from === '' && $to === '') {
        $k = isset($all[get('range')]) || get('range') === 'all' && $default === 'all' ? get('range') : $default;
        return $k === 'all' ? ['all', '', ''] : [$k, ...$of($k)];
    }
    $from = $from ?: $to; $to = $to ?: max($from, date('Y-m-d'));
    if ($to < $from) [$from, $to] = [$to, $from];
    foreach ($all as $k => $_) if ($of((string) $k) === [$from, $to]) return [(string) $k, $from, $to];   // typed dates that happen to be "last 7 days"
    return ['', $from, $to];
}
// A drop-down for a filter form. The first choice, with no value, means "don't filter".
function choose(string $label, string $name, array $options, string $value, string $any): string
{
    $o = '<option value="">' . h($any) . '</option>';
    foreach ($options as $k => $v) $o .= '<option value="' . h($k) . '"' . ((string) $k === $value ? ' selected' : '') . '>' . h($v) . '</option>';
    return '<label class="f"><span>' . $label . '</span><select name="' . $name . '">' . $o . '</select></label>';
}
const ORDER_ROW = "SELECT o.*, (SELECT group_concat(i.name || CASE WHEN i.qty > 1 THEN ' x ' || i.qty ELSE '' END, ', ') FROM order_items i WHERE i.order_id = o.id) what, (SELECT name FROM sellers WHERE id = o.seller_id) seller FROM orders o";
