// Sounds made on the spot with Web Audio: nothing to download.
// They only ever play right after someone clicks, which is also what browsers require.
let ctx, out

function audio() {
  if (!ctx) {
    const A = window.AudioContext || window.webkitAudioContext
    if (!A) return null
    ctx = new A()
    out = ctx.createDynamicsCompressor()
    const vol = ctx.createGain(); vol.gain.value = .85
    out.connect(vol); vol.connect(ctx.destination)
  }
  if (ctx.state === 'suspended') ctx.resume()
  return ctx
}

// a short envelope: quick attack, then a fall to silence
function env(g, t, peak, len, attack = .008) {
  g.gain.setValueAtTime(0, t)
  g.gain.linearRampToValueAtTime(peak, t + attack)
  g.gain.exponentialRampToValueAtTime(.0001, t + len)
}

// rubber-toy squeak: a buzzy tone through a narrow filter, bending up and back down
function squeak(t, f, len) {
  const o = ctx.createOscillator(), bp = ctx.createBiquadFilter(), g = ctx.createGain(), wob = ctx.createOscillator(), wg = ctx.createGain()
  o.type = 'square'
  o.frequency.setValueAtTime(f, t)
  o.frequency.linearRampToValueAtTime(f * 1.45, t + len * .35)
  o.frequency.exponentialRampToValueAtTime(f * .9, t + len)
  wob.frequency.value = 26; wg.gain.value = f * .05
  wob.connect(wg); wg.connect(o.frequency)
  bp.type = 'bandpass'; bp.Q.value = 6
  bp.frequency.setValueAtTime(f * 2.2, t); bp.frequency.linearRampToValueAtTime(f * 3, t + len * .35)
  env(g, t, .32, len)
  o.connect(bp); bp.connect(g); g.connect(out)
  o.start(t); wob.start(t); o.stop(t + len + .05); wob.stop(t + len + .05)
}

// spring boing for the hop
function boing(t) {
  const o = ctx.createOscillator(), g = ctx.createGain(), wob = ctx.createOscillator(), wg = ctx.createGain()
  o.type = 'sine'
  o.frequency.setValueAtTime(190, t); o.frequency.exponentialRampToValueAtTime(95, t + .38)
  wob.frequency.value = 13
  wg.gain.setValueAtTime(40, t); wg.gain.exponentialRampToValueAtTime(1, t + .38)
  wob.connect(wg); wg.connect(o.frequency)
  env(g, t, .5, .42, .004)
  o.connect(g); g.connect(out)
  o.start(t); wob.start(t); o.stop(t + .45); wob.stop(t + .45)
}

// one "hee" of a giggle: a voice-like buzz shaped by two mouth resonances, plus a little breath
function hee(t, f, len, loud) {
  const o = ctx.createOscillator(), g = ctx.createGain(), mix = ctx.createGain()
  o.type = 'sawtooth'
  o.frequency.setValueAtTime(f * 1.08, t); o.frequency.exponentialRampToValueAtTime(f * .86, t + len)
  for (const [ff, q, lv] of [[f * 1.1, 5, .7], [2600, 7, .9], [3400, 9, .35]]) {
    const bp = ctx.createBiquadFilter(), lg = ctx.createGain()
    bp.type = 'bandpass'; bp.frequency.value = ff; bp.Q.value = q; lg.gain.value = lv
    o.connect(bp); bp.connect(lg); lg.connect(mix)
  }
  const n = ctx.createBufferSource(), nb = ctx.createBuffer(1, Math.ceil(ctx.sampleRate * len), ctx.sampleRate), d = nb.getChannelData(0)
  for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1
  const nf = ctx.createBiquadFilter(), ng = ctx.createGain()
  n.buffer = nb; nf.type = 'highpass'; nf.frequency.value = 2200; ng.gain.value = .12
  n.connect(nf); nf.connect(ng); ng.connect(mix)
  mix.connect(g); g.connect(out)
  env(g, t, loud, len, .012)
  o.start(t); n.start(t); o.stop(t + len + .02); n.stop(t + len + .02)
}

function giggle(t, f, count, step) {
  for (let i = 0; i < count; i++) hee(t + i * step, f * (1 - i * .035), step * .62, .5 * (1 - i * .12))
}

// n = how many times in a row it has been tickled; big = the "MUMMY!" line
export function tickle(n = 0, big = false) {
  try {
    if (!audio()) return
    const t = ctx.currentTime + .01, up = Math.min(n, 6) * .06, r = .94 + Math.random() * .12
    if (big) {
      squeak(t, 700 * r, .5)
      giggle(t + .2, 560, 6, .1)
      return
    }
    squeak(t, (560 + up * 500) * r, .2)
    boing(t + .03)
    giggle(t + .16, (430 + up * 300) * r, 3 + (n % 3), .115 - up * .05)
  } catch { /* no sound is fine */ }
}
