import { get, img, flat, left, rs, esc, COLOURS } from './data.js'
import { goTo } from './smooth.js'
const KEY = 'phk.bag.v1'
// things that left the shop leave the bag too
const read = () => { try { return (JSON.parse(localStorage.getItem(KEY)) || []).filter(i => { const p = get(i.id); return p && p.colours.includes(i.colour) && (p.sizes.length ? p.sizes.includes(i.size) : !i.size) }) } catch { return [] } }
const write = b => { try { localStorage.setItem(KEY, JSON.stringify(b)) } catch {} paint() }
export { read as readBag, write as writeBag }
const expired = i => i.until && i.until < Date.now()
export const priceOf = i => (expired(i) ? get(i.id).price : i.price)
const most = i => Math.max(1, left(get(i.id), i.colour, i.size))
let el, mummy = false, tick

export function addToBag(item) {
  const b = read(), same = b.find(i => ['id', 'colour', 'size', 'price'].every(k => i[k] === item[k]))
  if (same) same.qty = Math.min(same.qty + 1, most(same)); else b.push({ ...item, qty: 1 })
  write(b); setTimeout(openBag, 60)
}
export function openBag() {
  mummy = false; paint()
  if (!el.open) { el.showModal(); document.documentElement.classList.add('locked') }
  clearInterval(tick); tick = setInterval(clock, 1000)
}
// The price you tell at home: about a tenth, always ending in 9.
const homePrice = n => Math.max(49, Math.round(n * .011) * 10 - 1)
const clock = () => el.querySelectorAll('[data-until]').forEach(t => {
  const s = Math.round((t.dataset.until - Date.now()) / 1000)
  if (s <= 0) return paint()
  t.textContent = `Deal ${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')} aur`
})
const row = (i, k) => {
  const p = get(i.id)
  return `<li class="${p.bg}"><img class="${flat(p, i.colour)}" src="${img(i.id, i.colour)}" alt=""><div><h3>${esc(p.name)}</h3><p>${esc(p.what)}, ${esc(COLOURS[i.colour][0])}${i.size ? ', ' + esc(i.size) : ''}</p><p class="p">${rs(mummy ? homePrice(priceOf(i)) : priceOf(i))}</p>
    ${mummy ? '' : expired(i) ? '<p class="t">Deal khatam. Phir se bargain kar.</p>' : i.until ? `<p class="t" data-until="${i.until}"></p>` : ''}
    <div class="q"><button data-k="${k}" data-d="-1" aria-label="One less">-</button><span>${i.qty}</span><button data-k="${k}" data-d="1" aria-label="One more" ${i.qty >= most(i) ? 'disabled' : ''}>+</button></div></div></li>`
}
function paint() {
  const b = read(), n = b.reduce((a, i) => a + i.qty, 0)
  document.querySelectorAll('.bag-n').forEach(x => { x.textContent = n })
  if (!el) return
  const total = b.reduce((a, i) => a + (mummy ? homePrice(priceOf(i)) : priceOf(i)) * i.qty, 0)
  el.classList.toggle('mummy', mummy)
  el.innerHTML = `<header><h2>${mummy ? 'Mummy wala bill' : 'Tera thaila'}</h2><button class="x">Band kar</button></header>` + (b.length
    ? `<ul>${b.map(row).join('')}</ul><footer><p class="total"><span>Total</span><b>${rs(total)}</b></p>
      <label class="mum"><input type="checkbox" ${mummy ? 'checked' : ''}><span>Mummy ko dikhana hai</span></label>
      <p class="note">${mummy ? 'Sirf dikhane ke liye. Asli total yeh nahi hai.' : 'Ghar pe dikhane wala sasta bill.'}</p>
      <button class="btn red go" ${mummy ? 'disabled' : ''}>Checkout</button></footer>`
    : '<div class="empty"><p>Khaali hai.<br>Mahine ke end jaisa.</p><button class="btn red look">Kuch dekh le</button></div>')
  const on = (s, e, f) => el.querySelector(s)?.addEventListener(e, f)
  on('.x', 'click', () => el.close())
  on('.look', 'click', () => { el.close(); const s = document.querySelector('#shop'); if (s) goTo(s); else location.href = './#shop' })
  on('.mum input', 'change', e => { mummy = e.target.checked; paint(); el.querySelector('.mum input').focus() })
  on('.go', 'click', () => { location.href = 'checkout.html' })
  el.querySelectorAll('[data-k]').forEach(q => q.addEventListener('click', () => { const a = read(); a[q.dataset.k].qty += +q.dataset.d; write(a.filter(i => i.qty > 0)) }))
  clock()
}
export function mountBag() {
  el = document.createElement('dialog'); el.className = 'bag'; el.setAttribute('aria-label', 'Your bag'); document.body.append(el)
  el.addEventListener('click', e => { if (e.target === el) el.close() })
  el.addEventListener('close', () => { clearInterval(tick); document.documentElement.classList.remove('locked') })
  document.querySelectorAll('.open-bag').forEach(b => b.addEventListener('click', openBag)); paint()
}
