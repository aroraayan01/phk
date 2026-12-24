<?php
/* Add or edit one category: its name, picture, googly eyes and colour on the home page. */
require __DIR__ . '/../../app/admin.php';
$u = admin('products');
if (seller_of($u)) redirect('/admin/products.php');
const BGS = ['sky' => 'Sky', 'haldi' => 'Yellow', 'pink' => 'Pink', 'mint' => 'Mint'];
$c = get('id') !== '' ? q1('SELECT * FROM categories WHERE slug = ?', [get('id')]) : null;
if (get('id') !== '' && !$c) { flash('That category was not found.', 'bad'); redirect('/admin/categories.php'); }
$v = $c ?? ['name' => '', 'what' => '', 'says' => '', 'bg' => 'sky', 'img' => '', 'flat' => 0, 'eyes' => '[0.4,0.3,0.55,0.3,0.06]', 'active' => 1, 'size_help' => ''];
$errors = [];
if (is_post() && $c && post('do') === 'delete') {
    if (qv('SELECT 1 FROM products WHERE category_id = ?', [$c['id']])) flash('Move its products to another category first.', 'bad');
    else { q('DELETE FROM categories WHERE id = ?', [$c['id']]); log_act($u, "Deleted category {$c['name']}"); flash('Deleted.'); redirect('/admin/categories.php'); }
    redirect('/admin/category.php?id=' . rawurlencode($c['slug']));
}
if (is_post()) {
    foreach (['name' => 30, 'what' => 50, 'says' => 80] as $k => $max) $v[$k] = clip(post($k), $max);
    $v['size_help'] = trim(mb_substr(str_replace("\r", '', post('size_help')), 0, 800));
    $v['bg'] = isset(BGS[post('bg')]) ? post('bg') : 'sky'; $v['active'] = (int) (post('active') === '1');
    $e = json_decode(post('eyes'), true); $v['eyes'] = is_array($e) && count($e) === 5 && !array_filter($e, fn($n) => !is_numeric($n) || $n < 0 || $n > 1) ? json_encode(array_map(fn($n) => round((float) $n, 4), $e)) : '[]';
    if (preg_match('#^uploads/[a-f0-9]{20}\.webp$#', post('img')) && is_file(ROOT . '/site/' . post('img'))) { $v['img'] = post('img'); $v['flat'] = (int) post('flat'); }   // uploaded before another box was wrong
    $err = $_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_OK) { try { [$v['img'], $flat] = save_photo($_FILES['photo']['tmp_name'], (int) $_FILES['photo']['size']); $v['flat'] = (int) $flat; } catch (RuntimeException $x) { $errors[] = $x->getMessage(); } }
    elseif ($err !== UPLOAD_ERR_NO_FILE) $errors[] = 'The photo did not upload. It may be too large.';
    if ($v['name'] === '') $errors[] = 'Give the category a name, like "Batua".';
    if ($v['what'] === '') $errors[] = 'Say what is in it, like "Wallets".';
    if ($v['img'] === '') $errors[] = 'Add a photo. It is the tile on the home page.';
    if (!$errors) {
        $vals = [$v['name'], $v['what'], $v['says'], $v['bg'], $v['img'], (int) $v['flat'], $v['eyes'], $v['active'], $v['size_help']];
        if ($c) { q('UPDATE categories SET name=?, what=?, says=?, bg=?, img=?, flat=?, eyes=?, active=?, size_help=? WHERE id=?', [...$vals, $c['id']]); $s = $c['slug']; }
        else {
            $s = $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($v['name'])) ?? '', '-') ?: 'category'; $n = 2;
            while (qv('SELECT 1 FROM categories WHERE slug = ?', [$s])) $s = $base . '-' . $n++;
            q('INSERT INTO categories (name, what, says, bg, img, flat, eyes, active, size_help, slug, sort) VALUES (?,?,?,?,?,?,?,?,?,?, (SELECT COALESCE(MAX(sort), -1) + 1 FROM categories))', [...$vals, $s]);
        }
        log_act($u, ($c ? 'Edited category ' : 'Added category ') . $v['name'], '/admin/category.php?id=' . rawurlencode($s));
        flash($c ? 'Saved.' : 'Category added. Now add products to it.'); redirect('/admin/category.php?id=' . rawurlencode($s));
    }
}
$products = $c ? q('SELECT p.slug, p.name, p.what, p.price, p.active, p.review FROM products p WHERE p.category_id = ? ORDER BY p.sort, p.id', [$c['id']])->fetchAll() : [];
head($c ? $c['name'] : 'Add a category', 'products', $u); ?>
<div class="top"><h1><?= $c ? h($c['name']) : 'Add a category' ?></h1><div class="row"><a class="btn" href="/admin/categories.php">All categories</a><?php if ($c): ?><a class="btn" href="/category.php?c=<?= h($c['slug']) ?>" target="_blank" rel="noopener">See it in the shop</a><?php endif ?></div></div>
<?php if ($errors): ?><div class="flash bad" role="alert"><?= implode('<br>', array_map('h', array_unique($errors))) ?></div><?php endif ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="img" value="<?= h($v['img']) ?>"><input type="hidden" name="flat" value="<?= (int) $v['flat'] ?>">
<div class="cols">
  <section>
    <div class="card">
      <div class="pair"><?= field('Name', 'name', $v['name'], 'maxlength="30" required placeholder="Batua"', 'Big on the tile.') ?><?= field('What is in it', 'what', $v['what'], 'maxlength="50" required placeholder="Wallets"') ?></div>
      <?= field('Its line', 'says', $v['says'], 'maxlength="80" placeholder="Khaali bhi accha lagta hoon."', 'Shows when someone points at the tile.') ?>
      <label class="f"><span>How to pick a size (optional)</span><textarea name="size_help" rows="4" maxlength="800" placeholder="Apni purani belt naap: buckle ke sire se us chhed tak jo tu use karta hai."><?= h($v['size_help']) ?></textarea><small>Shows next to the sizes on every product in this category.</small></label>
      <label class="f"><span>Photo</span><input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp"><small><?= $v['img'] ? 'Choose a new one to replace it. ' : '' ?>Background removed looks best. It is drawn 9 wide by 10 tall.</small></label>
      <fieldset><legend>Tile colour</legend><?php foreach (BGS as $k => $t): ?><label class="tint <?= $k ?>"><input type="radio" name="bg" value="<?= $k ?>" <?= $v['bg'] === $k ? 'checked' : '' ?>><span><?= $t ?></span></label><?php endforeach ?></fieldset>
      <label class="check"><input type="checkbox" name="active" value="1" <?= $v['active'] ? 'checked' : '' ?>> Show it on the home page</label>
    </div>
    <?php if ($c): ?><div class="card"><div class="top"><h2>Products in it</h2><a class="btn" href="/admin/product.php?cat=<?= h($c['slug']) ?>">Add a product here</a></div>
      <?php if (!$products): ?><p>None yet. It stays off the home page until something in it is on sale.</p><?php else: ?><ul class="log"><?php foreach ($products as $p): ?>
        <li class="person"><a class="go" href="/admin/product.php?id=<?= h($p['slug']) ?>"><?= h($p['name']) ?></a><span><?= rs((int) $p['price']) ?><?= !$p['active'] ? ' · hidden' : ($p['review'] !== '' ? ' · waiting for approval' : '') ?></span></li><?php endforeach ?></ul><?php endif ?></div><?php endif ?>
  </section>
  <aside>
    <div class="card"><h2>Googly eyes</h2>
      <div class="stage <?= h($v['bg']) ?>" id="stage"><img alt="" class="<?= $v['flat'] == 1 ? 'flat' : '' ?>" <?= $v['img'] ? 'src="/' . h($v['img']) . '"' : 'hidden' ?>><span class="eye" tabindex="0" role="slider" aria-label="Left eye"><u></u></span><span class="eye" tabindex="0" role="slider" aria-label="Right eye"><u></u></span></div>
      <p><small>Drag the eyes to where they look funniest. Arrow keys work too.</small></p>
      <label class="f"><span>Eye size</span><input type="range" id="eyesize" min="3" max="12" step="0.2"></label>
      <label class="check"><input type="checkbox" id="noeyes"> No eyes on this one</label><input type="hidden" name="eyes" value="<?= h($v['eyes']) ?>"></div>
    <button class="btn red wide">Save category</button>
  </aside>
</div></form>
<?php if ($c && !$products): ?><form method="post" onsubmit="return confirm('Delete this category?')"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link">Delete this category</button></form><?php endif ?>
<script type="module">
import { eyeEditor } from '/js/admin-eyes.js'
eyeEditor()
const pic = document.querySelector('#stage img')
document.querySelector('#photo').addEventListener('change', e => { const f = e.target.files[0]; if (f) { pic.src = URL.createObjectURL(f); pic.hidden = false; pic.className = 'flat' } })
</script>
<?php foot();
