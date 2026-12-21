// Draws the PHK logo and writes every file in this folder.
// node brand/source/build.mjs <folder where `npm i paper opentype.js` was run>
import { createRequire } from 'module'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
const dep = path.resolve(process.argv[2]), out = path.dirname(path.dirname(fileURLToPath(import.meta.url)))
const req = createRequire(dep + '/x.js')
const paper = req('paper/dist/paper-core.js'), opentype = req('opentype.js')
const { chromium } = createRequire('C:/Grapout projects/visibility-bot/package.json')('playwright-core')
paper.setup(new paper.Size(1000, 1000))
const { Path, CompoundPath, Point } = paper
const INK = '#2a0a14', RED = '#d3134a', SKY = '#a9d3f5', HALDI = '#ffd23f', PINK = '#f7a8c4', MINT = '#8fd6b4', W = '#ffffff'
const f = n => +n.toFixed(2)

// a polygon with soft corners; a point can carry its own radius
function soft(pts, r) {
  let d = ''; const n = pts.length
  pts.forEach((p, i) => {
    const a = pts[(i + n - 1) % n], b = pts[(i + 1) % n], R = p[2] ?? r
    const la = Math.hypot(a[0] - p[0], a[1] - p[1]), lb = Math.hypot(b[0] - p[0], b[1] - p[1]), k = Math.min(R, la / 2, lb / 2)
    d += `${i ? 'L' : 'M'}${f(p[0] + (a[0] - p[0]) * k / la)} ${f(p[1] + (a[1] - p[1]) * k / la)}Q${f(p[0])} ${f(p[1])} ${f(p[0] + (b[0] - p[0]) * k / lb)} ${f(p[1] + (b[1] - p[1]) * k / lb)}`
  })
  return d + 'Z'
}
const at = (d, x) => { const p = new CompoundPath(d); p.translate(new Point(x, 0)); return p }
const disc = (x, y, r) => new Path.Circle(new Point(x, y), r)
const add = (...s) => s.reduce((a, b) => a.unite(b)), cut = (a, ...s) => s.reduce((x, b) => x.subtract(b), a)

// letters
const P = cut(at('M14 0H92A70 70 0 0 1 92 140H64V186Q64 200 50 200H14Q0 200 0 186V14Q0 0 14 0Z', 0), at('M64 48H90A22 22 0 0 1 90 92H64Z', 0))
const HX = 176
const H = at(soft([[0, 0], [62, 0], [62, 78, 5], [126, 78, 5], [126, 0], [188, 0], [188, 200], [126, 200], [126, 136, 0], [62, 136, 0], [62, 200], [0, 200]], 14), HX)
const K = at(soft([[0, 0], [64, 0], [64, 72, 3], [102, 0], [184, 0, 20], [125, 97, 4], [188, 200, 20], [106, 200], [64, 126, 3], [64, 200], [0, 200]], 14), 378)

// eyes: one wide open, one narrowed
const E = [{ x: HX + 42, y: -27, r: 48, px: -14, py: 9 }, { x: HX + 145, y: -14, r: 39, px: -12, py: 9, lid: 1 }]
const RING = 9
const white = e => e.lid ? cut(disc(e.x, e.y, e.r), (() => { const q = new Path.Rectangle(new Point(e.x - 100, e.y - 200), new Point(e.x + 100, e.y - 10)); q.rotate(10, new Point(e.x, e.y - 10)); return q })()) : disc(e.x, e.y, e.r)
const pupil = e => disc(e.x + e.px, e.y + e.py, e.r * .5)
const glint = e => disc(e.x + e.px - e.r * .17, e.y + e.py - e.r * .17, e.r * .155)
const ring = e => disc(e.x, e.y, e.r + RING)
const whites = E.map(white), rings = E.map(ring), seen = E.map((e, i) => cut(pupil(e).intersect(whites[i]), glint(e)))

// the receipt that is also a tongue
function receipt(w) {
  const line = new Path(`M${HX + 94} 128V196C${HX + 94} 232 ${HX + 103} 254 ${HX + 120} 276`), L = line.length
  const pt = (t, s) => { const o = t * L, p = line.getPointAt(o), n = line.getNormalAt(o); return p.add(n.multiply(s)) }
  const a = [], b = [], N = 60, stop = .93
  for (let i = 0; i <= N; i++) { a.push(pt(i / N * stop, -w / 2)); b.unshift(pt(i / N * stop, w / 2)) }
  const teeth = 4, z = [], down = line.getTangentAt(stop * L).multiply(w * .2)
  for (let i = 0; i < teeth; i++) { z.push(pt(stop, -w / 2 + (i + .5) * w / teeth).add(down)); if (i < teeth - 1) z.push(pt(stop, -w / 2 + (i + 1) * w / teeth)) }
  const body = new Path({ segments: [...a, ...z, ...b], closed: true })
  if (body.bounds.height < 10) throw Error('receipt')
  const bars = [[.25, .62], [.42, .40], [.59, .62], [.76, .40]].map(([t, len]) => {
    const e = w / 2 - w * .19, q = pt(t, e).x < pt(t, -e).x ? 1 : -1, A = pt(t, q * e), B = pt(t, q * (e - w * len)), v = B.subtract(A), r = new Path.Rectangle(new Point(A.x - 3.6, A.y - 3.6), new paper.Size(v.length + 7.2, 7.2))
    const rr = new Path.Rectangle(r.bounds, 3.6); rr.rotate(v.angle, A); return rr
  })
  return { body, bars }
}
// a little wider than the gap and drawn behind the letters, so no seam can show between them
const wide = receipt(70).body, wideBars = receipt(70).bars, slim = receipt(46)

// finished shapes
const ink = add(cut(add(P, H, K, ...rings), ...whites), ...seen)
const eyeW = add(...whites)
const rev = add(cut(add(P, H, K), ...rings), ...whites.map((w, i) => cut(w, seen[i])))
const tongue = cut(wide, ...wideBars), tongueBars = add(...wideBars)
const tongueSlim = cut(slim.body, H, K, ...slim.bars)
const d = s => s.getPathData ? s.getPathData(null, 2) : s.pathData
const pth = (s, c) => `<path fill="${c}" fill-rule="evenodd" d="${d(s)}"/>`

const colour = pth(eyeW, W) + pth(wide, RED) + pth(tongueBars, W) + pth(ink, INK)
const reversed = (tc) => pth(tongue, tc) + pth(rev, W)
const mono = c => pth(tongueSlim, c) + pth(ink, c)

// the H on its own, for small places
const hInk = add(cut(add(H, ...rings), ...whites), ...seen)

// the name, in the site's own typeface, turned into shapes
const font = (b => opentype.parse(b.buffer.slice(b.byteOffset, b.byteOffset + b.length)))(fs.readFileSync(out + '/source/anek.ttf'))
const word = c => { const p = font.getPath('pagal hai kya?', 0, 0, 118, { letterSpacing: -.03 }); const b = p.getBoundingBox(); return { b, svg: `<path fill="${c}" d="${p.toPathData(2)}"/>` } }
const B = add(ink, wide).bounds, F = hInk.bounds
const svg = (x, y, w, h, s) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${f(x)} ${f(y)} ${f(w)} ${f(h)}">${s}</svg>\n`
const tight = s => svg(B.x, B.y, B.width, B.height, s)
const stacked = (s, c) => { const { b, svg: t } = word(c), k = B.width / (b.x2 - b.x1), y = B.bottom + 34, h = (b.y2 - b.y1) * k; return svg(B.x, B.y, B.width, y + h - B.y, s + `<g transform="translate(${f(B.x - b.x1 * k)} ${f(y - b.y1 * k)}) scale(${f(k * 1000) / 1000})">${t}</g>`) }
const box = (bg, b, s, fill, rx) => { const side = Math.max(b.width, b.height) / fill; return svg(b.center.x - side / 2, b.center.y - side / 2, side, side, `<rect x="${f(b.center.x - side / 2)}" y="${f(b.center.y - side / 2)}" width="${f(side)}" height="${f(side)}" rx="${f(side * rx)}" fill="${bg}"/>` + s) }
// the icon is cropped in on the face: a higher mouth so the tongue shows, and legs that run off the bottom edge
const iconH = at(soft([[0, 0], [62, 0], [62, 60, 5], [126, 60, 5], [126, 0], [188, 0], [188, 200], [126, 200], [126, 106, 0], [62, 106, 0], [62, 200], [0, 200]], 14), HX)
const iconInk = add(cut(add(iconH, ...rings), ...whites), ...seen)
const up = p => { const q = p.clone(); q.translate(new Point(0, -32)); return q }
const iconTongue = new Path.Rectangle(new Point(HX + 56, 96), new paper.Size(76, 200))
const icon = rx => {
  const side = 288, x = F.x + (F.width - side) / 2, y = F.y - 30, sq = new Path.Rectangle(new Point(x, y), new paper.Size(side, side)), c = p => p.intersect(sq)
  return svg(x, y, side, side, `<rect x="${f(x)}" y="${f(y)}" width="${side}" height="${side}" rx="${f(side * rx)}" fill="${HALDI}"/>` + pth(eyeW, W) + pth(c(iconTongue), RED) + pth(c(up(tongueBars)), W) + pth(c(iconInk), INK))
}
const files = {
  'phk-logo': tight(colour),
  'phk-logo-white': tight(reversed(HALDI)),
  'phk-logo-one-colour': tight(mono(INK)),
  'phk-logo-one-colour-white': tight(pth(tongueSlim, W) + pth(rev, W)),
  'phk-logo-with-name': stacked(colour, INK),
  'phk-logo-with-name-white': stacked(reversed(HALDI), W),
  'phk-icon': icon(.22),
  'phk-icon-square': icon(0),
  'phk-profile-picture': box(HALDI, B, colour, .72, 0),
}
const b = await chromium.launch({ channel: 'msedge' }), page = await b.newPage()
for (const [n, s] of Object.entries(files)) {
  fs.writeFileSync(`${out}/${n}.svg`, s)
  const [, , vw, vh] = s.match(/viewBox="([^"]+)"/)[1].split(' ').map(Number), w = n.includes('icon') || n.includes('profile') ? 1024 : 2000, h = Math.round(w * vh / vw)
  await page.setViewportSize({ width: w, height: h })
  await page.setContent(`<style>*{margin:0}svg{display:block;width:${w}px;height:${h}px}</style>${s}`)
  await page.screenshot({ path: `${out}/${n}.png`, omitBackground: true })
}
// one sheet to look at
const I = n => files[n].replace(/fill-rule/g, 'fill-rule')
const cell = (bg, n, w, extra = '') => `<div style="background:${bg};${extra}"><div style="width:${w}px">${I(n)}</div></div>`
await page.setViewportSize({ width: 1600, height: 1420 })
await page.setContent(`<style>*{margin:0}body{display:grid;grid-template-columns:repeat(4,400px);grid-template-rows:560px 430px 430px}div{display:flex;align-items:center;justify-content:center;gap:34px}div>div{display:block}svg{display:block;width:100%}</style>`
  + cell(SKY, 'phk-logo', 640, 'grid-column:span 2') + cell(W, 'phk-logo-with-name', 500, 'grid-column:span 2')
  + cell(RED, 'phk-logo-white', 300) + cell(INK, 'phk-logo-white', 300) + cell(PINK, 'phk-logo', 300) + cell(MINT, 'phk-logo', 300)
  + cell('#f4f1ea', 'phk-logo-one-colour', 300) + cell('#8a4a22', 'phk-logo-one-colour-white', 300)
  + `<div style="background:#fff"><div style="width:180px">${I('phk-icon')}</div><div style="width:130px;border-radius:50%;overflow:hidden">${I('phk-profile-picture')}</div></div>`
  + `<div style="background:#fff">${[96, 48, 32, 16].map(s => `<div style="width:${s}px">${I('phk-icon')}</div>`).join('')}<div style="width:60px">${I('phk-logo')}</div></div>`)
await page.screenshot({ path: `${out}/phk-logo-sheet.png` })
await b.close()
