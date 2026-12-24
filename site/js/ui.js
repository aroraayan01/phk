import { SHOP, PRODUCTS, COLOURS, get, img, flat, rs, esc, firstPick, liked, like } from './data.js'
import { openHaggle } from './haggle.js'
import { live } from './live.js'
import { smooth } from './smooth.js'
// Googly eyes that sit on any product picture and follow the cursor.
export const eyesOn = p => { const [a, b, c, d, r] = p.eyes; return !r ? '' : [[a, b], [c, d]].map(([x, y], i) => `<span class="eye" style="left:${x * 100}%;top:${y * 100}%;width:${r * 200}%;--d:${i * 50}ms"><u></u></span>`).join('') }
// on phones: tiles added later wake up too
let io = null
export const wake = () => io && document.querySelectorAll('.tile').forEach(t => io.observe(t))
export function watch() {
  let x = 0, y = 0, queued = false
  const go = () => {
    queued = false
    document.querySelectorAll('.eye u').forEach(u => {
      const r = u.parentNode.getBoundingClientRect()
      if (r.bottom < -50 || r.top > innerHeight + 50 || !r.width) return
      const dx = x - r.left - r.width / 2, dy = y - r.top - r.height / 2, d = Math.hypot(dx, dy) || 1, k = Math.min(1, d / 120) * 40
      u.style.transform = `translate(${dx / d * k}%,${dy / d * k}%)`
    })
  }
  addEventListener('pointermove', e => { x = e.clientX; y = e.clientY; if (!queued) { queued = true; requestAnimationFrame(go) } }, { passive: true })
  // no cursor on phones: whatever is in the middle of the screen wakes up
  if (matchMedia('(hover: none)').matches) {
    io = new IntersectionObserver(es => es.forEach(e => e.target.classList.toggle('awake', e.isIntersecting)), { rootMargin: '-35% 0px -35% 0px' })
    wake()
  }
  document.addEventListener('click', e => { const b = e.target.closest('[data-haggle]'); if (b) { const p = get(b.dataset.haggle), f = firstPick(p); openHaggle(p, f.colour, f.size) } })
}
const HEART = '<svg viewBox="0 0 24 22" aria-hidden="true"><path d="M12 20.5C5 15 1.8 11.4 1.8 7.3A5.3 5.3 0 0 1 12 5a5.3 5.3 0 0 1 10.2 2.3c0 4.1-3.2 7.7-10.2 13.2z"/></svg>'
export const heart = p => `<button class="heart" data-like="${p.id}" aria-pressed="${liked().includes(p.id)}" aria-label="${esc(p.name)} dil mein rakh">${HEART}</button>`
const count = () => document.querySelectorAll('.like-n').forEach(b => { const n = liked().length; b.textContent = n; b.hidden = !n })
document.addEventListener('click', e => {
  const b = e.target.closest('[data-like]'); if (!b) return
  const on = like(b.dataset.like); document.querySelectorAll(`[data-like="${b.dataset.like}"]`).forEach(x => x.setAttribute('aria-pressed', on)); count(); dispatchEvent(new Event('phk:liked'))
})
export const tile = p => {
  const { colour, sold } = firstPick(p)
  return `<article class="tile ${p.bg}"><a href="product.php?p=${p.id}" aria-label="${esc(p.name)}, ${esc(p.what)}"><div class="pic"><img class="${flat(p, colour)}" src="${img(p.id, colour)}" alt="${esc(p.what)} in ${esc(COLOURS[colour][0].toLowerCase())}" width="900" height="1000" loading="lazy">${eyesOn(p)}</div></a>${heart(p)}
  <p class="says" aria-hidden="true">${esc(p.says)}</p>
  <div class="info"><h3>${esc(p.name)}</h3><p>${esc(p.what)}</p><p class="rs">${rs(p.price)}${p.stars ? ` <small aria-label="5 mein se ${p.stars} star">★ ${p.stars}</small>` : ''}</p>${sold ? `<a class="btn" href="product.php?p=${p.id}" aria-label="${esc(p.name)} khatam hai, wapas aane pe bata dun">Khatam</a>` : `<button class="btn" data-haggle="${p.id}" aria-label="Bargain for ${esc(p.name)}">Bargain kar</button>`}</div></article>`
}
export const tiles = (skip, n = 99) => PRODUCTS.filter(p => p.id !== skip).slice(0, n).map(tile).join('')

export function chrome() {
  smooth()
  live()
  document.querySelector('#top').innerHTML = `<a class="logo" href="./" aria-label="Pagal hai kya, home"><img src="img/brand/phk-logo.svg" alt="" width="559" height="377"><span>pagal hai kya?</span></a><nav><a href="./#shop">Dukaan</a><a href="order.html">Mera order</a><a href="help.php">Madad</a><a class="dil" href="liked.html" aria-label="Dil mein rakhi cheezein">${HEART}<b class="like-n" hidden></b></a><button class="open-bag">Thaila <b class="bag-n">0</b></button></nav>`
  document.querySelector('#foot').innerHTML = `<div class="peek"><span class="eye"><u></u></span><span class="eye"><u></u></span></div><p class="deva" lang="hi">पागल है क्या?</p><div class="small"><a href="./#shop">Dukaan</a><a href="./#niyam">Niyam</a><a href="order.html">Mera order kahan hai?</a><a href="account.html">Mera khaata</a><a href="liked.html">Dil wali list</a><a href="help.php">Madad</a>${SHOP.sell ? '<a href="sell.php">Yahan bech</a>' : ''}${SHOP.policies ? '<a href="returns.php">Returns</a><a href="shipping.php">Shipping</a><a href="privacy.php">Privacy</a><a href="terms.php">Terms</a><a href="contact.php">Contact</a>' : ''}<span>pagalhaikya.com</span></div>`
  count()
}
