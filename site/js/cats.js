// Category tiles on the home page, and the category page that lists its products.
import { SHOP, PRODUCTS, COLOURS, rs, esc, firstPick } from './data.js'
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

// sort and filter, for lists long enough to need it. Only what this list really has is offered.
const SORTS = { '': 'Dukaan ki pasand', low: 'Sasta pehle', high: 'Mehenga pehle', stars: 'Sabse accha rating' }
export function filters(list) {
  if (list.length < 4) return ''
  const colours = [...new Set(list.flatMap(p => p.colours))], sizes = [...new Set(list.flatMap(p => p.sizes))], tops = [500, 1000, 2000, 3000, 5000].filter(n => list.some(p => p.price <= n) && list.some(p => p.price > n))
  const pick = (name, label, opts) => (opts.length > 1 ? `<label>${label}<select name="${name}">${opts.map(([v, t]) => `<option value="${esc(v)}">${esc(t)}</option>`).join('')}</select></label>` : '')
  return `<form class="filters" aria-label="Chhaant le">${pick('sort', 'Kaise dikhaun', Object.entries(SORTS).filter(([k]) => k !== 'stars' || list.some(p => p.stars)))}${colours.length > 1 ? pick('colour', 'Colour', [['', 'Saare'], ...colours.map(k => [k, COLOURS[k][0]])]) : ''}${sizes.length > 1 ? pick('size', 'Size', [['', 'Saare'], ...sizes.map(s => [s, s])]) : ''}${tops.length ? pick('top', 'Kitne tak', [['', 'Kitna bhi'], ...tops.map(n => [n, rs(n) + ' tak'])]) : ''}${list.some(p => firstPick(p).sold) ? '<label class="only"><input type="checkbox" name="have"> Khatam wale mat dikha</label>' : ''}<p class="hits" role="status"></p></form>`
}
export function sift(list, f) {
  const v = k => f.elements[k]?.value || '', by = { low: (a, b) => a.price - b.price, high: (a, b) => b.price - a.price, stars: (a, b) => (b.stars || 0) - (a.stars || 0) }[v('sort')]
  const has = p => (!v('colour') || p.colours.includes(v('colour'))) && (!v('size') || p.sizes.includes(v('size'))) && (!v('top') || p.price <= +v('top')) && (!f.elements.have?.checked || !firstPick(p).sold)
    && (!(v('colour') || v('size')) || !f.elements.have?.checked || p.colours.some(c => (!v('colour') || c === v('colour')) && (p.sizes.length ? p.sizes : ['']).some(s => (!v('size') || s === v('size')) && (p.stock[c]?.[s] ?? 9) > 0)))
  const out = list.filter(has); return by ? out.sort(by) : out
}
export function categoryPage(c) {
  const list = inCat(c.id)
  return `<section class="pdp ${c.bg}">
  <div class="tile open"><div class="pic"><img class="${c.photo ? 'photo' : c.flat ? 'flat' : ''}" src="${esc(c.img)}" alt="${esc(c.what)}" width="900" height="1000">${eyesOn(c)}</div></div>
  <div class="buy"><a class="back" href="./#shop">Saari dukaan</a><h1>${esc(c.name)}</h1><p class="lead">${what(c)}</p><p class="quote">${esc(c.says)}</p>
    <p class="big">${price(c)}</p><div class="acts"><a class="btn red" href="#list">${list.length > 1 ? `${list.length} design dekh` : 'Dekh'}</a></div></div>
</section>
${filters(list)}<section class="grid" id="list" aria-label="${esc(c.what)}">${list.map(tile).join('')}</section>
${CATS.length > 1 ? `<h2 class="more">Aur dekh</h2><section class="grid" aria-label="Other categories">${CATS.filter(x => x.id !== c.id).slice(0, 4).map(catTile).join('')}</section>` : ''}`
}
