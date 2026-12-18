<?php
/* POST: place an order. {once, items: [{id, colour, size, qty, price}], name, phone, email, pincode, line, landmark, city, state}
   Prices are checked here: a bargained price counts only if it is at or above the product's lowest price. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
$text = fn(string $k, int $max) => clip(is_string($in[$k] ?? null) ? $in[$k] : '', $max);

$test = setting('shop_open') !== '1';
if ($test && !me()) json_out(['error' => 'Dukaan abhi khuli nahi hai. Thoda ruk.'], 403);

// a double tap or a retry on bad internet gets the same order back, not a second one
$once = $text('once', 64);
if (!preg_match('/^[a-z0-9-]{16,64}$/', $once)) json_out(['error' => 'Bad request'], 400);
if ($o = q1('SELECT ref, token FROM orders WHERE once = ?', [$once])) json_out($o);
if (!$test && too_many('order', 30, 60)) json_out(['error' => 'Bahut saare order ho gaye. Ek ghante baad try kar.'], 429);

$phone = preg_replace('/\D/', '', $text('phone', 20));
if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
if (strlen($phone) === 11 && $phone[0] === '0') $phone = substr($phone, 1);
$a = ['name' => $text('name', 80), 'phone' => $phone, 'pincode' => $text('pincode', 6), 'line' => $text('line', 200), 'landmark' => $text('landmark', 100), 'city' => $text('city', 60), 'state' => $text('state', 60), 'email' => $text('email', 120)];
$bad = [];
if (mb_strlen($a['name']) < 2) $bad['name'] = 'Naam toh bata.';
if (!preg_match('/^[6-9]\d{9}$/', $phone)) $bad['phone'] = '10 digit ka mobile number daal.';
if (!preg_match('/^[1-9]\d{5}$/', $a['pincode'])) $bad['pincode'] = '6 digit ka pincode daal.';
elseif (pin_blocked($a['pincode'])) $bad['pincode'] = 'Is pincode pe abhi delivery nahi hai.';
if (mb_strlen($a['line']) < 6) $bad['line'] = 'Poora address likh. Ghar number, gali, area.';
if (mb_strlen($a['city']) < 2) $bad['city'] = 'City likh.';
if (!in_array($a['state'], STATES, true)) $bad['state'] = 'State chun.';
if ($a['email'] !== '' && !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) $bad['email'] = 'Yeh email sahi nahi lag raha.';
if ($bad) json_out(['error' => 'Kuch galat hai. Laal wale dekh.', 'fields' => $bad], 422);

$want = array_slice(is_array($in['items'] ?? null) ? array_values($in['items']) : [], 0, 30);
if (!$want) json_out(['error' => 'Thaila khaali hai.'], 422);

class Stop extends RuntimeException { public function __construct(string $m, public array $fix = []) { parent::__construct($m); } }
try {
    $order = transact(function () use ($want, $a, $once, $test) {
        $items = []; $fix = []; $sub = 0;
        foreach ($want as $n => $w) {
            $w = is_array($w) ? $w : [];
            $s = fn($k) => is_string($w[$k] ?? null) ? $w[$k] : '';
            $p = q1('SELECT * FROM products WHERE slug = ? AND active = 1', [$s('id')]);
            $c = $p ? q1('SELECT * FROM colours WHERE product_id = ? AND ckey = ?', [$p['id'], $s('colour')]) : null;
            if (!$c) throw new Stop('Thaile ki ek cheez ab dukaan mein nahi hai. Use hata de.', [['n' => $n, 'left' => 0]]);
            $sizes = array_map('strval', json_decode($p['sizes'], true) ?: []); $size = $s('size');
            if ($sizes ? !in_array($size, $sizes, true) : $size !== '') throw new Stop("{$p['name']} ka size phir se chun.", [['n' => $n, 'left' => 0]]);
            $qty = max(1, min(9, (int) ($w['qty'] ?? 1))); $asked = (int) ($w['price'] ?? 0);
            $unit = $asked >= (int) $p['floor'] && $asked < (int) $p['price'] ? $asked : (int) $p['price'];
            if ($asked !== $unit) { $fix[] = ['n' => $n, 'price' => $unit]; continue; }
            $left = qv('SELECT qty FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$p['id'], $c['ckey'], $size]);
            if ($left !== false) {
                if ((int) $left < $qty) throw new Stop((int) $left ? "{$p['name']} sirf $left bacha hai." : "{$p['name']} khatam ho gaya.", [['n' => $n, 'left' => (int) $left]]);
                q('UPDATE stock SET qty = qty - ? WHERE product_id = ? AND ckey = ? AND size = ?', [$qty, $p['id'], $c['ckey'], $size]);
            }
            $sub += $unit * $qty;
            $items[] = [$p['id'], $p['name'], $p['what'], $c['ckey'], $c['name'], $size, $c['img'], $qty, (int) $p['price'], $unit];
        }
        if ($fix) throw new Stop('Price badal gaya hai. Naya total dekh le.', $fix);
        $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do { $ref = 'PHK-'; for ($i = 0; $i < 6; $i++) $ref .= $abc[random_int(0, 30)]; } while (qv('SELECT 1 FROM orders WHERE ref = ?', [$ref]));
        $fee = delivery_fee($sub); $token = bin2hex(random_bytes(16));
        q('INSERT INTO orders (ref, token, once, name, phone, email, line, landmark, city, state, pincode, subtotal, delivery, total, test, ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$ref, $token, $once, $a['name'], $a['phone'], $a['email'], $a['line'], $a['landmark'], $a['city'], $a['state'], $a['pincode'], $sub, $fee, $sub + $fee, (int) $test, ip()]);
        $id = (int) db()->lastInsertId();
        foreach ($items as $i) q('INSERT INTO order_items (order_id, product_id, name, what, ckey, colour, size, img, qty, list_price, unit_price) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$id, ...$i]);
        q("INSERT INTO order_events (order_id, status, by_who) VALUES (?, 'new', 'Customer')", [$id]);
        return ['ref' => $ref, 'token' => $token, 'total' => $sub + $fee, 'items' => $items];
    });
} catch (Stop $e) {
    json_out(['error' => $e->getMessage(), 'fix' => $e->fix], 409);
}
note_attempt('order');

$list = implode("\n", array_map(fn($i) => "- {$i[1]}, {$i[4]}" . ($i[5] !== '' ? ", size {$i[5]}" : '') . " x {$i[7]}: " . rs($i[9] * $i[7]), $order['items'])) . "\nTotal: " . rs($order['total']) . ' (cash on delivery)';
$link = 'https://pagalhaikya.com';
send_mail(setting('notify_email'), ($test ? '[Test] ' : '') . "New order {$order['ref']}, " . rs($order['total']), "$list\n\n{$a['name']}, {$a['phone']}\n{$a['line']}\n{$a['city']}, {$a['state']} {$a['pincode']}\n\n$link/admin/order.php?ref={$order['ref']}\n");
send_mail($a['email'], "Order {$order['ref']} mil gaya", "{$a['name']}, tera order mil gaya.\n\n$list\n\nOrder yahan dekh: $link/order.html?t={$order['token']}\n\nPagal Hai Kya?\n");
json_out(['ref' => $order['ref'], 'token' => $order['token']]);
