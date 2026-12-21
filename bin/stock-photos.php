<?php
/* Shows the shop with real photos before our own exist: hides the rendered products and adds 7 sample products
   with free Unsplash photos (other makers' bags, so never sell them). Marked as samples, so the admin warns before opening.
     php bin/stock-photos.php        add them
     php bin/stock-photos.php undo   remove them and bring the rendered products back */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';

// file id on images.unsplash.com, category, slug, name, what, price, lowest, colour, hex, says, size, fits, sizes
const STOCK = [
    ['photo-1579014134953-1580d7f123f3', 'batua', 'kaala-dhan', 'Kaala Dhan', 'Bifold wallet', 1699, 1249, 'Black', '#1f1a17', 'Naam pe mat jaa. Sab white hai.', '11 x 9.5 cm', '6 cards, notes', []],
    ['photo-1620786514684-ff35b5aae55e', 'kandha', 'chalta-phirta', 'Chalta Phirta', 'Sling bag', 2999, 2199, 'Black', '#1c1c1c', 'Phone, chaabi, 14 purane bill.', '22 x 15 x 6 cm', 'Phone, wallet, powerbank', []],
    ['photo-1718622795525-2295971921ba', 'kandha', 'chhota-packet', 'Chhota Packet', 'Mini sling', 2499, 1849, 'Brown', '#7a4321', 'Chhota hai, dimaag bada.', '18 x 12 x 6 cm', 'Phone, lipstick, chillar', []],
    ['photo-1624687943971-e86af76d57de', 'jhola', 'bazaar', 'Bazaar', 'Tote bag', 4999, 3799, 'Tan', '#a85a24', 'Sabzi, laptop, sab ek saath.', '34 x 30 x 12 cm', 'Laptop, tiffin, dhaniya', []],
    ['photo-1760624294469-550753ec203a', 'jhola', 'kitty-party', 'Kitty Party', 'Shoulder tote', 5499, 4199, 'Cognac', '#8a4a22', 'Aunty log poochhengi. Price mat batana.', '32 x 28 x 12 cm', 'Phone, wallet, gossip', []],
    ['photo-1666723043169-22e29545675c', 'peti', 'shaadi-season', 'Shaadi Season', 'Leather belt', 1299, 949, 'Tan', '#b06a2c', 'Ek hole aur? Ho jayega.', '3.5 cm wide', 'Khaane se pehle aur baad', ['30', '32', '34', '36', '38']],
    ['photo-1664286074176-5206ee5dc878', 'peti', 'office-wala', 'Office Wala', 'Leather belt', 1199, 899, 'Dark brown', '#4a2a17', 'Boss ke saamne tight.', '3.5 cm wide', 'Formal pant, Monday mood', ['30', '32', '34', '36', '38']],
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

$was = json_decode((string) setting('stock_photos_was'), true);
if (($argv[1] ?? '') === 'undo') {
    if (!$was) exit("Nothing to undo.\n");
    drop_stock($slugs, $in);
    foreach ($was['products'] as $id) q('UPDATE products SET active = 1 WHERE id = ?', [$id]);
    foreach ($was['categories'] as $slug => [$img, $flat, $eyes]) q('UPDATE categories SET img = ?, flat = ?, eyes = ? WHERE slug = ?', [$img, $flat, $eyes, $slug]);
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
$n = 100; $first = [];
foreach (STOCK as [$file, $cat, $slug, $name, $what, $price, $floor, $cname, $hex, $says, $size, $fits, $sizes]) {
    $c = q1('SELECT id, bg FROM categories WHERE slug = ?', [$cat]);
    if (!$c) { $pdo->exec('ROLLBACK'); exit("The category $cat is missing. Nothing was changed.\n"); }
    [$img, $kind] = save_photo($files[$file], filesize($files[$file]));
    q('INSERT INTO products (slug, name, what, price, floor, bg, says, size, fits, eyes, sizes, active, sort, sample, category_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,1,?)',
      [$slug, $name, $what, $price, $floor, $c['bg'], $says, $size, $fits, '[]', json_encode($sizes), $n++, $c['id']]);
    q('INSERT INTO colours (product_id, ckey, name, hex, img, flat, sort) VALUES (?,?,?,?,?,?,0)', [(int) $pdo->lastInsertId(), strtolower(str_replace(' ', '-', $cname)), $cname, $hex, $img, $kind]);
    $first[$cat] ??= [$img, $kind];
}
foreach ($first as $cat => [$img, $kind]) q("UPDATE categories SET img = ?, flat = ?, eyes = '[]' WHERE slug = ?", [$img, $kind, $cat]);
$pdo->exec('COMMIT');
foreach ($files as $f) @unlink($f);
echo count(STOCK), " sample products with photos added; the rendered ones are hidden. Undo: php bin/stock-photos.php undo\n";
