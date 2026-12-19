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
const form = async (page, data, files = []) => { const f = new FormData(); f.set('csrf', data.csrf ?? await csrf(page)); for (const [k, v] of Object.entries(data)) if (k !== 'csrf') f.set(k, v); for (const [k, p, type] of files) f.set(k, new Blob([fs.readFileSync(p)], { type }), path.basename(p)); return call(page, { method: 'POST', body: f }) }
const catalog = async () => JSON.parse((await call('/api/catalog.php', { jar: false })).text)
let n = 0; const once = () => `test-${Date.now()}-${String(n++).padStart(6, '0')}`
const who = { name: 'Test Grahak', phone: '+91 98765 43210', pincode: '110001', line: '12, Test Gali, Karol Bagh', landmark: 'Mandir', city: 'Delhi', state: 'Delhi', email: '' }
const bag = (x = {}) => [{ id: 'batua', colour: 'tan', size: '', qty: 1, price: 1499, ...x }]
const order = (x = {}, o) => api('order', { ...who, once: once(), items: bag(), ...x }, o)
const settings = x => form('/admin/settings.php', { delivery_fee: '0', free_over: '0', blocked_pins: '', support_phone: '', notify_email: '', business_name: 'PHK', gstin: '', business_address: '', ...x })

// shop closed, and nobody gets in without signing in
ok('catalogue has 8 products', (await catalog()).products.length === 8)
ok('closed shop refuses orders', (await order()).code === 403)
for (const p of ['', 'orders.php', 'orders.php?csv=1', 'order.php?ref=x', 'products.php', 'product.php', 'settings.php', 'team.php']) ok(`admin/${p} needs sign-in`, (await call('/admin/' + p, { jar: false })).to === '/admin/login.php')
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
const save = (x = {}, files = []) => form('/admin/product.php?id=batua', { name: 'Batua', what: 'Bifold wallet', price: '1499', floor: '1099', bg: 'sky', says: 'Hi "you" <b>', size: '11 cm', fits: '8 cards', sizes: '', eyes: '[0.3,0.3,0.5,0.3,0.06]', active: '1', 'c[0][key]': 'tan', 'c[0][name]': 'Tan', 'c[0][hex]': '#b8621f', 'c[0][stock][_]': '', ...x }, files)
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
const photo = path.join(here, '../site/img/p/jhola-tan.webp'), base = { name: 'Naya Maal', what: 'Pouch', price: '999', floor: '700', bg: 'mint', says: '', size: '', fits: '', sizes: 'S, M', eyes: '[]', active: '1', 'c[0][key]': '', 'c[0][name]': 'Neela', 'c[0][hex]': '#224488', 'c[0][stock][S]': '1', 'c[0][stock][M]': '' }
ok('lowest price above the price is refused', (await form('/admin/product.php', { ...base, floor: '1200' }, [['photo[0]', photo, 'image/webp']])).text.includes('lowest price must be'))
ok('a script dressed as a photo is refused', (await form('/admin/product.php', base, [['photo[0]', path.join(here, 'shop.mjs'), 'image/png']])).text.includes('could not be read'))
r = await form('/admin/product.php', base, [['photo[0]', photo, 'image/webp']]); ok('product with a photo saves', r.to === '/admin/product.php?id=naya-maal', r.text.match(/role="alert">(.*?)<\/div>/)?.[1])
p = (await catalog()).products.find(z => z.id === 'naya-maal'); ok('it is in the shop', p?.stock.neela.S === 1 && p.stock.neela.M === undefined && p.sizes.join() === 'S,M'); ok('see-through photo stays see-through', p?.flat.length === 0); ok('photo is served', (await call('/' + p.photos.neela, { jar: false })).code === 200)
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
await form('/admin/team.php', { do: 'add', name: 'Dusra', email: 'two@example.com', new: 'another-pass-1' })
const first = jar; jar = ''; ok('two logins: email box is back', (await call('/admin/login.php')).text.includes('name="email"')); ok('two logins: password alone is refused', (await form('/admin/login.php', { password: PASS })).text.includes('do not match')); ok('two logins: email and password work', (await form('/admin/login.php', { email: EMAIL, password: PASS })).to === '/admin/'); jar = first

// lockouts
for (let i = 0; i < 12; i++) await api('track', { ref: 'ZZZZZZ', phone: '9000000000' }); ok('guessing order numbers gets blocked', (await api('track', { ref: 'ZZZZZZ', phone: '9000000000' })).code === 429)
const admin = jar; jar = ''; for (let i = 0; i < 8; i++) await form('/admin/login.php', { email: EMAIL, password: 'nope' + i }); ok('guessing the password gets blocked', (await form('/admin/login.php', { email: EMAIL, password: PASS })).text.includes('Too many')); jar = admin
console.log(`\n${done - fails} of ${done} passed`); process.exit(fails ? 1 : 0)
