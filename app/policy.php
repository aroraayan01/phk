<?php
/* The five policy pages. $page is set by site/<page>.php. Facts come from Admin > Settings.
   Customers see nothing until the pages are complete and switched on; the team sees a preview with the gaps marked.
   Keep every promise here true: if the shop starts doing something new with people's data, change the privacy page. */
require __DIR__ . '/bootstrap.php';

$live = policies_live();
if (!$live && !me()) { http_response_code(404); header('Content-Type: text/html; charset=utf-8'); exit('<!doctype html><meta name="viewport" content="width=device-width"><title>Not here yet</title><p style="font:700 20px sans-serif;padding:40px">Yeh page abhi taiyaar nahi hai. <a href="./">Dukaan pe wapas</a></p>'); }
header('Cache-Control: no-store');

$v = fn(string $k, string $label) => setting($k) !== '' ? h(setting($k)) : "<mark>$label</mark>";
$shop = $v('business_name', 'Business name'); $address = setting('business_address') !== '' ? nl2br(h(setting('business_address'))) : '<mark>Address</mark>';
$phone = setting('support_phone'); $email = setting('support_email');
$wa = $phone !== '' ? '<a href="https://wa.me/91' . h($phone) . '">+91 ' . h($phone) . '</a>' : '<mark>WhatsApp number</mark>';
$mail = $email !== '' ? '<a href="mailto:' . h($email) . '">' . h($email) . '</a>' : '<mark>Support email</mark>';
$days = (int) setting('return_days'); $refund = max(1, (int) setting('refund_days')); $report = $days ?: 7; $fee = (int) setting('delivery_fee'); $over = (int) setting('free_over'); $online = pay_online();
$d = fn(int $n, string $unit = 'day') => $n . ' ' . $unit . ($n === 1 ? '' : 's');
$officer = $v('grievance_name', 'Grievance officer'); $role = h(setting('grievance_role') ?: 'Grievance Officer');
$names = ['returns' => 'Returns and refunds', 'shipping' => 'Shipping', 'privacy' => 'Privacy', 'terms' => 'Terms', 'contact' => 'Contact'];
?>
<!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $names[$page] ?> | Pagal Hai Kya?</title>
<?= $live ? '' : '<meta name="robots" content="noindex">' ?>

<link rel="icon" href="img/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="img/brand/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&family=Anek+Devanagari:wght@800&display=swap">
<link rel="stylesheet" href="css/style.css">
</head>
<body data-page="<?= $page ?>">
<header id="top"></header>
<main class="desk">
  <section class="talk sky"><p class="words" aria-hidden="true"></p><canvas role="img" aria-label="A leather wallet with googly eyes, talking"></canvas></section>
  <section class="paper"><div class="policy">
<?php if (!$live): ?><p class="testing">Preview. Only your team can see this page. <?= policy_gaps() ? 'Yellow parts still need filling in.' : '' ?> <a href="/admin/settings.php#policies">Settings</a></p><?php endif ?>
<h1><?= $names[$page] ?></h1>
<nav class="others" aria-label="Policies"><?php foreach ($names as $k => $t): ?><a href="<?= $k ?>.php" <?= $k === $page ? 'aria-current="page"' : '' ?>><?= $t ?></a><?php endforeach ?></nav>

<?php if ($page === 'returns'): ?>
<h2>Cancel before it ships</h2>
<p>Open <a href="order.html">your order page</a> and press "Order cancel kar". It costs nothing. Once the order has shipped, the button goes away and the steps below apply.</p>
<h2>Damaged, faulty or wrong item</h2>
<p>Tell us within <?= $d($report) ?> of delivery and send a photo. We pay for the return courier and give you a replacement or a full refund. If everything in the order was damaged or wrong, that includes the delivery and gift packing charges you paid.</p>
<h2>Changed your mind</h2>
<?php if ($days): ?>
<p>You can return an item within <?= $d($days) ?> of delivery. This covers bargained prices too.</p>
<ul><li>It must be unused, with its original packing.</li><li><?= setting('return_courier') === 'us' ? 'We pay for the return courier.' : 'You pay for the return courier.' ?></li><?= $fee ? '<li>The delivery charge you paid on the order is not refunded.</li>' : '' ?><li>If it was a gift, the gift packing charge is not refunded.</li></ul>
<?php else: ?><p>We do not take items back for a change of mind. Please check the size and colour before you order.</p><?php endif ?>
<h2>How to return something</h2>
<p>Open <a href="order.html">your order page</a> and press "Return ya badalna hai?". You can choose which items to send back, and whether you want the money or another colour or size of the same thing. Or message <?= $wa ?> or write to <?= $mail ?> with your order number and the reason. We will tell you where to send it or arrange a pickup. Please don't send anything back before you hear from us.</p>
<h2>Exchanges</h2>
<p>An exchange costs the same as what you bought, even if you bargained. We send the new one after the old one reaches us. If that colour or size has sold out by then, you get your money back.</p>
<h2>When you get the money</h2>
<p>We check the item when it reaches us and send the refund within <?= $d($refund, 'working day') ?> of that. <?= $online ? 'If you paid online, it goes back to the UPI, card or bank account you paid from, which can take the bank another 5 to 7 working days to show. If you paid in cash, we' : 'We' ?> refund by UPI or bank transfer to an account you choose. For a gift, the money goes back to the person who bought it. Your order page shows the date we promised and, once it is sent, the amount and the reference.</p>

<?php elseif ($page === 'shipping'): ?>
<h2>Where we deliver</h2>
<p>We deliver within India.<?= setting('blocked_pins') !== '' ? ' A few pincodes are not covered yet. Checkout tells you if yours is one of them.' : '' ?></p>
<h2>What it costs</h2>
<p><?= !$fee ? 'Delivery is free.' : 'Delivery costs ' . rs($fee) . ' an order.' . ($over ? ' It is free when your items come to ' . rs($over) . ' or more.' : '') ?> The total at checkout is the total you pay.</p>
<h2>How long it takes</h2>
<p>Orders usually arrive within <?= $v('delivery_days', 'Delivery time') ?> working days. If yours is going to be late, we will message you.</p>
<h2>Tracking</h2>
<p>When your order ships, the courier name and tracking number appear on <a href="order.html">your order page</a>, with the day it should arrive. You need your order number and mobile number to open it. If you gave your email, you can also see all your orders in <a href="account.html">your account</a>.</p>
<?php if ($online): ?><h2>Paying online</h2>
<p>You can pay by UPI, card or net banking on a page run by Cashfree Payments. We keep your order for <?= PAY_MINUTES ?> minutes while you pay. If the money doesn't arrive, the order is cancelled. If your bank took the money anyway, it goes back to you.</p>
<?php endif ?><h2>Cash on delivery</h2>
<p>Pay the courier in cash when the parcel arrives. If nobody is home or the courier can't reach you, the parcel comes back to us and we cancel the order.</p>
<h2>Gifts</h2>
<p>You can send an order to somebody else as a gift.<?= ($gf = (int) setting('gift_fee')) ? ' Gift packing costs ' . rs($gf) . ' an order.' : '' ?> We don't tell them what is coming or show the price in the parcel, and your message goes on a card. You pay <?= $online ? 'online' : 'by UPI' ?> before we pack it, so the courier collects nothing from them. The courier may call or message them to deliver it.</p>
<h2>Parcel looks damaged?</h2>
<p>Take photos before you open it and <a href="returns.php">tell us</a>.</p>

<?php elseif ($page === 'privacy'): ?>
<p><?= $shop ?> runs this shop and is responsible for the information you give us here.</p>
<h2>What we collect</h2>
<ul><li><b>When you order:</b> your name, mobile number, delivery address, what you bought and, if you add it, your email.</li>
<li><b>If you send a gift:</b> the name, mobile number and address of the person who gets it, and the message for the card. We use them only to deliver the gift and handle a return.</li>
<li><b>If you join the opening list:</b> your mobile number and what is in your bag. We use it once, to tell you the shop is open, then delete the list.</li>
<li><b>If you ask to return something:</b> the reason, and the UPI ID you give us for the refund.</li>
<li><b>If you ask for help:</b> your name, mobile number, email if you add it, and what you write to us.</li>
<li><b>If you ask to hear when something is back in stock:</b> your email address. We write once, then delete it. If it does not come back, we delete it after 180 days.</li>
<li><b>If you open your account:</b> your email address, to send you a code and show the orders placed with it. There is no password.</li>
<li><b>If you review something you bought:</b> your stars and your words. We show them on the product page with your first name and city.</li>
<li><b>Automatically:</b> your internet (IP) address, which we save with your order and use to block misuse.</li>
<li><b>While you look around:</b> a random number your browser keeps, the page you are on, which products you open, how much is in your bag, the site you came from, the kind of device, and your IP address. We use it to count visitors, see which products people like and spot misuse. We do not put your name with it. We delete the IP address after <?= IP_DAYS ?> days and the rest after <?= VISIT_DAYS ?> days.</li></ul>
<p><?= $online ? 'If you pay online, you do it on a page run by Cashfree Payments. We never see your card number, UPI PIN or bank password. Cashfree tells us that the money came, how it was paid and the bank reference.' : 'We do not ask for card details. Orders are paid in cash, and gifts by UPI.' ?></p>
<h2>Why we use it</h2>
<p>To deliver your order, talk to you about it, handle returns, stop fake orders and keep the records the law asks for. We do not sell your information or use it for ads.</p>
<h2>Who else sees it</h2>
<ul><li>The courier gets your name, address and phone number, so they can deliver.</li>
<li>Some products are made and shipped by other makers who sell here. Their name is on the product page, next to "Banane wala". If you buy one, that maker gets your name, address, phone number and order, so they can send it, and nothing else.</li>
<?= $online ? '<li>If you pay online, Cashfree Payments gets your name, mobile number, email if you gave it, and the amount. <a href="https://www.cashfree.com/privacypolicy" target="_blank" rel="noopener">Its own privacy policy</a> applies there.</li>' : '' ?>
<li>The company that hosts our website stores the data for us.</li>
<li>Our letters (fonts) load from Google, so Google sees your IP address when a page opens.</li>
<li>If you message us on WhatsApp, WhatsApp's own privacy policy applies.</li>
<li>Government bodies, when the law requires it.</li></ul>
<h2>What stays on your phone or computer</h2>
<p>Your bag, your bargains, the address from your last order, links to the orders you placed from this device, the things you liked or opened last and the random visit number are saved in your own browser. If you open your account, a cookie keeps you signed in for up to <?= LOGIN_DAYS ?> days. Clear your browser data for this site to remove them. We do not use advertising or tracking cookies.</p>
<h2>How long we keep it</h2>
<p>We keep order records for as long as Indian tax law requires, then delete them.</p>
<h2>Your choices</h2>
<p>You can ask to see the information we hold about you, correct it, or have it deleted. If the law makes us keep an order record, we will tell you. Write to <?= $mail ?>. If you are not happy with the answer, contact our <a href="contact.php">grievance officer</a>.</p>

<?php elseif ($page === 'terms'): ?>
<p>This shop is run by <?= $shop ?>. When you place an order, you agree to these terms.</p>
<h2>Ordering</h2>
<ul><li>You must be 18 or older. If you are younger, ask a parent to order.</li><li>Give a correct name, address and mobile number.</li>
<li>We may cancel an order if the item is out of stock, the price was an obvious mistake, we can't reach you, or the order looks fake. If you have already paid, you get all of it back.</li></ul>
<h2>Prices</h2>
<p>Prices are in rupees and include all taxes. Any delivery charge is shown before you order.<?= $online ? ' You can pay online, or in cash when it arrives.' : '' ?></p>
<h2>Bargaining</h2>
<ul><li>You get three offers for each product. After that, the wallet gives its last price.</li><li>An agreed price lasts 30 minutes. If it runs out before you order, the normal price comes back.</li><li>Nobody has to bargain. You can always pay the normal price.</li></ul>
<h2>Mummy wala bill</h2>
<p>It is a joke. It is not an invoice, and the prices on it are not real. The total at checkout is the only one that counts.</p>
<h2>The products</h2>
<p>Leather is a natural material, so colour and grain differ a little from piece to piece and from the photos. The <a href="returns.php">returns policy</a> covers anything damaged, faulty or wrong.</p>
<h2>If something goes wrong</h2>
<p>Talk to us first through the <a href="contact.php">contact page</a>. Indian law applies to these terms, and nothing here takes away your rights under the Consumer Protection Act, 2019.</p>

<?php else: ?>
<p>The quickest way is the <a href="help.php">help page</a>. Your request gets a number and we answer there. For anything about an order, send us your order number and we can find it faster.</p>
<dl><div><dt>WhatsApp</dt><dd><?= $wa ?></dd></div><div><dt>Email</dt><dd><?= $mail ?></dd></div><div><dt>Business</dt><dd><?= $shop ?></dd></div><div><dt>Address</dt><dd><?= $address ?></dd></div><?= setting('gstin') !== '' ? '<div><dt>GSTIN</dt><dd>' . h(setting('gstin')) . '</dd></div>' : '' ?></dl>
<h2>Complaints</h2>
<p>If we haven't sorted out your problem, write to our grievance officer with your order number, or choose "Shikayat" on the <a href="help.php">help page</a> to get a complaint number. You will get a reply confirming your complaint within 48 hours, and we will resolve it within one month.</p>
<dl><div><dt>Name</dt><dd><?= $officer ?></dd></div><div><dt>Title</dt><dd><?= $role ?></dd></div><div><dt>Email</dt><dd><?= $mail ?></dd></div><div><dt>Phone</dt><dd><?= $wa ?></dd></div></dl>
<?php endif ?>
  </div></section>
</main>
<footer id="foot"></footer>
<script type="module" src="js/policy.js"></script>
</body>
</html>
