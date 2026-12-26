<?php
/* POST: place an order. {once, items: [{id, colour, size, qty, price}], coupon, name, phone, email, pincode, line, landmark, city, state, gift, gift_name, gift_phone, gift_note}
   Prices are checked here: a bargained price counts only if it is at or above the product's lowest price.
   A gift goes to gift_name at that address and is paid by UPI before it ships. name, phone and email are always the buyer's.
   Items from different sellers become separate orders, one parcel each, placed together. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
$text = fn(string $k, int $max) => clip(is_string($in[$k] ?? null) ? $in[$k] : '', $max);

$test = setting('shop_open') !== '1';
if ($test && !me()) json_out(['error' => 'Dukaan abhi khuli nahi hai. Thoda ruk.'], 403);

// a double tap or a retry on bad internet gets the same order back, not a second one
$once = $text('once', 64);
if (!preg_match('/^[a-z0-9-]{16,64}$/', $once)) json_out(['error' => 'Bad request'], 400);
if ($o = q1('SELECT ref, token FROM orders WHERE once = ?', [$once])) json_out($o + ['parcels' => (int) qv('SELECT COUNT(*) FROM orders WHERE basket = ?', [$once])]);
if (!$test && too_many('order', 30, 60)) json_out(['error' => 'Bahut saare order ho gaye. Ek ghante baad try kar.'], 429);

$phone = mobile($text('phone', 20));
$a = ['name' => $text('name', 80), 'phone' => $phone, 'pincode' => $text('pincode', 6), 'line' => $text('line', 200), 'landmark' => $text('landmark', 100), 'city' => $text('city', 60), 'state' => $text('state', 60), 'email' => $text('email', 120)];
$gift = ($in['gift'] ?? false) === true; $g = ['name' => $gift ? $text('gift_name', 80) : '', 'phone' => $gift ? mobile($text('gift_phone', 20)) : '', 'note' => $gift ? $text('gift_note', 300) : ''];
$bad = [];
if ($gift && mb_strlen($g['name']) < 2) $bad['gift_name'] = 'Unka naam toh bata.';
if ($gift && $g['phone'] === '') $bad['gift_phone'] = 'Unka 10 digit ka mobile number daal.';
elseif ($gift && $g['phone'] === $phone) $bad['gift_phone'] = 'Yeh toh tera number hai. Courier tujhe hi call karega.';
if (mb_strlen($a['name']) < 2) $bad['name'] = 'Naam toh bata.';
if ($phone === '') $bad['phone'] = '10 digit ka mobile number daal.';
if (!preg_match('/^[1-9]\d{5}$/', $a['pincode'])) $bad['pincode'] = '6 digit ka pincode daal.';
elseif (pin_blocked($a['pincode'])) $bad['pincode'] = 'Is pincode pe abhi delivery nahi hai.';
if (mb_strlen($a['line']) < 6) $bad['line'] = 'Poora address likh. Ghar number, gali, area.';
if (mb_strlen($a['city']) < 2) $bad['city'] = 'City likh.';
if (!in_array($a['state'], STATES, true)) $bad['state'] = 'State chun.';
if ($a['email'] !== '' && !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) $bad['email'] = 'Yeh email sahi nahi lag raha.';
if ($bad) json_out(['error' => 'Kuch galat hai. Laal wale dekh.', 'fields' => $bad], 422);
$code = strtoupper($text('coupon', 30));

$want = array_slice(is_array($in['items'] ?? null) ? array_values($in['items']) : [], 0, 30);
if (!$want) json_out(['error' => 'Thaila khaali hai.'], 422);

class Stop extends RuntimeException { public function __construct(string $m, public array $fix = [], public int $status = 409, public array $fields = []) { parent::__construct($m); } }
try {
    $made = transact(function () use ($want, $a, $once, $test, $code, $gift, $g) {
        if ($o = q1('SELECT ref, token FROM orders WHERE once = ?', [$once])) return ['again' => $o];   // the same tap, sent twice at the same moment
        $items = []; $fix = []; $sub = 0; $taken = [];
        foreach ($want as $n => $w) {
            $w = is_array($w) ? $w : [];
            $s = fn($k) => is_string($w[$k] ?? null) ? $w[$k] : '';
            $p = q1('SELECT p.*, (SELECT commission FROM sellers WHERE id = p.seller_id) commission FROM products p WHERE p.slug = ? AND ' . ON_SALE, [$s('id')]);
            $c = $p ? q1('SELECT * FROM colours WHERE product_id = ? AND ckey = ?', [$p['id'], $s('colour')]) : null;
            if (!$c) throw new Stop('Thaile ki ek cheez ab dukaan mein nahi hai. Use hata de.', [['n' => $n, 'left' => 0]]);
            $sizes = array_map('strval', json_decode($p['sizes'], true) ?: []); $size = $s('size');
            if ($sizes ? !in_array($size, $sizes, true) : $size !== '') throw new Stop("{$p['name']} ka size phir se chun.", [['n' => $n, 'left' => 0]]);
            $qty = max(1, min(9, (int) ($w['qty'] ?? 1))); $asked = (int) ($w['price'] ?? 0);
            $unit = $asked >= (int) $p['floor'] && $asked < (int) $p['price'] ? $asked : (int) $p['price'];
            if ($asked !== $unit) { $fix[] = ['n' => $n, 'price' => $unit]; continue; }
            $row = q1('SELECT qty, sku FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$p['id'], $c['ckey'], $size]);
            if ($row) {
                if ((int) $row['qty'] < $qty) throw new Stop((int) $row['qty'] ? "{$p['name']} sirf {$row['qty']} bacha hai." : "{$p['name']} khatam ho gaya.", [['n' => $n, 'left' => (int) $row['qty']]]);
                q('UPDATE stock SET qty = qty - ? WHERE product_id = ? AND ckey = ? AND size = ?', [$qty, $p['id'], $c['ckey'], $size]);
                $taken[] = [(int) $p['id'], $c['ckey'], $size, $qty, (int) $row['qty'] - $qty, (int) ($p['seller_id'] ?? 0)];
            }
            $sub += $unit * $qty;
            $seller = (int) ($p['seller_id'] ?? 0);
            $items[] = ['seller' => $seller, 'row' => [$p['id'], $p['name'], $p['what'], $c['ckey'], $c['name'], $size, $c['img'], $qty, (int) $p['price'], $unit,
                $seller ? (int) round($unit * $qty * (int) $p['commission'] / 100) : 0, $p['gst'] !== '' ? $p['gst'] : setting('gst_rate'), $p['hsn'], $row['sku'] ?? '']];
        }
        if ($fix) throw new Stop('Price badal gaya hai. Naya total dekh le.', $fix);

        $off = 0;
        if ($code !== '') {
            $c = coupon_discount($code, array_map(fn($i) => [$i['row'][8], $i['row'][9], $i['row'][7]], $items), $test ? '' : $a['phone']);
            if (is_string($c)) throw new Stop($c, [], 422, ['coupon' => $c]);
            $off = $c; $code = (string) qv('SELECT code FROM coupons WHERE code = ?', [$code]);
        }
        $fee = delivery_fee($sub - $off);

        // one order per parcel: the shop's own things first, then each seller's
        $groups = []; foreach ($items as $i) $groups[$i['seller']][] = $i['row'];
        ksort($groups);
        $out = []; $left = $off; $k = 0;
        foreach ($groups as $seller => $rows) {
            $gsub = array_sum(array_map(fn($r) => $r[9] * $r[7], $rows));
            $goff = ++$k === count($groups) ? $left : (int) floor($off * $gsub / max(1, $sub)); $left -= $goff;
            $gfee = $k === 1 ? $fee : 0; $wrap = $gift && $k === 1 ? (int) setting('gift_fee') : 0; $sum = $gsub - $goff + $gfee + $wrap;
            $ref = new_ref(); $token = bin2hex(random_bytes(16));
            q('INSERT INTO orders (ref, token, once, basket, seller_id, name, phone, email, line, landmark, city, state, pincode, subtotal, coupon, discount, delivery, total, test, ip, eta, payment, gift, gift_fee, gift_name, gift_phone, gift_note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$ref, $token, $k === 1 ? $once : "$once-$k", $once, $seller ?: null, $a['name'], $a['phone'], $a['email'], $a['line'], $a['landmark'], $a['city'], $a['state'], $a['pincode'], $gsub, $off ? $code : '', $goff, $gfee, $sum, (int) $test, ip(), $gift ? '' : eta_now(), $gift ? 'upi' : 'cod', (int) $gift, $wrap, $g['name'], $g['phone'], $g['note']]);
            $id = (int) db()->lastInsertId();
            foreach ($rows as $r) q('INSERT INTO order_items (order_id, product_id, name, what, ckey, colour, size, img, qty, list_price, unit_price, fee, gst, hsn, sku) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$id, ...$r]);
            q("INSERT INTO order_events (order_id, status, by_who) VALUES (?, 'new', 'Customer')", [$id]);
            foreach ($taken as $t) if ($t[5] === $seller) stock_log($t[0], $t[1], $t[2], -$t[3], $t[4], $test ? 'Test order' : 'Sold', $ref, 'Customer');
            $out[] = ['ref' => $ref, 'token' => $token, 'seller' => $seller, 'rows' => $rows, 'total' => $sum, 'discount' => $goff, 'delivery' => $gfee, 'wrap' => $wrap];
        }
        return ['orders' => $out, 'taken' => $taken];
    });
} catch (Stop $e) {
    json_out(['error' => $e->getMessage(), 'fix' => $e->fix] + ($e->fields ? ['fields' => $e->fields] : []), $e->status);
}
if (isset($made['again'])) json_out($made['again'] + ['parcels' => (int) qv('SELECT COUNT(*) FROM orders WHERE basket = ?', [$once])]);
note_attempt('order');

$eta = $gift ? '' : eta_now(); $site = 'https://pagalhaikya.com'; $tag = $test ? '[Test] ' : '';
$list = fn(array $o) => implode("\n", array_map(fn($i) => "- {$i[1]}, {$i[4]}" . ($i[5] !== '' ? ", size {$i[5]}" : '') . " x {$i[7]}: " . rs($i[9] * $i[7]), $o['rows']))
    . ($o['discount'] ? "\nCoupon: -" . rs($o['discount']) : '') . ($o['delivery'] ? "\nDelivery: " . rs($o['delivery']) : '') . ($o['wrap'] ? "\nGift packing: " . rs($o['wrap']) : '') . "\nTotal: " . rs($o['total']) . ($gift ? ' (gift, paid by UPI before it ships)' : ' (cash on delivery)');
$to = ($gift ? "GIFT for {$g['name']}, {$g['phone']}" : "{$a['name']}, {$a['phone']}") . "\n{$a['line']}" . ($a['landmark'] !== '' ? ", near {$a['landmark']}" : '') . "\n{$a['city']}, {$a['state']} {$a['pincode']}" . ($g['note'] !== '' ? "\n\nThe card says: {$g['note']}" : '');
$from = $gift ? "\n\nBought by {$a['name']}, {$a['phone']}. It is a surprise, so talk to the buyer, never to {$g['name']}. Wait for the payment before you pack it." : '';
foreach ($made['orders'] as $o) {
    $seller = $o['seller'] ? q1('SELECT name, email FROM sellers WHERE id = ?', [$o['seller']]) : null;
    send_mail(setting('notify_email'), $tag . "New order {$o['ref']}, " . rs($o['total']) . ($seller ? " ({$seller['name']})" : ''), $list($o) . "\n\n$to$from\n\n$site/admin/order.php?ref={$o['ref']}\n");
    if ($seller) send_mail($seller['email'], $tag . "New order {$o['ref']} on Pagal Hai Kya", ($gift ? "You have a new gift order. It is a surprise, so don't contact the person it goes to. Pack it once the shop has the payment.\n\n" : "You have a new order to pack and ship.\n\n") . $list($o) . "\n\n$to\n\n$site/admin/order.php?ref={$o['ref']}\n");
}
$all = $made['orders'];
send_mail($a['email'], "Order {$all[0]['ref']} mil gaya", "{$a['name']}, tera order mil gaya." . (count($all) > 1 ? ' Yeh ' . count($all) . ' parcel mein aayega.' : '') . ($gift ? "\n\n{$g['name']} ko surprise milega. Hum unhe kuch nahi batayenge.\n\nPaise pehle bhej de, unse cash nahi maangenge.\n" . how_to_pay(q1('SELECT * FROM orders WHERE ref = ?', [$all[0]['ref']])) : '') . "\n\n"
    . implode("\n\n", array_map(fn($o) => (count($all) > 1 ? "Parcel {$o['ref']}\n" : '') . $list($o) . ($eta !== '' ? "\n" . date('j M', strtotime($eta)) . ' tak pahunch jana chahiye.' : '') . "\nDekh: $site/order.html?t={$o['token']}", $all)) . "\n\nPagal Hai Kya?\n");
// stock that just dropped to its low number
$low = [];
foreach ($made['taken'] as [$pid, $ck, $sz, $qty, $after]) {
    $own = qv('SELECT low_at FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$pid, $ck, $sz]);
    $at = low_at($own === null || $own === false ? null : (int) $own);
    if ($after <= $at && $after + $qty > $at) $low[] = qv('SELECT name FROM products WHERE id = ?', [$pid]) . " ($ck" . ($sz !== '' ? ", $sz" : '') . "): $after left";
}
if ($low && !$test) send_mail(setting('notify_email'), 'Running low: ' . count($low) . ' ' . (count($low) === 1 ? 'item' : 'items'), implode("\n", $low) . "\n\n$site/admin/inventory.php?show=low\n");
json_out(['ref' => $all[0]['ref'], 'token' => $all[0]['token'], 'parcels' => count($all)]);
