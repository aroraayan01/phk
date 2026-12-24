import { get, liked } from './data.js'
import { mountBag } from './bag.js'
import { chrome, tile, watch, wake } from './ui.js'
chrome(); mountBag()
const box = document.querySelector('#liked')
function show() {
  const all = liked().map(get)
  box.innerHTML = all.length ? `<h1 class="more top">Dil aa gaya</h1><section class="grid" aria-label="Pasand ki cheezein">${all.map(tile).join('')}</section>` : '<section class="void"><h1>Dil khaali hai</h1><p>Kisi cheez pe dil daba, woh yahan aa jayegi. Yeh list sirf is phone ya computer pe rehti hai.</p><a class="btn red" href="./#shop">Dukaan dekh</a></section>'
  wake()
}
show(); watch(); addEventListener('phk:liked', show)
