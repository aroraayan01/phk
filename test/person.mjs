// The people and the shortcuts the walks share. It signs the owner in and opens the shop.
// Local throwaway shops only: the walks order, refund, delete and move dates in the database.
import fs from 'fs'
import path from 'path'
import { execFileSync } from 'child_process'
import { fileURLToPath } from 'url'
const [, , BASE, EMAIL, PASS] = process.argv, here = path.dirname(fileURLToPath(import.meta.url)), PHOTO = path.join(here, '../site/img/p/jhola-tan.webp')
if (!/127\.0\.0\.1|localhost/.test(BASE || '')) { console.error('Local addresses only'); process.exit(1) }
let fails = 0, done = 0
const ok = (name, yes, info = '') => { done++; if (!yes) { fails++; console.log('FAIL', name, info) } else console.log('  ok', name) }
const BROKEN = /<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>|Uncaught |Stack trace/
class Person {
  constructor(name) { this.name = name; this.jar = '' }
  async get(url, o = {}) {
    const r = await fetch(BASE + url, { redirect: 'manual', ...o, headers: { Cookie: this.jar, ...o.headers } })
    const c = r.headers.getSetCookie().map(x => x.split(';')[0]).filter(x => !x.endsWith('=')); if (c.length) this.jar = c.at(-1)
    return { code: r.status, to: r.headers.get('location') || '', type: r.headers.get('content-type') || '', text: await r.text() }
  }
  async api(name, body) { const r = await this.get(`/api/${name}.php`, { method: 'POST', body: JSON.stringify(body), headers: { 'Content-Type': 'application/json', 'X-PHK': '1' } }); return { code: r.code, ...JSON.parse(r.text) } }
  // posts a form with this person's own token, then returns the page they land on, so messages can be read
  async post(page, data, files = []) {
    const token = (await this.get(page)).text.match(/name="csrf" value="([a-f0-9]{64})"/)?.[1] ?? (await this.get('/admin/account.php')).text.match(/name="csrf" value="([a-f0-9]{64})"/)?.[1] ?? 'none'
    const f = new FormData(); f.set('csrf', token); for (const [k, v] of Object.entries(data)) for (const x of [v].flat()) f.append(k, x)
    for (const [k, p] of files) f.set(k, new Blob([fs.readFileSync(p)], { type: 'image/webp' }), path.basename(p))
    const r = await this.get(page, { method: 'POST', body: f }); return { ...r, said: r.to ? ((await this.get(r.to)).text.match(/<p class="flash[^>]*role="status">(.*?)<\/p>/)?.[1] ?? '') : r.text.match(/role="alert">(.*?)<\/div>/s)?.[1] ?? '' }
  }
  async signIn(email, password) { const r = await this.post('/admin/login.php', { email, password }); return r.to === '/admin/' }
}
const sql = (q, ...args) => JSON.parse(execFileSync(process.env.PHP || 'php', ['-r', '$d = new PDO("sqlite:" . getenv("PHK_DATA") . "/phk.sqlite", null, null, [PDO::ATTR_ERRMODE => 2, PDO::ATTR_DEFAULT_FETCH_MODE => 2]); $s = $d->prepare($argv[1]); $s->execute(json_decode($argv[2])); echo json_encode($s->fetchAll());', '--', q, JSON.stringify(args)]).toString() || '[]')
const mails = () => { try { return fs.readFileSync(process.env.PHK_DATA + '/mail.log', 'utf8') } catch { return '' } }
const plain = s => s.replace(/<.*?>/g, ' ').replace(/\s+/g, ' ')

const owner = new Person('owner'), guest = new Person('guest')
ok('owner signs in', await owner.signIn(EMAIL, PASS))
const FACTS = { shop_open: '1', policies_live: '1', business_name: 'PHK Traders', business_address: '1 Test Road\nDelhi 110001', business_state: 'Delhi', gstin: '07ABCDE1234F1Z5', gst_rate: '12', invoice_prefix: 'PHK', support_phone: '9876543210', support_email: 'help@example.com', notify_email: 'shop@example.com', grievance_name: 'Asha', grievance_role: 'Grievance Officer', delivery_days: '4 to 7', return_days: '7', refund_days: '5', return_courier: 'customer', delivery_fee: '80', free_over: '0', blocked_pins: '', low_stock: '3', sellers_open: '1', default_commission: '20' }
await owner.post('/admin/settings.php', FACTS)
let n = 0; const once = () => `walk-${Date.now()}-${String(n++).padStart(6, '0')}`
const who = { name: 'Riya Shah', phone: '9811100001', pincode: '110001', line: '12, Test Gali, Karol Bagh', landmark: '', city: 'Delhi', state: 'Delhi', email: 'riya@example.com' }
const one = (id, x = {}) => ({ id, colour: 'tan', size: '', qty: 1, ...x })
const cat = async () => JSON.parse((await guest.get('/api/catalog.php')).text), price = Object.fromEntries((await cat()).products.map(p => [p.id, p.price]))
const buy = async (items, x = {}, p = guest) => { const r = await p.api('order', { ...who, once: once(), items: [items].flat().map(i => ({ price: price[i.id], ...i })), ...x }); if (!r.token) throw new Error(JSON.stringify(r)); return r }
const see = o => guest.api('track', { token: o.token }), page = o => `/admin/order.php?ref=${o.ref}`
const go = async (o, ...steps) => { let r; for (const to of steps) r = await owner.post(page(o), { to, courier: 'Delhivery', tracking: 'D1', restock: '1' }); return r }
const makeSeller = async (name, email) => {
  const at = (await owner.post('/admin/sellers.php', { do: 'add', name })).to
  await owner.post(at, { do: 'details', name, person: 'P', phone: '9800000001', email, city: 'Agra', state: 'Uttar Pradesh', address: 'Shop 4', gstin: '', commission: '20', pay_to: 'x@upi', note: 'SECRET NOTE' })
  await owner.post(at, { do: 'login', email, who: 'P', pass: 'walk-pass-seller' }); const p = new Person('seller: ' + name); await p.signIn(email, 'walk-pass-seller'); p.at = at
  const r = await p.post('/admin/product.php', { category: 'batua', name: name + ' Batua', what: 'Wallet', price: '1000', floor: '700', bg: 'mint', says: '', size: '', fits: '', sizes: '', eyes: '[]', active: '1', 'c[0][key]': '', 'c[0][name]': 'Kala', 'c[0][hex]': '#111111', 'c[0][stock][_]': '50' }, [['photo[0]', PHOTO]])
  p.slug = r.to.split('id=')[1]; await owner.post('/admin/product.php?id=' + p.slug, { do: 'approve' }); price[p.slug] = 1000; return p
}
const end = () => { console.log(`\n${done - fails} of ${done} passed`); process.exit(fails ? 1 : 0) }
export { BASE, once, page, ok, BROKEN, Person, sql, mails, plain, owner, FACTS, who, one, cat, buy, see, go, makeSeller, here, PHOTO, guest, EMAIL, PASS, price, end }
