// The wallet's voice. Each tickle line has its own recorded clip, with a little squeak in front.
// Nothing loads until the first time someone touches the wallet, and it only plays after a click,
// which is also what browsers require.
let ctx, out, clips

const FILES = ['oye', 'gudgudi', 'haath', 'bas', 'mummy', 'ek-baar']
const BASE = new URL('../snd/', import.meta.url)

function audio() {
  if (!ctx) {
    const A = window.AudioContext || window.webkitAudioContext
    if (!A) return null
    ctx = new A()
    out = ctx.createGain(); out.gain.value = .9; out.connect(ctx.destination)
  }
  if (ctx.state === 'suspended') ctx.resume()
  return ctx
}

const get = name => fetch(new URL(name + '.mp3', BASE)).then(r => r.ok ? r.arrayBuffer() : Promise.reject(r.status))
  .then(b => new Promise((ok, bad) => ctx.decodeAudioData(b, ok, bad))).catch(() => null)

// start fetching the clips (called on hover or the first touch, so the first tickle is not silent for long)
export function warm() {
  if (clips || !audio()) return
  clips = { squeak: get('squeak') }
  for (const f of FILES) clips[f] = get(f)
}

let playing
async function play(buf, at, rate = 1, vol = 1) {
  const b = await buf
  if (!b) return null
  const s = ctx.createBufferSource(), g = ctx.createGain()
  s.buffer = b; s.playbackRate.value = rate; g.gain.value = vol
  s.connect(g); g.connect(out); s.start(Math.max(at, ctx.currentTime))
  return s
}

// line = which of the six tickle lines is showing (0 to 5)
export async function tickle(line) {
  try {
    if (!audio()) return
    warm()
    try { playing?.stop() } catch {}
    const t = ctx.currentTime + .01
    play(clips.squeak, t, .92 + Math.random() * .16, .7)
    playing = await play(clips[FILES[line % FILES.length]], t + .12)
  } catch { /* no sound is fine */ }
}
