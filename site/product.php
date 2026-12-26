<?php
/* A product page. The page itself is drawn by js/product.js; this adds what WhatsApp, Instagram and Google read. */
require __DIR__ . '/../app/bootstrap.php';
$p = q1('SELECT p.*, (SELECT name FROM sellers WHERE id = p.seller_id) seller FROM products p WHERE p.slug = ? AND ' . ON_SALE, [get('p')]);
if (!$p) redirect('./#shop');
$url = 'https://pagalhaikya.com/product.php?p=' . rawurlencode($p['slug']);
$image = 'https://pagalhaikya.com/og.php?p=' . rawurlencode($p['slug']);
$about = trim($p['says'] . ' Apna price bol, wallet se bargain kar.');
$img = (string) qv('SELECT img FROM colours WHERE product_id = ? ORDER BY sort LIMIT 1', [$p['id']]);
// Google only hears about real products that can be bought today
$sell = !$p['sample'] && setting('shop_open') === '1';
$r = q1("SELECT ROUND(AVG(stars), 1) avg, COUNT(*) n FROM reviews WHERE product_id = ? AND status = 'shown'", [$p['id']]);
?>
<!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($p['name'] . ', ' . $p['what']) ?> | Pagal Hai Kya?</title>
<meta name="description" content="<?= h($p['what'] . ($p['material'] !== '' ? ' in ' . $p['material'] : '') . ', ' . rs((int) $p['price']) . '. Name your price and bargain with a talking wallet.') ?>">
<?= $p['sample'] ? '<meta name="robots" content="noindex">' : '<link rel="canonical" href="' . h($url) . '">' ?>

<meta property="og:type" content="product"><meta property="og:url" content="<?= h($url) ?>"><meta property="og:site_name" content="Pagal Hai Kya?">
<meta property="og:title" content="<?= h($p['name'] . ', ' . rs((int) $p['price']) . '. Tu kitna dega?') ?>"><meta property="og:description" content="<?= h($about) ?>">
<meta property="og:image" content="<?= h($image) ?>"><meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<?php if ($sell): ?><script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'description' => $p['what'] . '. ' . $p['fits'], 'image' => 'https://pagalhaikya.com/' . $img, 'sku' => $p['slug'], 'brand' => ['@type' => 'Brand', 'name' => 'Pagal Hai Kya'],
    'offers' => ['@type' => 'Offer', 'url' => $url, 'priceCurrency' => 'INR', 'price' => (int) $p['price'], 'availability' => 'https://schema.org/' . (any_stock((int) $p['id']) ? 'InStock' : 'OutOfStock')]] + ($r['n'] ? ['aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => (float) $r['avg'], 'reviewCount' => (int) $r['n']]] : []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif ?>

<link rel="icon" href="img/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="img/brand/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&family=Anek+Devanagari:wght@800&display=swap">
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<header id="top"></header>
<main id="product"></main>
<footer id="foot"></footer>
<script type="module" src="js/product.js"></script>
</body>
</html>
