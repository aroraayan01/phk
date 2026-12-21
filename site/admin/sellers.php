<?php
/* Sellers: makers who sell through the shop. Applications, who is active, and what each is owed. */
require __DIR__ . '/../../app/sellers.php';
$u = admin('sellers');
if (is_post() && post('do') === 'add') {
    $name = clip(post('name'), 60);
    if ($name === '') flash('Give the seller a shop name.', 'bad');
    elseif (qv('SELECT 1 FROM sellers WHERE name = ? COLLATE NOCASE', [$name])) flash('A seller with that name already exists.', 'bad');
    else { q('INSERT INTO sellers (name, commission) VALUES (?, ?)', [$name, (int) setting('default_commission')]); $id = (int) db()->lastInsertId(); log_act($u, "Added seller $name", "/admin/seller.php?id=$id"); flash("$name added. Fill in their details and make them a login."); redirect("/admin/seller.php?id=$id"); }
    redirect('/admin/sellers.php');
}
$show = in_array(get('show'), ['applied', 'paused', 'refused'], true) ? get('show') : 'active';
$rows = q('SELECT s.*, (SELECT COUNT(*) FROM products p WHERE p.seller_id = s.id) products, (SELECT COUNT(*) FROM products p WHERE p.seller_id = s.id AND p.review = ?) pending,
    (SELECT COUNT(*) FROM orders o WHERE o.seller_id = s.id AND o.test = 0 AND o.status IN (?, ?)) open FROM sellers s WHERE s.status = ? ORDER BY s.name', ['pending', 'new', 'confirmed', $show])->fetchAll();
$counts = q('SELECT status, COUNT(*) FROM sellers GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$label = ['active' => 'Active', 'applied' => 'Applications', 'paused' => 'Paused', 'refused' => 'Turned down'];
head('Sellers', 'sellers', $u); ?>
<div class="top"><h1>Sellers</h1></div>
<p>Sellers add their own products (you approve them), ship their own orders, and see only their own things. The shop keeps a commission on each sale.<?= setting('sellers_open') === '1' ? ' Makers can apply on <a href="/sell.php" target="_blank" rel="noopener">pagalhaikya.com/sell.php</a>.' : (can('settings', $u) ? ' Switch on the "Sell with us" form in <a href="/admin/settings.php">Settings</a> to take applications.' : '') ?></p>
<nav class="tabs"><?php foreach ($label as $k => $l): ?><a href="?show=<?= $k ?>" <?= $show === $k ? 'aria-current="page"' : '' ?>><?= $l ?> <?= $counts[$k] ?? 0 ?></a><?php endforeach ?></nav>
<div class="cols"><section>
<?php if (!$rows): ?><p class="none"><?= $show === 'applied' ? 'No applications.' : 'Nobody here.' ?></p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Seller</th><th>Products</th><th class="n">Orders to ship</th><?= $show === 'applied' ? '<th>Applied</th>' : '<th class="n">Owed now</th>' ?></tr></thead><tbody><?php foreach ($rows as $s): ?>
  <tr><td><a class="go" href="/admin/seller.php?id=<?= $s['id'] ?>"><?= h($s['name']) ?></a><br><small><?= h(implode(', ', array_filter([$s['person'], $s['city']]))) ?></small></td>
    <td><?= (int) $s['products'] ?><?= $s['pending'] ? ' <span class="pill new">' . (int) $s['pending'] . ' to approve</span>' : '' ?></td><td class="n"><?= (int) $s['open'] ?></td>
    <td class="n"><?= $show === 'applied' ? '<small>' . when($s['created_at'], 'j M Y') . '</small>' : '<b>' . rs(seller_money((int) $s['id'])[2]) . '</b>' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
</section><aside>
  <form method="post" class="card"><h2>Add a seller</h2><?= csrf_field() ?><input type="hidden" name="do" value="add"><?= field('Shop name', 'name', '', 'required maxlength="60"', 'Customers see this on the product page as "Banane wala".') ?><button class="btn">Add</button></form>
</aside></div>
<?php foot();
