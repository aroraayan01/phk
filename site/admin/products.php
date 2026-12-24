<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('products'); $sid = seller_of($u);
if (is_post()) {
    $id = (int) post('id'); $p = q1('SELECT * FROM products WHERE id = ?' . ($sid ? ' AND seller_id = ?' : ''), $sid ? [$id, $sid] : [$id]);
    if ($p && post('do') === 'toggle') { q('UPDATE products SET active = 1 - active WHERE id = ?', [$id]); log_act($u, ($p['active'] ? 'Hid ' : 'Showed ') . $p['name'], '/admin/product.php?id=' . rawurlencode($p['slug'])); }
    if ($p && !$sid && (post('do') === 'up' || post('do') === 'down')) transact(function () use ($id) {
        $ids = q('SELECT id FROM products ORDER BY sort, id')->fetchAll(PDO::FETCH_COLUMN); $at = array_search($id, array_map('intval', $ids), true); $to = $at + (post('do') === 'up' ? -1 : 1);
        if ($at === false || !isset($ids[$to])) return;
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        foreach ($ids as $n => $x) q('UPDATE products SET sort = ? WHERE id = ?', [$n, $x]);
    });
    redirect('/admin/products.php' . (get('show') !== '' ? '?show=' . rawurlencode(get('show')) : ''));
}
$show = in_array(get('show'), ['ours', 'sellers', 'pending'], true) && !($sid && get('show') !== 'pending') ? get('show') : '';
$where = match (true) { (bool) $sid => 'p.seller_id = ' . $sid, $show === 'ours' => 'p.seller_id IS NULL', $show === 'sellers' => 'p.seller_id IS NOT NULL', default => '1' };
if ($show === 'pending') $where .= " AND p.review = 'pending'";
$rows = q("SELECT p.*, s.name seller, s.status seller_status, (SELECT name FROM categories k WHERE k.id = p.category_id) cat, (SELECT img FROM colours c WHERE c.product_id = p.id ORDER BY sort LIMIT 1) img, (SELECT COUNT(*) FROM colours c WHERE c.product_id = p.id) colours,
    (SELECT SUM(qty) FROM stock s WHERE s.product_id = p.id) qty FROM products p LEFT JOIN sellers s ON s.id = p.seller_id WHERE $where ORDER BY p.sort, p.id")->fetchAll();
$pending = (int) qv("SELECT COUNT(*) FROM products WHERE review = 'pending'" . ($sid ? " AND seller_id = $sid" : ''));
$tab = fn($k, $label) => '<a href="?show=' . $k . '"' . ($show === $k ? ' aria-current="page"' : '') . ">$label</a>";
head('Products', 'products', $u); ?>
<div class="top"><h1><?= $sid ? 'Your products' : 'Products' ?></h1><div class="row"><?= $sid ? '' : '<a class="btn" href="/admin/reviews.php">Reviews</a><a class="btn" href="/admin/categories.php">Categories</a>' ?><a class="btn red" href="/admin/product.php">Add a product</a></div></div>
<?php if ($sid): ?><p>New products, and changes to name, price, photos or colours, are checked by the Pagal Hai Kya team before they show in the shop. Stock changes show at once.</p>
<?php else: ?><p>Products show inside their category, in this order. The first one is also the one people bargain for at the top of the home page.</p><?php endif ?>
<nav class="tabs"><a href="?" <?= $show === '' ? 'aria-current="page"' : '' ?>>All</a><?= $sid ? '' : $tab('ours', 'Ours') . $tab('sellers', "Sellers'") ?><?= $tab('pending', 'Waiting for approval ' . $pending) ?></nav>
<?php if (!$rows): ?><p class="none"><?= $show === 'pending' ? 'Nothing is waiting.' : 'No products yet.' ?></p><?php endif ?>
<ul class="goods"><?php foreach ($rows as $n => $p): $live = $p['active'] && $p['review'] === '' && (!$p['seller'] || $p['seller_status'] === 'active'); ?>
  <li class="<?= $live ? '' : 'off' ?>">
    <a class="thumb <?= h($p['bg']) ?>" href="/admin/product.php?id=<?= h($p['slug']) ?>"><img src="/<?= h($p['img'] ?? 'img/favicon.svg') ?>" alt=""></a>
    <div><a class="go" href="/admin/product.php?id=<?= h($p['slug']) ?>"><?= h($p['name']) ?></a><?= $p['sample'] ? ' <span class="pill test">Sample</span>' : '' ?>
      <?= $p['review'] === 'pending' ? ' <span class="pill new">Waiting for approval</span>' : ($p['review'] === 'refused' ? ' <span class="pill cancelled">Not approved</span>' : '') ?><br><?= h($p['what']) ?><br><small><?= $p['cat'] ? 'In ' . h($p['cat']) : '<b>No category</b>' ?></small><?= $p['seller'] && !$sid ? '<br><small>Seller: ' . h($p['seller']) . ($p['seller_status'] !== 'active' ? ' (' . h($p['seller_status']) . ')' : '') . '</small>' : '' ?></div>
    <div class="n"><b><?= rs((int) $p['price']) ?></b><br><small>lowest <?= rs((int) $p['floor']) ?></small></div>
    <div><small><?= $p['qty'] === null ? 'Stock not counted' : (int) $p['qty'] . ' in stock' ?><br><?= $p['colours'] ?> <?= (int) $p['colours'] === 1 ? 'colour' : 'colours' ?></small></div>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>">
      <?php if (!$sid && $show === ''): ?><button class="btn" name="do" value="up" aria-label="Move <?= h($p['name']) ?> up" <?= $n ? '' : 'disabled' ?>>↑</button><button class="btn" name="do" value="down" aria-label="Move <?= h($p['name']) ?> down" <?= isset($rows[$n + 1]) ? '' : 'disabled' ?>>↓</button><?php endif ?>
      <button class="btn" name="do" value="toggle"><?= $p['active'] ? 'Hide' : 'Show' ?></button></form>
  </li><?php endforeach ?></ul>
<?php foot();
