<?php
/* Categories: the tiles on the home page. Opening one lists its products. */
require __DIR__ . '/../../app/admin.php';
$u = admin('products');
if (seller_of($u)) redirect('/admin/products.php');
if (is_post()) {
    $id = (int) post('id'); $c = q1('SELECT * FROM categories WHERE id = ?', [$id]);
    if ($c && post('do') === 'toggle') { q('UPDATE categories SET active = 1 - active WHERE id = ?', [$id]); log_act($u, ($c['active'] ? 'Hid category ' : 'Showed category ') . $c['name'], '/admin/categories.php'); }
    if ($c && in_array(post('do'), ['up', 'down'], true)) transact(function () use ($id) {
        $ids = array_map('intval', q('SELECT id FROM categories ORDER BY sort, id')->fetchAll(PDO::FETCH_COLUMN)); $at = array_search($id, $ids, true); $to = $at + (post('do') === 'up' ? -1 : 1);
        if ($at === false || !isset($ids[$to])) return;
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        foreach ($ids as $n => $x) q('UPDATE categories SET sort = ? WHERE id = ?', [$n, $x]);
    });
    redirect('/admin/categories.php');
}
$rows = q('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) products, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND ' . ON_SALE . ') live FROM categories c ORDER BY c.sort, c.id')->fetchAll();
$loose = (int) qv('SELECT COUNT(*) FROM products WHERE category_id IS NULL');
head('Categories', 'products', $u); ?>
<div class="top"><h1>Categories</h1><div class="row"><a class="btn" href="/admin/products.php">Products</a><a class="btn red" href="/admin/category.php">Add a category</a></div></div>
<p>These are the tiles on the home page, in this order. Opening one shows its products. A category with nothing on sale in it stays off the home page.</p>
<?php if ($loose): ?><p class="flash warn"><?= $loose ?> <?= $loose === 1 ? 'product has' : 'products have' ?> no category, so <?= $loose === 1 ? 'it only shows' : 'they only show' ?> through a direct link. <a href="/admin/products.php">Give them one</a></p><?php endif ?>
<?php if (!$rows): ?><p class="none">No categories yet.</p><?php endif ?>
<ul class="goods"><?php foreach ($rows as $n => $c): ?>
  <li class="<?= $c['active'] && $c['live'] ? '' : 'off' ?>">
    <a class="thumb <?= h($c['bg']) ?>" href="/admin/category.php?id=<?= h($c['slug']) ?>"><img src="/<?= h($c['img'] ?: 'img/favicon.svg') ?>" alt=""></a>
    <div><a class="go" href="/admin/category.php?id=<?= h($c['slug']) ?>"><?= h($c['name']) ?></a><br><?= h($c['what']) ?></div>
    <div><small><?= (int) $c['products'] ?> <?= (int) $c['products'] === 1 ? 'product' : 'products' ?>, <?= (int) $c['live'] ?> on sale</small></div>
    <div><small><?= !$c['active'] ? 'Hidden' : ($c['live'] ? 'On the home page' : 'Not showing: nothing on sale') ?></small></div>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button class="btn" name="do" value="up" aria-label="Move <?= h($c['name']) ?> up" <?= $n ? '' : 'disabled' ?>>↑</button><button class="btn" name="do" value="down" aria-label="Move <?= h($c['name']) ?> down" <?= isset($rows[$n + 1]) ? '' : 'disabled' ?>>↓</button>
      <button class="btn" name="do" value="toggle"><?= $c['active'] ? 'Hide' : 'Show' ?></button></form>
  </li><?php endforeach ?></ul>
<?php foot();
