<?php
/* Help: the questions everyone asks, and a form that gives every request a number. js/help.js shows the conversation. Facts come from Admin > Settings. */
require __DIR__ . '/../app/bootstrap.php';
$days = delivery_days(); $back = (int) setting('return_days'); $fee = (int) setting('delivery_fee'); $over = (int) setting('free_over'); $live = policies_live(); $phone = setting('support_phone');
$n = fn(int $x) => $x . ' din';
$faq = [
    'Mera order kahan hai?' => '<a href="order.html">Order page</a> khol. Order number aur mobile number daal. Har step wahan dikhta hai, aur courier ka link bhi.',
    'Order cancel karna hai' => 'Jab tak nikla nahi hai, order page pe "Order cancel kar" dabaa. Free hai. Nikal gaya toh button nahi dikhega.',
    'Address galat daal diya' => 'Nikalne se pehle bata de, hum theek kar denge. Neeche likh.',
    'Paise kaise dene hain?' => 'Cash on delivery. Parcel aaye, tab courier wale ko cash de. Pehle kuch nahi dena. Bas gift ke paise pehle aate hain.' . (pay_online() ? ' Chahe toh online bhi de sakta hai: UPI, card ya net banking.' : ''),
    'Gift bhejna hai' => 'Checkout pe "Gift hai?" dabaa.' . ((int) setting('gift_fee') ? ' ' . rs((int) setting('gift_fee')) . ' extra.' : '') . ' Unka naam, number aur address de. Hum unhe pehle se kuch nahi batayenge, aur packet mein price nahi hoga. Paise tu pehle dega, ' . (pay_online() ? 'online' : 'UPI se') . ', taaki unse koi cash na maange.',
    'Bargain ka price kab tak hai?' => '30 minute. Uske baad thaile mein asli price wapas aa jata hai.',
];
if ($days) $faq = array_slice($faq, 0, 1) + ['Kitne din mein aayega?' => ($days[0] === $days[1] ? "Lagbhag {$days[0]}" : "{$days[0]} se {$days[1]}") . ' working days. ' . ($fee ? 'Delivery ' . rs($fee) . ($over ? ', aur ' . rs($over) . ' se upar free.' : '.') : 'Delivery free hai.')] + $faq;
if ($live) $faq += ['Return ya exchange kaise karun?' => 'Order page pe "Return ya badalna hai?" dabaa. Paise wapas le, ya doosra colour ya size. ' . ($back ? 'Milne ke ' . $n($back) . ' ke andar.' : 'Toota ya galat maal ho toh 7 din ke andar.') . ' <a href="returns.php">Poore niyam</a>',
    'Refund kab aayega?' => 'Maal humein milne ke ' . max(1, (int) setting('refund_days')) . ' working days mein, tere UPI pe. Order page pe tareekh dikhti hai.'];
?>
<!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Madad | Pagal Hai Kya?</title>
<meta name="description" content="Order, delivery, return ya refund ka sawaal? Yahan jawab hai, ya humein likh.">
<meta name="referrer" content="same-origin">
<link rel="icon" href="img/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="img/brand/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&family=Anek+Devanagari:wght@800&display=swap">
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<header id="top"></header>
<main class="desk">
  <section class="talk sky"><p class="words" aria-live="polite"></p><canvas role="img" aria-label="A leather wallet with googly eyes, talking"></canvas></section>
  <section class="paper">
    <div id="chat" hidden></div>
    <div id="ask">
      <h1>Kya hua?</h1>
      <div class="faq"><?php foreach ($faq as $q => $a): ?><details><summary><?= h($q) ?></summary><p><?= $a ?></p></details><?php endforeach ?></div>
      <form id="help" novalidate>
        <h2>Jawab nahi mila? Likh de.</h2>
        <p class="about" hidden></p>
        <label>Kis baare mein?<select name="topic" aria-describedby="topic-e"><?php foreach (TOPICS as $k => $t): ?><option value="<?= $k ?>"><?= h($t) ?></option><?php endforeach ?></select><small id="topic-e"></small></label>
        <label>Kya hua, bata<textarea name="text" rows="4" maxlength="2000" required aria-describedby="text-e"></textarea><small id="text-e"></small></label>
        <div class="who">
          <label>Naam<input name="name" autocomplete="name" maxlength="80" required aria-describedby="name-e"><small id="name-e"></small></label>
          <label>Mobile number<input name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16" required aria-describedby="phone-e"><small id="phone-e"></small></label>
          <label>Order number <span>(agar hai)</span><input name="order" placeholder="PHK-" autocapitalize="characters" autocomplete="off" maxlength="20"></label>
        </div>
        <label>Email <span>(optional, jawab yahan bhi aayega)</span><input name="email" type="email" autocomplete="email" maxlength="120" aria-describedby="email-e"><small id="email-e"></small></label>
        <p class="problem" role="alert"></p>
        <button class="btn red place">Bhej de</button>
        <p class="agree">48 ghante mein jawab denge.<?= $phone !== '' ? ' Jaldi hai? <a href="https://wa.me/91' . h($phone) . '">WhatsApp kar</a>.' : '' ?><?= $live ? ' <a href="privacy.php">Privacy</a>' : '' ?></p>
      </form>
    </div>
  </section>
</main>
<footer id="foot"></footer>
<script type="module" src="js/help.js"></script>
</body>
</html>
