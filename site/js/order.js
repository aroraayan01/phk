import { SHOP, LINES, rs, esc, api, starsOf, myOrders, forgetOrders } from './data.js'
import { mountBag } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const STEPS = { new: 'Order mila', confirmed: 'Pack ho raha hai', shipped: 'Raste mein', delivered: 'Pahunch gaya' }
const OFF = { cancelled: 'Cancel ho gaya', returned: 'Wapas aa gaya', return_asked: 'Return maanga hai. Hum WhatsApp karenge.' }
const WHY = { damaged: 'Toota ya kharab nikla', wrong: 'Galat cheez aayi', size: 'Size theek nahi', mind: 'Pasand nahi aaya' }

function show(o) {
  const at = Object.keys(STEPS).indexOf(o.status), off = at < 0, pieces = o.items.reduce((a, i) => a + i.qty, 0)
  const link = x => `<a href="order.html?t=${esc(x.token)}">${esc(x.ref)}</a>`, from = o.others.find(x => x.ref === o.part), parts = o.others.filter(x => x.part && !o.part), parcels = o.others.filter(x => !x.part && !o.part)
  const wa = o.support ? `https://wa.me/91${o.support.replace(/\D/g, '').slice(-10)}?text=${encodeURIComponent('Order ' + o.ref)}` : ''
  $('#find').hidden = true; $('#mine').hidden = true; const box = $('#found'); box.hidden = false
  box.innerHTML = `${o.test ? '<p class="testing">Test order. Yeh asli nahi hai.</p>' : ''}<h1>${o.ref}</h1><p>${esc(o.placed)}${o.by ? ` · Bhejne wala: <b>${esc(o.by)}</b>` : ''}</p>
    ${parcels.length ? `<p class="parcels">Tera order ${parcels.length + 1} parcel mein aa raha hai. Baaki: ${parcels.map(link).join(', ')}</p>` : ''}${from ? `<p class="parcels">Yeh ${link(from)} ka return wala hissa hai.</p>` : ''}${parts.length ? `<p class="parcels">Return wala hissa: ${parts.map(link).join(', ')}</p>` : ''}
    ${off ? `<p class="off">${o.byShop ? 'Dukaan ne cancel kar diya' : OFF[o.status]}</p>${o.why ? `<p class="ship">Wajah: ${esc(o.why)}</p>` : ''}${o.status === 'cancelled' && o.cod ? '<p class="ship">Cash on delivery tha, toh tujhe kuch nahi dena.</p>' : ''}` : `<ol class="steps">${Object.values(STEPS).map((s, i) => `<li class="${i <= at ? 'did' : ''}" ${i === at ? 'aria-current="step"' : ''}>${s}</li>`).join('')}</ol>`}
    ${o.refused !== null ? `<p class="ship said-no"><b>Return nahi ho paya.</b> ${esc(o.refused)}</p>` : ''}
    ${o.refundDue ? `<p class="ship">Maal wapas mil gaya. Refund ${o.refundDays} working days mein aa jayega.</p>` : ''}
    ${o.refund ? `<p class="ship">Refund: <b>${rs(o.refund)}</b> bhej diya, ${esc(o.refundOn)}.</p>` : ''}
    ${o.tracking && !off ? `<p class="ship"><b>${esc(o.courier)}</b> tracking number: <b>${esc(o.tracking)}</b></p>` : ''}
    <div class="slip"><ul>${o.items.map(i => `<li><span class="sky"><img src="${esc(i.img)}" alt=""></span><p><b>${esc(i.name)}</b>${i.qty > 1 ? ' x ' + i.qty : ''}<br>${esc(i.colour)}${i.size ? ', ' + esc(i.size) : ''}</p><b>${rs(i.price * i.qty)}</b></li>`).join('')}</ul>
      <dl>${o.discount ? `<div><dt>Coupon ${esc(o.coupon)}</dt><dd>-${rs(o.discount)}</dd></div>` : ''}<div><dt>Delivery</dt><dd>${o.delivery ? rs(o.delivery) : 'Free'}</dd></div><div class="sum"><dt>Total</dt><dd>${rs(o.total)}</dd></div></dl><p>${o.status === 'delivered' || off ? 'Cash on delivery' : 'Delivery pe cash dena.'}</p></div>
    <p class="to"><b>${esc(o.name)}</b>, ${esc(o.phone)}<br>${esc(o.address)}</p>
    ${o.items.filter(i => i.review).map(i => `<p class="mine">${esc(i.name)}: ${starsOf(i.review.stars)} ${esc(i.review.text)}</p>`).join('')}
    ${o.items.filter(i => i.canReview).map(i => `<form class="rate" data-item="${i.id}" novalidate><fieldset><legend>${esc(i.name)} kaisa laga?</legend><div class="five">${[5, 4, 3, 2, 1].map(n => `<input type="radio" name="stars" value="${n}" id="s${i.id}-${n}"><label for="s${i.id}-${n}"><span class="sr">${n} star</span></label>`).join('')}</div></fieldset>
      <div class="more-to-say" hidden><label>Aur kuch? <span>(optional)</span><textarea name="text" maxlength="600" rows="3"></textarea></label><p class="agree">Tera pehla naam aur sheher dikhega.</p><button class="btn red">Bhej de</button></div><p class="problem" role="alert"></p></form>`).join('')}
    <div class="after">${o.bill ? `<a class="btn" href="bill.php?t=${esc(o.token)}">Bill dekh</a>` : ''}${wa ? `<a class="btn" href="${wa}">WhatsApp kar</a>` : ''}${at >= 0 && at < 2 ? '<button class="link no">Order cancel kar</button>' : ''}${o.canReturn.length ? '<button class="link ret">Return karna hai?</button>' : SHOP.policies && ['shipped', 'delivered'].includes(o.status) ? '<a class="link" href="returns.php">Return ke niyam</a>' : ''}</div>
    <div class="sure" hidden><p><b>Pakka cancel karna hai?</b></p><button class="btn red yes">Haan, cancel kar</button><button class="btn back">Nahi, rehne de</button></div>
    <form class="retform" hidden novalidate>${pieces > 1 ? `<h2>Kya wapas?</h2><fieldset class="take">${o.items.map(i => `<label><span>${esc(i.name)}, ${esc(i.colour)}${i.size ? ', ' + esc(i.size) : ''}</span><select data-item="${i.id}">${Array.from({ length: i.qty + 1 }, (_, n) => `<option value="${n}">${n || 'Nahi'}</option>`).join('')}</select></label>`).join('')}</fieldset>` : ''}<h2>Kyun wapas?</h2>
      <fieldset>${o.canReturn.map(k => `<label class="pick"><input type="radio" name="reason" value="${k}"> ${WHY[k]}</label>`).join('')}</fieldset>
      <label>Kuch aur bata <span>(optional)</span><textarea name="note" maxlength="300" rows="3"></textarea></label>
      <label>Refund ke liye UPI ID <span>(optional)</span><input name="upi" maxlength="60" placeholder="naam@bank" autocomplete="off" aria-describedby="upi-e"><small id="upi-e"></small></label>
      <p class="agree">Toota ya galat maal ho toh photo WhatsApp kar de. ${SHOP.policies ? '<a href="returns.php">Return ke niyam</a>' : ''}</p>
      <button class="btn red">Return maang</button></form>
    <p class="problem last" role="alert"></p>`
  keeper.face(off || o.refused !== null ? 'bored' : 'happy'); keeper.say(o.refused !== null ? LINES.refused : LINES.status[o.status])
  const sure = box.querySelector('.sure'), no = box.querySelector('.no'), ret = box.querySelector('.ret'), rf = box.querySelector('.retform'), problem = t => { box.querySelector('.problem.last').textContent = t || '' }
  no?.addEventListener('click', () => { sure.hidden = false; no.hidden = true; sure.querySelector('.back').focus(); keeper.face('shock') })
  box.querySelector('.back').addEventListener('click', () => { sure.hidden = true; no.hidden = false; no.focus(); keeper.face('happy') })
  box.querySelector('.yes').addEventListener('click', async e => { e.target.disabled = true; const r = await api('track', { token: o.token, cancel: true }); if (r.ok) show(r); else { e.target.disabled = false; problem(r.error) } })
  ret?.addEventListener('click', () => { rf.hidden = false; ret.hidden = true; rf.querySelector('select, input').focus(); keeper.face('doubt'); keeper.say(LINES.returning) })
  rf.addEventListener('submit', async e => {
    e.preventDefault(); const d = Object.fromEntries(new FormData(rf))
    if (pieces > 1) { d.items = Object.fromEntries([...rf.querySelectorAll('select')].map(s => [s.dataset.item, +s.value])); if (!Object.values(d.items).some(Boolean)) return problem('Kya wapas karna hai, woh chun.') }
    if (!d.reason) return problem('Wajah chun.')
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
const token = new URLSearchParams(location.search).get('t')
if (token) { const r = await api('track', { token }); r.ok ? show(r) : ask(r.error) } else ask()
