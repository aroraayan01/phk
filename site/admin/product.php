<?php
require __DIR__ . '/../../app/admin.php';
$u = admin();
const TILES = ['sky' => 'Sky', 'haldi' => 'Yellow', 'pink' => 'Pink', 'mint' => 'Mint'];
$p = get('id') !== '' ? q1('SELECT * FROM products WHERE slug = ?', [get('id')]) : null;
if (get('id') !== '' && !$p) { flash('That product was not found.', 'bad'); redirect('/admin/products.php'); }
$slug = fn(string $s) => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)) ?? '', '-') ?: 'item';

// what the form shows: the saved product, or what was just typed if something was wrong
$v = $p ?? ['name' => '', 'what' => '', 'price' => '', 'floor' => '', 'bg' => 'sky', 'says' => '', 'size' => '', 'fits' => '', 'eyes' => '[0.4,0.3,0.55,0.3,0.06]', 'sizes' => '[]', 'active' => 1];
$v['sizes'] = implode(', ', json_decode($v['sizes'], true) ?: []);
$colours = $p ? q('SELECT * FROM colours WHERE product_id = ? ORDER BY sort, rowid', [$p['id']])->fetchAll() : []; $stock = [];
if ($p) foreach (q('SELECT * FROM stock WHERE product_id = ?', [$p['id']]) as $s) $stock[$s['ckey']][$s['size']] = $s['qty'];
foreach ($colours as &$c) $c['stock'] = (object) ($stock[$c['ckey']] ?? []);
unset($c);
$errors = [];

if (is_post() && post('do') === 'delete' && $p) {
    q('DELETE FROM products WHERE id = ?', [$p['id']]); flash($p['name'] . ' deleted. Old orders keep their copy.'); redirect('/admin/products.php');
}
if (is_post()) {
    foreach (['name' => 40, 'what' => 60, 'says' => 80, 'size' => 80, 'fits' => 120] as $k => $max) $v[$k] = clip(post($k), $max);
    $v['price'] = (int) preg_replace('/\D/', '', post('price')); $v['floor'] = (int) preg_replace('/\D/', '', post('floor')); $v['bg'] = isset(TILES[post('bg')]) ? post('bg') : 'sky'; $v['active'] = (int) (post('active') === '1');
    $sizes = array_values(array_unique(array_filter(array_map(fn($s) => clip($s, 12), explode(',', post('sizes'))), fn($s) => $s !== ''))); $v['sizes'] = implode(', ', $sizes);
    $e = json_decode(post('eyes'), true); $v['eyes'] = is_array($e) && count($e) === 5 && !array_filter($e, fn($n) => !is_numeric($n) || $n < 0 || $n > 1) ? json_encode(array_map(fn($n) => round((float) $n, 4), $e)) : '[]';
    if ($v['name'] === '') $errors[] = 'Give the product a name.';
    if ($v['what'] === '') $errors[] = 'Say what it is, like "Bifold wallet".';
    if ($v['price'] < 1) $errors[] = 'Set the price.';
    if ($v['floor'] < 1 || $v['floor'] > $v['price']) $errors[] = 'The lowest price must be between ₹1 and the price.';

    $old = array_column($colours, null, 'ckey'); $colours = []; $used = [];
    foreach (is_array($_POST['c'] ?? null) ? array_slice($_POST['c'], 0, 12, true) : [] as $i => $row) {
        if (!is_array($row)) continue;
        $name = clip((string) ($row['name'] ?? ''), 30); $key = isset($old[$row['key'] ?? '']) ? $row['key'] : $slug($name);
        while (isset($used[$key])) $key .= '-2';
        $used[$key] = true; $was = $old[$row['key'] ?? ''] ?? null;
        // a photo uploaded just before another field was wrong is kept, so it need not be chosen again
        $kept = preg_match('#^uploads/[a-f0-9]{20}\.webp$#', (string) ($row['img'] ?? '')) && is_file(ROOT . '/site/' . $row['img']);
        $c = ['ckey' => $key, 'name' => $name, 'hex' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($row['hex'] ?? '')) ? $row['hex'] : '#b8621f', 'img' => $kept ? $row['img'] : ($was['img'] ?? ''), 'flat' => $kept ? (int) ($row['flat'] ?? 0) : (int) ($was['flat'] ?? 0), 'stock' => [], 'was' => []];
        // _ is the box of a product without sizes
        foreach (['stock', 'was'] as $k) foreach (is_array($row[$k] ?? null) ? $row[$k] : [] as $size => $n) if (is_string($n) && preg_match('/^\d{1,5}$/', trim($n))) $c[$k][$size === '_' ? '' : (string) $size] = (int) $n;
        if ($name === '') $errors[] = 'Give every colour a name.';
        $err = $_FILES['photo']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_OK) { try { [$c['img'], $flat] = save_photo($_FILES['photo']['tmp_name'][$i], (int) $_FILES['photo']['size'][$i]); $c['flat'] = (int) $flat; } catch (RuntimeException $x) { $errors[] = ($name ?: 'Photo') . ': ' . $x->getMessage(); } }
        elseif ($err !== UPLOAD_ERR_NO_FILE) $errors[] = ($name ?: 'Photo') . ': the photo did not upload. It may be too large.';
        if ($c['img'] === '') $errors[] = 'Add a photo for ' . ($name ?: 'every colour') . '.';
        $c['stock'] = (object) $c['stock']; $c['was'] = (object) $c['was']; $colours[] = $c;
    }
    if (!$colours) $errors[] = 'Add at least one colour with a photo.';

    if (!$errors) {
        $to = transact(function () use ($p, $v, $sizes, $colours, $slug) {
            $vals = [$v['name'], $v['what'], $v['price'], $v['floor'], $v['bg'], $v['says'], $v['size'], $v['fits'], $v['eyes'], json_encode($sizes, JSON_UNESCAPED_UNICODE), $v['active']];
            if ($p) { $id = (int) $p['id']; $s = $p['slug']; q('UPDATE products SET name=?, what=?, price=?, floor=?, bg=?, says=?, size=?, fits=?, eyes=?, sizes=?, active=?, sample=0 WHERE id=?', [...$vals, $id]); }
            else {
                $s = $base = $slug($v['name']); $n = 2; while (qv('SELECT 1 FROM products WHERE slug = ?', [$s])) $s = $base . '-' . $n++;
                q('INSERT INTO products (name, what, price, floor, bg, says, size, fits, eyes, sizes, active, slug, sort) VALUES (?,?,?,?,?,?,?,?,?,?,?,?, (SELECT COALESCE(MAX(sort), -1) + 1 FROM products))', [...$vals, $s]); $id = (int) db()->lastInsertId();
            }
            $now = []; foreach (q('SELECT * FROM stock WHERE product_id = ?', [$id])->fetchAll() as $s2) $now[$s2['ckey']][$s2['size']] = (int) $s2['qty'];
            q('DELETE FROM colours WHERE product_id = ?', [$id]); q('DELETE FROM stock WHERE product_id = ?', [$id]);
            foreach ($colours as $n => $c) {
                q('INSERT INTO colours (product_id, ckey, name, hex, img, flat, sort) VALUES (?,?,?,?,?,?,?)', [$id, $c['ckey'], $c['name'], $c['hex'], $c['img'], $c['flat'], $n]);
                $was = (array) $c['was'];
                // a count nobody touched stays at today's number, not the one from when the page opened
                foreach ((array) $c['stock'] as $size => $qty) if ($sizes ? in_array((string) $size, $sizes, true) : (string) $size === '') q('INSERT INTO stock (product_id, ckey, size, qty) VALUES (?,?,?,?)', [$id, $c['ckey'], (string) $size, $qty === ($was[$size] ?? null) ? $now[$c['ckey']][$size] ?? $qty : $qty]);
            }
            return $s;
        });
        flash('Saved.' . ($v['active'] ? ' It is in the shop now.' : ' It is hidden from the shop.')); redirect('/admin/product.php?id=' . rawurlencode($to));
    }
}
head($p ? $p['name'] : 'Add a product', 'products', $u); ?>
<div class="top"><h1><?= $p ? h($p['name']) : 'Add a product' ?></h1><?php if ($p && $p['active']): ?><a class="btn" href="/product.html?p=<?= h($p['slug']) ?>" target="_blank" rel="noopener">See it in the shop</a><?php endif ?></div>
<?php if ($errors): ?><div class="flash bad" role="alert"><?= implode('<br>', array_map('h', array_unique($errors))) ?></div><?php endif ?>
<form method="post" enctype="multipart/form-data" id="product"><?= csrf_field() ?>
<div class="cols">
  <section>
    <div class="card">
      <div class="pair"><?= field('Name', 'name', $v['name'], 'maxlength="40" required placeholder="Batua"') ?><?= field('What it is', 'what', $v['what'], 'maxlength="60" required placeholder="Bifold wallet"') ?></div>
      <div class="pair"><?= field('Price (₹)', 'price', $v['price'], 'inputmode="numeric" required') ?><?= field('Lowest price (₹)', 'floor', $v['floor'], 'inputmode="numeric" required', 'The wallet never goes below this.') ?></div>
      <?= field('Its line', 'says', $v['says'], 'maxlength="80" placeholder="Khaali bhi accha lagta hoon."', 'What the product says about itself in the shop.') ?>
      <div class="pair"><?= field('Measurements', 'size', $v['size'], 'maxlength="80" placeholder="11 x 9.4 cm"') ?><?= field('Fits', 'fits', $v['fits'], 'maxlength="120" placeholder="8 cards, notes"') ?></div>
      <?= field('Sizes to choose from', 'sizes', $v['sizes'], 'placeholder="30, 32, 34"', 'Only for things like belts. Separate with commas, or leave empty.') ?>
    </div>
    <div class="card"><h2>Colours, photos and stock</h2>
      <p>Photos with the background removed look best. A plain white background works too. Leave stock empty if you don't want to count it.</p>
      <div id="colours"></div><button type="button" class="btn" id="more">Add a colour</button></div>
  </section>
  <aside>
    <div class="card"><h2>Googly eyes</h2>
      <div class="stage <?= h($v['bg']) ?>" id="stage"><img alt=""><span class="eye" tabindex="0" role="slider" aria-label="Left eye"><u></u></span><span class="eye" tabindex="0" role="slider" aria-label="Right eye"><u></u></span></div>
      <p><small>Drag the eyes to where they look funniest. Arrow keys work too.</small></p>
      <label class="f"><span>Eye size</span><input type="range" id="eyesize" min="3" max="12" step="0.2"></label>
      <label class="check"><input type="checkbox" id="noeyes"> No eyes on this one</label><input type="hidden" name="eyes" value="<?= h($v['eyes']) ?>"></div>
    <div class="card"><fieldset><legend>Background</legend><?php foreach (TILES as $k => $t): ?><label class="tint <?= $k ?>"><input type="radio" name="bg" value="<?= $k ?>" <?= $v['bg'] === $k ? 'checked' : '' ?>><span><?= $t ?></span></label><?php endforeach ?></fieldset>
      <label class="check"><input type="checkbox" name="active" value="1" <?= $v['active'] ? 'checked' : '' ?>> Show it in the shop</label></div>
    <button class="btn red wide">Save product</button>
  </aside>
</div></form>
<?php if ($p): ?><form method="post" onsubmit="return confirm('Delete this product? This cannot be undone. Use Hide if you may want it back.')"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link">Delete this product</button></form><?php endif ?>
<script type="application/json" id="data"><?= json_encode($colours, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="/js/admin-product.js"></script>
<?php foot();
