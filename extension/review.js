import { ApiError, api } from './api.js';

const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const message = document.getElementById('message');
const stepsEl = document.getElementById('steps');
let rec;

function show(text, kind = 'error') {
  message.innerHTML = text ? `<div class="${kind}">${text}</div>` : '';
}

async function save() {
  await chrome.storage.local.set({ rec });
}

function renderSteps() {
  stepsEl.innerHTML = rec.steps.map((step, index) => `
    <div class="card step" data-id="${escape(step.id)}">
      <header>
        <span class="num">${index + 1}</span>
        <input data-field="action" value="${escape(step.action)}" maxlength="500">
        <button class="danger" data-remove>Hapus</button>
      </header>
      ${step.url ? `<div class="url muted">${escape(step.url)}</div>` : ''}
      ${step.shot ? `<img src="${step.shot}" alt="Screenshot langkah ${index + 1}">` : '<div class="muted">Tanpa screenshot</div>'}
      <input data-field="note" value="${escape(step.note)}" maxlength="1000" placeholder="Catatan (opsional), mis. di sini muncul error">
    </div>`).join('') || '<div class="card muted">Tidak ada langkah.</div>';
}

stepsEl.addEventListener('input', async (event) => {
  const card = event.target.closest('[data-id]');
  const field = event.target.dataset.field;
  if (!card || !field) return;
  rec.steps.find((step) => step.id === card.dataset.id)[field] = event.target.value;
  await save();
});

stepsEl.addEventListener('click', async (event) => {
  if (!event.target.matches('[data-remove]')) return;
  const id = event.target.closest('[data-id]').dataset.id;
  rec.steps = rec.steps.filter((step) => step.id !== id);
  await save();
  renderSteps();
});

document.getElementById('discard').onclick = async () => {
  if (!confirm('Buang rekaman ini? Langkah dan screenshot akan hilang.')) return;
  await chrome.runtime.sendMessage({ type: 'discard' });
  window.close();
};

document.getElementById('send').onclick = async (event) => {
  const title = document.getElementById('title').value.trim();
  if (!title) return show('Isi judul masalah dulu.');
  if (!rec.steps.length) return show('Minimal satu langkah.');

  const form = new FormData();
  form.append('idempotency_key', rec.idempotencyKey);
  form.append('title', title);
  form.append('description', document.getElementById('description').value.trim());
  form.append('severity', document.getElementById('severity').value);
  for (const [index, step] of rec.steps.entries()) {
    form.append(`steps[${index}][action]`, step.action.trim() || 'Langkah');
    if (step.url) form.append(`steps[${index}][url]`, step.url);
    if (step.note.trim()) form.append(`steps[${index}][note]`, step.note.trim());
    form.append(`steps[${index}][at]`, step.at);
    if (step.shot) form.append(`steps[${index}][screenshot]`, await (await fetch(step.shot)).blob(), `langkah-${index + 1}.jpg`);
  }
  if (rec.technical.user_agent) form.append('technical[user_agent]', rec.technical.user_agent);
  if (rec.technical.viewport) form.append('technical[viewport]', rec.technical.viewport);
  rec.technical.console_errors.forEach((error, index) => form.append(`technical[console_errors][${index}]`, error));

  event.target.disabled = true;
  show('Mengirim…', 'ok');
  try {
    const ticket = await api(`projects/${encodeURIComponent(rec.project.id)}/tickets`, { method: 'POST', body: form });
    await chrome.storage.local.remove('rec');
    document.querySelector('main').innerHTML = `
      <div class="card">
        <h1>Tiket ${escape(ticket.code)} terkirim</h1>
        <p>Tim akan meninjau dan membalas di portal.</p>
        <div class="row"><a href="${escape(ticket.url)}" target="_blank"><button class="primary">Buka tiket di portal</button></a></div>
      </div>`;
  } catch (error) {
    event.target.disabled = false;
    show(escape(error instanceof ApiError ? error.message : 'Gagal mengirim. Coba lagi; rekaman tetap tersimpan.'));
  }
};

(async () => {
  rec = (await chrome.storage.local.get('rec')).rec;
  if (!rec?.steps) {
    document.querySelector('main').innerHTML = '<div class="card">Tidak ada rekaman.</div>';
    return;
  }
  document.getElementById('project').textContent = `Proyek: ${rec.project.name} · ${rec.steps.length} langkah`;
  renderSteps();
})();
