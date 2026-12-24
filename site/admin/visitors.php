<?php
/* Everyone who opened the shop: one line per browser per day, newest first, with the IP address they last used that day.
   IP addresses are blanked after IP_DAYS days and the lines deleted after VISIT_DAYS, as the privacy page says. */
require __DIR__ . '/../../app/admin.php';
$u = admin('live');
forget_visits();
$ranges = ['today', 'yesterday', 'week', '30'];
[$pick, $from, $to] = day_range('today', $ranges);
$page = max(1, (int) get('page', '1')); $per = 50;
$where = ['day BETWEEN ? AND ?']; $args = [$from, $to];
$ip = clip(get('ip'), 45); if ($ip !== '') { $where[] = "ip LIKE ? ESCAPE '\\'"; $args[] = addcslashes($ip, '%_\\') . '%'; }
$dids = ['haggled' => 'Bargained', 'bag' => 'Have something in the bag', 'checkout' => 'Reached checkout', 'left' => 'Looked at one page only']; $did = isset($dids[get('did')]) ? get('did') : '';
if ($did !== '') $where[] = ['haggled' => 'haggles > 0', 'bag' => 'bag > 0', 'checkout' => 'checkout = 1', 'left' => 'views <= 1 AND haggles = 0'][$did];
$devices = ['Phone' => 'Phone', 'Computer' => 'Computer', 'Tablet' => 'Tablet']; $device = isset($devices[get('device')]) ? get('device') : ''; if ($device !== '') { $where[] = 'device = ?'; $args[] = $device; }
$sources = q("SELECT DISTINCT source FROM visitors WHERE source <> '' ORDER BY source COLLATE NOCASE LIMIT 60")->fetchAll(PDO::FETCH_COLUMN);
$source = in_array(get('source'), [...$sources, '-'], true) ? get('source') : ''; if ($source !== '') { $where[] = 'source = ?'; $args[] = $source === '-' ? '' : $source; }
$sql = ' FROM visitors WHERE ' . implode(' AND ', $where);
$sum = q1("SELECT COUNT(*) n, COUNT(DISTINCT NULLIF(ip, '')) ips, COALESCE(SUM(haggles > 0), 0) haggled, COALESCE(SUM(checkout), 0) checkout$sql", $args);
$rows = q("SELECT *$sql ORDER BY seen_at DESC LIMIT $per OFFSET " . ($page - 1) * $per, $args)->fetchAll();
$names = q('SELECT slug, name FROM products')->fetchAll(PDO::FETCH_KEY_PAIR);
$last = ['home' => 'Home page', 'checkout' => 'Checkout', 'order' => 'Their order page', 'policy' => 'A policy page', 'category' => 'A category', 'sell' => 'Sell with us', 'help' => 'Help page', 'account' => 'Their account', 'liked' => 'Their liked list'];
$dates = $pick !== '' ? ['range' => $pick] : ['from' => $from, 'to' => $to];
$filters = array_filter(compact('ip', 'did', 'device', 'source'), fn($v) => $v !== '');
$url = fn(array $x, bool $dated = true) => '?' . h(http_build_query(array_merge($dated ? $dates : [], $filters, $x)));
$total = (int) $sum['n'];
head('Visitors', 'live', $u); ?>
<nav class="tabs"><a href="/admin/live.php">Right now</a><a href="/admin/visitors.php" aria-current="page">All visitors</a></nav>
<div class="top"><h1>Visitors</h1><small>Your team's own visits are not counted.</small></div>
<nav class="tabs"><?php foreach ($ranges as $k): ?><a href="<?= $url(['range' => $k], false) ?>" <?= $pick === $k ? 'aria-current="page"' : '' ?>><?= ranges()[$k][0] ?></a><?php endforeach ?></nav>
<form class="filters"><label class="f"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label><label class="f"><span>To</span><input type="date" name="to" value="<?= h($to) ?>"></label>
  <label class="f"><span>IP address</span><input type="search" name="ip" value="<?= h($ip) ?>" placeholder="All or the first part"></label>
  <?= choose('What they did', 'did', $dids, $did, 'Anything'), choose('Came from', 'source', ['-' => 'Typed it in, or an app'] + array_combine($sources, $sources), $source, 'Anywhere'), choose('Device', 'device', $devices, $device, 'Any') ?>
  <div class="row"><button class="btn">Show</button><?php if ($filters): ?><a class="link" href="?<?= h(http_build_query($dates)) ?>">Clear filters</a><?php endif ?></div></form>
<div class="nums"><span><b><?= $total ?></b><?= $total === 1 ? 'visit' : 'visits' ?></span><span><b><?= (int) $sum['ips'] ?></b>IP <?= (int) $sum['ips'] === 1 ? 'address' : 'addresses' ?></span><span><b><?= (int) $sum['haggled'] ?></b>bargained</span><span><b><?= (int) $sum['checkout'] ?></b>reached checkout</span></div>
<?php if (!$rows): ?><p class="none">No visitors match.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>When</th><th>IP address</th><th>Last looked at</th><th>What they did</th><th>Came from</th><th>Device</th></tr></thead><tbody><?php foreach ($rows as $v): $end = when($v['seen_at'], 'g:i a'); $start = when($v['first_at'], 'g:i a'); ?>
  <tr><td class="nw"><?= date('D j M', strtotime($v['day'])) ?><br><small><?= $start === $end ? $start : "$start to $end" ?></small></td>
    <td class="ip"><?= $v['ip'] !== '' ? '<a href="' . $url(['ip' => $v['ip']]) . '">' . h($v['ip']) . '</a>' : '<small>Not kept</small>' ?></td>
    <td><?= $v['page'] === 'product' && isset($names[$v['product']]) ? h($names[$v['product']]) : h($last[$v['page']] ?? $v['page']) ?></td>
    <td><?= (int) $v['views'] ?> <?= (int) $v['views'] === 1 ? 'page' : 'pages' ?><?= $v['haggles'] ? ', bargained ' . (int) $v['haggles'] . ' ' . ((int) $v['haggles'] === 1 ? 'time' : 'times') : '' ?><?= $v['checkout'] ? ', reached checkout' : '' ?><?= $v['bag'] ? '<br><small>Bag: ' . (int) $v['bag'] . ', ' . rs((int) $v['bag_value']) . '</small>' : '' ?></td>
    <td><?= h($v['source'] ?: '-') ?></td><td><?= h($v['device']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif;
if ($total > $per): ?><p class="pages"><?php if ($page > 1): ?><a href="<?= $url(['page' => $page - 1]) ?>">Newer</a><?php endif ?> Page <?= $page ?> of <?= ceil($total / $per) ?> <?php if ($page * $per < $total): ?><a href="<?= $url(['page' => $page + 1]) ?>">Older</a><?php endif ?></p><?php endif ?>
<p class="gap"><small>One line is one browser on one day, with the IP address it used last. An IP address is a connection, not a person: everyone on the same Wi-Fi shares one, and a phone on mobile data changes its own often. IP addresses are deleted after <?= IP_DAYS ?> days and the rest after <?= VISIT_DAYS ?>, as your privacy page tells people. Visits before this was switched on have none.</small></p>
<?php foot();
