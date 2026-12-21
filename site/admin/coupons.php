<?php
/* Coupons: codes customers type at checkout. The order checks them again on the server. */
require __DIR__ . '/../../app/admin.php';
$u = admin('marketing');
if (is_post()) {
    $code = strtoupper(post('code'));
    if (post('do') === 'add') {
        $kind = post('kind') === 'flat' ? 'flat' : 'pct'; $val = (int) preg_replace('/\D/', '', post('value'));
        $ends = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('ends')) ? post('ends') : '';
        if (!preg_match('/^[A-Z0-9]{3,20}$/', $code)) flash('Codes are 3 to 20 letters and numbers, no spaces.', 'bad');
        elseif (qv('SELECT 1 FROM coupons WHERE code = ?', [$code])) flash('That code already exists.', 'bad');
        elseif ($val < 1 || ($kind === 'pct' && $val > 90)) flash($kind === 'pct' ? 'The percent must be between 1 and 90.' : 'Enter how many rupees it takes off.', 'bad');
        else {
            q('INSERT INTO coupons (code, kind, value, min_total, max_off, uses, per_phone, stack, ends) VALUES (?,?,?,?,?,?,?,?,?)', [$code, $kind, $val, (int) preg_replace('/\D/', '', post('min_total')), $kind === 'pct' ? (int) preg_replace('/\D/', '', post('max_off')) : 0,
                (int) preg_replace('/\D/', '', post('uses')), (int) (post('per_phone') === '1'), (int) (post('stack') === '1'), $ends]);
            log_act($u, "Made coupon $code", '/admin/coupons.php'); flash("$code works now.");
        }
    } elseif (($c = q1('SELECT * FROM coupons WHERE code = ?', [$code])) && post('do') === 'toggle') { q('UPDATE coupons SET active = 1 - active WHERE code = ?', [$c['code']]); log_act($u, ($c['active'] ? 'Stopped' : 'Restarted') . " coupon {$c['code']}", '/admin/coupons.php'); flash($c['active'] ? "{$c['code']} stopped." : "{$c['code']} works again."); }
    elseif ($c && post('do') === 'delete') {
        if (qv('SELECT 1 FROM orders WHERE coupon = ? LIMIT 1', [$c['code']])) flash('Orders used this code, so it stays for the record. Stop it instead.', 'bad');
        else { q('DELETE FROM coupons WHERE code = ?', [$c['code']]); log_act($u, "Deleted coupon {$c['code']}"); flash('Deleted.'); }
    }
    redirect('/admin/coupons.php');
}
$rows = q("SELECT c.*, (SELECT COALESCE(SUM(discount), 0) FROM orders o WHERE o.coupon = c.code AND o.test = 0 AND o.status <> 'cancelled') given FROM coupons c ORDER BY c.active DESC, c.created_at DESC")->fetchAll();
$what = fn($c) => ($c['kind'] === 'flat' ? rs((int) $c['value']) . ' off' : $c['value'] . '% off' . ($c['max_off'] ? ', at most ' . rs((int) $c['max_off']) : ''))
    . ($c['min_total'] ? ' on ' . rs((int) $c['min_total']) . ' or more' : '') . ($c['stack'] ? ', bargained prices too' : ', only on full-price items');
head('Coupons', 'coupons', $u); ?>
<h1>Coupons</h1>
<div class="cols">
<section>
<?php if (!$rows): ?><p class="none">No coupons yet. The coupon box only shows at checkout while at least one works.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Code</th><th>Gives</th><th class="n">Used</th><th class="n">Given away</th><th></th></tr></thead><tbody><?php foreach ($rows as $c): $used = coupon_used($c['code']); $over = $c['ends'] !== '' && $c['ends'] < date('Y-m-d'); ?>
  <tr class="<?= $c['active'] && !$over ? '' : 'dim' ?>"><td><b class="code"><?= h($c['code']) ?></b><br><small><?= !$c['active'] ? 'Stopped' : ($over ? 'Ended ' . date('j M', strtotime($c['ends'])) : ($c['ends'] !== '' ? 'Until ' . date('j M Y', strtotime($c['ends'])) : 'No end date')) ?></small></td>
    <td><?= h($what($c)) ?><br><small><?= $c['per_phone'] ? 'Once per mobile number' : 'Any number of times per customer' ?></small></td>
    <td class="n"><?= $used ?><?= $c['uses'] ? ' of ' . (int) $c['uses'] : '' ?></td><td class="n"><?= rs((int) $c['given']) ?></td>
    <td class="n"><div class="row end"><form method="post"><?= csrf_field() ?><input type="hidden" name="code" value="<?= h($c['code']) ?>"><button class="btn" name="do" value="toggle"><?= $c['active'] ? 'Stop' : 'Restart' ?></button></form>
      <?php if (!$used): ?><form method="post" onsubmit="return confirm('Delete this coupon?')"><?= csrf_field() ?><input type="hidden" name="code" value="<?= h($c['code']) ?>"><button class="link" name="do" value="delete">Delete</button></form><?php endif ?></div></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
<p class="gap"><small>Customers see the discount before they order, and the server checks it again when they do. Orders placed together count as one use.</small></p>
</section>
<aside>
  <form method="post" class="card"><h2>New coupon</h2><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <?= field('Code', 'code', '', 'required maxlength="20" pattern="[A-Za-z0-9]{3,20}" placeholder="PAGAL10" style="text-transform:uppercase"') ?>
    <div class="pair"><label class="f"><span>Type</span><select name="kind" id="kind"><option value="pct">Percent off</option><option value="flat">Rupees off</option></select></label><?= field('How much', 'value', '', 'inputmode="numeric" required placeholder="10"') ?></div>
    <div class="pair"><?= field('Only on orders of (₹)', 'min_total', '', 'inputmode="numeric" placeholder="0"', 'Empty: any order.') ?><?= field('At most (₹)', 'max_off', '', 'inputmode="numeric" placeholder="0"', 'Cap for percent coupons. Empty: no cap.') ?></div>
    <div class="pair"><?= field('How many orders can use it', 'uses', '', 'inputmode="numeric" placeholder="0"', 'Empty: no limit.') ?><?= field('Last day', 'ends', '', 'type="date"', 'Empty: no end.') ?></div>
    <label class="check"><input type="checkbox" name="per_phone" value="1" checked> Once per mobile number</label>
    <label class="check"><input type="checkbox" name="stack" value="1"> Also on bargained prices</label>
    <p><small>Without the second tick, the coupon only takes money off things bought at the full price, so bargainers don't get both.</small></p>
    <button class="btn red">Make coupon</button></form>
</aside>
</div>
<?php foot();
