// The talking wallet: 22 pictures of its mouth opening, with pupils drawn on top so it can look around.
import { LINES, rs } from './data.js'
import { tickle } from './sound.js'
const N = 22, W = 1300, H = 1040
export const still = matchMedia('(prefers-reduced-motion: reduce)').matches
export const pick = a => a[Math.floor(Math.random() * a.length)]
export const clamp = (v, a, b) => Math.max(a, Math.min(b, v))
const wait = ms => new Promise(r => setTimeout(r, ms))

let frames, eyes
function load() {
  if (frames) return
  frames = Array.from({ length: N }, (_, i) => { const im = new Image(); im.src = `img/wallet/${String(i).padStart(2, '0')}.webp`; return im })
  fetch('img/wallet/eyes.json').then(r => r.json()).then(e => { eyes = e })
}
// the raw pictures, for drawing the wallet somewhere else
export const portrait = async i => { load(); while (!eyes) await wait(50); await frames[i].decode().catch(() => {}); return { im: frames[i], eyes: eyes[i] } }
const ready = f => f.complete && f.naturalWidth > 0
const pointer = { x: innerWidth * .3, y: innerHeight * .7 }
addEventListener('pointermove', e => { pointer.x = e.clientX; pointer.y = e.clientY }, { passive: true })

export class Shopkeeper {
  constructor(canvas, words) {
    this.c = canvas; this.g = canvas.getContext('2d'); this.words = words
    canvas.width = W; canvas.height = H; load()
    // each part of the face is a spring: [now, target, speed, stiffness, damping]
    this.s = {
      open: [0, .12, 0, 260, 17], lid: [0, 0, 0, 900, 50], pupil: [1, 1, 0, 300, 18],
      lx: [0, 0, 0, 170, 20], ly: [0, 0, 0, 170, 20], hop: [0, 0, 0, 330, 13], tilt: [0, 0, 0, 260, 9],
    }
    this.talk = 0; this.pokes = 0; this.look = null; this.visible = true; this.rest = 0; this.wonk = 0
    new IntersectionObserver(e => { this.visible = e[0].isIntersecting; if (this.visible) this.run() }).observe(canvas)
    new ResizeObserver(() => this.fit()).observe(words)
    document.fonts?.ready.then(() => this.fit())
    canvas.addEventListener('click', () => this.poke())
    this.blink(); this.run()
  }
  set(k, v) { this.s[k][1] = v }
  kick(k, v) { if (!still) this.s[k][2] += v }

  run() {
    if (this.on) return
    this.on = true
    let last = performance.now()
    const tick = now => {
      if (!this.visible || !this.c.isConnected) { this.on = false; return }
      const dt = Math.min(.032, (now - last) / 1000); last = now
      const r = this.c.getBoundingClientRect(), t = this.look || pointer
      const dx = t.x - (r.left + r.width * .42), dy = t.y - (r.top + r.height * .35), d = Math.hypot(dx, dy) || 1, k = Math.min(1, d / 260)
      this.set('lx', dx / d * k); this.set('ly', dy / d * k)
      for (const q of Object.values(this.s)) for (let i = 0; i < 4; i++) { q[2] += ((q[1] - q[0]) * q[3] - q[2] * q[4]) * dt / 4; q[0] += q[2] * dt / 4 }
      this.draw(); requestAnimationFrame(tick)
    }
    requestAnimationFrame(tick)
  }

  draw() {
    const g = this.g, v = k => this.s[k][0], o = clamp(v('open'), 0, 1)
    let i = Math.round(o * (N - 1))
    if (!ready(frames[i])) i = frames.reduce((b, f, k) => (ready(f) && (b < 0 || Math.abs(k - i) < Math.abs(b - i)) ? k : b), -1)
    g.clearRect(0, 0, W, H)
    this.words.style.setProperty('--wdth', 78 + 47 * o)
    if (i < 0) return
    const squash = 1 + clamp(v('hop'), -.06, .1) * .7
    g.save()
    g.translate(W * .46, H * .86 - Math.max(0, v('hop')) * 620); g.rotate(v('tilt')); g.scale(2 - squash, squash); g.translate(-W * .46, -H * .86)
    g.drawImage(frames[i], 0, 0, W, H)
    if (eyes) { const e = eyes[i]; this.eye(e[0] * W, e[1] * H, e[2] * W, o, 0); this.eye(e[3] * W, e[4] * H, e[5] * W, o, this.wonk) }
    g.restore()
  }

  eye(x, y, r, o, wonk) {
    const g = this.g, v = k => this.s[k][0], R = r * .985, p = r * .5 * clamp(v('pupil'), .35, 1.45), reach = r * .96 - p
    const hidden = o > .55 ? (o - .55) * r * 1.6 : 0 // wide open, the leather covers the bottom of the eyes
    g.save(); g.beginPath(); g.arc(x, y, R, 0, 7); g.clip()
    const px = x + v('lx') * reach, py = y + Math.min(v('ly') * reach, r * .42 - hidden)
    g.fillStyle = '#14070b'; g.beginPath(); g.arc(px, py, p, 0, 7); g.fill()
    g.fillStyle = '#fff'; g.beginPath(); g.arc(px - p * .34, py - p * .38, p * .26, 0, 7); g.fill()
    g.beginPath(); g.arc(px + p * .3, py + p * .34, p * .1, 0, 7); g.fill()
    const lid = clamp(v('lid') + wonk, 0, 1)
    if (lid > .02) {
      const t = y - R + lid * R * 2, bend = t + R * .3 * (1 - lid)
      g.fillStyle = '#c0692a'; g.beginPath(); g.moveTo(x - R * 1.1, y - R * 1.2); g.lineTo(x + R * 1.1, y - R * 1.2); g.lineTo(x + R * 1.1, t); g.quadraticCurveTo(x, bend, x - R * 1.1, t); g.fill()
      g.strokeStyle = '#7a3c12'; g.lineWidth = r * .07; g.beginPath(); g.moveTo(x + R * 1.1, t); g.quadraticCurveTo(x, bend, x - R * 1.1, t); g.stroke()
    }
    g.restore()
  }

  async blink() {
    while (true) {
      await wait(1800 + Math.random() * 3800)
      if (!this.c.isConnected) return
      if (!this.visible) continue
      this.set('lid', 1); await wait(120); this.set('lid', this.rest)
    }
  }
  face(name) {
    const f = { calm: [0, 1, 0], shock: [0, .42, 0], doubt: [.34, .85, .12], happy: [0, 1.3, 0], bored: [.42, 1, 0] }[name]
    this.rest = f[0]; this.set('lid', f[0]); this.set('pupil', f[1]); this.wonk = f[2]
  }

  // Text is sized once at its widest, so it can stretch with the mouth and never overflow.
  fit() {
    const w = this.words
    if (!w.clientWidth || !w.firstChild) return
    const probe = w.cloneNode(true); probe.removeAttribute('aria-live'); probe.setAttribute('aria-hidden', 'true')
    probe.style.cssText = 'position:absolute;visibility:hidden;left:0;top:0;margin:0;width:max-content;height:auto;font-size:100px;--wdth:125'
    w.parentNode.append(probe)
    const pw = probe.offsetWidth, ph = probe.offsetHeight; probe.remove()
    if (pw) w.style.setProperty('--fs', Math.min(w.clientWidth / pw, w.clientHeight / ph) * 98 + 'px')
  }
  put(text, shown) {
    if (text === this.text && shown) return
    this.text = text; this.words.replaceChildren()
    for (const line of text.split('/')) {
      const b = document.createElement('b')
      line.split(' ').forEach((x, k) => { if (k) b.append(' '); const i = document.createElement('i'); i.textContent = x; if (shown) i.className = 'in'; b.append(i) })
      this.words.append(b, ' ')
    }
    this.fit()
  }

  // Say a line out loud: one flap of the mouth per word.
  async say(text, { price, loud } = {}) {
    if (price != null) text = text.replace('[price]', rs(price))
    loud ??= text === text.toUpperCase()
    const id = ++this.talk; this.put(text, still)
    if (still) { this.set('open', .5); return }
    if (loud) { this.kick('hop', 1.6); this.kick('tilt', 1.5) }
    for (const w of [...this.words.querySelectorAll('i')]) {
      w.classList.add('in'); this.set('open', loud ? 1 : .42 + Math.random() * .3); await wait(loud ? 190 : 120)
      if (id !== this.talk) return
      this.set('open', .14); await wait(loud ? 110 : 85 + w.textContent.length * 8)
      if (id !== this.talk) return
    }
    this.set('open', loud ? .62 : .2)
  }
  // Live reaction while the price is dragged: lower offer, wider mouth.
  react(share) {
    this.talk++; this.put((LINES.drag.find(d => share <= d[0]) || LINES.drag.at(-1))[1], true)
    this.set('open', clamp(1.12 - share * 1.05, .06, 1)); this.face(share < .5 ? 'shock' : share < .8 ? 'doubt' : 'happy')
    if (share < .3 && Math.random() < .25) this.kick('tilt', (Math.random() - .5) * 2)
  }
  poke() {
    const l = LINES.poke[this.pokes++ % LINES.poke.length], now = performance.now()
    // quick tickles in a row make the giggle higher; a pause starts it over
    this.streak = now - (this.lastPoke || 0) < 2500 ? (this.streak || 0) + 1 : 0; this.lastPoke = now
    tickle(this.streak, l.startsWith('MUMMY'))
    this.kick('hop', 1.9); this.kick('tilt', Math.random() < .5 ? 1.6 : -1.6); this.face('shock'); this.say(l)
    setTimeout(() => this.face('calm'), 1300)
  }
}
