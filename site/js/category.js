import { mountBag } from './bag.js'
import { chrome, watch, wake, tile } from './ui.js'
import { catOf, inCat, categoryPage, sift } from './cats.js'
chrome(); mountBag()
const c = catOf(new URLSearchParams(location.search).get('c'))
if (!c) location.replace('./#shop')
else { document.title = `${c.name}, ${c.what.toLowerCase()} | Pagal Hai Kya?`; document.querySelector('#category').innerHTML = categoryPage(c); watch(); sorting() }
function sorting() {
  const f = document.querySelector('.filters'), all = inCat(c.id); if (!f) return
  const go = () => { const got = sift(all, f); document.querySelector('#list').innerHTML = got.map(tile).join(''); wake(); f.querySelector('.hits').textContent = got.length === all.length ? '' : got.length ? `${got.length} ${got.length === 1 ? 'cheez mili' : 'cheezein mili'}` : 'Aisa kuch nahi hai. Thoda kam nakhre kar.' }
  f.addEventListener('change', go); f.addEventListener('submit', e => e.preventDefault()); go()   // the browser puts the choices back when someone comes back
}
