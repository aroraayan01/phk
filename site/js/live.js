// Tells the shop someone is here, every 30 seconds while the page is in view (Admin > Live).
// A random number stands in for the visitor. No name, phone or address is sent.
import { readBag, priceOf } from './bag.js'

const KEY = 'phk.visit.v1', ok = s => /^[a-z0-9]{16,32}$/.test(s || '')
const fresh = () => Array.from(crypto.getRandomValues(new Uint8Array(20)), b => (b % 36).toString(36)).join('')
let vid = ''
try { vid = localStorage.getItem(KEY); if (!ok(vid)) { vid = fresh(); localStorage.setItem(KEY, vid) } } catch { vid = fresh() }

export function live() {
  const path = location.pathname.split('/').pop() || 'index.html', q = new URLSearchParams(location.search)
  const kind = { 'index.html': 'home', 'product.php': 'product', 'checkout.html': 'checkout', 'order.html': 'order', 'sell.php': 'sell', 'category.php': 'category', 'help.php': 'help', 'account.html': 'account', 'liked.html': 'liked' }[path] || (path.endsWith('.php') ? 'policy' : 'home')
  let from = q.get('utm_source') || ''
  try { if (!from && document.referrer) from = new URL(document.referrer).hostname } catch {}
  const send = (more = {}) => {
    const bag = readBag()
    fetch('api/ping.php', { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', 'X-PHK': '1' },
      body: JSON.stringify({ v: vid, p: kind, s: q.get({ product: 'p', category: 'c' }[kind]) || '', b: bag.reduce((a, i) => a + i.qty, 0), bv: bag.reduce((a, i) => a + priceOf(i) * i.qty, 0), ...more }) }).catch(() => {})
  }
  send({ n: true, r: from })
  setInterval(() => { if (!document.hidden) send() }, 30000)
  document.addEventListener('visibilitychange', () => { if (!document.hidden) send() })
  addEventListener('phk:haggle', () => send({ h: 1 }))
}
