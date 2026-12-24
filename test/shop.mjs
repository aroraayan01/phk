// End-to-end check of ordering and the admin panel against a throwaway local shop.
//   node test/shop.mjs http://127.0.0.1:8181 test@example.com <password>
// Never point this at the live site: it places orders and edits products.
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
const [, , BASE, EMAIL, PASS] = process.argv, here = path.dirname(fileURLToPath(import.meta.url))
if (!/127\.0\.0\.1|localhost/.test(BASE || '')) { console.error('Local addresses only'); process.exit(1) }
let fails = 0, done = 0, jar = ''
const ok = (name, yes, info = '') => { done++; if (!yes) { fails++; console.log('FAIL', name, info) } else console.log('  ok', name) }
const call = async (url, o = {}) => { const r = await fetch(BASE + url, { redirect: 'manual', ...o, headers: { ...(o.jar === false ? {} : { Cookie: jar }), ...o.headers } }); const c = r.headers.getSetCookie?.().map(x => x.split(';')[0]).filter(x => !x.endsWith('=')); if (o.jar !== false && c?.length) jar = c.at(-1); return { code: r.status, to: r.headers.get('location'), text: await r.text() } }
const api = async (name, body, o = {}) => { const r = await call(`/api/${name}.php`, { method: 'POST', body: JSON.stringify(body), headers: { 'Content-Type': 'application/json', 'X-PHK': '1' }, jar: o.admin ? undefined : false }); return { code: r.code, ...JSON.parse(r.text) } }
const csrf = async page => (await call(page)).text.match(/name="csrf" value="([a-f0-9]{64})"/)?.[1]
const form = async (page, data, files = []) => { const f = new FormData(); f.set('csrf', data.csrf ?? await csrf(page)); for (const [k, v] of Object.entries(data)) if (k !== 'csrf') for (const x of [v].flat()) f.append(k, x); for (const [k, p, type] of files) f.set(k, new Blob([fs.readFileSync(p)], { type }), path.basename(p)); return call(page, { method: 'POST', body: f }) }
const catalog = async () => JSON.parse((await call('/api/catalog.php', { jar: false })).text)
const rsf = n => '₹' + n.toLocaleString('en-IN')
let n = 0; const once = () => `test-${Date.now()}-${String(n++).padStart(6, '0')}`
const who = { name: 'Test Grahak', phone: '+91 98765 43210', pincode: '110001', line: '12, Test Gali, Karol Bagh', landmark: 'Mandir', city: 'Delhi', state: 'Delhi', email: '' }
const bag = (x = {}) => [{ id: 'batua', colour: 'tan', size: '', qty: 1, price: 1499, ...x }]
const order = (x = {}, o) => api('order', { ...who, once: once(), items: bag(), ...x }, o)
const settings = x => form('/admin/settings.php', { delivery_fee: '0', free_over: '0', blocked_pins: '', support_phone: '', notify_email: '', business_name: 'PHK', gstin: '', business_address: '', ...x })

// shop closed, and nobody gets in without signing in
ok('catalogue has 8 products', (await catalog()).products.length === 8)
let cats = (await catalog()).categories; ok('8 categories, one product each, made from the old products', cats.length === 8 && cats.every(c => c.count === 1) && cats[0].id === 'batua' && cats[0].what === 'Wallets', JSON.stringify(cats.map(c => [c.id, c.count])))
ok('each product knows its category', (await catalog()).products.every(z => z.cat === z.id))
ok('a category page opens', (await call('/category.php?c=kandha', { jar: false })).text.includes('Kandha, sling bags')); ok('an unknown category goes to the shop', (await call('/category.php?c=nope', { jar: false })).to === './#shop')
ok('closed shop refuses orders', (await order()).code === 403)
for (const p of ['', 'orders.php', 'orders.php?csv=1', 'order.php?ref=x', 'products.php', 'product.php', 'settings.php', 'team.php', 'inventory.php', 'inventory.php?csv=1', 'customers.php?csv=1', 'sellers.php', 'seller.php?id=1', 'coupons.php', 'live.php', 'visitors.php', 'reports.php', 'invoice.php?ref=x', 'activity.php', 'account.php', 'earnings.php'])
  ok(`admin/${p} needs sign-in`, (await call('/admin/' + p, { jar: false })).to === '/admin/login.php')
ok('wrong password refused', (await form('/admin/login.php', { email: EMAIL, password: 'nope' })).text.includes('password is not right'))
const before = jar; ok('one login: no email box', !(await call('/admin/login.php')).text.includes('name="email"')); ok('one login: the password is enough', (await form('/admin/login.php', { password: PASS })).to === '/admin/')
ok('session id changes at sign-in', before !== jar)
ok('form without its token is refused', (await form('/admin/settings.php', { csrf: 'x', shop_open: '1' })).code === 400)
const t = await order({}, { admin: true }); ok('admin can place a test order while closed', t.code === 200, JSON.stringify(t))
ok('it is marked as a test', (await api('track', { token: t.token })).test === true)

// open the shop
await settings({ shop_open: '1', delivery_fee: '80', free_over: '2000', blocked_pins: '744' })
ok('shop is open', (await catalog()).open === true)
for (const [k, v] of [['name', ''], ['phone', '12345'], ['pincode', '012345'], ['pincode', '744101'], ['line', 'x'], ['city', ''], ['state', 'Narnia'], ['email', 'not-an-email']]) { const r = await order({ [k]: v }); ok(`bad ${k} "${v}" refused`, r.code === 422 && !!r.fields?.[k]) }
const a = await order(); ok('order placed', a.code === 200 && /^PHK-[A-Z0-9]{6}$/.test(a.ref), JSON.stringify(a))
let o = await api('track', { token: a.token }); ok('total = price + delivery', o.total === 1579 && o.delivery === 80, JSON.stringify(o.total)); ok('phone is cleaned', o.phone === '9876543210')
o = await api('track', { token: (await order({ items: bag({ qty: 2 }) })).token }); ok('free delivery over the limit', o.total === 2998 && o.delivery === 0)

// prices the browser claims
o = await api('track', { token: (await order({ items: bag({ price: 1099 }) })).token }); ok('a fair bargain is honoured', o.subtotal === 1099)
for (const price of [1098, 1, 0, -500, 99999, 'abc']) { const r = await order({ items: bag({ price }) }); ok(`price ${price} refused and corrected`, r.code === 409 && r.fix?.[0].price === 1499) }
ok('negative quantity cannot lower the total', (await api('track', { token: (await order({ items: bag({ qty: -5 }) })).token })).subtotal === 1499)
ok('unknown product refused', (await order({ items: bag({ id: 'nope' }) })).code === 409); ok('belt needs a real size', (await order({ items: [{ id: 'peti', colour: 'tan', size: '99', qty: 1, price: 1299 }] })).code === 409)
ok('empty bag refused', (await order({ items: [] })).code === 422)
const same = once(), [x, y] = [await order({ once: same }), await order({ once: same })]; ok('a double tap makes one order', x.ref === y.ref)
ok('a plain form from another site is refused', (await call('/api/order.php', { method: 'POST', body: new URLSearchParams({ name: 'x' }), jar: false })).code === 400)

// tracking and cancelling
ok('find by number and phone', (await api('track', { ref: a.ref.slice(4).toLowerCase(), phone: '09876543210' })).ref === a.ref); ok('wrong phone finds nothing', (await api('track', { ref: a.ref, phone: '9999999999' })).code === 404)

// stock: save the product with 2 tan left
const save = (x = {}, files = []) => form('/admin/product.php?id=batua', { category: 'batua', name: 'Batua', what: 'Bifold wallet', price: '1499', floor: '1099', bg: 'sky', says: 'Hi "you" <b>', size: '11 cm', fits: '8 cards', sizes: '', eyes: '[0.3,0.3,0.5,0.3,0.06]', active: '1', 'c[0][key]': 'tan', 'c[0][name]': 'Tan', 'c[0][hex]': '#b8621f', 'c[0][stock][_]': '', ...x }, files)
let r = await save({ 'c[0][stock][_]': '2' }); ok('product saves', r.code === 302, r.text.match(/role="alert">(.*?)<\/div>/)?.[1])
let p = (await catalog()).products.find(z => z.id === 'batua'); ok('stock reaches the shop', p.stock.tan?.[''] === 2, JSON.stringify(p.stock)); ok('removed colours are gone', p.colours.join() === 'tan')
ok('cannot buy 3 of 2', (await order({ items: bag({ qty: 3 }) })).fix?.[0].left === 2)
const race = await Promise.all([1, 2, 3, 4].map(() => order())); ok('4 buyers, 2 in stock: exactly 2 succeed', race.filter(z => z.code === 200).length === 2, race.map(z => z.code).join()); ok('sold out shows in the shop', (await catalog()).products[0].stock.tan[''] === 0)
const mine = race.find(z => z.code === 200); ok('customer can cancel', (await api('track', { token: mine.token, cancel: true })).status === 'cancelled'); ok('stock comes back', (await catalog()).products[0].stock.tan[''] === 1); ok('cannot cancel twice', (await api('track', { token: mine.token, cancel: true })).code === 409); ok('stock came back only once', (await catalog()).products[0].stock.tan[''] === 1)

// an order arrives while the product page is open: saving must not undo it
const tan = async () => (await catalog()).products[0].stock.tan['']
await save({ 'c[0][stock][_]': '5', 'c[0][was][_]': '1' }); await order(); await save({ 'c[0][stock][_]': '5', 'c[0][was][_]': '5' }); ok('saving a product keeps sales made meanwhile', await tan() === 4)
await save({ 'c[0][stock][_]': '8', 'c[0][was][_]': '4' }); ok('a typed stock number wins', await tan() === 8)

// admin moves an order along
const page = `/admin/order.php?ref=${a.ref}`, status = async () => (await api('track', { token: a.token })).status
ok('cannot skip a step', (await form(page, { to: 'delivered' }), await status()) === 'new'); await form(page, { to: 'confirmed' }); ok('confirmed', await status() === 'confirmed')
await form(page, { to: 'shipped', courier: 'Delhivery', tracking: 'DL123' }); o = await api('track', { token: a.token }); ok('shipped with tracking', o.status === 'shipped' && o.tracking === 'DL123'); ok('customer cannot cancel after shipping', (await api('track', { token: a.token, cancel: true })).code === 409); await form(page, { to: 'delivered' }); ok('delivered', await status() === 'delivered')
await form('/admin/settings.php', { csrf: await csrf('/admin/settings.php') }); await settings({ shop_open: '1' })
const evil = await order({ name: '=HYPERLINK("x")', line: '<script>alert(1)</script> gali' }), ep = (await call(`/admin/order.php?ref=${evil.ref}`)).text; ok('customer text cannot run in the admin', !ep.includes('<script>alert(1)') && ep.includes('&lt;script&gt;'))
const csv = (await call('/admin/orders.php?csv=1')).text; ok('Excel download cannot run formulas', csv.includes(`'=HYPERLINK`)); ok('search finds an order', (await call('/admin/orders.php?q=' + a.ref)).text.includes(a.ref))

// new product with photo uploads
const photo = path.join(here, '../site/img/p/jhola-tan.webp'), base = { category: 'jhola', name: 'Naya Maal', what: 'Pouch', price: '999', floor: '700', bg: 'mint', says: '', size: '', fits: '', sizes: 'S, M', eyes: '[]', active: '1', 'c[0][key]': '', 'c[0][name]': 'Neela', 'c[0][hex]': '#224488', 'c[0][stock][S]': '1', 'c[0][stock][M]': '' }
ok('lowest price above the price is refused', (await form('/admin/product.php', { ...base, floor: '1200' }, [['photo[0]', photo, 'image/webp']])).text.includes('lowest price must be'))
ok('a script dressed as a photo is refused', (await form('/admin/product.php', base, [['photo[0]', path.join(here, 'shop.mjs'), 'image/png']])).text.includes('could not be read'))
r = await form('/admin/product.php', base, [['photo[0]', photo, 'image/webp']]); ok('product with a photo saves', r.to === '/admin/product.php?id=naya-maal', r.text.match(/role="alert">(.*?)<\/div>/)?.[1])
p = (await catalog()).products.find(z => z.id === 'naya-maal'); ok('it is in the shop', p?.stock.neela.S === 1 && p.stock.neela.M === undefined && p.sizes.join() === 'S,M'); ok('see-through photo stays see-through', p?.flat.length === 0); ok('photo is served', (await call('/' + p.photos.neela, { jar: false })).code === 200)
ok('a product needs a category', (await form('/admin/product.php', { ...base, category: '' }, [['photo[0]', photo, 'image/webp']])).text.includes('Choose a category'))
cats = (await catalog()).categories; ok('it joins its category, which now starts at the lower price', cats.find(c => c.id === 'jhola')?.count === 2 && cats.find(c => c.id === 'jhola').from === 999 && (await catalog()).products.find(z => z.id === 'naya-maal')?.cat === 'jhola')
ok('a category with a real product goes in the sitemap', (await call('/sitemap.php')).text.includes('category.php?c=jhola') && !(await call('/sitemap.php')).text.includes('category.php?c=kandha'))
const jholaId = (await call('/admin/categories.php')).text.match(/category\.php\?id=jhola".*?name="id" value="(\d+)"/s)?.[1]
await form('/admin/categories.php', { do: 'toggle', id: jholaId }); ok('hiding a category hides it and its products', !(await catalog()).categories.some(c => c.id === 'jhola') && !(await catalog()).products.some(z => z.cat === 'jhola') && (await call('/category.php?c=jhola', { jar: false })).to === './#shop')
await form('/admin/categories.php', { do: 'toggle', id: jholaId }); ok('and showing it brings them back', (await catalog()).categories.find(c => c.id === 'jhola')?.count === 2)
ok('a category with products cannot be deleted', (await form('/admin/category.php?id=jhola', { do: 'delete' }), (await call('/admin/category.php?id=jhola')).code === 200))
ok('a new category needs a photo', (await form('/admin/category.php', { name: 'Chabi Ring', what: 'Key rings', says: '', bg: 'mint', eyes: '[]', active: '1' })).text.includes('Add a photo'))
r = await form('/admin/category.php', { name: 'Chabi Ring', what: 'Key rings', says: 'Ghar ki chaabi', bg: 'mint', eyes: '[0.4,0.3,0.6,0.3,0.06]', active: '1' }, [['photo', photo, 'image/webp']]); ok('a new category saves', r.to === '/admin/category.php?id=chabi-ring', r.text.match(/role="alert">(.*?)<\/div>/s)?.[1])
ok('an empty category stays off the home page', !(await catalog()).categories.some(c => c.id === 'chabi-ring'))
await form('/admin/products.php', { do: 'toggle', id: (await call('/admin/products.php')).text.match(/Move Naya Maal up/) && [...(await call('/admin/products.php')).text.matchAll(/name="id" value="(\d+)"/g)].at(-1)[1] }); ok('hide works', !(await catalog()).products.some(z => z.id === 'naya-maal'))

// waiting list: only while closed, one row per number, only real products
const wait = x => api('waiting', { phone: '9811111111', items: [{ id: 'kandha', price: 2500 }], ...x })
ok('no waiting list while open', (await wait()).code === 409)
await settings({ waiting_list: '1' }); ok('closed shop offers the list', (await catalog()).waiting === true)
ok('bad number refused', (await wait({ phone: '123' })).code === 422); ok('joining works', (await wait()).code === 200)
await wait({ phone: '+91 98111 11111', items: [{ id: 'kandha', price: 2700 }, { id: 'nope', price: 1 }, { id: 'patti', price: 999999 }] }); await wait({ phone: '9822222222', items: [{ id: 'kandha', price: 2900 }] })
const wl = (await call('/admin/waiting.php')).text; ok('same number is one person', wl.includes('2 people want')); ok('shows demand and average price', /Kandha<\/a><\/td><td class="n">2<\/td>.*?₹2,800/s.test(wl)); ok('price is capped at the sticker price', /Patti<\/a><\/td><td class="n">1<\/td><td class="n">₹799<\/td><td class="n">₹799/.test(wl)); ok('unknown products ignored', !wl.includes('nope'))
ok('waiting list needs sign-in', (await call('/admin/waiting.php?csv=1', { jar: false })).to === '/admin/login.php'); ok('list downloads', (await call('/admin/waiting.php?csv=1')).text.includes('+91 9822222222'))
await form('/admin/waiting.php', { do: 'clear' }); ok('list can be wiped', (await call('/admin/waiting.php')).text.includes('Nobody yet'))

// link previews and Google
const pp = async s => (await call('/product.php?p=' + s, { jar: false })).text
ok('sample products are kept off Google', (await pp('kandha')).includes('noindex') && !(await call('/sitemap.php')).text.includes('kandha')); ok('preview has name, price and picture', /og:title" content="Kandha, ₹3,499/.test(await pp('kandha')) && (await pp('kandha')).includes('og.php?p=kandha'))
ok('product text cannot break the page', !(await pp('batua')).includes('"you" <b>')); ok('unknown product goes to the shop', (await call('/product.php?p=nope', { jar: false })).to === './#shop')
const og = await fetch(BASE + '/og.php?p=kandha'), bytes = (await og.arrayBuffer()).byteLength; ok('preview picture is a small JPEG', og.headers.get('content-type') === 'image/jpeg' && bytes > 8000 && bytes < 300000, bytes)
ok('no price data for Google while closed', !(await pp('batua')).includes('ld+json')); await settings({ shop_open: '1' }); ok('price data once open', JSON.parse((await pp('batua')).match(/ld\+json">(.*?)<\/script>/)[1]).offers.price === 1499); ok('real products are in the sitemap', (await call('/sitemap.php')).text.includes('product.php?p=batua'))

// policy pages: hidden until complete and switched on
const PAGES = ['returns', 'shipping', 'privacy', 'terms', 'contact'], codes = async () => (await Promise.all(PAGES.map(p => call(`/${p}.php`, { jar: false })))).map(z => z.code).join()
ok('policies hidden from customers', await codes() === '404,404,404,404,404'); ok('team sees a preview with gaps marked', (await call('/contact.php')).text.includes('<mark>Support email</mark>'))
await settings({ shop_open: '1', policies_live: '1' }); ok('cannot publish with gaps', await codes() === '404,404,404,404,404' && (await catalog()).policies === false)
const facts = { shop_open: '1', policies_live: '1', business_name: 'Test & Sons', business_address: '1 Test Road\nDelhi 110001', support_phone: '9876543210', support_email: 'help@example.com', grievance_name: 'Asha <b>Test</b>', grievance_role: 'Grievance Officer', delivery_days: '4 to 7', return_days: '7', refund_days: '5', delivery_fee: '80', free_over: '2000' }
await settings(facts); ok('published when complete', await codes() === '200,200,200,200,200' && (await catalog()).policies === true)
const text = async p => (await call(`/${p}.php`, { jar: false })).text
ok('no gaps or previews shown to customers', !(await Promise.all(PAGES.map(text))).some(z => z.includes('<mark>') || z.includes('Preview.'))); ok('names cannot inject HTML', (await text('contact')).includes('Asha &lt;b&gt;Test'))
ok('pages follow the settings', (await text('returns')).includes('within 7 days') && (await text('returns')).includes('5 working days') && (await text('returns')).includes('You pay for the return courier') && (await text('shipping')).includes('₹80') && (await text('shipping')).includes('₹2,000'))
await settings({ ...facts, return_days: '0', delivery_fee: '0' }); ok('no-returns and free-delivery wording', (await text('returns')).includes('do not take items back') && (await text('shipping')).includes('Delivery is free'))

// a second person on the team: now the email is needed
ok('staff need at least one area', (await form('/admin/team.php', { do: 'add', name: 'Dusra', email: 'two@example.com', new: 'another-pass-1', role: 'staff' }), !(await call('/admin/team.php')).text.includes('two@example.com')))
await form('/admin/team.php', { do: 'add', name: 'Dusra', email: 'two@example.com', new: 'another-pass-1', role: 'staff', 'areas[]': ['orders', 'nonsense'] })
const first = jar; jar = ''; ok('two logins: email box is back', (await call('/admin/login.php')).text.includes('name="email"')); ok('two logins: password alone is refused', (await form('/admin/login.php', { password: PASS })).text.includes('do not match')); ok('two logins: email and password work', (await form('/admin/login.php', { email: EMAIL, password: PASS })).to === '/admin/'); jar = first

// ---------------------------------------------------------------- staff with limited access
const signIn = async (email, password) => { const keep = jar; jar = ''; const r = await form('/admin/login.php', { email, password }); const mine = jar; jar = keep; return r.to === '/admin/' ? mine : null }
const as = async (who, f) => { const keep = jar; jar = who; try { return await f() } finally { jar = keep } }
const staff = await signIn('two@example.com', 'another-pass-1'); ok('staff can sign in', !!staff)
await as(staff, async () => {
  ok('staff opens orders', (await call('/admin/orders.php')).code === 200)
  for (const p of ['products.php', 'product.php?id=batua', 'settings.php', 'team.php', 'customers.php', 'reports.php', 'live.php', 'visitors.php', 'sellers.php', 'coupons.php', 'inventory.php', 'activity.php']) ok(`staff without access: ${p} refused`, (await call('/admin/' + p)).code === 403)
  ok('staff menu only shows their parts', !(await call('/admin/')).text.includes('href="/admin/settings.php"') && (await call('/admin/')).text.includes('href="/admin/orders.php"'))
  ok('staff cannot change settings by posting', (await form('/admin/settings.php', { csrf: await csrf('/admin/orders.php'), shop_open: '0' })).code === 403 && (await catalog()).open === true)
  ok('staff without money see no sales total', !(await call('/admin/')).text.includes('sold this month'))
})
const twoId = (await call('/admin/team.php')).text.match(/name="id" value="(\d+)"/)[1]
await form('/admin/team.php', { do: 'access', id: twoId, role: 'staff', 'areas[]': ['orders', 'stock'] }); ok('owner gives more access, it works at once', await as(staff, async () => (await call('/admin/inventory.php')).code === 200))
ok('owner cannot switch themselves off', (await form('/admin/team.php', { do: 'switch', id: '1' }), (await call('/admin/team.php')).code === 200))
await form('/admin/team.php', { do: 'switch', id: twoId }); ok('switched-off staff are signed out', await as(staff, async () => (await call('/admin/orders.php')).to === '/admin/login.php')); ok('and cannot sign in', !(await signIn('two@example.com', 'another-pass-1')))
await form('/admin/team.php', { do: 'switch', id: twoId })
ok('activity log records who did what', /Added Dusra.*as staff/.test((await call('/admin/activity.php')).text) && (await call('/admin/activity.php')).text.includes('Changed what Dusra can open'))

// ---------------------------------------------------------------- coupons
await form('/admin/coupons.php', { do: 'add', code: 'pagal10', kind: 'pct', value: '10', min_total: '', max_off: '', uses: '', per_phone: '1', ends: '' })
await form('/admin/coupons.php', { do: 'add', code: 'SAU', kind: 'flat', value: '100', min_total: '1000', max_off: '', uses: '1', ends: '' })
await form('/admin/coupons.php', { do: 'add', code: 'PURANA', kind: 'flat', value: '100', ends: '2020-01-01' })
ok('coupon box shows when a coupon works', (await catalog()).coupons === true)
const cbag = [{ id: 'kandha', colour: 'tan', size: '', qty: 1, price: 3499 }]
let c = await api('coupon', { code: 'Pagal10', phone: '9811000001', items: cbag }); ok('coupon preview: 10% of full price', c.off === 349 && c.code === 'PAGAL10', JSON.stringify(c))
ok('coupon not on bargained prices', (await api('coupon', { code: 'PAGAL10', items: [{ ...cbag[0], price: 2999 }] })).code === 422)
ok('expired coupon refused', (await api('coupon', { code: 'PURANA', items: cbag })).code === 422); ok('unknown coupon refused', (await api('coupon', { code: 'NOPE', items: cbag })).code === 422)
let co = await order({ phone: '9811000001', coupon: 'pagal10', items: cbag }); o = await api('track', { token: co.token }); ok('order takes the coupon off', o.discount === 349 && o.total === 3499 - 349 && o.coupon === 'PAGAL10', JSON.stringify([o.discount, o.total]))
c = await order({ phone: '9811000001', coupon: 'PAGAL10', items: cbag }); ok('once per mobile number', c.code === 422 && !!c.fields?.coupon)
ok('a forged discount is not possible', (await order({ phone: '9811000002', coupon: 'PAGAL10', items: [{ ...cbag[0], price: 2999 }] })).fields?.coupon)
const s1 = await order({ phone: '9811000003', coupon: 'SAU', items: cbag }); ok('flat coupon', (await api('track', { token: s1.token })).discount === 100)
ok('a coupon for one order is used up', (await order({ phone: '9811000004', coupon: 'SAU', items: cbag })).fields?.coupon?.includes('khatam'))
await api('track', { token: s1.token, cancel: true }); ok('cancelling gives the coupon back', (await api('coupon', { code: 'SAU', items: cbag })).off === 100)
ok('coupon page shows uses and money given', /PAGAL10.*?1<\/td><td class="n">₹349/s.test((await call('/admin/coupons.php')).text))

// ---------------------------------------------------------------- stock page and history
const invRows = html => [...html.matchAll(/id=([a-z0-9-]+)">[^<]+<\/a>.*?name="r\[(\d+)\]\[pid\]" value="(\d+)"><input type="hidden" name="r\[\d+\]\[ckey\]" value="([^"]*)"><input type="hidden" name="r\[\d+\]\[size\]" value="([^"]*)"><input type="hidden" name="r\[\d+\]\[was\]" value="([^"]*)">/gs)].map(m => ({ slug: m[1], n: m[2], pid: m[3], ckey: m[4], size: m[5], was: m[6] }))
const stockForm = async (slug, ckey, x, size = '') => { const r = invRows((await call('/admin/inventory.php')).text).find(z => z.slug === slug && z.ckey === ckey && z.size === size); const p = `r[${r.n}]`; return form('/admin/inventory.php', { [`${p}[pid]`]: r.pid, [`${p}[ckey]`]: ckey, [`${p}[size]`]: size, [`${p}[was]`]: r.was, all: '1', why: 'received', note: '', ...Object.fromEntries(Object.entries(x).map(([k, v]) => [`${p}[${k}]`, v])) }) }
const realTan = async () => +invRows((await call('/admin/inventory.php')).text).find(z => z.slug === 'batua' && z.ckey === 'tan').was
const before2 = invRows((await call('/admin/inventory.php')).text).find(z => z.slug === 'batua' && z.ckey === 'tan')
await order(); await stockForm('batua', 'tan', { count: String(+before2.was + 10), was: before2.was }); ok('stock page adds what was typed, and keeps a sale made meanwhile', await realTan() === +before2.was - 1 + 10, [before2.was, await realTan()])
await stockForm('batua', 'tan', { sku: 'PHK-BAT-TAN' }); ok('SKU saved', (await call('/admin/inventory.php')).text.includes('value="PHK-BAT-TAN"'))
await stockForm('peti', 'tan', { sku: 'phk-bat-tan', count: '3' }, '30'); ok('the same SKU twice is refused', [...(await call('/admin/inventory.php')).text.matchAll(/value="phk-bat-tan"/gi)].length === 1)
ok('a size that was not counted starts being counted', (await catalog()).products.find(z => z.id === 'peti').stock.tan['30'] === 3)
let hist = (await call('/admin/inventory.php')).text; ok('history shows sales with their order', /Sold <a href="\/admin\/order.php\?ref=PHK-/.test(hist)); ok('history shows stock received', hist.includes('Stock received'))
ok('cancelled order puts stock back in the history', hist.includes('Order cancelled'))
await stockForm('batua', 'tan', { low: '50' }); ok('own low-stock number works', (await call('/admin/inventory.php?show=low')).text.includes('PHK-BAT-TAN'))
ok('stock list downloads', (await call('/admin/inventory.php?csv=1')).text.includes('PHK-BAT-TAN'))

// ---------------------------------------------------------------- sellers
await settings({ ...facts, free_over: '0', sellers_open: '1', default_commission: '20' })
ok('sell page is open', (await call('/sell.php', { jar: false })).code === 200 && (await catalog()).sell === true)
const app = { shop: 'Kanpur Leather', name: 'Ramesh', phone: '9812345678', email: '', city: 'Kanpur', state: 'Uttar Pradesh', about: 'Wallets and belts, 12 years, own workshop.', site: '' }
ok('a short application is refused', (await api('apply', { ...app, about: 'wallets' })).code === 422); ok('application accepted', (await api('apply', app)).code === 200)
ok('robots get a fake yes and nothing saved', (await api('apply', { ...app, shop: 'Spam Co', site: 'http://spam' })).code === 200 && !(await call('/admin/sellers.php?show=applied')).text.includes('Spam Co'))
ok('application waits for the team', (await call('/admin/sellers.php?show=applied')).text.includes('Kanpur Leather'))
r = await form('/admin/sellers.php', { do: 'add', name: 'Chamda Works' }); const sp = r.to; ok('seller added', /\/admin\/seller\.php\?id=\d+/.test(sp))
await form(sp, { do: 'details', name: 'Chamda Works', person: 'Asha', phone: '9800000001', email: 'chamda@example.com', city: 'Agra', state: 'Uttar Pradesh', address: 'Shop 4, Agra', gstin: '', commission: '25', pay_to: 'asha@upi', note: '' })
await form(sp, { do: 'login', email: 'seller@example.com', who: 'Asha', pass: 'seller-pass-1' })
ok('an applied seller cannot sign in yet', (await form(sp, { do: 'status', to: 'applied' }), !(await signIn('seller@example.com', 'seller-pass-1'))))
await form(sp, { do: 'status', to: 'active' })
const sel = await signIn('seller@example.com', 'seller-pass-1'); ok('seller signs in', !!sel)
const sbase = { ...base, name: 'Chamda Batua', what: 'Wallet', price: '1200', floor: '900', sizes: '', 'c[0][name]': 'Kala', 'c[0][hex]': '#111111', 'c[0][stock][_]': '5' }
let sslug
await as(sel, async () => {
  for (const p of ['settings.php', 'team.php', 'customers.php', 'reports.php', 'live.php', 'visitors.php', 'sellers.php', 'coupons.php', 'activity.php', 'waiting.php']) ok(`seller cannot open ${p}`, (await call('/admin/' + p)).code === 403)
  ok('seller does not see the shop\'s orders', !(await call('/admin/orders.php')).text.includes(a.ref)); ok('nor open one', (await call(page)).to === '/admin/orders.php')
  ok('nor edit the shop\'s products', (await call('/admin/product.php?id=batua')).to === '/admin/products.php')
  const bid = (await call('/admin/products.php')).text.match(/name="id" value="(\d+)"/); ok('seller\'s product list is empty', !bid)
  r = await form('/admin/product.php', sbase, [['photo[0]', photo, 'image/webp']]); sslug = r.to?.split('id=')[1]; ok('seller adds a product', !!sslug, r.text.match(/role="alert">(.*?)<\/div>/)?.[1])
  ok('it waits for approval', (await call('/admin/product.php?id=' + sslug)).text.includes('Waiting for the Pagal Hai Kya team'))
  ok('seller cannot approve their own', (await form('/admin/product.php?id=' + sslug, { do: 'approve' }), (await call('/admin/product.php?id=' + sslug)).text.includes('Waiting for the Pagal Hai Kya team')))
})
ok('a waiting product is not in the shop', !(await catalog()).products.some(z => z.id === sslug))
ok('the team sees it to approve', (await call('/admin/products.php?show=pending')).text.includes('Chamda Batua'))
await form('/admin/product.php?id=' + sslug, { do: 'refuse', review_note: 'Photo is blurry' }); ok('sent back with a note', await as(sel, async () => (await call('/admin/product.php?id=' + sslug)).text.includes('Photo is blurry')))
await as(sel, () => form('/admin/product.php?id=' + sslug, { ...sbase, 'c[0][key]': 'kala', 'c[0][img]': '' }))
await form('/admin/product.php?id=' + sslug, { do: 'approve' })
let sp1 = (await catalog()).products.find(z => z.id === sslug); ok('approved: in the shop with the maker\'s name', sp1?.by === 'Chamda Works', JSON.stringify(sp1?.by))
ok('product page names the maker', (await call('/product.php?p=' + sslug, { jar: false })).code === 200)
await as(sel, async () => { const ss = invRows((await call('/admin/inventory.php')).text); ok('seller\'s stock page has only theirs', ss.length === 1 && ss[0].slug === sslug); await stockForm(sslug, 'kala', { count: '7' }) })
ok('a stock change needs no approval', (await catalog()).products.find(z => z.id === sslug)?.stock.kala[''] === 7)
await as(sel, () => form('/admin/product.php?id=' + sslug, { ...sbase, price: '1300', 'c[0][key]': 'kala', 'c[0][stock][_]': '7', 'c[0][was][_]': '7' }))
ok('a price change goes back for approval', !(await catalog()).products.some(z => z.id === sslug)); await form('/admin/product.php?id=' + sslug, { do: 'approve' })

// a basket with the shop's and the seller's things: two parcels
const mix = await order({ phone: '9811000009', items: [{ id: 'batua', colour: 'tan', size: '', qty: 1, price: 1499 }, { id: sslug, colour: 'kala', size: '', qty: 2, price: 1300 }] })
ok('two makers, two parcels', mix.parcels === 2, JSON.stringify(mix))
const m1 = await api('track', { token: mix.token }), m2 = await api('track', { token: m1.others[0]?.token }); ok('each parcel knows the other', m1.others.length === 1 && m2.others[0].ref === m1.ref)
ok('delivery is charged once', m1.delivery + m2.delivery === 80 && m1.total + m2.total === 1499 + 2600 + 80, JSON.stringify([m1.total, m2.total]))
ok('the seller\'s parcel names the seller', m2.by === 'Chamda Works' && m1.by === '')
const spage = `/admin/order.php?ref=${m2.ref}`
await as(sel, async () => {
  const list = (await call('/admin/orders.php')).text; ok('seller sees their parcel only', list.includes(m2.ref) && !list.includes(m1.ref))
  ok('seller cannot open the shop\'s parcel', (await call(`/admin/order.php?ref=${m1.ref}`)).to === '/admin/orders.php')
  await form(spage, { to: 'confirmed' }); await form(spage, { to: 'shipped', courier: 'Delhivery', tracking: 'S1' }); await form(spage, { to: 'delivered' })
  ok('seller ships their own parcel', (await api('track', { token: m2.token })).status === 'delivered')
  ok('seller earns price minus commission', (await call('/admin/earnings.php')).text.includes(rsf(2600 - 650)), rsf(1950))
})
ok('owner sees what the seller is owed', (await call(sp)).text.includes(rsf(1950)))
await form(sp, { do: 'payout', way: 'out', amount: '1000', on: '2026-12-01', ref: 'UPI123', note: '' }); ok('a payment lowers what is owed', (await call(sp)).text.includes(rsf(950)))
await as(sel, () => form('/admin/account.php', { do: 'details', person: 'Asha', phone: '9800000001', address: 'Shop 4', pay_to: 'thief@upi' })); ok('a change to payment details is flagged', (await call(sp)).text.includes('changed where they get paid'))
await form(sp, { do: 'status', to: 'paused' }); ok('pausing a seller hides their products', !(await catalog()).products.some(z => z.id === sslug)); ok('a paused seller can still sign in', !!(await signIn('seller@example.com', 'seller-pass-1')))
await form(sp, { do: 'status', to: 'refused' }); ok('a turned-down seller cannot sign in', !(await signIn('seller@example.com', 'seller-pass-1')) && await as(sel, async () => (await call('/admin/')).to === '/admin/login.php'))
await form(sp, { do: 'status', to: 'active' })

// ---------------------------------------------------------------- returns and refunds
const adv = async (ref, ...steps) => { for (const to of steps) await form(`/admin/order.php?ref=${ref}`, to === 'shipped' ? { to, courier: 'X', tracking: '1' } : to === 'returned' ? { to, restock: '1' } : { to }) }
await settings({ ...facts, return_days: '7' })
const rt = await order({ phone: '9811000010' }); ok('no return before delivery', (await api('track', { token: rt.token })).canReturn.length === 0)
await adv(rt.ref, 'confirmed', 'shipped', 'delivered'); o = await api('track', { token: rt.token }); ok('after delivery every reason is allowed', o.canReturn.join() === 'damaged,wrong,size,mind', o.canReturn)
ok('a bad UPI ID is refused', (await api('track', { token: rt.token, return: { reason: 'mind', upi: 'not upi' } })).code === 422)
ok('a made-up reason is refused', (await api('track', { token: rt.token, return: { reason: 'free money' } })).code === 409)
o = await api('track', { token: rt.token, return: { reason: 'mind', note: 'Colour is different', upi: 'grahak@okaxis' } }); ok('customer asks to return it', o.status === 'return_asked' && o.canReturn.length === 0)
ok('the team sees the reason and UPI ID', /Changed their mind.*grahak@okaxis/s.test((await call(`/admin/order.php?ref=${rt.ref}`)).text))
const t0 = await realTan(); await adv(rt.ref, 'returned'); ok('returned item goes back in stock', await realTan() === t0 + 1, [t0, await realTan()])
await form(`/admin/order.php?ref=${rt.ref}`, { do: 'refund', amount: '99999', on: '2026-12-20', how: '' }); ok('refund cannot be more than the order', !(await api('track', { token: rt.token })).refund)
await form(`/admin/order.php?ref=${rt.ref}`, { do: 'refund', amount: '1499', on: '2026-12-20', how: 'UPI 5550' }); o = await api('track', { token: rt.token }); ok('refund recorded, customer sees it', o.refund === 1499 && o.refundOn === '20 Dec 2026')
await settings({ ...facts, return_days: '0' }); const rt2 = await order({ phone: '9811000011' }); await adv(rt2.ref, 'confirmed', 'shipped', 'delivered')
ok('without a return window only damaged or wrong items', (await api('track', { token: rt2.token })).canReturn?.join() === 'damaged,wrong', JSON.stringify(await api('track', { token: rt2.token })).slice(0, 300))
await api('track', { token: rt2.token, return: { reason: 'damaged' } }); await form(`/admin/order.php?ref=${rt2.ref}`, { to: 'delivered', why: 'Photo shows no damage' }); ok('the team can refuse a return', (await api('track', { token: rt2.token })).status === 'delivered')

// ---------------------------------------------------------------- invoices
await settings({ ...facts, gstin: '07ABCDE1234F1Z5', business_state: 'Delhi', gst_rate: '12', invoice_prefix: 'phk' })
const yy = +new Date().toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', year: '2-digit' }), mm = +new Date().toLocaleString('en-IN', { timeZone: 'Asia/Kolkata', month: 'numeric' }), fy = mm >= 4 ? `${yy}-${yy + 1}` : `${yy - 1}-${yy}`
const i1 = await order({ phone: '9811000012' }); ok('no invoice before confirming', (await call(`/admin/invoice.php?ref=${i1.ref}`)).to?.includes('order.php'))
await adv(i1.ref, 'confirmed'); let iv = (await call(`/admin/invoice.php?ref=${i1.ref}`)).text
ok('tax invoice with a yearly number', iv.includes('Tax invoice') && iv.includes(`PHK/${fy}/0001`), iv.match(/No\. <b>(.*?)</)?.[1]); ok('same state: CGST and SGST', iv.includes('<th class="n">CGST</th>') && !iv.includes('IGST'))
ok('tax is taken out of the price, split in two', iv.includes('₹1,338.39') && iv.includes('₹80.31') && iv.includes('₹80.30'), iv.match(/<tbody>.*?<\/tr>/s)?.[0].replace(/\s+/g, ' '))
ok('opening it again keeps the number', (await call(`/admin/invoice.php?ref=${i1.ref}`)).text.includes(`PHK/${fy}/0001`))
const i2 = await order({ phone: '9811000013', state: 'Maharashtra', pincode: '400001', city: 'Mumbai' }); await adv(i2.ref, 'confirmed'); iv = (await call(`/admin/invoice.php?ref=${i2.ref}`)).text
ok('next number, other state: IGST', iv.includes(`PHK/${fy}/0002`) && iv.includes('IGST') && !iv.includes('CGST'))
const sx = await order({ phone: '9811000014', items: [{ id: sslug, colour: 'kala', size: '', qty: 1, price: 1300 }] }); await adv(sx.ref, 'confirmed'); iv = (await call(`/admin/invoice.php?ref=${sx.ref}`)).text
ok('seller\'s invoice is in their name and numbering', iv.includes('Chamda Works') && iv.includes(`PHK-S`) && iv.includes('Bill of supply'))

// ---------------------------------------------------------------- live visitors, customers, reports
const vid = 'abcdefghij0123456789'
ok('a check-in from a visitor', (await api('ping', { v: vid, p: 'product', s: 'kandha', b: 2, bv: 5000, n: true, r: 'l.instagram.com' })).code === 200)
ok('a bad visitor id is refused', (await api('ping', { v: 'x', p: 'home' })).code === 400)
await api('ping', { v: vid, p: 'checkout', b: 2, bv: 5000, n: true, h: 1 })
const lv = (await call('/admin/live.php')).text; ok('live page shows who is on now', />1<\/span><\/h1>/.test(lv) && lv.includes('Checkout') && lv.includes('Instagram') && lv.includes('2 things, ₹5,000'), lv.match(/<h1>.*?<\/h1>/s)?.[0])
ok('the team\'s own visits are not counted', (await api('ping', { v: 'teamvisitor000000000', p: 'home', n: true }, { admin: true }), !(await call('/admin/live.php')).text.includes('>2</span></h1>')))
ok('most viewed products are listed', /Kandha<\/span><span>1 view,/.test((await call('/admin/live.php')).text))
const cu = (await call('/admin/customers.php?q=9811000001')).text; ok('customer list groups by phone', cu.includes('Test Grahak') && cu.includes('+91 9811000001'))
ok('customer list downloads', (await call('/admin/customers.php?csv=1')).text.includes('+91 9811000001'))
const rp = (await call('/admin/reports.php?range=fy')).text; ok('reports show sales and bargaining', rp.includes('Given away in bargaining') && rp.includes('PAGAL10') && rp.includes('Chamda Works'))
ok('report downloads', (await call('/admin/reports.php?range=fy&csv=products')).text.includes('Batua'))
// IP addresses of visitors
const vis = p => call('/admin/visitors.php' + p).then(z => z.text)
ok('live page shows IP addresses', lv.includes('127.0.0.1')); ok('visitors page lists who came today', /1<\/b>visit</.test(await vis('')) && (await vis('')).includes('127.0.0.1') && (await vis('')).includes('reached checkout'))
ok('visitor filters', /1<\/b>visit</.test(await vis('?ip=127.0&did=checkout&source=Instagram')) && (await vis('?ip=10.1')).includes('No visitors match') && (await vis('?range=yesterday')).includes('No visitors match') && (await vis('?did=left')).includes('No visitors match'))
ok('a % in the IP search is only a %', (await vis('?ip=%25')).includes('No visitors match'))
ok('order page shows the IP address to the shop', (await call(`/admin/order.php?ref=${a.ref}`)).text.includes('Ordered from IP address'))

// sales filters: the parts must add up to the whole
const rep = x => call('/admin/reports.php?' + x).then(z => z.text), money = s => +s.replace(/[^\d-]/g, ''), sales = html => money(html.match(/<div class="nums">\s*<span><b>(.*?)<\/b>/s)[1]), opts = (html, name) => [...html.match(new RegExp(`<select name="${name}">(.*?)</select>`, 's'))[1].matchAll(/value="([^"]+)"/g)].map(z => z[1])
const td = await rep('range=today'), all = sales(td), sumOf = async (name, list) => (await Promise.all(list.map(v => rep(`range=today&${name}=${encodeURIComponent(v)}`)))).reduce((n, h) => n + sales(h), 0)
const rowsOf = (html, title) => html.split(`<h2>${title}</h2>`)[1].split('</table>')[0].split('<tr>').slice(2)
const prods = rowsOf(td, 'By product').map(z => [...z.matchAll(/<td.*?>(.*?)<\/td>/gs)].map(c => c[1].replace(/<.*?>/g, ''))), itemSales = prods.reduce((n, z) => n + money(z[2]), 0)
ok('there are sales to check', all > 0 && prods.length > 2)
ok('every state adds up to the total', await sumOf('state', [...new Set(['Delhi', 'Maharashtra', ...opts(td, 'state')])]) === all)
ok('shop plus sellers adds up to the total', await sumOf('seller', opts(td, 'seller')) === all)
ok('delivered plus not delivered adds up to the total', await sumOf('stage', ['delivered', 'open']) === all)
ok('every product adds up to item sales', await sumOf('product', opts(td, 'product')) === itemSales); ok('every category adds up to item sales', await sumOf('cat', opts(td, 'cat')) === itemSales)
const top1 = rowsOf(td, 'Best sellers, day by day')[0]?.match(/1\. <b>(.*?)<\/b>, (\d+)/), most = Math.max(...prods.map(z => +z[1])); ok('best seller of the day is the one with most pieces', +top1?.[2] === most && prods.some(z => z[0] === top1[1] && +z[1] === most), JSON.stringify([top1?.slice(1), most]))
ok('and is on the Today page', (await call('/admin/')).text.includes('Selling most today') && (await call('/admin/')).text.includes(`<b>${most} sold</b>`))
ok('yesterday has no sales', sales(await rep('range=yesterday')) === 0); ok('bad filter values are ignored', sales(await rep("range=today&state=' OR 1=1&product=abc&seller=99999&coupon=zzz")) === all)
ok('daily download names the best seller', (await rep('range=today&csv=days')).includes(`${top1[1]} x ${most}`))

// order filters
const ol = x => call('/admin/orders.php?' + x).then(z => z.text), many = html => +(html.match(/<b>(\d+)<\/b> orders?/)?.[1] ?? -1)
ok('order filters add up', many(await ol('range=today&kind=real')) + many(await ol('range=today&kind=test')) === many(await ol('range=today')) && many(await ol('kind=test')) >= 1)
ok('orders by date, state and product', many(await ol('range=yesterday')) === 0 && (await ol('state=Maharashtra')).includes(i2.ref) && !(await ol('state=Maharashtra')).includes(i1.ref) && many(await ol(`product=${opts(td, 'product')[0]}`)) >= 0)
ok('tab counts follow the filters', /All 0</.test(await ol('range=yesterday'))); ok('order download follows the filters', !(await ol('state=Maharashtra&csv=1')).includes(i1.ref) && (await ol('state=Maharashtra&csv=1')).includes(i2.ref))
ok('privacy page tells people their IP address is kept, and for how long', (await text('privacy')).includes('delete the IP address after 30 days'))
ok('privacy page tells people about visit counting and sellers', (await text('privacy')).includes('random number') && (await text('privacy')).includes('Banane wala'))

// lockouts
for (let i = 0; i < 12; i++) await api('track', { ref: 'ZZZZZZ', phone: '9000000000' }); ok('guessing order numbers gets blocked', (await api('track', { ref: 'ZZZZZZ', phone: '9000000000' })).code === 429)
const admin = jar; jar = ''; for (let i = 0; i < 8; i++) await form('/admin/login.php', { email: EMAIL, password: 'nope' + i }); ok('guessing the password gets blocked', (await form('/admin/login.php', { email: EMAIL, password: PASS })).text.includes('Too many')); jar = admin
console.log(`\n${done - fails} of ${done} passed`); process.exit(fails ? 1 : 0)
