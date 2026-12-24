<?php
/* The list of pages for Google. Sample products are left out. */
require __DIR__ . '/../app/bootstrap.php';
$urls = ['', 'help.php'];
foreach (q('SELECT p.slug FROM products p WHERE ' . ON_SALE . ' AND p.sample = 0 ORDER BY p.sort') as $p) $urls[] = 'product.php?p=' . rawurlencode($p['slug']);
foreach (q('SELECT DISTINCT c.slug FROM categories c JOIN products p ON p.category_id = c.id WHERE c.active = 1 AND p.sample = 0 AND ' . ON_SALE . ' ORDER BY c.sort') as $c) $urls[] = 'category.php?c=' . rawurlencode($c['slug']);
if (policies_live()) array_push($urls, 'returns.php', 'shipping.php', 'privacy.php', 'terms.php', 'contact.php');
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($urls as $u) echo '<url><loc>https://pagalhaikya.com/', h($u), '</loc></url>';
echo '</urlset>';
