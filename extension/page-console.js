// Runs in the page's own world so it can see console errors; hands them to content.js via postMessage.
(() => {
  if (window.__ycrmConsole) return;
  window.__ycrmConsole = true;
  const post = (text) => window.postMessage({ __ycrm: 'console', text: String(text).slice(0, 1000) }, window.location.origin);
  const original = console.error;
  console.error = function (...args) {
    try {
      post(args.map((arg) => (arg && arg.stack) || String(arg)).join(' '));
    } catch {}
    return original.apply(this, args);
  };
  window.addEventListener('error', (event) => post(`${event.message} @ ${event.filename || ''}:${event.lineno || ''}`));
  window.addEventListener('unhandledrejection', (event) => post(`Unhandled promise: ${event.reason?.message ?? event.reason}`));
})();
