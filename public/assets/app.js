const state = { user: null, assets: [], tickets: [], scanner: null, scanning: false, startingScanner: false };
const $ = (selector) => document.querySelector(selector);
let floatingFieldId = 0;
function addFloatingLabels(container) {
  container.querySelectorAll('input.form-control[placeholder]:not([type="hidden"]), textarea.form-control[placeholder]').forEach((field) => {
    if (field.closest('.floating-field')) return;
    const text = field.getAttribute('placeholder');
    const wrapper = document.createElement('div'); wrapper.className = 'floating-field';
    field.before(wrapper); wrapper.append(field);
    field.id ||= `floating-field-${++floatingFieldId}`;
    field.placeholder = ' ';
    field.classList.remove('mb-2', 'mb-3');
    const label = document.createElement('label'); label.htmlFor = field.id; label.textContent = text; wrapper.append(label);
  });
}
const mobileToken = new URLSearchParams(location.search).get('enlace');
let phonePoll;

async function api(path, options = {}) {
  const response = await fetch(path, { credentials: 'same-origin', headers: { 'Content-Type': 'application/json', ...(options.headers || {}) }, ...options });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.error || 'No se pudo completar la operación.');
  return body;
}

let noticeTimer;
function notice(message, type = 'success') { clearTimeout(noticeTimer); $('#alert-box').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">${message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`; noticeTimer = setTimeout(() => { $('#alert-box').innerHTML = ''; }, 10000); }
function formData(form) { return Object.fromEntries(new FormData(form).entries()); }
function escapeHtml(value = '') { const node = document.createElement('span'); node.textContent = value; return node.innerHTML; }
function staff() { return ['administrador', 'tecnico'].includes(state.user?.rol); }
function priorityIndicator(ticket) {
  const priorities = { critica: ['Crítica', 'priority-critical'], alta: ['Alta', 'priority-high'], media: ['Media', 'priority-medium'], baja: ['Baja', 'priority-low'] };
  const [label, className] = priorities[ticket.prioridad] || ['Sin definir', 'priority-low'];
  return `<span class="priority-badge ${className}">Prioridad ${label}</span>`;
}
function slaIndicator(ticket) {
  const done = ['resuelto', 'cerrado'].includes(ticket.estado);
  const slaLabels = { verde: 'Dentro del plazo', amarillo: 'Próximo a vencer', rojo: 'Plazo vencido' };
  const slaClass = done ? ({ cumplido: 'text-bg-success', incumplido: 'text-bg-danger' }[ticket.sla.resultado] || 'text-bg-secondary') : ({ verde: 'text-bg-success', amarillo: 'text-bg-warning', rojo: 'text-bg-danger' }[ticket.sla.semaforo] || 'text-bg-secondary');
  const slaLabel = done ? ({ cumplido: 'SLA: cumplido', incumplido: 'SLA: incumplido' }[ticket.sla.resultado] || 'SLA: sin registro de resolución') : `SLA: ${slaLabels[ticket.sla.semaforo] || 'No disponible'}`;
  return `<span class="badge ${slaClass}">${slaLabel}</span>`;
}
function ticketIndicators(ticket) { return `<div class="ticket-indicators">${priorityIndicator(ticket)}${slaIndicator(ticket)}</div>`; }

function showApp() {
  $('#auth-view').classList.add('d-none'); $('#app-view').classList.remove('d-none');
  const userBadge = $('#nav-user');
  userBadge.textContent = state.user.nombre.trim().split(/\s+/).slice(0, 2).map((word) => Array.from(word)[0]).join('').toLocaleUpperCase('es');
  userBadge.title = state.user.nombre;
  userBadge.setAttribute('aria-label', state.user.nombre);
  document.querySelectorAll('.staff-only').forEach((element) => element.classList.toggle('d-none', !staff()));
  const admin = state.user.rol === 'administrador';
  $('.admin-only').classList.toggle('d-none', !admin);
  $('#admin-role').classList.toggle('d-none', !admin);
  selectView(admin ? 'overview' : 'tickets');
  loadAssets();
}
function showAuth() { $('#auth-view').classList.remove('d-none'); $('#app-view').classList.add('d-none'); $('#nav-user').textContent = ''; $('#overview-content').hidden = true; $('#overview-recent').replaceChildren(); $('#overview-status').textContent = ''; state.assets = []; state.tickets = []; historyRequest++; assetHistory.hidden = true; assetHistory.replaceChildren(); resetAssetForm(); $('#ticket-form').reset(); $('#ticket-filters').reset(); $('#ticket-count').textContent = ''; $('#ticket-list').innerHTML = ''; $('#asset-list').innerHTML = ''; $('#ticket-detail').innerHTML = ''; dashboardCharts.splice(0).forEach((chart) => chart.destroy()); selectView('tickets'); }
function selectView(view) {
  if (view === 'overview' && state.user?.rol !== 'administrador') return;
  document.querySelectorAll('[data-panel]').forEach((panel) => panel.classList.toggle('d-none', panel.dataset.panel !== view)); document.querySelectorAll('[data-view]').forEach((tab) => {
  const active = tab.dataset.view === view;
  tab.classList.toggle('active', active);
  if (active) tab.setAttribute('aria-current', 'page');
  else tab.removeAttribute('aria-current');
}); if (view === 'tickets') loadTickets(); if (view === 'assets') loadAssets(); if (view === 'dashboard') loadDashboard(); if (view === 'overview') loadOverview(); }

const dashboardCharts = [];
const palette = getComputedStyle(document.documentElement);
const alertColor = (name) => palette.getPropertyValue(`--signal-${name}`).trim() + '80';
async function loadDashboard() {
  try {
    if (typeof Chart === 'undefined') throw new Error('No se pudo cargar Chart.js. Comprueba la conexión a internet.');
    const data = await api('api/dashboard');
    dashboardCharts.splice(0).forEach((chart) => chart.destroy());
    $('#dashboard-error').textContent = data.sla.length ? '' : 'No hay tickets con fecha de resolución para calcular el SLA histórico.';
    const options = { responsive: true, maintainAspectRatio: false };
    dashboardCharts.push(new Chart($('#chart-states'), { type: 'doughnut', data: { labels: data.estados.map((x) => x.estado.replace('_', ' ')), datasets: [{ data: data.estados.map((x) => x.total), backgroundColor: ['blue', 'yellow', 'green', 'red'].map(alertColor) }] }, options }));
    dashboardCharts.push(new Chart($('#chart-techs'), { type: 'bar', data: { labels: data.tecnicos.map((x) => x.nombre), datasets: [{ label: 'Tickets asignados', data: data.tecnicos.map((x) => x.total), backgroundColor: alertColor('blue') }] }, options: { ...options, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } }));
    dashboardCharts.push(new Chart($('#chart-sla'), { type: 'bar', data: { labels: data.sla.map((x) => x.periodo), datasets: [{ label: 'Cumplidos (%)', data: data.sla.map((x) => x.porcentajeCumplido), backgroundColor: alertColor('green') }, { label: 'Incumplidos (%)', data: data.sla.map((x) => x.porcentajeIncumplido), backgroundColor: alertColor('red') }] }, options: { ...options, scales: { y: { beginAtZero: true, max: 100 } } } }));
  } catch (error) { $('#dashboard-error').textContent = error.message || 'No se pudieron cargar los indicadores.'; }
}

async function loadAssets() {
  if (!state.user) return;
  const data = await api('api/activos'); state.assets = data.assets;
  $('#ticket-asset').innerHTML = `<option value="">Selecciona un activo</option>${state.assets.map((asset) => `<option value="${escapeHtml(asset.codigo)}">${escapeHtml(asset.codigo)} — ${escapeHtml(asset.nombre)}</option>`).join('')}`;
  $('#asset-list').innerHTML = state.assets.length ? state.assets.map((asset) => `<div class="col-sm-6"><div class="border p-2 h-100"><div class="fw-semibold">${escapeHtml(asset.codigo)}</div><div>${escapeHtml(asset.nombre)}</div><small class="text-secondary">${escapeHtml(asset.tipo)} · ${escapeHtml(asset.ubicacion)}</small>${asset.qr ? `<img class="asset-qr d-block mt-2" alt="QR de ${escapeHtml(asset.codigo)}" src="${asset.qr}">` : ''}<div class="d-flex gap-2 mt-2"><button type="button" class="btn btn-sm btn-outline-primary" data-edit-asset="${escapeHtml(asset.id)}">Editar</button><button type="button" class="btn btn-sm btn-outline-danger" data-delete-asset="${escapeHtml(asset.id)}">Eliminar</button></div></div></div>`).join('') : '<p class="text-secondary">No hay activos registrados.</p>';
}
async function loadTickets() {
  if (!state.user) return;
  const data = await api('api/tickets');
  state.tickets = data.tickets;
  renderTickets();
}
async function loadOverview() {
  const user = state.user;
  if (user?.rol !== 'administrador') return;
  const status = $('#overview-status');
  const content = $('#overview-content');
  status.textContent = 'Cargando resumen…';
  content.hidden = true;
  try {
    const { tickets } = await api('api/tickets');
    if (state.user !== user) return;
    const active = tickets.filter((ticket) => !['resuelto', 'cerrado'].includes(ticket.estado));
    $('#overview-active').textContent = active.length;
    $('#overview-unassigned').textContent = active.filter((ticket) => !ticket.tecnico).length;
    $('#overview-overdue').textContent = active.filter((ticket) => ticket.sla.semaforo === 'rojo').length;
    $('#overview-finished').textContent = tickets.length - active.length;
    const recent = tickets.toSorted((a, b) => Date.parse(b.creadoEn) - Date.parse(a.creadoEn)).slice(0, 5);
    $('#overview-recent').innerHTML = recent.length ? recent.map(ticketRow).join('') : '<p class="mb-0">Aún no hay tickets.</p>';
    status.textContent = '';
    content.hidden = false;
  } catch (error) {
    if (state.user === user) status.textContent = error.message;
  }
}

function renderTickets() {
  const priority = $('#filter-priority').value, status = $('#filter-state').value, sla = $('#filter-sla').value;
  const visible = state.tickets.filter((ticket) => {
    const finished = ['resuelto', 'cerrado'].includes(ticket.estado);
    return (!priority || ticket.prioridad === priority)
      && (!status || (status === 'finalizados' ? finished : ticket.estado === status))
      && (!sla || (!finished && ticket.sla.semaforo === sla));
  });
  $('#ticket-count').textContent = `Mostrando ${visible.length} de ${state.tickets.length} tickets`;
  $('#ticket-list').innerHTML = visible.length ? visible.map(ticketRow).join('') : `<p class="text-secondary mb-0">${state.tickets.length ? 'No hay tickets que coincidan con los filtros.' : 'No hay tickets para mostrar.'}</p>`;
}
function ticketRow(ticket) {
  return `<button type="button" class="list-group-item list-group-item-action ticket-card priority-line-${escapeHtml(ticket.prioridad)}" data-ticket-id="${ticket.id}"><div class="d-flex justify-content-between align-items-start flex-wrap gap-2"><div><strong>${escapeHtml(ticket.codigo)}</strong> · ${escapeHtml(ticket.titulo)}<div class="ticket-meta small text-secondary"><span>${escapeHtml(ticket.activo.codigo)} · ${escapeHtml(ticket.estado.replace('_', ' '))}</span>${priorityIndicator(ticket)}</div></div>${slaIndicator(ticket)}</div></button>`;
}
async function openTicket(id) {
  const ticket = (await api(`api/tickets/${id}`)).ticket;
  const technicians = staff() ? (await api('api/usuarios/tecnicos')).users : [];
  const detail = $('#ticket-detail');
  detail.innerHTML = `<div class="d-flex justify-content-between gap-2"><div><div class="text-secondary small">${escapeHtml(ticket.codigo)} · ${escapeHtml(ticket.activo.codigo)}</div><h3 class="h5">${escapeHtml(ticket.titulo)}</h3></div><span class="badge text-bg-${ticket.sla.semaforo === 'rojo' ? 'danger' : ticket.sla.semaforo === 'amarillo' ? 'warning' : 'success'} align-self-start">SLA ${ticket.sla.semaforo}</span></div><p>${escapeHtml(ticket.descripcion)}</p><div class="row small mb-3"><div class="col-md-6"><strong>Reportó:</strong> ${escapeHtml(ticket.reportero.nombre)}</div><div class="col-md-6"><strong>Técnico:</strong> ${escapeHtml(ticket.tecnico?.nombre || 'Sin asignar')}</div></div>${staff() ? `<form id="ticket-update-form" class="border p-3 mb-3"><input type="hidden" name="id" value="${ticket.id}"><div class="row g-2"><div class="col-md-4"><label class="form-label small">Estado</label><select class="form-select" name="estado">${['abierto','en_proceso','resuelto','cerrado'].map((value) => `<option value="${value}" ${ticket.estado === value ? 'selected' : ''}>${value.replace('_',' ')}</option>`).join('')}</select></div><div class="col-md-4"><label class="form-label small">Prioridad</label><select class="form-select" name="prioridad">${['baja','media','alta','critica'].map((value) => `<option value="${value}" ${ticket.prioridad === value ? 'selected' : ''}>${value}</option>`).join('')}</select></div><div class="col-md-4"><label class="form-label small">Asignar a</label><select class="form-select" name="tecnicoId"><option value="">Sin cambios</option>${technicians.map((user) => `<option value="${user.id}" ${ticket.tecnico?.id === user.id ? 'selected' : ''}>${escapeHtml(user.nombre)} (${user.rol})</option>`).join('')}</select></div></div><button class="btn btn-primary btn-sm mt-3">Guardar cambios</button></form>` : ''}<h4 class="h6">Seguimiento</h4><div class="vstack gap-2 mb-3">${ticket.comentarios.length ? ticket.comentarios.map((comment) => `<div class="comment-box p-2"><strong class="small">${escapeHtml(comment.autor.nombre)}</strong><div>${escapeHtml(comment.mensaje)}</div><small class="text-secondary">${new Date(comment.creadoEn).toLocaleString()}</small></div>`).join('') : '<p class="text-secondary small">Aún no hay comentarios.</p>'}</div><form id="comment-form"><input type="hidden" name="id" value="${ticket.id}"><textarea name="mensaje" class="form-control mb-2" rows="2" placeholder="Añadir comentario" required minlength="2"></textarea><button class="btn btn-outline-primary btn-sm">Guardar comentario</button></form>`;
  const oldBadge = detail.querySelector(':scope > div:first-child > .badge'); if (oldBadge) oldBadge.outerHTML = ticketIndicators(ticket);
  addFloatingLabels(detail);
  $('#ticket-modal')._modal ??= new bootstrap.Modal('#ticket-modal'); $('#ticket-modal')._modal.show();
  if (ticket.estado === 'cerrado') { const link = document.createElement('a'); link.className = 'btn btn-outline-secondary btn-sm mb-3'; link.href = `api/tickets/${ticket.id}/acta`; link.textContent = 'Descargar acta de cierre PDF'; detail.prepend(link); }
}
function selectAsset(code) { const asset = state.assets.find((item) => item.codigo === code); if (!asset) { notice(`No se encontró el activo ${escapeHtml(code)}.`, 'warning'); return; } $('#ticket-asset').value = code; $('#ticket-asset').dispatchEvent(new Event('change')); $('#scanner-status').textContent = `Activo seleccionado: ${asset.codigo} — ${asset.nombre}`; selectView('new-ticket'); }
const assetHistory = document.createElement('div'); assetHistory.className = 'border p-2 mb-3'; assetHistory.hidden = true; $('#ticket-asset').closest('.input-group').after(assetHistory);
let historyRequest = 0;
$('#ticket-asset').addEventListener('change', async () => {
  const code = $('#ticket-asset').value; const request = ++historyRequest;
  if (!code) { assetHistory.hidden = true; assetHistory.replaceChildren(); return; }
  assetHistory.hidden = false; assetHistory.textContent = 'Cargando historial del equipo…';
  try {
    const data = await api(`api/tickets?activoCodigo=${encodeURIComponent(code)}`);
    if (request !== historyRequest) return;
    const heading = staff() ? 'Historial de fallas del equipo' : 'Tus tickets anteriores de este equipo';
    assetHistory.innerHTML = `<strong class="small">${heading}</strong>${data.tickets.length ? `<ul class="small mb-0 mt-1">${data.tickets.map((ticket) => `<li>${escapeHtml(ticket.codigo)} — ${escapeHtml(ticket.titulo)} (${escapeHtml(ticket.estado.replace('_', ' '))})</li>`).join('')}</ul>` : '<p class="small text-secondary mb-0">No hay tickets anteriores disponibles.</p>'}`;
  } catch { if (request === historyRequest) assetHistory.textContent = 'No se pudo cargar el historial del equipo.'; }
});
async function startScanner() {
  if (state.scanning || state.startingScanner) { $('#scanner-status').textContent = 'La cámara ya está activa o se está iniciando.'; return; }
  if (!window.isSecureContext) throw new Error('Para usar la cámara en el celular, abre la aplicación mediante HTTPS.');
  if (typeof Html5Qrcode === 'undefined') throw new Error('No se pudo cargar el lector QR. Comprueba la conexión a internet.');
  state.startingScanner = true;
  try {
  $('#scanner').classList.remove('d-none'); $('#close-scanner').classList.remove('d-none'); $('#scanner-status').textContent = 'Solicitando cámara…';
  if (state.scanner) { state.scanner.clear(); }
  state.scanner = new Html5Qrcode('scanner');
  await state.scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 220, height: 220 } }, async (decodedText) => { if (!state.scanning) return; state.scanning = false; await state.scanner.stop(); $('#scanner').classList.add('d-none'); $('#close-scanner').classList.add('d-none'); selectAsset(decodedText.trim().toUpperCase()); }, () => {});
  state.scanning = true;
  $('#scanner-status').textContent = 'Apunta la cámara al QR del activo.';
  } finally { state.startingScanner = false; }
}

$('#login-form').addEventListener('submit', async (event) => { event.preventDefault(); try { state.user = (await api('api/auth/login', { method: 'POST', body: JSON.stringify(formData(event.currentTarget)) })).user; showApp(); notice('Sesión iniciada.'); } catch (error) { notice(error.message, 'danger'); } });
$('#register-form').addEventListener('submit', async (event) => { event.preventDefault(); try { state.user = (await api('api/auth/register', { method: 'POST', body: JSON.stringify(formData(event.currentTarget)) })).user; showApp(); notice('Cuenta creada correctamente.'); } catch (error) { notice(error.message, 'danger'); } });
$('#logout-button').addEventListener('click', async () => { await api('api/auth/logout', { method: 'POST' }); bootstrap.Offcanvas.getInstance($('#app-menu'))?.hide(); state.user = null; showAuth(); });
$('#reload-tickets').addEventListener('click', loadTickets);
$('#ticket-filters').addEventListener('change', renderTickets);
$('#clear-ticket-filters').addEventListener('click', () => { $('#ticket-filters').reset(); renderTickets(); });
$('#reload-dashboard').addEventListener('click', loadDashboard);
$('#reload-overview').addEventListener('click', loadOverview);
for (const list of document.querySelectorAll('#ticket-list, #overview-recent')) {
  list.addEventListener('click', (event) => {
    const ticket = event.target.closest('[data-ticket-id]');
    if (ticket) openTicket(ticket.dataset.ticketId).catch((error) => notice(error.message, 'danger'));
  });
}
$('#ticket-detail').addEventListener('submit', async (event) => { event.preventDefault(); const form = event.target; try { const data = formData(form); if (form.id === 'comment-form') { await api(`api/tickets/${data.id}/comentarios`, { method: 'POST', body: JSON.stringify({ mensaje: data.mensaje }) }); } else { if (!data.tecnicoId) delete data.tecnicoId; await api(`api/tickets/${data.id}`, { method: 'PATCH', body: JSON.stringify(data) }); } await loadTickets(); await openTicket(data.id); notice('Ticket actualizado.'); } catch (error) { notice(error.message, 'danger'); } });
$('#app-tabs').addEventListener('click', (event) => { const button = event.target.closest('[data-view]');
  if (!button) return;
  selectView(button.dataset.view);
  bootstrap.Offcanvas.getInstance($('#app-menu'))?.hide(); });
$('#ticket-form').addEventListener('submit', async (event) => { event.preventDefault(); const form = event.currentTarget; const button = form.querySelector('button[type="submit"], button:not([type])'); button.disabled = true; try { const ticket = (await api('api/tickets', { method: 'POST', body: JSON.stringify(formData(form)) })).ticket; form.reset(); notice(`Ticket ${ticket.codigo} creado.`); selectView('tickets'); } catch (error) { notice(escapeHtml(error.message || 'No se pudo crear el ticket.'), 'danger'); } finally { button.disabled = false; } });
const assetForm = $('#asset-form');
const cancelAssetEdit = document.createElement('button'); cancelAssetEdit.type = 'button'; cancelAssetEdit.className = 'btn btn-outline-secondary ms-2 d-none'; cancelAssetEdit.textContent = 'Cancelar edición'; assetForm.append(cancelAssetEdit);
function resetAssetForm() { assetForm.reset(); delete assetForm.dataset.editId; assetForm.querySelector('button[type="submit"], button:not([type])').textContent = 'Guardar activo'; cancelAssetEdit.classList.add('d-none'); }
cancelAssetEdit.addEventListener('click', resetAssetForm);
$('#asset-list').addEventListener('click', async (event) => {
  const edit = event.target.closest('[data-edit-asset]'); const remove = event.target.closest('[data-delete-asset]');
  const asset = state.assets.find((item) => item.id === (edit?.dataset.editAsset || remove?.dataset.deleteAsset));
  if (!asset) return;
  if (edit) { for (const [key, value] of Object.entries(asset)) { if (assetForm.elements.namedItem(key)) assetForm.elements.namedItem(key).value = value ?? ''; } assetForm.dataset.editId = asset.id; assetForm.querySelector('button[type="submit"], button:not([type])').textContent = 'Actualizar activo'; cancelAssetEdit.classList.remove('d-none'); assetForm.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
  if (!window.confirm(`¿Eliminar el activo ${asset.codigo}? Esta acción no se puede deshacer.`)) return;
  try { await api(`api/activos/${asset.id}`, { method: 'DELETE' }); if (assetForm.dataset.editId === asset.id) resetAssetForm(); await loadAssets(); notice('Activo eliminado.'); } catch (error) { notice(escapeHtml(error.message || 'No se pudo eliminar el activo.'), 'danger'); }
});
assetForm.addEventListener('submit', async (event) => { event.preventDefault(); const form = event.currentTarget; const id = form.dataset.editId; const button = form.querySelector('button[type="submit"], button:not([type])'); button.disabled = true; try { const asset = (await api(id ? `api/activos/${id}` : 'api/activos', { method: id ? 'PUT' : 'POST', body: JSON.stringify(formData(form)) })).asset; resetAssetForm(); await loadAssets(); notice(`Activo ${escapeHtml(asset.codigo)} ${id ? 'actualizado' : 'registrado'} correctamente.`); } catch (error) { notice(escapeHtml(error.message || 'No se pudo guardar el activo.'), 'danger'); } finally { button.disabled = false; } });
$('#open-scanner').addEventListener('click', () => startScanner().catch((error) => { $('#scanner-status').textContent = 'La cámara no pudo iniciarse.'; notice(escapeHtml(error?.message || 'No se pudo abrir la cámara. Revisa los permisos del navegador y vuelve a intentarlo.'), 'danger'); }));
const scannerActions = document.createElement('div'); scannerActions.className = 'd-flex flex-wrap align-items-center gap-2 mb-3'; $('#scanner').before(scannerActions);
const closeScanner = document.createElement('button'); closeScanner.id = 'close-scanner'; closeScanner.type = 'button'; closeScanner.className = 'btn btn-outline-secondary btn-sm d-none'; closeScanner.textContent = 'Cerrar cámara'; scannerActions.append(closeScanner);
closeScanner.addEventListener('click', async () => { if (state.startingScanner) { $('#scanner-status').textContent = 'Espera a que termine de iniciarse la cámara.'; return; } if (state.scanning) { state.scanning = false; await state.scanner.stop(); } $('#scanner').classList.add('d-none'); closeScanner.classList.add('d-none'); $('#scanner-status').textContent = 'Cámara cerrada.'; });
const phoneButton = document.createElement('button'); phoneButton.type = 'button'; phoneButton.className = 'btn btn-outline-primary btn-sm'; phoneButton.textContent = 'Escanear con celular'; scannerActions.append(phoneButton);
phoneButton.addEventListener('click', () => { bootstrap.Modal.getOrCreateInstance($('#phone-modal')).show(); $('#create-phone-link').click(); });
$('#phone-modal').addEventListener('hidden.bs.modal', () => { clearInterval(phonePoll); $('#phone-link-result').textContent = ''; });
$('#create-phone-link').addEventListener('click', async () => {
  try {
    clearInterval(phonePoll);
    const result = $('#phone-link-result'); result.textContent = 'Preparando código de conexión…';
    const { token, qr } = await api('api/enlace-movil', { method: 'POST' });
    const image = document.createElement('img'); image.src = qr; image.alt = 'Código para conectar el celular'; image.className = 'img-fluid d-block mx-auto'; image.style.maxWidth = '280px';
    result.replaceChildren(image);
    phonePoll = setInterval(async () => { try { const response = await api('api/enlace-movil/resultado', { method: 'POST', body: JSON.stringify({ token }) }); if (response.codigo) { clearInterval(phonePoll); bootstrap.Modal.getInstance($('#phone-modal')).hide(); selectAsset(response.codigo); notice('Código recibido del celular.'); } } catch (error) { clearInterval(phonePoll); result.textContent = error.message; } }, 2000);
  } catch (error) { $('#phone-link-result').textContent = error.message || 'No se pudo crear el enlace.'; }
});
const mobileScanner = { reader: null, active: false, starting: false, sending: false, completed: false };
async function sendMobileCode(code) {
  const normalized = code.trim().toUpperCase();
  if (!/^[A-Z0-9-]{5,60}$/.test(normalized)) throw new Error('Este no parece ser el QR de un equipo. Escanea el QR de la sección Activos.');
  await api('api/enlace-movil/recibir', { method: 'POST', body: JSON.stringify({ token: mobileToken, codigo: normalized }) });
  mobileScanner.completed = true;
  $('#mobile-link-status').textContent = 'Código enviado a la computadora. Ya puedes regresar a ella.';
  $('#mobile-live-start').disabled = true;
}
async function stopMobileCamera() {
  if (mobileScanner.active) { mobileScanner.active = false; await mobileScanner.reader.stop(); }
  $('#mobile-live-reader').classList.add('d-none'); $('#mobile-live-stop').classList.add('d-none');
}
$('#mobile-live-start').addEventListener('click', async () => {
  const status = $('#mobile-link-status');
  if (mobileScanner.active || mobileScanner.starting || mobileScanner.completed) return;
  if (!window.isSecureContext) { status.textContent = 'La cámara en vivo necesita una conexión HTTPS confiable. Solicita que configuren el acceso seguro.'; return; }
  if (typeof Html5Qrcode === 'undefined') { status.textContent = 'No se pudo cargar el lector QR. Comprueba la conexión a internet.'; return; }
  mobileScanner.starting = true; $('#mobile-live-start').disabled = true; status.textContent = 'Solicitando acceso a la cámara…';
  try {
    $('#mobile-live-reader').classList.remove('d-none');
    mobileScanner.reader = new Html5Qrcode('mobile-live-reader');
    await mobileScanner.reader.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 220, height: 220 } }, async (code) => {
      if (!mobileScanner.active || mobileScanner.sending || mobileScanner.completed) return;
      mobileScanner.sending = true;
      try { await sendMobileCode(code); await stopMobileCamera(); } catch (error) { status.textContent = error.message || 'No se pudo enviar el código. Inténtalo nuevamente.'; } finally { mobileScanner.sending = false; }
    }, () => {});
    mobileScanner.active = true; $('#mobile-live-stop').classList.remove('d-none'); status.textContent = 'Apunta al QR del equipo.';
  } catch (error) { $('#mobile-live-reader').classList.add('d-none'); status.textContent = 'No se pudo abrir la cámara. Revisa los permisos del navegador y vuelve a intentarlo.'; }
  finally { mobileScanner.starting = false; $('#mobile-live-start').disabled = mobileScanner.completed; }
});
$('#mobile-live-stop').addEventListener('click', async () => { try { await stopMobileCamera(); $('#mobile-link-status').textContent = 'Cámara cerrada.'; } catch { $('#mobile-link-status').textContent = 'No se pudo cerrar la cámara. Cierra esta pestaña.'; } });
$('#qr-photo').addEventListener('change', async (event) => {
  const input = event.currentTarget;
  const file = input.files[0];
  if (!file) return;
  if (state.scanning || state.startingScanner) { notice('Cierra o completa primero la lectura en vivo.', 'warning'); input.value = ''; return; }
  if (typeof Html5Qrcode === 'undefined') { notice('No se pudo cargar el lector QR. Comprueba la conexión a internet.', 'danger'); input.value = ''; return; }
  try {
    $('#scanner-status').textContent = 'Leyendo la imagen…';
    const reader = new Html5Qrcode('scanner');
    const code = await reader.scanFile(file, false);
    await reader.clear();
    selectAsset(code.trim().toUpperCase());
  } catch (error) {
    $('#scanner-status').textContent = 'No se encontró un QR legible. Intenta nuevamente con buena luz y enfócalo.';
  } finally { input.value = ''; }
});

addFloatingLabels(document);
for (const [selector, text] of [['#asset-form select[name="tipo"]', 'Tipo de equipo'], ['#asset-form select[name="estado"]', 'Estado del equipo'], ['#ticket-form select[name="prioridad"]', 'Prioridad']]) {
  const field = $(selector); const label = document.createElement('label');
  field.id ||= `floating-field-${++floatingFieldId}`; label.htmlFor = field.id; label.className = 'form-label small mt-1'; label.textContent = text; field.before(label);
}
if (mobileToken) { $('#auth-view').classList.add('d-none'); $('#app-view').classList.add('d-none'); $('#mobile-link-view').classList.remove('d-none'); } else { (async () => { try { state.user = (await api('api/auth/me')).user; showApp(); } catch { showAuth(); } })(); }
