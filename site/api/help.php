<?php
/* POST: a customer asks for help. Every request gets a number, and a page where both sides can write.
   {topic, text, name, phone, email, order} or {topic, text, orderToken} starts one. {token} reads it, {token, text} answers, {token, close: true} closes it. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in(); $s = fn(string $k, int $max = 120) => clip(is_string($in[$k] ?? null) ? $in[$k] : '', $max);
$text = trim(mb_substr(is_string($in['text'] ?? null) ? $in['text'] : '', 0, 2000));
if (too_many('track', 12, 15) || too_many('help', 12, 60)) json_out(['error' => 'Bahut baar try kar liya. Thodi der baad aa.'], 429);
$admin = fn(array $t) => "https://pagalhaikya.com/admin/help.php?id={$t['id']}";
if ($s('token') !== '') {
    $t = q1('SELECT * FROM tickets WHERE token = ?', [$s('token')]);
    if (!$t) { note_attempt('track'); json_out(['error' => 'Yeh request nahi mili.'], 404); }
    if (($in['close'] ?? false) === true) { q("UPDATE tickets SET status = 'closed', last_at = datetime('now') WHERE id = ?", [$t['id']]); $t['status'] = 'closed'; }
    elseif ($text !== '') {
        q('INSERT INTO ticket_msgs (ticket_id, text) VALUES (?, ?)', [$t['id'], $text]); q("UPDATE tickets SET status = 'open', last_at = datetime('now') WHERE id = ?", [$t['id']]); $t['status'] = 'open'; note_attempt('help');
        send_mail(setting('notify_email'), "{$t['ref']}: {$t['name']} wrote again", "$text\n\n{$admin($t)}\n");
    }
    json_out(['ref' => $t['ref'], 'token' => $t['token'], 'topic' => TOPICS[$t['topic']] ?? '', 'order' => $t['order_ref'], 'status' => $t['status'], 'at' => when($t['at']),
        'msgs' => array_map(fn($m) => ['me' => $m['by_who'] === '', 'text' => $m['text'], 'at' => when($m['at'], 'j M, g:i a')], q('SELECT * FROM ticket_msgs WHERE ticket_id = ? ORDER BY id', [$t['id']])->fetchAll())]);
}
$o = $s('orderToken') !== '' ? q1('SELECT * FROM orders WHERE token = ?', [$s('orderToken')]) : null;
$name = $o ? $o['name'] : $s('name', 80); $phone = $o ? $o['phone'] : mobile($s('phone', 20)); $email = $s('email') ?: ($o['email'] ?? ''); $bad = [];
if (!isset(TOPICS[$s('topic')])) $bad['topic'] = 'Kis baare mein hai, chun.';
if (mb_strlen($text) < 5) $bad['text'] = 'Thoda aur bata.';
if (mb_strlen($name) < 2) $bad['name'] = 'Naam toh bata.';
if ($phone === '') $bad['phone'] = '10 digit ka mobile number daal.';
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $bad['email'] = 'Yeh email sahi nahi lag raha.';
if ($bad) json_out(['error' => 'Kuch galat hai. Laal wale dekh.', 'fields' => $bad], 422);
$ref = $o['ref'] ?? ''; if (!$o && $s('order') !== '') { $ref = strtoupper($s('order', 20)); if (!str_starts_with($ref, 'PHK-')) $ref = "PHK-$ref"; $ref = (string) (qv('SELECT ref FROM orders WHERE ref = ? AND phone = ?', [$ref, $phone]) ?: ''); }   // only linked when the phone matches
$t = transact(function () use ($s, $name, $phone, $email, $ref, $text, $o) {
    do { $no = 'H-'; for ($i = 0; $i < 5; $i++) $no .= 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)]; } while (qv('SELECT 1 FROM tickets WHERE ref = ?', [$no]));
    q('INSERT INTO tickets (ref, token, order_ref, topic, name, phone, email, test) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$no, bin2hex(random_bytes(16)), $ref, $s('topic'), $name, $phone, $email, (int) ($o['test'] ?? 0)]); $id = (int) db()->lastInsertId();
    q('INSERT INTO ticket_msgs (ticket_id, text) VALUES (?, ?)', [$id, $text]); return q1('SELECT * FROM tickets WHERE id = ?', [$id]);
});
note_attempt('help');
send_mail(setting('notify_email'), "{$t['ref']}: " . TOPICS_EN[$t['topic']] . ($ref !== '' ? ", $ref" : ''), "$name, $phone\n\n$text\n\nAnswer within 48 hours: {$admin($t)}\n");
send_mail($email, "Teri baat mil gayi, {$t['ref']}", "$name, teri request ka number {$t['ref']} hai. 48 ghante mein jawab denge.\n\nYahan dekh ya aur likh: https://pagalhaikya.com/help.php?h={$t['token']}\n\nPagal Hai Kya?\n");
json_out(['ref' => $t['ref'], 'token' => $t['token']]);
