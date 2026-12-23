const $ = s => document.querySelector(s), T = k => APP.t[k] || k;
const el = (tag, text, props = {}) => Object.assign(document.createElement(tag), { textContent: text ?? '' }, props);
let view = null, camp = 0;
async function api(url, data) {
  const res = await fetch(url, data ? { method: 'POST', body: new URLSearchParams({ ...data, csrf: APP.csrf }) } : {});
  const json = await res.json();
  if (!res.ok) throw new Error(json.error);
  return json;
}
async function act(data) {
  try { await api('api/action.php', data); await load(); $('#msg').textContent = T('saved'); }
  catch (e) { $('#msg').textContent = e.message; }
}
const button = (label, fn) => el('button', label, { onclick: fn });
function card(title, lines, controls = [], low = false) {
  const c = el('article', '', { className: low ? 'row low' : 'row' });
  c.append(el('h3', title), ...lines.map(l => el('p', l)), ...controls);
  return c;
}
function render(r) {
  if (view === 'camps' || view === 'registrations')
    return card(r.camp_name,
      [`${T('registrations')}: ${r.total}`, `${T('Waiting')}: ${r.waiting}, ${T('In Consultation')}: ${r.consulting}, ${T('Completed')}: ${r.completed}`],
      [button(T('view_queue'), () => openPanel('waiting', +r.camp_id))]);
  if (view === 'waiting') {
    const next = r.queue_status === 'Waiting' ? 'In Consultation' : 'Completed';
    return card(`#${r.token_number} ${r.name}`, [r.camp_name, T(r.queue_status)],
      APP.role === 'Volunteer' ? [] : [button(`${T('mark')}: ${T(next)}`, () => act({ action: 'status', status: next, patient_id: r.patient_id, camp_id: r.camp_id }))]);
  }
  const low = +r.quantity <= +r.low_stock_threshold;
  const field = (label, type, value) => {
    const wrap = el('label', T(label)), input = el('input', '', { type, value });
    wrap.append(input); return [wrap, input];
  };
  const [w1, qty] = field('change_qty', 'number', ''), [w2, why] = field('reason', 'text', ''),
    [w3, min] = field('threshold', 'number', r.low_stock_threshold);
  return card(r.medicine_name, [`${T('quantity')}: ${r.quantity}`, ...(low ? ['⚠ ' + T('low_stock')] : [])],
    [w1, w2, button(T('update_stock'), () => act({ action: 'stock', medicine_id: r.medicine_id, value: qty.value, reason: why.value })),
     w3, button(T('save_threshold'), () => act({ action: 'threshold', medicine_id: r.medicine_id, value: min.value }))], low);
}
async function load() {
  try {
    const { rows } = await api(`api/drill.php?metric=${view}&camp=${camp}`);
    $('#body').replaceChildren(...(rows.length ? rows.map(render) : [el('p', T('empty'))]));
  } catch (e) { $('#msg').textContent = e.message; }
}
function openPanel(metric, id = 0) {
  view = metric; camp = id;
  $('#title').textContent = T({ camps: 'total_camps', registrations: 'registrations', waiting: 'queue', stock: 'medicine_stock' }[metric]);
  $('#msg').textContent = ''; $('#body').replaceChildren();
  if (!$('#panel').open) $('#panel').showModal();
  load();
}
document.querySelectorAll('[data-metric]').forEach(b => b.onclick = () => openPanel(b.dataset.metric));
$('#close').onclick = () => $('#panel').close();
$('#panel').onclose = () => location.reload(); // refreshes counts
$('#lang').onclick = async e => { await api('api/action.php', { action: 'lang', lang: $("#lang").dataset.lang }); location.reload(); };

// Doctor: save medicine details, then open WhatsApp with the message filled in
function rxForm(r) {
  const box = el('div');
  const area = el('textarea', '', { rows: 4, maxLength: 1000, placeholder: T('rx_hint') });
  area.setAttribute('aria-label', T('rx_details'));
  const ok = el('input', '', { type: 'checkbox' }), consent = el('label');
  consent.append(ok, ' ' + T('rx_consent'));
  const result = el('p');
  area.oninput = () => result.replaceChildren(); // old link is out of date
  box.append(area, consent, button(T('rx_save'), async () => {
    try {
      const { url, phone } = await api('api/prescribe.php', { patient_id: r.patient_id, camp_id: r.camp_id, details: area.value, consent: ok.checked ? '1' : '0' });
      // A real link, so pop-up blockers do not stop it
      result.replaceChildren(el('a', `${T('rx_open')} ${phone}`, { href: url, target: '_blank', rel: 'noopener noreferrer' }));
    } catch (e) { result.textContent = e.message; }
  }), result);
  return box;
}
const baseRender = render;
render = r => {
  const node = baseRender(r);
  if (view === 'waiting' && APP.role === 'Doctor' && r.queue_status === 'In Consultation') node.append(rxForm(r));
  return node;
};
