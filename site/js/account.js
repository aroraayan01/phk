import { LINES, rs, esc, api } from './data.js'
import { mountBag } from './bag.js'
import { Shopkeeper } from './shopkeeper.js'
import { chrome } from './ui.js'
chrome(); mountBag()
const $ = s => document.querySelector(s), mail = $('#mail'), code = $('#code'), box = $('#me'), keeper = new Shopkeeper($('.talk canvas'), $('.talk .words'))
const only = el => { for (const x of [mail, code, box]) x.hidden = x !== el }
const HELP = { open: 'jawab aana baaki', answered: 'jawab aa gaya', closed: 'band' }
function show(r) {
  only(box); keeper.face('happy'); keeper.say(LINES.me)
  // the last address fills in checkout, unless this device already has one
  if (r.address) try { if (!localStorage.getItem('phk.me.v1')) localStorage.setItem('phk.me.v1', JSON.stringify({ ...r.address, email: r.email })) } catch {}
  box.innerHTML = `<h1>Mera khaata</h1><p>${esc(r.email)} <button class="link out">Bahar ja</button></p>
    ${r.orders.length ? `<ul class="mylist">${r.orders.map(o => `<li><a href="order.html?t=${esc(o.token)}"><img src="${esc(o.img)}" alt=""><span><b>${esc(o.what)}</b><small>${esc(o.ref)}, ${esc(o.at)}, ${rs(o.total)}${o.test ? ', test' : ''}</small></span><em>${esc(o.state)}</em></a></li>`).join('')}</ul>` : '<p class="ship">Is email pe koi order nahi hai. Kuch le le phir.</p><a class="btn red" href="./#shop">Dukaan dekh</a>'}
    ${r.help.length ? `<h2>Teri baatein</h2><ul class="talks">${r.help.map(t => `<li><a href="help.php?h=${esc(t.token)}">${esc(t.ref)}</a> ${esc(t.topic)}, <small>${HELP[t.status]}</small></li>`).join('')}</ul>` : ''}
    ${r.address ? `<h2>Pichla address</h2><p class="to"><b>${esc(r.address.name)}</b>, ${esc(r.address.phone)}<br>${esc([r.address.line, r.address.landmark, r.address.city, `${r.address.state} ${r.address.pincode}`].filter(Boolean).join(', '))}</p>` : ''}`
  box.querySelector('.out').onclick = async () => { await api('account', { do: 'out' }); ask() }
}
function ask() { only(mail); keeper.face('calm'); keeper.say(LINES.hi) }
const tell = (f, t) => { f.querySelector('.problem').textContent = t || '' }
mail.addEventListener('submit', async e => {
  e.preventDefault(); const b = mail.querySelector('.place'); b.disabled = true; tell(mail)
  const r = await api('account', { do: 'code', email: mail.elements.email.value }); b.disabled = false
  if (!r.ok) { tell(mail, r.error); keeper.face('doubt'); keeper.say(LINES.wrong); return }
  only(code); $('.to-mail').textContent = mail.elements.email.value; code.elements.code.value = ''; tell(code); code.elements.code.focus(); keeper.say(LINES.code)
})
code.addEventListener('submit', async e => {
  e.preventDefault(); const b = code.querySelector('.place'); b.disabled = true; tell(code)
  const r = await api('account', { do: 'enter', email: mail.elements.email.value, code: code.elements.code.value }); b.disabled = false
  if (r.ok && r.email) show(r); else { tell(code, r.error); keeper.face('shock'); keeper.say(LINES.wrong) }
})
$('.other').onclick = ask
const r = await api('account', { do: 'me' }); r.ok && r.email ? show(r) : ask()
