<?php
/* "Sell with us": makers apply to sell through the shop. Only open while Settings says so. */
require __DIR__ . '/../app/bootstrap.php';
if (setting('sellers_open') !== '1' && !me()) redirect('./');
?>
<!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Yahan bech | Pagal Hai Kya?</title>
<meta name="description" content="Leather ka saamaan banata hai? Pagal Hai Kya pe bech. Apna price, apna maal, hum customer laate hain.">
<link rel="icon" href="img/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="img/brand/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,100..800&family=Anek+Devanagari:wght@800&display=swap">
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<header id="top"></header>
<main class="desk">
  <section class="talk haldi"><p class="words" aria-live="polite"></p><canvas role="img" aria-label="A leather wallet with googly eyes, talking"></canvas></section>
  <section class="paper"><div class="policy">
<?php if (setting('sellers_open') !== '1'): ?><p class="testing">Preview. The form is switched off in Settings, so only your team can see this page.</p><?php endif ?>
    <h1>Leather banata hai? Yahan bech.</h1>
    <p>Tu maal bana, photo khinch, price rakh. Customer hum laate hain, aur wallet unse bargain karta hai. Order aaye toh tu pack karke bhej.</p>
    <ul><li>Tu apna price aur sabse kam price khud rakhta hai.</li><li>Har bikri pe Pagal Hai Kya ka <?= (int) setting('default_commission') ?>% commission. Baaki tera.</li><li>Paisa order deliver hone ke baad banta hai.</li><li>Pehle hum tujhse baat karenge, phir login milega.</li></ul>
    <form id="apply" novalidate>
      <label>Dukaan ya brand ka naam<input name="shop" maxlength="60" required aria-describedby="shop-e"><small id="shop-e"></small></label>
      <label>Tera naam<input name="name" autocomplete="name" maxlength="80" required aria-describedby="name-e"><small id="name-e"></small></label>
      <div class="pair"><label>Mobile number<input name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16" required aria-describedby="phone-e"><small id="phone-e"></small></label>
        <label>Email <span>(optional)</span><input name="email" type="email" autocomplete="email" maxlength="120" aria-describedby="email-e"><small id="email-e"></small></label></div>
      <div class="pair"><label>City<input name="city" autocomplete="address-level2" maxlength="60" required aria-describedby="city-e"><small id="city-e"></small></label>
        <label>State<select name="state" required aria-describedby="state-e"><option value="">State chun</option><?php foreach (STATES as $s): ?><option><?= h($s) ?></option><?php endforeach ?></select><small id="state-e"></small></label></div>
      <label>Kya banata hai?<textarea name="about" rows="4" maxlength="1500" required aria-describedby="about-e" placeholder="Wallet aur belt, 8 saal se. Kanpur ka leather. Instagram: ..."></textarea><small id="about-e"></small></label>
      <label class="trap" aria-hidden="true">Website<input name="site" tabindex="-1" autocomplete="off"></label>
      <p class="problem" role="alert"></p>
      <button class="btn red place">Bhej de</button>
      <p class="agree">We use these details only to get in touch about selling here.</p>
    </form>
    <p class="thanks" role="status" hidden>Mil gaya. Hum call karenge.</p>
  </div></section>
</main>
<footer id="foot"></footer>
<script type="module">
import { LINES, api } from './js/data.js'
import { mountBag } from './js/bag.js'
import { Shopkeeper } from './js/shopkeeper.js'
import { chrome } from './js/ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), form = $('#apply'), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
keeper.say(LINES.sell)
form.addEventListener('input', e => { e.target.removeAttribute('aria-invalid'); const m = $(`#${e.target.name}-e`); if (m) m.textContent = '' })
form.addEventListener('submit', async e => {
  e.preventDefault(); const b = $('.place'); b.disabled = true; $('.problem').textContent = ''
  const r = await api('apply', Object.fromEntries(new FormData(form))); b.disabled = false
  if (r.ok) { form.hidden = true; $('.thanks').hidden = false; keeper.face('happy'); keeper.say(LINES.applied); return }
  $('.problem').textContent = r.error; keeper.face('doubt'); keeper.say(LINES.wrong)
  for (const [k, m] of Object.entries(r.fields || {})) { form.elements[k]?.setAttribute('aria-invalid', 'true'); const s = $(`#${k}-e`); if (s) s.textContent = m }
})
</script>
</body>
</html>
