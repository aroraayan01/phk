import { get } from './data.js'
import { counter, Haggle } from './haggle.js'
import { mountBag } from './bag.js'
import { chrome, tiles, watch } from './ui.js'
chrome(); mountBag()
const hero = document.querySelector('#hero'), star = get('batua')
hero.innerHTML = counter(star, 'tan'); new Haggle(hero, star, { colour: 'tan' })
document.querySelector('#shop').innerHTML = tiles(); watch()
if (location.hash) document.querySelector(location.hash)?.scrollIntoView()
