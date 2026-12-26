<?php
/* A seller's own account: what they earned, what they were paid, what they are owed. */
require __DIR__ . '/../../app/sellers.php';
$u = admin(); $sid = seller_of($u);
if (!$sid) redirect('/admin/sellers.php');
$s = q1('SELECT * FROM sellers WHERE id = ?', [$sid]);
[$earned, $paid, $owed] = seller_money($sid);
$coming = (int) qv('SELECT COALESCE(SUM(' . SELLER_EARN . "), 0) FROM orders o WHERE o.seller_id = ? AND o.test = 0 AND o.status IN ('new', 'confirmed', 'shipped')", [$sid]);
head('Payments', 'earnings', $u); ?>
<h1>Payments</h1>
<div class="nums"><span><b><?= rs($owed) ?></b>owed to you now</span><span><b><?= rs($paid) ?></b>paid to you so far</span><span><b><?= rs($coming) ?></b>on the way, counts when delivered</span><span><b><?= (int) $s['commission'] ?>%</b>commission</span></div>
<p>For each delivered order you get the item prices, minus the <?= (int) $s['commission'] ?>% commission, plus the delivery charge and any gift packing. Coupons are paid by Pagal Hai Kya. If an order comes back, it leaves your account. <?= $s['pay_to'] !== '' ? 'We pay to: <b>' . h($s['pay_to']) . '</b>. ' : '' ?><a href="/admin/account.php">Change where we pay you</a></p>
<?php ledger_table(seller_ledger($sid)); foot();
