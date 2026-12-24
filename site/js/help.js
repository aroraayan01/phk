import { LINES, get, esc, api } from './data.js'
import { mountBag } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), form = $('#help'), chat = $('#chat'), at = new URLSearchParams(location.search), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const say = (face, line) => { keeper.face(face); keeper.say(line) }
// one conversation, opened by the secret link: ?h=token
function show(t) {
  $('#ask').hidden = true; chat.hidden = false
  chat.innerHTML = `<h1>${esc(t.ref)}</h1><p>${esc(t.topic)}${t.order ? ` · ${esc(t.order)}` : ''}</p><p class="eta">${{ open: '48 ghante mein jawab denge. Yeh page save kar le.', answered: 'Jawab aa gaya. Neeche padh.', closed: 'Yeh band ho gaya. Phir se likhega toh khul jayega.' }[t.status]}</p>
    <ul class="msgs">${t.msgs.map(m => `<li class="${m.me ? 'me' : 'them'}"><p>${esc(m.text)}</p><small>${m.me ? 'Tu' : 'Dukaan'}, ${esc(m.at)}</small></li>`).join('')}</ul>
    <form novalidate><label>Aur likh<textarea name="text" rows="3" maxlength="2000"></textarea></label><p class="problem" role="alert"></p><div class="after"><button class="btn red">Bhej de</button>${t.status === 'closed' ? '' : '<button type="button" class="link done">Ho gaya, band kar</button>'}</div></form>`
  const f = chat.querySelector('form'), send = async more => { const r = await api('help', { token: t.token, ...more }); if (r.ok) show(r); else f.querySelector('.problem').textContent = r.error }
  f.addEventListener('submit', async e => { e.preventDefault(); const text = f.elements.text.value.trim(); if (text) { f.querySelector('button').disabled = true; await send({ text }); if (f.isConnected) f.querySelector('button').disabled = false } })
  chat.querySelector('.done')?.addEventListener('click', () => send({ close: true }))
}
const open = at.get('h')
if (open) { const r = await api('help', { token: open }); if (r.ok) { show(r); say('happy', r.status === 'answered' ? LINES.hello[2] : LINES.helped) } else { $('.problem').textContent = r.error; say('doubt', LINES.wrong) } } else say('calm', LINES.help)
// coming from an order or a product: fill in what we already know
const order = at.get('o'), p = get(at.get('p')), about = $('.about')
if (order) { const o = await api('track', { token: order }); if (o.ok) { about.hidden = false; about.innerHTML = `Order <b>${esc(o.ref)}</b> ke baare mein.`; $('.who').hidden = true; form.dataset.token = order } }
if (p) { form.elements.topic.value = 'product'; form.elements.text.value = `${p.name}, ${p.what}: ` }
try { const me = JSON.parse(localStorage.getItem('phk.me.v1')) || {}; for (const k of ['name', 'phone', 'email']) if (me[k]) form.elements[k].value = me[k] } catch {}
if (order || p) form.scrollIntoView()
form.addEventListener('submit', async e => {
  e.preventDefault(); const b = form.querySelector('.place'), d = Object.fromEntries(new FormData(form)); b.disabled = true
  if (form.dataset.token) { d.orderToken = form.dataset.token; delete d.name; delete d.phone; delete d.order }
  const r = await api('help', d); b.disabled = false
  for (const k of ['topic', 'text', 'name', 'phone', 'email']) { form.elements[k].setAttribute('aria-invalid', !!r.fields?.[k]); $(`#${k}-e`).textContent = r.fields?.[k] || '' }
  if (!r.ok) { form.querySelector('.problem').textContent = r.error; say('shock', LINES.wrong); return }
  history.replaceState(null, '', `help.php?h=${r.token}`); const t = await api('help', { token: r.token }); if (t.ok) show(t); scrollTo(0, 0); say('happy', LINES.helped)
})
