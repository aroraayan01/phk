import { LINES } from './data.js'
import { mountBag } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
keeper.say(LINES.policy[document.body.dataset.page])
