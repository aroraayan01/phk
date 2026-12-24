// Walks the whole shop as every kind of person: a shopper, the owner, a staff login for each area, two sellers.
//   PHP=... sh test/walk.sh
import fs from 'fs'
import path from 'path'
import { BASE, once, page, who, ok, BROKEN, Person, sql, mails, plain, owner, FACTS, one, cat, buy, see, go, makeSeller, here, PHOTO, guest, price, end } from './person.mjs'

/* ------------------------------------------------ people */
const AREAS = ['orders', 'products', 'stock', 'customers', 'money', 'sellers', 'marketing', 'live', 'settings'], staff = {}
for (const a of AREAS) { await owner.post('/admin/team.php', { do: 'add', name: 'Staff ' + a, email: a + '@example.com', new: 'walk-pass-' + a, role: 'staff', 'areas[]': [a] }); staff[a] = new Person('staff: ' + a); ok(`staff with only ${a} signs in`, await staff[a].signIn(a + '@example.com', 'walk-pass-' + a)) }
const s1 = await makeSeller('Agra Works', 'agra@example.com'), s2 = await makeSeller('Bina Works', 'bina@example.com')
ok('two sellers have a product on sale', (await cat()).products.filter(p => p.by).length === 2)
await owner.post('/admin/coupons.php', { do: 'add', code: 'WALK10', kind: 'pct', value: '10', per_phone: '', ends: '' })

/* ------------------------------------------------ every link each person can see must open */
const mix = await buy([one('batua'), one(s1.slug, { colour: 'kala', qty: 2 })], { coupon: 'WALK10' })
await guest.api('ping', { v: 'walkwalkwalkwalk0001', p: 'product', s: 'batua', n: true, b: 1, bv: 1499 })
const orders = [mix, (await see(mix)).others[0]]; await go(orders[0], 'confirmed'); await go(orders[1], 'confirmed', 'shipped', 'delivered')
async function crawl(p, from) {
  const seen = new Set(), todo = [from], bad = []
  while (todo.length && seen.size < 400) {
    const url = todo.shift(), key = url.replace(/[?&](page|csrf)=[^&]*/g, ''); if (seen.has(key)) continue; seen.add(key)
    const r = await p.get(url)
    if (r.code >= 400 || BROKEN.test(r.text)) bad.push(`${url} ${r.code}`)
    if (r.to && !r.to.startsWith('http')) todo.push(new URL(r.to, BASE + url).pathname + new URL(r.to, BASE + url).search)
    if (!r.type.includes('html')) continue
    for (const [, h] of r.text.matchAll(/<(?:a|img|link|script)\b[^>]*?\s(?:href|src)="([^"#]+)/g)) {
      const u = new URL(h.replaceAll('&amp;', '&'), BASE + url); if (u.origin === BASE && !/[?&]csv=/.test(u.search) || u.origin === BASE && seen.size < 60) todo.push(u.pathname + u.search)
    }
  }
  return { count: seen.size, bad }
}
for (const [p, from] of [[guest, '/'], [owner, '/admin/'], ...Object.values(staff).map(x => [x, '/admin/']), [s1, '/admin/']]) { const r = await crawl(p, from); ok(`${p.name}: every link opens (${r.count})`, !r.bad.length, r.bad.slice(0, 12).join('  ')) }

/* ------------------------------------------------ nobody reaches what isn't theirs, by typing addresses or posting */
const ADMIN = { 'orders.php': 'orders', 'products.php': 'products', 'categories.php': 'products', 'category.php': 'products', 'inventory.php': 'stock', 'customers.php': 'customers', 'reports.php': 'money', 'sellers.php': 'sellers', 'coupons.php': 'marketing', 'waiting.php': 'marketing', 'live.php': 'live', 'visitors.php': 'live', 'settings.php': 'settings', 'team.php': '', 'activity.php': '', 'reviews.php': 'products' }
for (const [a, p] of Object.entries(staff)) { const wrong = []; for (const [url, need] of Object.entries(ADMIN)) { if (!fs.existsSync(path.join(here, '../site/admin', url))) continue; const c = (await p.get('/admin/' + url)).code; if ((c === 200) !== (need === a)) wrong.push(`${url} ${c}`); const w = (await p.post('/admin/' + url, { do: 'clear' })).code; if (need !== a && w !== 403) wrong.push(`post ${url} ${w}`) } ok(`staff with ${a}: only their pages open`, !wrong.length, wrong.join('  ')) }
await owner.post('/admin/settings.php', FACTS)   // the staff login with Settings just emptied them, as it may
ok('one seller cannot see or touch another\'s product', (await s2.get('/admin/product.php?id=' + s1.slug)).to === '/admin/products.php' && (await s2.post('/admin/product.php?id=' + s1.slug, { do: 'delete' }), (await cat()).products.some(p => p.id === s1.slug)))
ok('one seller cannot see or move another\'s order', (await s2.get(page(orders[1]))).to === '/admin/orders.php' && (await s2.post(page(orders[1]), { to: 'returned' }), (await see(orders[1])).status === 'delivered'))
ok('one seller cannot open another\'s invoice', (await s2.get('/admin/invoice.php?ref=' + orders[1].ref)).to === '/admin/orders.php')
{ const pid = sql('SELECT id FROM products WHERE slug = ?', s1.slug)[0].id; await s2.post('/admin/inventory.php', { 'r[1][pid]': String(pid), 'r[1][ckey]': 'kala', 'r[1][size]': '', 'r[1][was]': '48', 'r[1][count]': '0', all: '1' }); await s2.post('/admin/products.php', { do: 'toggle', id: String(pid) }); ok('one seller cannot change another\'s stock or hide their product', (await cat()).products.find(p => p.id === s1.slug)?.stock.kala[''] === 9) }
await s1.post(page(orders[1]), { do: 'refund', amount: '100', on: '2026-12-20', how: '' }); ok('a seller cannot record a refund', !(await see(orders[1])).refund)
await staff.orders.post(page(orders[1]), { do: 'refund', amount: '100', on: '2026-12-20', how: '' }); ok('nor can staff without Money', !(await see(orders[1])).refund)
// the privacy page: the maker gets name, address, phone and order, "and nothing else"
await guest.api('track', { token: orders[1].token, return: { reason: 'mind', upi: 'riya@okaxis' } })
const sv = (await s1.get(page(orders[1]))).text, scsv = (await s1.get('/admin/orders.php?csv=1')).text
ok('a seller does not see the customer\'s email', !sv.includes('riya@example.com') && !scsv.includes('riya@example.com')); ok('a seller does not see the customer\'s UPI ID', !sv.includes('riya@okaxis'))
ok('a seller does not see the shop\'s note about them', !(await s1.get('/admin/account.php')).text.includes('SECRET NOTE'))

/* ------------------------------------------------ money: cash on delivery */
const rto = await buy(one('kandha')); await go(rto, 'confirmed', 'shipped', 'returned')
ok('a parcel nobody accepted: no refund offered', !(await owner.get(page(rto))).text.includes('name="do" value="refund"')); await owner.post(page(rto), { do: 'refund', amount: '3499', on: '2026-12-20', how: '' }); ok('and none can be recorded, since they never paid', !(await see(rto)).refund)
const can = await buy(one('kandha')); await guest.api('track', { token: can.token, cancel: true }); await owner.post(page(can), { do: 'refund', amount: '100', on: '2026-12-20', how: '' }); ok('a cancelled order was never paid either', !(await see(can)).refund)
const mind = await buy(one('kandha')); await go(mind, 'confirmed', 'shipped', 'delivered'); await guest.api('track', { token: mind.token, return: { reason: 'mind' } }); await go(mind, 'returned')
ok('changed their mind: the refund leaves out delivery, as the policy says', new RegExp(`name="amount" value="${price.kandha}"`).test((await owner.get(page(mind))).text), (await owner.get(page(mind))).text.match(/name="amount" value="\d+"/)?.[0])
const dmg = await buy(one('kandha')); await go(dmg, 'confirmed', 'shipped', 'delivered'); await guest.api('track', { token: dmg.token, return: { reason: 'damaged' } })
ok('damaged: not put back in stock unless asked', !/name="restock" value="1" checked/.test((await owner.get(page(dmg))).text)); await go(dmg, 'returned')
ok('damaged: the refund includes delivery', new RegExp(`name="amount" value="${price.kandha + 80}"`).test((await owner.get(page(dmg))).text))

/* ------------------------------------------------ the return window */
const win = await buy(one('kandha')); await go(win, 'confirmed', 'shipped', 'delivered')
sql("UPDATE order_events SET at = datetime('now', '-6 days') WHERE order_id = (SELECT id FROM orders WHERE ref = ?)", win.ref)
await guest.api('track', { token: win.token, return: { reason: 'mind' } }); await owner.post(page(win), { to: 'delivered', why: 'It was used' })
let w = await see(win); ok('a refused return cannot be asked again and again', w.canReturn.length === 0, w.canReturn.join())
ok('the customer sees that it was refused, and why', (w.refused || '').includes('It was used'))
const late = await buy(one('kandha')); await go(late, 'confirmed', 'shipped', 'delivered'); sql("UPDATE order_events SET at = datetime('now', '-8 days') WHERE order_id = (SELECT id FROM orders WHERE ref = ?)", late.ref)
ok('after 7 days nothing can be returned', (await see(late)).canReturn.length === 0)

/* ------------------------------------------------ a deleted product must not hand its number to the next one */
const add = async name => { const r = await owner.post('/admin/product.php', { category: 'jhola', name, what: 'Pouch', price: '500', floor: '400', bg: 'mint', says: '', size: '', fits: '', sizes: '', eyes: '[]', active: '1', 'c[0][key]': '', 'c[0][name]': 'Tan', 'c[0][hex]': '#b8621f', 'c[0][stock][_]': '10' }, [['photo[0]', PHOTO]]); const s = r.to.split('id=')[1]; price[s] = 500; return s }
const gone = await add('Purana Maal'), old = await buy(one(gone, { qty: 3 })); await owner.post('/admin/product.php?id=' + gone, { do: 'delete' }); const fresh = await add('Naya Maal')
await guest.api('track', { token: old.token, cancel: true }); ok('cancelling an old order does not add stock to a new product', sql('SELECT qty FROM stock s JOIN products p ON p.id = s.product_id WHERE p.slug = ?', fresh)[0].qty === 10, JSON.stringify(sql('SELECT qty FROM stock s JOIN products p ON p.id = s.product_id WHERE p.slug = ?', fresh)))

/* ------------------------------------------------ an invoice must not change after it is made */
const inv = await buy(one('batua')); await go(inv, 'confirmed'); const cut = h => plain(h.split('<article')[1].split('</article>')[0]), was = cut((await owner.get('/admin/invoice.php?ref=' + inv.ref)).text)
await owner.post('/admin/settings.php', { ...FACTS, business_name: 'New Name', business_address: 'Elsewhere', gst_rate: '5' }); ok('an old invoice stays as it was when settings change', cut((await owner.get('/admin/invoice.php?ref=' + inv.ref)).text) === was); await owner.post('/admin/settings.php', FACTS)

/* ------------------------------------------------ messages */
const msg = await buy(one('batua'), { email: 'mail@example.com' }); await owner.post(page(msg), { to: 'cancelled', why: 'Out of stock, sorry' })
ok('the customer is emailed when the shop cancels', /To: mail@example\.com[^]*?Out of stock, sorry/.test(mails())); ok('and sees why on their order page', JSON.stringify(await see(msg)).includes('Out of stock, sorry'))
ok('WhatsApp text fits the stage of the order', !decodeURIComponent((await owner.get(page(late))).text.match(/wa\.me\/91\d+\?text=([^"]+)/)[1]).includes('Confirm karun'))

/* ------------------------------------------------ a big stock page */
{ const f = new URLSearchParams(), pg = (await owner.get('/admin/inventory.php')).text; f.set('csrf', pg.match(/name="csrf" value="([a-f0-9]{64})"/)[1]); const pid = sql("SELECT id FROM products WHERE slug = 'kandha'")[0].id
  for (let i = 1; i <= 200; i++) for (const k of ['pid', 'ckey', 'size', 'was', 'sku', 'count', 'low']) f.append(`r[${i}][${k}]`, i === 200 && k === 'pid' ? String(pid) : i === 200 && k === 'ckey' ? 'tan' : i === 200 && k === 'count' ? '7' : k === 'pid' ? '999999' : '')
  f.set('why', 'received'); f.set('all', '1'); const r = await owner.get('/admin/inventory.php', { method: 'POST', body: f }), said = plain((await owner.get(r.to)).text.match(/class="flash.*?<\/p>/)?.[0] ?? '')
  ok('200 stock rows at once: saved, or the team is told it was not', (await cat()).products.find(p => p.id === 'kandha').stock.tan?.[''] === 7 || /too many/i.test(said), said) }

end()
