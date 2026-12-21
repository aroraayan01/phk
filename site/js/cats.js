// Category tiles on the home page, and the category page that lists its products.
import { SHOP, PRODUCTS, rs, esc } from './data.js'
import { eyesOn, tile } from './ui.js'

export const CATS = SHOP.categories || []
export const catOf = id => CATS.find(c => c.id === id)
export const inCat = id => PRODUCTS.filter(p => p.cat === id)
const price = c => rs(c.from) + (c.count > 1 ? ' se' : ''), what = c => esc(c.what) + (c.count > 1 ? `, ${c.count} design` : '')

export const catTile = c => `<article class="tile cat ${c.bg}"><a href="category.php?c=${esc(c.id)}" aria-label="${esc(c.name)}, ${esc(c.what)}"><div class="pic"><img class="${c.photo ? 'photo' : c.flat ? 'flat' : ''}" src="${esc(c.img)}" alt="${esc(c.what)}" width="900" height="1000" loading="lazy">${eyesOn(c)}</div></a>
  <p class="says" aria-hidden="true">${esc(c.says)}</p>
  <div class="info"><h3>${esc(c.name)}</h3><p>${what(c)}</p><p class="rs">${price(c)}</p><a class="btn" href="category.php?c=${esc(c.id)}" aria-label="${esc(c.name)} dekh">Dekh</a></div></article>`
// the home grid: categories, or plain products if no category is set up yet
export const shopTiles = (skip = '') => (CATS.length ? CATS.filter(c => c.id !== skip).map(catTile) : PRODUCTS.map(tile)).join('')

export function categoryPage(c) {
  const list = inCat(c.id)
  return `<section class="pdp ${c.bg}">
  <div class="tile open"><div class="pic"><img class="${c.photo ? 'photo' : c.flat ? 'flat' : ''}" src="${esc(c.img)}" alt="${esc(c.what)}" width="900" height="1000">${eyesOn(c)}</div></div>
  <div class="buy"><a class="back" href="./#shop">Saari dukaan</a><h1>${esc(c.name)}</h1><p class="lead">${what(c)}</p><p class="quote">${esc(c.says)}</p>
    <p class="big">${price(c)}</p><div class="acts"><a class="btn red" href="#list">${list.length > 1 ? `${list.length} design dekh` : 'Dekh'}</a></div></div>
</section>
<section class="grid" id="list" aria-label="${esc(c.what)}">${list.map(tile).join('')}</section>
${CATS.length > 1 ? `<h2 class="more">Aur dekh</h2><section class="grid" aria-label="Other categories">${CATS.filter(x => x.id !== c.id).slice(0, 4).map(catTile).join('')}</section>` : ''}`
}
