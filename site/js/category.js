import { mountBag } from './bag.js'
import { chrome, watch } from './ui.js'
import { catOf, categoryPage } from './cats.js'
chrome(); mountBag()
const c = catOf(new URLSearchParams(location.search).get('c'))
if (!c) location.replace('./#shop')
else { document.title = `${c.name}, ${c.what.toLowerCase()} | Pagal Hai Kya?`; document.querySelector('#category').innerHTML = categoryPage(c); watch() }
