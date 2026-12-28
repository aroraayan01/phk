<?php
require __DIR__ . '/../../app/admin.php';
$u = admin('settings');
$phone = fn(string $s) => substr((string) preg_replace('/\D/', '', $s), -10);
if (is_post() && post('do') === 'mail') {
    $to = setting('notify_email');
    if ($to === '') flash('Fill in "Email new orders to" and save it first.', 'bad');
    elseif (send_mail($to, 'Test email from Pagal Hai Kya', "This is what an order email looks like when it arrives.\n\nIf it landed in spam, mark it as not spam so real orders don't.\n")) flash("Sent to $to. If it isn't there in five minutes, check the spam folder.");
    else flash('The server refused to send it. Ask whoever runs the hosting to check that this account can send email.', 'bad');
    redirect('/admin/settings.php');
}
if (is_post() && post('do') === 'cashfree') {   // where the money goes, so only the owner
    if ($u['role'] !== 'owner') { flash('Only the owner can change the payment keys.', 'bad'); redirect('/admin/settings.php'); }
    $was = cf_keys(); $k = ['id' => post('cf_id'), 'secret' => post('cf_secret') !== '' ? post('cf_secret') : ($was['secret'] ?? ''), 'live' => post('cf_live') === '1', 'on' => post('cf_on') === '1'];
    $kind = fn(string $w) => (bool) preg_match($w === 'test' ? '/^TEST|_test_/' : '/_prod_/', $k['id'] . ' ' . $k['secret']) ;
    $err = match (true) {
        $k['id'] === '' || $k['secret'] === '' => 'Fill in both the App ID and the secret key.',
        !preg_match('/^[\x21-\x7e]{6,200}$/', $k['id']) || !preg_match('/^[\x21-\x7e]{6,300}$/', $k['secret']) => 'Those keys do not look right. Copy them again from Cashfree.',
        $k['live'] && $kind('test') => 'Those are test keys. Choose "Test", or paste the live ones.',
        !$k['live'] && $kind('live') => 'Those are live keys. Choose "Live", or paste the test ones.', default => '' };
    if ($err === '') { [$code] = cf('GET', '/orders/phk-key-check', null, $k); if (!in_array($code, [200, 404], true)) $err = in_array($code, [401, 403], true) ? 'Cashfree does not accept those keys. Check that the App ID and the secret belong together.' : 'Cashfree did not answer, so the keys could not be checked. Try again in a minute.'; }
    if ($err === '' && !cf_save($k)) $err = 'The server could not save the keys.';
    if ($err === '') log_act($u, 'Changed the Cashfree settings (' . ($k['live'] ? 'live' : 'test') . ', ' . ($k['on'] ? 'on' : 'off') . ')', '/admin/settings.php');
    flash($err !== '' ? "$err Nothing was saved." : 'Cashfree accepted the keys. ' . (!$k['on'] ? 'Online payment is off.' : ($k['live'] ? 'Customers can pay online now.' : 'Only your team can try it, with pretend money.')), $err !== '' ? 'bad' : 'ok');
    redirect('/admin/settings.php');
}
if (is_post()) {
    $new = ['shop_open' => post('shop_open') === '1' ? '1' : '0', 'support_phone' => $phone(post('support_phone')), 'waiting_list' => post('waiting_list') === '1' ? '1' : '0', 'blocked_pins' => preg_replace('/[^0-9,]/', '', post('blocked_pins'))];
    foreach (['delivery_fee', 'gift_fee', 'free_over', 'return_days', 'refund_days'] as $k) $new[$k] = (string) (int) preg_replace('/\D/', '', post($k));
    foreach (['notify_email' => 120, 'support_email' => 120, 'upi_id' => 60, 'business_name' => 80, 'gstin' => 20, 'delivery_days' => 20, 'grievance_name' => 80, 'grievance_role' => 60] as $k => $max) $new[$k] = clip(post($k), $max);
    $new['return_courier'] = post('return_courier') === 'us' ? 'us' : 'customer'; $new['policies_live'] = post('policies_live') === '1' ? '1' : '0';
    $new['business_address'] = mb_substr(post('business_address'), 0, 300);
    $new['business_state'] = in_array(post('business_state'), STATES, true) ? post('business_state') : '';
    $new['low_stock'] = (string) min(999, (int) preg_replace('/\D/', '', post('low_stock')));
    $new['gst_rate'] = gst_rate(post('gst_rate'));
    $new['invoice_prefix'] = strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', post('invoice_prefix')), 0, 8)) ?: 'PHK';
    $new['default_commission'] = (string) min(90, (int) preg_replace('/\D/', '', post('default_commission')));
    $new['sellers_open'] = post('sellers_open') === '1' ? '1' : '0';
    $gap = array_filter(['business_name', 'business_address', 'support_phone', 'support_email', 'grievance_name', 'delivery_days'], fn($k) => $new[$k] === '');
    if (array_filter(['notify_email', 'support_email'], fn($k) => $new[$k] !== '' && !filter_var($new[$k], FILTER_VALIDATE_EMAIL))) flash('Check the email addresses. Nothing was saved.', 'bad');
    elseif ($new['upi_id'] !== '' && !upi_ok($new['upi_id'])) flash('That UPI ID does not look right. It should be like name@bank. Nothing was saved.', 'bad');
    else { $changed = array_keys(array_filter($new, fn($val, $k) => (string) $val !== setting($k), ARRAY_FILTER_USE_BOTH));
        foreach ($new as $k => $val) q('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$k, (string) $val]); flash('Settings saved.');
        if ($changed) log_act($u, 'Changed settings: ' . implode(', ', array_map(fn($k) => str_replace('_', ' ', $k), $changed)) . (in_array('shop_open', $changed, true) ? ($new['shop_open'] === '1' ? ' (opened the shop)' : ' (closed the shop)') : ''), '/admin/settings.php');
        if ($new['policies_live'] === '1' && $gap) flash('The policy pages stay hidden until everything on their list is filled in.', 'warn');
        if ($new['shop_open'] === '1' && ($gap || $new['policies_live'] !== '1')) flash('The shop is open but customers cannot see your policies yet.', 'warn'); }
    redirect('/admin/settings.php');
}
$samples = (int) qv('SELECT COUNT(*) FROM products WHERE sample = 1 AND active = 1');
$gaps = policy_gaps(); $live = policies_live();
head('Settings', 'settings', $u); ?>
<h1>Settings</h1>
<form method="post" class="narrow"><?= csrf_field() ?>
  <div class="card"><h2>Shop</h2>
    <label class="check big"><input type="checkbox" name="shop_open" value="1" <?= setting('shop_open') === '1' ? 'checked' : '' ?>> Open for orders</label>
    <p><small>When this is off, customers can look and bargain but cannot order.<?= $samples ? " You still have $samples sample " . ($samples === 1 ? 'product' : 'products') . ' showing.' : '' ?></small></p>
    <label class="check"><input type="checkbox" name="waiting_list" value="1" <?= setting('waiting_list') === '1' ? 'checked' : '' ?>> While it is closed, let people leave a number for opening day</label></div>
  <div class="card"><h2>Delivery</h2>
    <div class="pair"><?= field('Delivery charge (₹)', 'delivery_fee', setting('delivery_fee'), 'inputmode="numeric"', '0 means free.') ?><?= field('Free above (₹)', 'free_over', setting('free_over'), 'inputmode="numeric"', '0 means no limit.') ?></div>
    <?= field("Pincodes you don't deliver to", 'blocked_pins', setting('blocked_pins'), 'placeholder="744, 682555"', 'Separate with commas. 744 blocks every pincode that starts with 744.') ?></div>
  <div class="card"><h2>Gifts</h2>
    <p>The buyer pays before a gift ships, so the courier never asks the person who gets it for money.<?= pay_online() ? ' They pay online, so the UPI ID below is only used if you turn online payment off.' : '' ?></p>
    <div class="pair"><?= field('Gift packing (₹)', 'gift_fee', setting('gift_fee'), 'inputmode="numeric"', 'Added once per checkout. 0 means free.') ?><?= field('Your UPI ID', 'upi_id', setting('upi_id'), 'maxlength="60" placeholder="name@bank" autocomplete="off"', 'Gift buyers see it on their order page. Empty: you send them the details on WhatsApp.') ?></div></div>
  <div class="card"><h2>Contact</h2>
    <div class="pair"><?= field('WhatsApp number', 'support_phone', setting('support_phone'), 'inputmode="tel"', 'Customers can message this from their order page.') ?><?= field('Support email', 'support_email', setting('support_email'), 'type="email"', 'Shown on the contact page.') ?></div>
    <?= field('Email new orders to', 'notify_email', setting('notify_email'), 'type="email"', 'Leave empty for no emails. Orders always show up here.') ?>
    <?php if (setting('notify_email') !== ''): ?><button class="btn" form="mailtest">Send a test email</button><?php endif ?></div>
  <div class="card"><h2>Business</h2>
    <div class="pair"><?= field('Business name', 'business_name', setting('business_name'), '', 'As registered. Shown on packing slips and policies.') ?><?= field('GSTIN', 'gstin', setting('gstin')) ?></div>
    <label class="f"><span>Address</span><textarea name="business_address" rows="3"><?= h(setting('business_address')) ?></textarea></label>
    <div class="pair"><label class="f"><span>State</span><select name="business_state"><option value="">Choose</option><?php foreach (STATES as $st): ?><option <?= setting('business_state') === $st ? 'selected' : '' ?>><?= h($st) ?></option><?php endforeach ?></select><small>Decides CGST and SGST, or IGST, on invoices.</small></label>
      <?= field('GST rate for products (%)', 'gst_rate', setting('gst_rate'), 'inputmode="decimal" placeholder="Ask your CA"', 'Prices include it. A product can have its own rate. Empty: invoices show no tax.') ?></div>
    <?= field('Invoice number starts with', 'invoice_prefix', setting('invoice_prefix'), 'maxlength="8"', 'Invoices are numbered like ' . h(setting('invoice_prefix')) . '/26-27/0001, starting again each April.') ?></div>
  <div class="card"><h2>Stock and sellers</h2>
    <div class="pair"><?= field('Running low at', 'low_stock', setting('low_stock'), 'inputmode="numeric"', 'Pieces left. Each colour and size can have its own number on the Stock page.') ?><?= field('Commission for new sellers (%)', 'default_commission', setting('default_commission'), 'inputmode="numeric"', 'What the shop keeps from each sale. Change it per seller.') ?></div>
    <label class="check"><input type="checkbox" name="sellers_open" value="1" <?= setting('sellers_open') === '1' ? 'checked' : '' ?>> Show a "Sell with us" form, so makers can apply</label>
    <p><small>Applications land on the <?= go('sellers', '/admin/sellers.php', 'Sellers') ?> page. Nobody gets a login until you approve them.</small></p></div>
  <div class="card" id="policies"><h2>Policies</h2>
    <p>These fill in the five policy pages. Read each one before you publish, because customers can hold you to it.</p>
    <div class="pair"><?= field('Delivery time (working days)', 'delivery_days', setting('delivery_days'), 'placeholder="4 to 7"') ?><?= field('Return window (days)', 'return_days', setting('return_days'), 'inputmode="numeric"', '0 means only damaged or wrong items can come back.') ?></div>
    <div class="pair"><?= field('Refund time (working days)', 'refund_days', setting('refund_days'), 'inputmode="numeric"', 'Counted from when the item reaches you.') ?>
      <label class="f"><span>If they just changed their mind</span><select name="return_courier"><option value="customer">Customer pays the return courier</option><option value="us" <?= setting('return_courier') === 'us' ? 'selected' : '' ?>>We pay the return courier</option></select></label></div>
    <div class="pair"><?= field('Grievance officer', 'grievance_name', setting('grievance_name'), '', 'A real person. Indian e-commerce rules ask for one.') ?><?= field('Their title', 'grievance_role', setting('grievance_role')) ?></div>
    <p class="links"><?php foreach (['returns' => 'Returns', 'shipping' => 'Shipping', 'privacy' => 'Privacy', 'terms' => 'Terms', 'contact' => 'Contact'] as $k => $t): ?><a href="/<?= $k ?>.php" target="_blank" rel="noopener"><?= $t ?></a> <?php endforeach ?></p>
    <?php if ($gaps): ?><p class="flash warn">Still needed: <?= h(implode(', ', $gaps)) ?>.</p><?php endif ?>
    <label class="check big"><input type="checkbox" name="policies_live" value="1" <?= setting('policies_live') === '1' ? 'checked' : '' ?>> Show the policy pages</label>
    <p><small><?= $live ? 'Customers can see them now.' : 'Only your team can see them now.' ?></small></p></div>
  <button class="btn red">Save settings</button>
</form>
<?php if ($u['role'] === 'owner'): $k = cf_keys(); ?>
<form method="post" class="narrow gap" id="cashfree"><?= csrf_field() ?><input type="hidden" name="do" value="cashfree">
  <div class="card"><h2>Online payment</h2>
    <?php if ($k): ?><p class="flash <?= $k['on'] && $k['live'] ? '' : 'warn' ?>"><?= !$k['on'] ? 'Off. Customers can only pay cash on delivery.' : ($k['live'] ? 'On. Customers can pay by UPI, card and net banking.' : 'Test keys. Only people signed in here can see it, and no real money moves.') ?></p><?php endif ?>
    <p>In the <a href="https://merchant.cashfree.com" target="_blank" rel="noopener">Cashfree dashboard</a>, open Payment Gateway, then Developers, then API Keys.</p>
    <div class="pair"><?= field('App ID', 'cf_id', $k['id'] ?? '', 'maxlength="200" autocomplete="off" spellcheck="false" required') ?><?= field('Secret key', 'cf_secret', '', 'type="password" maxlength="300" autocomplete="new-password"' . ($k ? ' placeholder="Saved, ends in ' . h(substr($k['secret'], -4)) . '"' : ' required'), $k ? 'Leave it empty to keep the saved one.' : 'Kept outside the website and out of the backups.') ?></div>
    <label class="f"><span>These keys are</span><select name="cf_live"><option value="0">Test, pretend money</option><option value="1" <?= $k && $k['live'] ? 'selected' : '' ?>>Live, real money</option></select></label>
    <label class="check"><input type="checkbox" name="cf_on" value="1" <?= !$k || $k['on'] ? 'checked' : '' ?>> Offer online payment at checkout</label>
    <p><small>For live payments, Cashfree must first approve <b>https://pagalhaikya.com</b> under Developers, Whitelisting. To hear about refunds sooner, add <b>https://pagalhaikya.com/api/cashfree.php</b> under Developers, Webhooks.</small></p>
    <button class="btn red">Check and save</button></div>
</form>
<?php endif ?>
<form method="post" id="mailtest"><?= csrf_field() ?><input type="hidden" name="do" value="mail"></form>
<?php foot();
