import { SHOP, LINES, COLOURS, get, img, flat, rs, esc, api, saveOrder, arrives, noGo } from './data.js'
import { mountBag, readBag, writeBag, priceOf } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
import { payNow } from './pay.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), form = $('#pay'), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const KEY = 'phk.me.v1', closed = !SHOP.open && !SHOP.admin
const once = () => [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join('')
let ticket = once(), busy = false, deal = null   // deal: the coupon that worked, {code, off, sig}

$('#state').append(...SHOP.states.map(s => new Option(s, s)))
// remember the address on this device, so the next order is one tap
try { for (const [k, v] of Object.entries(JSON.parse(localStorage.getItem(KEY)) || {})) if (form.elements[k] && k !== 'pay') form.elements[k].value = v } catch {}

// a gift: the address belongs to somebody else, so ours is put away and comes back if the box is unticked
const ADDR = ['line', 'landmark', 'pincode', 'city', 'state'], isGift = () => form.elements.gift.checked, auto = Object.fromEntries(ADDR.map(k => [k, form.elements[k].autocomplete]))
let away = {}
form.elements.gift.checked = false
// how they pay: a gift is always paid first
const how = () => (!SHOP.online ? isGift() ? 'upi' : 'cod' : isGift() ? 'online' : form.elements.pay.value)
form.elements.pay.value = SHOP.online ? 'online' : 'cod'
$('.howpay').addEventListener('change', () => bill())
$('.present i').textContent = SHOP.gift ? `+${rs(SHOP.gift)}` : ''
function giftMode(on) {
  const you = $('.you'); $('.theirs').hidden = you.querySelector('h2').hidden = !on
  form.querySelector('h1').textContent = on ? 'Surprise kise dena hai?' : 'Kahan bhejun?'
  if (on) $('.mailbox').before(you); else $('.theirs').after(you)
  for (const k of ADDR) { const f = form.elements[k], was = f.value; f.value = away[k] || ''; away[k] = was; f.autocomplete = on ? 'off' : auto[k]; wrong(k, '') }
  keeper.face('happy'); keeper.say(on ? LINES.gift : LINES.checkout); bill()
}
form.elements.gift.addEventListener('change', () => giftMode(isGift()))

const lines = () => readBag().map(i => ({ id: i.id, price: priceOf(i), qty: i.qty }))
const sig = () => JSON.stringify(lines())
function bill() {
  const bag = readBag(), sub = bag.reduce((a, i) => a + priceOf(i) * i.qty, 0)
  if (deal && deal.sig !== sig()) recheck()   // the bag changed: ask again what the coupon is worth
  const off = deal ? Math.min(deal.off, sub) : 0, fee = SHOP.freeOver && sub - off >= SHOP.freeOver ? 0 : SHOP.fee, wrap = isGift() ? SHOP.gift : 0, all = sub - off + fee + wrap
  const saved = bag.reduce((a, i) => a + (get(i.id).price - priceOf(i)) * i.qty, 0), sellers = new Set(bag.map(i => get(i.id).by || ''))
  document.body.classList.toggle('no-bag', !bag.length)
  $('.slip ul').innerHTML = bag.map(i => { const p = get(i.id); return `<li><span class="${p.bg}"><img class="${flat(p, i.colour)}" src="${img(i.id, i.colour)}" alt=""></span><p><b>${esc(p.name)}</b>${i.qty > 1 ? ' x ' + i.qty : ''}<br>${esc(COLOURS[i.colour][0])}${i.size ? ', ' + esc(i.size) : ''}</p><b>${rs(priceOf(i) * i.qty)}</b></li>` }).join('')
  $('.slip dl').innerHTML = (saved > 0 ? `<div><dt>Bargain mein bachaya</dt><dd>${rs(saved)}</dd></div>` : '') + (off ? `<div><dt>Coupon ${esc(deal.code)} <button type="button" class="link drop">hata</button></dt><dd>-${rs(off)}</dd></div>` : '')
    + (isGift() ? `<div><dt>Gift packing</dt><dd>${wrap ? rs(wrap) : 'Free'}</dd></div>` : '') + `<div><dt>Delivery</dt><dd>${fee ? rs(fee) : 'Free'}</dd></div><div class="sum"><dt>Total</dt><dd>${rs(all)}</dd></div>`
  const pin = form.elements.pincode.value.trim(); $('.when').textContent = pin.length === 6 && noGo(pin) ? '' : arrives() ? how() === 'upi' ? `Aaj paise bhej de, ${arrives()} pahunch jayega.` : `Aaj order kar, ${arrives()} mil jayega.` : ''
  $('p.parcels').hidden = sellers.size < 2; $('p.parcels').textContent = `${sellers.size} parcel mein aayega, alag alag jagah se.`
  $('.howpay').hidden = !SHOP.online || isGift()
  $('.cod').textContent = how() === 'online' ? `${isGift() ? 'Gift ke paise abhi, online. Unse cash maangenge toh surprise kharab ho jayega. ' : ''}Payment Cashfree ke page pe hoga. Card number humein nahi dikhta.${SHOP.pretend ? ' Test mode hai, asli paise nahi katenge.' : ''}` : isGift() ? `Gift ke paise pehle, UPI se. Unse cash maangenge toh surprise kharab ho jayega. ${SHOP.giftUpi ? 'UPI ID order ke baad dikhega.' : 'Kahan bhejna hai, order ke baad WhatsApp pe batayenge.'}` : 'Cash on delivery. Saamaan aaye, tab paise dena.'
  $('.place').textContent = how() === 'online' ? `${rs(all)} abhi de` : `${isGift() ? 'Gift' : 'Order'} pakka, ${rs(all)}`
  $('.coupon').hidden = !SHOP.coupons || !!deal
}
// coupons: the server says what one is worth; the order checks it again
const couponSay = t => { $('#coupon-e').textContent = t || '' }
async function tryCoupon(code) {
  const r = await api('coupon', { code, phone: form.elements.phone.value, items: lines() })
  if (r.ok) { deal = { code: r.code, off: r.off, sig: sig() }; couponSay(''); keeper.face('happy'); keeper.say(LINES.coupon) } else { deal = null; couponSay(r.error); keeper.face('doubt') }
  bill(); return r.ok
}
async function recheck() { const code = deal.code; deal = null; await tryCoupon(code) }
$('.has').addEventListener('click', () => { $('.cbox').hidden = false; $('.has').hidden = true; $('#coupon').focus() })
$('.apply').addEventListener('click', async e => { const code = $('#coupon').value.trim(); if (!code) return couponSay('Code likh.'); e.target.disabled = true; await tryCoupon(code); e.target.disabled = false })
$('#coupon').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('.apply').click() } })
$('.slip dl').addEventListener('click', e => { if (e.target.closest('.drop')) { deal = null; couponSay(''); bill() } })
function wrong(k, msg) { const f = form.elements[k], e = $(`#${k}-e`); f.setAttribute('aria-invalid', msg ? 'true' : 'false'); e.textContent = msg || '' }
const tell = msg => { $('.problem').textContent = msg || '' }

form.addEventListener('focusin', e => { const l = LINES.ask[e.target.name]; if (l && keeper.text !== l) { keeper.face('calm'); keeper.say(l) } const r = e.target.getBoundingClientRect(); keeper.look = { x: r.left + 40, y: r.top } })
form.addEventListener('focusout', () => { keeper.look = null })
form.elements.pincode.addEventListener('change', e => { bill(); if (/^\d{6}$/.test(e.target.value.trim()) && noGo(e.target.value.trim())) wrong('pincode', 'Yahan abhi nahi pahunchte. Doosra pincode?') })
form.addEventListener('input', e => { if (e.target.getAttribute('aria-invalid') === 'true') wrong(e.target.name, '') })
form.addEventListener('submit', async e => {
  e.preventDefault()
  if (busy || closed) return
  const bag = readBag(); if (!bag.length) return bill()
  const me = Object.fromEntries(new FormData(form)); tell(); busy = true; $('.place').disabled = true
  keeper.face('doubt'); keeper.say(LINES.wait)
  const r = await api('order', { ...me, pay: how(), gift: isGift(), once: ticket, coupon: deal?.code || '', items: bag.map(i => ({ id: i.id, colour: i.colour, size: i.size || '', qty: i.qty, price: priceOf(i) })) })
  if (r.ok) {
    try { const { pay, gift, gift_name, gift_phone, gift_note, ...mine } = me; localStorage.setItem(KEY, JSON.stringify(gift ? { ...mine, ...away } : mine)) } catch {}
    saveOrder(r.ref, r.token); writeBag([]); sessionStorage.removeItem('phk.haggle.v1'); const page = `order.html?t=${r.token}`
    if (how() !== 'online') return location.replace(page)
    // "back" from the payment page should land on the order, not on an empty checkout
    keeper.say(LINES.pay); history.replaceState(null, '', page); const p = await payNow(r.token); if (!p.away) location.replace(page); return
  }
  busy = false; $('.place').disabled = false
  keeper.face('shock'); keeper.say(LINES.wrong); tell(r.error)
  if (r.fields?.coupon) { deal = null; couponSay(r.fields.coupon); ticket = once(); bill(); return }
  for (const k of Object.keys(LINES.ask)) wrong(k, r.fields?.[k])
  if (r.fields) form.elements[Object.keys(LINES.ask).find(k => r.fields[k])]?.focus()
  // the server's price and stock win: correct the bag, then let the customer look before trying again
  if (r.fix) { for (const f of r.fix) { if (f.price) Object.assign(bag[f.n], { price: f.price, until: null }); else bag[f.n].qty = Math.min(bag[f.n].qty, f.left) } writeBag(bag.filter(i => i.qty > 0)); ticket = once(); bill() }
})
// "back" from the payment page can bring this page back as it was left: show the order instead
addEventListener('pageshow', e => { if (e.persisted && /order\.html/.test(location.href)) location.reload() })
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
