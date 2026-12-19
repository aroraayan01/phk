<?php
/* The list of pages for Google. Sample products are left out. */
require __DIR__ . '/../app/bootstrap.php';
$urls = [''];
foreach (q('SELECT slug FROM products WHERE active = 1 AND sample = 0 ORDER BY sort') as $p) $urls[] = 'product.php?p=' . rawurlencode($p['slug']);
if (policies_live()) array_push($urls, 'returns.php', 'shipping.php', 'privacy.php', 'terms.php', 'contact.php');
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($urls as $u) echo '<url><loc>https://pagalhaikya.com/', h($u), '</loc></url>';
echo '</urlset>';
