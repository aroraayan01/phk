// A pretend Cashfree for tests: the parts of their API the shop uses, and a page with "pay" buttons for trying it by hand.
//   node test/cashfree.mjs 8199        then start the shop with PHK_CF=http://127.0.0.1:8199
import http from 'http'
import crypto from 'crypto'
export const KEYS = { id: 'TEST10000001pretend', secret: 'cfsk_ma_test_pretend0000' }, LIVE = { id: '10000001pretend', secret: 'cfsk_ma_prod_pretend0000' }
export function fake(port) {
  const orders = new Map(), box = { orders, down: false, calls: [], refund: 'PENDING', sessions: 0 }
  const paid = (o, status = 'SUCCESS') => { o.payments.push({ cf_payment_id: String(7e9 + ++box.sessions), order_id: o.order_id, payment_group: 'upi', payment_status: status, payment_amount: o.order_amount, bank_reference: 'BANK' + box.sessions }); if (status === 'SUCCESS') o.order_status = 'PAID' }
  box.pay = (id, status) => paid(orders.get(id), status)
  box.sign = (body, secret = KEYS.secret, at = String(Date.now())) => ({ 'Content-Type': 'application/json', 'x-webhook-timestamp': at, 'x-webhook-signature': crypto.createHmac('sha256', secret).update(at + body).digest('base64') })
  box.server = http.createServer(async (q, r) => {
    let raw = ''; for await (const c of q) raw += c
    const url = new URL(q.url, 'http://x'), out = (code, x) => { r.writeHead(code, { 'Content-Type': 'application/json' }); r.end(JSON.stringify(x)) }
    if (url.pathname === '/sdk.js') { r.writeHead(200, { 'Content-Type': 'text/javascript' }); return r.end(`window.Cashfree = () => ({ checkout: async x => { location.href = 'http://127.0.0.1:${port}/page?s=' + x.paymentSessionId } })`) }
    if (url.pathname === '/page') {
      const o = [...orders.values()].find(o => o.payment_session_id === url.searchParams.get('s')); if (!o) return out(404, {})
      if (url.searchParams.get('do')) { if (url.searchParams.get('do') === 'yes') paid(o); else paid(o, 'FAILED'); r.writeHead(302, { Location: o.order_meta.return_url }); return r.end() }
      r.writeHead(200, { 'Content-Type': 'text/html' }); return r.end(`<title>Pretend Cashfree</title><body style="font:20px sans-serif;padding:40px"><h1>Pretend Cashfree</h1><p>Rs ${o.order_amount} for ${o.order_id}</p><a href="?s=${o.payment_session_id}&do=yes">Pay</a> &nbsp; <a href="?s=${o.payment_session_id}&do=no">Fail</a>`)
    }
    box.calls.push([q.method, url.pathname, raw]); if (box.down) return q.socket.destroy()
    if (![KEYS, LIVE].some(k => k.id === q.headers['x-client-id'] && k.secret === q.headers['x-client-secret'])) return out(401, { message: 'authentication Failed', type: 'authentication_error' })
    if (!q.headers['x-api-version']) return out(400, { message: 'version missing' })
    const [, , , id, what, rid] = url.pathname.split('/'), b = raw ? JSON.parse(raw) : {}
    if (q.method === 'POST' && !id) {
      if (orders.has(b.order_id) || !/^[\w-]{3,45}$/.test(b.order_id) || !(b.order_amount >= 1) || !/^[a-z0-9]{3,50}$/i.test(b.customer_details.customer_id) || !/^\d{10}$/.test(b.customer_details.customer_phone) || !(new Date(b.order_expiry_time) > Date.now()) || !(b.order_meta.return_url.length <= 250)) return out(400, { message: 'bad order' })
      const o = { ...b, order_status: 'ACTIVE', payment_session_id: 'session_' + ++box.sessions, payments: [], refunds: [] }; orders.set(b.order_id, o); return out(200, o)
    }
    const o = orders.get(id); if (!o) return out(404, { message: 'order not found', type: 'invalid_request_error' })
    if (q.method === 'PATCH') { if (o.order_status === 'ACTIVE') o.order_status = box.stuck ? 'TERMINATION_REQUESTED' : 'TERMINATED'; return out(200, o) }
    if (what === 'payments') return out(200, o.payments)
    if (what === 'refunds' && q.method === 'POST') {
      if (!/^[a-z0-9]{3,40}$/i.test(b.refund_id)) return out(400, { message: 'refund_id : invalid' })
      if (box.refund === 'NO') return out(400, { message: 'insufficient balance' })
      if (o.refunds.some(x => x.refund_id === b.refund_id) || o.refunds.reduce((a, x) => a + x.refund_amount, 0) + b.refund_amount > o.order_amount) return out(400, { message: 'refund amount too high' })
      const f = { ...b, refund_status: box.refund, refund_arn: null, status_description: 'In Progress' }; o.refunds.push(f); if (box.lose) { box.lose = false; return q.socket.destroy() } return out(200, f)
    }
    if (what === 'refunds') { const f = o.refunds.find(x => x.refund_id === rid); return f ? out(200, f) : out(404, { message: 'refund not found' }) }
    out(200, o)
  })
  return new Promise(yes => box.server.listen(port, '127.0.0.1', () => yes(box)))
}
if (process.argv[1]?.endsWith('cashfree.mjs')) { await fake(+process.argv[2] || 8199); console.log('Pretend Cashfree is on', process.argv[2] || 8199) }
