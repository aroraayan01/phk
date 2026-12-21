// One round of bargaining: a price you drag, three offers, then the wallet's last price.
import { LINES, rs, img, flat, esc, firstPick, COLOURS } from './data.js'
import { Shopkeeper, pick, clamp, still } from './shopkeeper.js'
import { addToBag } from './bag.js'
import { openCard } from './share.js'
const TRIES = 3, KEY = 'phk.haggle.v1', HOLD = 30 * 60e3
const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY)) || {} } catch { return {} } }
const save = (id, v) => { try { const a = read(); a[id] = v; sessionStorage.setItem(KEY, JSON.stringify(a)) } catch {} }
const nine = n => Math.round(n / 10) * 10 - 1

export class Haggle {
  constructor(root, product, { colour = firstPick(product).colour, size = firstPick(product).size } = {}) {
    this.root = root; this.p = product; this.colour = colour; this.size = size
    const $ = this.$ = s => root.querySelector(s)
    this.keeper = new Shopkeeper($('canvas'), $('.words')); this.range = $('input[type=range]')
    const fresh = { tries: 0, ask: product.price }, old = read()[product.id]
    const st = this.st = old && !(old.deal && old.until < Date.now()) ? old : fresh
    Object.assign(this.range, { min: 0, max: product.price, step: 1, value: Math.round(product.price * .62) })
    this.range.addEventListener('input', () => { this.touched = true; this.show(); this.keeper.look = this.thumb(); this.keeper.react(this.range.value / product.price) })
    this.range.addEventListener('change', () => { this.keeper.look = null })
    $('.offer').addEventListener('click', () => this.offer())
    $('.take').addEventListener('click', () => this.deal(this.st.ask))
    $('.again').addEventListener('click', () => this.reset())
    $('.put').addEventListener('click', () => this.put())
    $('.brag').addEventListener('click', () => openCard(this.p, this.colour, this.st.deal))
    this.show(); this.state()
    if (st.deal) this.deal(st.deal, true)
    else setTimeout(() => { if (!this.touched) this.keeper.say(LINES.hello[0]) }, 500)
    if (!still) this.timer = setInterval(() => {
      if (!this.touched && this.keeper.visible && !document.hidden && !this.st.deal) this.keeper.say(pick(LINES.hello))
      this.touched = false
    }, 8000)
  }
  thumb() { const r = this.range.getBoundingClientRect(); return { x: r.left + r.width * this.range.value / this.range.max, y: r.top } }
  show() {
    const v = +this.range.value
    this.root.style.setProperty('--at', v / this.p.price); this.$('.tag').textContent = rs(v)
    this.$('.offer').textContent = `${rs(v)} dunga`; this.range.setAttribute('aria-valuetext', rs(v))
  }
  state() {
    const { tries, ask, deal } = this.st, left = TRIES - tries
    this.root.classList.toggle('done', !!deal); this.root.classList.toggle('last', left <= 0 && !deal)
    this.$('.sticker').innerHTML = ask < this.p.price ? `<s>${rs(this.p.price)}</s> ${rs(ask)}` : rs(ask)
    this.$('.left').textContent = left > 1 ? `${left} offer bache hain` : left === 1 ? 'Aakhri offer. Soch ke.' : 'Offer khatam. Lena hai toh le.'
    const t = this.$('.take'); t.hidden = ask >= this.p.price || !!deal; t.textContent = `${rs(ask)} theek hai`
  }
  offer() {
    this.touched = true
    const v = +this.range.value, { price, floor } = this.p, st = this.st, k = this.keeper
    if (st.tries >= TRIES || st.deal) return
    const turn = st.tries++, room = price - floor
    // the first offer has to be decent, by the third anything above the floor is fine
    if (v >= st.ask || v >= floor + room * [.45, .2, 0][turn]) return this.deal(Math.min(v, price))
    const insult = v < price * .5
    // a fair offer brings the wallet part of the way down, a silly one barely moves it
    if (st.tries < TRIES) {
      st.ask = clamp(nine(st.ask - (st.ask - floor) * (insult ? .12 : .45)), floor, st.ask)
      k.face(insult ? 'shock' : 'doubt')
      if (insult) k.say(turn === 0 ? LINES.insult[0] : pick(LINES.insult.slice(1)), { price: st.ask, loud: true })
      else k.say(pick(LINES.low), { price: st.ask })
    } else {
      st.ask = clamp(nine(floor + room * (insult ? .55 : .12)), floor, st.ask)
      k.face('bored'); k.say(pick(LINES.last), { price: st.ask })
    }
    save(this.p.id, st); this.state()
  }
  deal(price, again) {
    const st = this.st, off = this.p.price - price, set = (s, t) => { this.$(s).textContent = t }
    this.touched = true; st.deal = price; st.until ||= Date.now() + HOLD; save(this.p.id, st); this.state()
    this.keeper.face('happy'); this.keeper.say(pick(LINES.deal)); if (!again) this.keeper.kick('hop', 2.4)
    set('.bill-name', `${this.p.name}, ${COLOURS[this.colour][0]}`); set('.bill-list', rs(this.p.price))
    set('.bill-off', off > 0 ? '- ' + rs(off) : 'Zero. Seedha aadmi.'); set('.bill-total', rs(price))
    if (!again) this.$('.put').focus({ preventScroll: true })
  }
  put() {
    addToBag({ id: this.p.id, colour: this.colour, size: this.size, price: this.st.deal, until: this.st.deal < this.p.price ? this.st.until : null })
    this.root.dispatchEvent(new CustomEvent('bagged', { bubbles: true }))
  }
  reset() { this.st = { tries: 0, ask: this.p.price }; save(this.p.id, this.st); this.state(); this.keeper.face('bored'); this.keeper.say('Phir se?/Chal, bol.') }
  stop() { clearInterval(this.timer) }
}

export const counter = (p, colour) => `
  <p class="words" aria-live="polite"></p>
  <canvas role="img" aria-label="A leather wallet with googly eyes, talking"></canvas>
  <div class="bargain">
    <div class="what"><img class="${flat(p, colour)}" src="${img(p.id, colour)}" alt="" width="90" height="100"><p><b>${esc(p.name)}</b> ${esc(p.what)}<br><span class="sticker"></span></p></div>
    <div class="slide"><output class="tag"></output><input type="range" aria-label="Your price for ${esc(p.name)}"></div>
    <div class="acts"><p class="left"></p><button class="btn take" hidden></button><button class="btn red offer"></button></div>
  </div>
  <div class="bill" role="group" aria-label="Deal">
    <dl><div><dt class="bill-name"></dt><dd class="bill-list"></dd></div><div><dt>Tera bargain</dt><dd class="bill-off"></dd></div><div class="sum"><dt>Final</dt><dd class="bill-total"></dd></div></dl>
    <p>30 minute tak yehi price. Phir mood badal jayega.</p>
    <button class="btn red put">Thaile mein daal</button><button class="btn brag">Dosto ko jala</button><button class="link again">Phir se bargain karunga</button>
  </div>`

export function openHaggle(p, colour, size) {
  dispatchEvent(new Event('phk:haggle'))   // counted in Admin > Live
  const d = document.createElement('dialog'), lock = v => document.documentElement.classList.toggle('locked', v)
  d.className = 'counter'; d.setAttribute('aria-label', `Bargain for ${p.name}`)
  d.innerHTML = `<button class="x">Rehne de</button><div class="stage ${p.bg}">${counter(p, colour)}</div>`
  document.body.append(d); d.showModal(); lock(true)
  const h = new Haggle(d.querySelector('.stage'), p, { colour, size })
  d.querySelector('.x').onclick = () => d.close()
  d.addEventListener('close', () => { h.stop(); d.remove(); lock(false) })
  d.addEventListener('bagged', () => d.close())
}
