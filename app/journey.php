<?php
/* What happens to an order after it is placed, told the way a customer wants to hear it:
   where the parcel is, how far a return has got, when the money comes, and swapping a thing for another size or colour. */

// {n} is the tracking number. The ones without it only have a page to type the number into.
const COURIERS = [
    'Delhivery' => 'https://www.delhivery.com/track-v2/package/{n}', 'Blue Dart' => 'https://www.bluedart.com/trackdartresultthirdparty?trackFor=0&trackNo={n}',
    'DTDC' => 'https://www.dtdc.com/track-your-shipment/', 'Xpressbees' => 'https://www.xpressbees.com/shipment/tracking?awbNo={n}', 'Ekart' => 'https://ekartlogistics.com/shipmenttrack/{n}',
    'India Post' => 'https://www.indiapost.gov.in/', 'Shadowfax' => 'https://tracker.shadowfax.in/', 'Amazon Shipping' => 'https://track.amazon.in/tracking/{n}',
];
// The steps someone can add between two statuses: [what the team sees, what the customer sees]
const STEPS = [
    'shipped' => ['hub' => ['Reached a place on the way', 'Aage nikla'], 'out' => ['Out for delivery', 'Aaj aa raha hai'], 'missed' => ['Delivery was tried, nobody took it', 'Delivery wala aaya tha, mila nahi']],
    'return_asked' => ['approved' => ['Return approved', 'Return manzoor'], 'pickup' => ['Pickup planned', 'Pickup tay hua'], 'picked' => ['Picked up, or sent by the customer', 'Wapas nikal gaya']],
];
function courier_link(array $o): string
{
    if ($o['track_url'] !== '') return $o['track_url'];
    $flat = fn(string $s) => strtolower((string) preg_replace('/[^a-z]/i', '', $s));
    if ($flat($o['courier']) !== '') foreach (COURIERS as $name => $url) if (str_contains($flat($o['courier']), $flat($name))) return !str_contains($url, '{n}') || $o['tracking'] !== '' ? str_replace('{n}', rawurlencode(preg_replace('/\s+/', '', $o['tracking'])), $url) : '';
    return '';
}

/* ------------------------------------------------------------------- dates */
// The day $n working days after $from (YYYY-MM-DD). Sundays do not count.
function working_day(string $from, int $n): string { $t = strtotime("$from 12:00"); while ($n > 0) { $t = strtotime('+1 day', $t); if (date('w', $t) !== '0') $n--; } return date('Y-m-d', $t); }
// "4 to 7" in Settings is [4, 7]. Empty if nobody has filled it in.
function delivery_days(): array { preg_match_all('/\d+/', setting('delivery_days'), $m); $d = array_map(fn($n) => min(60, (int) $n), array_slice($m[0], 0, 2)); sort($d); return $d ? [$d[0], $d[1] ?? $d[0]] : []; }
function eta_now(): string { $d = delivery_days(); return $d ? working_day(date('Y-m-d'), $d[1]) : ''; }
function day(string $ymd): string   // Sat, 27 Dec, or "aaj"
{
    if ($ymd === '') return '';
    return match ($ymd) { date('Y-m-d') => 'aaj', date('Y-m-d', strtotime('+1 day')) => 'kal', default => date('D, j M', strtotime($ymd)) };
}
function is_day(string $s): bool { return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]); }

/* ------------------------------------------------------------------- steps */
function add_step(array $o, string $kind, string $note, string $by): ?string
{
    $s = STEPS[$o['status']][$kind] ?? null;
    if (!$s) return 'That step does not fit where the order is now.';
    q('INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, ?, ?, ?)', [$o['id'], $o['status'], $kind, $note, $by]);
    if ($kind !== 'hub') send_mail($o['email'], "{$s[1]}, {$o['ref']}", "{$o['name']}, " . match ($kind) {
        'out' => 'tera order aaj pahunch raha hai.' . ($o['payment'] === 'cod' ? ' Cash ready rakhna: ' . rs((int) $o['total']) . '.' : ''), 'missed' => 'delivery wala aaya tha, par order diya nahi ja saka. ' . ($o['gift'] ? 'Phir try karega.' : 'Phone paas rakh, phir aayega.'),
        'approved' => 'tera return manzoor ho gaya.', 'pickup' => 'courier wapas lene aayega.', 'picked' => 'tera return nikal gaya hai. Humein milte hi bata denge.' }
        . ($note !== '' ? "\n\n$note" : '') . "\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
    return null;
}
// Has the courier already taken the return?
function return_moving(int $id): bool { return (bool) qv("SELECT 1 FROM order_events WHERE order_id = ? AND kind = 'picked' AND id > (SELECT MAX(id) FROM order_events WHERE order_id = ? AND status = 'return_asked' AND kind = '')", [$id, $id]); }
function returned_on(int $id): string { return when(qv("SELECT MIN(at) FROM order_events WHERE order_id = ? AND status IN ('returned', 'cancelled')", [$id]) ?: null, 'Y-m-d'); }
// The last day the refund was promised for, once the thing is back or a paid order is cancelled. '' if no money is due.
function refund_by(array $o): string { return in_array($o['status'], ['returned', 'cancelled'], true) && !$o['refund'] && $o['want'] === '' && can_refund($o) ? working_day(returned_on((int) $o['id']), max(1, (int) setting('refund_days'))) : ''; }

function upi_ok(string $s): bool { return strlen($s) <= 60 && (bool) preg_match('/^[\w.\-]{2,}@[a-zA-Z]{2,}$/', $s); }
// Can the customer still say where the refund should go?
function upi_open(array $o): bool { return !$o['refund'] && $o['want'] === '' && can_refund($o) && !pay_of($o); }   // online payments go back on their own way

// The day it should arrive, in words. "Out for delivery" today beats the promised date, unless the team moved the date after that.
function eta_say(array $o): string
{
    if (!in_array($o['status'], ['new', 'confirmed', 'shipped'], true)) return '';
    $e = $o['status'] === 'shipped' ? q1("SELECT kind, at FROM order_events WHERE order_id = ? AND (kind <> 'note' OR note LIKE 'Should arrive by %') ORDER BY id DESC LIMIT 1", [$o['id']]) : null;
    return $e && $e['kind'] === 'out' && when($e['at'], 'Y-m-d') === date('Y-m-d') ? 'aaj' : day($o['eta']);
}

/* Every step so far and the ones still to come, for the order page. Each: [title, note, when, state], state being did, now or next. */
function journey(array $o): array
{
    $say = ['new' => 'Order mila', 'confirmed' => 'Pack ho raha hai', 'shipped' => 'Nikal gaya', 'delivered' => 'Pahunch gaya', 'return_asked' => $o['want'] === 'exchange' ? 'Badalne ko bola' : 'Return maanga', 'cancelled' => 'Cancel ho gaya', 'returned' => was_paid($o) ? 'Humein wapas mil gaya' : 'Wapas aa gaya'];
    $go = []; $was = '';
    foreach (q('SELECT status, kind, note, by_who, at FROM order_events WHERE order_id = ? ORDER BY id', [$o['id']]) as $e) {
        if ($e['kind'] !== '') { if (isset(STEPS[$e['status']][$e['kind']])) $go[] = ['key' => $e['kind'], 'title' => STEPS[$e['status']][$e['kind']][1], 'note' => $e['note'], 'at' => $e['at']]; elseif ($e['kind'] === 'kept') { $go[] = ['key' => 'kept', 'title' => 'Return rehne diya', 'note' => '', 'at' => $e['at']]; $was = 'delivered'; } elseif ($e['kind'] === 'paid') $go[] = ['key' => 'paid', 'title' => 'Paise mil gaye', 'note' => '', 'at' => $e['at']]; continue; }
        if ($e['status'] === $was) continue;   // a note to the team, from before notes had their own mark
        if ($was === 'return_asked' && $e['status'] === 'delivered') $go[] = ['key' => 'refused', 'title' => 'Return nahi ho paya', 'note' => $e['note'], 'at' => $e['at']];
        else {
            // stepping back to fix a mistake: forget what came after
            $seen = array_search($e['status'], array_column($go, 'key'), true);
            if ($seen !== false && $e['status'] !== 'return_asked') $go = array_slice($go, 0, $seen + 1);
            else $go[] = ['key' => $e['status'], 'title' => $say[$e['status']] ?? $e['status'], 'at' => $e['at'],
                'note' => match ($e['status']) { 'shipped' => trim("{$o['courier']} {$o['tracking']}"), 'cancelled' => $e['by_who'] === 'Customer' ? 'Tune cancel kiya.' : $e['note'], 'return_asked' => RETURN_WA[$o['return_reason']] ?? '', default => '' }];
        }
        $was = $e['status'];
    }
    $out = array_map(fn($s) => ['title' => $s['title'], 'note' => $s['note'], 'when' => when($s['at'], 'j M, g:i a'), 'state' => 'did', 'key' => $s['key']], $go);
    if ($o['refund']) $out[] = ['title' => rs((int) $o['refund']) . ' bhej diye', 'note' => $o['refund_note'], 'when' => date('j M', strtotime($o['refunded_on'])), 'state' => 'did', 'key' => 'refund'];
    if ($o['exchange_ref'] !== '') $out[] = ['title' => 'Naya wala bana diya', 'note' => $o['exchange_ref'], 'when' => '', 'state' => 'did', 'key' => 'exchange'];
    if ($out) $out[count($out) - 1]['state'] = 'now';
    $has = array_column($go, 'key'); $next = [];
    $order = eta_say($o); if ($order !== '' && $order !== 'aaj') $order .= ' tak';
    if ($o['status'] === 'new') $next = [...(unpaid($o) ? [['Tere paise aayenge', 'Uske baad hi pack karenge']] : []), ['Pack hoga', ''], ['Niklega', ''], ['Pahunchega', $order]];
    if ($o['status'] === 'confirmed') $next = [['Niklega', ''], ['Pahunchega', $order]];
    if ($o['status'] === 'shipped') $next = [['Pahunchega', $order]];
    $last = $o['want'] === 'exchange' ? ['Naya wala niklega', ''] : ['Refund aayega', refund_by($o) !== '' ? day(refund_by($o)) . ' tak' : 'Maal milne ke ' . max(1, (int) setting('refund_days')) . ' working days mein'];
    if ($o['status'] === 'return_asked') {
        $at = array_search('return_asked', array_reverse($has, true), true); $since = array_slice($has, (int) $at);
        $next = [...(array_intersect(['approved', 'pickup', 'picked'], $since) ? [] : [['Hum dekh ke batayenge', '']]), ...(in_array('picked', $since, true) ? [] : [['Wapas niklega', '']]), ['Humein milega', ''], $last];
    }
    if (in_array($o['status'], ['returned', 'cancelled'], true) && $o['exchange_ref'] === '' && !$o['refund'] && ($o['want'] === 'exchange' || refund_by($o) !== '')) $next = [$last];
    foreach ($next as [$t, $n]) $out[] = ['title' => $t, 'note' => $n, 'when' => '', 'state' => 'next', 'key' => ''];
    return $out;
}
const RETURN_WA = ['damaged' => 'Toota ya kharab nikla', 'wrong' => 'Galat cheez aayi', 'size' => 'Size theek nahi', 'mind' => 'Pasand nahi aaya'];

/* --------------------------------------------------------------- exchanges */
// Can this one line of an order be swapped for that colour and size? Returns the new colour's row, or why not (a string for the customer).
function swap_for(array $item, string $ckey, string $size): array|string
{
    $p = q1('SELECT p.* FROM products p WHERE p.id = ? AND ' . ON_SALE, [$item['product_id']]);
    $c = $p ? q1('SELECT * FROM colours WHERE product_id = ? AND ckey = ?', [$p['id'], $ckey]) : null;
    $sizes = $p ? array_map('strval', json_decode($p['sizes'], true) ?: []) : [];
    if (!$c || ($sizes ? !in_array($size, $sizes, true) : $size !== '')) return 'Yeh colour ya size ab nahi hai.';
    $s = q1('SELECT qty, sku FROM stock WHERE product_id = ? AND ckey = ? AND size = ?', [$p['id'], $ckey, $size]);
    if ($s && (int) $s['qty'] < (int) $item['qty']) return 'Yeh colour ya size khatam ho gaya. Doosra chun, ya paise wapas le.';
    return $c + ['sku' => $s['sku'] ?? '', 'counted' => (bool) $s];
}
/* Makes the replacement once the old one is back. It carries the money already paid, so sales, commission and the bill stay as they were. Returns the new ref, or [error]. */
function send_exchange(int $id, string $by): string|array
{
    return transact(function () use ($id, $by) {
        $o = q1('SELECT * FROM orders WHERE id = ?', [$id]); $items = q('SELECT * FROM order_items WHERE order_id = ?', [$id])->fetchAll();
        if (!$o || $o['status'] !== 'returned' || $o['want'] !== 'exchange' || $o['exchange_ref'] !== '' || $o['refund'] || count($items) !== 1) return ['This one cannot be exchanged now.'];
        $i = $items[0]; $c = swap_for($i, $o['want_ckey'], $o['want_size']);
        if (is_string($c)) return ['That colour or size is sold out or no longer in the shop. Give a refund instead, or agree on another one with the customer.'];
        $new = array_merge($o, ['ref' => new_ref(), 'token' => bin2hex(random_bytes(16)), 'once' => 'swap-' . bin2hex(random_bytes(12)), 'status' => 'confirmed', 'payment' => 'exchange', 'exchange_of' => $o['ref'], 'split_from' => '', 'want' => '', 'want_ckey' => '', 'want_size' => '',
            'return_reason' => '', 'refund_to' => '', 'courier' => '', 'tracking' => '', 'track_url' => '', 'note' => '', 'eta' => eta_now(), 'created_at' => gmdate('Y-m-d H:i:s')]); unset($new['id']);
        q('INSERT INTO orders (' . implode(', ', array_keys($new)) . ') VALUES (' . implode(', ', array_fill(0, count($new), '?')) . ')', array_values($new)); $to = (int) db()->lastInsertId();
        $row = array_merge($i, ['order_id' => $to, 'ckey' => $c['ckey'], 'colour' => $c['name'], 'size' => $o['want_size'], 'img' => $c['img'], 'sku' => $c['sku']]); unset($row['id']);
        q('INSERT INTO order_items (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
        if ($c['counted']) stock_move((int) $i['product_id'], $c['ckey'], $o['want_size'], -(int) $i['qty'], 'Sent as an exchange', $new['ref'], $by);
        q("INSERT INTO order_events (order_id, status, note, by_who) VALUES (?, 'confirmed', ?, ?)", [$to, "Replaces {$o['ref']}", $by]);
        q('UPDATE orders SET exchange_ref = ? WHERE id = ?', [$new['ref'], $id]);
        q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, 'returned', 'note', ?, ?)", [$id, "Replaced by {$new['ref']}", $by]);
        return $new['ref'];
    });
}

/* ------------------------------------------------------------ stock alerts */
// Emails everyone who asked about something that can be bought again, once.
function send_alerts(): void
{
    foreach (q("SELECT a.*, p.name, p.slug, c.name colour FROM stock_alerts a JOIN products p ON p.id = a.product_id JOIN colours c ON c.product_id = a.product_id AND c.ckey = a.ckey
        LEFT JOIN stock s ON s.product_id = a.product_id AND s.ckey = a.ckey AND s.size = a.size WHERE (s.qty IS NULL OR s.qty > 0) AND " . ON_SALE . ' LIMIT 200')->fetchAll() as $a) {
        if (!q('DELETE FROM stock_alerts WHERE product_id = ? AND ckey = ? AND size = ? AND email = ?', [$a['product_id'], $a['ckey'], $a['size'], $a['email']])->rowCount()) continue;
        send_mail($a['email'], "{$a['name']} wapas aa gaya", "{$a['name']}, {$a['colour']}" . ($a['size'] !== '' ? ", size {$a['size']}" : '') . " phir se dukaan mein hai. Jaldi aa, zyada nahi hain.\n\nhttps://pagalhaikya.com/product.php?p={$a['slug']}\n\nTune poocha tha, isliye bataya. Yeh ek hi email tha.\n\nPagal Hai Kya?\n");
    }
}

/* --------------------------------------------------------- customer logins */
const LOGIN_DAYS = 90;
function customer(): string   // the email of the signed-in customer, or ''
{
    $c = $_COOKIE['phk_me'] ?? '';
    return is_string($c) && preg_match('/^[a-f0-9]{48}$/', $c) ? (string) (qv("SELECT email FROM logins WHERE hash = ? AND at > datetime('now', '-" . LOGIN_DAYS . " days')", [hash('sha256', $c)]) ?: '') : '';
}

/* ------------------------------------------------------------ help tickets */
const TOPICS = ['where' => 'Order kahan hai?', 'return' => 'Return ya refund', 'product' => 'Kisi cheez ke baare mein', 'complaint' => 'Shikayat', 'other' => 'Kuch aur'];
const TOPICS_EN = ['where' => 'Where is my order', 'return' => 'Return or refund', 'product' => 'About a product', 'complaint' => 'Complaint', 'other' => 'Something else'];

/* ------------------------------------------------- moving an order along */
// The buttons on an order's "Next step", used by the admin and by the shop panel (api/hub.php).
const MARK = ['confirmed' => 'Confirm order', 'shipped' => 'Mark as shipped', 'delivered' => 'Mark as delivered', 'cancelled' => 'Cancel order', 'returned' => 'Mark as returned', 'return_asked' => 'Customer wants to return it'];
// Is moving to $to going back a step, to fix a mistake?
function is_back(string $from, string $to): bool { $order = array_keys(STATUSES); return !in_array($to, ['cancelled', 'returned'], true) && array_search($to, $order) < array_search($from, $order); }
/* Moves an order to $to with everything that goes with it: tracking details when it ships, the activity log,
   the customer's email (only when it moves forward) and the seller's. $in: courier, tracking, track_url, eta, why, restock.
   Returns an error to show, or null when it moved. */
function order_move(array $o, string $to, array $u, array $in): ?string
{
    $v = fn(string $k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
    $id = (int) $o['id']; $here = '/admin/order.php?ref=' . $o['ref']; $sid = seller_of($u);
    if (!isset(STATUSES[$to])) return 'Choose what happens next.';
    $courier = clip($v('courier'), 60); $track = clip($v('tracking'), 60); $link = clip($v('track_url'), 400);
    if ($to === 'shipped' && $o['status'] === 'confirmed') {
        if ($link !== '' && !preg_match('#^https://[^\s"<>]+$#', $link)) return 'The tracking link has to start with https://';
        q('UPDATE orders SET courier = ?, tracking = ?, track_url = ?, eta = ? WHERE id = ?', [$courier, $track, $link, is_day($v('eta')) && $v('eta') >= date('Y-m-d') ? $v('eta') : $o['eta'], $id]);
    }
    if ($to === 'delivered' && $o['status'] === 'return_asked' && $v('why') === '') return 'Write why the return is refused. The customer sees it.';
    $note = $to === 'shipped' ? trim("$courier $track") : clip($v('why'), 200);
    if ($err = move_order($id, $to, $u['name'], $note, $v('restock') === '1')) return $err;
    log_act($u, "Moved {$o['ref']} to " . strtolower(STATUSES[$to]), $here);
    if ($to === 'cancelled' && $o['payment'] === 'online' && $o['paid_on'] === '') pay_close($o);   // so nobody can still pay for it
    // moving an order back to fix a mistake tells nobody
    $forward = ['shipped' => ['new', 'confirmed'], 'delivered' => ['shipped'], 'cancelled' => ['new', 'confirmed'], 'returned' => ['return_asked']];
    if (in_array($o['status'], $forward[$to] ?? [], true)) tell_customer(q1('SELECT * FROM orders WHERE id = ?', [$id]), $to, $note);
    if ($to === 'cancelled' && $o['seller_id']) {
        if ($sid) send_mail(setting('notify_email'), "Order {$o['ref']} cancelled by the seller", "{$u['name']}" . ($note !== '' ? ": $note" : ' gave no reason.') . "\n\nhttps://pagalhaikya.com$here\n");
        else send_mail((string) qv('SELECT email FROM sellers WHERE id = ?', [$o['seller_id']]), "Order {$o['ref']} was cancelled", "The shop cancelled it" . ($note !== '' ? ": $note" : '.') . " Don't ship it.\n");
    }
    if ($o['status'] === 'return_asked' && $to === 'delivered') send_mail($o['email'], "Return for {$o['ref']}", "{$o['name']}, is baar return nahi ho payega" . ($note !== '' ? ": $note" : '.') . "\n\nKoi sawaal ho toh WhatsApp kar.\n\nPagal Hai Kya?\n");
    return null;
}
