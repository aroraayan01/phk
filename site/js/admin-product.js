// Product form: colour rows, a stock box per size, and eyes you can drag onto the photo.
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)]
const list = $('#colours'), stage = $('#stage'), hidden = $('[name=eyes]'), sizesBox = $('[name=sizes]')
let n = 0
const sizes = () => { const s = [...new Set(sizesBox.value.split(',').map(x => x.trim().slice(0, 12)).filter(Boolean))]; return s.length ? s : [''] }
const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids); return e }

function stockBoxes(row, have) {
  const now = have || Object.fromEntries($$('.stock input[data-size]', row).map(i => [i.dataset.size, i.value]))
  $('.stock', row).replaceChildren(...sizes().map(s => {
    const i = el('input', { name: `c[${row.dataset.i}][stock][${s || '_'}]`, value: now[s] ?? '', inputMode: 'numeric' }); i.dataset.size = s
    // what the count was when the page opened: leave it alone and orders that came in meanwhile still count
    const was = el('input', { type: 'hidden', name: `c[${row.dataset.i}][was][${s || '_'}]`, value: row.was[s] ?? '' })
    return el('label', { className: 'f' }, el('span', { textContent: s ? `Stock, ${s}` : 'Stock' }), i, was)
  }))
}
function add(c = { ckey: '', name: '', hex: '#b8621f', img: '', flat: 0, stock: {} }) {
  const i = n++, row = el('div', { className: 'colour' }); row.dataset.i = i; row.was = c.was || c.stock
  const pic = el('img', { alt: '', src: c.img ? '/' + c.img : '', className: c.flat ? 'flat' : '' }), file = el('input', { type: 'file', name: `photo[${i}]`, accept: 'image/jpeg,image/png,image/webp' })
  const keep = (k, v) => el('input', { type: 'hidden', name: `c[${i}][${k}]`, value: v })
  row.append(
    el('label', { className: 'drop' }, pic, el('span', { textContent: c.img ? 'Change photo' : 'Add photo' }), file),
    el('div', {},
      el('div', { className: 'pair' },
        el('label', { className: 'f' }, el('span', { textContent: 'Colour name' }), el('input', { name: `c[${i}][name]`, value: c.name, maxLength: 30, required: true })),
        el('label', { className: 'f' }, el('span', { textContent: 'Colour' }), el('input', { type: 'color', name: `c[${i}][hex]`, value: c.hex }))),
      el('div', { className: 'stock' }), el('button', { type: 'button', className: 'link', textContent: 'Remove this colour', onclick: () => { row.remove(); preview() } })),
    keep('key', c.ckey), keep('img', c.img), keep('flat', c.flat))
  file.addEventListener('change', () => { if (file.files[0]) { pic.src = URL.createObjectURL(file.files[0]); pic.className = 'flat'; $('span', row).textContent = 'Change photo'; preview() } })
  list.append(row); stockBoxes(row, c.stock); preview()
}
$('#more').onclick = () => add()
sizesBox.addEventListener('change', () => $$('.colour', list).forEach(r => stockBoxes(r)))

// the shop draws every photo on a 9 x 10 tile, so the eyes are placed on the same shape
function preview() { const p = $('.drop img', list), im = $('img', stage); im.hidden = !p?.getAttribute('src'); if (p?.getAttribute('src')) { im.src = p.src; im.className = p.className } }
let eyes = JSON.parse(hidden.value || '[]')
const none = $('#noeyes'), big = $('#eyesize'), spots = $$('.eye', stage), clamp = v => Math.min(1, Math.max(0, v))
none.checked = eyes.length !== 5; if (none.checked) eyes = [.4, .3, .55, .3, .06]
big.value = eyes[4] * 100
function draw() {
  spots.forEach((s, i) => { s.hidden = none.checked; s.style.left = eyes[i * 2] * 100 + '%'; s.style.top = eyes[i * 2 + 1] * 100 + '%'; s.style.width = eyes[4] * 200 + '%'; s.setAttribute('aria-valuenow', Math.round(eyes[i * 2] * 100)) })
  hidden.value = none.checked ? '[]' : JSON.stringify(eyes.map(x => +x.toFixed(4)))
}
spots.forEach((s, i) => {
  s.addEventListener('pointerdown', e => {
    e.preventDefault(); s.focus(); s.setPointerCapture(e.pointerId)
    const move = m => { const r = stage.getBoundingClientRect(); eyes[i * 2] = clamp((m.clientX - r.left) / r.width); eyes[i * 2 + 1] = clamp((m.clientY - r.top) / r.height); draw() }
    s.addEventListener('pointermove', move); s.addEventListener('pointerup', () => s.removeEventListener('pointermove', move), { once: true })
  })
  s.addEventListener('keydown', e => { const d = { ArrowLeft: [0, -1], ArrowRight: [0, 1], ArrowUp: [1, -1], ArrowDown: [1, 1] }[e.key]; if (!d) return; e.preventDefault(); eyes[i * 2 + d[0]] = clamp(eyes[i * 2 + d[0]] + d[1] * .01); draw() })
})
big.oninput = () => { eyes[4] = big.value / 100; draw() }
none.onchange = draw
$$('[name=bg]').forEach(r => r.addEventListener('change', () => { stage.className = 'stage ' + r.value }))
const saved = JSON.parse($('#data').textContent)
saved.length ? saved.forEach(add) : add()
draw()
