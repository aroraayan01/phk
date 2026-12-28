// Products come from the admin panel. Everything the wallet says is below.
const shop = await fetch('api/catalog.php').then(r => (r.ok ? r.json() : Promise.reject())).catch(() => ({ products: [], colours: {}, states: [], open: false, down: true }))
export const SHOP = shop, PRODUCTS = shop.products, COLOURS = shop.colours
export const get = id => PRODUCTS.find(p => p.id === id)
export const img = (id, colour) => get(id).photos[colour]
// the class a photo gets: 'photo' (a real photo, shown as a card), 'flat' (white background, blended in) or none (a cut-out)
export const flat = (p, colour) => (p.photo?.includes(colour) ? 'photo' : p.flat.includes(colour) ? 'flat' : '')
export const rs = n => '₹' + Math.round(n).toLocaleString('en-IN')
// 4 stars out of 5 as text, with words for screen readers
export const starsOf = n => `<span class="stars" role="img" aria-label="5 mein se ${n} star">${'★'.repeat(Math.round(n))}${'☆'.repeat(5 - Math.round(n))}</span>`
// the orders placed on this device, newest first. They stay in this browser only.
const MINE = 'phk.orders.v1'
export const myOrders = () => { try { return JSON.parse(localStorage.getItem(MINE)) || [] } catch { return [] } }
export const saveOrder = (ref, token) => { try { localStorage.setItem(MINE, JSON.stringify([{ ref, token, on: new Date().toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) }, ...myOrders().filter(o => o.ref !== ref)].slice(0, 20))) } catch {} }
export const forgetOrders = () => { try { localStorage.removeItem(MINE) } catch {} }
// products someone put a heart on, and the ones they opened last. Both stay in this browser.
const list = (key, max) => ({
  all: () => { try { return (JSON.parse(localStorage.getItem(key)) || []).filter(id => get(id)) } catch { return [] } },
  put(ids) { try { localStorage.setItem(key, JSON.stringify(ids.slice(0, max))) } catch {} },
})
const hearts = list('phk.liked.v1', 60), seen = list('phk.seen.v1', 12)
export const liked = hearts.all, lately = seen.all
export const like = id => { const now = liked(), on = !now.includes(id); hearts.put(on ? [id, ...now] : now.filter(x => x !== id)); return on }
export const sawIt = id => seen.put([id, ...lately().filter(x => x !== id)])
// when it would arrive if ordered now, counting working days the way the server does. null: the shop has not said.
export function arrives() {
  if (!shop.days?.length) return null
  const after = n => { const t = new Date(); while (n > 0) { t.setDate(t.getDate() + 1); if (t.getDay()) n-- } return t.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' }) }
  const [a, b] = shop.days; return a === b ? `${after(a)} tak` : `${after(a)} se ${after(b)} ke beech`
}
export const noGo = pin => (shop.noPins || []).some(x => pin.startsWith(x))
export const esc = s => String(s ?? '').replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`)
// how many can be bought of one colour and size (9 at most in one order)
export const left = (p, colour, size) => p.stock[colour]?.[size || ''] ?? 9
const sizesOf = p => (p.sizes.length ? p.sizes : [null])
export const colourLeft = (p, colour) => sizesOf(p).some(s => left(p, colour, s) > 0)
// what to show first: a colour and size that can actually be bought
export function firstPick(p) {
  const colour = p.colours.find(c => colourLeft(p, c)), can = sizesOf(p).filter(s => left(p, colour, s) > 0)
  return { colour: colour || p.colours[0], size: can[Math.floor((can.length - 1) / 2)] ?? null, sold: !colour }
}
export async function api(name, body) {
  try {
    const r = await fetch(`api/${name}.php`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-PHK': '1' }, body: JSON.stringify(body) })
    return { ok: r.ok, ...(await r.json()) }
  } catch { return { ok: false, error: 'Internet dekh. Server tak baat nahi pahunchi.' } }
}

// What the wallet says. "/" is a line break, [price] is filled in.
export const LINES = {
  hello: ['Bol,/kitna dega?', 'Price drag kar./Darr mat.', 'Dekh kya/raha hai?', 'Bohni ka/time hai.', 'Dheere bol./Padosi sunenge.'],
  // while the price is being dragged: [share of sticker price, line]
  drag: [[.03, 'Free mein/chahiye?'], [.3, 'PAGAL/HAI KYA?'], [.45, 'Pagal/hai kya?'], [.58, 'Arre arre/arre arre'], [.7, 'Bhai. Mazaak/mat kar.'], [.8, 'Hmm. Aur/thoda?'], [.9, 'Haan haan,/sun raha hoon'], [1, 'Ab aaya na/line pe.']],
  insult: ['PAGAL/HAI KYA?', 'Itne mein toh/dabba bhi nahi.', 'Chal hat./[price] de.', 'Meri mummy/ro degi.'],
  low: ['Na na./[price] kar.', 'Petrol ka kharcha/nikal. [price].', '[price]./Tera na mera.', 'Tu bhai hai./[price].'],
  last: ['Last price./[price].', 'Bas. [price]./Ab ro mat.'],
  deal: ['Chal,/le ja.', 'Theek hai. Kisi/ko batana mat.', 'Loot liya/mujhe.', 'Done. Ab/bhaag yahan se.'],
  // checkout: what it asks as each box is tapped
  ask: { gift_name: 'Kiska din/banana hai?', gift_phone: 'Unka number./Bataunga nahi.', gift_note: 'Dil se/likh.', name: 'Naam bata./Asli wala.', phone: 'Phone number de./Spam nahi karunga.', pincode: 'Pincode/bol.', line: 'Kahan/bhejun?', landmark: 'Paas mein/mandir hai?', city: 'Kaunsa/sheher?', state: 'Aur/state?', email: 'Email bhi?/Teri marzi.' },
  checkout: 'Chal, hisaab/karte hain.', wrong: 'Arre, yeh toh/galat hai.', wait: 'Ruk,/likh raha hoon.', closed: 'Dukaan abhi/khuli nahi.',
  status: { new: 'Order mil gaya./Cash ready rakh.', confirmed: 'Pack ho/raha hai.', shipped: 'Nikal gaya./Raste mein hai.', delivered: 'Mil gaya na?/Mazaa kar.', cancelled: 'Cancel?/Dil tod diya.', returned: 'Wapas/aa gaya.', return_asked: 'Wapas bhej raha?/Theek hai.' },
  gift: 'Surprise?/Main chup.', giftPay: 'Pehle paise./Phir surprise.', giftPaid: 'Paise mil gaye./Main chup.', giftSent: 'Nikal gaya./Unhe mat batana.', giftDone: 'Pahunch gaya./Ab phone aayega.',
  pay: 'Chal, paise/nikal.', payWait: 'Paise/kahan hai?', payLook: 'Ruk,/gin raha hoon.', payIn: 'Paise mil gaye./Khush.', payNot: 'Paise nahi/aaye yaar.',
  coupon: 'Coupon laga./Ab khush?', returning: 'Kya hua?/Bata.', sell: 'Tu bhi banata hai?/Aaja.', applied: 'Mil gaya./Call karenge.',
  late: 'Late hai./Sorry yaar.', kept: 'Accha kiya./Rakh le.', help: 'Haan bol./Kya hua?', helped: 'Mil gaya./Dekhta hoon.', hi: 'Kaun hai?/Email bata.', code: 'Email dekh./Code aaya?', me: 'Arre tu!/Aaja.', liked: 'Dil aa gaya?/Le ja phir.', none: 'Dil khaali/hai tera.',
  waiting: 'Pehla message/tujhe hi.', find: 'Order number/bata.', lost: 'Yahan toh/kuch nahi hai.', rate: 'Sach bol./Rounga nahi.', rated: 'Dil se/shukriya.', refused: 'Return nahi/ho paya.', policy: { returns: 'Wapas?/Theek hai yaar.', shipping: 'Aa raha hoon./Raste mein hoon.', privacy: 'Tera raaz,/mera raaz.', terms: 'Padh le./Koi nahi padhta.', contact: 'Haan bol./Sun raha hoon.' }, empty: 'Dukaan khaali/hai. Kal aana.',
  poke: ['Oye!', 'Gudgudi/hoti hai.', 'Haath/hata.', 'Bas kar/yaar.', 'MUMMY!', 'Ek baar aur/karke dikha.'],
}
