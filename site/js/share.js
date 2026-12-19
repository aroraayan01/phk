// "Dosto ko jala": a tall picture of the deal for WhatsApp status and Instagram stories.
import { img, rs, esc } from './data.js'
import { portrait } from './shopkeeper.js'
const W = 1080, H = 1920, INK = '#2a0a14', RED = '#d3134a', TINT = { sky: '#a9d3f5', haldi: '#ffd23f', pink: '#f7a8c4', mint: '#8fd6b4' }
const picture = src => new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = no; i.src = src })

export async function drawCard(p, colour, price) {
  await Promise.all(['800 100px "Anek Latin"', '600 40px "Anek Latin"'].map(f => document.fonts.load(f))).catch(() => {})
  const [{ im: wallet, eyes }, item, ball] = await Promise.all([portrait(20), picture(img(p.id, colour)), picture('img/eyeball.webp')])
  const c = Object.assign(document.createElement('canvas'), { width: W, height: H }), g = c.getContext('2d'), saved = p.price - price
  const write = (t, x, y, size, { color = INK, weight = 800, align = 'left', wide = 100, max } = {}) => {
    g.fontStretch = wide > 112 ? 'expanded' : 'normal'; g.letterSpacing = `${-size * .03}px`; g.font = `${weight} ${size}px "Anek Latin", sans-serif`
    if (max) { const w = g.measureText(t).width; if (w > max) { size *= max / w; g.letterSpacing = `${-size * .03}px`; g.font = `${weight} ${size}px "Anek Latin", sans-serif` } }
    g.fillStyle = color; g.textAlign = align; g.fillText(t, x, y); return g.measureText(t).width
  }
  const pupil = (x, y, r, dx, dy) => { const q = r * .5, px = x + dx * r, py = y + dy * r; g.fillStyle = '#14070b'; g.beginPath(); g.arc(px, py, q, 0, 7); g.fill(); g.fillStyle = '#fff'; g.beginPath(); g.arc(px - q * .34, py - q * .38, q * .27, 0, 7); g.fill() }

  g.fillStyle = TINT[p.bg] || TINT.sky; g.fillRect(0, 0, W, H)
  write('PAGAL', W / 2, 330, 250, { align: 'center', wide: 125, max: 900 }); write('HAI KYA?', W / 2, 545, 250, { align: 'center', wide: 125, max: 980 })
  const w = 1120, h = w * .8, x = -40, y = 540
  g.drawImage(wallet, x, y, w, h)
  for (const k of [0, 3]) pupil(x + eyes[k] * w, y + eyes[k + 1] * h, eyes[k + 2] * w * .82, -.12, -.05)

  // the bill
  const top = 1350, L = 90, R = W - 90
  g.fillStyle = '#fff'; g.beginPath(); g.moveTo(L, H); g.lineTo(L, top)
  for (let i = 0; i < 30; i++) { const s = (R - L) / 30; g.lineTo(L + s * (i + .5), top - 16); g.lineTo(L + s * (i + 1), top) }
  g.lineTo(R, H); g.fill()
  g.save(); g.beginPath(); g.roundRect(L + 36, top + 40, 260, 260, 28); g.clip(); g.fillStyle = TINT[p.bg] || TINT.sky; g.fillRect(L, top, 400, 400)
  const s = 250, iw = s * 1.1, ih = iw / .9, ix = L + 36 + 130 - iw / 2, iy = top + 40 + 120 - ih / 2
  if (p.flat.includes(colour)) g.globalCompositeOperation = 'multiply'
  g.drawImage(item, ix, iy, iw, ih); g.globalCompositeOperation = 'source-over'
  if (p.eyes[4]) for (const k of [0, 2]) { const r = p.eyes[4] * iw, ex = ix + p.eyes[k] * iw, ey = iy + p.eyes[k + 1] * ih; g.drawImage(ball, ex - r, ey - r, r * 2, r * 2); pupil(ex, ey, r, 0, .1) }
  g.restore()
  const tx = L + 336, room = R - tx - 36
  write(p.name, tx, top + 118, 86, { max: room })
  if (saved > 0) { const sw = write(rs(p.price), tx, top + 186, 52, { weight: 600 }); g.strokeStyle = RED; g.lineWidth = 6; g.beginPath(); g.moveTo(tx - 4, top + 170); g.lineTo(tx + sw + 4, top + 166); g.stroke() }
  else write('Poora price diya.', tx, top + 186, 46, { weight: 600, max: room })
  write(rs(price), tx, top + 300, 128, { color: RED, max: room })
  g.strokeStyle = INK; g.lineWidth = 5; g.setLineDash([16, 12]); g.beginPath(); g.moveTo(L + 36, top + 345); g.lineTo(R - 36, top + 345); g.stroke(); g.setLineDash([])
  write(saved > 0 ? `${rs(saved)} bachaye. Tu bacha ke dikha.` : 'Seedha aadmi. Tu bargain kar le.', W / 2, top + 425, 56, { align: 'center', max: R - L - 72 })
  write('pagalhaikya.com', W / 2, top + 500, 46, { align: 'center', weight: 600 })
  return c
}

export async function openCard(p, colour, price) {
  const d = document.createElement('dialog'); d.className = 'card'; d.setAttribute('aria-label', 'Share your deal')
  d.innerHTML = '<p role="status">Ruk, photo khinch raha hoon.</p>'; document.body.append(d); d.showModal()
  d.addEventListener('close', () => { d.remove(); if (src) URL.revokeObjectURL(src) }); d.addEventListener('click', e => { if (e.target === d) d.close() })
  let src
  try {
    const blob = await new Promise(async (ok, no) => { try { (await drawCard(p, colour, price)).toBlob(b => (b ? ok(b) : no()), 'image/jpeg', .9) } catch (e) { no(e) } })
    const file = new File([blob], `pagalhaikya-${p.id}.jpg`, { type: 'image/jpeg' }), link = `https://pagalhaikya.com/product.php?p=${p.id}`
    const text = p.price > price ? `${p.name} ${rs(p.price)} ka tha, maine ${rs(price)} mein uthaya. Tu bacha ke dikha: ${link}` : `${p.name}, pagalhaikya.com se. Tu bargain karke dikha: ${link}`
    src = URL.createObjectURL(blob); const canShare = !!navigator.canShare?.({ files: [file] })
    d.innerHTML = `<img src="${src}" alt="${esc(p.name)}, ${rs(price)}" width="1080" height="1920"><div class="row">${canShare ? '<button class="btn red go">Share kar</button>' : `<a class="btn red" href="https://wa.me/?text=${encodeURIComponent(text)}" target="_blank" rel="noopener">WhatsApp pe bhej</a>`}<a class="btn" href="${src}" download="${file.name}">Photo download kar</a><button class="link x">Band kar</button></div>`
    d.querySelector('.go')?.addEventListener('click', () => navigator.share({ files: [file], text }).catch(() => {}))
  } catch { d.innerHTML = '<p>Photo nahi bani. Ek baar phir try kar.</p><button class="btn x">Theek hai</button>' }
  d.querySelector('.x').addEventListener('click', () => d.close())
}
