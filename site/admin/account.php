<?php
/* Your own login: password, and for a seller, the details the shop pays them with. */
require __DIR__ . '/../../app/admin.php';
$u = admin(); $sid = seller_of($u);
$s = $sid ? q1('SELECT * FROM sellers WHERE id = ?', [$sid]) : null;
if (is_post()) {
    if (post('do') === 'password') {
        $new = (string) ($_POST['new'] ?? '');
        if (strlen($new) < 10) flash('Use at least 10 characters for the password.', 'bad');
        elseif (too_many('login', 8, 15)) flash('Too many tries. Wait 15 minutes.', 'bad');
        elseif (!password_verify((string) ($_POST['old'] ?? ''), $u['hash'])) { note_attempt('login'); flash('Your current password is not right.', 'bad'); }
        else { q('UPDATE users SET hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]); sign_in(q1('SELECT * FROM users WHERE id = ?', [$u['id']])); log_act($u, 'Changed their password'); flash('Password changed. Other devices are signed out.'); }
    } elseif (post('do') === 'details' && $s) {
        $phone = mobile(post('phone')); $pay = mb_substr(post('pay_to'), 0, 300);
        if ($phone === '') flash('Enter a 10 digit mobile number.', 'bad');
        else {
            q('UPDATE sellers SET person = ?, phone = ?, address = ?, pay_to = ? WHERE id = ?', [clip(post('person'), 80), $phone, mb_substr(post('address'), 0, 300), $pay, $sid]);
            // payment details matter most if a login is ever stolen, so the shop sees every change
            log_act($u, $pay !== $s['pay_to'] ? "Changed {$s['name']}'s payment details" : "Updated {$s['name']}'s contact details", '/admin/seller.php?id=' . $sid);
            flash('Saved.' . ($pay !== $s['pay_to'] ? ' The shop team can see that your payment details changed, and may call to check.' : ''));
        }
    }
    redirect('/admin/account.php');
}
head('Your account', $sid ? 'account' : '', $u); ?>
<h1>Your account</h1>
<div class="narrow">
<p>Signed in as <b><?= h($u['name']) ?></b>, <?= h($u['email']) ?>.</p>
<?php if ($s): ?>
<form method="post" class="card"><h2><?= h($s['name']) ?></h2><?= csrf_field() ?><input type="hidden" name="do" value="details">
  <div class="pair"><?= field('Contact person', 'person', $s['person']) ?><?= field('Mobile', 'phone', $s['phone'], 'inputmode="tel" required') ?></div>
  <label class="f"><span>Pickup address</span><textarea name="address" rows="3"><?= h($s['address']) ?></textarea></label>
  <label class="f"><span>Where we pay you</span><textarea name="pay_to" rows="2" placeholder="UPI ID, or bank name, account number and IFSC"><?= h($s['pay_to']) ?></textarea><small>Your commission is <?= (int) $s['commission'] ?>%. Ask the team to change your shop name, GSTIN or commission.</small></label>
  <button class="btn">Save</button></form>
<?php endif ?>
<form method="post" class="card"><h2>Change your password</h2><?= csrf_field() ?><input type="hidden" name="do" value="password">
  <?= field('Current password', 'old', '', 'type="password" autocomplete="current-password" required') ?><?= field('New password', 'new', '', 'type="password" minlength="10" autocomplete="new-password" required', 'At least 10 characters. Every other device gets signed out.') ?><button class="btn">Change password</button></form>
</div>
<?php foot();
