// Tracking steps, delivery dates, refunds the customer can follow, exchanges, help requests, accounts by email code, stock alerts and extra photos.
import { ok, sql, mails, plain, owner, guest, Person, cat, buy, one, see, page, go, who, makeSeller, FACTS, PHOTO, end } from './person.mjs'
const T = (o, body) => guest.api('track', { token: o.token, ...body }), titles = o => o.journey.map(s => `${s.state}:${s.title}`)
const days = n => new Date(Date.now() + n * 864e5 + 198e5).toISOString().slice(0, 10), id = slug => sql('SELECT id FROM products WHERE slug = ?', slug)[0].id
const qty = (slug, c) => sql('SELECT qty FROM stock WHERE product_id = ? AND ckey = ?', id(slug), c)[0]?.qty
const batua = (await cat()).products.find(p => p.id === 'batua'), other = batua.colours.find(c => c !== 'tan')
const count = async (slug, c, was, n) => owner.post('/admin/inventory.php', { 'r[1][pid]': String(id(slug)), 'r[1][ckey]': c, 'r[1][size]': '', 'r[1][was]': was, 'r[1][count]': String(n), all: '1', why: 'count' })
await count('batua', 'tan', '', 20); await count('batua', other, '', 5)

/* ---- where the parcel is */
const a = await buy(one('batua')); let o = await see(a)
ok('a new order has a delivery day and steps to come', o.eta && !o.late && titles(o)[0] === 'now:Order mila' && titles(o).at(-1) === 'next:Pahunchega', titles(o))
ok('the confirmation email names the day', /tak pahunch jana chahiye/.test(mails()))
ok('a step that does not fit is refused', /does not fit/.test((await owner.post(page(a), { do: 'step', kind: 'out', note: '' })).said))
await go(a, 'confirmed'); ok('a tracking link must be https', /https/.test((await owner.post(page(a), { to: 'shipped', courier: 'X', tracking: '1', track_url: 'javascript:alert(1)' })).said) && (await see(a)).status === 'confirmed')
await owner.post(page(a), { to: 'shipped', courier: 'delhivery', tracking: 'DL 77', eta: days(3) }); o = await see(a)
ok('shipping gives a link to the courier', o.link === 'https://www.delhivery.com/track-v2/package/DL77', o.link)
await owner.post(page(a), { do: 'step', kind: 'hub', note: 'Jaipur <b>' }); await owner.post(page(a), { do: 'step', kind: 'out', note: '' }); o = await see(a)
ok('steps in between show with their note', titles(o).includes('did:Aage nikla') && titles(o).includes('now:Aaj aa raha hai') && o.journey.some(s => s.note === 'Jaipur <b>'), titles(o))
ok('out for delivery means today', o.eta === 'aaj' && !o.late, o.eta)
ok('the customer is told it is out for delivery, with the cash to keep ready', /order aaj pahunch raha hai\. Cash ready/.test(mails()))
ok('a delivery day in the past is refused', /later day/.test((await owner.post(page(a), { do: 'eta', eta: days(-2) })).said))
await owner.post(page(a), { do: 'eta', eta: days(6) }); ok('a later day emails the customer', /thoda late hai/.test(mails())); o = await see(a); ok('a day moved after that shows instead of today', o.eta && o.eta !== 'aaj' && !o.late, o.eta)
sql('UPDATE orders SET eta = ? WHERE ref = ?', days(-1), a.ref); ok('late orders say so to the customer', (await see(a)).late === true)
ok('and to the team', /1 order is late/.test(plain((await owner.get('/admin/')).text)) && (await owner.get('/admin/orders.php?need=late')).text.includes(a.ref))
await go(a, 'delivered'); ok('delivered is no longer late', (await see(a)).late === false && !(await owner.get('/admin/orders.php?need=late')).text.includes(a.ref))
await owner.post(page(a), { to: 'shipped' }); ok('stepping back forgets the later step', titles(await see(a)).at(-2) !== 'now:Pahunch gaya' && (await see(a)).journey.filter(s => s.title === 'Pahunch gaya').length === 0, titles(await see(a))); await go(a, 'delivered')

/* ---- return, refund */
let r = await T(a, { return: { reason: 'mind' } }); ok('return asked, with what happens next', r.canKeep && titles(r).includes('next:Humein milega') && titles(r).at(-1) === 'next:Refund aayega', titles(r))
r = await T(a, { keep: true }); ok('the customer can change their mind', r.status === 'delivered' && r.refused === null && r.canReturn.length > 0 && titles(r).at(-1) === 'now:Return rehne diya', titles(r))
await T(a, { return: { reason: 'mind' } }); await owner.post(page(a), { do: 'step', kind: 'approved', note: '' }); await owner.post(page(a), { do: 'step', kind: 'pickup', note: 'Kal' }); await owner.post(page(a), { do: 'step', kind: 'picked', note: '' })
r = await see(a); ok('return steps show', titles(r).includes('did:Return manzoor') && titles(r).includes('now:Wapas nikal gaya') && !r.canKeep, titles(r)); ok('too late to keep it once picked up', (await T(a, { keep: true })).code === 409)
ok('a wrong UPI ID is refused', (await T(a, { upi: 'nope' })).code === 422); r = await T(a, { upi: 'riyashah@okbank' }); ok('the UPI ID is saved and shown half hidden', r.upi === 'ri***@okbank' && !JSON.stringify(r).includes('riyashah@okbank'), r.upi)
await owner.post(page(a), { to: 'returned', restock: '1' }); r = await see(a); ok('back with us: the refund has a day', r.refundDue && /tak$/.test(r.journey.at(-1).note), r.journey.at(-1))
ok('the team sees a refund to send', (await owner.get('/admin/orders.php?need=refund')).text.includes(a.ref)); sql("UPDATE order_events SET at = datetime('now', '-30 days') WHERE order_id = (SELECT id FROM orders WHERE ref = ?) AND status = 'returned'", a.ref)
ok('and that it is overdue', /which has passed/.test((await owner.get(page(a))).text))
await owner.post(page(a), { do: 'refund', amount: '300', on: days(0), how: 'UPI 4012' }); r = await see(a); ok('refund sent, with the reference', /bhej diye/.test(r.journey.at(-1).title) && r.journey.at(-1).note === 'UPI 4012' && !r.canUpi, r.journey.at(-1))
ok('nothing left to send', !(await owner.get('/admin/orders.php?need=refund')).text.includes(a.ref)); ok('the UPI ID cannot change after that', (await T(a, { upi: 'x1@bank' })).code === 409)

/* ---- exchange */
const e = await buy(one('batua', { qty: 2 })); await go(e, 'confirmed', 'shipped', 'delivered'); const line = (await see(e)).items[0], t0 = qty('batua', 'tan'), o0 = qty('batua', other)
ok('no exchange for a colour that does not exist', (await T(e, { return: { reason: 'size', swap: { colour: 'nope', size: '' } } })).code === 409)
let x = await T(e, { return: { reason: 'size', items: { [line.id]: 1 }, swap: { colour: other, size: '' } } }); ok('one of two pieces, for another colour', x.status === 'return_asked' && x.swap && x.ref !== e.ref && !x.canUpi && titles(x).at(-1) === 'next:Naya wala niklega', x)
ok('no replacement before the old one is back', /cannot be exchanged/.test((await owner.post(page(x), { do: 'exchange' })).said)); await owner.post(page(x), { to: 'returned', restock: '1' })
ok('no refund is promised for an exchange', (await see(x)).refundDue === false && (await owner.get('/admin/orders.php?need=swap')).text.includes(x.ref) && !(await owner.get('/admin/orders.php?need=refund')).text.includes(x.ref))
const sent = await owner.post(page(x), { do: 'exchange' }), nref = sent.to.split('ref=')[1], nx = sql('SELECT * FROM orders WHERE ref = ?', nref)[0]
ok('the replacement is an order of its own, already paid', nx?.payment === 'exchange' && nx.status === 'confirmed' && nx.total === x.total && nx.exchange_of === x.ref, nx); ok('stock moved both ways', qty('batua', 'tan') === t0 + 1 && qty('batua', other) === o0 - 1, [t0, qty('batua', 'tan'), o0, qty('batua', other)])
ok('it cannot be sent twice', /cannot be exchanged/.test((await owner.post(page(x), { do: 'exchange' })).said)); ok('nor refunded as well', /nothing to refund/.test((await owner.post(page(x), { do: 'refund', amount: '1', on: days(0) })).said))
let y = await see(nx); ok('both pages point at each other', y.replaces.ref === x.ref && (await see(x)).replacedBy.ref === nref && y.cod === false); ok('the packing slip says collect nothing', /collect nothing/.test((await owner.get(page(nx))).text))
await go(nx, 'shipped', 'delivered'); const no = t => t.match(/PHK\/\d\d-\d\d\/\d+/)?.[0], b1 = (await guest.get(`/bill.php?t=${e.token}`)).text, b2 = (await guest.get(`/bill.php?t=${nx.token}`)).text; ok('one bill covers it all', no(b1) && no(b1) === no(b2), [no(b1), no(b2)])
y = await T(nx, { return: { reason: 'mind' } }); ok('the replacement can be returned for money', y.status === 'return_asked'); await owner.post(page(nx), { to: 'returned', restock: '1' }); ok('and then a refund is due', (await see(nx)).refundDue === true)
const c = await buy(one('batua')); await go(c, 'confirmed', 'shipped', 'delivered'); await T(c, { return: { reason: 'wrong', swap: { colour: other, size: '' } } }); await owner.post(page(c), { to: 'returned', restock: '1' }); await count('batua', other, String(qty('batua', other)), 0)
ok('sold out by then: it says so', /sold out/.test((await owner.post(page(c), { do: 'exchange' })).said)); await owner.post(page(c), { do: 'money' }); ok('changed to a refund', (await see(c)).refundDue === true && (await see(c)).canUpi === true)
await count('batua', other, '0', 5); const f = await buy(one('batua')); await go(f, 'confirmed', 'shipped', 'delivered'); await T(f, { return: { reason: 'wrong', swap: { colour: other, size: '' } } }); await owner.post(page(f), { to: 'returned' }); const f2 = { ref: (await owner.post(page(f), { do: 'exchange' })).to.split('ref=')[1] }
const ftok = sql('SELECT token FROM orders WHERE ref = ?', f2.ref)[0]; const fc = await T(ftok, { cancel: true }); ok('cancelling a paid replacement promises the money back', fc.status === 'cancelled' && fc.refundDue && fc.canUpi, fc.journey)

/* ---- sellers */
const s = await makeSeller('Agra Works', 'agra@walk.test'), so = await buy({ id: s.slug, colour: 'kala', size: '', qty: 1 }); await s.post(page(so), { to: 'confirmed' }); await s.post(page(so), { to: 'shipped', courier: 'DTDC', tracking: '9' })
await s.post(page(so), { do: 'step', kind: 'out', note: '' }); ok('a seller can add steps to their own order', (await see(so)).journey.some(j => j.title === 'Aaj aa raha hai')); ok('but not to others', (await s.post(page(a), { do: 'step', kind: 'out' })).code === 302 && !(await see(a)).journey.some(j => j.when && j.title === 'Delivery wala aaya tha, mila nahi'))
ok('a seller cannot read help requests', (await s.get('/admin/help.php')).code === 302 && !(await s.get('/admin/')).text.includes('/admin/help.php')); ok('nor filter by refunds', !(await s.get('/admin/orders.php')).text.includes('Refund to send'))

/* ---- help */
ok('help needs a real message', (await guest.api('help', { topic: 'where', text: 'hi', name: 'R', phone: '1' })).fields?.phone); const h = await guest.api('help', { topic: 'complaint', text: 'Dabba toota tha <script>x</script>', name: 'Riya', phone: who.phone, email: who.email, order: a.ref })
ok('a request gets a number', /^H-/.test(h.ref)); let q = await guest.api('help', { token: h.token }); ok('linked to the order when the phone matches', q.order === a.ref && q.status === 'open')
const h2 = await guest.api('help', { topic: 'where', text: 'Kahan hai order', name: 'Kaun', phone: '9000000000', order: a.ref }); ok('not linked when it does not', (await guest.api('help', { token: h2.token })).order === '')
ok('the team sees it waiting', /2 people are waiting/.test(plain((await owner.get('/admin/')).text))); const hid = sql('SELECT id FROM tickets WHERE ref = ?', h.ref)[0].id, hp = `/admin/help.php?id=${hid}`
ok('the message is shown as text, not run', !(await owner.get(hp)).text.includes('<script>x')); await owner.post(hp, { do: 'answer', text: 'Sorry! Naya bhej rahe hain.' }); q = await guest.api('help', { token: h.token })
ok('the answer reaches their page and their email', q.status === 'answered' && q.msgs.length === 2 && !q.msgs[1].me && /Naya bhej rahe hain/.test(mails())); q = await guest.api('help', { token: h.token, text: 'Theek hai' }); ok('writing again opens it again', q.status === 'open' && q.msgs.length === 3)
ok('they can close it', (await guest.api('help', { token: h.token, close: true })).status === 'closed'); ok('a made-up link shows nothing', (await guest.api('help', { token: 'x' })).code === 404); const h3 = await guest.api('help', { topic: 'where', text: 'Kab aayega yeh', orderToken: so.token }); ok('from the order page nothing has to be typed twice', (await guest.api('help', { token: h3.token })).order === so.ref)
ok('the help page opens, with answers', /Refund kab aayega/.test((await guest.get('/help.php')).text)); ok('nobody signed out reads requests', (await guest.get(hp)).code === 302)

/* ---- accounts */
const riya = new Person('riya'), codeOf = m => [...mails().matchAll(/(\d{6}) tera code hai/g)].at(-1)?.[1]
ok('not signed in: nothing', (await riya.api('account', { do: 'me' })).email === ''); await riya.api('account', { do: 'code', email: who.email }); const code = codeOf(), wrong = code === '111111' ? '222222' : '111111'
ok('a second code has to wait', (await riya.api('account', { do: 'code', email: who.email })).code === 429); ok('a wrong code does not work', (await riya.api('account', { do: 'enter', email: who.email, code: wrong })).code === 401); ok('nor the right code for another email', (await riya.api('account', { do: 'enter', email: 'x@example.com', code })).code === 401)
let m = await riya.api('account', { do: 'enter', email: who.email, code }); ok('the right one shows their orders, address and requests', m.email === who.email && m.orders.length > 4 && m.address.phone === who.phone && m.help.length === 2, [m.orders?.length, m.help?.length])
ok('a code works once', (await new Person('x').api('account', { do: 'enter', email: who.email, code })).code === 401); ok('still signed in on the next page', (await riya.api('account', { do: 'me' })).orders.length === m.orders.length); ok('others see nothing', (await guest.api('account', { do: 'me' })).email === '')
ok('a customer login opens no admin page', (await riya.get('/admin/orders.php')).code === 302); const cookie = riya.jar; await riya.api('account', { do: 'out' }); riya.jar = cookie; ok('signing out ends it, even with the old cookie', (await riya.api('account', { do: 'me' })).email === '')
sql("UPDATE login_codes SET at = datetime('now', '-2 minutes')"); await riya.api('account', { do: 'code', email: 'new@example.com' }); const c2 = codeOf(); for (let i = 0; i < 5; i++) await riya.api('account', { do: 'enter', email: 'new@example.com', code: c2 === '111111' ? '222222' : '111111' }); ok('five wrong guesses kill a code', (await riya.api('account', { do: 'enter', email: 'new@example.com', code: c2 })).code === 401)

/* ---- back in stock */
ok('no alert for something that can be bought', (await guest.api('alert', { id: 'batua', colour: 'tan', size: '', email: 'z@example.com' })).code === 409); await count('batua', other, String(qty('batua', other)), 0)
ok('no alert without a real email', (await guest.api('alert', { id: 'batua', colour: other, size: '', email: 'z' })).code === 422); ok('alert saved', (await guest.api('alert', { id: 'batua', colour: other, size: '', email: 'z@example.com' })).done === true); ok('the stock page shows who waits', /1 waiting/.test((await owner.get('/admin/inventory.php')).text))
await count('batua', other, '0', 4); await new Promise(r => setTimeout(r, 400)); ok('back in stock: one email, then forgotten', (mails().match(/wapas aa gaya\b/g) || []).length === 1 && sql('SELECT COUNT(*) n FROM stock_alerts')[0].n === 0, (mails().match(/wapas aa gaya\b/g) || []).length)

/* ---- photos, sizes, where it was made */
const at = '/admin/product.php?id=batua', csOf = () => sql('SELECT c.* FROM colours c WHERE product_id = ? ORDER BY sort', id('batua')), form = () => Object.assign({ category: 'batua', name: batua.name, what: batua.what, price: String(batua.price), floor: String(batua.floor), bg: batua.bg, says: batua.says, size: batua.size, fits: batua.fits, sizes: '', eyes: JSON.stringify(batua.eyes), active: '1', origin: 'India', material: 'PU' },
  ...csOf().map((k, i) => ({ [`c[${i}][key]`]: k.ckey, [`c[${i}][name]`]: k.name, [`c[${i}][hex]`]: k.hex })))
await owner.post(at, form(), [['extra[0]', PHOTO], ['extra[1]', PHOTO]]); let p = (await cat()).products.find(z => z.id === 'batua'); ok('two more photos, where it was made, and what of', p.more.length === 2 && p.origin === 'India' && p.material === 'PU', p.more)
await owner.post(at, { ...form(), 'more[]': p.more.map(z => z[0]), 'drop[]': p.more[0][0] }); ok('one removed, one kept', (await cat()).products.find(z => z.id === 'batua').more.length === 1); await owner.post(at, { ...form(), 'more[]': ['../../app/config.php', 'https://bad.example/x.webp'] }); ok('only our own uploads can be added', (await cat()).products.find(z => z.id === 'batua').more.length === 0)
const k = sql("SELECT * FROM categories WHERE slug = 'batua'")[0]; await owner.post('/admin/category.php?id=batua', { name: k.name, what: k.what, says: k.says, bg: k.bg, img: k.img, flat: String(k.flat), eyes: k.eyes, active: '1', size_help: 'Belt naap' }); ok('size help reaches the shop', (await cat()).categories.find(z => z.id === 'batua').help === 'Belt naap')
await owner.post('/admin/settings.php', { ...FACTS, blocked_pins: '79, 744', delivery_days: '3 to 5' }); const cc = await cat(); ok('the shop knows the delivery days and the pincodes it skips', cc.days.join() === '3,5' && cc.noPins.join() === '79,744', [cc.days, cc.noPins])
for (const u of ['/privacy.php', '/returns.php', '/shipping.php', '/contact.php', '/account.html', '/liked.html', '/sitemap.php']) ok(`${u} opens`, (await guest.get(u)).code === 200)
end()
