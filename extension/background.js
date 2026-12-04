import { connect } from './api.js';

/**
 * Recording engine. Steps come from the content script (clicks, field changes) and from tab navigation; each step
 * gets a screenshot of the visible tab with the click marked, like Scribe. State lives in chrome.storage.local so a
 * restarted service worker carries on.
 */
const MIN_CAPTURE_GAP_MS = 600; // Chrome allows at most 2 captureVisibleTab calls per second.
const MAX_STEPS = 50;
let queue = Promise.resolve();
let lastCaptureAt = 0;

const getRec = async () => (await chrome.storage.local.get('rec')).rec ?? null;
const setRec = (rec) => chrome.storage.local.set({ rec });

function updateBadge(rec) {
  chrome.action.setBadgeBackgroundColor({ color: '#dc2626' });
  chrome.action.setBadgeText({ text: rec?.active ? String(rec.steps.length) : '' });
}

const originPattern = (url) => {
  try {
    const { protocol, host } = new URL(url);
    return /^https?:$/.test(protocol) ? `${protocol}//${host}/*` : null;
  } catch {
    return null;
  }
};

async function canRecord(url) {
  const pattern = originPattern(url ?? '');
  return pattern !== null && chrome.permissions.contains({ origins: [pattern] });
}

async function injectRecorder(tabId) {
  try {
    await chrome.scripting.executeScript({ target: { tabId }, files: ['page-console.js'], world: 'MAIN' });
    await chrome.scripting.executeScript({ target: { tabId }, files: ['content.js'] });
  } catch {
    // Pages like chrome:// or the Web Store cannot be recorded; navigation steps still get logged.
  }
}

async function blobToDataUrl(blob) {
  const bytes = new Uint8Array(await blob.arrayBuffer());
  let binary = '';
  for (let i = 0; i < bytes.length; i += 0x8000) binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
  return `data:${blob.type};base64,${btoa(binary)}`;
}

async function screenshot(tab, point) {
  const wait = lastCaptureAt + MIN_CAPTURE_GAP_MS - Date.now();
  if (wait > 0) await new Promise((resolve) => setTimeout(resolve, wait));
  lastCaptureAt = Date.now();

  const raw = await chrome.tabs.captureVisibleTab(tab.windowId, { format: 'jpeg', quality: 80 });
  const bitmap = await createImageBitmap(await (await fetch(raw)).blob());
  const scale = Math.min(1, 1600 / bitmap.width);
  const canvas = new OffscreenCanvas(Math.round(bitmap.width * scale), Math.round(bitmap.height * scale));
  const context = canvas.getContext('2d');
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

  if (point) {
    const x = point.x * point.dpr * scale;
    const y = point.y * point.dpr * scale;
    context.fillStyle = 'rgba(220, 38, 38, 0.2)';
    context.strokeStyle = '#dc2626';
    context.lineWidth = 4;
    context.beginPath();
    context.arc(x, y, 24, 0, Math.PI * 2);
    context.fill();
    context.stroke();
  }

  return blobToDataUrl(await canvas.convertToBlob({ type: 'image/jpeg', quality: 0.7 }));
}

function addStep(tabId, step) {
  queue = queue.then(async () => {
    const rec = await getRec();
    if (!rec?.active || rec.tabId !== tabId || rec.steps.length >= MAX_STEPS) return;

    let shot = null;
    try {
      const tab = await chrome.tabs.get(tabId);
      if (tab.active) shot = await screenshot(tab, step.point);
    } catch {
      // Screenshot is optional; the step text still counts.
    }

    const fresh = await getRec();
    if (!fresh?.active) return;
    fresh.steps.push({ id: crypto.randomUUID(), action: step.action, url: step.url ?? null, note: '', at: new Date().toISOString(), shot });
    await setRec(fresh);
    updateBadge(fresh);
  }).catch(() => {});
}

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  (async () => {
    if (message.type === 'step' && sender.tab) {
      addStep(sender.tab.id, message.step);
    } else if (message.type === 'console' && sender.tab) {
      const rec = await getRec();
      if (rec?.active && rec.tabId === sender.tab.id && rec.technical.console_errors.length < 50) {
        rec.technical.console_errors.push(String(message.text).slice(0, 1000));
        await setRec(rec);
      }
    } else if (message.type === 'connect') {
      try {
        const user = await connect(message.baseUrl);
        sendResponse({ ok: true, user });
      } catch (error) {
        sendResponse({ ok: false, error: /did not approve|closed|cancel/i.test(error.message) ? 'Penghubungan dibatalkan.' : error.message });
      }
      return;
    } else if (message.type === 'start') {
      const tab = await chrome.tabs.get(message.tabId);
      const rec = {
        active: true,
        tabId: tab.id,
        project: message.project,
        lastUrl: tab.url,
        steps: [],
        technical: { user_agent: navigator.userAgent, viewport: '', console_errors: [] },
        idempotencyKey: crypto.randomUUID(),
      };
      await setRec(rec);
      updateBadge(rec);
      await injectRecorder(tab.id);
      addStep(tab.id, { action: `Mulai di halaman “${tab.title || tab.url}”`, url: tab.url });
    } else if (message.type === 'stop') {
      await queue;
      const rec = await getRec();
      if (rec) {
        rec.active = false;
        await setRec(rec);
        chrome.tabs.sendMessage(rec.tabId, { type: 'stop' }).catch(() => {});
      }
      updateBadge(rec);
    } else if (message.type === 'discard') {
      const rec = await getRec();
      if (rec?.tabId) chrome.tabs.sendMessage(rec.tabId, { type: 'stop' }).catch(() => {});
      await chrome.storage.local.remove('rec');
      updateBadge(null);
    } else if (message.type === 'viewport' && sender.tab) {
      const rec = await getRec();
      if (rec?.active && rec.tabId === sender.tab.id) {
        rec.technical.viewport = message.viewport;
        await setRec(rec);
      }
    }
    sendResponse({ ok: true });
  })();
  return true;
});

chrome.tabs.onUpdated.addListener(async (tabId, info, tab) => {
  if (info.status !== 'complete') return;
  const rec = await getRec();
  if (!rec?.active || rec.tabId !== tabId) return;

  // Without permission for this site Chrome hides its URL and blocks recording; note it and wait for a known site.
  if (!tab.url || !(await canRecord(tab.url))) {
    if (rec.lastUrl !== null) {
      rec.lastUrl = null;
      await setRec(rec);
      addStep(tabId, { action: 'Pindah ke situs lain (tidak direkam)', url: null });
    }
    return;
  }

  await injectRecorder(tabId);
  if (tab.url !== rec.lastUrl) {
    rec.lastUrl = tab.url;
    await setRec(rec);
    addStep(tabId, { action: `Buka halaman “${tab.title || tab.url}”`, url: tab.url });
  }
});

chrome.tabs.onRemoved.addListener(async (tabId) => {
  const rec = await getRec();
  if (rec?.active && rec.tabId === tabId) {
    rec.active = false;
    await setRec(rec);
    updateBadge(rec);
  }
});

getRec().then(updateBadge);
