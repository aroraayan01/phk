// Googly eyes you drag onto a photo, for the product and category forms.
// Needs #stage with two .eye spots, a hidden [name=eyes], #noeyes, #eyesize and the [name=bg] radios.
export function eyeEditor() {
  const $ = s => document.querySelector(s), stage = $('#stage'), hidden = $('[name=eyes]'), none = $('#noeyes'), big = $('#eyesize')
  const spots = [...stage.querySelectorAll('.eye')], clamp = v => Math.min(1, Math.max(0, v))
  let eyes = JSON.parse(hidden.value || '[]')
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
  document.querySelectorAll('[name=bg]').forEach(r => r.addEventListener('change', () => { stage.className = 'stage ' + r.value }))
  draw()
}
