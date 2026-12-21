<?php
/* One seller: details, logins, products, and their account (sales, payouts, balance). */
require __DIR__ . '/../../app/sellers.php';
$u = admin('sellers');
$s = q1('SELECT * FROM sellers WHERE id = ?', [(int) get('id')]);
if (!$s) { flash('That seller was not found.', 'bad'); redirect('/admin/sellers.php'); }
$id = (int) $s['id']; $here = "/admin/seller.php?id=$id";
const SELLER_STATUS = ['applied' => 'Applied', 'active' => 'Active', 'paused' => 'Paused', 'refused' => 'Turned down'];

if (is_post()) {
    $do = post('do');
    if ($do === 'details') {
        $name = clip(post('name'), 60); $email = strtolower(post('email')); $phone = post('phone') === '' ? '' : mobile(post('phone'));
        if ($name === '') flash('Give the seller a shop name.', 'bad');
        elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) flash('That email is not right.', 'bad');
        elseif (post('phone') !== '' && $phone === '') flash('Enter a 10 digit mobile number.', 'bad');
        else {
            q('UPDATE sellers SET name = ?, person = ?, phone = ?, email = ?, city = ?, state = ?, address = ?, gstin = ?, commission = ?, pay_to = ?, note = ? WHERE id = ?', [$name, clip(post('person'), 80), $phone, $email, clip(post('city'), 60),
                in_array(post('state'), STATES, true) ? post('state') : '', mb_substr(post('address'), 0, 300), strtoupper(clip(post('gstin'), 15)), min(90, (int) post('commission')), mb_substr(post('pay_to'), 0, 300), mb_substr(post('note'), 0, 1000), $id]);
            if ((int) post('commission') !== (int) $s['commission']) log_act($u, "Changed {$s['name']}'s commission from {$s['commission']}% to " . min(90, (int) post('commission')) . '%', $here);
            log_act($u, "Edited seller $name", $here); flash('Saved. A new commission counts for orders placed from now on.');
        }
    } elseif ($do === 'status' && isset(SELLER_STATUS[post('to')])) {
        q('UPDATE sellers SET status = ? WHERE id = ?', [post('to'), $id]);
        log_act($u, "Set seller {$s['name']} to " . strtolower(SELLER_STATUS[post('to')]), $here);
        flash(['active' => 'Active. Their approved products are in the shop.', 'paused' => 'Paused. Their products are hidden; they can still sign in and ship open orders.', 'refused' => 'Turned down. Their logins stop working.', 'applied' => 'Moved back to applications.'][post('to')]);
    } elseif ($do === 'login') {
        $email = strtolower(post('email')); $pass = (string) ($_POST['pass'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) flash('Enter a correct email for the login.', 'bad');
        elseif (strlen($pass) < 10) flash('Use at least 10 characters for the password.', 'bad');
        elseif (qv('SELECT 1 FROM users WHERE email = ?', [$email])) flash('That email can already sign in.', 'bad');
        else { q("INSERT INTO users (email, name, hash, role, seller_id) VALUES (?, ?, ?, 'seller', ?)", [$email, clip(post('who'), 60) ?: $s['person'] ?: $s['name'], password_hash($pass, PASSWORD_DEFAULT), $id]); log_act($u, "Made a seller login for {$s['name']}: $email", $here); flash("Done. They sign in at pagalhaikya.com/admin with $email."); }
    } elseif (in_array($do, ['switch', 'password', 'remove'], true) && ($x = q1("SELECT * FROM users WHERE id = ? AND role = 'seller' AND seller_id = ?", [(int) post('uid'), $id]))) {
        if ($do === 'switch') { q('UPDATE users SET disabled = 1 - disabled WHERE id = ?', [$x['id']]); log_act($u, ($x['disabled'] ? 'Switched on' : 'Switched off') . " seller login {$x['email']}", $here); flash('Saved.'); }
        elseif ($do === 'password') { $pass = (string) ($_POST['pass'] ?? ''); if (strlen($pass) < 10) flash('Use at least 10 characters for the password.', 'bad'); else { q('UPDATE users SET hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $x['id']]); log_act($u, "Set a new password for seller login {$x['email']}", $here); flash('New password set. They are signed out everywhere.'); } }
        else { q('DELETE FROM users WHERE id = ?', [$x['id']]); log_act($u, "Removed seller login {$x['email']}", $here); flash('Login removed.'); }
    } elseif ($do === 'payout') {
        $amt = (int) preg_replace('/\D/', '', post('amount')) * (post('way') === 'in' ? -1 : 1); $on = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('on')) ? post('on') : date('Y-m-d');
        if (!$amt) flash('Enter an amount.', 'bad');
        else { q('INSERT INTO payouts (seller_id, amount, paid_on, ref, note, by_who) VALUES (?, ?, ?, ?, ?, ?)', [$id, $amt, $on, clip(post('ref'), 80), clip(post('note'), 160), $u['name']]); log_act($u, ($amt > 0 ? 'Recorded paying ' : 'Recorded receiving ') . rs(abs($amt)) . ($amt > 0 ? ' to ' : ' from ') . $s['name'], $here); flash('Saved.'); }
    } elseif ($do === 'checked') { log_act($u, "Checked {$s['name']}'s new payment details", $here); flash('Noted.');
    } elseif ($do === 'unpay' && ($p = q1('SELECT * FROM payouts WHERE id = ? AND seller_id = ?', [(int) post('pid'), $id]))) {
        q('DELETE FROM payouts WHERE id = ?', [$p['id']]); log_act($u, 'Deleted a payout of ' . rs((int) $p['amount']) . " for {$s['name']} dated {$p['paid_on']}", $here); flash('Payout deleted.');
    }
    redirect($here);
}
[$earned, $paid, $owed] = seller_money($id); $ledger = seller_ledger($id);
if (get('csv') === '1') {
    log_act($u, "Downloaded {$s['name']}'s statement");
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="statement-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($s['name'])) . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF"); fputcsv($f, ['Date', 'What', 'Amount', 'Owed after'], ',', '"', '');
    foreach ($ledger as $r) fputcsv($f, [$r['on'], preg_match('/^[=+\-@]/', $r['what']) ? "'" . $r['what'] : $r['what'], $r['amount'], $r['balance']], ',', '"', '');
    exit;
}
$logins = q("SELECT * FROM users WHERE role = 'seller' AND seller_id = ? ORDER BY id", [$id])->fetchAll();
$products = q('SELECT p.slug, p.name, p.price, p.active, p.review, (SELECT SUM(qty) FROM stock WHERE product_id = p.id) qty FROM products p WHERE p.seller_id = ? ORDER BY p.sort', [$id])->fetchAll();
$last = q1("SELECT what, at FROM activity WHERE link = ? AND what LIKE '%payment details%' ORDER BY id DESC LIMIT 1", [$here]);
$payChanged = $last && !str_starts_with($last['what'], 'Checked') ? $last['at'] : null;
head($s['name'], 'sellers', $u); ?>
<div class="top"><h1><?= h($s['name']) ?> <span class="pill <?= ['active' => 'delivered', 'applied' => 'new', 'paused' => 'shipped', 'refused' => 'cancelled'][$s['status']] ?>"><?= SELLER_STATUS[$s['status']] ?></span></h1>
  <div class="row"><?php foreach (['applied' => ['refused' => 'Look again'], 'active' => ['applied' => 'Approve', 'paused' => 'Resume'], 'paused' => ['active' => 'Pause'], 'refused' => ['applied' => 'Turn down']] as $to => $from): if (isset($from[$s['status']])): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="status"><input type="hidden" name="to" value="<?= $to ?>"><button class="btn <?= $to === 'active' ? 'red' : '' ?>"><?= $from[$s['status']] ?></button></form><?php endif; endforeach ?></div></div>
<?php if ($s['status'] === 'applied' && $s['about'] !== ''): ?><div class="card"><h2>What they wrote</h2><p><?= nl2br(h($s['about'])) ?></p><p><small>Applied <?= when($s['created_at']) ?>. Call them before you approve.</small></p></div><?php endif ?>
<?php if ($payChanged): ?><p class="flash warn">The seller changed where they get paid on <?= when((string) $payChanged) ?>. Call them on a number you already trust before the next payment. <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="checked"><button class="link">I called them, it's fine</button></form></p><?php endif ?>
<div class="nums"><span><b><?= rs($earned) ?></b>earned from delivered orders</span><span><b><?= rs($paid) ?></b>paid so far</span><span><b><?= rs($owed) ?></b>owed now</span><span><b><?= (int) $s['commission'] ?>%</b>commission</span></div>
<div class="cols">
<section>
  <div class="top"><h2>Account</h2><a class="btn" href="?id=<?= $id ?>&amp;csv=1">Download statement</a></div>
  <?php ledger_table($ledger) ?>
  <h2 class="gap">Products</h2>
  <?php if (!$products): ?><p class="none">No products yet. They add them after signing in.</p><?php else: ?><ul class="log card"><?php foreach ($products as $p): ?>
    <li class="person"><a class="go" href="/admin/product.php?id=<?= h($p['slug']) ?>"><?= h($p['name']) ?></a><span><?= rs((int) $p['price']) ?> · <?= $p['qty'] === null ? 'stock not counted' : (int) $p['qty'] . ' in stock' ?> <?= $p['review'] === 'pending' ? '<span class="pill new">To approve</span>' : ($p['review'] === 'refused' ? '<span class="pill cancelled">Sent back</span>' : ($p['active'] ? '' : '<span class="pill">Hidden</span>')) ?></span></li><?php endforeach ?></ul><?php endif ?>
  <form method="post" class="card gap"><h2>Details</h2><?= csrf_field() ?><input type="hidden" name="do" value="details">
    <div class="pair"><?= field('Shop name', 'name', $s['name'], 'required maxlength="60"', 'Shown on their products.') ?><?= field('Contact person', 'person', $s['person']) ?></div>
    <div class="pair"><?= field('Mobile', 'phone', $s['phone'], 'inputmode="tel"') ?><?= field('Email', 'email', $s['email'], 'type="email"', 'New orders are emailed here.') ?></div>
    <div class="pair"><?= field('City', 'city', $s['city']) ?><label class="f"><span>State</span><select name="state"><option value="">Choose</option><?php foreach (STATES as $st): ?><option <?= $s['state'] === $st ? 'selected' : '' ?>><?= h($st) ?></option><?php endforeach ?></select></label></div>
    <label class="f"><span>Pickup address</span><textarea name="address" rows="2"><?= h($s['address']) ?></textarea><small>Printed on their invoices and packing slips.</small></label>
    <div class="pair"><?= field('GSTIN', 'gstin', $s['gstin'], 'maxlength="15"', 'Empty: their invoices are bills of supply, without tax.') ?><?= field('Commission (%)', 'commission', $s['commission'], 'inputmode="numeric" required', 'What the shop keeps from each item price.') ?></div>
    <label class="f"><span>Where we pay them</span><textarea name="pay_to" rows="2"><?= h($s['pay_to']) ?></textarea></label>
    <label class="f"><span>Private note</span><textarea name="note" rows="2"><?= h($s['note']) ?></textarea><small>The seller does not see this.</small></label>
    <button class="btn">Save details</button></form>
</section>
<aside>
  <form method="post" class="card"><h2>Record a payment</h2><?= csrf_field() ?><input type="hidden" name="do" value="payout">
    <label class="f"><span>Which way</span><select name="way"><option value="out">We paid the seller</option><option value="in">The seller paid us</option></select><small>"The seller paid us" is for when they collected cash for a delivery and owe you the commission.</small></label>
    <div class="pair"><?= field('Amount (₹)', 'amount', $owed > 0 ? $owed : '', 'inputmode="numeric" required') ?><?= field('Date', 'on', date('Y-m-d'), 'type="date" required') ?></div>
    <?= field('Reference', 'ref', '', 'maxlength="80" placeholder="UPI or bank reference"') ?><?= field('Note', 'note', '', 'maxlength="160"') ?>
    <?php if ($s['pay_to'] !== ''): ?><p><small>Pay to: <?= h($s['pay_to']) ?></small></p><?php endif ?>
    <button class="btn red">Save payment</button></form>
  <?php if ($p = q('SELECT * FROM payouts WHERE seller_id = ? ORDER BY id DESC LIMIT 5', [$id])->fetchAll()): ?><div class="card"><h2>Latest payments</h2><ul class="log"><?php foreach ($p as $x): ?>
    <li class="person"><span><?= rs((int) $x['amount']) ?>, <?= h(date('j M', strtotime($x['paid_on']))) ?><br><small><?= h($x['by_who']) ?></small></span><form method="post" onsubmit="return confirm('Delete this payment?')"><?= csrf_field() ?><input type="hidden" name="do" value="unpay"><input type="hidden" name="pid" value="<?= $x['id'] ?>"><button class="link">Delete</button></form></li><?php endforeach ?></ul></div><?php endif ?>
  <div class="card"><h2>Logins</h2>
    <?php if (!$logins): ?><p>Nobody can sign in for this seller yet.</p><?php endif ?>
    <ul class="log"><?php foreach ($logins as $x): ?><li><b><?= h($x['email']) ?></b><?= $x['disabled'] ? ' <span class="pill cancelled">Off</span>' : '' ?><br><small><?= $x['last_login'] ? 'Last signed in ' . when($x['last_login']) : 'Never signed in' ?></small>
      <div class="row gap"><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="switch"><input type="hidden" name="uid" value="<?= $x['id'] ?>"><button class="link"><?= $x['disabled'] ? 'Switch on' : 'Switch off' ?></button></form>
        <form method="post" onsubmit="return confirm('Remove this login?')"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="uid" value="<?= $x['id'] ?>"><button class="link">Remove</button></form></div>
      <form method="post" class="row gap"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="uid" value="<?= $x['id'] ?>"><input class="in" type="password" name="pass" minlength="10" placeholder="New password" aria-label="New password" autocomplete="new-password" required><button class="btn">Set</button></form></li><?php endforeach ?></ul>
    <form method="post" class="gap"><?= csrf_field() ?><input type="hidden" name="do" value="login"><?= field('Their email', 'email', $s['email'], 'type="email" required') ?><?= field('Their name', 'who', $s['person']) ?><?= field('Password for them', 'pass', '', 'type="password" minlength="10" autocomplete="new-password" required', 'At least 10 characters. Send it to them privately.') ?><button class="btn">Make a login</button></form>
  </div>
</aside>
</div>
<?php foot();
