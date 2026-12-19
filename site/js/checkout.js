import { SHOP, LINES, COLOURS, get, img, flat, rs, esc, api } from './data.js'
import { mountBag, readBag, writeBag, priceOf } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), form = $('#pay'), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const KEY = 'phk.me.v1', closed = !SHOP.open && !SHOP.admin
const once = () => [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join('')
let ticket = once(), busy = false

$('#state').append(...SHOP.states.map(s => new Option(s, s)))
// remember the address on this device, so the next order is one tap
try { for (const [k, v] of Object.entries(JSON.parse(localStorage.getItem(KEY)) || {})) if (form.elements[k]) form.elements[k].value = v } catch {}

function bill() {
  const bag = readBag(), sub = bag.reduce((a, i) => a + priceOf(i) * i.qty, 0), fee = SHOP.freeOver && sub >= SHOP.freeOver ? 0 : SHOP.fee
  const saved = bag.reduce((a, i) => a + (get(i.id).price - priceOf(i)) * i.qty, 0)
  document.body.classList.toggle('no-bag', !bag.length)
  $('.slip ul').innerHTML = bag.map(i => { const p = get(i.id); return `<li><span class="${p.bg}"><img class="${flat(p, i.colour)}" src="${img(i.id, i.colour)}" alt=""></span><p><b>${esc(p.name)}</b>${i.qty > 1 ? ' x ' + i.qty : ''}<br>${esc(COLOURS[i.colour][0])}${i.size ? ', ' + esc(i.size) : ''}</p><b>${rs(priceOf(i) * i.qty)}</b></li>` }).join('')
  $('.slip dl').innerHTML = (saved > 0 ? `<div><dt>Bargain mein bachaya</dt><dd>${rs(saved)}</dd></div>` : '') + `<div><dt>Delivery</dt><dd>${fee ? rs(fee) : 'Free'}</dd></div><div class="sum"><dt>Total</dt><dd>${rs(sub + fee)}</dd></div>`
  $('.place').textContent = `Order pakka, ${rs(sub + fee)}`
}
function wrong(k, msg) { const f = form.elements[k], e = $(`#${k}-e`); f.setAttribute('aria-invalid', msg ? 'true' : 'false'); e.textContent = msg || '' }
const tell = msg => { $('.problem').textContent = msg || '' }

form.addEventListener('focusin', e => { const l = LINES.ask[e.target.name]; if (l && keeper.text !== l) { keeper.face('calm'); keeper.say(l) } const r = e.target.getBoundingClientRect(); keeper.look = { x: r.left + 40, y: r.top } })
form.addEventListener('focusout', () => { keeper.look = null })
form.addEventListener('input', e => { if (e.target.getAttribute('aria-invalid') === 'true') wrong(e.target.name, '') })
form.addEventListener('submit', async e => {
  e.preventDefault()
  if (busy || closed) return
  const bag = readBag(); if (!bag.length) return bill()
  const me = Object.fromEntries(new FormData(form)); tell(); busy = true; $('.place').disabled = true
  keeper.face('doubt'); keeper.say(LINES.wait)
  const r = await api('order', { ...me, once: ticket, items: bag.map(i => ({ id: i.id, colour: i.colour, size: i.size || '', qty: i.qty, price: priceOf(i) })) })
  busy = false; $('.place').disabled = false
  if (r.ok) {
    try { localStorage.setItem(KEY, JSON.stringify(me)) } catch {}
    writeBag([]); sessionStorage.removeItem('phk.haggle.v1'); location.replace(`order.html?t=${r.token}`); return
  }
  keeper.face('shock'); keeper.say(LINES.wrong); tell(r.error)
  for (const k of Object.keys(LINES.ask)) wrong(k, r.fields?.[k])
  if (r.fields) form.elements[Object.keys(LINES.ask).find(k => r.fields[k])]?.focus()
  // the server's price and stock win: correct the bag, then let the customer look before trying again
  if (r.fix) { for (const f of r.fix) { if (f.price) Object.assign(bag[f.n], { price: f.price, until: null }); else bag[f.n].qty = Math.min(bag[f.n].qty, f.left) } writeBag(bag.filter(i => i.qty > 0)); ticket = once(); bill() }
})
// the bag can change while this page is open
new MutationObserver(bill).observe($('.bag-n'), { childList: true })
setInterval(bill, 20000)
$('.agree').hidden = !SHOP.policies
bill()
const waitForm = $('#wait')
waitForm.hidden = !SHOP.waiting
waitForm.addEventListener('submit', async e => {
  e.preventDefault(); const b = waitForm.querySelector('button'), say = t => { $('#wait-e').textContent = t }; b.disabled = true; say('')
  const r = await api('waiting', { phone: waitForm.elements.phone.value, items: readBag().map(i => ({ id: i.id, price: priceOf(i) })) }); b.disabled = false
  if (!r.ok) { say(r.error); keeper.face('doubt'); keeper.say(LINES.wrong); return }
  waitForm.hidden = true; $('.thanks').hidden = false; keeper.face('happy'); keeper.say(LINES.waiting)
})
if (closed) { document.body.classList.add('closed'); keeper.face('bored') } else if (!SHOP.open) $('.testing').hidden = false
keeper.say(closed ? LINES.closed : LINES.checkout)
