<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('marketing');
if (is_post()) {
    if (post('do') === 'remove') { q('DELETE FROM waiting WHERE phone = ?', [post('phone')]); flash('Removed.'); }
    if (post('do') === 'clear') { q('DELETE FROM waiting'); flash('The list is empty now.'); }
    redirect('/admin/waiting.php');
}
$rows = q('SELECT * FROM waiting ORDER BY at DESC')->fetchAll();
$names = q('SELECT slug, name FROM products')->fetchAll(PDO::FETCH_KEY_PAIR); $price = q('SELECT slug, price FROM products')->fetchAll(PDO::FETCH_KEY_PAIR);
$want = [];
foreach ($rows as &$r) { $r['items'] = array_intersect_key(json_decode($r['items'], true) ?: [], $names); foreach ($r['items'] as $s => $at) $want[$s][] = (int) $at; }
unset($r);
uasort($want, fn($a, $b) => count($b) <=> count($a));
if (get('csv') === '1') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="waiting-list.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF"); fputcsv($f, ['Phone', 'Joined', 'Wants'], ',', '"', '');
    foreach ($rows as $r) fputcsv($f, ['+91 ' . $r['phone'], when($r['at'], 'Y-m-d H:i'), implode(', ', array_map(fn($s) => $names[$s], array_keys($r['items'])))], ',', '"', '');
    exit;
}
$text = rawurlencode("Pagal Hai Kya? Dukaan khul gayi. Tera thaila wahin hai: https://pagalhaikya.com");
head('Waiting list', 'waiting', $u); ?>
<div class="top"><h1>Waiting list</h1><?php if ($rows): ?><a class="btn" href="?csv=1">Download for Excel</a><?php endif ?></div>
<?php if (!$rows): ?><p class="none">Nobody yet. While the shop is closed, people can leave their number at checkout.</p>
<?php else: ?>
<p><?= count($rows) ?> <?= count($rows) === 1 ? 'person wants' : 'people want' ?> to know when you open. They were promised one message, then their number is deleted.</p>
<?php if ($want): ?><h2 class="gap">What they want</h2>
<div class="scroll"><table><thead><tr><th>Product</th><th class="n">People</th><th class="n">Your price</th><th class="n">Average price in their bag</th></tr></thead><tbody><?php foreach ($want as $s => $p): ?>
  <tr><td><a class="go" href="/admin/product.php?id=<?= h($s) ?>"><?= h($names[$s]) ?></a></td><td class="n"><?= count($p) ?></td><td class="n"><?= rs((int) $price[$s]) ?></td><td class="n"><?= rs((int) round(array_sum($p) / count($p))) ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<h2 class="gap">Numbers</h2>
<div class="scroll"><table><tbody><?php foreach ($rows as $r): ?>
  <tr><td><b>+91 <?= h($r['phone']) ?></b><br><small><?= when($r['at']) ?></small></td><td><?= h(implode(', ', array_map(fn($s) => $names[$s], array_keys($r['items'])))) ?: '<small>Empty bag</small>' ?></td>
    <td class="n"><div class="row end"><?php if (setting('shop_open') === '1'): ?><a class="btn" target="_blank" rel="noopener" href="https://wa.me/91<?= h($r['phone']) ?>?text=<?= $text ?>">Tell them</a><?php endif ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="phone" value="<?= h($r['phone']) ?>"><button class="link">Remove</button></form></div></td></tr><?php endforeach ?></tbody></table></div>
<form method="post" class="gap" onsubmit="return confirm('Delete every number on this list? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="do" value="clear"><button class="link">Delete the whole list</button></form>
<?php endif; foot();
