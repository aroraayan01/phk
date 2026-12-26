<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('products'); $sid = seller_of($u);
const TILES = ['sky' => 'Sky', 'haldi' => 'Yellow', 'pink' => 'Pink', 'mint' => 'Mint'];
$p = get('id') !== '' ? q1('SELECT * FROM products WHERE slug = ?', [get('id')]) : null;
if (get('id') !== '' && (!$p || ($sid && (int) $p['seller_id'] !== $sid))) { flash('That product was not found.', 'bad'); redirect('/admin/products.php'); }
$seller = $p && $p['seller_id'] ? q1('SELECT id, name, status FROM sellers WHERE id = ?', [$p['seller_id']]) : null;
$link = fn($slug) => '/admin/product.php?id=' . rawurlencode($slug);
// what the team checks before a seller's change goes live
$look = fn(array $x, array $cs, array $more) => hash('sha256', json_encode([(int) ($x['category_id'] ?? 0), $x['name'], $x['what'], (int) $x['price'], (int) $x['floor'], $x['says'], $x['size'], $x['fits'], $x['sizes'], $x['bg'], $x['eyes'], array_map(fn($c) => [$c['name'], $c['hex'], $c['img']], $cs), $x['origin'], $x['material'], $more]));

if (is_post() && $p && !$sid && in_array(post('do'), ['approve', 'refuse'], true)) {
    $ok = post('do') === 'approve'; $note = clip(post('review_note'), 300);
    if (!$ok && $note === '') { flash('Tell the seller what to fix.', 'bad'); redirect($link($p['slug'])); }
    q('UPDATE products SET review = ?, review_note = ? WHERE id = ?', [$ok ? '' : 'refused', $ok ? '' : $note, $p['id']]);
    log_act($u, ($ok ? 'Approved ' : 'Did not approve ') . $p['name'] . ($seller ? " from {$seller['name']}" : ''), $link($p['slug']));
    flash($ok ? ($p['active'] ? 'Approved. It is in the shop now.' : 'Approved. It shows once the seller switches it on.') : 'Sent back to the seller with your note.');
    redirect($link($p['slug']));
}
$slug = fn(string $s) => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)) ?? '', '-') ?: 'item';

// what the form shows: the saved product, or what was just typed if something was wrong
$v = $p ?? ['name' => '', 'what' => '', 'price' => '', 'floor' => '', 'bg' => 'sky', 'says' => '', 'size' => '', 'fits' => '', 'eyes' => '[0.4,0.3,0.55,0.3,0.06]', 'sizes' => '[]', 'active' => 1, 'category_id' => qv('SELECT id FROM categories WHERE slug = ?', [get('cat')]) ?: null, 'cost' => 0, 'hsn' => '4202', 'gst' => '', 'origin' => 'India', 'material' => ''];
$v['sizes'] = implode(', ', json_decode($v['sizes'], true) ?: []);
$colours = $p ? q('SELECT * FROM colours WHERE product_id = ? ORDER BY sort, rowid', [$p['id']])->fetchAll() : []; $stock = [];
$more = $p ? q('SELECT id, img, flat FROM photos WHERE product_id = ? ORDER BY sort, id', [$p['id']])->fetchAll() : [];
$before = $p ? $look($v, $colours, array_column($more, 'img')) : '';
if ($p) foreach (q('SELECT * FROM stock WHERE product_id = ?', [$p['id']]) as $s) $stock[$s['ckey']][$s['size']] = $s['qty'];
foreach ($colours as &$c) $c['stock'] = (object) ($stock[$c['ckey']] ?? []);
unset($c);
$errors = [];

if (is_post() && post('do') === 'delete' && $p) {
    transact(function () use ($p) {   // old orders let go of it first, because SQLite may give its number to the next product
        q('UPDATE order_items SET product_id = NULL WHERE product_id = ?', [$p['id']]); q('DELETE FROM products WHERE id = ?', [$p['id']]); q('DELETE FROM stock_moves WHERE product_id = ?', [$p['id']]);
    });
    log_act($u, "Deleted {$p['name']}"); flash($p['name'] . ' deleted. Old orders keep their copy.'); redirect('/admin/products.php');
}
if (is_post()) {
    foreach (['name' => 40, 'what' => 60, 'says' => 80, 'size' => 80, 'fits' => 120, 'origin' => 40, 'material' => 40] as $k => $max) $v[$k] = clip(post($k), $max);
    $v['price'] = (int) preg_replace('/\D/', '', post('price')); $v['floor'] = (int) preg_replace('/\D/', '', post('floor')); $v['bg'] = isset(TILES[post('bg')]) ? post('bg') : 'sky'; $v['active'] = (int) (post('active') === '1');
    if (!$sid) $v['cost'] = (int) preg_replace('/\D/', '', post('cost'));
    $v['hsn'] = substr((string) preg_replace('/\D/', '', post('hsn')), 0, 8); $v['gst'] = gst_rate(post('gst'));
    $v['category_id'] = qv('SELECT id FROM categories WHERE slug = ?', [post('category')]) ?: null;
    $sizes = array_values(array_unique(array_filter(array_map(fn($s) => clip($s, 12), explode(',', post('sizes'))), fn($s) => $s !== ''))); $v['sizes'] = implode(', ', $sizes);
    $e = json_decode(post('eyes'), true); $v['eyes'] = is_array($e) && count($e) === 5 && !array_filter($e, fn($n) => !is_numeric($n) || $n < 0 || $n > 1) ? json_encode(array_map(fn($n) => round((float) $n, 4), $e)) : '[]';
    if (!$v['category_id']) $errors[] = 'Choose a category for it.';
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
    // extra photos: the ones kept, then the new ones. Already uploaded ones survive a mistake in another box.
    $drop = is_array($_POST['drop'] ?? null) ? $_POST['drop'] : []; $have = array_column($more, null, 'img'); $keep = [];
    foreach (is_array($_POST['more'] ?? null) ? $_POST['more'] : [] as $src) if (is_string($src) && !in_array($src, $drop, true) && (isset($have[$src]) || (preg_match('#^uploads/[a-f0-9]{20}\.webp$#', $src) && is_file(ROOT . '/site/' . $src)))) $keep[$src] = ['img' => $src, 'flat' => $have[$src]['flat'] ?? 2];
    foreach (is_array($_FILES['extra']['error'] ?? null) ? $_FILES['extra']['error'] : [] as $n => $err) {
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if (count($keep) >= 8) { $errors[] = 'Eight more photos is the most. Remove one first.'; break; }
        if ($err !== UPLOAD_ERR_OK) { $errors[] = 'One of the extra photos did not upload. It may be too large.'; continue; }
        try { [$src, $flat] = save_photo($_FILES['extra']['tmp_name'][$n], (int) $_FILES['extra']['size'][$n]); $keep[$src] = ['img' => $src, 'flat' => (int) $flat]; } catch (RuntimeException $x) { $errors[] = $x->getMessage(); }
    }
    $more = array_values($keep);

    if (!$errors) {
        // a seller's new product, or a change customers would notice, waits for the team; stock alone does not
        $review = $p ? $p['review'] : ''; $note = $p ? $p['review_note'] : '';
        if ($sid && (!$p || $look($v, $colours, array_column($more, 'img')) !== $before || $review === 'refused')) { $review = 'pending'; $note = ''; }
        $v['sizes'] = json_encode($sizes, JSON_UNESCAPED_UNICODE);
        $to = transact(function () use ($p, $v, $sizes, $colours, $more, $slug, $sid, $review, $note, $u) {
            $vals = [$v['name'], $v['what'], $v['price'], $v['floor'], $v['bg'], $v['says'], $v['size'], $v['fits'], $v['eyes'], $v['sizes'], $v['active'], (int) $v['cost'], $v['hsn'] ?: '4202', $v['gst'], $review, $note, $v['category_id'], $v['origin'], $v['material']];
            if ($p) { $id = (int) $p['id']; $s = $p['slug']; q('UPDATE products SET name=?, what=?, price=?, floor=?, bg=?, says=?, size=?, fits=?, eyes=?, sizes=?, active=?, cost=?, hsn=?, gst=?, review=?, review_note=?, category_id=?, origin=?, material=?, sample=0 WHERE id=?', [...$vals, $id]); }
            else {
                $s = $base = $slug($v['name']); $n = 2; while (qv('SELECT 1 FROM products WHERE slug = ?', [$s])) $s = $base . '-' . $n++;
                q('INSERT INTO products (name, what, price, floor, bg, says, size, fits, eyes, sizes, active, cost, hsn, gst, review, review_note, category_id, origin, material, seller_id, slug, sort) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, (SELECT COALESCE(MAX(sort), -1) + 1 FROM products))', [...$vals, $sid, $s]); $id = (int) db()->lastInsertId();
            }
            q('DELETE FROM photos WHERE product_id = ?', [$id]); foreach ($more as $n => $m) q('INSERT INTO photos (product_id, img, flat, sort) VALUES (?, ?, ?, ?)', [$id, $m['img'], $m['flat'], $n]);
            $now = []; foreach (q('SELECT * FROM stock WHERE product_id = ?', [$id])->fetchAll() as $s2) $now[$s2['ckey']][$s2['size']] = $s2;
            q('DELETE FROM colours WHERE product_id = ?', [$id]); q('DELETE FROM stock WHERE product_id = ?', [$id]);
            foreach ($colours as $n => $c) {
                q('INSERT INTO colours (product_id, ckey, name, hex, img, flat, sort) VALUES (?,?,?,?,?,?,?)', [$id, $c['ckey'], $c['name'], $c['hex'], $c['img'], $c['flat'], $n]);
                $was = (array) $c['was'];
                foreach ((array) $c['stock'] as $size => $qty) {
                    $size = (string) $size;
                    if ($sizes ? !in_array($size, $sizes, true) : $size !== '') continue;
                    $old = $now[$c['ckey']][$size] ?? null;
                    // a count nobody touched stays at today's number, not the one from when the page opened
                    $final = $old && $qty === ($was[$size] ?? null) ? (int) $old['qty'] : $qty;
                    q('INSERT INTO stock (product_id, ckey, size, qty, sku, low_at) VALUES (?,?,?,?,?,?)', [$id, $c['ckey'], $size, $final, $old['sku'] ?? '', $old['low_at'] ?? null]);
                    stock_log($id, $c['ckey'], $size, $final - (int) ($old['qty'] ?? 0), $final, $old ? 'Changed on the product page' : 'Started counting', '', $u['name']);
                    unset($now[$c['ckey']][$size]);
                }
            }
            foreach ($now as $ck => $rows) foreach ($rows as $size => $old) stock_log($id, (string) $ck, (string) $size, -(int) $old['qty'], 0, 'No longer counted', '', $u['name']);
            return $s;
        });
        log_act($u, ($p ? 'Edited ' : 'Added ') . $v['name'], $link($to));
        flash('Saved.' . ($review === 'pending' ? ' The Pagal Hai Kya team will check it before it shows in the shop.' : ($v['active'] ? ' It is in the shop now.' : ' It is hidden from the shop.'))); redirect($link($to));
    }
}
head($p ? $p['name'] : 'Add a product', 'products', $u); ?>
<div class="top"><h1><?= $p ? h($p['name']) : 'Add a product' ?></h1><?php if ($p && $p['active'] && $p['review'] === ''): ?><a class="btn" href="/product.php?p=<?= h($p['slug']) ?>" target="_blank" rel="noopener">See it in the shop</a><?php endif ?></div>
<?php if ($seller && !$sid): ?><p>From seller <?= go('sellers', '/admin/seller.php?id=' . $seller['id'], $seller['name']) ?><?= $seller['status'] !== 'active' ? ' (' . h($seller['status']) . ', so it is not showing)' : '' ?>.</p><?php endif ?>
<?php if ($p && $p['review'] === 'pending'): ?>
  <?php if ($sid): ?><p class="flash warn">Waiting for the Pagal Hai Kya team to check it. It is not in the shop yet.</p>
  <?php else: ?><div class="card review"><h2>Waiting for your approval</h2><p>Check the photos, the price and the lowest price, then approve it or send it back.</p>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="do" value="approve"><button class="btn red">Approve</button></form>
    <form method="post" class="gap"><?= csrf_field() ?><input type="hidden" name="do" value="refuse"><?= field('Or send it back with a note', 'review_note', '', 'maxlength="300" placeholder="The photo is blurry. The lowest price is too low."') ?><button class="btn">Send back</button></form></div><?php endif ?>
<?php elseif ($p && $p['review'] === 'refused'): ?><p class="flash bad">Not approved: <?= h($p['review_note']) ?><?= $sid ? ' Fix it and save again to send it back.' : '' ?></p><?php endif ?>
<?php if ($errors): ?><div class="flash bad" role="alert"><?= implode('<br>', array_map('h', array_unique($errors))) ?></div><?php endif ?>
<form method="post" enctype="multipart/form-data" id="product"><?= csrf_field() ?>
<div class="cols">
  <section>
    <div class="card">
      <label class="f"><span>Category</span><select name="category" required><option value="">Choose</option><?php foreach (q('SELECT slug, id, name, what FROM categories ORDER BY sort, id') as $k): ?><option value="<?= h($k['slug']) ?>" <?= (int) $k['id'] === (int) $v['category_id'] ? 'selected' : '' ?>><?= h($k['name'] . ', ' . $k['what']) ?></option><?php endforeach ?></select><small>The tile it sits under on the home page.<?= $sid ? '' : ' <a href="/admin/categories.php">Manage categories</a>' ?></small></label>
      <div class="pair"><?= field('Name', 'name', $v['name'], 'maxlength="40" required placeholder="Batua"') ?><?= field('What it is', 'what', $v['what'], 'maxlength="60" required placeholder="Bifold wallet"') ?></div>
      <div class="pair"><?= field('Price (₹)', 'price', $v['price'], 'inputmode="numeric" required') ?><?= field('Lowest price (₹)', 'floor', $v['floor'], 'inputmode="numeric" required', 'The wallet never goes below this.') ?></div>
      <?= field('Its line', 'says', $v['says'], 'maxlength="80" placeholder="Khaali bhi accha lagta hoon."', 'What the product says about itself in the shop.') ?>
      <div class="pair"><?= field('Measurements', 'size', $v['size'], 'maxlength="80" placeholder="11 x 9.4 cm"') ?><?= field('Fits', 'fits', $v['fits'], 'maxlength="120" placeholder="8 cards, notes"') ?></div>
      <div class="pair"><?= field('Material', 'material', $v['material'], 'maxlength="40" placeholder="Pure leather"', 'Say what it really is. PU is not leather.') ?><?= field('Made in', 'origin', $v['origin'], 'maxlength="40" placeholder="India"', 'Indian law asks online shops to show the country a product was made in.') ?></div>
      <?= field('Sizes to choose from', 'sizes', $v['sizes'], 'placeholder="30, 32, 34"', 'Only for things like belts. Separate with commas, or leave empty.') ?>
      <div class="pair"><?= field('HSN code', 'hsn', $v['hsn'], 'inputmode="numeric" maxlength="8"', '4202 covers wallets, bags and cases. 4203 covers belts.') ?><?= field('GST rate (%)', 'gst', $v['gst'], 'inputmode="decimal"', 'Empty: the shop\'s rate' . (setting('gst_rate') !== '' ? ', ' . h(setting('gst_rate')) . '%' : '') . '. Prices include GST.') ?></div>
      <?php if (!$sid): ?><?= field('Cost price (₹)', 'cost', $v['cost'] ?: '', 'inputmode="numeric"', 'What one piece costs you. Only your team sees it, in Reports and Stock.') ?><?php endif ?>
    </div>
    <div class="card"><h2>Colours, photos and stock</h2>
      <p>Photos with the background removed look best. A plain white background works too. Leave stock empty if you don't want to count it.</p>
      <div id="colours"></div><button type="button" class="btn" id="more">Add a colour</button></div>
    <div class="card"><h2>More photos</h2><p>The inside, the back, the stitching, someone holding it. Up to eight. They show under the main photo.</p>
      <?php if ($more): ?><div class="extra"><?php foreach ($more as $m): ?><label><img src="/<?= h($m['img']) ?>" alt=""><input type="hidden" name="more[]" value="<?= h($m['img']) ?>"><span><input type="checkbox" name="drop[]" value="<?= h($m['img']) ?>"> Remove</span></label><?php endforeach ?></div><?php endif ?>
      <label class="f"><span>Add photos</span><input type="file" name="extra[]" multiple accept="image/jpeg,image/png,image/webp"></label></div>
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
