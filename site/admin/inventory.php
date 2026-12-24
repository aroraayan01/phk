<?php
/* Stock: every colour and size of every product, with SKUs, low-stock numbers and the history of every change. */
require __DIR__ . '/../../app/admin.php';
$u = admin('stock'); $sid = seller_of($u);
const WHY = ['received' => 'Stock received', 'count' => 'Counted again', 'damaged' => 'Damaged or lost', 'returned' => 'Came back from a customer', 'other' => 'Other'];
$mine = $sid ? " AND p.seller_id = $sid" : '';   // an integer from the database
$find = get('q'); $show = in_array(get('show'), ['low', 'out', 'off'], true) ? get('show') : '';

// every variant: product x colour x size, with its stock row if it is counted
function variants(string $mine): array
{
    $sold = [];
    foreach (q("SELECT i.product_id, i.ckey, i.size, SUM(i.qty) n FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.test = 0 AND o." . SOLD . " AND o.created_at > datetime('now', '-30 days') GROUP BY 1, 2, 3") as $r) $sold[$r['product_id']][$r['ckey']][$r['size']] = (int) $r['n'];
    $stock = [];
    foreach (q("SELECT s.* FROM stock s JOIN products p ON p.id = s.product_id WHERE 1$mine") as $s) $stock[$s['product_id']][$s['ckey']][$s['size']] = $s;
    $rows = []; $wait = []; foreach (q('SELECT product_id, ckey, size, COUNT(*) n FROM stock_alerts GROUP BY 1, 2, 3') as $r) $wait[$r['product_id']][$r['ckey']][$r['size']] = (int) $r['n'];
    foreach (q("SELECT p.id, p.slug, p.name, p.sizes, p.cost, p.active, c.ckey, c.name colour, c.img FROM products p JOIN colours c ON c.product_id = p.id WHERE 1$mine ORDER BY p.sort, p.id, c.sort") as $r) {
        foreach (json_decode($r['sizes'], true) ?: [''] as $size) {
            $size = (string) $size; $s = $stock[$r['id']][$r['ckey']][$size] ?? null;   // no row: not counted
            $rows[] = ['pid' => (int) $r['id'], 'slug' => $r['slug'], 'name' => $r['name'], 'colour' => $r['colour'], 'ckey' => $r['ckey'], 'size' => $size, 'img' => $r['img'], 'active' => (int) $r['active'], 'cost' => (int) $r['cost'],
                'qty' => $s ? (int) $s['qty'] : null, 'sku' => $s['sku'] ?? '', 'low_at' => $s['low_at'] ?? null, 'sold' => $sold[$r['id']][$r['ckey']][$size] ?? 0, 'wait' => $wait[$r['id']][$r['ckey']][$size] ?? 0];
        }
    }
    return $rows;
}
$all = variants($mine);
$owns = fn(int $pid) => (bool) qv('SELECT 1 FROM products p WHERE p.id = ?' . $mine, [$pid]);

if (is_post()) {
    // PHP drops everything after its limit on form fields without a word, so the last field says whether all of it arrived
    if (post('all') !== '1') { flash('That was too many changes at once, so nothing was saved. Search for a product and save it in smaller parts.', 'bad'); redirect('/admin/inventory.php?' . http_build_query(array_filter(['q' => $find, 'show' => $show]))); }
    $why = WHY[post('why')] ?? WHY['other']; $note = clip(post('note'), 120); $label = $why . ($note !== '' ? ": $note" : '');
    $changed = 0; $bad = [];
    $skus = [];
    foreach (q('SELECT sku, product_id, ckey, size FROM stock WHERE sku <> ?', [''])->fetchAll() as $s) $skus[strtolower($s['sku'])] = "{$s['product_id']}|{$s['ckey']}|{$s['size']}";
    transact(function () use (&$changed, &$bad, &$skus, $owns, $label, $u) {
        foreach (array_slice(is_array($_POST['r'] ?? null) ? $_POST['r'] : [], 0, 2000) as $r) {
            if (!is_array($r)) continue;
            $pid = (int) ($r['pid'] ?? 0); $ck = (string) ($r['ckey'] ?? ''); $sz = (string) ($r['size'] ?? ''); $k = "$pid|$ck|$sz";
            if (!$owns($pid) || !qv('SELECT 1 FROM colours WHERE product_id = ? AND ckey = ?', [$pid, $ck])) continue;
            $num = fn($x) => is_string($x) && preg_match('/^\d{1,5}$/', trim($x)) ? (int) trim($x) : null;
            // a box the form did not send (switched off because the row is not counted yet) changes nothing
            $count = $num($r['count'] ?? ''); $was = $num($r['was'] ?? '');
            $sku = array_key_exists('sku', $r) ? clip(is_string($r['sku']) ? $r['sku'] : '', 40) : null;
            $row = q1('SELECT * FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$pid, $ck, $sz]);
            if (!$row) {
                if ($count === null) continue;
                q('INSERT INTO stock (product_id, ckey, size, qty) VALUES (?, ?, ?, 0)', [$pid, $ck, $sz]); $row = ['qty' => 0, 'sku' => '', 'low_at' => null]; $was = 0;
            }
            if ($count !== null && $was !== null && $count !== $was) { stock_move($pid, $ck, $sz, $count - $was, $label, '', $u['name']); $changed++; }   // the difference, so sales made meanwhile still count
            if ($sku !== null && $sku !== $row['sku']) {
                if ($sku !== '' && ($skus[strtolower($sku)] ?? $k) !== $k) $bad[] = "SKU $sku is already used";
                else { q('UPDATE stock SET sku = ? WHERE product_id = ? AND ckey = ? AND size = ?', [$sku, $pid, $ck, $sz]); $skus[strtolower($sku)] = $k; $changed++; }
            }
            if (array_key_exists('low', $r) && ($low = $num($r['low'])) !== ($row['low_at'] === null ? null : (int) $row['low_at'])) { q('UPDATE stock SET low_at = ? WHERE product_id = ? AND ckey = ? AND size = ?', [$low, $pid, $ck, $sz]); $changed++; }
        }
    });
    if ($changed) log_act($u, "Changed stock ($changed " . ($changed === 1 ? 'change' : 'changes') . "): $label", '/admin/inventory.php');
    if ($bad) flash(implode('. ', array_unique($bad)) . '. Each SKU must be different.', 'bad');
    flash($changed ? 'Stock saved.' : 'Nothing changed.');
    redirect('/admin/inventory.php?' . http_build_query(array_filter(['q' => $find, 'show' => $show])));
}

$money = can('money', $u) && !$sid;
if (get('csv') === '1') {
    log_act($u, 'Downloaded the stock list');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="stock-' . date('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, array_merge(['Product', 'Colour', 'Size', 'SKU', 'In stock', 'Low at', 'Sold in 30 days'], $money ? ['Cost', 'Stock value at cost'] : []), ',', '"', '');
    foreach ($all as $r) fputcsv($f, array_map(fn($c) => preg_match('/^[=+\-@\t\r]/', (string) $c) ? "'" . $c : $c, array_merge([$r['name'], $r['colour'], $r['size'], $r['sku'], $r['qty'] ?? 'not counted', $r['qty'] === null ? '' : low_at($r['low_at'] === null ? null : (int) $r['low_at']), $r['sold']], $money ? [$r['cost'] ?: '', $r['qty'] !== null && $r['cost'] ? $r['qty'] * $r['cost'] : ''] : [])), ',', '"', '');
    exit;
}

$counted = array_filter($all, fn($r) => $r['qty'] !== null);
$isLow = fn($r) => $r['qty'] !== null && $r['qty'] <= low_at($r['low_at'] === null ? null : (int) $r['low_at']);
$rows = array_filter($all, fn($r) => ($find === '' || mb_stripos($r['name'] . ' ' . $r['colour'] . ' ' . $r['sku'], $find) !== false)
    && match ($show) { 'low' => $isLow($r), 'out' => $r['qty'] === 0, 'off' => $r['qty'] === null, default => true });
$history = q('SELECT m.*, p.name, p.slug, c.name colour FROM stock_moves m JOIN products p ON p.id = m.product_id LEFT JOIN colours c ON c.product_id = m.product_id AND c.ckey = m.ckey WHERE 1' . $mine . ($find !== '' ? ' AND p.name LIKE ?' : '') . ' ORDER BY m.id DESC LIMIT 60', $find !== '' ? ['%' . $find . '%'] : [])->fetchAll();
$tab = fn($k, $label) => '<a href="?' . h(http_build_query(array_filter(['q' => $find, 'show' => $k]))) . '"' . ($show === $k ? ' aria-current="page"' : '') . ">$label</a>";
head('Stock', 'inventory', $u); ?>
<div class="top"><h1>Stock</h1><a class="btn" href="?csv=1">Download for Excel</a></div>
<div class="nums">
  <span><b><?= array_sum(array_column($counted, 'qty')) ?></b>pieces in stock</span>
  <a href="?show=low"><b><?= count(array_filter($all, $isLow)) ?></b>running low</a>
  <a href="?show=out"><b><?= count(array_filter($all, fn($r) => $r['qty'] === 0)) ?></b>sold out</a>
  <?php if ($money): ?><span><b><?= rs(array_sum(array_map(fn($r) => $r['qty'] * $r['cost'], $counted))) ?></b>stock value at cost</span><?php else: ?><a href="?show=off"><b><?= count($all) - count($counted) ?></b>not counted</a><?php endif ?>
</div>
<nav class="tabs"><?= $tab('', 'All') . $tab('low', 'Running low') . $tab('out', 'Sold out') . $tab('off', 'Not counted') ?></nav>
<form class="find"><input type="hidden" name="show" value="<?= h($show) ?>"><input type="search" name="q" value="<?= h($find) ?>" placeholder="Product, colour or SKU" aria-label="Search stock"><button class="btn">Search</button></form>
<?php if (!$rows): ?><p class="none">Nothing here.</p><?php else: ?>
<form method="post" id="stock"><?= csrf_field() ?>
<p><small>Type the number you counted. If something sells while this page is open, the sale still counts. Leave a box empty to not count that one. Low at: empty uses the shop's number, <?= (int) setting('low_stock') ?>.</small></p>
<div class="scroll"><table class="stocks"><thead><tr><th>Product</th><th>SKU</th><th class="n">Sold, 30 days</th><th class="n">In stock</th><th class="n">Low at</th></tr></thead><tbody>
<?php $n = 0; foreach ($rows as $r): $n++; ?>
  <tr class="<?= $r['qty'] === 0 ? 'out' : ($isLow($r) ? 'lowrow' : '') ?>"><td><div class="row"><img class="mini" src="/<?= h($r['img']) ?>" alt=""><div><?= go('products', '/admin/product.php?id=' . $r['slug'], $r['name'], 'go') ?><?= $r['active'] ? '' : ' <small>(hidden)</small>' ?><br><small><?= h($r['colour'] . ($r['size'] !== '' ? ', size ' . $r['size'] : '')) ?></small></div></div>
      <input type="hidden" name="r[<?= $n ?>][pid]" value="<?= $r['pid'] ?>"><input type="hidden" name="r[<?= $n ?>][ckey]" value="<?= h($r['ckey']) ?>"><input type="hidden" name="r[<?= $n ?>][size]" value="<?= h($r['size']) ?>"><input type="hidden" name="r[<?= $n ?>][was]" value="<?= $r['qty'] ?? '' ?>"></td>
    <td><input class="in sku" name="r[<?= $n ?>][sku]" value="<?= h($r['sku']) ?>" maxlength="40" aria-label="SKU" <?= $r['qty'] === null ? 'disabled' : '' ?>></td>
    <td class="n"><?= $r['sold'] ?><?= $r['wait'] ? '<br><small>' . $r['wait'] . ' waiting</small>' : '' ?></td>
    <td class="n"><input class="in num" name="r[<?= $n ?>][count]" value="<?= $r['qty'] ?? '' ?>" inputmode="numeric" maxlength="5" placeholder="Not counted" aria-label="In stock"></td>
    <td class="n"><input class="in num" name="r[<?= $n ?>][low]" value="<?= $r['low_at'] ?? '' ?>" inputmode="numeric" maxlength="3" aria-label="Low at" <?= $r['qty'] === null ? 'disabled' : '' ?>></td></tr>
<?php endforeach ?></tbody></table></div>
<div class="card gap"><div class="pair"><label class="f"><span>Why the numbers changed</span><select name="why"><?php foreach (WHY as $k => $w): ?><option value="<?= $k ?>"><?= $w ?></option><?php endforeach ?></select></label><?= field('Note (optional)', 'note', '', 'maxlength="120" placeholder="Bill 1043 from the workshop"') ?></div>
  <button class="btn red">Save stock</button></div>
<input type="hidden" name="all" value="1">
</form>
<script>
// send only the rows that were changed: a big shop has more boxes than the server accepts in one go
document.getElementById('stock').addEventListener('submit', e => {
  const off = []
  for (const tr of e.target.querySelectorAll('.stocks tbody tr')) { const f = [...tr.querySelectorAll('input')]; if (f.every(i => i.value === i.defaultValue)) f.forEach(i => { if (!i.disabled) { i.disabled = true; off.push(i) } }) }
  setTimeout(() => off.forEach(i => { i.disabled = false }))
})
</script>
<?php endif ?>
<h2 class="gap">History</h2>
<?php if (!$history): ?><p class="none">No changes yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>When</th><th>Product</th><th class="n">Change</th><th class="n">Left</th><th>Why</th></tr></thead><tbody><?php foreach ($history as $m): ?>
  <tr><td><small><?= when($m['at']) ?></small></td><td><?= h($m['name']) ?><br><small><?= h(($m['colour'] ?? $m['ckey']) . ($m['size'] !== '' ? ', size ' . $m['size'] : '')) ?></small></td>
    <td class="n"><b><?= $m['change'] > 0 ? '+' . $m['change'] : $m['change'] ?></b></td><td class="n"><?= $m['qty_after'] ?></td>
    <td><?= h($m['why']) ?><?= $m['ref'] !== '' ? ' ' . go('orders', '/admin/order.php?ref=' . $m['ref'], $m['ref']) : '' ?><br><small><?= h($m['by_who']) ?></small></td></tr><?php endforeach ?></tbody></table></div>
<?php endif;
foot();
