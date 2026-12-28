<?php
/* Online payment through Cashfree (https://www.cashfree.com/docs/api-reference/payments/latest).
   The customer pays on Cashfree's own page. Whether the money came is only ever decided by asking Cashfree's server (pay_check):
   neither the customer's browser nor what a webhook says is taken as proof.
   The keys are in cashfree.json in phk-data, not in the database, so a downloaded backup does not hold them. The owner sets them in Settings. */

const CF_VERSION = '2026-01-01';
const PAY_MINUTES = 30;    // how long Cashfree takes the money
const HOLD_MINUTES = 35;   // then the order is cancelled and its pieces go back on sale
const TIME_OVER = 'Time over';   // who cancelled it, in the order's history
const NO_REFUND = "('FAILED', 'CANCELLED', 'REJECTED')";

/* ------------------------------------------------------------------- keys */
function cf_file(): string { return data_dir() . '/cashfree.json'; }
// {id, secret, live, on}, or null when nothing has been set up.
function cf_keys(): ?array
{
    $k = is_file(cf_file()) ? json_decode((string) file_get_contents(cf_file()), true) : null;
    return is_array($k) && ($k['id'] ?? '') !== '' && ($k['secret'] ?? '') !== '' ? $k + ['live' => false, 'on' => false] : null;
}
function cf_save(array $k): bool
{
    $tmp = cf_file() . '.' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, json_encode($k)) === false) return false;
    @chmod($tmp, 0600); if (PHP_OS_FAMILY === 'Windows') @unlink(cf_file());
    return rename($tmp, cf_file());
}
// Can this visitor pay online? Test keys take pretend money, so only the team gets them.
function pay_online(): bool { $k = cf_keys(); return $k && $k['on'] && ($k['live'] || me() !== null); }

/* ---------------------------------------------------------------- the API */
function cf_base(?array $k = null): string { return DEV && getenv('PHK_CF') ? getenv('PHK_CF') : (($k ?? cf_keys())['live'] ?? false ? 'https://api.cashfree.com' : 'https://sandbox.cashfree.com'); }
// [HTTP status, answer]. Status 0: no answer.
function cf(string $method, string $path, ?array $body = null, ?array $keys = null): array
{
    $k = $keys ?? cf_keys(); if (!$k) return [0, []];
    if (!function_exists('curl_init')) { error_log('phk cashfree: PHP on this server has no curl extension'); return [0, []]; }
    $c = curl_init(cf_base($k) . '/pg' . $path);
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'x-api-version: ' . CF_VERSION, 'x-client-id: ' . $k['id'], 'x-client-secret: ' . $k['secret']]]);
    if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $r = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    if ($r === false) { error_log("phk cashfree: $method $path: " . curl_error($c)); return [0, []]; }
    $a = json_decode($r, true); $a = is_array($a) ? $a : [];
    if ($code >= 400 && $code !== 404) error_log("phk cashfree: $method $path: $code " . ($a['message'] ?? ''));
    return [$code, $a];
}
function site_url(): string { return DEV ? 'http://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1') : 'https://pagalhaikya.com'; }

/* ---------------------------------------------------------- taking payment */
// The parcels of this checkout that are still to be paid online.
function pay_orders(array $o): array { return q("SELECT * FROM orders WHERE payment = 'online' AND paid_on = '' AND status = 'new' AND (id = ? OR (basket = ? AND basket <> '')) ORDER BY id", [$o['id'], $o['basket']])->fetchAll(); }
function pay_rows(array $o, string $status = 'ACTIVE'): array { return q('SELECT * FROM payments WHERE basket = ? AND status = ? ORDER BY id DESC', [$o['basket'], $status])->fetchAll(); }
// Until when the order waits for its money. A new try starts the clock again.
function pay_until(array $o): int { return HOLD_MINUTES * 60 + max(strtotime($o['created_at'] . ' UTC'), (int) strtotime((qv('SELECT MAX(created_at) FROM payments WHERE basket = ?', [$o['basket']]) ?: '2000-01-01 00:00:00') . ' UTC')); }

/* Gets a Cashfree payment page ready. Returns ['session' => ...], ['paid' => true] if the money is already here, or ['error' => ...]. */
function pay_start(array $o): array
{
    $say = 'Payment abhi nahi khul raha. Ek minute baad try kar.';
    foreach (pay_rows($o) as $p) {
        $s = pay_check($p); $rows = pay_orders($o);
        if (!$rows) return ['paid' => true];
        if ($s === '') return ['error' => $say];
        if ($s !== 'ACTIVE') continue;
        if ((int) $p['amount'] === array_sum(array_column($rows, 'total')) && json_decode($p['orders'], true) === array_map('intval', array_column($rows, 'id')) && $p['expires'] > time() + 120) return ['session' => $p['session']];
        if (!pay_stop($p)) return pay_orders($o) ? ['error' => 'Pichla payment abhi band ho raha hai. Ek minute ruk.'] : ['paid' => true];
    }
    $rows = pay_orders($o); if (!$rows || !($k = cf_keys())) return ['error' => $say];
    $a = $rows[0]; $amount = array_sum(array_column($rows, 'total')); $ref = $a['ref'] . '-' . bin2hex(random_bytes(3)); $end = time() + PAY_MINUTES * 60; $site = site_url();
    $who = ['customer_id' => 'c' . $a['phone'], 'customer_phone' => $a['phone']]; if ($a['email'] !== '' && strlen($a['email']) <= 100) $who['customer_email'] = $a['email']; if (mb_strlen($a['name']) >= 3) $who['customer_name'] = $a['name'];
    [$code, $r] = cf('POST', '/orders', ['order_id' => $ref, 'order_amount' => $amount, 'order_currency' => 'INR', 'customer_details' => $who, 'order_expiry_time' => date('c', $end),
        'order_meta' => ['return_url' => "$site/order.html?t={$o['token']}&back=1"] + (DEV ? [] : ['notify_url' => "$site/api/cashfree.php"])]);
    if ($code !== 200 || !is_string($r['payment_session_id'] ?? null)) return ['error' => $say];
    q('INSERT INTO payments (cf_order, basket, orders, amount, live, session, expires) VALUES (?, ?, ?, ?, ?, ?, ?)', [$ref, $o['basket'], json_encode(array_map('intval', array_column($rows, 'id'))), $amount, (int) $k['live'], $r['payment_session_id'], $end]);
    return ['session' => $r['payment_session_id']];
}
/* Asks Cashfree how a payment stands and writes it down. Returns PAID, ACTIVE, EXPIRED or TERMINATED, or '' when there was no answer. */
function pay_check(array $p): string
{
    if (in_array($p['status'], ['PAID', 'EXTRA'], true)) return 'PAID';
    $k = cf_keys(); if (!$k) return '';
    if ((int) $p['live'] !== (int) $k['live']) return pay_mark($p, 'EXPIRED');   // made with the other set of keys
    [$code, $r] = cf('GET', '/orders/' . rawurlencode($p['cf_order']));
    if ($code === 404) return pay_mark($p, 'EXPIRED');
    $s = $code === 200 ? (string) ($r['order_status'] ?? '') : '';
    if ($s === 'PAID') {
        if ((float) ($r['order_amount'] ?? 0) !== (float) $p['amount'] || ($r['order_currency'] ?? '') !== 'INR') { error_log("phk cashfree: {$p['cf_order']} is paid with another amount"); return ''; }
        pay_done($p); return 'PAID';
    }
    return match ($s) { 'ACTIVE', 'TERMINATION_REQUESTED' => 'ACTIVE', 'EXPIRED', 'TERMINATED' => pay_mark($p, $s), default => '' };
}
function pay_mark(array $p, string $s): string { q("UPDATE payments SET status = ? WHERE id = ? AND status NOT IN ('PAID', 'EXTRA')", [$s, $p['id']]); return $s; }
// Closes a payment page so nobody can pay on it any more. False if that could not be made sure, or it was paid after all.
function pay_stop(array $p): bool
{
    [$code, $r] = cf('PATCH', '/orders/' . rawurlencode($p['cf_order']), ['order_status' => 'TERMINATED']);
    if ($code === 200 && ($r['order_status'] ?? '') === 'TERMINATED') { pay_mark($p, 'TERMINATED'); return true; }
    return in_array(pay_check($p), ['EXPIRED', 'TERMINATED'], true);
}
function pay_close(array $o): bool { $all = true; foreach (pay_rows($o) as $p) $all = pay_stop($p) && $all; return $all; }

// The money is here: writes it on every parcel it covers, once, and only then tells everybody about the order.
function pay_done(array $p): void
{
    $m = []; [$code, $list] = cf('GET', '/orders/' . rawurlencode($p['cf_order']) . '/payments');
    foreach ($code === 200 ? $list : [] as $x) if (is_array($x) && ($x['payment_status'] ?? '') === 'SUCCESS') { $m = $x; break; }
    $group = clip((string) ($m['payment_group'] ?? ''), 30); $bank = clip((string) ($m['bank_reference'] ?? ''), 60);
    $how = ['upi' => 'UPI', 'credit_card' => 'Credit card', 'debit_card' => 'Debit card', 'net_banking' => 'Net banking', 'wallet' => 'Wallet'][$group] ?? ucfirst(str_replace('_', ' ', $group));
    $note = implode(', ', array_filter([$how, $bank !== '' ? "ref $bank" : '', $p['cf_order']]));
    $took = transact(function () use ($p, $m, $group, $bank, $note) {
        if (in_array(qv('SELECT status FROM payments WHERE id = ?', [$p['id']]), ['PAID', 'EXTRA'], true)) return null;   // the webhook and the customer's page got here together
        $took = [];
        foreach (json_decode($p['orders'], true) as $id) {
            $o = q1('SELECT * FROM orders WHERE id = ?', [$id]);
            if (!$o || $o['paid_on'] !== '' || !in_array($o['payment'], ['online', 'cod'], true) || ($o['payment'] === 'cod' && delivered_at($id))) continue;
            q("UPDATE orders SET payment = 'online', paid_on = ?, paid_note = ?, eta = ? WHERE id = ?", [date('Y-m-d'), $note, $o['status'] === 'new' ? eta_now() : $o['eta'], $id]);
            q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'paid', ?, 'Cashfree')", [$id, $o['status'], $note]);
            $took[] = $o;
        }
        q("UPDATE payments SET status = ?, cf_payment = ?, method = ?, bank_ref = ?, paid_at = datetime('now') WHERE id = ?", [$took ? 'PAID' : 'EXTRA', clip((string) ($m['cf_payment_id'] ?? ''), 40), $group, $bank, $p['id']]);
        return $took;
    });
    if ($took === null) return;
    if (count($took) < count(json_decode($p['orders'], true))) send_mail(setting('notify_email'), "Check a payment: {$p['cf_order']}", 'Cashfree took ' . rs((int) $p['amount']) . ", but it covers something that was already paid or deleted. Look up {$p['cf_order']} in the Cashfree dashboard and refund what is too much.\n");
    if ($new = array_filter($took, fn($o) => $o['status'] === 'new')) announce(array_column($new, 'id'));
    foreach ($took as $o) if ($o['status'] === 'cancelled') {
        send_mail(setting('notify_email'), "Refund needed: {$o['ref']} was paid after it was cancelled", "{$o['name']} paid " . rs((int) $o['total']) . ", but the order was already cancelled. Refund it here:\n\nhttps://pagalhaikya.com/admin/order.php?ref={$o['ref']}\n");
        send_mail($o['email'], "{$o['ref']}: paise wapas aayenge", "{$o['name']}, tere paise aaye, par tab tak order cancel ho chuka tha. " . max(1, (int) setting('refund_days')) . " working days mein wapas bhej denge.\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
    }
}
// "I'll pay cash instead." Returns an error for the customer, or null.
function pay_cash(array $o): ?string
{
    if ($o['gift']) return 'Gift ke paise pehle hi dene padenge.';
    if (!pay_orders($o)) return 'Yeh order ab badal nahi sakta.';
    if (!pay_close($o)) return pay_orders($o) ? 'Pichla payment abhi band ho raha hai. Ek minute baad try kar.' : null;
    $ids = transact(function () use ($o) {
        $ids = array_column(pay_orders($o), 'id');
        foreach ($ids as $id) { q("UPDATE orders SET payment = 'cod', eta = ? WHERE id = ?", [eta_now(), $id]); q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, 'new', 'note', 'Changed from online payment to cash on delivery', 'Customer')", [$id]); }
        return $ids;
    });
    if ($ids) announce($ids);
    return null;
}

/* ---------------------------------------------------------------- refunds */
// The online payment behind an order, also when it was split off for a return or sent as an exchange.
function pay_of(array $o): ?array
{
    for ($i = 0; $o && $i < 8; $i++) {
        foreach (pay_rows($o, 'PAID') as $p) if (in_array((int) $o['id'], json_decode($p['orders'], true), true)) return $p;
        $up = $o['split_from'] ?: $o['exchange_of']; $o = $up !== '' ? q1('SELECT * FROM orders WHERE ref = ?', [$up]) : null;
    }
    return null;
}
function refund_row(int $id): ?array { return q1('SELECT * FROM refunds WHERE order_id = ? AND status NOT IN ' . NO_REFUND, [$id]); }
/* Sends money back to wherever it came from. Returns what went wrong, or null. The refund is written down before Cashfree is asked,
   so pressing twice, or a lost answer, can never send it twice. */
function pay_refund(array $o, int $amt, string $by): ?string
{
    $p = pay_of($o); $k = cf_keys();
    if (!$p || !$k) return 'This order was not paid through Cashfree.';
    if ((int) $p['live'] !== (int) $k['live']) return 'This was paid with the other Cashfree keys (test or live). Refund it in the Cashfree dashboard.';
    $id = transact(function () use ($o, $p, $amt, $by) {
        $o = q1('SELECT * FROM orders WHERE id = ?', [$o['id']]);
        if (refund_row((int) $o['id']) || $o['refund']) return ['This order is already refunded.'];
        if (!can_refund($o)) return ['There is nothing to refund on this order now.'];
        $left = (int) $p['amount'] - (int) qv('SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE payment_id = ? AND status NOT IN ' . NO_REFUND, [$p['id']]);
        if ($amt < 1 || $amt > min($left, (int) $o['total'])) return ['The refund must be between ₹1 and ' . rs(min($left, (int) $o['total'])) . '.'];
        $rid = strtolower(str_replace('-', '', $o['ref'])) . 'r' . (1 + (int) qv('SELECT COUNT(*) FROM refunds WHERE order_id = ?', [$o['id']]));
        q('INSERT INTO refunds (id, order_id, payment_id, amount) VALUES (?, ?, ?, ?)', [$rid, $o['id'], $p['id'], $amt]);
        q("UPDATE orders SET refund = ?, refund_note = 'Jahan se diye the, wahin', refunded_on = ?, want = '', want_ckey = '', want_size = '' WHERE id = ?", [$amt, date('Y-m-d'), $o['id']]);
        q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', ?, ?)", [$o['id'], $o['status'], 'Refund of ' . rs($amt) . " sent through Cashfree ($rid)", $by]);
        return $rid;
    });
    if (is_array($id)) return $id[0];
    [$code, $r] = cf('POST', '/orders/' . rawurlencode($p['cf_order']) . '/refunds', ['refund_amount' => $amt, 'refund_id' => $id, 'refund_note' => 'Order ' . $o['ref'], 'refund_speed' => 'STANDARD']);
    $row = q1('SELECT * FROM refunds WHERE id = ?', [$id]);
    if ($code === 200) refund_is($row, $r);
    elseif ($code >= 400 && $code < 500 && !in_array($code, [408, 409, 429], true)) { refund_is($row, ['refund_status' => 'FAILED', 'status_description' => $r['message'] ?? "error $code"], false); return 'Cashfree said no: ' . clip((string) ($r['message'] ?? "error $code"), 200) . ' Nothing was refunded.'; }
    if (qv('SELECT status FROM refunds WHERE id = ?', [$id]) !== 'FAILED') send_mail($o['email'], "Refund for {$o['ref']}", "{$o['name']}, " . rs($amt) . " refund bhej diya. Jahan se diye the, wahin 5 se 7 working days mein dikhega.\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
    return null;
}
// Writes down what Cashfree says about a refund. If it did not go through, the order is waiting for its refund again.
function refund_is(array $f, array $r, bool $tell = true): void
{
    $s = (string) ($r['refund_status'] ?? ''); if (!in_array($s, ['SUCCESS', 'PENDING', 'PENDING_APPROVAL', 'ONHOLD', 'FAILED', 'CANCELLED', 'REJECTED'], true)) return;
    $arn = clip((string) ($r['refund_arn'] ?? ''), 60); $said = clip((string) ($r['status_description'] ?? ''), 200);
    $lost = in_array($s, ['FAILED', 'CANCELLED', 'REJECTED'], true); $o = q1('SELECT * FROM orders WHERE id = ?', [$f['order_id']]);
    $changed = transact(function () use ($f, $s, $arn, $said, $lost, $o) {
        if (!q("UPDATE refunds SET status = ?, arn = ?, said = ?, checked_at = datetime('now') WHERE id = ? AND status NOT IN ('SUCCESS', 'FAILED', 'CANCELLED', 'REJECTED')", [$s, $arn, $said, $f['id']])->rowCount()) return false;
        if ($lost) {
            q("UPDATE orders SET refund = 0, refund_note = '', refunded_on = '' WHERE id = ?", [$o['id']]);
            q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', ?, 'Cashfree')", [$o['id'], $o['status'], 'The refund did not go through' . ($said !== '' ? ": $said" : '')]);
        } elseif ($s === 'SUCCESS' && $arn !== '') q('UPDATE orders SET refund_note = ? WHERE id = ?', ["Jahan se diye the, wahin. Ref $arn", $o['id']]);
        return true;
    });
    if ($changed && $lost && $tell) send_mail(setting('notify_email'), "The refund for {$o['ref']} did not go through", 'Cashfree could not send ' . rs((int) $f['amount']) . ' back' . ($said !== '' ? ": $said" : '.') . "\n\nTry again, or send it another way:\nhttps://pagalhaikya.com/admin/order.php?ref={$o['ref']}\n");
}
// False when Cashfree gave no answer.
function refund_check(array $f): bool
{
    $p = q1('SELECT * FROM payments WHERE id = ?', [$f['payment_id']]); $k = cf_keys();
    if (!$k || (int) $p['live'] !== (int) $k['live']) return false;
    [$code, $r] = cf('GET', '/orders/' . rawurlencode($p['cf_order']) . '/refunds/' . rawurlencode($f['id']));
    if ($code === 200) refund_is($f, $r);
    elseif ($code === 404 && $f['status'] === 'SENDING' && strtotime($f['at'] . ' UTC') < time() - 600) refund_is($f, ['refund_status' => 'FAILED', 'status_description' => 'it never reached Cashfree']);
    q("UPDATE refunds SET checked_at = datetime('now') WHERE id = ?", [$f['id']]);
    return in_array($code, [200, 404], true);
}

/* ------------------------------------------------------------ tidying up */
// Cancels orders nobody paid for, and asks how refunds are going. Runs at most once a minute, started by visits to the shop and the admin.
function pay_sweep(): void
{
    $f = data_dir() . '/pay.sweep'; if (is_file($f) && filemtime($f) > time() - 60) return;
    if (!qv("SELECT 1 FROM orders WHERE payment = 'online' AND paid_on = '' AND status = 'new' UNION SELECT 1 FROM refunds WHERE status IN ('SENDING', 'PENDING', 'PENDING_APPROVAL', 'ONHOLD') LIMIT 1")) return;
    touch($f);
    $old = q("SELECT * FROM orders WHERE payment = 'online' AND paid_on = '' AND status = 'new' AND created_at < datetime('now', '-" . HOLD_MINUTES . " minutes') ORDER BY id LIMIT 8")->fetchAll();
    foreach ($old as $o) {
        if (pay_until($o) > time()) continue;
        $day = strtotime($o['created_at'] . ' UTC') < time() - 86400; $sure = true;
        foreach (q("SELECT * FROM payments WHERE basket = ? AND status <> 'EXTRA' ORDER BY id DESC", [$o['basket']])->fetchAll() as $p) {
            $s = pay_check($p);
            if ($s === 'ACTIVE' && pay_stop($p)) $s = 'TERMINATED';
            // a UPI payment the bank is still thinking about gets a day
            if (!$day && in_array($s, ['EXPIRED', 'TERMINATED'], true)) { [$c, $l] = cf('GET', '/orders/' . rawurlencode($p['cf_order']) . '/payments'); foreach ($c === 200 ? $l : [] as $x) if (is_array($x) && ($x['payment_status'] ?? '') === 'PENDING') $s = ''; }
            if (!$day && in_array($s, ['', 'ACTIVE'], true)) $sure = false;
        }
        if (!$sure || !unpaid((array) q1('SELECT * FROM orders WHERE id = ?', [$o['id']]))) continue;
        if (move_order((int) $o['id'], 'cancelled', TIME_OVER, 'Paise time pe nahi aaye.') === null)
            send_mail($o['email'], "{$o['ref']} cancel ho gaya", "{$o['name']}, paise nahi aaye toh order cancel ho gaya. Abhi bhi chahiye toh dukaan khuli hai.\n\nPaise kat gaye? Tension mat le, wapas aa jayenge. Nahi aaye toh humein bata.\n\nhttps://pagalhaikya.com\n\nPagal Hai Kya?\n");
    }
    foreach (q("SELECT * FROM refunds WHERE status IN ('SENDING', 'PENDING', 'PENDING_APPROVAL', 'ONHOLD') AND checked_at < datetime('now', '-60 minutes') ORDER BY checked_at LIMIT 5")->fetchAll() as $r) refund_check($r);
}
function pay_sweep_later(): void { register_shutdown_function(function () { try { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); pay_sweep(); } catch (Throwable $e) { error_log('phk pay: ' . $e->getMessage()); } }); }

/* ------------------------------------------------------- "you have an order" */
// The first emails about an order: to the shop, the seller and the customer. An order paid online gets them when the money is in.
function announce(array $ids): void
{
    $all = array_map(function ($id) { $o = q1('SELECT * FROM orders WHERE id = ?', [$id]); return $o + ['rows' => q('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetchAll()]; }, array_values($ids));
    $a = $all[0]; $gift = (bool) $a['gift']; $paid = $a['payment'] === 'online'; $site = 'https://pagalhaikya.com'; $tag = $a['test'] ? '[Test] ' : '';
    $list = fn(array $o) => implode("\n", array_map(fn($i) => "- {$i['name']}, {$i['colour']}" . ($i['size'] !== '' ? ", size {$i['size']}" : '') . " x {$i['qty']}: " . rs($i['unit_price'] * $i['qty']), $o['rows']))
        . ($o['discount'] ? "\nCoupon: -" . rs((int) $o['discount']) : '') . ($o['delivery'] ? "\nDelivery: " . rs((int) $o['delivery']) : '') . ($o['gift_fee'] ? "\nGift packing: " . rs((int) $o['gift_fee']) : '') . "\nTotal: " . rs((int) $o['total']) . ($paid ? ' (paid online)' : ($gift ? ' (gift, paid by UPI before it ships)' : ' (cash on delivery)'));
    $to = ($gift ? "GIFT for {$a['gift_name']}, {$a['gift_phone']}" : "{$a['name']}, {$a['phone']}") . "\n{$a['line']}" . ($a['landmark'] !== '' ? ", near {$a['landmark']}" : '') . "\n{$a['city']}, {$a['state']} {$a['pincode']}" . ($a['gift_note'] !== '' ? "\n\nThe card says: {$a['gift_note']}" : '');
    $from = $gift ? "\n\nBought by {$a['name']}, {$a['phone']}. It is a surprise, so talk to the buyer, never to {$a['gift_name']}." . ($paid ? '' : ' Wait for the payment before you pack it.') : '';
    foreach ($all as $o) {
        $seller = $o['seller_id'] ? q1('SELECT name, email FROM sellers WHERE id = ?', [$o['seller_id']]) : null;
        send_mail(setting('notify_email'), $tag . "New order {$o['ref']}, " . rs((int) $o['total']) . ($seller ? " ({$seller['name']})" : ''), $list($o) . "\n\n$to$from\n\n$site/admin/order.php?ref={$o['ref']}\n");
        if ($seller) send_mail($seller['email'], $tag . "New order {$o['ref']} on Pagal Hai Kya", ($gift ? "You have a new gift order. It is a surprise, so don't contact the person it goes to. " . ($paid ? "It is paid for, so collect nothing.\n\n" : "Pack it once the shop has the payment.\n\n") : "You have a new order to pack and ship.\n\n") . $list($o) . "\n\n$to\n\n$site/admin/order.php?ref={$o['ref']}\n");
    }
    send_mail($a['email'], "Order {$a['ref']} mil gaya", "{$a['name']}, tera order mil gaya." . ($paid ? ' Paise bhi mil gaye.' : '') . (count($all) > 1 ? ' Yeh ' . count($all) . ' parcel mein aayega.' : '')
        . ($gift ? "\n\n{$a['gift_name']} ko surprise milega. Hum unhe kuch nahi batayenge." . ($paid ? '' : "\n\nPaise pehle bhej de, unse cash nahi maangenge.\n" . how_to_pay($a)) : '') . "\n\n"
        . implode("\n\n", array_map(fn($o) => (count($all) > 1 ? "Parcel {$o['ref']}\n" : '') . $list($o) . ($o['eta'] !== '' ? "\n" . date('j M', strtotime($o['eta'])) . ' tak pahunch jana chahiye.' : '') . "\nDekh: $site/order.html?t={$o['token']}", $all)) . "\n\nPagal Hai Kya?\n");
}
