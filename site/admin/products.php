<?php
require __DIR__ . '/../../app/admin.php';
$u = admin();
if (is_post()) {
    $id = (int) post('id');
    if (post('do') === 'toggle') q('UPDATE products SET active = 1 - active WHERE id = ?', [$id]);
    if (post('do') === 'up' || post('do') === 'down') transact(function () use ($id) {
        $ids = q('SELECT id FROM products ORDER BY sort, id')->fetchAll(PDO::FETCH_COLUMN); $at = array_search($id, array_map('intval', $ids), true); $to = $at + (post('do') === 'up' ? -1 : 1);
        if ($at === false || !isset($ids[$to])) return;
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        foreach ($ids as $n => $x) q('UPDATE products SET sort = ? WHERE id = ?', [$n, $x]);
    });
    redirect('/admin/products.php');
}
$rows = q('SELECT p.*, (SELECT img FROM colours c WHERE c.product_id = p.id ORDER BY sort LIMIT 1) img, (SELECT COUNT(*) FROM colours c WHERE c.product_id = p.id) colours,
    (SELECT SUM(qty) FROM stock s WHERE s.product_id = p.id) qty FROM products p ORDER BY sort, id')->fetchAll();
head('Products', 'products', $u); ?>
<div class="top"><h1>Products</h1><a class="btn red" href="/admin/product.php">Add a product</a></div>
<p>The shop shows them in this order. The first one is the one people bargain for at the top of the home page.</p>
<?php if (!$rows): ?><p class="none">No products yet.</p><?php endif ?>
<ul class="goods"><?php foreach ($rows as $n => $p): ?>
  <li class="<?= $p['active'] ? '' : 'off' ?>">
    <a class="thumb <?= h($p['bg']) ?>" href="/admin/product.php?id=<?= h($p['slug']) ?>"><img src="/<?= h($p['img'] ?? 'img/favicon.svg') ?>" alt=""></a>
    <div><a class="go" href="/admin/product.php?id=<?= h($p['slug']) ?>"><?= h($p['name']) ?></a><?= $p['sample'] ? ' <span class="pill test">Sample</span>' : '' ?><br><?= h($p['what']) ?></div>
    <div class="n"><b><?= rs((int) $p['price']) ?></b><br><small>lowest <?= rs((int) $p['floor']) ?></small></div>
    <div><small><?= $p['qty'] === null ? 'Stock not counted' : (int) $p['qty'] . ' in stock' ?><br><?= $p['colours'] ?> <?= (int) $p['colours'] === 1 ? 'colour' : 'colours' ?></small></div>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>">
      <button class="btn" name="do" value="up" aria-label="Move <?= h($p['name']) ?> up" <?= $n ? '' : 'disabled' ?>>↑</button><button class="btn" name="do" value="down" aria-label="Move <?= h($p['name']) ?> down" <?= isset($rows[$n + 1]) ? '' : 'disabled' ?>>↓</button>
      <button class="btn" name="do" value="toggle"><?= $p['active'] ? 'Hide' : 'Show' ?></button></form>
  </li><?php endforeach ?></ul>
<?php foot();
