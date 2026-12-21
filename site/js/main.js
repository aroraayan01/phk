import { PRODUCTS, LINES, firstPick } from './data.js'
import { counter, Haggle } from './haggle.js'
import { Shopkeeper } from './shopkeeper.js'
import { mountBag } from './bag.js'
import { chrome, watch } from './ui.js'
import { shopTiles } from './cats.js'
chrome(); mountBag()
// the first product in the admin list is the one you bargain for at the top
const hero = document.querySelector('#hero'), star = PRODUCTS.find(p => !firstPick(p).sold)
if (star) { const { colour, size } = firstPick(star); hero.innerHTML = counter(star, colour); new Haggle(hero, star, { colour, size }) }
else { hero.innerHTML = '<p class="words"></p><canvas></canvas>'; new Shopkeeper(hero.querySelector('canvas'), hero.querySelector('.words')).say(LINES.empty) }
document.querySelector('#shop').innerHTML = shopTiles(); watch()
if (location.hash) document.querySelector(location.hash)?.scrollIntoView()
