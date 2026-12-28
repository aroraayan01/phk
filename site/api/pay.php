<?php
/* POST, for an order that is to be paid online: {token} opens a payment, {token, check: true} asks whether the money came, {token, cod: true} changes it to cash on delivery.
   Answers {session, mode, sdk} for Cashfree's page, or {paid}. */
require __DIR__ . '/../../app/bootstrap.php';
$in = api_in();
$o = is_string($in['token'] ?? null) ? q1('SELECT * FROM orders WHERE token = ?', [$in['token']]) : null;
if (!$o || too_many('pay', 90, 60)) json_out(['error' => $o ? 'Bahut baar try kar liya. Thodi der baad aa.' : 'Order nahi mila.'], $o ? 429 : 404);
note_attempt('pay');
$again = fn() => q1('SELECT * FROM orders WHERE id = ?', [$o['id']]);
if (($in['check'] ?? false) === true) {
    if ($o['payment'] === 'online' && $o['paid_on'] === '') foreach (pay_rows($o) as $p) pay_check($p);
    json_out(['paid' => was_paid($again()), 'status' => $again()['status']]);
}
if (was_paid($o)) json_out(['paid' => true]);
if ($o['payment'] !== 'online' || $o['status'] !== 'new') json_out(['error' => 'Is order ka payment ab nahi ho sakta.'], 409);
if (($in['cod'] ?? false) === true) { $err = pay_cash($o); json_out($err ? ['error' => $err] : ['paid' => was_paid($again())], $err ? 409 : 200); }
if (!pay_online()) json_out(['error' => 'Online payment abhi band hai. WhatsApp kar.'], 409);
$r = pay_start($o); if (isset($r['error'])) json_out($r, 503);
json_out($r + ['mode' => cf_keys()['live'] ? 'production' : 'sandbox', 'sdk' => DEV && getenv('PHK_CF') ? cf_base() . '/sdk.js' : 'https://sdk.cashfree.com/js/v3/cashfree.js']);
