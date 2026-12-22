<?php
/* Owner only: what everyone did in the admin, newest first. */
require __DIR__ . '/../../app/admin.php';
$u = admin('team');
$who = (int) get('who'); $page = max(1, (int) get('page', '1')); $per = 100;
$where = $who ? ' WHERE user_id = ?' : ''; $args = $who ? [$who] : [];
$rows = q("SELECT * FROM activity$where ORDER BY id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $args)->fetchAll();
$total = (int) qv("SELECT COUNT(*) FROM activity$where", $args);
$names = q('SELECT DISTINCT user_id, who FROM activity WHERE user_id IS NOT NULL ORDER BY who')->fetchAll(PDO::FETCH_KEY_PAIR);
head('Activity log', 'team', $u); ?>
<div class="top"><h1>Activity log</h1><a class="btn" href="/admin/team.php">Back to Team</a></div>
<form class="find"><label class="f"><span>Person</span><select name="who" onchange="this.form.submit()"><option value="">Everyone</option><?php foreach ($names as $id => $n): ?><option value="<?= $id ?>" <?= $id === $who ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach ?></select></label></form>
<?php if (!$rows): ?><p class="none">Nothing yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>When</th><th>Who</th><th>What</th><th>IP address</th></tr></thead><tbody><?php foreach ($rows as $r): ?>
  <tr><td><small><?= when($r['at']) ?></small></td><td><?= h($r['who']) ?></td><td><?= $r['link'] !== '' && str_starts_with($r['link'], '/admin/') ? '<a href="' . h($r['link']) . '">' . h($r['what']) . '</a>' : h($r['what']) ?></td><td class="ip"><?= h($r['ip'] ?: '-') ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif;
if ($total > $per): $q = fn($p) => '?' . http_build_query(array_filter(['who' => $who ?: '', 'page' => $p])) ?><p class="pages"><?php if ($page > 1): ?><a href="<?= h($q($page - 1)) ?>">Newer</a><?php endif ?> Page <?= $page ?> of <?= ceil($total / $per) ?> <?php if ($page * $per < $total): ?><a href="<?= h($q($page + 1)) ?>">Older</a><?php endif ?></p><?php endif;
foot();
