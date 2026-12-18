<?php
require __DIR__ . '/../../app/admin.php';
$u = admin();
$phone = fn(string $s) => substr((string) preg_replace('/\D/', '', $s), -10);
if (is_post()) {
    $new = ['shop_open' => post('shop_open') === '1' ? '1' : '0', 'support_phone' => $phone(post('support_phone')), 'blocked_pins' => preg_replace('/[^0-9,]/', '', post('blocked_pins'))];
    foreach (['delivery_fee', 'free_over'] as $k) $new[$k] = (string) (int) preg_replace('/\D/', '', post($k));
    foreach (['notify_email' => 120, 'business_name' => 80, 'gstin' => 20] as $k => $max) $new[$k] = clip(post($k), $max);
    $new['business_address'] = mb_substr(post('business_address'), 0, 300);
    if ($new['notify_email'] !== '' && !filter_var($new['notify_email'], FILTER_VALIDATE_EMAIL)) flash('Check the email address. Nothing was saved.', 'bad');
    else { foreach ($new as $k => $val) q('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$k, (string) $val]); flash('Settings saved.'); }
    redirect('/admin/settings.php');
}
$samples = (int) qv('SELECT COUNT(*) FROM products WHERE sample = 1 AND active = 1');
head('Settings', 'settings', $u); ?>
<h1>Settings</h1>
<form method="post" class="narrow"><?= csrf_field() ?>
  <div class="card"><h2>Shop</h2>
    <label class="check big"><input type="checkbox" name="shop_open" value="1" <?= setting('shop_open') === '1' ? 'checked' : '' ?>> Open for orders</label>
    <p><small>When this is off, customers can look and bargain but cannot order.<?= $samples ? " You still have $samples sample " . ($samples === 1 ? 'product' : 'products') . ' showing.' : '' ?></small></p></div>
  <div class="card"><h2>Delivery</h2>
    <div class="pair"><?= field('Delivery charge (₹)', 'delivery_fee', setting('delivery_fee'), 'inputmode="numeric"', '0 means free.') ?><?= field('Free above (₹)', 'free_over', setting('free_over'), 'inputmode="numeric"', '0 means no limit.') ?></div>
    <?= field("Pincodes you don't deliver to", 'blocked_pins', setting('blocked_pins'), 'placeholder="744, 682555"', 'Separate with commas. 744 blocks every pincode that starts with 744.') ?></div>
  <div class="card"><h2>Contact</h2>
    <?= field('WhatsApp number', 'support_phone', setting('support_phone'), 'inputmode="tel"', 'Customers can message this from their order page.') ?>
    <?= field('Email new orders to', 'notify_email', setting('notify_email'), 'type="email"', 'Leave empty for no emails. Orders always show up here.') ?></div>
  <div class="card"><h2>Packing slip</h2>
    <div class="pair"><?= field('Business name', 'business_name', setting('business_name')) ?><?= field('GSTIN', 'gstin', setting('gstin')) ?></div>
    <label class="f"><span>Address</span><textarea name="business_address" rows="3"><?= h(setting('business_address')) ?></textarea></label></div>
  <button class="btn red">Save settings</button>
</form>
<?php foot();
