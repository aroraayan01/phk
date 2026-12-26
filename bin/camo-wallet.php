<?php
/* Adds Chhupa Rustam, the camo wallet, to see how it looks in the shop. The price, lowest price, stock and size are placeholders,
   so it is marked as a sample until someone saves it in the admin.
     php bin/camo-wallet.php         add it, first in Wallets. If it is there already, only its photos and background are brought up to date
     php bin/camo-wallet.php plain   the photos without the PHK stamp, for selling wallets that don't have it
     php bin/camo-wallet.php undo    take it out again */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
const SLUG = 'chhupa-rustam';
define('PLAIN', ($argv[1] ?? '') === 'plain');
define('MAIN', PLAIN ? 'img/p/camo-map.webp' : 'img/p/camo-map-phk.webp');   // the wallet on the map table
define('MORE', [PLAIN ? 'note' : 'note-phk', 'open', 'pocket']);
function photos(int $id): void
{
    q("DELETE FROM photos WHERE product_id = ? AND img LIKE 'img/p/camo-%'", [$id]);
    foreach (MORE as $n => $f) q('INSERT INTO photos (product_id, img, flat, sort) VALUES (?, ?, 2, ?)', [$id, "img/p/camo-$f.webp", $n]);
}
$have = q1('SELECT id, sample FROM products WHERE slug = ?', [SLUG]);
if (($argv[1] ?? '') === 'undo') {
    if (!$have) exit("It is not in the shop.\n");
    if (!$have['sample']) exit("It was saved in the admin since, so nothing was changed. Hide or delete it there.\n");
    transact(function () use ($have) { q('UPDATE order_items SET product_id = NULL WHERE product_id = ?', [$have['id']]); q('DELETE FROM products WHERE id = ?', [$have['id']]); });
    exit("Removed.\n");
}
if ($have) {   // the price, stock and words may have been changed in the admin, so they stay
    transact(function () use ($have) {
        q("UPDATE products SET bg = 'sky' WHERE id = ?", [$have['id']]);
        q("UPDATE colours SET img = ?, flat = 2 WHERE product_id = ? AND img LIKE 'img/p/camo-%'", [MAIN, $have['id']]);
        photos((int) $have['id']);
    });
    exit("Its photos and background are up to date. The price, stock and words were left alone.\n");
}
$cat = qv("SELECT id FROM categories WHERE slug = 'batua'");
if (!$cat) exit("The Wallets category is missing. Nothing was changed.\n");
transact(function () use ($cat) {
    q("INSERT INTO products (slug, name, what, price, floor, bg, says, size, fits, material, eyes, sizes, active, sort, sample, category_id) VALUES (?, 'Chhupa Rustam', 'Camo bifold wallet', 1299, 899, 'sky', 'Jhaadi mein mat girana. Milunga nahi.', '11 x 9.4 cm', 'Cards, notes, chillar', 'PU (leather nahi hai)', '[]', '[]', 1, 98, 1, ?)", [SLUG, $cat]);
    $id = (int) db()->lastInsertId();
    q("INSERT INTO colours (product_id, ckey, name, hex, img, flat, sort) VALUES (?, 'camo', 'Camo', '#4d5239', ?, 2, 0)", [$id, MAIN]);
    q("INSERT INTO stock (product_id, ckey, size, qty) VALUES (?, 'camo', '', 12)", [$id]);
    photos($id);
});
echo "Chhupa Rustam is in Wallets. The price and stock are placeholders. Undo: php bin/camo-wallet.php undo\n";
