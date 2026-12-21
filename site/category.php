<?php
/* A category page. js/category.js draws it; this adds what WhatsApp, Instagram and Google read. */
require __DIR__ . '/../app/bootstrap.php';
$c = q1('SELECT * FROM categories WHERE slug = ? AND active = 1', [get('c')]);
$first = $c ? q1('SELECT p.slug, p.sample FROM products p WHERE p.category_id = ? AND ' . ON_SALE . ' ORDER BY p.sort, p.id LIMIT 1', [$c['id']]) : null;
if (!$first) redirect('./#shop');
$url = 'https://pagalhaikya.com/category.php?c=' . rawurlencode($c['slug']);
$samples = !qv('SELECT 1 FROM products p WHERE p.category_id = ? AND p.sample = 0 AND ' . ON_SALE, [$c['id']]);
?>
<!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($c['name'] . ', ' . mb_strtolower($c['what'])) ?> | Pagal Hai Kya?</title>
<meta name="description" content="<?= h($c['what'] . ' in pure leather. Name your price and bargain with a talking wallet.') ?>">
<?= $samples ? '<meta name="robots" content="noindex">' : '<link rel="canonical" href="' . h($url) . '">' ?>

<meta property="og:type" content="website"><meta property="og:url" content="<?= h($url) ?>"><meta property="og:site_name" content="Pagal Hai Kya?">
<meta property="og:title" content="<?= h($c['name'] . ': ' . $c['what'] . '. Tu kitna dega?') ?>"><meta property="og:description" content="<?= h(trim($c['says'] . ' Apna price bol, wallet se bargain kar.')) ?>">
<meta property="og:image" content="https://pagalhaikya.com/og.php?p=<?= h(rawurlencode($first['slug'])) ?>"><meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="img/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="img/brand/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&family=Anek+Devanagari:wght@800&display=swap">
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<header id="top"></header>
<main id="category"></main>
<footer id="foot"></footer>
<script type="module" src="js/category.js"></script>
</body>
</html>
