<?php
/* Shows the shop with real product photos before our own exist: hides the rendered products and adds 16 sample products, 2 in each category,
   with free Unsplash photos (other makers' bags, so never sell them). Marked as samples, so the admin warns before opening.
   The home page category tiles show each category's first photo (the owner's pick, 2026-12-21); the animated wallets with eyes are kept, one command away.
     php bin/stock-photos.php            add them, category tiles as photos
     php bin/stock-photos.php animated   switch the category tiles back to the animated wallets (products stay as photos)
     php bin/stock-photos.php photos     switch the category tiles to photos again
     php bin/stock-photos.php undo       remove them and bring the rendered products back */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';

// file id on images.unsplash.com, category, slug, name, what, price, lowest, colour, hex, says, size, fits, sizes
const STOCK = [
    ['photo-1624538000860-24716b9050f2', 'batua', 'seth', 'Seth', 'Bifold wallet', 1499, 1099, 'Tan', '#b8621f', 'Seth ji ka pehla pyaar.', '11 x 9.5 cm', '8 cards, notes', []],
    ['photo-1579014134953-1580d7f123f3', 'batua', 'kaala-dhan', 'Kaala Dhan', 'Bifold wallet', 1699, 1249, 'Black', '#1f1a17', 'Naam pe mat jaa. Sab white hai.', '11 x 9.5 cm', '6 cards, notes', []],
    ['photo-1620786514684-ff35b5aae55e', 'kandha', 'chalta-phirta', 'Chalta Phirta', 'Sling bag', 2999, 2199, 'Black', '#1c1c1c', 'Phone, chaabi, 14 purane bill.', '22 x 15 x 6 cm', 'Phone, wallet, powerbank', []],
    ['photo-1718622795525-2295971921ba', 'kandha', 'chhota-packet', 'Chhota Packet', 'Mini sling', 2499, 1849, 'Brown', '#7a4321', 'Chhota hai, dimaag bada.', '18 x 12 x 6 cm', 'Phone, lipstick, chillar', []],
    ['photo-1624687943971-e86af76d57de', 'jhola', 'bazaar', 'Bazaar', 'Tote bag', 4999, 3799, 'Tan', '#a85a24', 'Sabzi, laptop, sab ek saath.', '34 x 30 x 12 cm', 'Laptop, tiffin, dhaniya', []],
    ['photo-1760624294469-550753ec203a', 'jhola', 'kitty-party', 'Kitty Party', 'Shoulder tote', 5499, 4199, 'Cognac', '#8a4a22', 'Aunty log poochhengi. Price mat batana.', '32 x 28 x 12 cm', 'Phone, wallet, gossip', []],
    ['photo-1666723043169-22e29545675c', 'peti', 'shaadi-season', 'Shaadi Season', 'Leather belt', 1299, 949, 'Tan', '#b06a2c', 'Ek hole aur? Ho jayega.', '3.5 cm wide', 'Khaane se pehle aur baad', ['30', '32', '34', '36', '38']],
    ['photo-1664286074176-5206ee5dc878', 'peti', 'office-wala', 'Office Wala', 'Leather belt', 1199, 899, 'Dark brown', '#4a2a17', 'Boss ke saamne tight.', '3.5 cm wide', 'Formal pant, Monday mood', ['30', '32', '34', '36', '38']],
    ['photo-1532033375034-a29004ea9769', 'patti', 'jeb-kharch', 'Jeb Kharch', 'Card holder', 799, 549, 'Tan', '#c07a3e', 'Cash? Woh kya hota hai?', '10.5 x 7.5 cm', '5 cards, ek folded note', []],
    ['photo-1601592996763-f05c9c80a7f1', 'patti', 'plastic-raja', 'Plastic Raja', 'Card holder', 899, 649, 'Black', '#1d1d1d', 'Cards zyada, paisa kam.', '10.5 x 8 cm', '8 cards', []],
    ['photo-1603145586448-79766c2bc627', 'safar', 'bhaago-bahar', 'Bhaago Bahar', 'Passport cover', 1199, 849, 'Tan', '#a8582a', 'Visa ka pata nahi. Cover ready hai.', '14.5 x 10 cm', 'Passport, boarding pass, 2 cards', []],
    ['photo-1686256574268-dc1da140f7e8', 'safar', 'nri-mama', 'NRI Mama', 'Passport cover', 1399, 999, 'Grey', '#4b4f55', 'Har saal aata hai. Gift nahi laata.', '14.5 x 10 cm', 'Passport, tickets, dollar', []],
    ['photo-1689757875266-66446af145dc', 'daftar', 'meeting-hai', 'Meeting Hai', 'Laptop sleeve', 2499, 1849, 'Tan', '#b06a32', 'Meeting hai. Matlab nap time.', '35 x 25 cm', '13 and 14 inch laptops', []],
    ['photo-1607582278079-ac14e6fb064c', 'daftar', 'wfh', 'WFH', 'Laptop sleeve', 2299, 1699, 'Brown', '#6e3d22', 'Work from home. Matlab bed se.', '34 x 24 cm', '13 inch laptops', []],
    ['photo-1533480947378-e2acc9f93ee2', 'chaabi', 'ghar-ki-chaabi', 'Ghar Ki Chaabi', 'Key ring', 449, 299, 'Tan', '#b3682e', 'Main yahin hoon. Tu dhoond raha hai.', '9 x 3 cm', '5 keys, 3 of them mystery keys', []],
    ['photo-1689757335928-9ae74832fab7', 'chaabi', 'gaadi-wala', 'Gaadi Wala', 'Key holder', 549, 399, 'Cognac', '#9a5226', 'Gaadi EMI pe. Keyring cash pe.', '8 x 4 cm', 'Car key, ghar ki chaabi', []],
];
$slugs = array_column(STOCK, 2);
$in = implode(',', array_fill(0, count($slugs), '?'));

function drop_stock(array $slugs, string $in): void
{
    foreach (q("SELECT c.img FROM colours c JOIN products p ON p.id = c.product_id WHERE p.slug IN ($in)", $slugs) as $c)
        if (preg_match('#^uploads/[a-f0-9]{20}\.webp$#', $c['img'])) @unlink(ROOT . '/site/' . $c['img']);
    q("DELETE FROM colours WHERE product_id IN (SELECT id FROM products WHERE slug IN ($in))", $slugs);
    q("DELETE FROM products WHERE slug IN ($in)", $slugs);
}

// category tiles: the animated wallets they had before, or the photo of the first sample product in each
function animated_tiles(array $was): void
{
    foreach ($was['categories'] as $slug => [$img, $flat, $eyes]) q('UPDATE categories SET img = ?, flat = ?, eyes = ? WHERE slug = ?', [$img, $flat, $eyes, $slug]);
}
function photo_tiles(array $slugs, string $in): void
{
    foreach (q("SELECT p.category_id, c.img, c.flat FROM products p JOIN colours c ON c.product_id = p.id WHERE p.slug IN ($in) ORDER BY p.sort DESC, c.sort DESC", $slugs) as $r)
        q("UPDATE categories SET img = ?, flat = ?, eyes = '[]' WHERE id = ?", [$r['img'], $r['flat'], $r['category_id']]);   // the last write per category is its first product
}

$was = json_decode((string) setting('stock_photos_was'), true);
$do = $argv[1] ?? '';
if ($do === 'animated' || $do === 'photos') {
    if (!$was) exit("Add the stock photo products first: php bin/stock-photos.php\n");
    $do === 'animated' ? animated_tiles($was) : photo_tiles($slugs, $in);
    exit($do === 'animated' ? "Category tiles are the animated wallets again.\n" : "Category tiles show photos.\n");
}
if ($do !== '' && $do !== 'undo') exit("Use: php bin/stock-photos.php [animated|photos|undo]\n");
if ($do === 'undo') {
    if (!$was) exit("Nothing to undo.\n");
    drop_stock($slugs, $in);
    foreach ($was['products'] as $id) q('UPDATE products SET active = 1 WHERE id = ?', [$id]);
    animated_tiles($was);
    q("DELETE FROM settings WHERE key = 'stock_photos_was'");
    exit("Stock photo products removed; the rendered products are back.\n");
}

// fetch every photo first, so a failed download changes nothing
$files = [];
foreach (STOCK as [$id]) {
    $ctx = stream_context_create(['http' => ['timeout' => 30, 'header' => "User-Agent: pagalhaikya-shop\r\n"]]);
    $bytes = @file_get_contents("https://images.unsplash.com/$id?w=1400&q=80&fm=jpg", false, $ctx);
    if (!$bytes || strlen($bytes) < 20000) exit("Could not download $id. Nothing was changed.\n");
    file_put_contents($files[$id] = tempnam(sys_get_temp_dir(), 'phk'), $bytes);
}

$pdo = db();
$pdo->exec('BEGIN IMMEDIATE');
if (!$was) {   // remember what to bring back, once
    $was = ['products' => array_map('intval', q("SELECT id FROM products WHERE active = 1 AND slug NOT IN ($in)", $slugs)->fetchAll(PDO::FETCH_COLUMN)), 'categories' => []];
    foreach (q('SELECT slug, img, flat, eyes FROM categories') as $c) $was['categories'][$c['slug']] = [$c['img'], (int) $c['flat'], $c['eyes']];
    q("INSERT INTO settings (key, value) VALUES ('stock_photos_was', ?)", [json_encode($was)]);
}
drop_stock($slugs, $in);
foreach ($was['products'] as $id) q('UPDATE products SET active = 0 WHERE id = ?', [$id]);
$n = 100;
foreach (STOCK as [$file, $cat, $slug, $name, $what, $price, $floor, $cname, $hex, $says, $size, $fits, $sizes]) {
    $c = q1('SELECT id, bg FROM categories WHERE slug = ?', [$cat]);
    if (!$c) { $pdo->exec('ROLLBACK'); exit("The category $cat is missing. Nothing was changed.\n"); }
    [$img, $kind] = save_photo($files[$file], filesize($files[$file]));
    q('INSERT INTO products (slug, name, what, price, floor, bg, says, size, fits, eyes, sizes, active, sort, sample, category_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,1,?)',
      [$slug, $name, $what, $price, $floor, $c['bg'], $says, $size, $fits, '[]', json_encode($sizes), $n++, $c['id']]);
    q('INSERT INTO colours (product_id, ckey, name, hex, img, flat, sort) VALUES (?,?,?,?,?,?,0)', [(int) $pdo->lastInsertId(), strtolower(str_replace(' ', '-', $cname)), $cname, $hex, $img, $kind]);
}
photo_tiles($slugs, $in);
$pdo->exec('COMMIT');
foreach ($files as $f) @unlink($f);
echo count(STOCK), " sample products with photos added; the rendered ones are hidden. Undo: php bin/stock-photos.php undo\n";
