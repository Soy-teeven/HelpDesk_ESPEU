const state = { user: null, assets: [], scanner: null };
const $ = (selector) => document.querySelector(selector);

async function api(path, options = {}) {
  const response = await fetch(path, { credentials: 'same-origin', headers: { 'Content-Type': 'application/json', ...(options.headers || {}) }, ...options });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.error || 'No se pudo completar la operación.');
  return body;
}

function notice(message, type = 'success') { $('#alert-box').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">${message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`; }
function formData(form) { return Object.fromEntries(new FormData(form).entries()); }
function escapeHtml(value = '') { const node = document.createElement('span'); node.textContent = value; return node.innerHTML; }
function staff() { return ['administrador', 'tecnico'].includes(state.user?.rol); }

function showApp() {
  $('#auth-view').classList.add('d-none'); $('#app-view').classList.remove('d-none');
  $('#nav-user').textContent = `${state.user.nombre} · ${state.user.rol}`;
  document.querySelectorAll('.staff-only').forEach((element) => element.classList.toggle('d-none', !staff()));
  loadAssets(); loadTickets();
}
function showAuth() { $('#auth-view').classList.remove('d-none'); $('#app-view').classList.add('d-none'); $('#nav-user').textContent = ''; }
function selectView(view) { document.querySelectorAll('[data-panel]').forEach((panel) => panel.classList.toggle('d-none', panel.dataset.panel !== view)); document.querySelectorAll('[data-view]').forEach((tab) => tab.classList.toggle('active', tab.dataset.view === view)); if (view === 'tickets') loadTickets(); if (view === 'assets') loadAssets(); }

async function loadAssets() {
  if (!state.user) return;
  const data = await api('api/activos'); state.assets = data.assets;
  $('#ticket-asset').innerHTML = `<option value="">Selecciona un activo</option>${state.assets.map((asset) => `<option value="${escapeHtml(asset.codigo)}">${escapeHtml(asset.codigo)} — ${escapeHtml(asset.nombre)}</option>`).join('')}`;
  $('#asset-list').innerHTML = state.assets.length ? state.assets.map((asset) => `<div class="col-sm-6"><div class="border rounded p-2 h-100"><div class="fw-semibold">${escapeHtml(asset.codigo)}</div><div>${escapeHtml(asset.nombre)}</div><small class="text-secondary">${escapeHtml(asset.tipo)} · ${escapeHtml(asset.ubicacion)}</small>${asset.qr ? `<img class="asset-qr d-block mt-2" alt="QR de ${escapeHtml(asset.codigo)}" src="${asset.qr}">` : ''}</div></div>`).join('') : '<p class="text-secondary">No hay activos registrados.</p>';
}
async function loadTickets() {
  if (!state.user) return;
  const data = await api('api/tickets');
  $('#ticket-list').innerHTML = data.tickets.length ? data.tickets.map((ticket) => `<article class="list-group-item ticket-card sla-${ticket.sla.semaforo}"><div class="d-flex justify-content-between gap-2"><div><strong>${escapeHtml(ticket.codigo)}</strong> · ${escapeHtml(ticket.titulo)}<div class="small text-secondary">${escapeHtml(ticket.activo.codigo)} · ${escapeHtml(ticket.estado.replace('_', ' '))}</div></div><span class="badge text-bg-${ticket.sla.semaforo === 'rojo' ? 'danger' : ticket.sla.semaforo === 'amarillo' ? 'warning' : 'success'} align-self-start">SLA ${ticket.sla.semaforo}</span></div></article>`).join('') : '<p class="text-secondary mb-0">No hay tickets para mostrar.</p>';
}
function selectAsset(code) { const asset = state.assets.find((item) => item.codigo === code); if (!asset) { notice(`No se encontró el activo ${escapeHtml(code)}.`, 'warning'); return; } $('#ticket-asset').value = code; $('#scanner-status').textContent = `Activo seleccionado: ${asset.codigo} — ${asset.nombre}`; selectView('new-ticket'); }
async function startScanner() {
  $('#scanner').classList.remove('d-none'); $('#scanner-status').textContent = 'Solicitando cámara…';
  if (state.scanner) await state.scanner.clear().catch(() => {});
  state.scanner = new Html5Qrcode('scanner');
  await state.scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 220, height: 220 } }, async (decodedText) => { await state.scanner.stop(); $('#scanner').classList.add('d-none'); selectAsset(decodedText.trim().toUpperCase()); }, () => {});
  $('#scanner-status').textContent = 'Apunta la cámara al QR del activo.';
}

$('#login-form').addEventListener('submit', async (event) => { event.preventDefault(); try { state.user = (await api('api/auth/login', { method: 'POST', body: JSON.stringify(formData(event.currentTarget)) })).user; showApp(); notice('Sesión iniciada.'); } catch (error) { notice(error.message, 'danger'); } });
$('#register-form').addEventListener('submit', async (event) => { event.preventDefault(); try { state.user = (await api('api/auth/register', { method: 'POST', body: JSON.stringify(formData(event.currentTarget)) })).user; showApp(); notice('Cuenta creada correctamente.'); } catch (error) { notice(error.message, 'danger'); } });
$('#logout-button').addEventListener('click', async () => { await api('api/auth/logout', { method: 'POST' }); state.user = null; showAuth(); });
$('#reload-tickets').addEventListener('click', loadTickets);
$('#app-tabs').addEventListener('click', (event) => { if (event.target.dataset.view) selectView(event.target.dataset.view); });
$('#ticket-form').addEventListener('submit', async (event) => { event.preventDefault(); try { const ticket = (await api('api/tickets', { method: 'POST', body: JSON.stringify(formData(event.currentTarget)) })).ticket; event.currentTarget.reset(); notice(`Ticket ${ticket.codigo} creado.`); selectView('tickets'); } catch (error) { notice(error.message, 'danger'); } });
$('#asset-form').addEventListener('submit', async (event) => { event.preventDefault(); try { const asset = (await api('api/activos', { method: 'POST', body: JSON.stringify(formData(event.currentTarget)) })).asset; event.currentTarget.reset(); await loadAssets(); notice(`Activo ${asset.codigo} registrado y QR generado.`); } catch (error) { notice(error.message, 'danger'); } });
$('#open-scanner').addEventListener('click', () => startScanner().catch((error) => notice(`No se pudo abrir la cámara: ${error.message}`, 'danger')));

(async () => { try { state.user = (await api('api/auth/me')).user; showApp(); } catch { showAuth(); } })();
