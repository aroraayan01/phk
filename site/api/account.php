<?php
/* POST: customer accounts, by email and a code, with no password. {do: code, email} sends one, {do: enter, email, code} signs in, {do: me} reads, {do: out} signs out.
   An account is simply everything ordered with that email address. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in(); $s = fn(string $k) => clip(is_string($in[$k] ?? null) ? $in[$k] : '', 120); $do = $s('do'); $email = strtolower($s('email'));
$cookie = fn(string $v, int $till) => setcookie('phk_me', $v, ['expires' => $till, 'path' => '/', 'secure' => !DEV, 'httponly' => true, 'samesite' => 'Lax']);
if ($do === 'code') {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['error' => 'Yeh email sahi nahi lag raha.'], 422);
    if (too_many('code', 6, 60)) json_out(['error' => 'Bahut saare code bhej diye. Ek ghante baad try kar.'], 429);
    if (qv("SELECT 1 FROM login_codes WHERE email = ? AND at > datetime('now', '-45 seconds')", [$email])) json_out(['error' => 'Code abhi bheja hai. Ek minute ruk.'], 429);
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT); note_attempt('code');
    q("INSERT INTO login_codes (email, hash) VALUES (?, ?) ON CONFLICT(email) DO UPDATE SET hash = excluded.hash, tries = 0, at = datetime('now')", [$email, password_hash($code, PASSWORD_DEFAULT)]);
    if (!send_mail($email, "$code tera code hai", "Pagal Hai Kya mein aane ka code: $code\n\n10 minute chalega. Kisi ko mat batana, humein bhi nahi.\n\nTune nahi manga? Toh is email ko bhool ja.\n")) json_out(['error' => 'Email nahi gaya. Thodi der baad try kar, ya order number se dekh le.'], 502);
    json_out(['done' => true]);
}
if ($do === 'enter') {
    if (too_many('enter', 15, 15)) json_out(['error' => 'Bahut baar galat hua. 15 minute baad aa.'], 429);
    $ok = transact(function () use ($email, $s) {   // one at a time, so guesses cannot race past the count
        $c = q1("SELECT * FROM login_codes WHERE email = ? AND tries < 5 AND at > datetime('now', '-10 minutes')", [$email]); if (!$c) return false;
        if (!password_verify((string) preg_replace('/\D/', '', $s('code')), $c['hash'])) { q('UPDATE login_codes SET tries = tries + 1 WHERE email = ?', [$email]); return false; }
        q('DELETE FROM login_codes WHERE email = ?', [$email]); return true;
    });
    if (!$ok) { note_attempt('enter'); json_out(['error' => 'Code galat hai ya purana ho gaya.'], 401); }
    $t = bin2hex(random_bytes(24)); q('INSERT INTO logins (hash, email) VALUES (?, ?)', [hash('sha256', $t), $email]); $cookie($t, time() + LOGIN_DAYS * 86400); $_COOKIE['phk_me'] = $t;
}
if ($do === 'out') { if (is_string($_COOKIE['phk_me'] ?? null)) q('DELETE FROM logins WHERE hash = ?', [hash('sha256', $_COOKIE['phk_me'])]); $cookie('', 1); json_out(['email' => '']); }
$me = customer(); if ($me === '') json_out(['email' => '']);
$rows = q("SELECT o.*, (SELECT img FROM order_items WHERE order_id = o.id ORDER BY id LIMIT 1) img, (SELECT GROUP_CONCAT(name, ', ') FROM order_items WHERE order_id = o.id) what FROM orders o WHERE o.email = ? COLLATE NOCASE ORDER BY o.id DESC LIMIT 100", [$me])->fetchAll();
$state = function (array $o) { $j = array_filter(journey($o), fn($x) => $x['state'] === 'now'); return $j ? end($j)['title'] : ''; };
$last = array_values(array_filter($rows, fn($o) => !$o['gift']))[0] ?? null;   // a gift went to somebody else's address
json_out(['email' => $me, 'orders' => array_map(fn($o) => ['ref' => $o['ref'], 'token' => $o['token'], 'at' => when($o['created_at'], 'j M Y'), 'total' => (int) $o['total'], 'img' => $o['img'], 'what' => $o['what'], 'state' => $state($o), 'test' => (bool) $o['test']], $rows),
    'address' => $last ? array_intersect_key($last, array_flip(['name', 'phone', 'line', 'landmark', 'city', 'state', 'pincode'])) : null,
    'help' => array_map(fn($t) => ['ref' => $t['ref'], 'token' => $t['token'], 'topic' => TOPICS[$t['topic']] ?? '', 'status' => $t['status'], 'at' => when($t['at'], 'j M Y')], q('SELECT * FROM tickets WHERE email = ? ORDER BY id DESC LIMIT 30', [$me])->fetchAll())]);
