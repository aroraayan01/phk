import { SHOP, PRODUCTS, COLOURS, get, img, flat, rs, esc, firstPick } from './data.js'
import { openHaggle } from './haggle.js'
import { live } from './live.js'
// Googly eyes that sit on any product picture and follow the cursor.
export const eyesOn = p => { const [a, b, c, d, r] = p.eyes; return !r ? '' : [[a, b], [c, d]].map(([x, y], i) => `<span class="eye" style="left:${x * 100}%;top:${y * 100}%;width:${r * 200}%;--d:${i * 50}ms"><u></u></span>`).join('') }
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
    const io = new IntersectionObserver(es => es.forEach(e => e.target.classList.toggle('awake', e.isIntersecting)), { rootMargin: '-35% 0px -35% 0px' })
    document.querySelectorAll('.tile').forEach(t => io.observe(t))
  }
  document.addEventListener('click', e => { const b = e.target.closest('[data-haggle]'); if (b) { const p = get(b.dataset.haggle), f = firstPick(p); openHaggle(p, f.colour, f.size) } })
}
const tile = p => {
  const { colour, sold } = firstPick(p)
  return `<article class="tile ${p.bg}"><a href="product.php?p=${p.id}" aria-label="${esc(p.name)}, ${esc(p.what)}"><div class="pic"><img class="${flat(p, colour)}" src="${img(p.id, colour)}" alt="${esc(p.what)} in ${esc(COLOURS[colour][0].toLowerCase())}" width="900" height="1000" loading="lazy">${eyesOn(p)}</div></a>
  <p class="says" aria-hidden="true">${esc(p.says)}</p>
  <div class="info"><h3>${esc(p.name)}</h3><p>${esc(p.what)}</p><p class="rs">${rs(p.price)}</p>${sold ? '<button class="btn" disabled>Khatam</button>' : `<button class="btn" data-haggle="${p.id}" aria-label="Bargain for ${esc(p.name)}">Bargain kar</button>`}</div></article>`
}
export const tiles = (skip, n = 99) => PRODUCTS.filter(p => p.id !== skip).slice(0, n).map(tile).join('')

const Q = '<svg viewBox="0 0 120 150" aria-hidden="true"><path d="M30 40A30 30 0 1 1 72 66Q60 73 60 92" fill="none" stroke="currentColor" stroke-width="23"/><circle cx="60" cy="122" r="14.5" fill="currentColor"/></svg>'
export function chrome() {
  live()
  document.querySelector('#top').innerHTML = `<a class="logo" href="./" aria-label="Pagal hai kya, home">pagal hai kya${Q}</a><nav><a href="./#shop">Dukaan</a><a href="./#niyam">Niyam</a><button class="open-bag">Thaila <b class="bag-n">0</b></button></nav>`
  document.querySelector('#foot').innerHTML = `<div class="peek"><span class="eye"><u></u></span><span class="eye"><u></u></span></div><p class="deva" lang="hi">पागल है क्या?</p><div class="small"><a href="./#shop">Dukaan</a><a href="./#niyam">Niyam</a><a href="order.html">Mera order kahan hai?</a>${SHOP.sell ? '<a href="sell.php">Yahan bech</a>' : ''}${SHOP.policies ? '<a href="returns.php">Returns</a><a href="shipping.php">Shipping</a><a href="privacy.php">Privacy</a><a href="terms.php">Terms</a><a href="contact.php">Contact</a>' : ''}<span>pagalhaikya.com</span></div>`
}
