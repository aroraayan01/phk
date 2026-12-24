import { get, PRODUCTS, COLOURS, img, flat, left, colourLeft, firstPick, rs, esc, starsOf } from './data.js'
import { openHaggle } from './haggle.js'
import { mountBag, addToBag } from './bag.js'
import { chrome, tile, watch, eyesOn } from './ui.js'
import { CATS, catOf, inCat, catTile } from './cats.js'
chrome(); mountBag()
const p = get(new URLSearchParams(location.search).get('p'))
if (!p) location.replace('./#shop')
else {
  // below the product: more from its category, otherwise other categories
  const more = () => { const same = inCat(p.cat).filter(x => x.id !== p.id); return same.length ? `<h2 class="more">Isi mein aur</h2><section class="grid" aria-label="More like this">${same.slice(0, 8).map(tile).join('')}</section>`
    : CATS.length > 1 ? `<h2 class="more">Aur dekh</h2><section class="grid" aria-label="Other categories">${CATS.filter(c => c.id !== p.cat).slice(0, 4).map(catTile).join('')}</section>` : '' }
  const pick = firstPick(p)
  let { colour, size } = pick
  document.title = `${p.name}, ${p.what.toLowerCase()} | Pagal Hai Kya?`
  const row = (k, v) => (v ? `<div><dt>${k}</dt><dd>${esc(v)}</dd></div>` : '')
  const swatch = c => `<label class="sw ${colourLeft(p, c) ? '' : 'gone'}"><input type="radio" name="c" value="${c}" ${c === colour ? 'checked' : ''}><span style="background:${COLOURS[c][1]}"></span><em class="sr">${esc(COLOURS[c][0])}</em></label>`
  const choice = s => `<label class="sz"><input type="radio" name="s" value="${esc(s)}" ${s === size ? 'checked' : ''}><span>${esc(s)}</span></label>`
  document.querySelector('#product').innerHTML = `
<section class="pdp ${p.bg}">
  <div class="tile open"><div class="pic"><img class="${flat(p, colour)}" src="${img(p.id, colour)}" alt="${esc(p.what)}" width="900" height="1000">${eyesOn(p)}</div></div>
  <div class="buy">${catOf(p.cat) ? `<a class="back" href="category.php?c=${esc(p.cat)}">${esc(catOf(p.cat).name)}, ${esc(catOf(p.cat).what.toLowerCase())}</a>` : ''}<h1>${esc(p.name)}</h1><p class="lead">${esc(p.what)}</p>${p.stars ? `<p class="rating"><a href="#said">${starsOf(p.stars)} ${p.stars} (${p.reviews})</a></p>` : ''}${p.by ? `<p class="by">Banane wala: ${esc(p.by)}</p>` : ''}<p class="quote">${esc(p.says)}</p><p class="big">${rs(p.price)}</p>
    <fieldset><legend>Colour: <span class="cn">${esc(COLOURS[colour][0])}</span></legend>${p.colours.map(swatch).join('')}</fieldset>
    ${p.sizes.length ? `<fieldset><legend>Size</legend>${p.sizes.map(choice).join('')}</fieldset>` : ''}
    <div class="acts"><button class="btn red hag">Bargain kar</button><button class="btn full">Poora ${rs(p.price)} dunga</button></div>
    <dl>${row('Material', 'Pure leather')}${row('Size', p.size)}${row('Fits', p.fits)}${row('Care', 'Sukhe kapde se ponch. Baarish se bacha.')}</dl>
  </div>
</section>
${p.reviews ? '<section id="said" class="said"><h2>Logon ne kya bola</h2><ul></ul></section>' : ''}
${more()}`
  const $ = s => document.querySelector(s), pic = $('.pdp img'), each = (s, f) => document.querySelectorAll(s).forEach(r => r.addEventListener('change', () => { f(r.value); state() }))
  function state() {
    const gone = left(p, colour, size) < 1
    $('.hag').disabled = $('.full').disabled = gone; $('.hag').textContent = gone ? 'Khatam ho gaya' : 'Bargain kar'
    document.querySelectorAll('[name=s]').forEach(r => r.parentNode.classList.toggle('gone', left(p, colour, r.value) < 1))
  }
  each('[name=c]', v => { colour = v; pic.src = img(p.id, v); pic.className = flat(p, v); $('.cn').textContent = COLOURS[v][0] })
  each('[name=s]', v => { size = v })
  $('.hag').onclick = () => openHaggle(p, colour, size)
  $('.full').onclick = () => addToBag({ id: p.id, colour, size, price: p.price, until: null })
  state(); watch()
  if (p.reviews) fetch(`api/review.php?p=${p.id}`).then(r => r.json()).then(d => {
    $('#said ul').innerHTML = d.reviews.map(r => `<li>${starsOf(r.stars)}${r.text ? `<p>${esc(r.text)}</p>` : ''}<small>${esc(r.name)}${r.city ? ', ' + esc(r.city) : ''}, ${esc(r.at)}</small>${r.reply ? `<p class="reply"><b>Dukaan:</b> ${esc(r.reply)}</p>` : ''}</li>`).join('')
  }).catch(() => $('#said').remove())
}
