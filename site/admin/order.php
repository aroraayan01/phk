<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('orders'); $sid = seller_of($u);
$o = q1('SELECT * FROM orders WHERE ref = ?', [get('ref')]);
if (!$o || ($sid && (int) $o['seller_id'] !== $sid)) { flash('That order was not found.', 'bad'); redirect('/admin/orders.php'); }
$id = (int) $o['id']; $here = '/admin/order.php?ref=' . $o['ref'];

if (is_post()) {
    if (post('do') === 'note') { q('UPDATE orders SET note = ? WHERE id = ?', [mb_substr(post('note'), 0, 2000), $id]); flash('Note saved.'); }
    elseif (post('do') === 'delete' && $o['test'] && !$sid) {
        transact(function () use ($id, $o, $u) {   // whatever stage it reached, its pieces go back, unless they already did
            if (!in_array($o['status'], ['cancelled', 'returned'], true)) foreach (q('SELECT product_id, ckey, size, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$id])->fetchAll() as $i) stock_move((int) $i['product_id'], $i['ckey'], $i['size'], (int) $i['qty'], 'Test order deleted', $o['ref'], $u['name']);
        });
        q('DELETE FROM orders WHERE id = ?', [$id]); log_act($u, "Deleted test order {$o['ref']}"); flash('Test order deleted.'); redirect('/admin/orders.php');
    } elseif (post('do') === 'paid' && !$sid && gift_unpaid($o) && in_array($o['status'], ['new', 'cancelled'], true)) {
        $how = clip(post('how'), 120); $on = is_day(post('on')) && post('on') <= date('Y-m-d') ? post('on') : date('Y-m-d'); $all = [];
        transact(function () use ($o, $how, $on, $u, &$all) {   // one payment covers every parcel of that checkout
            $all = $o['status'] === 'new' ? q("SELECT id, status, ref FROM orders WHERE payment = 'upi' AND paid_on = '' AND status = 'new' AND (id = ? OR (basket = ? AND basket <> ''))", [$o['id'], $o['basket']])->fetchAll() : [$o];
            foreach ($all as $x) {
                q('UPDATE orders SET paid_on = ?, paid_note = ?, eta = ? WHERE id = ?', [$on, $how, $x['status'] === 'new' ? eta_now() : '', $x['id']]);
                q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'paid', ?, ?)", [$x['id'], $x['status'], $how, $u['name']]);
            }
        });
        log_act($u, "Recorded the payment for gift {$o['ref']}", $here);
        if ($o['status'] === 'new') {
            send_mail($o['email'], "Paise mil gaye, {$o['ref']}", "{$o['name']}, paise mil gaye. {$o['gift_name']} ka gift ab pack hoga. Unhe hum kuch nahi batayenge.\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
            foreach ($all as $x) if ($e = qv('SELECT s.email FROM orders o JOIN sellers s ON s.id = o.seller_id WHERE o.id = ?', [$x['id']])) send_mail((string) $e, "Gift {$x['ref']} is paid", "You can pack and ship it now.\n\nhttps://pagalhaikya.com/admin/order.php?ref={$x['ref']}\n");
        }
        flash($o['status'] === 'new' ? 'Payment recorded. You can confirm and pack it now.' : 'Payment recorded. This order was cancelled, so it has to be refunded.');
    } elseif (post('do') === 'check' && !$sid && $o['payment'] === 'online' && $o['paid_on'] === '') {
        $s = ''; foreach (q("SELECT * FROM payments WHERE basket = ? AND status <> 'EXTRA' ORDER BY id DESC", [$o['basket']])->fetchAll() as $p) $s = pay_check($p) ?: 'none';
        $now = q1('SELECT * FROM orders WHERE id = ?', [$id]); flash(was_paid($now) ? 'The money is in.' : ($s === 'none' ? 'Cashfree did not answer. Try again in a minute.' : 'Not paid yet.'), was_paid($now) ? 'ok' : 'warn');
    } elseif (post('do') === 'cashfree' && can('money', $u) && !$sid) {
        $amt = (int) preg_replace('/\D/', '', post('amount')); $err = pay_refund($o, $amt, $u['name']);
        flash($err ?? rs($amt) . ' is on its way back to the customer. It takes the bank 5 to 7 working days.', $err ? 'bad' : 'ok'); if (!$err) log_act($u, 'Refunded ' . rs($amt) . " on {$o['ref']} through Cashfree", $here);
    } elseif (post('do') === 'refund' && can('money', $u) && !$sid) {
        if (refund_row($id)) { flash('This was already refunded through Cashfree.', 'bad'); redirect($here); }
        if (!can_refund($o)) { flash('There is nothing to refund. The customer never paid for this one.', 'bad'); redirect($here); }
        $amt = (int) preg_replace('/\D/', '', post('amount')); $on = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('on')) ? post('on') : date('Y-m-d');
        if ($amt < 1 || $amt > (int) $o['total']) flash('The refund must be between ₹1 and the order total, ' . rs((int) $o['total']) . '.', 'bad');
        else {
            $note = clip(post('how'), 120);
            transact(function () use ($id, $amt, $note, $on, $o, $u) {
                q('UPDATE orders SET refund = ?, refund_note = ?, refunded_on = ? WHERE id = ?', [$amt, $note, $on, $id]);
                if ($o['want'] === 'exchange') q("UPDATE orders SET want = '', want_ckey = '', want_size = '' WHERE id = ?", [$id]);   // the money went back instead
                q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', ?, ?)", [$id, $o['status'], 'Refunded ' . rs($amt) . ($note !== '' ? ", $note" : ''), $u['name']]);
            });
            log_act($u, "Recorded a refund of " . rs($amt) . " on {$o['ref']}", $here); flash('Refund recorded. The customer sees it on their order page.');
            send_mail($o['email'], "Refund for {$o['ref']}", "{$o['name']}, " . rs($amt) . " refund bhej diya" . ($note !== '' ? " ($note)" : '') . ".\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
        }
    } elseif (post('do') === 'address' && !$sid && in_array($o['status'], ['new', 'confirmed'], true)) {
        $a = ['name' => clip(post('name'), 80), 'phone' => mobile(post('phone')), 'line' => clip(post('line'), 200), 'landmark' => clip(post('landmark'), 100), 'city' => clip(post('city'), 60), 'state' => post('state'), 'pincode' => clip(post('pincode'), 6)];
        $bad = match (true) { mb_strlen($a['name']) < 2 => 'Enter a name.', $a['phone'] === '' => 'Enter a 10 digit mobile number.', mb_strlen($a['line']) < 6 => 'Enter the full address.', mb_strlen($a['city']) < 2 => 'Enter the city.',
            !in_array($a['state'], STATES, true) => 'Choose the state.', !preg_match('/^[1-9]\d{5}$/', $a['pincode']) => 'Enter a 6 digit pincode.', pin_blocked($a['pincode']) => 'The shop does not deliver to that pincode.', default => '' };
        if ($bad !== '') { flash($bad, 'bad'); redirect($here); }
        if ($o['gift']) { $a = ['gift_name' => $a['name'], 'gift_phone' => $a['phone']] + array_slice($a, 2); }   // the buyer's own name and number stay
        $was = array_diff_assoc(array_intersect_key($o, $a), $a);
        if ($was) transact(function () use ($id, $a, $o, $was, $u) {
            q('UPDATE orders SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($a))) . ' WHERE id = ?', [...array_values($a), $id]);
            q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', ?, ?)", [$id, $o['status'], 'Address corrected. Before: ' . implode(', ', array_filter($was)), $u['name']]);
        });
        if ($was) log_act($u, "Corrected the address on {$o['ref']}", $here); flash($was ? 'Address saved.' : 'Nothing changed.');
    } elseif (post('do') === 'step') {
        $err = add_step($o, post('kind'), clip(post('note'), 160), $u['name']);
        flash($err ?? 'Added. The customer sees it on their order page.', $err ? 'bad' : 'ok'); if (!$err) log_act($u, STEPS[$o['status']][post('kind')][0] . ": {$o['ref']}", $here);
    } elseif (post('do') === 'eta' && in_array($o['status'], ['new', 'confirmed', 'shipped'], true)) {
        $on = post('eta'); if ($on !== '' && (!is_day($on) || $on < date('Y-m-d'))) { flash('Choose today or a later day.', 'bad'); redirect($here); }
        q('UPDATE orders SET eta = ? WHERE id = ?', [$on, $id]);
        if ($on !== $o['eta']) q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', ?, ?)", [$id, $o['status'], $on === '' ? 'Took the delivery date off' : 'Should arrive by ' . date('j M', strtotime($on)), $u['name']]);
        if ($on > $o['eta'] && $o['eta'] !== '') send_mail($o['email'], "{$o['ref']} thoda late hai", "{$o['name']}, sorry yaar. Tera order ab " . date('j M', strtotime($on)) . " tak pahunchega.\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
        flash('Delivery date saved. The customer sees it.');
    } elseif (post('do') === 'exchange') {
        $new = send_exchange($id, $u['name']); if (is_array($new)) { flash($new[0], 'bad'); redirect($here); }
        send_mail($o['email'], "Naya wala ban gaya, $new", "{$o['name']}, {$o['ref']} ke badle naya order $new pack ho raha hai. Kuch dena nahi hai.\n\nhttps://pagalhaikya.com/order.html?t=" . qv('SELECT token FROM orders WHERE ref = ?', [$new]) . "\n\nPagal Hai Kya?\n");
        log_act($u, "Sent $new in exchange for {$o['ref']}", "/admin/order.php?ref=$new"); flash("The replacement is order $new. Pack and ship it like any other. Nothing to collect."); redirect("/admin/order.php?ref=$new");
    } elseif (post('do') === 'money' && !$sid && $o['want'] === 'exchange' && $o['exchange_ref'] === '') {
        q("UPDATE orders SET want = '', want_ckey = '', want_size = '' WHERE id = ?", [$id]); q("INSERT INTO order_events (order_id, status, kind, note, by_who) VALUES (?, ?, 'note', 'Changed from an exchange to a refund', ?)", [$id, $o['status'], $u['name']]);
        send_mail($o['email'], "{$o['ref']}: ab refund milega", "{$o['name']}, jo tune badle mein maanga tha woh nahi ho payega, toh paise wapas aayenge. Order page pe UPI ID daal de.\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
        flash('Changed to a refund.');
    } elseif (post('do') === 'part' && in_array($o['status'], ['delivered', 'return_asked'], true)) {
        $why = isset(RETURN_WHY[post('reason')]) ? post('reason') : ($o['return_reason'] ?: 'mind');
        $part = split_order($id, array_map('intval', is_array($_POST['take'] ?? null) ? $_POST['take'] : []), $u['name']);
        if (!$part) { flash('Choose at least one piece.', 'bad'); redirect($here); }
        if ($o['status'] === 'return_asked') {
            if ($part === $id) { flash('That is the whole order. Use "Mark as returned" instead.', 'bad'); redirect($here); }
        } elseif ($err = move_order($part, 'return_asked', $u['name'], RETURN_WHY[$why])) { flash($err, 'bad'); redirect($here); }
        else q('UPDATE orders SET return_reason = ? WHERE id = ?', [$why, $part]);
        $ref = (string) qv('SELECT ref FROM orders WHERE id = ?', [$part]); log_act($u, "Started a return on $ref" . ($part === $id ? '' : ", part of {$o['ref']}"), "/admin/order.php?ref=$ref");
        flash($part === $id ? 'Return started.' : "The pieces coming back are now order $ref. The rest stays on {$o['ref']}."); redirect("/admin/order.php?ref=$ref");
    } else {
        $to = post('to');
        if (!isset(STATUSES[$to])) redirect($here);
        $err = order_move($o, $to, $u, $_POST);
        flash($err ?? 'Order marked ' . strtolower(STATUSES[$to]) . '.', $err ? 'bad' : 'ok');
    }
    redirect($here);
}
$items = q('SELECT * FROM order_items WHERE order_id = ?', [$id])->fetchAll(); $events = q('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC', [$id])->fetchAll();
$seller = $o['seller_id'] ? q1('SELECT * FROM sellers WHERE id = ?', [$o['seller_id']]) : null;
$others = $o['basket'] !== '' ? q("SELECT ref, seller_id, split_from FROM orders WHERE basket = ? AND id <> ? AND ref <> ? AND (split_from = '' OR split_from = ?)" . ($sid ? ' AND seller_id = ?' : ''), [$o['basket'], $id, $o['split_from'], $o['ref'], ...($sid ? [$sid] : [])])->fetchAll() : [];
$parts = array_filter($others, fn($x) => $x['split_from'] !== ''); $others = array_filter($others, fn($x) => $x['split_from'] === '');
$moves = MOVES[$o['status']]; $order = array_keys(STATUSES); $back = fn($to) => !in_array($to, ['cancelled', 'returned'], true) && array_search($to, $order) < array_search($o['status'], $order);
$gift = (bool) $o['gift']; $wait = unpaid($o); $online = $o['payment'] === 'online'; $for = $gift ? ['name' => $o['gift_name'], 'phone' => $o['gift_phone']] : ['name' => $o['name'], 'phone' => $o['phone']];
if ($wait) $moves = array_diff($moves, ['confirmed', 'shipped']);
$mark = MARK;
$fees = array_sum(array_column($items, 'fee'));
head($o['ref'], 'orders', $u); ?>
<div class="top noprint"><h1><?= h($o['ref']) ?> <?= pill($o['status']) ?><?= $o['test'] ? ' <span class="pill test">Test</span>' : '' ?><?= $gift ? ' <span class="pill gift">Gift</span>' : '' ?></h1>
  <div class="row"><?php if (in_array($o['status'], ['confirmed', 'shipped', 'delivered', 'return_asked', 'returned'], true) || $o['test']): ?><a class="btn" href="/admin/invoice.php?ref=<?= h($o['ref']) ?>" target="_blank" rel="noopener">Invoice</a><?php endif ?><button class="btn" onclick="print()">Print packing slip</button></div></div>
<p class="noprint"><?= when($o['created_at']) ?><?= $seller ? ' · Ships from <b>' . h($seller['name']) . '</b>' . (!$sid && can('sellers', $u) ? ' (<a href="/admin/seller.php?id=' . $seller['id'] . '">seller</a>)' : '') : '' ?></p>
<?php if (!$sid && $o['ip'] !== ''): ?><p class="noprint"><small>Ordered from IP address <span class="ip"><?= h($o['ip']) ?></span></small></p><?php endif ?>
<?php if ($gift): ?><p class="flash <?= $wait ? 'warn' : '' ?> noprint">A surprise for <b><?= h($o['gift_name']) ?></b>. <?= $wait ? ($o['status'] === 'cancelled' ? 'It was never paid for. ' : 'Not paid for yet, so don\'t pack it. ') : 'Gift pack it and leave the invoice and price tags out. ' ?><?= $sid ? 'Don\'t call them. For questions, write to the shop.' : 'Don\'t call or message them. Talk to ' . h($o['name']) . ', who bought it.' ?></p><?php endif ?>
<?php if ($others): ?><p class="flash noprint">Placed together with <?= implode(', ', array_map(fn($x) => '<a href="/admin/order.php?ref=' . h($x['ref']) . '">' . h($x['ref']) . '</a>', $others)) ?>. Each parcel is its own order.</p><?php endif ?>
<?php if ($o['status'] === 'return_asked' || $o['return_reason'] !== ''): ?><div class="flash warn noprint">Return reason: <b><?= h(RETURN_WHY[$o['return_reason']] ?? $o['return_reason']) ?></b><?= $o['refund_to'] !== '' && !$sid ? '<br>Refund to UPI: <b>' . h($o['refund_to']) . '</b>' : '' ?></div><?php endif ?>
<?php if ($o['want'] === 'exchange'): $wants = qv('SELECT c.name FROM order_items i JOIN colours c ON c.product_id = i.product_id AND c.ckey = ? WHERE i.order_id = ?', [$o['want_ckey'], $id]) ?: $o['want_ckey']; ?><p class="flash warn noprint">They want an exchange: <b><?= h($wants . ($o['want_size'] !== '' ? ', size ' . $o['want_size'] : '')) ?></b>.<?= $o['exchange_ref'] !== '' ? ' Sent as <a href="/admin/order.php?ref=' . h($o['exchange_ref']) . '">' . h($o['exchange_ref']) . '</a>.' : '' ?></p><?php endif ?>
<?php if ($o['exchange_of'] !== ''): ?><p class="flash noprint">Sent in exchange for <a href="/admin/order.php?ref=<?= h($o['exchange_of']) ?>"><?= h($o['exchange_of']) ?></a>. It is already paid for, so collect nothing. The first bill covers it.</p><?php endif ?>
<?php if ($parts): ?><p class="flash noprint">Taken out of this order for a return: <?= implode(', ', array_map(fn($x) => '<a href="/admin/order.php?ref=' . h($x['ref']) . '">' . h($x['ref']) . '</a>', $parts)) ?>.</p><?php endif ?>
<?php if ($o['split_from'] !== ''): ?><p class="flash noprint">These pieces were taken out of <a href="/admin/order.php?ref=<?= h($o['split_from']) ?>"><?= h($o['split_from']) ?></a> for a return. The invoice covers both.</p><?php endif ?>
<div class="cols">
  <section>
    <div class="card slip<?= $gift ? ' gift' : '' ?>">
      <div class="printonly"><h1><?= h($seller['name'] ?? (setting('business_name') ?: 'Pagal Hai Kya')) ?></h1><p><?= nl2br(h($seller ? $seller['address'] : setting('business_address'))) ?><?= ($g = $seller ? $seller['gstin'] : setting('gstin')) !== '' ? '<br>GSTIN ' . h($g) : '' ?></p><p>Order <b><?= h($o['ref']) ?></b>, <?= when($o['created_at'], 'j M Y') ?></p></div>
      <table><tbody><?php foreach ($items as $i): ?>
        <tr><td class="pic"><img src="/<?= h($i['img']) ?>" alt=""></td><td><b><?= h($i['name']) ?></b> <?= h($i['what']) ?><br><small><?= h($i['colour'] . ($i['size'] !== '' ? ', size ' . $i['size'] : '')) ?><?= $i['sku'] !== '' ? ' · SKU ' . h($i['sku']) : '' ?></small><?= $gift ? '<b class="printonly">Pieces: ' . $i['qty'] . '</b>' : '' ?></td>
          <td class="n"><?= $i['qty'] ?> x <?= rs((int) $i['unit_price']) ?><?php if ($i['unit_price'] < $i['list_price']): ?><br><small>Bargained from <?= rs((int) $i['list_price']) ?></small><?php endif ?></td><td class="n"><b><?= rs($i['qty'] * $i['unit_price']) ?></b></td></tr><?php endforeach ?>
        <?php if ($o['discount']): ?><tr class="cost"><td></td><td>Coupon <?= h($o['coupon']) ?></td><td></td><td class="n">-<?= rs((int) $o['discount']) ?></td></tr><?php endif ?>
        <?php if ($o['gift_fee']): ?><tr class="cost"><td></td><td>Gift packing</td><td></td><td class="n"><?= rs((int) $o['gift_fee']) ?></td></tr><?php endif ?>
        <tr class="cost"><td></td><td>Delivery</td><td></td><td class="n"><?= $o['delivery'] ? rs((int) $o['delivery']) : 'Free' ?></td></tr>
        <tr class="sum cost"><td></td><td><?= $online || $o['payment'] === 'upi' ? ($wait ? 'Not paid yet' : 'Paid ' . ($online ? 'online' : 'by UPI') . ' on ' . date('j M', strtotime($o['paid_on'])) . ', collect nothing') : '' ?><?= $online || $o['payment'] === 'upi' ? '' : ($o['payment'] !== 'cod' ? 'Already paid, collect nothing' : (in_array($o['status'], ['cancelled', 'returned'], true) ? 'Total' : (was_paid($o) ? 'Paid in cash' : 'Collect in cash'))) ?></td><td></td><td class="n"><?= rs((int) $o['total']) ?></td></tr></tbody></table>
      <div class="printonly"><p>Deliver to</p></div>
      <p class="addr"><b><?= h($for['name']) ?></b><br><?= h($o['line']) ?><?= $o['landmark'] !== '' ? '<br>Near ' . h($o['landmark']) : '' ?><br><?= h($o['city']) ?>, <?= h($o['state']) ?> <?= h($o['pincode']) ?><br><?= h($for['phone']) ?><?= $o['email'] !== '' && !$sid && !$gift ? '<span class="noprint"><br>' . h($o['email']) . '</span>' : '' ?></p>
      <?php if ($gift && $o['gift_note'] !== ''): ?><p class="says"><small>Write this on the card</small><br><b><?= h($o['gift_note']) ?></b></p><?php endif ?>
      <?php if ($gift && !$sid): ?><p class="noprint"><small>Bought by</small><br><b><?= h($o['name']) ?></b><br><?= h($o['phone']) ?><?= $o['email'] !== '' ? '<br>' . h($o['email']) : '' ?></p><?php endif ?>
      <?php if (!$gift || !$sid): ?><p class="noprint row"><a class="btn" href="tel:+91<?= h($o['phone']) ?>">Call</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/91<?= h($o['phone']) ?>?text=<?= rawurlencode(wa_text($o)) ?>">WhatsApp</a><?php if (!$sid && can('customers', $u)): ?><a class="link" href="/admin/customers.php?q=<?= h($o['phone']) ?>">Their other orders</a><?php endif ?></p><?php endif ?>
    </div>
    <?php if ($seller && ($sid || can('money', $u) || can('sellers', $u))): $earn = (int) $o['subtotal'] - $fees + (int) $o['delivery'] + (int) $o['gift_fee']; ?>
    <div class="card noprint"><h2>Seller's share</h2><p>Items <?= rs((int) $o['subtotal']) ?>, commission −<?= rs($fees) ?><?= $o['delivery'] ? ', delivery +' . rs((int) $o['delivery']) : '' ?><?= $o['gift_fee'] ? ', gift packing +' . rs((int) $o['gift_fee']) : '' ?> = <b><?= rs($earn) ?></b>. <?= $o['discount'] ? 'The coupon is paid by the shop. ' : '' ?>It counts once the order is delivered.</p></div>
    <?php endif ?>
  </section>
  <aside class="noprint">
    <?php if ($online && $wait && !$sid && in_array($o['status'], ['new', 'cancelled'], true)): ?>
    <form method="post" class="card"><h2>Payment</h2><?= csrf_field() ?><input type="hidden" name="do" value="check">
      <p><?= $o['status'] === 'new' ? 'Waiting for <b>' . rs(gift_due($o)) . '</b> to be paid online. If it is not paid by ' . date('g:i a', pay_until($o)) . ', the order cancels itself and the pieces go back on sale.' : 'It was never paid.' ?></p><button class="btn">Ask Cashfree again</button></form>
    <?php elseif ($wait && !$sid && in_array($o['status'], ['new', 'cancelled'], true)): $due = $o['status'] === 'new' ? gift_due($o) : (int) $o['total']; ?>
    <form method="post" class="card"><h2>Payment</h2><?= csrf_field() ?><input type="hidden" name="do" value="paid">
      <p><?= $o['status'] === 'new' ? 'Waiting for <b>' . rs($due) . '</b> from ' . h($o['name']) . ($due > (int) $o['total'] ? ', for all the parcels of this checkout' : '') . '. Check your bank or UPI app before you press this.' : 'If ' . h($o['name']) . ' had already sent the ' . rs($due) . ', record it here so it can be refunded.' ?></p>
      <?php if ($o['status'] === 'new' && setting('upi_id') === ''): ?><p><small>There is no UPI ID in Settings, so the buyer is waiting for you to send payment details. The WhatsApp button starts that message.</small></p><?php endif ?>
      <div class="pair"><?= field('Came on', 'on', date('Y-m-d'), 'type="date" max="' . date('Y-m-d') . '" required') ?><?= field('Reference', 'how', '', 'maxlength="120" placeholder="Optional"') ?></div><button class="btn red">Payment received</button></form>
    <?php endif ?>
    <div class="card"><h2>Next step</h2><?= $wait && $o['status'] === 'new' ? '<p>' . ($sid ? 'The shop is waiting for the payment. You can pack it after that.' : ($online ? 'It can be confirmed once the money is in.' : 'It can be confirmed once the payment is recorded.')) . '</p>' : '' ?>
      <?php if ($o['status'] === 'returned' && $o['want'] === 'exchange' && $o['exchange_ref'] === ''): ?>
      <form method="post" class="step"><?= csrf_field() ?><input type="hidden" name="do" value="exchange"><p>The old one is back. Send <b><?= h($wants . ($o['want_size'] !== '' ? ', size ' . $o['want_size'] : '')) ?></b>.</p><button class="btn red">Make the replacement order</button></form>
      <?php elseif (!$moves): ?><p>This order is closed.</p><?php endif;
      if ($o['want'] === 'exchange' && $o['exchange_ref'] === '' && !$sid): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="money"><button class="link">Give the money back instead</button></form><?php endif;
      $pick = function (int $all) use ($items) { foreach ($items as $i) echo '<label class="take"><span>', h($i['name'] . ', ' . $i['colour'] . ($i['size'] !== '' ? ', size ' . $i['size'] : '')), '</span><input type="number" name="take[', $i['id'], ']" min="0" max="', $i['qty'], '" value="', $all ? $i['qty'] : 0, '"></label>'; };
      foreach ($moves as $to): if ($back($to)) continue;
        if ($to === 'return_asked'): ?>
      <details class="step"><summary>Customer wants to return it</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="part"><p><small>How many of each are coming back?</small></p><?php $pick(1) ?>
        <label class="f"><span>Why</span><select name="reason"><?php foreach (RETURN_WHY as $k => $w): ?><option value="<?= $k ?>"><?= h($w) ?></option><?php endforeach ?></select></label><button class="btn">Start the return</button></form></details>
      <?php continue; endif ?>
      <form method="post" class="step" <?= in_array($to, ['cancelled', 'returned'], true) ? 'onsubmit="return confirm(\'' . $mark[$to] . '?\')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>">
        <?php if ($to === 'shipped') echo field('Courier', 'courier', $o['courier'], 'placeholder="Delhivery" list="couriers"'), '<datalist id="couriers">', implode('', array_map(fn($c) => "<option>$c</option>", array_keys(COURIERS))), '</datalist>', field('Tracking number', 'tracking', $o['tracking'], '', 'The customer sees this, with a link to the courier.'),
          field('Should arrive by', 'eta', $o['eta'] >= date('Y-m-d') ? $o['eta'] : '', 'type="date" min="' . date('Y-m-d') . '"'), '<details><summary>Paste a tracking link</summary>', field('Link', 'track_url', $o['track_url'], 'type="url" maxlength="400" placeholder="https://"', 'Only for a courier that is not in the list.'), '</details>';
        if ($to === 'cancelled') echo field('Why (optional)', 'why', '', 'maxlength="200"', 'The customer sees this on their order page.');
        if ($to === 'returned'): ?><label class="check"><input type="checkbox" name="restock" value="1" <?= $o['return_reason'] === 'damaged' ? '' : 'checked' ?>> Put it back in stock</label><?php endif ?>
        <button class="btn <?= in_array($to, ['cancelled', 'returned', 'return_asked'], true) ? '' : 'red' ?>"><?= $mark[$to] ?></button></form><?php endforeach;
      if ($o['status'] === 'return_asked'): ?>
      <form method="post" class="step"><?= csrf_field() ?><input type="hidden" name="to" value="delivered"><?= field('Refuse the return because', 'why', '', 'maxlength="200" required', 'The customer sees this on their order page, and by email if they gave one. They cannot ask again.') ?><button class="btn">Refuse the return</button></form>
      <?php if (array_sum(array_column($items, 'qty')) > 1): ?><details class="step"><summary>Only some of it came back</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="part"><p><small>How many of each came back? They become an order of their own, which you can mark as returned. Then refuse the return on this one.</small></p><?php $pick(0) ?><button class="btn">Take them out</button></form></details><?php endif ?>
      <?php else: foreach ($moves as $to): if (!$back($to)) continue; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>"><button class="link">Made a mistake? Move back to <?= strtolower(STATUSES[$to]) ?></button></form><?php endforeach; endif ?>
    </div>
    <?php if (isset(STEPS[$o['status']])): ?>
    <form method="post" class="card"><h2>Tell the customer</h2><?= csrf_field() ?><input type="hidden" name="do" value="step">
      <label class="f"><span>What happened</span><select name="kind"><?php foreach (STEPS[$o['status']] as $k => [$en]): ?><option value="<?= $k ?>"><?= h($en) ?></option><?php endforeach ?></select></label>
      <?= field('Details (optional)', 'note', '', 'maxlength="160" placeholder="' . ($o['status'] === 'shipped' ? 'Jaipur' : 'Kal 2 baje ke baad') . '"', 'It shows on their order page with the time.') ?><button class="btn">Add</button></form>
    <?php endif ?>
    <?php if (in_array($o['status'], ['new', 'confirmed', 'shipped'], true)): $late = $o['eta'] !== '' && $o['eta'] < date('Y-m-d'); ?>
    <form method="post" class="card"><h2>Delivery date</h2><?= csrf_field() ?><input type="hidden" name="do" value="eta"><?= $late ? '<p class="flash warn">Late. It should have arrived by ' . date('j M', strtotime($o['eta'])) . '.</p>' : '' ?>
      <?= field('Should arrive by', 'eta', $late ? '' : $o['eta'], 'type="date" min="' . date('Y-m-d') . '"', 'The customer sees it. A later date also emails them.') ?><button class="btn">Save date</button></form>
    <?php endif ?>
    <?php $by = refund_by($o); $sent = refund_row($id); $via = pay_of($o);
    if (can('money', $u) && !$sid && $sent): ?>
    <div class="card"><h2>Refund</h2><p class="flash"><b><?= rs((int) $sent['amount']) ?></b> sent through Cashfree on <?= when($sent['at'], 'j M Y') ?>.</p>
      <p><?= ['SUCCESS' => 'Cashfree says it is done.' . ($sent['arn'] !== '' ? ' Bank reference ' . h($sent['arn']) . '.' : ''), 'SENDING' => 'Cashfree has not answered yet. The shop keeps asking. Don\'t send it another way.', 'ONHOLD' => 'Cashfree is holding it. This usually means your Cashfree balance is too low.', 'PENDING_APPROVAL' => 'Somebody has to approve it in the Cashfree dashboard.'][$sent['status']] ?? 'Cashfree is working on it.' ?></p></div>
    <?php elseif (can('money', $u) && !$sid && can_refund($o) && $via && !$o['refund']): $due = refund_due($o); ?>
    <form method="post" class="card" onsubmit="return confirm('Send this refund now? It cannot be called back.')"><h2>Refund</h2><?= csrf_field() ?><input type="hidden" name="do" value="cashfree">
      <?php if ($by !== ''): ?><p class="flash <?= $by < date('Y-m-d') ? 'bad' : 'warn' ?>">Promised by <b><?= date('j M', strtotime($by)) ?></b><?= $by < date('Y-m-d') ? ', which has passed' : '' ?>.</p><?php endif ?>
      <p><small>Cashfree sends it back to the UPI, card or bank it came from.<?= $due < (int) $o['total'] ? ' The delivery' . ($o['gift_fee'] ? ' and gift packing' : '') . ' charge is left out, as the returns policy says.' : '' ?></small></p>
      <?= field('Amount (₹)', 'amount', $due, 'inputmode="numeric" required') ?><button class="btn red">Send the refund</button></form>
    <details class="card"><summary>Refunded some other way?</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="refund"><p><small>Only if you already sent the money yourself. This just writes it down.</small></p>
      <div class="pair"><?= field('Amount (₹)', 'amount', $due, 'inputmode="numeric" required') ?><?= field('Sent on', 'on', date('Y-m-d'), 'type="date" required') ?></div><?= field('How', 'how', '', 'maxlength="120" placeholder="UPI, reference 4012..."') ?><button class="btn">Save refund</button></form></details>
    <?php elseif (can('money', $u) && !$sid && can_refund($o)): $due = refund_due($o); ?>
    <form method="post" class="card"><h2>Refund</h2><?= csrf_field() ?><input type="hidden" name="do" value="refund">
      <?php if ($by !== ''): ?><p class="flash <?= $by < date('Y-m-d') ? 'bad' : 'warn' ?>">Promised by <b><?= date('j M', strtotime($by)) ?></b><?= $by < date('Y-m-d') ? ', which has passed' : '' ?>. <?= $o['refund_to'] === '' ? 'They have not given a UPI ID yet.' : '' ?></p><?php endif ?>
      <?php if ($o['refund']): ?><p class="flash">Refunded <b><?= rs((int) $o['refund']) ?></b> on <?= h(date('j M Y', strtotime($o['refunded_on']))) ?><?= $o['refund_note'] !== '' ? ', ' . h($o['refund_note']) : '' ?>.</p><p><small>Saving again replaces it.</small></p><?php endif ?>
      <p><small><?= $gift ? 'The money goes back to the buyer' : 'Cash on delivery money comes back' ?> by UPI or bank transfer. Send it first, then write it down here.<?= $due < (int) $o['total'] ? ' The delivery' . ($o['gift_fee'] ? ' and gift packing' : '') . ' charge is left out, as the returns policy says.' : '' ?></small></p>
      <div class="pair"><?= field('Amount (₹)', 'amount', $o['refund'] ?: $due, 'inputmode="numeric" required') ?><?= field('Sent on', 'on', $o['refunded_on'] ?: date('Y-m-d'), 'type="date" required') ?></div>
      <?= field('How', 'how', $o['refund_note'], 'maxlength="120" placeholder="UPI, reference 4012..."') ?><button class="btn">Save refund</button></form>
    <?php endif ?>
    <?php if (!$sid && in_array($o['status'], ['new', 'confirmed'], true)): ?>
    <details class="card"><summary>Correct the address</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="address">
      <?= field($gift ? 'Who gets it' : 'Name', 'name', $for['name'], 'maxlength="80" required'), field($gift ? 'Their mobile' : 'Mobile', 'phone', $for['phone'], 'inputmode="numeric" required'), field('Address', 'line', $o['line'], 'maxlength="200" required'), field('Landmark (optional)', 'landmark', $o['landmark'], 'maxlength="100"') ?>
      <div class="pair"><?= field('City', 'city', $o['city'], 'maxlength="60" required'), field('Pincode', 'pincode', $o['pincode'], 'inputmode="numeric" maxlength="6" required') ?></div>
      <label class="f"><span>State</span><select name="state"><?php foreach (STATES as $st): ?><option <?= $st === $o['state'] ? 'selected' : '' ?>><?= h($st) ?></option><?php endforeach ?></select></label><button class="btn">Save address</button></form></details>
    <?php endif ?>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="note"><label class="f"><span>Private note</span><textarea name="note" rows="3"><?= h($o['note']) ?></textarea><small><?= $o['seller_id'] ? 'The seller and the shop team see this.' : 'Only your team sees this.' ?></small></label><button class="btn">Save note</button></form>
    <div class="card"><h2>History</h2><ul class="log"><?php foreach ($events as $e): ?><li><b><?= h($e['kind'] === 'note' ? 'Note' : ($e['kind'] === 'paid' ? 'Payment received' : (STEPS[$e['status']][$e['kind']][0] ?? STATUSES[$e['status']] ?? $e['status']))) ?></b> <?= h($e['note']) ?><br><small><?= when($e['at']) ?>, <?= h($e['by_who']) ?></small></li><?php endforeach ?></ul></div>
    <?php if ($o['test'] && !$sid): ?><form method="post" onsubmit="return confirm('Delete this test order?')"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link">Delete this test order</button></form><?php endif ?>
  </aside>
</div>
<?php foot();
