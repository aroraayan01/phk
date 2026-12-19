// The picture for links to the home page. Start the site (node serve.mjs), then: node studio/og-home.mjs [base] [out folder]
import { createRequire } from 'module'
import path from 'path'
import { fileURLToPath } from 'url'
const { chromium } = createRequire('file:///C:/Grapout projects/visibility-bot/package.json')('playwright-core')
const base = process.argv[2] || 'http://localhost:8180', here = path.dirname(fileURLToPath(import.meta.url)), shots = process.argv[3]
const b = await chromium.launch({ channel: 'msedge' }), p = await b.newPage({ viewport: { width: 1200, height: 630 } })
await p.goto(base + '/index.html'); await p.evaluate(() => document.fonts.ready)
await p.evaluate(async () => {
  const { portrait } = await import('/js/shopkeeper.js'), { im, eyes } = await portrait(20)
  await document.fonts.load('800 100px "Anek Latin"')
  document.body.innerHTML = '<canvas id="og" width="1200" height="630" style="position:fixed;inset:0;z-index:99"></canvas>'
  const g = document.querySelector('#og').getContext('2d'); g.fillStyle = '#a9d3f5'; g.fillRect(0, 0, 1200, 630)
  g.fillStyle = '#2a0a14'; g.fontStretch = 'expanded'; g.letterSpacing = '-5px'
  for (const [t, y, w] of [['PAGAL', 225, 560], ['HAI KYA?', 385, 600]]) { let s = 200; g.font = `800 ${s}px "Anek Latin"`; s *= Math.min(1, w / g.measureText(t).width); g.font = `800 ${s}px "Anek Latin"`; g.fillText(t, 56, y) }
  g.fontStretch = 'normal'; g.letterSpacing = '-1px'; g.font = '700 44px "Anek Latin"'; g.fillText('Price bol. Wallet se lad.', 60, 478)
  const w = 830, h = w * .8, x = 480, y = -30; g.drawImage(im, x, y, w, h)
  for (const k of [0, 3]) { const r = eyes[k + 2] * w, q = r * .36, px = x + eyes[k] * w - r * .3, py = y + eyes[k + 1] * h - r * .02; g.fillStyle = '#14070b'; g.beginPath(); g.arc(px, py, q, 0, 7); g.fill(); g.fillStyle = '#fff'; g.beginPath(); g.arc(px - q * .34, py - q * .38, q * .27, 0, 7); g.fill() }
})
await p.screenshot({ path: path.join(here, '../site/img/og-home.jpg'), type: 'jpeg', quality: 88 })
if (shots) for (const [id, colour, price] of [['kandha', 'oxblood', 2780], ['batua', 'tan', 1180], ['peti', 'black', 1299]]) {
  await p.goto(base + '/index.html')
  const url = await p.evaluate(async ([id, colour, price]) => { const { drawCard } = await import('/js/share.js'), { get } = await import('/js/data.js'); return (await drawCard(get(id), colour, price)).toDataURL('image/jpeg', .9) }, [id, colour, price])
  ;(await import('fs')).writeFileSync(path.join(shots, `card-${id}.jpg`), Buffer.from(url.split(',')[1], 'base64'))
}
await b.close(); console.log('done')
