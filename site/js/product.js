import { SHOP, get, COLOURS, img, flat, left, colourLeft, firstPick, rs, esc, starsOf, api, arrives, noGo, sawIt, lately } from './data.js'
import { openHaggle } from './haggle.js'
import { mountBag, addToBag } from './bag.js'
import { chrome, tile, heart, watch, eyesOn } from './ui.js'
import { CATS, catOf, inCat, catTile } from './cats.js'
chrome(); mountBag()
const p = get(new URLSearchParams(location.search).get('p'))
if (!p) location.replace('./#shop')
else {
  // below the product: more from its category, otherwise other categories
  const more = () => { const same = inCat(p.cat).filter(x => x.id !== p.id); return same.length ? `<h2 class="more">Isi mein aur</h2><section class="grid" aria-label="More like this">${same.slice(0, 8).map(tile).join('')}</section>`
    : CATS.length > 1 ? `<h2 class="more">Aur dekh</h2><section class="grid" aria-label="Other categories">${CATS.filter(c => c.id !== p.cat).slice(0, 4).map(catTile).join('')}</section>` : '' }
  const was = lately().filter(id => id !== p.id).slice(0, 4); sawIt(p.id)
  const pick = firstPick(p), c0 = catOf(p.cat), help = p.sizes.length && c0?.help
  let { colour, size } = pick
  document.title = `${p.name}, ${p.what.toLowerCase()} | Pagal Hai Kya?`
  const row = (k, v) => (v ? `<div><dt>${k}</dt><dd>${esc(v)}</dd></div>` : '')
  const swatch = c => `<label class="sw ${colourLeft(p, c) ? '' : 'gone'}"><input type="radio" name="c" value="${c}" ${c === colour ? 'checked' : ''}><span style="background:${COLOURS[c][1]}"></span><em class="sr">${esc(COLOURS[c][0])}</em></label>`
  const choice = s => `<label class="sz"><input type="radio" name="s" value="${esc(s)}" ${s === size ? 'checked' : ''}><span>${esc(s)}</span></label>`
  document.querySelector('#product').innerHTML = `
<section class="pdp ${p.bg}">
  <div class="tile open"><div class="pic"><img class="${flat(p, colour)}" src="${img(p.id, colour)}" alt="${esc(p.what)}" width="900" height="1000">${eyesOn(p)}</div>${heart(p)}<div class="shots">${p.more.length ? `<button aria-label="Pehli photo" aria-pressed="true"><img src="${img(p.id, colour)}" alt=""></button>${p.more.map(([src], n) => `<button aria-label="Photo ${n + 2}" aria-pressed="false" data-src="${esc(src)}"><img src="${esc(src)}" alt="" loading="lazy"></button>`).join('')}` : ''}<button class="link big-one">Bada kar ke dekh</button></div></div>
  <div class="buy">${catOf(p.cat) ? `<a class="back" href="category.php?c=${esc(p.cat)}">${esc(catOf(p.cat).name)}, ${esc(catOf(p.cat).what.toLowerCase())}</a>` : ''}<h1>${esc(p.name)}</h1><p class="lead">${esc(p.what)}</p>${p.stars ? `<p class="rating"><a href="#said">${starsOf(p.stars)} ${p.stars} (${p.reviews})</a></p>` : ''}${p.by ? `<p class="by">Banane wala: ${esc(p.by)}</p>` : ''}<p class="quote">${esc(p.says)}</p><p class="big">${rs(p.price)}</p>
    <fieldset><legend>Colour: <span class="cn">${esc(COLOURS[colour][0])}</span></legend>${p.colours.map(swatch).join('')}</fieldset>
    ${p.sizes.length ? `<fieldset><legend>Size</legend>${p.sizes.map(choice).join('')}</fieldset>` : ''}${help ? `<details class="fit"><summary>Kaunsa size lun?</summary><p>${esc(help).replace(/\n/g, '<br>')}</p></details>` : ''}
    <div class="acts"><button class="btn red hag">Bargain kar</button><button class="btn full">Poora ${rs(p.price)} dunga</button></div>
    <form class="tell" hidden novalidate><label>Khatam ho gaya. Wapas aate hi email karun?<input name="email" type="email" autocomplete="email" maxlength="120" placeholder="Email" required></label><button class="btn red">Bata dena</button><p class="problem" role="alert"></p></form>
    ${arrives() || SHOP.noPins?.length ? `<div class="reach"><label>Pincode<input name="pin" inputmode="numeric" maxlength="6" autocomplete="postal-code" placeholder="110001"></label><p role="status"></p></div>` : ''}
    <dl>${row('Material', 'Pure leather')}${row('Size', p.size)}${row('Fits', p.fits)}${row('Bana kahan', p.origin)}${row('Care', 'Sukhe kapde se ponch. Baarish se bacha.')}</dl>
    <p><a class="link ask" href="help.php?p=${p.id}">Iske baare mein kuch poochna hai?</a></p>
  </div>
</section>
${p.reviews ? '<section id="said" class="said"><h2>Logon ne kya bola</h2><ul></ul></section>' : ''}
${more()}${was.length ? `<h2 class="more">Abhi abhi dekha</h2><section class="grid" aria-label="Recently seen">${was.map(id => tile(get(id))).join('')}</section>` : ''}
<dialog class="zoom" aria-label="Badi photo"><img alt="${esc(p.what)}"><button class="btn x">Band kar</button></dialog>`
  const $ = s => document.querySelector(s), pic = $('.pdp img'), each = (s, f) => document.querySelectorAll(s).forEach(r => r.addEventListener('change', () => { f(r.value); state() }))
  function state() {
    const f = $('.tell'), tb = f.querySelector('button'); if (f.dataset.for !== colour + size) { tb.disabled = false; tb.textContent = 'Bata dena' }
    const gone = left(p, colour, size) < 1
    $('.hag').disabled = $('.full').disabled = gone; $('.hag').textContent = gone ? 'Khatam ho gaya' : 'Bargain kar'; $('.pdp .acts').hidden = gone; $('.tell').hidden = !gone; if ($('.reach')) $('.reach').hidden = gone
    document.querySelectorAll('[name=s]').forEach(r => r.parentNode.classList.toggle('gone', left(p, colour, r.value) < 1))
  }
  each('[name=c]', v => { colour = v; main(); $('.cn').textContent = COLOURS[v][0] })
  each('[name=s]', v => { size = v })
  $('.hag').onclick = () => openHaggle(p, colour, size)
  $('.full').onclick = () => addToBag({ id: p.id, colour, size, price: p.price, until: null })
  // photos: the first is the chosen colour, with its eyes; the others show as they are
  const shots = [...document.querySelectorAll('.shots button[aria-pressed]')], one = $('.pdp .pic'), zoom = $('.zoom')
  function main(b = shots[0]) {
    const src = b?.dataset.src; pic.src = src || img(p.id, colour); pic.className = src ? 'photo' : flat(p, colour); one.classList.toggle('bare', !!src)
    if (shots[0]) shots[0].firstChild.src = img(p.id, colour); shots.forEach(x => x.setAttribute('aria-pressed', x === (b || shots[0])))
  }
  shots.forEach(b => (b.onclick = () => main(b)))
  $('.big-one').onclick = () => { zoom.firstChild.src = pic.src; zoom.classList.remove('in'); zoom.showModal() }
  zoom.addEventListener('click', e => { if (e.target.closest('.x') || e.target === zoom) return zoom.close(); const r = zoom.firstChild.getBoundingClientRect(); if (!zoom.classList.contains('in')) zoom.firstChild.style.transformOrigin = `${(e.clientX - r.left) / r.width * 100}% ${(e.clientY - r.top) / r.height * 100}%`; zoom.classList.toggle('in') })
  $('.tell').addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target, b = f.querySelector('button'); b.disabled = true
    const r = await api('alert', { id: p.id, colour, size: size || '', email: f.elements.email.value }); b.disabled = false
    f.querySelector('.problem').textContent = r.ok ? '' : r.error; if (r.ok) { b.textContent = 'Theek hai, bataunga'; b.disabled = true; f.dataset.for = colour + size }
  })
  const reach = $('.reach')
  if (reach) {
    const box = reach.querySelector('input'), out = reach.querySelector('p')
    const check = () => { const pin = box.value.trim(); out.textContent = !/^[1-9]\d{5}$/.test(pin) ? (arrives() ? `Aaj order kar, ${arrives()} mil jayega.` : '') : noGo(pin) ? 'Yahan abhi nahi pahunchte. Doosra pincode?' : `Haan, yahan aate hain.${arrives() ? ` Aaj order kar, ${arrives()}.` : ''}` }
    try { box.value = JSON.parse(localStorage.getItem('phk.me.v1'))?.pincode || '' } catch {}
    box.addEventListener('input', check); check()
  }
  state(); watch()
  if (p.reviews) fetch(`api/review.php?p=${p.id}`).then(r => r.json()).then(d => {
    $('#said ul').innerHTML = d.reviews.map(r => `<li>${starsOf(r.stars)}${r.text ? `<p>${esc(r.text)}</p>` : ''}<small>${esc(r.name)}${r.city ? ', ' + esc(r.city) : ''}, ${esc(r.at)}</small>${r.reply ? `<p class="reply"><b>Dukaan:</b> ${esc(r.reply)}</p>` : ''}</li>`).join('')
  }).catch(() => $('#said').remove())
}
