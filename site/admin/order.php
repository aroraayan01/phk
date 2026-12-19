<?php
require __DIR__ . '/../../app/admin.php';
$u = admin();
$o = q1('SELECT * FROM orders WHERE ref = ?', [get('ref')]);
if (!$o) { flash('That order was not found.', 'bad'); redirect('/admin/orders.php'); }
$id = (int) $o['id']; $here = '/admin/order.php?ref=' . $o['ref'];

if (is_post()) {
    if (post('do') === 'note') { q('UPDATE orders SET note = ? WHERE id = ?', [mb_substr(post('note'), 0, 2000), $id]); flash('Note saved.'); }
    elseif (post('do') === 'delete' && $o['test']) {
        if (in_array($o['status'], ['new', 'confirmed'], true)) move_order($id, 'cancelled', $u['name']);   // gives the stock back
        q('DELETE FROM orders WHERE id = ?', [$id]); flash('Test order deleted.'); redirect('/admin/orders.php');
    } else {
        $to = post('to'); $courier = clip(post('courier'), 60); $track = clip(post('tracking'), 60);
        if ($to === 'shipped') q('UPDATE orders SET courier = ?, tracking = ? WHERE id = ?', [$courier, $track, $id]);
        $err = move_order($id, $to, $u['name'], $to === 'shipped' ? trim("$courier $track") : '', post('restock') === '1');
        flash($err ?? 'Order marked ' . strtolower(STATUSES[$to]) . '.', $err ? 'bad' : 'ok');
        if (!$err && $to === 'shipped') send_mail($o['email'], "Order {$o['ref']} nikal gaya", "{$o['name']}, tera order raste mein hai.\n" . ($track !== '' ? "\n$courier tracking number: $track\n" : '') . "\nhttps://pagalhaikya.com/order.html?t={$o['token']}\n\nPagal Hai Kya?\n");
    }
    redirect($here);
}
$items = q('SELECT * FROM order_items WHERE order_id = ?', [$id])->fetchAll(); $events = q('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC', [$id])->fetchAll();
$moves = MOVES[$o['status']]; $order = array_keys(STATUSES); $back = fn($to) => !in_array($to, ['cancelled', 'returned'], true) && array_search($to, $order) < array_search($o['status'], $order);
$mark = ['confirmed' => 'Confirm order', 'shipped' => 'Mark as shipped', 'delivered' => 'Mark as delivered', 'cancelled' => 'Cancel order', 'returned' => 'Mark as returned'];
head($o['ref'], 'orders', $u); ?>
<div class="top noprint"><h1><?= h($o['ref']) ?> <?= pill($o['status']) ?><?= $o['test'] ? ' <span class="pill test">Test</span>' : '' ?></h1><button class="btn" onclick="print()">Print packing slip</button></div>
<p class="noprint"><?= when($o['created_at']) ?></p>
<div class="cols">
  <section>
    <div class="card slip">
      <div class="printonly"><h1><?= h(setting('business_name') ?: 'Pagal Hai Kya') ?></h1><p><?= nl2br(h(setting('business_address'))) ?><?= setting('gstin') !== '' ? '<br>GSTIN ' . h(setting('gstin')) : '' ?></p><p>Order <b><?= h($o['ref']) ?></b>, <?= when($o['created_at'], 'j M Y') ?></p></div>
      <table><tbody><?php foreach ($items as $i): ?>
        <tr><td class="pic"><img src="/<?= h($i['img']) ?>" alt=""></td><td><b><?= h($i['name']) ?></b> <?= h($i['what']) ?><br><small><?= h($i['colour'] . ($i['size'] !== '' ? ', size ' . $i['size'] : '')) ?></small></td>
          <td class="n"><?= $i['qty'] ?> x <?= rs((int) $i['unit_price']) ?><?php if ($i['unit_price'] < $i['list_price']): ?><br><small>Bargained from <?= rs((int) $i['list_price']) ?></small><?php endif ?></td><td class="n"><b><?= rs($i['qty'] * $i['unit_price']) ?></b></td></tr><?php endforeach ?>
        <tr><td></td><td>Delivery</td><td></td><td class="n"><?= $o['delivery'] ? rs((int) $o['delivery']) : 'Free' ?></td></tr>
        <tr class="sum"><td></td><td><?= $o['payment'] === 'cod' ? 'Collect in cash' : 'Total' ?></td><td></td><td class="n"><?= rs((int) $o['total']) ?></td></tr></tbody></table>
      <div class="printonly"><p>Deliver to</p></div>
      <p class="addr"><b><?= h($o['name']) ?></b><br><?= h($o['line']) ?><?= $o['landmark'] !== '' ? '<br>Near ' . h($o['landmark']) : '' ?><br><?= h($o['city']) ?>, <?= h($o['state']) ?> <?= h($o['pincode']) ?><br><?= h($o['phone']) ?><?= $o['email'] !== '' ? '<span class="noprint"><br>' . h($o['email']) . '</span>' : '' ?></p>
      <p class="noprint row"><a class="btn" href="tel:+91<?= h($o['phone']) ?>">Call</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/91<?= h($o['phone']) ?>?text=<?= rawurlencode("Hi {$o['name']}, Pagal Hai Kya se. Tera order {$o['ref']}, total " . rs((int) $o['total']) . '. Confirm karun?') ?>">WhatsApp</a></p>
    </div>
  </section>
  <aside class="noprint">
    <div class="card"><h2>Next step</h2>
      <?php if (!$moves): ?><p>This order is closed.</p><?php endif;
      foreach ($moves as $to): if ($back($to)) continue; ?>
      <form method="post" class="step" <?= in_array($to, ['cancelled', 'returned'], true) ? 'onsubmit="return confirm(\'' . $mark[$to] . '?\')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>">
        <?php if ($to === 'shipped') echo field('Courier', 'courier', $o['courier'], 'placeholder="Delhivery"'), field('Tracking number', 'tracking', $o['tracking'], '', 'The customer sees this on their order page.');
        if ($to === 'returned'): ?><label class="check"><input type="checkbox" name="restock" value="1" checked> Put it back in stock</label><?php endif ?>
        <button class="btn <?= in_array($to, ['cancelled', 'returned'], true) ? '' : 'red' ?>"><?= $mark[$to] ?></button></form><?php endforeach;
      foreach ($moves as $to): if (!$back($to)) continue; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="to" value="<?= $to ?>"><button class="link">Made a mistake? Move back to <?= strtolower(STATUSES[$to]) ?></button></form><?php endforeach ?>
    </div>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="note"><label class="f"><span>Private note</span><textarea name="note" rows="3"><?= h($o['note']) ?></textarea><small>Only your team sees this.</small></label><button class="btn">Save note</button></form>
    <div class="card"><h2>History</h2><ul class="log"><?php foreach ($events as $e): ?><li><b><?= h(STATUSES[$e['status']] ?? $e['status']) ?></b> <?= h($e['note']) ?><br><small><?= when($e['at']) ?>, <?= h($e['by_who']) ?></small></li><?php endforeach ?></ul></div>
    <?php if ($o['test']): ?><form method="post" onsubmit="return confirm('Delete this test order?')"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="link">Delete this test order</button></form><?php endif ?>
  </aside>
</div>
<?php foot();
