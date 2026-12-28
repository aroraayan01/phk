<?php
/* Opening this shop's admin from the shop panel, already signed in.
   The panel makes a link that works once, for 2 minutes, for one team email, and says which admin page to open.
   ?as=<email>&to=</admin/...>&t=<unix time>&n=<once>&s=<signature>. After that it is the ordinary admin, with that login's own ticks. */
require __DIR__ . '/../../app/admin.php';
require __DIR__ . '/../../app/hub.php';
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex');
$fail = function (string $why): never {
    http_response_code(403); head('Could not sign in');
    echo '<div class="card gate"><h1>Could not sign in from the panel</h1><p>', h($why), '</p><p><a href="/admin/login.php">Sign in here with your password</a></p></div>';
    foot(); exit;
};
if (hub_key() === null) { http_response_code(404); exit('Not found'); }
$msg = (string) preg_replace('/&s=[^&]*$/', '', (string) ($_SERVER['QUERY_STRING'] ?? ''));
if (!hub_signed('login', $msg, get('s'), 120)) $fail('That link is old or was changed. Go back to the panel and press the button again.');
if (!hub_once(get('n'))) $fail('That link was already used. Go back to the panel and press the button again.');
$u = q1("SELECT * FROM users WHERE email = ? AND disabled = 0 AND role IN ('owner', 'staff')", [get('as')]);
if (!$u) $fail('There is no Pagal Hai Kya team login for ' . get('as') . '. The owner can add one under Team.');
$to = get('to', '/admin/');
if (!preg_match('#^/admin/[A-Za-z0-9._/?=&%+-]*$#', $to) || str_contains($to, '..') || str_starts_with($to, '/admin/hub-login')) $to = '/admin/';

sign_in($u);
q("UPDATE users SET last_login = datetime('now') WHERE id = ?", [$u['id']]);
log_act($u, 'Signed in from the shop panel');
redirect($to);
