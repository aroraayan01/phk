<?php
/* POST: a check-in from an open shop page, sent every 30 seconds while the page is in view. It feeds Admin > Live.
   {v: random id kept in the browser, p: which kind of page, s: product or category, b: things in the bag, bv: their value, n: a new page, h: opened a bargain, r: where they came from}
   The IP address is kept for IP_DAYS days. No name is saved, and the team's own visits are not counted. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
$v = is_string($in['v'] ?? null) ? $in['v'] : '';
if (!preg_match('/^[a-z0-9]{16,32}$/', $v)) json_out(['error' => 'Bad request'], 400);
pay_sweep_later();
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if (me() || $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse/i', $ua)) json_out(['done' => true]);

$page = in_array($in['p'] ?? '', ['home', 'product', 'category', 'checkout', 'order', 'policy', 'sell', 'help', 'account', 'liked'], true) ? $in['p'] : 'home';
$slug = in_array($page, ['product', 'category'], true) && is_string($in['s'] ?? null) && preg_match('/^[a-z0-9-]{1,60}$/', $in['s']) ? $in['s'] : '';
$fresh = ($in['n'] ?? false) === true;
$device = preg_match('/iPad|Tablet/i', $ua) ? 'Tablet' : (preg_match('/Mobi|Android|iPhone/i', $ua) ? 'Phone' : 'Computer');
// where they came from: a name for the usual places, otherwise the website
$from = strtolower(clip(is_string($in['r'] ?? null) ? $in['r'] : '', 60));
$from = preg_replace('/^(www|m|l|lm|web)\./', '', $from);
foreach (['google' => 'Google', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'fb' => 'Facebook', 'whatsapp' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'youtube' => 'YouTube', 't.co' => 'X', 'twitter' => 'X', 'x.com' => 'X', 'bing' => 'Bing', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'reddit' => 'Reddit'] as $k => $name)
    if ($from !== '' && str_contains($from, $k)) { $from = $name; break; }
if (str_contains($from, 'pagalhaikya')) $from = '';

$day = date('Y-m-d');
q("INSERT INTO visitors (vid, day, first_at, seen_at, page, product, bag, bag_value, views, haggles, checkout, source, device, ip) VALUES (?, ?, datetime('now'), datetime('now'), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
   ON CONFLICT(vid, day) DO UPDATE SET seen_at = excluded.seen_at, page = excluded.page, product = excluded.product, bag = excluded.bag, bag_value = excluded.bag_value, ip = excluded.ip,
   views = views + excluded.views, haggles = haggles + excluded.haggles, checkout = max(checkout, excluded.checkout), source = CASE source WHEN '' THEN excluded.source ELSE source END",
    [$v, $day, $page, $slug, max(0, min(99, (int) ($in['b'] ?? 0))), max(0, min(9999999, (int) ($in['bv'] ?? 0))), $fresh ? 1 : 0, ($in['h'] ?? 0) === 1 ? 1 : 0, $page === 'checkout' ? 1 : 0, $from, $device, ip()]);
if ($fresh && $page === 'product' && $slug !== '' && qv('SELECT 1 FROM products WHERE slug = ?', [$slug])) q('INSERT INTO product_views (day, slug, n) VALUES (?, ?, 1) ON CONFLICT(day, slug) DO UPDATE SET n = n + 1', [$day, $slug]);
// the first visitor of each day starts the daily jobs, after they have their answer
$first = $fresh && (int) qv('SELECT COUNT(*) FROM visitors WHERE day = ?', [$day]) === 1;
if ($first && function_exists('fastcgi_finish_request')) { header('Content-Type: application/json'); echo '{"done":true}'; fastcgi_finish_request(); daily(); exit; }
if ($first) daily();
json_out(['done' => true]);
