import { get, PRODUCTS, COLOURS, img, rs } from './data.js'
import { openHaggle } from './haggle.js'
import { mountBag, addToBag } from './bag.js'
import { chrome, tiles, watch, eyesOn } from './ui.js'
chrome(); mountBag()
const p = get(new URLSearchParams(location.search).get('p')) || PRODUCTS[0]
let colour = p.colours[0], size = p.sizes?.[2] || null
document.title = `${p.name}, ${p.what.toLowerCase()} | Pagal Hai Kya?`
const swatch = (c, i) => `<label class="sw"><input type="radio" name="c" value="${c}" ${i ? '' : 'checked'}><span style="background:${COLOURS[c][1]}"></span><em class="sr">${COLOURS[c][0]}</em></label>`
const waist = s => `<label class="sz"><input type="radio" name="s" value="${s}" ${s === size ? 'checked' : ''}><span>${s}</span></label>`
document.querySelector('#product').innerHTML = `
<section class="pdp ${p.bg}">
  <div class="tile open"><div class="pic"><img src="${img(p.id, colour)}" alt="${p.what}" width="900" height="1000">${eyesOn(p)}</div></div>
  <div class="buy"><h1>${p.name}</h1><p class="lead">${p.what}</p><p class="quote">${p.says}</p><p class="big">${rs(p.price)}</p>
    <fieldset><legend>Colour: <span class="cn">${COLOURS[colour][0]}</span></legend>${p.colours.map(swatch).join('')}</fieldset>
    ${p.sizes ? `<fieldset><legend>Waist (inches)</legend>${p.sizes.map(waist).join('')}</fieldset>` : ''}
    <div class="acts"><button class="btn red hag">Bargain kar</button><button class="btn full">Poora ${rs(p.price)} dunga</button></div>
    <dl><div><dt>Material</dt><dd>Pure leather</dd></div><div><dt>Size</dt><dd>${p.size}</dd></div><div><dt>Fits</dt><dd>${p.fits}</dd></div><div><dt>Care</dt><dd>Sukhe kapde se ponch. Baarish se bacha.</dd></div></dl>
  </div>
</section>
<section class="grid" aria-label="More products">${tiles(p.id, 4)}</section>`
const pic = document.querySelector('.pdp img'), each = (s, f) => document.querySelectorAll(s).forEach(r => r.addEventListener('change', () => f(r.value)))
each('[name=c]', v => { colour = v; pic.src = img(p.id, v); document.querySelector('.cn').textContent = COLOURS[v][0] })
each('[name=s]', v => { size = v })
document.querySelector('.hag').onclick = () => openHaggle(p, colour, size)
document.querySelector('.full').onclick = () => addToBag({ id: p.id, colour, size, price: p.price, until: null })
watch()
