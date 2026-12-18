<?php
/* Set the password of the first login (and make that login if there is none):  php bin/set-password.php 'new password' */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
$pass = $argv[1] ?? '';
if (strlen($pass) < 10) { fwrite(STDERR, "Use at least 10 characters.\n"); exit(1); }
$hash = password_hash($pass, PASSWORD_DEFAULT); $u = q1('SELECT id, email FROM users ORDER BY id LIMIT 1');
if ($u) q('UPDATE users SET hash = ? WHERE id = ?', [$hash, $u['id']]);
else q('INSERT INTO users (email, name, hash) VALUES (?, ?, ?)', ['admin@pagalhaikya.com', 'Admin', $hash]);
echo 'Password set for ', $u['email'] ?? 'admin@pagalhaikya.com', "\n";
