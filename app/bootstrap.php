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
const SCHEMA = 10;
function migrate(PDO $pdo): void
{
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= SCHEMA) return;
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $v = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        if ($v < 1) { $pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql')); seed($pdo); }
        if ($v < 2) $pdo->exec("CREATE TABLE waiting (phone TEXT PRIMARY KEY, items TEXT NOT NULL DEFAULT '[]', at TEXT NOT NULL DEFAULT (datetime('now')))");   // people who want to know when the shop opens
        if ($v < 3) $pdo->exec((string) file_get_contents(__DIR__ . '/schema-3.sql'));   // team roles, sellers, stock history, coupons, returns, invoices, visitors
        if ($v < 4) { $pdo->exec((string) file_get_contents(__DIR__ . '/schema-4.sql')); categories_from_products($pdo); }
        if ($v < 5) $pdo->exec("ALTER TABLE visitors ADD COLUMN ip TEXT NOT NULL DEFAULT ''; CREATE INDEX visitors_day ON visitors (day)");   // blanked after IP_DAYS
        if ($v < 6) $pdo->exec((string) file_get_contents(__DIR__ . '/schema-6.sql'));   // reviews, part returns, invoices that keep what they said
        if ($v < 7) $pdo->exec((string) file_get_contents(__DIR__ . '/schema-7.sql'));   // tracking steps, exchanges, help, customer logins, stock alerts
        if ($v < 8) $pdo->exec("ALTER TABLE products ADD COLUMN material TEXT NOT NULL DEFAULT ''; UPDATE products SET material = 'Pure leather'");   // not everything is leather; older products said this on their page
        if ($v < 9) $pdo->exec((string) file_get_contents(__DIR__ . '/schema-9.sql'));   // gifts
        if ($v < 10) $pdo->exec((string) file_get_contents(__DIR__ . '/schema-10.sql'));   // online payment
        $pdo->exec('PRAGMA user_version = ' . SCHEMA);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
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

// Version 4: every product that existed becomes a category of its own, with the same picture, eyes and line,
// so the home page looks the same and the team can then add more products to each.
function categories_from_products(PDO $pdo): void
{
    $plural = ['batua' => 'Wallets', 'kandha' => 'Sling bags', 'patti' => 'Card holders', 'jhola' => 'Tote bags', 'peti' => 'Belts', 'safar' => 'Passport covers', 'daftar' => 'Laptop sleeves', 'chaabi' => 'Key rings'];
    $add = $pdo->prepare('INSERT INTO categories (slug, name, what, says, bg, img, flat, eyes, sort) VALUES (?,?,?,?,?,?,?,?,?)');
    $put = $pdo->prepare('UPDATE products SET category_id = ? WHERE id = ?');
    $n = 0;
    foreach ($pdo->query('SELECT p.*, (SELECT img FROM colours c WHERE c.product_id = p.id ORDER BY sort LIMIT 1) img, (SELECT flat FROM colours c WHERE c.product_id = p.id ORDER BY sort LIMIT 1) flat FROM products p ORDER BY p.sort, p.id')->fetchAll() as $p) {
        $add->execute([$p['slug'], $p['name'], $plural[$p['slug']] ?? $p['what'], $p['says'], $p['bg'], $p['img'] ?? '', (int) ($p['flat'] ?? 0), $p['eyes'], $n++]);
        $put->execute([(int) $pdo->lastInsertId(), $p['id']]);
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
    'gift_fee'        => '30',  // gift packing, once per checkout
    'upi_id'          => '',    // where gifts are paid. Empty: the team sends payment details on WhatsApp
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
    'low_stock'       => '3',   // "running low" at this many or fewer, unless a variant has its own number
    'gst_rate'        => '',    // percent, for products without their own; empty: invoices carry no tax lines
    'business_state'  => '',    // decides CGST + SGST or IGST on invoices
    'invoice_prefix'  => 'PHK',
    'sellers_open'    => '0',   // 1: the "Sell with us" form takes applications
    'default_commission' => '20',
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
// How long visits are kept. The privacy page states both numbers, so changing them here changes the promise.
const VISIT_DAYS = 120, IP_DAYS = 30;
function forget_visits(): void
{
    $old = date('Y-m-d', strtotime('-' . VISIT_DAYS . ' days'));
    q('DELETE FROM visitors WHERE day < ?', [$old]); q('DELETE FROM product_views WHERE day < ?', [$old]);
    q("UPDATE visitors SET ip = '' WHERE day < ? AND ip <> ''", [date('Y-m-d', strtotime('-' . IP_DAYS . ' days'))]);
}
// A copy of the whole database once a day, kept for BACKUPS days. It protects against a mistake or a broken file;
// it sits on the same server, so the owner should also download one now and then (Team > Backups).
const BACKUPS = 14;
function backup_dir(): string { return data_dir() . '/backups'; }
// Returns what went wrong, or null.
function backup_db(bool $again = false): ?string
{
    $file = backup_dir() . '/phk-' . date('Y-m-d') . '.sqlite'; if (is_file($file) && !$again) return null;
    try {
        if (!is_dir(backup_dir())) mkdir(backup_dir(), 0700, true);
        $tmp = $file . '.' . bin2hex(random_bytes(4)); 
        if (version_compare((string) qv('SELECT sqlite_version()'), '3.27', '>=') && !getenv('PHK_OLD_SQLITE')) db()->exec('VACUUM INTO ' . db()->quote($tmp));
        elseif (class_exists('SQLite3')) { $from = new SQLite3(data_dir() . '/phk.sqlite', SQLITE3_OPEN_READONLY); $from->busyTimeout(5000); $to = new SQLite3($tmp); if (!$from->backup($to)) throw new RuntimeException('copying failed'); $to->close(); $from->close(); }   // older servers
        else throw new RuntimeException('this server needs SQLite 3.27 or the sqlite3 extension for PHP');
        chmod($tmp, 0600); if ($again && is_file($file)) unlink($file); rename($tmp, $file);
        foreach (array_slice(array_reverse(glob(backup_dir() . '/phk-*.sqlite') ?: []), BACKUPS) as $old) unlink($old);
        return null;
    } catch (Throwable $e) { error_log('phk backup: ' . $e->getMessage()); if (isset($tmp)) @unlink($tmp); return $e->getMessage(); }
}
// Once-a-day jobs. The first visitor of the day starts them, and so does opening the admin.
function daily(): void
{
    backup_db(); forget_visits(); send_alerts();
    q("DELETE FROM login_codes WHERE at < datetime('now', '-1 day')"); q("DELETE FROM logins WHERE at < datetime('now', '-" . LOGIN_DAYS . " days')"); q("DELETE FROM stock_alerts WHERE at < datetime('now', '-180 days')");
}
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

// Returns whether the server took the email. On a local test shop it is written to mail.log instead.
function send_mail(string $to, string $subject, string $body): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    if (DEV) return (bool) file_put_contents(data_dir() . '/mail.log', "To: $to\nSubject: $subject\n\n$body\n-----\n", FILE_APPEND);
    $from = 'orders@pagalhaikya.com';
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, "From: Pagal Hai Kya <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\n", '-f' . $from);
}

const STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu',
    'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra',
    'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];

// What makes a product (as p) visible and buyable: switched on, approved, and its seller (if any) is active.
const ON_SALE = "p.active = 1 AND p.review = '' AND (p.seller_id IS NULL OR p.seller_id IN (SELECT id FROM sellers WHERE status = 'active'))
    AND (p.category_id IS NULL OR p.category_id IN (SELECT id FROM categories WHERE active = 1))";

/* -------------------------------------------------------------------- stock */

function low_at(?int $own): int { return $own ?? (int) setting('low_stock'); }
// Changes a counted stock number by $change and writes down why. Returns the new count, or null if that variant is not counted.
// The count never goes below 0: a bigger take is cut to what is there.
function stock_move(int $pid, string $ckey, string $size, int $change, string $why, string $ref = '', string $by = ''): ?int
{
    $now = qv('SELECT qty FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$pid, $ckey, $size]);
    if ($now === false) return null;
    $change = max($change, -(int) $now);
    if ($change === 0) return (int) $now;
    q('UPDATE stock SET qty = qty + ? WHERE product_id = ? AND ckey = ? AND size = ?', [$change, $pid, $ckey, $size]);
    q('INSERT INTO stock_moves (product_id, ckey, size, change, qty_after, why, ref, by_who) VALUES (?,?,?,?,?,?,?,?)', [$pid, $ckey, $size, $change, (int) $now + $change, $why, $ref, $by]);
    if ($change > 0) stock_is_back();
    return (int) $now + $change;
}
// Once per request, when stock was added: emails the people who were waiting for it.
function stock_is_back(): void { static $set = false; if (!$set) { $set = true; register_shutdown_function(function () { try { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); send_alerts(); } catch (Throwable $e) { error_log('phk alerts: ' . $e->getMessage()); } }); } }
function stock_log(int $pid, string $ckey, string $size, int $change, int $after, string $why, string $ref = '', string $by = ''): void
{
    if ($change > 0) stock_is_back();
    if ($change) q('INSERT INTO stock_moves (product_id, ckey, size, change, qty_after, why, ref, by_who) VALUES (?,?,?,?,?,?,?,?)', [$pid, $ckey, $size, $change, $after, $why, $ref, $by]);
}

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

const STATUSES = ['new' => 'New', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'return_asked' => 'Return asked', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];
const PAYMENTS = ['cod' => 'Cash on delivery', 'exchange' => 'Already paid (exchange)', 'upi' => 'UPI, before it ships', 'online' => 'Online'];
// where an order can go from each status: forward, or one step back to fix a mistake
const MOVES = ['new' => ['confirmed', 'cancelled'], 'confirmed' => ['shipped', 'cancelled', 'new'], 'shipped' => ['delivered', 'returned', 'confirmed'],
    'delivered' => ['return_asked', 'returned', 'shipped'], 'return_asked' => ['returned', 'delivered'], 'cancelled' => [], 'returned' => []];
// orders that count as sold
const SOLD = "status NOT IN ('cancelled', 'returned') AND NOT (payment = 'online' AND paid_on = '')";
// orders waiting for an online payment. Nobody has to do anything about these: they are paid within minutes or cancel themselves
const NOT_PAID = "(payment = 'online' AND paid_on = '')";
const RETURN_WHY = ['damaged' => 'Damaged or faulty', 'wrong' => 'Wrong item sent', 'size' => 'Size does not fit', 'mind' => 'Changed their mind'];

// Moves an order and puts its stock back when it is cancelled (or returned in good shape). Returns an error or null.
function move_order(int $id, string $to, string $by, string $note = '', bool $restock = true, string $kind = ''): ?string
{
    return transact(function () use ($id, $to, $by, $note, $restock, $kind) {
        $o = q1('SELECT status, ref, payment, paid_on FROM orders WHERE id = ?', [$id]);
        if (!$o || !isset(MOVES[$o['status']]) || !in_array($to, MOVES[$o['status']], true)) return 'That order has already moved on. Reload the page.';
        if (unpaid($o) && in_array($to, ['confirmed', 'shipped'], true)) return $o['payment'] === 'online' ? 'This order is not paid for yet. It can move once the money is in.' : 'This gift is not paid for yet. Record the payment first.';
        q('UPDATE orders SET status = ? WHERE id = ?', [$to, $id]);
        q('INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, ?, ?, ?)', [$id, $to, $kind, $note, $by]);
        if ($to === 'cancelled' || ($to === 'returned' && $restock)) {
            foreach (q('SELECT product_id, ckey, size, qty FROM order_items WHERE order_id = ?', [$id])->fetchAll() as $i) {
                if ($i['product_id'] !== null) stock_move((int) $i['product_id'], $i['ckey'], $i['size'], (int) $i['qty'], $to === 'cancelled' ? 'Order cancelled' : 'Returned', $o['ref'], $by);
            }
        }
        return null;
    });
}
// When the order reached the customer, or null: the first "delivered" since it last shipped. Refusing a return does not start the days again.
function delivered_at(int $id): ?string
{
    return qv("SELECT at FROM order_events WHERE order_id = ? AND status = 'delivered' AND id > COALESCE((SELECT MAX(id) FROM order_events WHERE order_id = ? AND status IN ('confirmed', 'shipped')), 0) ORDER BY id LIMIT 1", [$id, $id]) ?: null;
}
// Did we get the money? Cash on delivery is only paid when it is delivered, so a parcel nobody accepted has nothing to refund.
// Gifts are paid by UPI before they ship, so that nobody asks the person who gets it for cash.
function was_paid(array $o): bool { return match ($o['payment']) { 'cod' => delivered_at((int) $o['id']) !== null, 'upi', 'online' => $o['paid_on'] !== '', default => true }; }
function unpaid(array $o): bool { return in_array($o['payment'], ['upi', 'online'], true) && $o['paid_on'] === ''; }
function gift_unpaid(array $o): bool { return $o['payment'] === 'upi' && $o['paid_on'] === ''; }   // paid by hand: somebody has to record it
// What the buyer still has to pay for this order, with the other parcels of the same checkout.
function gift_due(array $o): int { return (int) qv("SELECT COALESCE(SUM(total), 0) FROM orders WHERE payment = ? AND paid_on = '' AND (id = ? OR (basket = ? AND basket <> '' AND status = 'new'))", [$o['payment'], $o['id'], $o['basket']]); }
function how_to_pay(array $o): string { return setting('upi_id') !== '' ? 'UPI ID: ' . setting('upi_id') . "\nAmount: " . rs(gift_due($o)) . "\nNote mein likh: {$o['ref']}" : rs(gift_due($o)) . ' kahan bhejna hai, hum WhatsApp pe bata denge.'; }
// A test order has nothing to refund, unless real or test money went through Cashfree for it.
function can_refund(array $o): bool { return (!$o['test'] || $o['payment'] === 'online') && in_array($o['status'], ['returned', 'return_asked', 'cancelled'], true) && $o['exchange_ref'] === '' && was_paid($o); }
// What the returns policy promises: the delivery and gift charges come back only when the item was damaged or wrong.
function refund_due(array $o): int { return (int) $o['total'] - (in_array($o['return_reason'], ['mind', 'size'], true) ? (int) $o['delivery'] + (int) $o['gift_fee'] : 0); }
// Why the shop said no to a return, or null if it didn't.
function return_refused(int $id): ?string
{
    $e = q1("SELECT note FROM order_events WHERE order_id = ? AND status = 'delivered' AND kind = '' AND id > (SELECT MIN(id) FROM order_events WHERE order_id = ? AND status = 'return_asked') ORDER BY id DESC LIMIT 1", [$id, $id]);
    return $e ? $e['note'] : null;
}
function new_ref(): string
{
    $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do { $ref = 'PHK-'; for ($i = 0; $i < 6; $i++) $ref .= $abc[random_int(0, 30)]; } while (qv('SELECT 1 FROM orders WHERE ref = ?', [$ref]));
    return $ref;
}
/* Takes some pieces out of a delivered order (or one with a return asked) into an order of their own, so only those go through the return.
   $take: [order_items id => how many]. Returns the id to carry on with: the new order, the same one if everything was chosen, or null if nothing was. */
function split_order(int $id, array $take, string $by): ?int
{
    require_once __DIR__ . '/invoice.php';
    $o = q1('SELECT * FROM orders WHERE id = ?', [$id]);
    $may = ['delivered', 'return_asked'];
    if (!$o || !in_array($o['status'], $may, true)) return null;
    if (!$o['test']) invoice(invoiced_order($o));   // the invoice covers the whole order, so it is made before anything leaves it
    return transact(function () use ($id, $take, $by, $may) {
        $o = q1('SELECT * FROM orders WHERE id = ?', [$id]); if (!in_array($o['status'], $may, true)) return null;
        $items = q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetchAll(); $worth = $pieces = $stay = 0;
        foreach ($items as &$i) { $i['go'] = max(0, min((int) $i['qty'], (int) ($take[$i['id']] ?? 0))); $pieces += $i['go']; $stay += $i['qty'] - $i['go']; $worth += $i['go'] * $i['unit_price']; }
        unset($i);
        if (!$pieces) return null;
        if (!$stay) return $id;
        $off = (int) floor($o['discount'] * $worth / max(1, (int) $o['subtotal'])); $basket = $o['basket'] ?: $o['once'];
        $new = array_merge($o, ['ref' => new_ref(), 'token' => bin2hex(random_bytes(16)), 'once' => 'part-' . bin2hex(random_bytes(12)), 'basket' => $basket, 'subtotal' => $worth, 'discount' => $off, 'delivery' => 0, 'gift_fee' => 0, 'total' => $worth - $off,
            'note' => '', 'exchange_of' => '', 'refund' => 0, 'refund_note' => '', 'refunded_on' => '', 'split_from' => $o['split_from'] ?: $o['ref']]);
        unset($new['id']);
        q('INSERT INTO orders (' . implode(', ', array_keys($new)) . ') VALUES (' . implode(', ', array_fill(0, count($new), '?')) . ')', array_values($new)); $to = (int) db()->lastInsertId();
        q('UPDATE orders SET basket = ?, subtotal = subtotal - ?, discount = discount - ?, total = total - ? WHERE id = ?', [$basket, $worth, $off, $worth - $off, $id]);
        q('INSERT INTO order_events (order_id, status, kind, note, by_who, at) SELECT ?, status, kind, note, by_who, at FROM order_events WHERE order_id = ? ORDER BY id', [$to, $id]);
        foreach ($items as $i) if ($i['go']) {
            $fee = (int) round($i['fee'] * $i['go'] / $i['qty']); $row = array_merge($i, ['order_id' => $to, 'qty' => $i['go'], 'fee' => $fee]); unset($row['id'], $row['go']);
            q('INSERT INTO order_items (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
            if ($i['go'] === (int) $i['qty']) q('DELETE FROM order_items WHERE id = ?', [$i['id']]); else q('UPDATE order_items SET qty = qty - ?, fee = fee - ? WHERE id = ?', [$i['go'], $fee, $i['id']]);
        }
        q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', ?, ?)", [$id, $o['status'], "$pieces " . ($pieces === 1 ? 'piece' : 'pieces') . " moved to {$new['ref']} for a return", $by]);
        return $to;
    });
}
// The email a customer gets when their order moves, if they gave an address.
function tell_customer(array $o, string $to, string $note = ''): void
{
    $days = max(1, (int) setting('refund_days'));
    [$head, $text] = match ($to) {
        'shipped' => ["Order {$o['ref']} nikal gaya", ($o['gift'] ? 'tera gift raste mein hai. Unhe humne kuch nahi bataya.' : 'tera order raste mein hai.') . ($o['tracking'] !== '' ? "\n\n{$o['courier']} tracking number: {$o['tracking']}" : '') . (($l = courier_link($o)) !== '' ? "\n$l" : '') . ($o['eta'] !== '' ? "\n\n" . date('j M', strtotime($o['eta'])) . ' tak pahunch jana chahiye.' : '')],
        'delivered' => $o['gift'] ? ["Gift pahunch gaya, {$o['ref']}", "{$o['gift_name']} ko tera gift mil gaya. Ab unke phone ka wait kar."] : ["Order {$o['ref']} pahunch gaya", 'order mil gaya na? Kaisa laga, order page pe bata de. Bill bhi wahin hai.'],
        'cancelled' => ["Order {$o['ref']} cancel ho gaya", "tera order humne cancel kar diya hai" . ($note !== '' ? ": $note" : '.') . (unpaid($o) ? "\n\nPaise bhej diye the? Humein bata, wapas kar denge." : (!was_paid($o) ? "\n\nCash on delivery tha, toh tujhe kuch nahi dena." : "\n\nTere paise $days working days mein wapas aa jayenge."))],
        'returned' => was_paid($o) ? ["Return mil gaya, {$o['ref']}", $o['want'] === 'exchange' ? 'tera return humein mil gaya. Ab naya wala bhejte hain.' : "tera return humein mil gaya. Refund " . (refund_by($o) !== '' ? date('j M', strtotime(refund_by($o))) . ' tak' : "$days working days mein") . ' aa jayega.' . (pay_of($o) ? ' Jahan se diye the, wahin.' : '') . ($o['refund_to'] === '' && !pay_of($o) ? "\n\nUPI ID nahi di hai. Order page pe daal de, paise wahin aayenge." : '')] : ['', ''],
        default => ['', ''],
    };
    if ($head !== '') send_mail($o['email'], $head, "{$o['name']}, $text\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
}
// The message the WhatsApp button on an order starts with.
function wa_text(array $o): string
{
    return "Hi {$o['name']}, Pagal Hai Kya se. Tera order {$o['ref']}, " . match ($o['status']) {
        'new' => gift_unpaid($o) ? "gift hai toh paise pehle.\n" . how_to_pay($o) . "\nPaise aate hi pack karenge." : (unpaid($o) ? "ke paise abhi nahi aaye. Yahan se de sakta hai:\nhttps://pagalhaikya.com/order.html?t={$o['token']}" : ($o['paid_on'] !== '' ? 'ke paise mil gaye. Ab pack karte hain.' : 'total ' . rs((int) $o['total']) . ', cash on delivery. Confirm karun?')), 'confirmed' => 'pack ho raha hai.', 'shipped' => 'nikal gaya hai.' . ($o['tracking'] !== '' ? " {$o['courier']} {$o['tracking']}." : '') . ($o['payment'] === 'cod' ? ' Cash ready rakhna: ' . rs((int) $o['total']) . '.' : ''),
        'delivered' => $o['gift'] ? 'pahunch gaya. Surprise ho gaya!' : 'pahunch gaya na? Kaisa laga?', 'return_asked' => 'ka return tune maanga hai. Uske baare mein baat karni thi.', 'cancelled' => 'cancel ho gaya hai.', 'returned' => 'wapas aa gaya hai.' };
}
// Which return reasons the customer can pick now. Empty: no return possible.
// As the returns policy promises: damaged or wrong items within the return window (7 days if there is none), anything else within the window.
function return_options(array $o): array
{
    if ($o['status'] !== 'delivered' || $o['test'] || !policies_live() || !($at = delivered_at((int) $o['id'])) || return_refused((int) $o['id']) !== null) return [];
    $days = (time() - strtotime($at . ' UTC')) / 86400; $window = (int) setting('return_days');
    $can = [];
    foreach (array_keys(RETURN_WHY) as $k) { $limit = in_array($k, ['damaged', 'wrong'], true) ? ($window ?: 7) : $window; if ($limit > 0 && $days <= $limit) $can[] = $k; }
    return $can;
}

// A GST percent as typed ("12", "12%", "2.5"), cleaned up, or '' if it isn't one.
function gst_rate(string $s): string
{
    $s = trim(str_replace('%', '', $s));
    return preg_match('/^\d{1,2}(\.\d{1,2})?$/', $s) && (float) $s <= 40 ? rtrim(rtrim(number_format((float) $s, 2, '.', ''), '0'), '.') : '';
}

/* ------------------------------------------------------------------ coupons */

// How many baskets used this coupon. Orders placed together count once; cancelled and test orders don't count.
function coupon_used(string $code): int
{
    return (int) qv("SELECT COUNT(DISTINCT CASE basket WHEN '' THEN 'o' || id ELSE basket END) FROM orders WHERE coupon = ? AND status <> 'cancelled' AND test = 0", [$code]);
}
// The discount a coupon gives, or the reason it can't be used (in the shop's voice). $lines: [[list price, price paid, qty], ...]
function coupon_discount(string $code, array $lines, string $phone = ''): int|string
{
    $c = q1('SELECT * FROM coupons WHERE code = ? AND active = 1', [$code]);
    if (!$c || ($c['ends'] !== '' && $c['ends'] < date('Y-m-d'))) return 'Yeh coupon nahi chalega.';
    $all = 0; $base = 0;
    foreach ($lines as [$list, $unit, $qty]) { $all += $unit * $qty; if ($c['stack'] || $unit >= $list) $base += $unit * $qty; }
    if ($all < (int) $c['min_total']) return 'Yeh coupon ' . rs((int) $c['min_total']) . ' ya usse zyada pe chalta hai.';
    if ((int) $c['uses'] > 0 && coupon_used($c['code']) >= (int) $c['uses']) return 'Yeh coupon khatam ho gaya.';
    if ($phone !== '' && $c['per_phone'] && qv("SELECT 1 FROM orders WHERE coupon = ? AND phone = ? AND status <> 'cancelled' AND test = 0", [$c['code'], $phone])) return 'Yeh coupon tu pehle hi use kar chuka hai.';
    if ($base === 0) return 'Bargain wale maal pe coupon nahi lagta. Poore price wale pe lagega.';
    $off = $c['kind'] === 'flat' ? (int) $c['value'] : intdiv($base * (int) $c['value'], 100);
    if ((int) $c['max_off'] > 0) $off = min($off, (int) $c['max_off']);
    return max(0, min($off, $base));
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
    $u = empty($_SESSION['uid']) ? null : q1('SELECT * FROM users WHERE id = ? AND disabled = 0', [$_SESSION['uid']]);
    // a seller login only works while its seller is active or paused
    if ($u && $u['role'] === 'seller' && !qv("SELECT 1 FROM sellers WHERE id = ? AND status IN ('active', 'paused')", [(int) $u['seller_id']])) $u = null;
    // changing a password signs that person out everywhere else
    if ($u && !hash_equals($_SESSION['mark'] ?? '', substr(hash('sha256', $u['hash']), 0, 16))) $u = null;
    return $u;
}
function sign_in(array $u): void { session(); session_regenerate_id(true); $_SESSION['uid'] = (int) $u['id']; $_SESSION['mark'] = substr(hash('sha256', $u['hash']), 0, 16); }
// The parts of the admin a staff login can be given. The owner has all of them, plus Team and the activity log.
const AREAS = [
    'orders'    => ['Orders', 'See orders and customer addresses, move them along, print slips and invoices'],
    'products'  => ['Products', "Add and edit products, and approve sellers' products"],
    'stock'     => ['Stock', 'Change stock counts and see their history'],
    'customers' => ['Customers', 'The customer list, and downloading it'],
    'money'     => ['Money', 'Sales numbers, reports and refunds'],
    'sellers'   => ['Sellers', 'Add sellers and record what they are paid'],
    'marketing' => ['Coupons', 'Coupons and the opening-day list'],
    'live'      => ['Live', 'Who is on the shop now and who came before, with their IP addresses'],
    'settings'  => ['Settings', 'Shop settings and policies'],
];
// Sellers get orders, products and stock, but only their own; each page narrows it with seller_of().
function can(string $area, ?array $u = null): bool
{
    $u ??= me();
    if (!$u) return false;
    if ($u['role'] === 'owner') return true;
    if ($u['role'] === 'seller') return in_array($area, ['orders', 'products', 'stock'], true);
    return in_array($area, json_decode($u['areas'], true) ?: [], true);
}
function seller_of(array $u): ?int { return $u['role'] === 'seller' ? (int) $u['seller_id'] : null; }
function admin(string $area = ''): array
{
    $u = me() ?? redirect('/admin/login.php');
    if (is_post()) csrf_check();
    q("UPDATE users SET seen_at = datetime('now') WHERE id = ? AND (seen_at IS NULL OR seen_at < datetime('now', '-60 seconds'))", [$u['id']]);
    if ($area !== '' && !can($area, $u)) {
        http_response_code(403);
        if (function_exists('head')) { head('Not for your login', '', $u); echo '<h1>Not for your login</h1><p class="none">Your login cannot open this page. The owner can change that under Team.</p>'; foot(); }
        exit;
    }
    return $u;
}
// Writes down who did what, for the activity log.
function log_act(array $u, string $what, string $link = ''): void
{
    q('INSERT INTO activity (user_id, who, what, link, ip) VALUES (?, ?, ?, ?, ?)', [$u['id'], $u['name'], mb_substr($what, 0, 300), $link, ip()]);
}

/* ------------------------------------------------------------------- photos */

// Re-draws an uploaded photo (which strips anything hidden in it) onto the 900 x 1000 shape the shop uses.
// Returns [path, kind]. kind 0: the background was already removed (a cut-out or render), kept whole.
// 1: a plain white background, kept whole; the shop blends the white into the coloured tile.
// 2: a real photo with its own background; cropped to fill the shape and shown as a photo, never tinted.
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
    $kind = 1; $white = true;   // see-through corners mean the background was already removed
    $s = max(4, intdiv(min($w, $ht), 40));   // look at a small square in each corner, not one pixel
    foreach ([[0, 0], [$w - $s, 0], [0, $ht - $s], [$w - $s, $ht - $s]] as [$x0, $y0])
        for ($y = $y0; $y < $y0 + $s; $y += 2) for ($x = $x0; $x < $x0 + $s; $x += 2) {
            $c = imagecolorat($im, $x, $y);
            if ((($c >> 24) & 127) > 60) $kind = 0;
            elseif (min(($c >> 16) & 255, ($c >> 8) & 255, $c & 255) < 238) $white = false;
        }
    if ($kind && !$white) $kind = 2;
    $out = imagecreatetruecolor(900, 1000); imagealphablending($out, false);
    imagefill($out, 0, 0, $kind ? imagecolorallocate($out, 255, 255, 255) : imagecolorallocatealpha($out, 255, 255, 255, 127));
    $k = ($kind === 2 ? 'max' : 'min')(900 / $w, 1000 / $ht); $nw = (int) round($w * $k); $nh = (int) round($ht * $k);
    imagecopyresampled($out, $im, intdiv(900 - $nw, 2), intdiv(1000 - $nh, 2), 0, 0, $nw, $nh, $w, $ht);
    imagesavealpha($out, true);
    $dir = ROOT . '/site/uploads'; if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.webp';
    if (!imagewebp($out, "$dir/$name", 86)) throw new RuntimeException('The photo could not be saved.');
    return ["uploads/$name", $kind];
}
require __DIR__ . '/journey.php';
require __DIR__ . '/pay.php';
