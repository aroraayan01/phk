<?php
/* What customers said about what they received. Nothing shows in the shop until someone on the team has read it. */
require __DIR__ . '/../../app/admin.php';
$u = admin('products'); if (seller_of($u)) redirect('/admin/products.php');
const SHOWING = ['pending' => 'To check', 'shown' => 'In the shop', 'hidden' => 'Hidden'];
$show = isset(SHOWING[get('show')]) ? get('show') : ''; $page = max(1, (int) get('page', '1')); $per = 30;
if (is_post()) {
    $r = q1('SELECT r.*, p.name product FROM reviews r JOIN products p ON p.id = r.product_id WHERE r.id = ?', [(int) post('id')]); $do = post('do');
    if ($r && in_array($do, ['shown', 'hidden'], true)) {
        q('UPDATE reviews SET status = ?, reply = ? WHERE id = ?', [$do, clip(post('reply'), 400), $r['id']]);
        log_act($u, ($do === 'shown' ? 'Showed' : 'Hid') . " {$r['name']}'s review of {$r['product']} ({$r['stars']} out of 5)", '/admin/reviews.php'); flash($do === 'shown' ? 'It is in the shop now.' : 'It is hidden.');
    }
    redirect('/admin/reviews.php' . ($show !== '' ? "?show=$show" : ''));
}
$counts = q('SELECT status, COUNT(*) FROM reviews GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR); $all = $show === '' ? array_sum($counts) : (int) ($counts[$show] ?? 0);
$rows = q("SELECT r.*, p.name product, p.slug FROM reviews r JOIN products p ON p.id = r.product_id" . ($show !== '' ? ' WHERE r.status = ?' : '') . " ORDER BY r.status = 'pending' DESC, r.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $show !== '' ? [$show] : [])->fetchAll();
head('Reviews', 'products', $u); ?>
<div class="top"><h1>Reviews</h1><a class="btn" href="/admin/products.php">Back to Products</a></div>
<nav class="tabs"><a href="?"<?= $show === '' ? ' aria-current="page"' : '' ?>>All</a><?php foreach (SHOWING as $k => $label): ?><a href="?show=<?= $k ?>"<?= $show === $k ? ' aria-current="page"' : '' ?>><?= $label ?> <i><?= (int) ($counts[$k] ?? 0) ?></i></a><?php endforeach ?></nav>
<?php if (!$rows): ?><p class="none">No reviews here. Customers can write one from their order page once it is delivered.</p><?php else: ?>
<p><small>Hide abuse, spam and private details. Leave bad ratings up and answer them. Hiding a review because it is bad misleads buyers, and the law can treat that as an unfair trade practice.</small></p>
<?php foreach ($rows as $r): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
  <p><b class="stars" aria-label="<?= $r['stars'] ?> out of 5"><?= str_repeat('★', (int) $r['stars']) . str_repeat('☆', 5 - $r['stars']) ?></b> <?= go('products', '/admin/product.php?id=' . $r['slug'], $r['product'], 'go') ?> <span class="pill <?= $r['status'] === 'pending' ? 'new' : ($r['status'] === 'hidden' ? 'cancelled' : 'delivered') ?>"><?= SHOWING[$r['status']] ?></span></p>
  <p><?= $r['text'] !== '' ? h($r['text']) : '<small>No words, only stars.</small>' ?></p>
  <p><small><?= h($r['name']) ?>, <?= h($r['city']) ?>, <?= when($r['at'], 'j M Y') ?>, order <?= go('orders', '/admin/order.php?ref=' . $r['order_ref'], $r['order_ref']) ?></small></p>
  <?= field('Your answer (optional)', 'reply', $r['reply'], 'maxlength="400"', 'Shown under the review.') ?>
  <div class="row"><button class="btn red" name="do" value="shown"><?= $r['status'] === 'shown' ? 'Save answer' : 'Show in the shop' ?></button><?php if ($r['status'] !== 'hidden'): ?><button class="btn" name="do" value="hidden">Hide</button><?php endif ?></div>
</form><?php endforeach;
if ($all > $per): ?><p class="pages"><?php for ($i = 1; $i <= ceil($all / $per); $i++): ?><a <?= $i === $page ? 'aria-current="page"' : '' ?> href="?<?= h(http_build_query(array_filter(['show' => $show, 'page' => $i]))) ?>"><?= $i ?></a> <?php endfor ?></p><?php endif;
endif;
foot();
