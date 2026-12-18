// Renders to web images: lifts the whites, adds a little colour, saves WebP into site/img.
import { createRequire } from 'module'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
const sharp = createRequire('file:///C:/Grapout projects/richlywise/package.json')('sharp')
const here = path.dirname(fileURLToPath(import.meta.url)), out = path.join(here, 'out'), img = path.join(here, '../site/img')
const list = d => (fs.existsSync(`${out}/${d}`) ? fs.readdirSync(`${out}/${d}`).filter(f => f.endsWith('.png')) : [])
async function job(src, dst, w) {
  if (fs.existsSync(dst) && fs.statSync(dst).mtimeMs > fs.statSync(src).mtimeMs) return
  // fade the shadow out before it reaches the edge of the picture
  const { data, info } = await sharp(src).extractChannel(3).raw().toBuffer({ resolveWithObject: true }), { width: W, height: H } = info
  const ease = t => { t = Math.min(1, Math.max(0, t)); return t * t * (3 - 2 * t) }
  for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) data[y * W + x] *= ease(Math.min(x, W - 1 - x) / (W * .17)) * ease(Math.min(y, H - 1 - y) / (H * .09))
  const a = await sharp(data, { raw: { width: W, height: H, channels: 1 } }).png().toBuffer()
  const rgb = await sharp(src).removeAlpha().modulate({ saturation: 1.12 }).linear(1.13, 0).png().toBuffer()
  const full = await sharp(rgb).joinChannel(a).png().toBuffer()
  await sharp(full).resize(w).webp({ quality: 86, alphaQuality: 85, effort: 5 }).toFile(dst)
}
for (const d of ['wallet', 'p']) fs.mkdirSync(`${img}/${d}`, { recursive: true })
for (const f of list('wallet')) await job(`${out}/wallet/${f}`, `${img}/wallet/${f.slice(4, 6)}.webp`, 1300)
if (fs.existsSync(`${out}/wallet/eyes.json`)) fs.copyFileSync(`${out}/wallet/eyes.json`, `${img}/wallet/eyes.json`)
for (const f of list('products')) await job(`${out}/products/${f}`, `${img}/p/${f.replace('.png', '.webp')}`, 900)
if (fs.existsSync(`${out}/eyeball.png`)) await sharp(`${out}/eyeball.png`).linear([1.13, 1.13, 1.13, 1], [0, 0, 0, 0]).webp({ quality: 90 }).toFile(`${img}/eyeball.webp`)
console.log('packed', list('wallet').length, 'wallet frames,', list('products').length, 'products')
