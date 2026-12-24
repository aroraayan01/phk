<?php
/* Who is on the shop right now, and how the last two weeks went. Shoppers have no names here: a random number per browser, and an IP address. */
require __DIR__ . '/../../app/admin.php';
$u = admin('live');
forget_visits();
$names = q('SELECT slug, name FROM products')->fetchAll(PDO::FETCH_KEY_PAIR);
$where = ['home' => 'Home page', 'checkout' => 'Checkout', 'order' => 'Their order page', 'policy' => 'A policy page', 'category' => 'A category', 'sell' => 'Sell with us', 'help' => 'Help page', 'account' => 'Their account', 'liked' => 'Their liked list'];
$now = q("SELECT * FROM visitors WHERE seen_at > datetime('now', '-2 minutes') ORDER BY bag_value DESC, seen_at DESC LIMIT 200")->fetchAll();
$team = q("SELECT u.name, u.role, s.name seller, u.seen_at FROM users u LEFT JOIN sellers s ON s.id = u.seller_id WHERE u.seen_at > datetime('now', '-5 minutes') AND u.disabled = 0 ORDER BY u.seen_at DESC")->fetchAll();
$ago = function (string $utc): string { $s = time() - strtotime($utc . ' UTC'); return $s < 60 ? 'just now' : ($s < 3600 ? intdiv($s, 60) . ' min' : intdiv($s, 3600) . ' h ' . intdiv($s % 3600, 60) . ' min'); };
$ist = "date(created_at, '+5 hours', '+30 minutes')";   // orders are stored in UTC; days here are India days
$days = [];
for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = ['visitors' => 0, 'views' => 0, 'haggles' => 0, 'checkout' => 0, 'orders' => 0, 'sales' => 0];
foreach (q('SELECT day, COUNT(*) visitors, SUM(views) views, SUM(haggles > 0) haggles, SUM(checkout) checkout FROM visitors WHERE day >= ? GROUP BY day', [array_key_first($days)]) as $r) if (isset($days[$r['day']])) $days[$r['day']] = array_merge($days[$r['day']], array_map('intval', array_slice($r, 1)));
foreach (q("SELECT $ist day, COUNT(DISTINCT CASE basket WHEN '' THEN 'o' || id ELSE basket END) n, SUM(total) sales FROM orders WHERE test = 0 AND " . SOLD . " AND $ist >= ? GROUP BY 1", [array_key_first($days)]) as $r)
    if (isset($days[$r['day']])) { $days[$r['day']]['orders'] = (int) $r['n']; $days[$r['day']]['sales'] = (int) $r['sales']; }
$today = $days[date('Y-m-d')];
$since = date('Y-m-d', strtotime('-29 days'));
$top = q('SELECT v.slug, SUM(v.n) views, (SELECT COALESCE(SUM(i.qty), 0) FROM order_items i JOIN orders o ON o.id = i.order_id JOIN products p ON p.id = i.product_id WHERE p.slug = v.slug AND o.test = 0 AND o.' . SOLD . " AND o.created_at >= ?) sold
    FROM product_views v WHERE v.day >= ? GROUP BY v.slug ORDER BY views DESC LIMIT 12", [gmdate('Y-m-d H:i:s', strtotime($since)), $since])->fetchAll();
$sources = q("SELECT CASE source WHEN '' THEN 'Typed it in, or an app' ELSE source END src, COUNT(*) n FROM visitors WHERE day >= ? GROUP BY 1 ORDER BY n DESC LIMIT 10", [$since])->fetchAll();
$devices = q('SELECT device, COUNT(*) n FROM visitors WHERE day >= ? GROUP BY 1 ORDER BY n DESC', [$since])->fetchAll(PDO::FETCH_KEY_PAIR);
$pct = fn(int $a, int $b) => $b && $a <= $b ? round($a * 100 / $b, 1) . '%' : '';
header('Refresh: 20'); head('Live', 'live', $u); ?>
<nav class="tabs"><a href="/admin/live.php" aria-current="page">Right now</a><a href="/admin/visitors.php">All visitors</a></nav>
<div class="top"><h1>On the shop now <span class="pill delivered"><?= count($now) ?></span></h1><small>Updates every 20 seconds. Your team's own visits are not counted.</small></div>
<?php if (!$now): ?><p class="none">Nobody right now.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Looking at</th><th>IP address</th><th>Bag</th><th>On the shop for</th><th>Came from</th><th>Device</th></tr></thead><tbody><?php foreach ($now as $v): ?>
  <tr><td><?= $v['page'] === 'product' && isset($names[$v['product']]) ? '<a class="go" href="/product.php?p=' . h(rawurlencode($v['product'])) . '" target="_blank" rel="noopener">' . h($names[$v['product']]) . '</a>' : h($where[$v['page']] ?? $v['page']) ?></td>
    <td class="ip"><?= $v['ip'] !== '' ? '<a href="/admin/visitors.php?range=30&amp;ip=' . h(rawurlencode($v['ip'])) . '">' . h($v['ip']) . '</a>' : '-' ?></td>
    <td><?= $v['bag'] ? (int) $v['bag'] . ' ' . ((int) $v['bag'] === 1 ? 'thing' : 'things') . ', ' . rs((int) $v['bag_value']) : '<small>Empty</small>' ?></td>
    <td><?= $ago($v['first_at']) ?><br><small><?= (int) $v['views'] ?> <?= (int) $v['views'] === 1 ? 'page' : 'pages' ?><?= $v['haggles'] ? ', bargained ' . (int) $v['haggles'] . ' ' . ((int) $v['haggles'] === 1 ? 'time' : 'times') : '' ?></small></td>
    <td><?= h($v['source'] ?: '-') ?></td><td><?= h($v['device']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
<?php if ($team): ?><p class="gap"><b>Signed in to the admin:</b> <?= implode(', ', array_map(fn($t) => h($t['name']) . ($t['seller'] ? ' (' . h($t['seller']) . ')' : ''), $team)) ?></p><?php endif ?>
<h2 class="gap">Today</h2>
<div class="nums"><span><b><?= $today['visitors'] ?></b>visitors</span><span><b><?= $today['haggles'] ?></b>bargained</span><span><b><?= $today['checkout'] ?></b>reached checkout</span><span><b><?= $today['orders'] ?></b>ordered <?= $pct($today['orders'], $today['visitors']) ? '<small>' . $pct($today['orders'], $today['visitors']) . ' of visitors</small>' : '' ?></span></div>
<div class="cols">
<section>
  <h2>Last 14 days</h2>
  <div class="scroll"><table><thead><tr><th>Day</th><th class="n">Visitors</th><th class="n">Pages</th><th class="n">Bargained</th><th class="n">Checkout</th><th class="n">Orders</th><?= can('money', $u) ? '<th class="n">Sales</th>' : '' ?></tr></thead><tbody><?php foreach (array_reverse($days, true) as $d => $r): ?>
    <tr><td class="nw"><a href="/admin/visitors.php?from=<?= $d ?>&amp;to=<?= $d ?>"><?= date('D j M', strtotime($d)) ?></a></td><td class="n"><?= $r['visitors'] ?></td><td class="n"><?= $r['views'] ?></td><td class="n"><?= $r['haggles'] ?></td><td class="n"><?= $r['checkout'] ?></td><td class="n"><b><?= $r['orders'] ?></b></td><?= can('money', $u) ? '<td class="n">' . rs($r['sales']) . '</td>' : '' ?></tr><?php endforeach ?></tbody></table></div>
</section>
<aside>
  <div class="card"><h2>Most looked at, 30 days</h2><?php if (!$top): ?><p>Nothing yet.</p><?php else: ?><ul class="log"><?php foreach ($top as $t): ?><li class="person"><span><?= h($names[$t['slug']] ?? $t['slug']) ?></span><span><?= (int) $t['views'] ?> <?= (int) $t['views'] === 1 ? 'view' : 'views' ?>, <?= (int) $t['sold'] ?> sold</span></li><?php endforeach ?></ul><?php endif ?></div>
  <div class="card"><h2>Where they came from</h2><?php if (!$sources): ?><p>Nothing yet.</p><?php else: ?><ul class="log"><?php foreach ($sources as $s): ?><li class="person"><span><?= h($s['src']) ?></span><b><?= (int) $s['n'] ?></b></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($devices): ?><p class="gap"><small><?= implode(', ', array_map(fn($k, $n) => h($k) . ' ' . $n, array_keys($devices), $devices)) ?></small></p><?php endif ?>
    <p><small>Add <b>?utm_source=instagram</b> to the links you post, so visits from them are named here.</small></p></div>
</aside>
</div>
<?php foot();
