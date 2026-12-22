<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('orders'); $sid = seller_of($u);
$o = q1('SELECT * FROM orders WHERE ref = ?', [get('ref')]);
if (!$o || ($sid && (int) $o['seller_id'] !== $sid)) { flash('That order was not found.', 'bad'); redirect('/admin/orders.php'); }
$id = (int) $o['id']; $here = '/admin/order.php?ref=' . $o['ref'];

if (is_post()) {
    if (post('do') === 'note') { q('UPDATE orders SET note = ? WHERE id = ?', [mb_substr(post('note'), 0, 2000), $id]); flash('Note saved.'); }
    elseif (post('do') === 'delete' && $o['test']) {
        if (in_array($o['status'], ['new', 'confirmed'], true)) move_order($id, 'cancelled', $u['name']);   // gives the stock back
        q('DELETE FROM orders WHERE id = ?', [$id]); log_act($u, "Deleted test order {$o['ref']}"); flash('Test order deleted.'); redirect('/admin/orders.php');
    } elseif (post('do') === 'refund' && can('money', $u) && in_array($o['status'], ['returned', 'return_asked', 'cancelled'], true)) {
        $amt = (int) preg_replace('/\D/', '', post('amount')); $on = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('on')) ? post('on') : date('Y-m-d');
        if ($amt < 1 || $amt > (int) $o['total']) flash('The refund must be between ₹1 and the order total, ' . rs((int) $o['total']) . '.', 'bad');
        else {
            $note = clip(post('how'), 120);
            transact(function () use ($id, $amt, $note, $on, $o, $u) {
                q('UPDATE orders SET refund = ?, refund_note = ?, refunded_on = ? WHERE id = ?', [$amt, $note, $on, $id]);
                q('INSERT INTO order_events (order_id, status, note, by_who) VALUES (?, ?, ?, ?)', [$id, $o['status'], 'Refunded ' . rs($amt) . ($note !== '' ? ", $note" : ''), $u['name']]);
            });
            log_act($u, "Recorded a refund of " . rs($amt) . " on {$o['ref']}", $here); flash('Refund recorded. The customer sees it on their order page.');
            send_mail($o['email'], "Refund for {$o['ref']}", "{$o['name']}, " . rs($amt) . " refund bhej diya" . ($note !== '' ? " ($note)" : '') . ".\n\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
        }
    } else {
        $to = post('to'); $courier = clip(post('courier'), 60); $track = clip(post('tracking'), 60);
        if (!isset(STATUSES[$to])) redirect($here);
        if ($to === 'shipped') q('UPDATE orders SET courier = ?, tracking = ? WHERE id = ?', [$courier, $track, $id]);
        $note = $to === 'shipped' ? trim("$courier $track") : clip(post('why'), 200);
        $err = move_order($id, $to, $u['name'], $note, post('restock') === '1');
        flash($err ?? 'Order marked ' . strtolower(STATUSES[$to]) . '.', $err ? 'bad' : 'ok');
        if (!$err) log_act($u, "Moved {$o['ref']} to " . strtolower(STATUSES[$to]), $here);
        if (!$err && $to === 'shipped') send_mail($o['email'], "Order {$o['ref']} nikal gaya", "{$o['name']}, tera order raste mein hai.\n" . ($track !== '' ? "\n$courier tracking number: $track\n" : '') . "\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
        if (!$err && $o['status'] === 'return_asked' && $to === 'delivered') send_mail($o['email'], "Return for {$o['ref']}", "{$o['name']}, is baar return nahi ho payega" . ($note !== '' ? ": $note" : '.') . "\n\nKoi sawaal ho toh WhatsApp kar.\n\nPagal Hai Kya?\n");
    }
    redirect($here);
}
$items = q('SELECT * FROM order_items WHERE order_id = ?', [$id])->fetchAll(); $events = q('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC', [$id])->fetchAll();
$seller = $o['seller_id'] ? q1('SELECT * FROM sellers WHERE id = ?', [$o['seller_id']]) : null;
$others = $o['basket'] !== '' ? q('SELECT ref, seller_id FROM orders WHERE basket = ? AND id <> ?' . ($sid ? ' AND seller_id = ?' : ''), $sid ? [$o['basket'], $id, $sid] : [$o['basket'], $id])->fetchAll() : [];
$moves = MOVES[$o['status']]; $order = array_keys(STATUSES); $back = fn($to) => !in_array($to, ['cancelled', 'returned'], true) && array_search($to, $order) < array_search($o['status'], $order);
$mark = ['confirmed' => 'Confirm order', 'shipped' => 'Mark as shipped', 'delivered' => 'Mark as delivered', 'cancelled' => 'Cancel order', 'returned' => 'Mark as returned', 'return_asked' => 'Customer wants to return it'];
$fees = array_sum(array_column($items, 'fee'));
head($o['ref'], 'orders', $u); ?>
<div class="top noprint"><h1><?= h($o['ref']) ?> <?= pill($o['status']) ?><?= $o['test'] ? ' <span class="pill test">Test</span>' : '' ?></h1>
  <div class="row"><?php if (in_array($o['status'], ['confirmed', 'shipped', 'delivered', 'return_asked', 'returned'], true) || $o['test']): ?><a class="btn" href="/admin/invoice.php?ref=<?= h($o['ref']) ?>" target="_blank" rel="noopener">Invoice</a><?php endif ?><button class="btn" onclick="print()">Print packing slip</button></div></div>
<p class="noprint"><?= when($o['created_at']) ?><?= $seller ? ' · Ships from <b>' . h($seller['name']) . '</b>' . (!$sid ? ' (<a href="/admin/seller.php?id=' . $seller['id'] . '">seller</a>)' : '') : '' ?></p>
<?php if (!$sid && $o['ip'] !== ''): ?><p class="noprint"><small>Ordered from IP address <span class="ip"><?= h($o['ip']) ?></span></small></p><?php endif ?>
<?php if ($others): ?><p class="flash noprint">Placed together with <?= implode(', ', array_map(fn($x) => '<a href="/admin/order.php?ref=' . h($x['ref']) . '">' . h($x['ref']) . '</a>', $others)) ?>. Each parcel is its own order.</p><?php endif ?>
<?php if ($o['status'] === 'return_asked' || $o['return_reason'] !== ''): ?><div class="flash warn noprint">Return reason: <b><?= h(RETURN_WHY[$o['return_reason']] ?? $o['return_reason']) ?></b><?= $o['refund_to'] !== '' ? '<br>Refund to UPI: <b>' . h($o['refund_to']) . '</b>' : '' ?></div><?php endif ?>
<div class="cols">
  <section>
    <div class="card slip">
      <div class="printonly"><h1><?= h($seller['name'] ?? (setting('business_name') ?: 'Pagal Hai Kya')) ?></h1><p><?= nl2br(h($seller ? $seller['address'] : setting('business_address'))) ?><?= ($g = $seller ? $seller['gstin'] : setting('gstin')) !== '' ? '<br>GSTIN ' . h($g) : '' ?></p><p>Order <b><?= h($o['ref']) ?></b>, <?= when($o['created_at'], 'j M Y') ?></p></div>
      <table><tbody><?php foreach ($items as $i): ?>
        <tr><td class="pic"><img src="/<?= h($i['img']) ?>" alt=""></td><td><b><?= h($i['name']) ?></b> <?= h($i['what']) ?><br><small><?= h($i['colour'] . ($i['size'] !== '' ? ', size ' . $i['size'] : '')) ?><?= $i['sku'] !== '' ? ' · SKU ' . h($i['sku']) : '' ?></small></td>
          <td class="n"><?= $i['qty'] ?> x <?= rs((int) $i['unit_price']) ?><?php if ($i['unit_price'] < $i['list_price']): ?><br><small>Bargained from <?= rs((int) $i['list_price']) ?></small><?php endif ?></td><td class="n"><b><?= rs($i['qty'] * $i['unit_price']) ?></b></td></tr><?php endforeach ?>
        <?php if ($o['discount']): ?><tr><td></td><td>Coupon <?= h($o['coupon']) ?></td><td></td><td class="n">-<?= rs((int) $o['discount']) ?></td></tr><?php endif ?>
        <tr><td></td><td>Delivery</td><td></td><td class="n"><?= $o['delivery'] ? rs((int) $o['delivery']) : 'Free' ?></td></tr>
        <tr class="sum"><td></td><td><?= $o['payment'] === 'cod' ? 'Collect in cash' : 'Total' ?></td><td></td><td class="n"><?= rs((int) $o['total']) ?></td></tr></tbody></table>
      <div class="printonly"><p>Deliver to</p></div>
      <p class="addr"><b><?= h($o['name']) ?></b><br><?= h($o['line']) ?><?= $o['landmark'] !== '' ? '<br>Near ' . h($o['landmark']) : '' ?><br><?= h($o['city']) ?>, <?= h($o['state']) ?> <?= h($o['pincode']) ?><br><?= h($o['phone']) ?><?= $o['email'] !== '' ? '<span class="noprint"><br>' . h($o['email']) . '</span>' : '' ?></p>
      <p class="noprint row"><a class="btn" href="tel:+91<?= h($o['phone']) ?>">Call</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/91<?= h($o['phone']) ?>?text=<?= rawurlencode("Hi {$o['name']}, Pagal Hai Kya se. Tera order {$o['ref']}, total " . rs((int) $o['total']) . '. Confirm karun?') ?>">WhatsApp</a><?php if (!$sid && can('customers', $u)): ?><a class="link" href="/admin/customers.php?q=<?= h($o['phone']) ?>">Their other orders</a><?php endif ?></p>
    </div>
    <?php if ($seller && ($sid || can('money', $u) || can('sellers', $u))): $earn = (int) $o['subtotal'] - $fees + (int) $o['delivery']; ?>
    <div class="card noprint"><h2>Seller's share</h2><p>Items <?= rs((int) $o['subtotal']) ?>, commission −<?= rs($fees) ?><?= $o['delivery'] ? ', delivery +' . rs((int) $o['delivery']) : '' ?> = <b><?= rs($earn) ?></b>. <?= $o['discount'] ? 'The coupon is paid by the shop. ' : '' ?>It counts once the order is delivered.</p></div>
    <?php endif ?>
  </section>
  <aside class="noprint">
    <div class="card"><h2>Next step</h2>
      <?php if (!$moves): ?><p>This order is closed.</p><?php endif;
      foreach ($moves as $to): if ($back($to)) continue; ?>
      <form method="post" class="step" <?= in_array($to, ['cancelled', 'returned'], true) ? 'onsubmit="return confirm(\'' . $mark[$to] . '?\')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>">
        <?php if ($to === 'shipped') echo field('Courier', 'courier', $o['courier'], 'placeholder="Delhivery"'), field('Tracking number', 'tracking', $o['tracking'], '', 'The customer sees this on their order page.');
        if ($to === 'cancelled') echo field('Why (optional)', 'why', '', 'maxlength="200"', 'Kept in the history.');
        if ($to === 'returned'): ?><label class="check"><input type="checkbox" name="restock" value="1" checked> Put it back in stock</label><?php endif ?>
        <button class="btn <?= in_array($to, ['cancelled', 'returned', 'return_asked'], true) ? '' : 'red' ?>"><?= $mark[$to] ?></button></form><?php endforeach;
      if ($o['status'] === 'return_asked'): ?>
      <form method="post" class="step"><?= csrf_field() ?><input type="hidden" name="to" value="delivered"><?= field('Refuse the return because', 'why', '', 'maxlength="200" required', 'The customer gets this by email if they gave one. Call or WhatsApp them too.') ?><button class="btn">Refuse the return</button></form>
      <?php else: foreach ($moves as $to): if (!$back($to)) continue; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>"><button class="link">Made a mistake? Move back to <?= strtolower(STATUSES[$to]) ?></button></form><?php endforeach; endif ?>
    </div>
    <?php if (can('money', $u) && in_array($o['status'], ['returned', 'return_asked', 'cancelled'], true) && !$o['test'] && ($o['status'] !== 'cancelled' || $o['refund'])): ?>
    <form method="post" class="card"><h2>Refund</h2><?= csrf_field() ?><input type="hidden" name="do" value="refund">
      <?php if ($o['refund']): ?><p class="flash">Refunded <b><?= rs((int) $o['refund']) ?></b> on <?= h(date('j M Y', strtotime($o['refunded_on']))) ?><?= $o['refund_note'] !== '' ? ', ' . h($o['refund_note']) : '' ?>.</p><p><small>Saving again replaces it.</small></p><?php endif ?>
      <p><small>Cash on delivery money comes back by UPI or bank transfer. Send it first, then write it down here.</small></p>
      <div class="pair"><?= field('Amount (₹)', 'amount', $o['refund'] ?: $o['total'], 'inputmode="numeric" required') ?><?= field('Sent on', 'on', $o['refunded_on'] ?: date('Y-m-d'), 'type="date" required') ?></div>
      <?= field('How', 'how', $o['refund_note'], 'maxlength="120" placeholder="UPI, reference 4012..."') ?><button class="btn">Save refund</button></form>
    <?php endif ?>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="note"><label class="f"><span>Private note</span><textarea name="note" rows="3"><?= h($o['note']) ?></textarea><small><?= $o['seller_id'] ? 'The seller and the shop team see this.' : 'Only your team sees this.' ?></small></label><button class="btn">Save note</button></form>
    <div class="card"><h2>History</h2><ul class="log"><?php foreach ($events as $e): ?><li><b><?= h(STATUSES[$e['status']] ?? $e['status']) ?></b> <?= h($e['note']) ?><br><small><?= when($e['at']) ?>, <?= h($e['by_who']) ?></small></li><?php endforeach ?></ul></div>
    <?php if ($o['test']): ?><form method="post" onsubmit="return confirm('Delete this test order?')"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link">Delete this test order</button></form><?php endif ?>
  </aside>
</div>
<?php foot();
