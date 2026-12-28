<?php
/* Cashfree calls this when a payment or a refund changes. The signature shows the call is theirs; then the answer is fetched from
   their server rather than read from the call, so an old or repeated one does no harm. Any answer but 200 makes them try again. */
require __DIR__ . '/../../app/bootstrap.php';
if (!is_post()) json_out(['error' => 'POST only'], 405);
$k = cf_keys(); if (!$k) json_out(['error' => 'Not set up'], 404);
$raw = (string) file_get_contents('php://input', false, null, 0, 200000);
$want = base64_encode(hash_hmac('sha256', ($_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '') . $raw, $k['secret'], true));
if (!hash_equals($want, (string) ($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? ''))) json_out(['error' => 'Bad signature'], 401);
$d = json_decode($raw, true)['data'] ?? []; $id = fn(string $a, string $b) => is_scalar($d[$a][$b] ?? null) ? (string) $d[$a][$b] : '';
$ok = true;
if (($r = $id('refund', 'refund_id')) !== '') { if ($f = q1('SELECT * FROM refunds WHERE id = ?', [$r])) $ok = refund_check($f); }
elseif (($c = $id('order', 'order_id')) !== '' && ($p = q1('SELECT * FROM payments WHERE cf_order = ?', [$c]))) $ok = pay_check($p) !== '';
json_out(['ok' => $ok], $ok ? 200 : 503);
