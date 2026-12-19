import { SHOP, LINES, rs, esc, api } from './data.js'
import { mountBag } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const STEPS = { new: 'Order mila', confirmed: 'Pack ho raha hai', shipped: 'Raste mein', delivered: 'Pahunch gaya' }

function show(o) {
  const at = Object.keys(STEPS).indexOf(o.status), off = at < 0
  $('#find').hidden = true; const box = $('#found'); box.hidden = false
  box.innerHTML = `${o.test ? '<p class="testing">Test order. Yeh asli nahi hai.</p>' : ''}<h1>${o.ref}</h1><p>${esc(o.placed)}</p>
    ${off ? `<p class="off">${o.status === 'cancelled' ? 'Cancel ho gaya' : 'Wapas aa gaya'}</p>` : `<ol class="steps">${Object.values(STEPS).map((s, i) => `<li class="${i <= at ? 'did' : ''}" ${i === at ? 'aria-current="step"' : ''}>${s}</li>`).join('')}</ol>`}
    ${o.tracking && !off ? `<p class="ship"><b>${esc(o.courier)}</b> tracking number: <b>${esc(o.tracking)}</b></p>` : ''}
    <div class="slip"><ul>${o.items.map(i => `<li><span class="sky"><img src="${esc(i.img)}" alt=""></span><p><b>${esc(i.name)}</b>${i.qty > 1 ? ' x ' + i.qty : ''}<br>${esc(i.colour)}${i.size ? ', ' + esc(i.size) : ''}</p><b>${rs(i.price * i.qty)}</b></li>`).join('')}</ul>
      <dl><div><dt>Delivery</dt><dd>${o.delivery ? rs(o.delivery) : 'Free'}</dd></div><div class="sum"><dt>Total</dt><dd>${rs(o.total)}</dd></div></dl><p>${o.status === 'delivered' || off ? 'Cash on delivery' : 'Delivery pe cash dena.'}</p></div>
    <p class="to"><b>${esc(o.name)}</b>, ${esc(o.phone)}<br>${esc(o.address)}</p>
    <div class="after">${o.support ? `<a class="btn" href="https://wa.me/91${o.support.replace(/\D/g, '').slice(-10)}?text=${encodeURIComponent('Order ' + o.ref)}">WhatsApp kar</a>` : ''}${at >= 0 && at < 2 ? '<button class="link no">Order cancel kar</button>' : ''}${SHOP.policies && ['shipped', 'delivered'].includes(o.status) ? '<a class="link" href="returns.php">Return karna hai?</a>' : ''}</div>
    <div class="sure" hidden><p><b>Pakka cancel karna hai?</b></p><button class="btn red yes">Haan, cancel kar</button><button class="btn back">Nahi, rehne de</button></div><p class="problem" role="alert"></p>`
  keeper.face(off ? 'bored' : 'happy'); keeper.say(LINES.status[o.status])
  const sure = box.querySelector('.sure'), no = box.querySelector('.no')
  no?.addEventListener('click', () => { sure.hidden = false; no.hidden = true; sure.querySelector('.back').focus(); keeper.face('shock') })
  box.querySelector('.back').addEventListener('click', () => { sure.hidden = true; no.hidden = false; no.focus(); keeper.face('happy') })
  box.querySelector('.yes').addEventListener('click', async e => { e.target.disabled = true; const r = await api('track', { token: o.token, cancel: true }); if (r.ok) show(r); else { e.target.disabled = false; box.querySelector('.problem').textContent = r.error } })
}
function ask(msg) { $('#find').hidden = false; $('#find .problem').textContent = msg || ''; keeper.face(msg ? 'doubt' : 'calm'); keeper.say(msg ? LINES.wrong : LINES.find) }

$('#find').addEventListener('submit', async e => {
  e.preventDefault(); const b = e.target.querySelector('button'); b.disabled = true
  const r = await api('track', Object.fromEntries(new FormData(e.target))); b.disabled = false
  if (r.ok) { history.replaceState(null, '', `order.html?t=${r.token}`); show(r) } else ask(r.error)
})
const token = new URLSearchParams(location.search).get('t')
if (token) { const r = await api('track', { token }); r.ok ? show(r) : ask(r.error) } else ask()
