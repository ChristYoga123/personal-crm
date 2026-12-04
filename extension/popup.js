import { api, normaliseBaseUrl, saveSettings, settings } from './api.js';

const view = document.getElementById('view');
const message = document.getElementById('message');
const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

function show(text, kind = 'error') {
  message.innerHTML = text ? `<div class="${kind}">${escape(text)}</div>` : '';
}

async function render() {
  show('');
  const { baseUrl, token, user } = await settings();
  const { rec } = await chrome.storage.local.get('rec');

  if (!token) return renderConnect(baseUrl);
  if (rec?.active) return renderRecording(rec);
  if (rec?.steps?.length) return renderPending(rec);
  return renderReady(user, baseUrl);
}

function renderConnect(baseUrl = '') {
  view.innerHTML = `
    <p class="muted">Hubungkan dengan akun portal klien Anda sekali saja.</p>
    <label for="base">Alamat portal</label>
    <input id="base" placeholder="https://portal.contoh.com" value="${escape(baseUrl)}">
    <div class="row"><button class="primary" id="connect">Hubungkan akun</button></div>`;
  document.getElementById('connect').onclick = async (event) => {
    let url;
    try {
      url = normaliseBaseUrl(document.getElementById('base').value);
    } catch (error) {
      return show(error.message);
    }

    // Must be the first await: Chrome only asks for permission during the click itself.
    const granted = await chrome.permissions.request({ origins: [`${url}/*`] });
    if (!granted) return show('Izinkan akses ke alamat portal agar ekstensi bisa terhubung.');

    event.target.disabled = true;
    show('Menunggu login di jendela portal…', 'ok');
    await saveSettings({ baseUrl: url });
    const result = await chrome.runtime.sendMessage({ type: 'connect', baseUrl: url });
    if (result?.ok) return render();
    show(result?.error ?? 'Gagal terhubung.');
    event.target.disabled = false;
  };
}

async function renderReady(user, baseUrl) {
  view.innerHTML = `
    <p class="muted">Masuk sebagai <strong>${escape(user?.name)}</strong></p>
    <label for="project">Proyek</label>
    <select id="project"><option>Memuat…</option></select>
    <p class="muted">Buka halaman aplikasi yang bermasalah, lalu klik Mulai rekam. Chrome akan meminta izin untuk situs itu (sekali saja). Setiap klik dan isian dicatat dengan screenshot; kata sandi disamarkan.</p>
    <div class="row"><button class="primary" id="start" disabled>Mulai rekam</button></div>
    <div class="row"><button class="link" id="disconnect">Putuskan akun (${escape(new URL(baseUrl).host)})</button></div>`;

  const select = document.getElementById('project');
  try {
    const projects = await api('projects');
    if (!projects.length) {
      select.innerHTML = '<option value="">Tidak ada proyek aktif</option>';
    } else {
      const { lastProjectId } = await settings();
      select.innerHTML = projects.map((p) => `<option value="${escape(p.id)}" ${p.id === lastProjectId ? 'selected' : ''}>${escape(p.name)}${p.code ? ` (${escape(p.code)})` : ''}</option>`).join('');
      document.getElementById('start').disabled = false;
    }
  } catch (error) {
    show(error.message);
    if (error.status === 401 || error.status === 403) return render();
  }

  // activeTab lets the popup see the current tab's address; read it now so the click can ask permission right away.
  const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
  const origin = /^https?:/.test(tab?.url ?? '') ? `${new URL(tab.url).origin}/*` : null;

  document.getElementById('start').onclick = async () => {
    if (!origin) return show('Buka dulu halaman web aplikasinya di tab ini.');
    const granted = await chrome.permissions.request({ origins: [origin] });
    if (!granted) return show('Izinkan akses ke situs ini agar langkah bisa direkam.');
    const project = { id: select.value, name: select.selectedOptions[0].text };
    await saveSettings({ lastProjectId: project.id });
    await chrome.runtime.sendMessage({ type: 'start', tabId: tab.id, project });
    window.close();
  };

  document.getElementById('disconnect').onclick = async () => {
    try { await api('logout', { method: 'POST' }); } catch {}
    await saveSettings({ token: null, user: null });
    await render();
  };
}

function renderRecording(rec) {
  view.innerHTML = `
    <p><span class="rec"></span><strong>Merekam</strong> · ${escape(rec.project.name)}</p>
    <p class="muted">${rec.steps.length} langkah tercatat. Lanjutkan di halaman aplikasi, lalu klik Selesai.</p>
    <div class="row"><button class="danger" id="discard">Batal</button><button class="primary" id="stop">Selesai & tinjau</button></div>`;
  document.getElementById('stop').onclick = async () => {
    await chrome.runtime.sendMessage({ type: 'stop' });
    await chrome.tabs.create({ url: chrome.runtime.getURL('review.html') });
    window.close();
  };
  document.getElementById('discard').onclick = async () => {
    if (!confirm('Buang rekaman ini?')) return;
    await chrome.runtime.sendMessage({ type: 'discard' });
    await render();
  };
}

function renderPending(rec) {
  view.innerHTML = `
    <p>Ada rekaman <strong>${rec.steps.length} langkah</strong> untuk ${escape(rec.project.name)} yang belum dikirim.</p>
    <div class="row"><button class="danger" id="discard">Buang</button><button class="primary" id="review">Tinjau & kirim</button></div>`;
  document.getElementById('review').onclick = () => chrome.tabs.create({ url: chrome.runtime.getURL('review.html') });
  document.getElementById('discard').onclick = async () => {
    if (!confirm('Buang rekaman ini?')) return;
    await chrome.runtime.sendMessage({ type: 'discard' });
    await render();
  };
}

render();
