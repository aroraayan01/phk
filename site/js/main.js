import { PRODUCTS, COLOURS, LINES, firstPick, esc } from './data.js'
import { counter, Haggle } from './haggle.js'
import { Shopkeeper } from './shopkeeper.js'
import { mountBag } from './bag.js'
import { chrome, watch, wake, tile } from './ui.js'
import { shopTiles, catOf, filters, sift } from './cats.js'
chrome(); mountBag()
// the first product in the admin list is the one you bargain for at the top
const hero = document.querySelector('#hero'), star = PRODUCTS.find(p => !firstPick(p).sold)
if (star) { const { colour, size } = firstPick(star); hero.innerHTML = counter(star, colour); new Haggle(hero, star, { colour, size }) }
else { hero.innerHTML = '<p class="words"></p><canvas></canvas>'; new Shopkeeper(hero.querySelector('canvas'), hero.querySelector('.words')).say(LINES.empty) }
const grid = document.querySelector('#shop'); grid.innerHTML = shopTiles(); watch()
// search: every word has to be somewhere in the name, the kind, the category, the colours or the maker
const box = document.querySelector('#search'), field = box.querySelector('input'), hits = box.querySelector('.hits')
const words = p => [p.name, p.what, p.says, p.by, catOf(p.cat)?.name, catOf(p.cat)?.what, ...p.colours.map(c => COLOURS[c][0])].join(' ').toLowerCase()
const all = PRODUCTS.map(p => [p, words(p)])
const sieve = document.querySelector('#sieve'); let was = ''
const look = () => {
  const ask = field.value.trim().toLowerCase().split(/\s+/).filter(Boolean)
  const found = ask.length ? all.filter(([, w]) => ask.every(a => w.includes(a) || (a.length > 3 && a.endsWith('s') && w.includes(a.slice(0, -1))))).map(([p]) => p) : null
  const key = ask.join(' '); if (key !== was) { was = key; sieve.innerHTML = found ? filters(found) : '' }
  const f = sieve.querySelector('form'), show = f ? sift(found, f) : found; if (f) f.querySelector('.hits').textContent = show.length === found.length ? '' : `${show.length} dikha raha hoon`
  grid.innerHTML = show ? show.map(tile).join('') : shopTiles(); wake()
  hits.innerHTML = !found ? '' : found.length ? `${found.length} ${found.length === 1 ? 'cheez mili' : 'cheezein mili'}` : `"${esc(field.value.trim())}" nahi hai. Kuch aur dhoond.`
}
box.hidden = PRODUCTS.length < 6
field.addEventListener('input', look); sieve.addEventListener('change', look); sieve.addEventListener('submit', e => e.preventDefault()); box.addEventListener('submit', e => { e.preventDefault(); field.blur(); grid.scrollIntoView() })
if (field.value) look()   // the browser puts the words back when someone comes back to this page
if (location.hash) document.querySelector(location.hash)?.scrollIntoView()
