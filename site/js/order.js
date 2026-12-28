import { SHOP, LINES, COLOURS, get, left, rs, esc, api, starsOf, myOrders, forgetOrders } from './data.js'
import { mountBag } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
import { payNow, paidYet, cashInstead } from './pay.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const STAGE = ['new', 'confirmed', 'shipped', 'delivered']
const WHY = { damaged: 'Toota ya kharab nikla', wrong: 'Galat cheez aayi', size: 'Size theek nahi', mind: 'Pasand nahi aaya' }

function show(o) {
  const at = STAGE.indexOf(o.status), off = at < 0, now = o.journey.find(s => s.state === 'now'), pieces = o.items.reduce((a, i) => a + i.qty, 0)
  const link = x => `<a href="order.html?t=${esc(x.token)}">${esc(x.ref)}</a>`, from = o.others.find(x => x.ref === o.part), parts = o.others.filter(x => x.part && !o.part), parcels = o.others.filter(x => !x.part && !o.part)
  const wa = o.support ? `https://wa.me/91${o.support.replace(/\D/g, '').slice(-10)}?text=${encodeURIComponent('Order ' + o.ref)}` : ''
  $('#find').hidden = true; $('#mine').hidden = true; const box = $('#found'); box.hidden = false
  box.innerHTML = `${o.test ? '<p class="testing">Test order. Yeh asli nahi hai.</p>' : ''}<h1>${o.ref}</h1><p>${esc(o.placed)}${o.by ? ` · Bhejne wala: <b>${esc(o.by)}</b>` : ''}</p>
    ${parcels.length ? `<p class="parcels">Tera order ${parcels.length + 1} parcel mein aa raha hai. Baaki: ${parcels.map(link).join(', ')}</p>` : ''}${from ? `<p class="parcels">Yeh ${link(from)} ka return wala hissa hai.</p>` : ''}${parts.length ? `<p class="parcels">Return wala hissa: ${parts.map(link).join(', ')}</p>` : ''}
    ${o.replaces ? `<p class="parcels">${link(o.replaces)} ke badle wala. Kuch dena nahi hai.</p>` : ''}${o.replacedBy ? `<p class="parcels">Tera naya wala: ${link(o.replacedBy)}</p>` : ''}
    <p class="now">${o.status === 'cancelled' && o.byShop ? 'Dukaan ne cancel kar diya' : esc(now?.title || '')}</p>
    ${o.eta ? `<p class="eta">${o.late ? 'Aaj tak aa jana chahiye tha. Sorry yaar, pata kar rahe hain.' : o.eta === 'aaj' ? '<b>Aaj</b> pahunch jayega' : `<b>${esc(o.eta)}</b> tak pahunch jayega`}</p>` : ''}
    ${o.gift ? `<p class="ship"><b>${esc(o.gift.name)}</b> ke liye surprise. Hum unhe kuch nahi batayenge. Tu bhi chup reh.</p>` : ''}
    ${o.pay?.online ? `<div class="track pay net"><p class="much"><b>${rs(o.pay.amount)}</b> dena baaki hai</p><p>${esc(o.pay.until)} tak de de, warna order cancel ho jayega.</p><button class="btn red payit">Abhi de</button>${o.pay.cash ? ' <button class="link cash">Cash on delivery kar de</button>' : ''}<p class="problem" role="alert"></p></div>` : ''}
    ${o.pay && !o.pay.online ? `<div class="track pay"><p class="much">Pehle <b>${rs(o.pay.amount)}</b> bhej de</p>${o.pay.upi ? `<p>UPI ID: <b>${esc(o.pay.upi)}</b> <button class="link copy" data-copy="${esc(o.pay.upi)}">Copy</button></p><p>Note mein <b>${o.ref}</b> likh dena.</p><a class="btn" href="upi://pay?pa=${encodeURIComponent(o.pay.upi).replace('%40', '@')}&pn=Pagal%20Hai%20Kya&am=${o.pay.amount}&cu=INR&tn=${o.ref}">UPI app khol</a>` : '<p>Kahan bhejna hai, hum WhatsApp pe batayenge.</p>'}<p>Paise dikhte hi pack karenge. Unse cash nahi maangenge.</p></div>` : ''}
    ${o.status === 'cancelled' && !o.cod && !o.paid ? '<p class="ship">Paise bhej diye the? Humein bata, wapas kar denge.</p>' : ''}${o.status === 'cancelled' && o.cod ? '<p class="ship">Cash on delivery tha, toh tujhe kuch nahi dena.</p>' : ''}${o.swap && !o.replacedBy ? `<p class="ship">Badle mein chahiye: <b>${esc(o.swap)}</b></p>` : ''}
    <ol class="path" aria-label="Ab tak kya hua">${o.journey.map(s => `<li class="${s.state}" ${s.state === 'now' ? 'aria-current="step"' : ''}><b>${esc(s.title)}</b>${s.when ? ` <time>${esc(s.when)}</time>` : ''}${s.note ? `<span>${esc(s.note)}</span>` : ''}</li>`).join('')}</ol>
    ${o.status === 'shipped' && (o.link || o.tracking) ? `<div class="track">${o.tracking ? `<p>${esc(o.courier || 'Courier')} number: <b>${esc(o.tracking)}</b> <button class="link copy" data-copy="${esc(o.tracking)}">Copy</button></p>` : ''}${o.link ? `<a class="btn" href="${esc(o.link)}" target="_blank" rel="noopener noreferrer">Courier se pooch, kahan hai</a>` : ''}</div>` : ''}
    ${o.canUpi ? `<form class="upiform" novalidate><label>${o.upi ? `Refund yahan aayega: <b>${esc(o.upi)}</b>. Badalna hai?` : 'Refund kahan bhejun? UPI ID de'}<input name="upi" maxlength="60" placeholder="naam@bank" autocomplete="off" required></label><button class="btn">Save kar</button><p class="problem" role="alert"></p></form>` : ''}
    <div class="slip"><ul>${o.items.map(i => `<li><span class="sky"><img src="${esc(i.img)}" alt=""></span><p>${get(i.slug) ? `<a href="product.php?p=${esc(i.slug)}"><b>${esc(i.name)}</b></a>` : `<b>${esc(i.name)}</b>`}${i.qty > 1 ? ' x ' + i.qty : ''}<br>${esc(i.colour)}${i.size ? ', ' + esc(i.size) : ''}</p><b>${rs(i.price * i.qty)}</b></li>`).join('')}</ul>
      <dl>${o.discount ? `<div><dt>Coupon ${esc(o.coupon)}</dt><dd>-${rs(o.discount)}</dd></div>` : ''}${o.gift?.fee ? `<div><dt>Gift packing</dt><dd>${rs(o.gift.fee)}</dd></div>` : ''}<div><dt>Delivery</dt><dd>${o.delivery ? rs(o.delivery) : 'Free'}</dd></div><div class="sum"><dt>Total</dt><dd>${rs(o.total)}</dd></div></dl><p>${o.pay?.online ? 'Online dena hai.' : !o.cod && !o.paid ? (off ? '' : 'Gift hai, toh paise pehle UPI se.') : o.online ? off ? 'Online paise diye the.' : `Online paise mil gaye. ${o.gift ? esc(o.gift.name) + ' se kuch nahi maangenge.' : 'Delivery pe kuch mat dena.'}` : o.gift ? off ? "UPI se paise aaye the." : `Paise mil gaye. ${esc(o.gift.name)} se kuch nahi maangenge.` : !o.cod ? 'Paise pehle hi mil chuke hain. Kuch mat dena.' : o.status === 'delivered' || off ? 'Cash on delivery' : 'Delivery pe cash dena.'}</p></div>
    <p class="to"><b>${esc(o.gift ? o.gift.name : o.name)}</b>, ${esc(o.gift ? o.gift.phone : o.phone)}<br>${esc(o.address)}</p>${o.gift?.note ? `<p class="card-says"><small>Card pe</small>${esc(o.gift.note)}</p>` : ''}
    ${o.items.filter(i => i.review).map(i => `<p class="mine">${esc(i.name)}: ${starsOf(i.review.stars)} ${esc(i.review.text)}</p>`).join('')}
    ${o.items.filter(i => i.canReview).map(i => `<form class="rate" data-item="${i.id}" novalidate><fieldset><legend>${esc(i.name)} kaisa laga?</legend><div class="five">${[5, 4, 3, 2, 1].map(n => `<input type="radio" name="stars" value="${n}" id="s${i.id}-${n}"><label for="s${i.id}-${n}"><span class="sr">${n} star</span></label>`).join('')}</div></fieldset>
      <div class="more-to-say" hidden><label>Aur kuch? <span>(optional)</span><textarea name="text" maxlength="600" rows="3"></textarea></label><p class="agree">Tera pehla naam aur sheher dikhega.</p><button class="btn red">Bhej de</button></div><p class="problem" role="alert"></p></form>`).join('')}
    <div class="after"><a class="btn" href="help.php?o=${esc(o.token)}">Madad chahiye</a>${o.bill ? `<a class="btn" href="bill.php?t=${esc(o.token)}">Bill dekh</a>` : ''}${wa ? `<a class="btn" href="${wa}">WhatsApp kar</a>` : ''}${at >= 0 && at < 2 ? '<button class="link no">Order cancel kar</button>' : ''}${o.canKeep ? '<button class="link keep">Rehne de, return nahi karna</button>' : ''}${o.canReturn.length ? '<button class="link ret">Return ya badalna hai?</button>' : SHOP.policies && ['shipped', 'delivered'].includes(o.status) ? '<a class="link" href="returns.php">Return ke niyam</a>' : ''}</div>
    <div class="sure" hidden><p><b>Pakka cancel karna hai?</b></p><button class="btn red yes">Haan, cancel kar</button><button class="btn back">Nahi, rehne de</button></div>
    <form class="retform" hidden novalidate>${pieces > 1 ? `<h2>Kya wapas?</h2><fieldset class="take">${o.items.map(i => `<label><span>${esc(i.name)}, ${esc(i.colour)}${i.size ? ', ' + esc(i.size) : ''}</span><select data-item="${i.id}">${Array.from({ length: i.qty + 1 }, (_, n) => `<option value="${n}">${n || 'Nahi'}</option>`).join('')}</select></label>`).join('')}</fieldset>` : ''}<h2>Kyun wapas?</h2>
      <fieldset>${o.canReturn.map(k => `<label class="pick"><input type="radio" name="reason" value="${k}"> ${WHY[k]}</label>`).join('')}</fieldset>
      <label>Kuch aur bata <span>(optional)</span><textarea name="note" maxlength="300" rows="3"></textarea></label>
      <h2>Kya chahiye?</h2><fieldset><label class="pick"><input type="radio" name="get" value="" checked> Paise wapas</label><label class="pick"><input type="radio" name="get" value="swap"> Doosra colour ya size</label></fieldset>
      <div class="swap" hidden></div>
      ${o.online ? '<p class="agree back">Paise wahin wapas jayenge, jahan se diye the.</p>' : ''}<label class="upi" ${o.online ? 'hidden' : ''}>Refund ke liye UPI ID <span>(optional)</span><input name="upi" maxlength="60" placeholder="naam@bank" autocomplete="off" aria-describedby="upi-e"><small id="upi-e"></small></label>
      <p class="agree">Toota ya galat maal ho toh photo WhatsApp kar de. ${SHOP.policies ? '<a href="returns.php">Return ke niyam</a>' : ''}</p>
      <button class="btn red">Bhej de</button></form>
    <p class="problem last" role="alert"></p>`
  keeper.face(off || o.refused !== null ? 'bored' : 'happy'); keeper.say(o.refused !== null ? LINES.refused : o.late ? LINES.late : (o.gift && { new: o.pay ? LINES.giftPay : LINES.giftPaid, shipped: LINES.giftSent, delivered: LINES.giftDone }[o.status]) || (o.status === 'new' && !o.cod && (o.pay ? LINES.payWait : LINES.payIn)) || LINES.status[o.status])
  const sure = box.querySelector('.sure'), no = box.querySelector('.no'), ret = box.querySelector('.ret'), rf = box.querySelector('.retform'), problem = t => { box.querySelector('.problem.last').textContent = t || '' }
  const net = box.querySelector('.net'), money = async (b, f) => { b.disabled = true; net.querySelector('.problem').textContent = ''; const r = await f(o.token); if (r.away) return; if (r.ok) return again(o.token); b.disabled = false; net.querySelector('.problem').textContent = r.error }
  net?.querySelector('.payit').addEventListener('click', e => { keeper.say(LINES.pay); money(e.target, payNow) })
  net?.querySelector('.cash')?.addEventListener('click', e => money(e.target, cashInstead))
  no?.addEventListener('click', () => { sure.hidden = false; no.hidden = true; sure.querySelector('.back').focus(); keeper.face('shock') })
  box.querySelector('.back').addEventListener('click', () => { sure.hidden = true; no.hidden = false; no.focus(); keeper.face('happy') })
  box.querySelector('.yes').addEventListener('click', async e => { e.target.disabled = true; const r = await api('track', { token: o.token, cancel: true }); if (r.ok) show(r); else { e.target.disabled = false; problem(r.error) } })
  ret?.addEventListener('click', () => { rf.hidden = false; ret.hidden = true; rf.querySelector('select, input').focus(); keeper.face('doubt'); keeper.say(LINES.returning) })
  // another colour or size: the one thing chosen above, in what the shop has right now
  const chosen = () => (pieces > 1 ? o.items.filter(i => +rf.querySelector(`[data-item="${i.id}"]`).value > 0) : o.items), swap = rf.querySelector('.swap')
  const need = i => (pieces > 1 ? +rf.querySelector(`[data-item="${i.id}"]`).value : 1)
  function swaps() {
    const on = rf.elements.get.value === 'swap', [i, more] = chosen(), p = i && get(i.slug); swap.hidden = !on; rf.querySelector('.upi').hidden = on || o.online; if (o.online) rf.querySelector('.back').hidden = on
    if (!on) return
    if (!i || more || !p) { swap.innerHTML = `<p class="ship">${more ? 'Badalne ke liye ek baar mein ek cheez chun.' : i ? 'Yeh ab dukaan mein nahi hai. Paise wapas le le.' : 'Pehle upar chun, kya badalna hai.'}</p>`; return }
    const have = p.colours.flatMap(c => (p.sizes.length ? p.sizes : ['']).map(s => [c, s])).filter(([c, s]) => left(p, c, s) >= need(i) && !(c === i.ckey && s === i.size && !['damaged', 'wrong'].includes(rf.elements.reason.value)))
    swap.innerHTML = have.length ? `<label>Kaunsa?<select name="to">${have.map(([c, s]) => `<option value="${esc(c)}|${esc(s)}">${esc(COLOURS[c][0])}${s ? ', ' + esc(s) : ''}</option>`).join('')}</select></label><p class="agree">Purana wala milte hi naya bhejenge. Kuch extra nahi lagega.</p>` : '<p class="ship">Aur koi colour ya size abhi nahi hai. Paise wapas le le.</p>'
  }
  rf.addEventListener('change', e => { if (e.target.name !== 'to') swaps() })
  box.querySelector('.copy')?.addEventListener('click', async e => { try { await navigator.clipboard.writeText(e.target.dataset.copy); e.target.textContent = 'Ho gaya' } catch {} })
  box.querySelector('.keep')?.addEventListener('click', async e => { e.target.disabled = true; const r = await api('track', { token: o.token, keep: true }); if (r.ok) { show(r); keeper.say(LINES.kept) } else { e.target.disabled = false; problem(r.error) } })
  box.querySelector('.upiform')?.addEventListener('submit', async e => { e.preventDefault(); const f = e.target, r = await api('track', { token: o.token, upi: f.elements.upi.value }); if (r.ok) show(r); else f.querySelector('.problem').textContent = r.error })
  rf.addEventListener('submit', async e => {
    e.preventDefault(); const d = Object.fromEntries(new FormData(rf))
    if (pieces > 1) { d.items = Object.fromEntries([...rf.querySelectorAll('select')].map(s => [s.dataset.item, +s.value])); if (!Object.values(d.items).some(Boolean)) return problem('Kya wapas karna hai, woh chun.') }
    if (!d.reason) return problem('Wajah chun.')
    if (d.get === 'swap') { if (!d.to) return problem('Badle mein kya chahiye, woh chun.'); const [colour, size] = d.to.split('|'); d.swap = { colour, size }; d.upi = '' }
    const b = rf.querySelector('button'); b.disabled = true; problem('')
    const r = await api('track', { token: o.token, return: d }); b.disabled = false
    if (r.ok) { if (r.token !== o.token) history.replaceState(null, '', `order.html?t=${r.token}`); show(r); box.scrollIntoView() } else { problem(r.error); box.querySelector('#upi-e').textContent = r.fields?.upi || '' }
  })
}
// reviews: pick the stars first, then say more if you like
document.addEventListener('change', e => { const f = e.target.closest('.rate'); if (f && e.target.name === 'stars') { f.querySelector('.more-to-say').hidden = false; keeper.face(+e.target.value > 3 ? 'happy' : 'shock'); keeper.say(LINES.rate) } })
document.addEventListener('submit', async e => {
  const f = e.target.closest('.rate'); if (!f) return
  e.preventDefault(); const b = f.querySelector('button'), d = Object.fromEntries(new FormData(f)); b.disabled = true
  const r = await api('review', { token: new URLSearchParams(location.search).get('t'), item: +f.dataset.item, stars: +d.stars, text: d.text }); b.disabled = false
  if (!r.ok) { f.querySelector('.problem').textContent = r.error; return }
  f.outerHTML = '<p class="mine">Mil gaya. Padh ke dukaan mein laga denge.</p>'; keeper.face('happy'); keeper.say(LINES.rated)
})
async function again(token) { const r = await api('track', { token }); if (r.ok) show(r) }
// Waiting for the money: Cashfree is asked right away. Straight after paying, a few more times, because a bank can take some seconds.
async function lookForMoney(token, tries) {
  const box = () => $('#found .net .much'); if (tries > 1 && box()) { box().textContent = 'Dekh raha hoon, paise aaye ya nahi.'; box().parentElement.classList.add('looking'); keeper.face('doubt'); keeper.say(LINES.payLook) }
  for (let i = 0; i < tries; i++) {
    if (i) await new Promise(r => setTimeout(r, 2500)); if (!box()) return
    const r = await paidYet(token); if (r.ok && (r.paid || r.status !== 'new')) return again(token)
  }
  if (tries > 1 && box()) { await again(token); keeper.face('shock'); keeper.say(LINES.payNot) }
}
addEventListener('pageshow', e => { if (e.persisted) location.reload() })
function before() {
  const list = myOrders(), box = $('#mine'); box.hidden = !list.length
  box.innerHTML = `<h2>Yahan se kiye order</h2><ul>${list.map(x => `<li><a href="order.html?t=${esc(x.token)}">${esc(x.ref)}</a> <small>${esc(x.on)}</small></li>`).join('')}</ul><button class="link">Yeh list hata de</button>`
  box.querySelector('button').onclick = () => { forgetOrders(); before() }
}
function ask(msg) { before(); $('#find').hidden = false; $('#find .problem').textContent = msg || ''; keeper.face(msg ? 'doubt' : 'calm'); keeper.say(msg ? LINES.wrong : LINES.find) }

$('#find').addEventListener('submit', async e => {
  e.preventDefault(); const b = e.target.querySelector('button'); b.disabled = true
  const r = await api('track', Object.fromEntries(new FormData(e.target))); b.disabled = false
  if (r.ok) { history.replaceState(null, '', `order.html?t=${r.token}`); show(r) } else ask(r.error)
})
const token = new URLSearchParams(location.search).get('t'), paidNow = new URLSearchParams(location.search).has('back')
if (paidNow) history.replaceState(null, '', `order.html?t=${token}`)
if (token) { const r = await api('track', { token }); if (r.ok) { show(r); if (r.pay?.online) lookForMoney(token, paidNow ? 5 : 1) } else ask(r.error) } else ask()
