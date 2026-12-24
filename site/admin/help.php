<?php
/* What customers asked for help with. Every request has a number; answers go to their page and, if they gave an address, by email. */
require __DIR__ . '/../../app/admin.php';
$u = admin('orders'); if (seller_of($u)) redirect('/admin/orders.php');
const ASKED = ['open' => 'To answer', 'answered' => 'Answered', 'closed' => 'Closed'];
$t = get('id') !== '' ? q1('SELECT * FROM tickets WHERE id = ?', [(int) get('id')]) : null;
if (get('id') !== '' && !$t) { flash('That request was not found.', 'bad'); redirect('/admin/help.php'); }
if (is_post() && $t) {
    $text = trim(mb_substr(post('text'), 0, 2000)); $here = '/admin/help.php?id=' . $t['id'];
    if (post('do') === 'answer' && $text !== '') {
        q('INSERT INTO ticket_msgs (ticket_id, by_who, text) VALUES (?, ?, ?)', [$t['id'], $u['name'], $text]);
        q("UPDATE tickets SET status = ?, last_at = datetime('now') WHERE id = ?", [post('close') === '1' ? 'closed' : 'answered', $t['id']]);
        send_mail($t['email'], "{$t['ref']}: jawab aa gaya", "{$t['name']},\n\n$text\n\nAur kuch poochna ho toh yahan likh: https://pagalhaikya.com/help.php?h={$t['token']}\n\nPagal Hai Kya?\n");
        log_act($u, "Answered {$t['ref']}", $here); flash($t['email'] !== '' ? 'Sent. They also get it by email.' : 'Saved on their page. They gave no email, so send it on WhatsApp too.');
    } elseif (post('do') === 'close' || post('do') === 'open') { q('UPDATE tickets SET status = ? WHERE id = ?', [post('do') === 'close' ? 'closed' : 'open', $t['id']]); flash(post('do') === 'close' ? 'Closed.' : 'Opened again.'); }
    redirect($here);
}
// the law asks for a first answer to a complaint within 48 hours
$age = function (array $t): string { if ($t['status'] !== 'open') return ''; $h = (int) floor((time() - strtotime($t['last_at'] . ' UTC')) / 3600); return $h < 1 ? 'just now' : ($h < 48 ? "waiting $h " . ($h === 1 ? 'hour' : 'hours') : '<b class="bad">waiting ' . intdiv($h, 24) . ' days</b>'); };
if ($t): $msgs = q('SELECT * FROM ticket_msgs WHERE ticket_id = ? ORDER BY id', [$t['id']])->fetchAll();
head($t['ref'], 'help', $u); ?>
<div class="top"><h1><?= h($t['ref']) ?> <span class="pill <?= ['open' => 'new', 'answered' => 'shipped', 'closed' => 'delivered'][$t['status']] ?>"><?= ASKED[$t['status']] ?></span></h1><a class="btn" href="/admin/help.php">All requests</a></div>
<p><?= h(TOPICS_EN[$t['topic']] ?? $t['topic']) ?><?= $t['order_ref'] !== '' ? ', order <a class="go" href="/admin/order.php?ref=' . h($t['order_ref']) . '">' . h($t['order_ref']) . '</a>' : '' ?><?= $t['test'] ? ' <span class="pill test">Test</span>' : '' ?></p>
<div class="cols"><section>
  <div class="card"><ul class="log talk"><?php foreach ($msgs as $m): ?><li class="<?= $m['by_who'] === '' ? '' : 'us' ?>"><b><?= h($m['by_who'] === '' ? $t['name'] : $m['by_who']) ?></b> <small><?= when($m['at']) ?></small><br><?= nl2br(h($m['text'])) ?></li><?php endforeach ?></ul></div>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="answer"><label class="f"><span>Your answer</span><textarea name="text" rows="5" maxlength="2000" required></textarea></label>
    <label class="check"><input type="checkbox" name="close" value="1"> This settles it, close the request</label><button class="btn red">Send answer</button></form>
</section><aside>
  <div class="card"><h2><?= h($t['name']) ?></h2><p><?= h($t['phone']) ?><?= $t['email'] !== '' ? '<br>' . h($t['email']) : '<br><small>No email given</small>' ?><br><small>Asked <?= when($t['at']) ?></small></p>
    <p class="row"><a class="btn" href="tel:+91<?= h($t['phone']) ?>">Call</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/91<?= h($t['phone']) ?>?text=<?= rawurlencode("Hi {$t['name']}, Pagal Hai Kya se. Teri request {$t['ref']} ke baare mein.") ?>">WhatsApp</a></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="<?= $t['status'] === 'closed' ? 'open' : 'close' ?>"><button class="link"><?= $t['status'] === 'closed' ? 'Open it again' : 'Close without an answer' ?></button></form></div>
</aside></div>
<?php foot(); exit; endif;
$show = isset(ASKED[get('show')]) ? get('show') : 'open'; $find = clip(get('q'), 60); $page = max(1, (int) get('page', '1')); $per = 40;
$counts = q('SELECT status, COUNT(*) FROM tickets GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$where = $find !== '' ? 'ref = ? OR order_ref = ? OR phone = ? OR name LIKE ? ESCAPE \'\\\'' : 'status = ?'; $args = $find !== '' ? [strtoupper($find), strtoupper($find), mobile($find) ?: '-', '%' . addcslashes($find, '%_\\') . '%'] : [$show];
$rows = q("SELECT t.*, (SELECT text FROM ticket_msgs WHERE ticket_id = t.id ORDER BY id DESC LIMIT 1) last FROM tickets t WHERE $where ORDER BY " . ($show === 'open' ? 'last_at' : 'last_at DESC') . " LIMIT $per OFFSET " . ($page - 1) * $per, $args)->fetchAll();
$all = (int) qv("SELECT COUNT(*) FROM tickets WHERE $where", $args);
head('Help', 'help', $u); ?>
<div class="top"><h1>Help requests</h1><form class="row"><input name="q" value="<?= h($find) ?>" placeholder="Number, order, phone or name" aria-label="Find a request"><button class="btn">Find</button></form></div>
<nav class="tabs"><?php foreach (ASKED as $k => $label): ?><a href="?show=<?= $k ?>"<?= $find === '' && $show === $k ? ' aria-current="page"' : '' ?>><?= $label ?> <i><?= (int) ($counts[$k] ?? 0) ?></i></a><?php endforeach ?></nav>
<?php if (!$rows): ?><p class="none"><?= $find !== '' ? 'Nothing matches that.' : ($show === 'open' ? 'Nobody is waiting for an answer.' : 'Nothing here yet.') ?></p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Request</th><th>Customer</th><th>About</th><th>Last message</th></tr></thead><tbody><?php foreach ($rows as $r): ?>
<tr><td><a class="go" href="?id=<?= $r['id'] ?>"><?= h($r['ref']) ?></a><?= $r['test'] ? ' <span class="pill test">Test</span>' : '' ?><br><small><?= $age($r) ?: ASKED[$r['status']] ?></small></td><td><?= h($r['name']) ?><br><small><?= h($r['phone']) ?></small></td><td><?= h(TOPICS_EN[$r['topic']] ?? $r['topic']) ?><?= $r['order_ref'] !== '' ? '<br><small>' . h($r['order_ref']) . '</small>' : '' ?></td><td><?= h(clip((string) $r['last'], 110)) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php if ($all > $per): ?><p class="pages"><?php for ($i = 1; $i <= ceil($all / $per); $i++): ?><a <?= $i === $page ? 'aria-current="page"' : '' ?> href="?<?= h(http_build_query(array_filter(['show' => $show, 'q' => $find, 'page' => $i]))) ?>"><?= $i ?></a> <?php endfor ?></p><?php endif; endif;
foot();
