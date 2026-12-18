<?php
/* Make an admin, or reset one's password:  php bin/create-admin.php you@example.com "Your Name"
   Prints the password once. Change it under Team after signing in. */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
$email = strtolower(trim($argv[1] ?? '')); $name = trim($argv[2] ?? '') ?: 'Admin';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Usage: php bin/create-admin.php email \"Name\"\n"); exit(1); }
$abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'; $pass = '';
for ($i = 0; $i < 16; $i++) $pass .= $abc[random_int(0, strlen($abc) - 1)];
q('INSERT INTO users (email, name, hash) VALUES (?, ?, ?) ON CONFLICT(email) DO UPDATE SET hash = excluded.hash', [$email, $name, password_hash($pass, PASSWORD_DEFAULT)]);
echo "Admin: $email\nPassword: $pass\nSign in: https://pagalhaikya.com/admin/\n";
