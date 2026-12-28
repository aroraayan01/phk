<?php
/* The link to the shop panel: one panel that watches this shop and Xomexo together.
   The panel and this store share a key, kept in hub.key in phk-data (never in git).
   No key file: the link is off and api/hub.php and admin/hub-login.php answer 404.
   The same file, with only hub_key() different, is in the Xomexo repo. */

function hub_key(): ?string
{
    $f = data_dir() . '/hub.key';
    $k = is_file($f) ? trim((string) file_get_contents($f)) : '';
    return preg_match('/^[a-f0-9]{64}$/', $k) ? $k : null;
}
// Is this signed by the panel, and recent? $kind keeps a data request and a sign-in link from ever being swapped.
function hub_signed(string $kind, string $msg, string $sig, int $seconds): bool
{
    $key = hub_key();
    if ($key === null || !preg_match('/^[a-f0-9]{64}$/', $sig)) return false;
    parse_str($msg, $p);
    $t = (int) ($p['t'] ?? 0);
    if (abs(time() - $t) > $seconds) return false;
    return hash_equals(hash_hmac('sha256', $kind . "\n" . $msg, $key), $sig);
}
// A sign-in link works once.
function hub_once(string $nonce): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $nonce)) return false;
    db()->exec('CREATE TABLE IF NOT EXISTS hub_used (n TEXT PRIMARY KEY, at TEXT NOT NULL DEFAULT (datetime(\'now\')))');
    q("DELETE FROM hub_used WHERE at < datetime('now', '-1 day')");
    try { q('INSERT INTO hub_used (n) VALUES (?)', [$nonce]); return true; } catch (PDOException $e) { return false; }
}
