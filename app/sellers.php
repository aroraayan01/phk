<?php
/* Money owed to sellers. A sale counts once the order is delivered and stays counted unless it comes back.
   Earned on an order = item prices - the shop's commission + the delivery charge (the seller ships it). Coupons are paid by the shop. */
require_once __DIR__ . '/admin.php';

const SELLER_EARN = "(o.subtotal - COALESCE((SELECT SUM(fee) FROM order_items i WHERE i.order_id = o.id), 0) + o.delivery)";
// [earned, paid, balance] for one seller
function seller_money(int $sid): array
{
    $earned = (int) qv('SELECT COALESCE(SUM(' . SELLER_EARN . "), 0) FROM orders o WHERE o.seller_id = ? AND o.test = 0 AND o.status IN ('delivered', 'return_asked')", [$sid]);
    $paid = (int) qv('SELECT COALESCE(SUM(amount), 0) FROM payouts WHERE seller_id = ?', [$sid]);
    return [$earned, $paid, $earned - $paid];
}
// every line of a seller's account, oldest first, with a running balance
function seller_ledger(int $sid): array
{
    $rows = [];
    foreach (q('SELECT o.ref, o.status, ' . SELLER_EARN . " earned, (SELECT at FROM order_events e WHERE e.order_id = o.id AND e.status = 'delivered' ORDER BY id DESC LIMIT 1) at
        FROM orders o WHERE o.seller_id = ? AND o.test = 0 AND o.status IN ('delivered', 'return_asked')", [$sid]) as $o)
        $rows[] = ['on' => date('Y-m-d', strtotime(($o['at'] ?? 'now') . ' UTC')), 'what' => 'Delivered ' . $o['ref'], 'ref' => $o['ref'], 'amount' => (int) $o['earned']];
    foreach (q('SELECT * FROM payouts WHERE seller_id = ?', [$sid]) as $p)
        $rows[] = ['on' => $p['paid_on'], 'what' => ($p['amount'] >= 0 ? 'Paid' : 'Received from seller') . ($p['ref'] !== '' ? ', ' . $p['ref'] : '') . ($p['note'] !== '' ? ' (' . $p['note'] . ')' : ''), 'ref' => '', 'amount' => -(int) $p['amount']];
    usort($rows, fn($a, $b) => [$a['on'], $a['amount'] < 0] <=> [$b['on'], $b['amount'] < 0]);
    $run = 0; foreach ($rows as &$r) { $run += $r['amount']; $r['balance'] = $run; }
    return $rows;
}
function ledger_table(array $rows): void
{
    if (!$rows) { echo '<p class="none">Nothing yet. Sales show up here once they are delivered.</p>'; return; }
    echo '<div class="scroll"><table><thead><tr><th>Date</th><th>What</th><th class="n">Amount</th><th class="n">Owed after</th></tr></thead><tbody>';
    foreach (array_reverse($rows) as $r) echo '<tr><td>', h(date('j M Y', strtotime($r['on']))), '</td><td>', $r['ref'] !== '' ? '<a href="/admin/order.php?ref=' . h($r['ref']) . '">' . h($r['what']) . '</a>' : h($r['what']), '</td><td class="n">', $r['amount'] >= 0 ? '+' . rs($r['amount']) : rs($r['amount']), '</td><td class="n"><b>', rs($r['balance']), '</b></td></tr>';
    echo '</tbody></table></div>';
}
