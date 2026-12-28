// Opens Cashfree's payment page for an order. Whether the money came is decided on our server, never here.
import { api } from './data.js'
const load = src => window.Cashfree ? Promise.resolve() : new Promise((yes, no) => { const s = document.createElement('script'); s.src = src; s.onload = yes; s.onerror = () => { s.remove(); no() }; document.head.append(s) })
// Leaves the page when it works. Otherwise returns {paid: true} or {ok: false, error}
export async function payNow(token) {
  const r = await api('pay', { token })
  if (!r.ok || r.paid) return r
  try {
    await load(r.sdk)
    const x = await window.Cashfree({ mode: r.mode }).checkout({ paymentSessionId: r.session, redirectTarget: '_self' })
    if (x?.error) throw x.error
    return { ok: true, away: true }
  } catch { return { ok: false, error: 'Payment page nahi khula. Internet dekh aur phir try kar.' } }
}
export const paidYet = token => api('pay', { token, check: true })
export const cashInstead = token => api('pay', { token, cod: true })
