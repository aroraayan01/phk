// Gifts: somebody else's name and address, paid by UPI before they ship, and nothing that spoils the surprise.
import { ok, sql, mails, plain, owner, guest, buy, one, see, page, go, who, makeSeller, FACTS, once, price, cat, end } from './person.mjs'
const set = x => owner.post('/admin/settings.php', { ...FACTS, gift_fee: '30', upi_id: 'shop@okbank', ...x })
const G = { gift: true, gift_name: 'Meera Rao', gift_phone: '9822200002', gift_note: 'Happy birthday <b>Meera</b>!', line: '7, Lake Road, Powai', city: 'Mumbai', state: 'Maharashtra', pincode: '400076' }
const row = o => sql('SELECT * FROM orders WHERE ref = ?', o.ref)[0], titles = o => o.journey.map(s => `${s.state}:${s.title}`), today = new Date(Date.now() + 198e5).toISOString().slice(0, 10)
const paid = (o, how = 'UPI 4012') => owner.post(page(o), { do: 'paid', on: today, how })
ok('a wrong UPI ID is not saved', /does not look right/.test((await set({ upi_id: 'nope' })).said)); await set({}); ok('checkout knows the price', (await cat()).gift === 30 && (await cat()).giftUpi === true)
ok('the UPI ID is not in the public list', !JSON.stringify(await cat()).includes('shop@okbank'))

/* ---- ordering */
const bad = await guest.api('order', { ...who, once: once(), gift: true, items: [{ ...one('batua'), price: price.batua }] }); ok('a gift needs a name and a number', bad.code === 422 && bad.fields.gift_name && bad.fields.gift_phone, bad)
ok('and not your own number', /tera number/.test((await guest.api('order', { ...who, ...G, gift_phone: who.phone, once: once(), items: [{ ...one('batua'), price: price.batua }] })).fields?.gift_phone))
const n0 = mails().length, a = await buy(one('batua'), G); let r = row(a), o = await see(a)
ok('30 rupees more', r.total === price.batua + 80 + 30 && r.gift_fee === 30, r.total); ok('the buyer stays the customer, the address is theirs', r.name === who.name && r.phone === who.phone && r.gift_name === 'Meera Rao' && r.city === 'Mumbai')
ok('the page asks for the money first', o.pay?.amount === r.total && o.pay.upi === 'shop@okbank' && !o.cod && !o.paid && titles(o).includes('next:Tere paise aayenge') && o.eta === '', o.pay)
const m1 = mails().slice(n0); ok('the buyer gets the UPI ID and no word of cash on delivery', /To: riya@example.com[\s\S]*shop@okbank/.test(m1) && !/cash on delivery/.test(m1)); ok('the team is told to wait and to keep quiet', /GIFT for Meera Rao[\s\S]*never to Meera Rao/.test(m1))
const plainOrder = await buy(one('batua')); ok('an ordinary order costs and works as before', row(plainOrder).total === price.batua + 80 && row(plainOrder).payment === 'cod' && row(plainOrder).gift_name === '' && (await see(plainOrder)).gift === null)
const sly = await buy(one('batua'), { gift_name: 'X', gift_phone: '9' }); ok('gift details without the box ticked are dropped', row(sly).gift_name === '' && row(sly).payment === 'cod')

/* ---- paying */
ok('it cannot be confirmed before the money', /not paid for yet/.test((await go(a, 'confirmed')).said) && row(a).status === 'new'); ok('the page has no confirm button yet', !(await owner.get(page(a))).text.includes('Confirm order</button>'))
ok('the team sees it waiting', /1 gift is waiting for payment/.test(plain((await owner.get('/admin/')).text)) && (await owner.get('/admin/orders.php?need=pay')).text.includes(a.ref))
await paid(a); o = await see(a); ok('money in: the page says so and has a day', o.paid && !o.pay && titles(o).includes('now:Paise mil gaye') && o.eta !== '', titles(o)); ok('the buyer is told', /Paise mil gaye, PHK/.test(mails())); ok('recorded once', row(a).paid_note === 'UPI 4012' && (await paid(a, 'again')) && row(a).paid_note === 'UPI 4012')
const p = (await owner.get(page(a))).text; ok('nothing to collect', /Paid by UPI on .*collect nothing/.test(p) && !/Collect in cash/.test(p)); ok('the slip hides prices when printed', p.includes('card slip gift') && /class="sum cost"/.test(p))
ok('the card shows as text, not run', p.includes('&lt;b&gt;Meera&lt;/b&gt;') && !p.includes('<b>Meera</b>!')); ok('the deliver-to name is theirs', /class="addr"><b>Meera Rao/.test(p))
await owner.post(page(a), { do: 'address', name: 'Meera R Rao', phone: '9822200003', line: '8, Lake Road, Powai', landmark: '', city: 'Mumbai', state: 'Maharashtra', pincode: '400076' }); ok('correcting the address leaves the buyer alone', row(a).gift_name === 'Meera R Rao' && row(a).gift_phone === '9822200003' && row(a).name === who.name && row(a).phone === who.phone)
ok('found by who it is for', (await owner.get('/admin/orders.php?q=Meera')).text.includes(a.ref)); const csv = (await owner.get('/admin/orders.php?csv=1')).text; ok('and in the download', csv.includes('Meera R Rao') && csv.includes('Gift for'))

/* ---- on its way, the bill, coming back */
const n1 = mails().length; await go(a, 'confirmed', 'shipped'); await owner.post(page(a), { do: 'step', kind: 'out', note: '' }); await go(a, 'delivered'); const m2 = mails().slice(n1)
ok('no email goes about cash', !/Cash/i.test(m2) && /gift raste mein/.test(m2) && /tera gift mil gaya/.test(m2), m2)
const b = plain((await guest.get(`/bill.php?t=${a.token}`)).text); ok('the bill has the packing and both people', /Gift packing/.test(b) && /Bill to Riya Shah/.test(b) && /Ship to Meera R Rao/.test(b) && b.includes((price.batua + 110).toLocaleString('en-IN')), b)
ok('they cannot look it up with their number', (await guest.api('track', { ref: a.ref, phone: '9822200003' })).code === 404)
await guest.api('track', { token: a.token, return: { reason: 'mind' } }); await owner.post(page(a), { to: 'returned', restock: '1' }); ok('changed their mind: delivery and packing stay', new RegExp(`name="amount" value="${price.batua}"`).test((await owner.get(page(a))).text)); ok('the refund goes to the buyer', /goes back to the buyer/.test((await owner.get(page(a))).text) && (await see(a)).refundDue)

/* ---- cancelling */
const c = await buy(one('batua'), G); let x = await guest.api('track', { token: c.token, cancel: true }); ok('cancelled before paying: no refund is promised', x.status === 'cancelled' && !x.refundDue && !x.paid && !(await owner.get('/admin/orders.php?need=refund')).text.includes(c.ref))
await paid(c); x = await see(c); ok('the money had come after all: now it is', x.refundDue && x.canUpi && (await owner.get('/admin/orders.php?need=refund')).text.includes(c.ref), x.journey)
const d = await buy(one('batua'), G); await paid(d); x = await guest.api('track', { token: d.token, cancel: true }); ok('cancelled after paying: a refund is due', x.refundDue === true)

/* ---- another colour instead */
const w = await buy(one('batua'), G), other = sql("SELECT ckey FROM colours WHERE product_id = (SELECT id FROM products WHERE slug = 'batua') AND ckey <> ?", one('batua').colour)[0].ckey
await paid(w); await go(w, 'confirmed', 'shipped', 'delivered'); await guest.api('track', { token: w.token, return: { reason: 'size', swap: { colour: other, size: '' } } }); await owner.post(page(w), { to: 'returned', restock: '1' })
const nx = sql('SELECT * FROM orders WHERE ref = ?', (await owner.post(page(w), { do: 'exchange' })).to.split('ref=')[1])[0]; ok('an exchanged gift still goes to them, with nothing to pay', nx.gift === 1 && nx.gift_name === 'Meera Rao' && nx.payment === 'exchange' && nx.status === 'confirmed' && (await see(nx)).pay === null, nx)

/* ---- no UPI ID, free packing */
await set({ upi_id: '', gift_fee: '0' }); const n2 = mails().length, e = await buy(one('batua'), G); ok('without a UPI ID the team sends the details', (await see(e)).pay.upi === '' && /WhatsApp pe bata denge/.test(mails().slice(n2)) && /There is no UPI ID/.test((await owner.get(page(e))).text) && row(e).gift_fee === 0); await set({})

/* ---- sellers: two parcels, one charge, one payment */
const s = await makeSeller('Agra Works', 'agra@walk.test'), two = await buy([one('batua'), { id: s.slug, colour: 'kala', size: '', qty: 1 }], G), parts = sql('SELECT * FROM orders WHERE basket = (SELECT basket FROM orders WHERE ref = ?) ORDER BY id', two.ref)
ok('two parcels pay for packing once', parts.length === 2 && parts[0].gift_fee === 30 && parts[1].gift_fee === 0); ok('the page asks for both together', (await see(two)).pay.amount === parts[0].total + parts[1].total)
const sp = (await s.get(page(parts[1]))).text; ok('the seller sees who it is for, not who bought it', sp.includes('Meera Rao') && !sp.includes(who.phone) && !sp.includes('Riya') && !sp.includes('>WhatsApp<'))
ok('a seller cannot say it was paid', (await s.post(page(parts[1]), { do: 'paid', on: today })) && row(parts[1]).paid_on === ''); ok('nor ship it', /not paid for yet/.test((await s.post(page(parts[1]), { to: 'confirmed' })).said))
const list = (await s.get('/admin/orders.php')).text, dl = (await s.get('/admin/orders.php?csv=1')).text; ok('nor find the buyer in the list or the download', !list.includes('Riya') && !dl.includes('Riya') && !dl.includes(who.phone))
await paid(two); ok('one payment covers both', row(parts[0]).paid_on !== '' && row(parts[1]).paid_on !== ''); await s.post(page(parts[1]), { to: 'confirmed' }); ok('then the seller can', row(parts[1]).status === 'confirmed')
const own = await buy({ id: s.slug, colour: 'kala', size: '', qty: 1 }, G); await paid(own); await go(own, 'confirmed', 'shipped', 'delivered'); ok('a seller who packs the gift gets the charge', /\+₹910\b/.test(plain((await s.get('/admin/earnings.php')).text)), plain((await s.get('/admin/earnings.php')).text).slice(0, 600))
ok('reports add up', /Gift packing \+₹/.test(plain((await owner.get('/admin/reports.php')).text))); for (const u of ['/help.php', '/shipping.php', '/returns.php', '/privacy.php']) ok(`${u} talks about gifts`, /gift/i.test((await guest.get(u)).text))
end()
