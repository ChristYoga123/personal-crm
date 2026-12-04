// Watches clicks, field changes and Enter on the recorded tab and reports them as steps. Sensitive values are masked.
(() => {
  if (window.__ycrmRecorder) return;
  window.__ycrmRecorder = true;

  const SENSITIVE = /pass|sandi|pin|otp|cvv|cvc|card|kartu|secret|token/i;
  const CLICKABLE = 'button, a, [role="button"], [role="menuitem"], [role="tab"], [role="option"], [role="link"], input, select, textarea, label, summary';
  const clean = (text) => (text || '').replace(/\s+/g, ' ').trim().slice(0, 80);

  function labelOf(element) {
    if (!element) return 'elemen';
    const byFor = element.id ? document.querySelector(`label[for="${CSS.escape(element.id)}"]`) : null;
    return clean(element.getAttribute('aria-label'))
      || clean(byFor?.innerText)
      || clean(element.closest('label')?.innerText)
      || (element.matches('input, textarea, select') ? '' : clean(element.innerText))
      || clean(element.getAttribute('placeholder'))
      || clean(element.getAttribute('title'))
      || clean(element.getAttribute('alt'))
      || clean(element.getAttribute('name'))
      || element.tagName.toLowerCase();
  }

  function isSensitive(element) {
    return element.type === 'password'
      || (element.getAttribute('autocomplete') || '').startsWith('cc-')
      || SENSITIVE.test(`${element.name} ${element.id} ${element.getAttribute('autocomplete') || ''}`);
  }

  const send = (step) => chrome.runtime.sendMessage({ type: 'step', step: { ...step, url: location.href } }).catch(() => {});
  const point = (x, y) => ({ x, y, dpr: window.devicePixelRatio || 1 });

  function onPointerDown(event) {
    if (event.button !== 0) return;
    const target = event.target.closest(CLICKABLE) || event.target;
    if (target.matches('input:not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button]), textarea, select')) return;
    send({ action: `Klik “${labelOf(target)}”`, point: point(event.clientX, event.clientY) });
  }

  function onChange(event) {
    const element = event.target;
    if (!element.matches('input, textarea, select')) return;
    const rect = element.getBoundingClientRect();
    const where = point(rect.left + rect.width / 2, rect.top + rect.height / 2);
    const label = labelOf(element);

    if (element.type === 'checkbox' || element.type === 'radio') {
      send({ action: `${element.checked ? 'Pilih' : 'Batalkan pilihan'} “${label}”`, point: where });
    } else if (element.tagName === 'SELECT') {
      send({ action: `Pilih “${clean(element.selectedOptions[0]?.text)}” pada “${label}”`, point: where });
    } else if (element.type === 'file') {
      send({ action: `Unggah file pada “${label}”`, point: where });
    } else {
      const value = isSensitive(element) ? '••••••' : clean(element.value);
      send({ action: `Isi “${label}” dengan “${value}”`, point: where });
    }
  }

  function onKeyDown(event) {
    if (event.key === 'Enter' && event.target.matches('input')) {
      const rect = event.target.getBoundingClientRect();
      setTimeout(() => send({ action: `Tekan Enter di “${labelOf(event.target)}”`, point: point(rect.left + rect.width / 2, rect.top + rect.height / 2) }), 0);
    }
  }

  function onConsole(event) {
    if (event.source === window && event.data?.__ycrm === 'console') {
      chrome.runtime.sendMessage({ type: 'console', text: event.data.text }).catch(() => {});
    }
  }

  document.addEventListener('pointerdown', onPointerDown, true);
  document.addEventListener('change', onChange, true);
  document.addEventListener('keydown', onKeyDown, true);
  window.addEventListener('message', onConsole);
  chrome.runtime.sendMessage({ type: 'viewport', viewport: `${window.innerWidth}x${window.innerHeight}` }).catch(() => {});

  chrome.runtime.onMessage.addListener((message) => {
    if (message.type === 'stop') {
      document.removeEventListener('pointerdown', onPointerDown, true);
      document.removeEventListener('change', onChange, true);
      document.removeEventListener('keydown', onKeyDown, true);
      window.removeEventListener('message', onConsole);
      window.__ycrmRecorder = false;
    }
  });
})();
