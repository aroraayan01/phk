<?php
/* Pagal Hai Kya back end: database, settings, sign-in, helpers.
   Plain PHP (8.1 or newer) and SQLite. No framework, no Composer, no config file.
   This folder sits outside site/, so nobody can open it in a browser. */

declare(strict_types=1);

const ROOT = __DIR__ . '/..';
define('DEV', PHP_SAPI === 'cli-server');
ini_set('display_errors', DEV || PHP_SAPI === 'cli' ? '1' : '0');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

/* ---------------------------------------------------------------- database */

// On the server: /home/<account>/phk-data, next to public_html and never inside it.
function data_dir(): string { return getenv('PHK_DATA') ?: dirname((string) realpath(ROOT), 2) . '/phk-data'; }

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = data_dir();
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('Cannot create the data folder');
    if (str_starts_with(realpath($dir) . DIRECTORY_SEPARATOR, realpath(ROOT) . DIRECTORY_SEPARATOR)) throw new RuntimeException('The data folder must be outside the website');
    $pdo = new PDO('sqlite:' . $dir . '/phk.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL;');
    migrate($pdo);
    return $pdo;
}

// To change the database later: raise SCHEMA and add the SQL under the new number.
const SCHEMA = 2;
function migrate(PDO $pdo): void
{
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= SCHEMA) return;
    $pdo->exec('BEGIN IMMEDIATE');
    $v = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($v < 1) { $pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql')); seed($pdo); }
    if ($v < 2) $pdo->exec("CREATE TABLE waiting (phone TEXT PRIMARY KEY, items TEXT NOT NULL DEFAULT '[]', at TEXT NOT NULL DEFAULT (datetime('now')))");   // people who want to know when the shop opens
    $pdo->exec('PRAGMA user_version = ' . SCHEMA);
    $pdo->exec('COMMIT');
}

function seed(PDO $pdo): void
{
    $p = $pdo->prepare('INSERT INTO products (slug, name, what, price, floor, bg, says, size, fits, eyes, sizes, sort, sample) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1)');
    $c = $pdo->prepare('INSERT INTO colours (product_id, ckey, name, hex, img, sort) VALUES (?,?,?,?,?,?)');
    $seed = json_decode((string) file_get_contents(__DIR__ . '/seed.json'), true);
    foreach ($seed['products'] as $i => $x) {
        $p->execute([$x['id'], $x['name'], $x['what'], $x['price'], $x['floor'], $x['bg'], $x['says'], $x['size'], $x['fits'], json_encode($x['eyes']), json_encode($x['sizes'] ?? []), $i]);
        $id = (int) $pdo->lastInsertId();
        foreach ($x['colours'] as $n => $key) $c->execute([$id, $key, $seed['colours'][$key][0], $seed['colours'][$key][1], "img/p/{$x['id']}-$key.webp", $n]);
    }
}

function q(string $sql, array $args = []): PDOStatement { $st = db()->prepare($sql); $st->execute($args); return $st; }
function q1(string $sql, array $args = []): ?array { return q($sql, $args)->fetch() ?: null; }
function qv(string $sql, array $args = []) { return q($sql, $args)->fetchColumn(); }

/* Run $f as one step: it all happens or none of it does. */
function transact(callable $f)
{
    db()->exec('BEGIN IMMEDIATE');
    try { $r = $f(); db()->exec('COMMIT'); return $r; } catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
}

/* ---------------------------------------------------------------- settings */

const SETTINGS = [
    'shop_open'       => '0',   // 0: only a signed-in admin can place (test) orders
    'delivery_fee'    => '0',
    'free_over'       => '0',   // 0: no free-delivery limit
    'blocked_pins'    => '',    // comma separated; "744" blocks every pincode starting with 744
    'support_phone'   => '',
    'notify_email'    => '',    // new order emails go here
    'business_name'   => '',    // as registered
    'business_address' => '',
    'gstin'           => '',
    // what the policy pages promise
    'support_email'   => '',
    'delivery_days'   => '4 to 7',
    'return_days'     => '7',   // 0: only damaged or wrong items
    'return_courier'  => 'customer', // who pays when someone just changes their mind: customer or us
    'refund_days'     => '7',
    'grievance_name'  => '',
    'grievance_role'  => 'Grievance Officer',
    'policies_live'   => '0',
    'waiting_list'    => '1',   // while the shop is closed, people can leave a number
];
// What still has to be filled in before the policy pages can be shown.
function policy_gaps(): array
{
    $need = ['business_name' => 'Business name', 'business_address' => 'Address', 'support_phone' => 'WhatsApp number', 'support_email' => 'Support email', 'grievance_name' => 'Grievance officer', 'delivery_days' => 'Delivery time'];
    return array_filter($need, fn($k) => setting($k) === '', ARRAY_FILTER_USE_KEY);
}
function policies_live(): bool { return setting('policies_live') === '1' && !policy_gaps(); }
function setting(string $k): string
{
    static $all = null;
    $all ??= q('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string) ($all[$k] ?? SETTINGS[$k] ?? '');
}
function delivery_fee(int $subtotal): int
{
    $over = (int) setting('free_over');
    return $over > 0 && $subtotal >= $over ? 0 : (int) setting('delivery_fee');
}
function pin_blocked(string $pin): bool
{
    foreach (explode(',', setting('blocked_pins')) as $x) if (trim($x) !== '' && str_starts_with($pin, trim($x))) return true;
    return false;
}

/* ----------------------------------------------------------------- helpers */

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function post(string $k, string $d = ''): string { return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : $d; }
function get(string $k, string $d = ''): string { return isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $d; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function redirect(string $url): never { header('Location: ' . $url); exit; }
// 10 digits, or '' if it is not an Indian mobile number
function mobile(string $s): string
{
    $n = (string) preg_replace('/\D/', '', $s);
    if (strlen($n) === 12 && str_starts_with($n, '91')) $n = substr($n, 2);
    if (strlen($n) === 11 && $n[0] === '0') $n = substr($n, 1);
    return preg_match('/^[6-9]\d{9}$/', $n) ? $n : '';
}
function ip(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function when(?string $utc, string $f = 'j M Y, g:i a'): string { return $utc ? date($f, strtotime($utc . ' UTC')) : ''; }
function clip(string $s, int $max): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, $max); }
function rs(int $n): string   // Indian commas: 1,23,456
{
    $s = (string) abs($n); $last = substr($s, -3); $rest = substr($s, 0, -3);
    return ($n < 0 ? '-' : '') . '₹' . ($rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' : '') . $last;
}
function json_out($data, int $code = 200): never
{
    http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}
// Store API calls are JSON posts with our own header. Another website cannot send either, so this stops forged requests.
function api_in(): array
{
    if (!is_post()) json_out(['error' => 'POST only'], 405);
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0 || ($_SERVER['HTTP_X_PHK'] ?? '') !== '1') json_out(['error' => 'Bad request'], 400);
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 100000), true);
    return is_array($in) ? $in : json_out(['error' => 'Bad request'], 400);
}
// True when this visitor has done $what too often lately.
function too_many(string $what, int $max, int $minutes): bool
{
    return (int) qv("SELECT COUNT(*) FROM attempts WHERE what = ? AND ip = ? AND at > datetime('now', ?)", [$what, ip(), "-$minutes minutes"]) >= $max;
}
function note_attempt(string $what): void { q("DELETE FROM attempts WHERE at < datetime('now', '-1 day')"); q('INSERT INTO attempts (what, ip) VALUES (?, ?)', [$what, ip()]); }

function send_mail(string $to, string $subject, string $body): void
{
    if (DEV || !filter_var($to, FILTER_VALIDATE_EMAIL)) return;
    $from = 'orders@pagalhaikya.com';
    @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, "From: Pagal Hai Kya <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\n", '-f' . $from);
}

const STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu',
    'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra',
    'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];

// Can any colour and size of this product be bought? A colour without a stock row is not counted, so it can.
function any_stock(int $id): bool
{
    $sizes = json_decode((string) qv('SELECT sizes FROM products WHERE id = ?', [$id]), true) ?: [''];
    foreach (q('SELECT ckey FROM colours WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN) as $c) foreach ($sizes as $s) {
        $n = qv('SELECT qty FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$id, $c, (string) $s]);
        if ($n === false || (int) $n > 0) return true;
    }
    return false;
}

/* ------------------------------------------------------------------- orders */

const STATUSES = ['new' => 'New', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];
const PAYMENTS = ['cod' => 'Cash on delivery'];
// where an order can go from each status: forward, or one step back to fix a mistake
const MOVES = ['new' => ['confirmed', 'cancelled'], 'confirmed' => ['shipped', 'cancelled', 'new'], 'shipped' => ['delivered', 'returned', 'confirmed'],
    'delivered' => ['returned', 'shipped'], 'cancelled' => [], 'returned' => []];

// Moves an order and puts its stock back when it is cancelled (or returned in good shape). Returns an error or null.
function move_order(int $id, string $to, string $by, string $note = '', bool $restock = true): ?string
{
    return transact(function () use ($id, $to, $by, $note, $restock) {
        $o = q1('SELECT status FROM orders WHERE id = ?', [$id]);
        if (!$o || !in_array($to, MOVES[$o['status']], true)) return 'That order has already moved on. Reload the page.';
        q('UPDATE orders SET status = ? WHERE id = ?', [$to, $id]);
        q('INSERT INTO order_events (order_id, status, note, by_who) VALUES (?, ?, ?, ?)', [$id, $to, $note, $by]);
        if ($to === 'cancelled' || ($to === 'returned' && $restock)) {
            foreach (q('SELECT product_id, ckey, size, qty FROM order_items WHERE order_id = ?', [$id])->fetchAll() as $i) {
                q('UPDATE stock SET qty = qty + ? WHERE product_id = ? AND ckey = ? AND size = ?', [$i['qty'], $i['product_id'], $i['ckey'], $i['size']]);
            }
        }
        return null;
    });
}

/* ---------------------------------------------------------- sessions, admin */

function session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off';
    session_name('phk_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
function csrf(): string { session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function csrf_check(): void { if (!hash_equals(csrf(), post('csrf'))) { http_response_code(400); exit('This form expired. Go back, reload the page and try again.'); } }
function flash(string $msg, string $type = 'ok'): void { session(); $_SESSION['flash'][] = [$type, $msg]; }

function me(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    if (empty($_COOKIE['phk_admin'])) return $u = null;   // ordinary shoppers never get a session
    session();
    $u = empty($_SESSION['uid']) ? null : q1('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]);
    // changing a password signs that person out everywhere else
    if ($u && !hash_equals($_SESSION['mark'] ?? '', substr(hash('sha256', $u['hash']), 0, 16))) $u = null;
    return $u;
}
function sign_in(array $u): void { session(); session_regenerate_id(true); $_SESSION['uid'] = (int) $u['id']; $_SESSION['mark'] = substr(hash('sha256', $u['hash']), 0, 16); }
function admin(): array
{
    $u = me() ?? redirect('/admin/login.php');
    if (is_post()) csrf_check();
    return $u;
}

/* ------------------------------------------------------------------- photos */

// Re-draws an uploaded photo (which strips anything hidden in it) onto the 900 x 1000 shape the shop uses.
// Returns [path, flat]. flat = the photo has a solid background, so the shop blends it into the coloured tile.
function save_photo(string $tmp, int $size): array
{
    if ($size > 12 * 1024 * 1024) throw new RuntimeException('That photo is over 12 MB. Use a smaller one.');
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($tmp); $dim = @getimagesize($tmp);
    if (!$dim || $dim[0] * $dim[1] > 50_000_000) throw new RuntimeException('That photo is too large or could not be read.');
    ini_set('memory_limit', '512M');
    $im = match ($type) { 'image/jpeg' => @imagecreatefromjpeg($tmp), 'image/png' => @imagecreatefrompng($tmp), 'image/webp' => @imagecreatefromwebp($tmp), default => false };
    if (!$im) throw new RuntimeException('Use a JPG, PNG or WebP photo.');
    $turn = $type === 'image/jpeg' && function_exists('exif_read_data') ? [3 => 180, 6 => -90, 8 => 90][@exif_read_data($tmp)['Orientation'] ?? 1] ?? 0 : 0;
    if ($turn) $im = imagerotate($im, $turn, 0);
    if (!imageistruecolor($im)) imagepalettetotruecolor($im);
    $w = imagesx($im); $ht = imagesy($im);
    if ($w < 300 || $ht < 300) throw new RuntimeException('That photo is too small. Use at least 300 x 300 pixels.');
    $flat = true;   // see-through corners mean the background was already removed
    foreach ([[0, 0], [$w - 1, 0], [0, $ht - 1], [$w - 1, $ht - 1]] as [$x, $y]) if (((imagecolorat($im, $x, $y) >> 24) & 127) > 60) $flat = false;
    $out = imagecreatetruecolor(900, 1000); imagealphablending($out, false);
    imagefill($out, 0, 0, $flat ? imagecolorallocate($out, 255, 255, 255) : imagecolorallocatealpha($out, 255, 255, 255, 127));
    $k = min(900 / $w, 1000 / $ht); $nw = (int) round($w * $k); $nh = (int) round($ht * $k);
    imagecopyresampled($out, $im, intdiv(900 - $nw, 2), intdiv(1000 - $nh, 2), 0, 0, $nw, $nh, $w, $ht);
    imagesavealpha($out, true);
    $dir = ROOT . '/site/uploads'; if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.webp';
    if (!imagewebp($out, "$dir/$name", 86)) throw new RuntimeException('The photo could not be saved.');
    return ["uploads/$name", $flat];
}
