<?php
/* Adds Chhupa Rustam, the camo wallet, to see how it looks in the shop. The price, lowest price, stock and size are placeholders,
   so it is marked as a sample until someone saves it in the admin.
     php bin/camo-wallet.php         add it, first in Wallets
     php bin/camo-wallet.php undo    take it out again */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
const SLUG = 'chhupa-rustam';
$have = q1('SELECT id, sample FROM products WHERE slug = ?', [SLUG]);
if (($argv[1] ?? '') === 'undo') {
    if (!$have) exit("It is not in the shop.\n");
    if (!$have['sample']) exit("It was saved in the admin since, so nothing was changed. Hide or delete it there.\n");
    transact(function () use ($have) { q('UPDATE order_items SET product_id = NULL WHERE product_id = ?', [$have['id']]); q('DELETE FROM products WHERE id = ?', [$have['id']]); });
    exit("Removed.\n");
}
if ($have) exit("It is already in the shop. Change it in the admin.\n");
$cat = qv("SELECT id FROM categories WHERE slug = 'batua'");
if (!$cat) exit("The Wallets category is missing. Nothing was changed.\n");
transact(function () use ($cat) {
    q("INSERT INTO products (slug, name, what, price, floor, bg, says, size, fits, material, eyes, sizes, active, sort, sample, category_id) VALUES (?, 'Chhupa Rustam', 'Camo bifold wallet', 1299, 899, 'haldi', 'Jhaadi mein mat girana. Milunga nahi.', '11 x 9.4 cm', 'Cards, notes, chillar', 'PU (leather nahi hai)', '[]', '[]', 1, 98, 1, ?)", [SLUG, $cat]);
    $id = (int) db()->lastInsertId();
    q("INSERT INTO colours (product_id, ckey, name, hex, img, flat, sort) VALUES (?, 'camo', 'Camo', '#4d5239', 'img/p/camo-closed.webp', 0, 0)", [$id]);
    q("INSERT INTO stock (product_id, ckey, size, qty) VALUES (?, 'camo', '', 12)", [$id]);
    foreach (['note', 'map', 'outside', 'inside', 'coins', 'cash', 'close'] as $n => $f) q('INSERT INTO photos (product_id, img, flat, sort) VALUES (?, ?, 2, ?)', [$id, "img/p/camo-$f.webp", $n]);
});
echo "Chhupa Rustam is in Wallets. The price and stock are placeholders. Undo: php bin/camo-wallet.php undo\n";
