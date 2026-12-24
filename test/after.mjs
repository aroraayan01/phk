// What happens after the sale: part returns, reviews, bills, corrections, backups, and two people doing the same thing at once.
import { ok, sql, mails, plain, owner, guest, Person, cat, buy, one, see, page, go, who, once, price, makeSeller, FACTS, end } from './person.mjs'
const stock = async id => (await cat()).products.find(p => p.id === id).stock.tan?.['']
const real = id => sql('SELECT s.qty FROM stock s JOIN products p ON p.id = s.product_id WHERE p.slug = ? AND s.ckey = ?', id, 'tan')[0]?.qty
const done = o => go(o, 'confirmed', 'shipped', 'delivered')
const kid = sql("SELECT id FROM products WHERE slug = 'kandha'")[0].id
await owner.post('/admin/inventory.php', { 'r[1][pid]': String(kid), 'r[1][ckey]': 'tan', 'r[1][size]': '', 'r[1][was]': '', 'r[1][count]': '40', all: '1', why: 'count' })
ok('stock starts at 40', real('kandha') === 40, real('kandha'))

/* ---- part of an order comes back */
await owner.post('/admin/coupons.php', { do: 'add', code: 'TEN', kind: 'pct', value: '10', per_phone: '', ends: '' })
await owner.post('/admin/settings.php', { ...FACTS, delivery_fee: '80' })
const big = await buy([one('kandha', { qty: 3 }), one('batua')], { coupon: 'TEN' }), b0 = await see(big); await done(big)
let b = await see(big); const k = b.items.find(i => i.name === b0.items[0].name)
ok('nothing chosen: the return is refused', (await guest.api('track', { token: big.token, return: { reason: 'mind', items: { [k.id]: 0 } } })).code === 422)
ok('a piece from someone else\'s order cannot be returned', (await guest.api('track', { token: big.token, return: { reason: 'mind', items: { 99999: 1 } } })).code === 422)
const part = await guest.api('track', { token: big.token, return: { reason: 'size', items: { [k.id]: 1 }, upi: 'riya@okbank' } }); b = await see(big)
ok('one of three pieces becomes its own return', part.code === 200 && part.ref !== big.ref && part.status === 'return_asked' && part.items.length === 1 && part.items[0].qty === 1, part)
ok('the rest stays delivered', b.status === 'delivered' && b.items.reduce((a, i) => a + i.qty, 0) === 3)
ok('the two add up to the first total', b.total + part.total === b0.total && b.discount + part.discount === b0.discount && b.delivery === 80 && part.delivery === 0, [b.total, part.total, b0.total])
ok('each page points at the other', b.others.some(x => x.ref === part.ref && x.part) && part.part === big.ref)
await owner.post(page(part), { to: 'returned', restock: '1' }); ok('only that piece goes back in stock', real('kandha') === 40 - 3 + 1, real('kandha'))
ok('the customer sees the refund is coming', (await see(part)).refundDue === true)
await owner.post(page(part), { do: 'refund', amount: String(part.total), on: '2026-12-24', how: 'UPI' }); ok('refund recorded for that part', (await see(part)).refund === part.total && !(await see(part)).refundDue)
const inv1 = (await guest.get(`/bill.php?t=${big.token}`)).text, inv2 = (await guest.get(`/bill.php?t=${part.token}`)).text, no = t => t.match(/PHK\/\d\d-\d\d\/\d+/)?.[0]
ok('both share one bill, for the whole order', no(inv1) && no(inv1) === no(inv2) && inv1.includes(b0.total.toLocaleString('en-IN')), [no(inv1), no(inv2)])
const rep = plain((await owner.get('/admin/reports.php')).text); ok('reports open with a part return', rep.length > 500)
await done(await buy(one('kandha', { qty: 2 }))); const two = sql('SELECT ref, token FROM orders ORDER BY id DESC LIMIT 1')[0], ti = (await see(two)).items[0]
const staffPart = await owner.post(page(two), { do: 'part', [`take[${ti.id}]`]: '1', reason: 'damaged' }); ok('the team can start a part return too', /are now order PHK-/.test(plain(staffPart.said)), staffPart.said)
const tp = { ref: staffPart.to.split('ref=')[1] }; ok('damaged pieces do not go back in stock by default', /name="restock" value="1" >/.test((await owner.get(page(tp))).text))
const all = await buy(one('kandha', { qty: 2 })); await done(all); const ai = (await see(all)).items[0], whole = await guest.api('track', { token: all.token, return: { reason: 'wrong', items: { [ai.id]: 2 } } })
ok('choosing everything returns the same order', whole.ref === all.ref && whole.status === 'return_asked')
const some = await owner.post(page(all), { do: 'part', [`take[${ai.id}]`]: '1' }), someRef = { ref: some.to.split('ref=')[1] }
await owner.post(page(someRef), { to: 'returned', restock: '1' }); await owner.post(page(all), { to: 'delivered', why: 'Second one was used' })
ok('only some came back: that part is returned, the rest refused', (await see(all)).refused === 'Second one was used' && sql('SELECT status FROM orders WHERE ref = ?', someRef.ref)[0].status === 'returned')

/* ---- bills keep what they said */
const old = await buy(one('batua')); await done(old); const was = (await guest.get(`/bill.php?t=${old.token}`)).text
await owner.post('/admin/settings.php', { ...FACTS, business_name: 'Renamed Traders', gst_rate: '18', delivery_fee: '80' })
const now = (await guest.get(`/bill.php?t=${old.token}`)).text; ok('changing the settings does not change an old bill', was.includes('PHK Traders') && now === was); await owner.post('/admin/settings.php', { ...FACTS, delivery_fee: '80' })
const fresh = await buy(one('batua')); ok('no bill before it ships', (await guest.get(`/bill.php?t=${fresh.token}`)).code === 302 && (await see(fresh)).bill === false); ok('no bill for a made-up link', (await guest.get('/bill.php?t=abc')).code === 302)
await go(fresh, 'confirmed', 'shipped'); await owner.post(page(fresh), { to: 'returned' }); ok('no bill or refund for a parcel nobody accepted', (await see(fresh)).bill === false && (await see(fresh)).refundDue === false)

/* ---- corrections */
const typo = await buy(one('batua')), addr = { do: 'address', name: 'Riya S', phone: '98111 00002', line: '14, Sahi Gali, Karol Bagh', landmark: '', city: 'Delhi', state: 'Delhi', pincode: '110005' }
await owner.post(page(typo), addr); const fixed = await see(typo); ok('the team can correct an address', fixed.address.includes('Sahi Gali') && fixed.address.includes('110005') && fixed.phone === '9811100002')
ok('the old address is kept in the history', (await owner.get(page(typo))).text.includes('Address corrected. Before: '))
ok('a bad pincode is refused', /pincode/.test((await owner.post(page(typo), { ...addr, pincode: '11' })).said)); await go(typo, 'confirmed', 'shipped'); await owner.post(page(typo), { ...addr, line: 'Too late to change this' }); ok('not after it has shipped', !(await see(typo)).address.includes('Too late'))

/* ---- reviews */
const item = (await see(old)).items[0]; ok('a delivered thing can be reviewed', item.canReview === true); const say = x => guest.api('review', { token: old.token, item: item.id, stars: 4, text: 'Mast hai <b>yaar</b>', ...x })
ok('not without stars', (await say({ stars: 0 })).code === 422 && (await say({ stars: 6 })).code === 422); ok('not for an order on its way', (await guest.api('review', { token: typo.token, item: (await see(typo)).items[0].id, stars: 5 })).code === 409)
ok('not for a thing in another order', (await guest.api('review', { token: old.token, item: k.id, stars: 5 })).code === 409); ok('a review is taken', (await say({})).done === true); ok('only once', (await say({ stars: 1 })).code === 409)
const shown = async () => JSON.parse((await guest.get('/api/review.php?p=batua')).text).reviews, card = async () => (await cat()).products.find(p => p.id === 'batua')
ok('nobody sees it until the team has read it', (await shown()).length === 0 && !(await card()).stars); ok('Today tells the team', (await owner.get('/admin/')).text.includes('new review'))
const rid = sql('SELECT id FROM reviews')[0].id; ok('the review page is safe to open', (await owner.get('/admin/reviews.php')).text.includes('&lt;b&gt;yaar'))
await owner.post('/admin/reviews.php', { id: String(rid), do: 'shown', reply: 'Shukriya!' }); const sh = await shown()
ok('then it shows, with first name, city and the answer', sh.length === 1 && sh[0].name === 'Riya' && sh[0].city === 'Delhi' && sh[0].reply === 'Shukriya!' && !JSON.stringify(sh).includes(old.ref), sh); ok('and the product has its stars', (await card()).stars === 4 && (await card()).reviews === 1)
await owner.post('/admin/reviews.php', { id: String(rid), do: 'hidden', reply: '' }); ok('hiding takes it out', (await shown()).length === 0)

/* ---- sellers */
const s = await makeSeller('Chand Works', 'chand@example.com'), so = await buy(one(s.slug, { colour: 'kala', qty: 2 })); await done(so)
sql("UPDATE order_events SET at = datetime('now', '-5 days') WHERE order_id = (SELECT id FROM orders WHERE ref = ?)", so.ref); const day = new Date(Date.now() - 5 * 864e5 + 5.5 * 36e5).toUTCString().slice(5, 16).replace(/^0/, '')
await guest.api('track', { token: so.token, return: { reason: 'mind', upi: 'secret@upi' } }); ok('seller gets the reason but not the UPI ID', (r => r.includes('Return reason') && !r.includes('secret@upi') && !r.includes('riya@example.com'))((await s.get(page(so))).text))
await owner.post(page(so), { to: 'delivered', why: 'Used' }); ok('a refused return leaves the first delivery date on the seller\'s account', (await s.get('/admin/earnings.php')).text.includes(day), day)
for (const p of ['/admin/reviews.php', '/admin/backup.php']) ok(`seller cannot open ${p}`, (await s.get(p)).code !== 200)
await s.post(page(so), { do: 'address', ...addr }); await s.post(page(so), { do: 'refund', amount: '5' }); ok('seller cannot refund', (await see(so)).refund === 0)
const sc = await buy(one(s.slug, { colour: 'kala' })); await s.post(page(sc), { do: 'address', ...addr }); ok('seller cannot change an address', !(await see(sc)).address.includes('Sahi Gali')); await s.post(page(sc), { to: 'cancelled', why: 'Leather finished' })
ok('seller cancels: the customer and the shop are told', /To: riya@example\.com[^]*?Leather finished/.test(mails()) && /cancelled by the seller/.test(mails()) && (await see(sc)).why === 'Leather finished')
const sx = await buy(one(s.slug, { colour: 'kala' })); await owner.post(page(sx), { to: 'cancelled', why: 'Duplicate' }); ok('shop cancels: the seller is told', /To: chand@example\.com\nSubject: Order PHK-\w+ was cancelled\n\nThe shop cancelled it: Duplicate/.test(mails()))

/* ---- the same moment */
const left0 = real('kandha'), tap = once(), body = { ...who, once: tap, items: [one('kandha', { price: price.kandha })] }, twice = await Promise.all([1, 2, 3, 4].map(() => guest.api('order', body)))
ok('four copies of one tap make one order', twice.every(r => r.code === 200) && new Set(twice.map(r => r.token)).size === 1 && real('kandha') === left0 - 1, twice.map(r => [r.code, r.ref]))
sql('UPDATE stock SET qty = 1 WHERE product_id = ? AND ckey = ?', kid, 'tan'); const race = await Promise.all([1, 2, 3, 4, 5].map(i => guest.api('order', { ...body, phone: `981110010${i}`, once: once() })))
ok('five people, one piece left: one gets it', race.filter(r => r.token).length === 1 && real('kandha') === 0, race.map(r => r.code)); sql('UPDATE stock SET qty = 20 WHERE product_id = ? AND ckey = ?', kid, 'tan')

/* ---- deleting */
const gone = await buy(one(s.slug, { colour: 'kala' })); await owner.post('/admin/product.php?id=' + s.slug, { do: 'delete' })
const before = sql('SELECT COALESCE(SUM(qty), 0) n FROM stock')[0].n; await owner.post(page(gone), { to: 'cancelled' }); ok('cancelling an order for a deleted product touches no other stock', sql('SELECT COALESCE(SUM(qty), 0) n FROM stock')[0].n === before && (await see(gone)).status === 'cancelled')
await owner.post('/admin/settings.php', { ...FACTS, shop_open: '' }); ok('the opening checklist shows while the shop is shut', (await owner.get('/admin/')).text.includes('Before you open'))
ok('shut: a stranger cannot order', (await guest.api('order', { ...body, once: once() })).code === 403); const t0 = real('kandha'), test = await buy(one('kandha'), {}, owner); await done(test); ok('shut: the team can place a test order', (await see(test)).test === true && real('kandha') === t0 - 1)
ok('a test order cannot be refunded, reviewed or returned', (x => !x.canReturn.length && !x.items[0].canReview && !x.refundDue)(await see(test))); await owner.post(page(test), { do: 'delete' }); ok('deleting a delivered test order gives the piece back', real('kandha') === t0 && (await see(test)).code === 404)

/* ---- backups, email test, visits, stock page */
const bk = (await owner.get('/admin/backup.php')).text, file = bk.match(/name="file" value="([^"]+)"/)?.[1]; ok('a backup was made by itself', !!file)
const got = await owner.post('/admin/backup.php', { do: 'get', file }); ok('the owner can download it', got.type.includes('sqlite') && got.text.startsWith('SQLite format 3')); ok('no other file can be asked for', (await owner.post('/admin/backup.php', { do: 'get', file: '../phk.sqlite' })).code === 302)
ok('photos download as a zip', (r => r.type === 'application/zip' || /No photos/.test(r.said))(await owner.post('/admin/backup.php', { do: 'photos' }))); ok('a guest cannot open backups', (await new Person('x').get('/admin/backup.php')).to === '/admin/login.php')
ok('test email', /Sent to shop@example.com/.test((await owner.post('/admin/settings.php', { do: 'mail' })).said) && /Test email/.test(mails())); ok('and the settings are untouched by it', sql("SELECT value FROM settings WHERE key = 'business_name'")[0].value === 'PHK Traders')
await guest.get('/api/ping.php', { method: 'POST', body: JSON.stringify({ v: 'abcdefgh12345678abcd', p: 'category', s: 'batua', n: true }), headers: { 'Content-Type': 'application/json', 'X-PHK': '1', 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0)' } }); ok('a category visit is named', (await owner.get('/admin/visitors.php')).text.includes('A category'))
ok('a cut-off stock form saves nothing', /too many/.test((await owner.post('/admin/inventory.php', { 'r[1][pid]': String(kid), 'r[1][ckey]': 'tan', 'r[1][size]': '', 'r[1][was]': '20', 'r[1][count]': '3' })).said) && real('kandha') === t0)
end()
