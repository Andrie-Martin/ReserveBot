/* Installable app (PWA) for ReserveBot. Loaded on every page; no framework, no network beyond /sw.js.
   - registers /sw.js (installability + offline page; it never stores pages or private data)
   - shows each hidden <section data-rb-install> only when this browser can install the app:
       native    Chrome/Edge/Android: the beforeinstallprompt event was captured, so an Install button can open the prompt
       ios       iPhone/iPad Safari: Share -> Add to Home Screen steps
       ios-other iPhone/iPad Chrome/Firefox/Edge: open the page in Safari
     Nothing is shown when the app is already installed (standalone) or the browser cannot install.
   The banner variant can be dismissed; the choice is kept in localStorage on this device. */
(() => {
  'use strict';
  const DISMISS_KEY = 'reservebot-install-dismissed';
  let deferred = null; // the browser's install prompt; the event can fire before the page's markup is used, so keep it here
  let installed = false;

  addEventListener('beforeinstallprompt', event => { event.preventDefault(); deferred = event; render(); });
  addEventListener('appinstalled', () => { deferred = null; installed = true; render(); });

  if ('serviceWorker' in navigator) {
    addEventListener('load', () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {}));
  }

  const isStandalone = () => installed || matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const dismissed = () => { try { return localStorage.getItem(DISMISS_KEY) === '1'; } catch { return false; } };

  const mode = () => {
    if (isStandalone()) return 'none';
    if (deferred) return 'native';
    const ua = navigator.userAgent;
    // iPadOS reports itself as a Mac; a touch screen tells them apart.
    const ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
    if (!ios) return 'none';
    return /CriOS|FxiOS|EdgiOS|OPiOS/.test(ua) ? 'ios-other' : 'ios';
  };

  function render() {
    const current = mode();
    for (const card of document.querySelectorAll('[data-rb-install]')) {
      const shown = card.dataset.rbInstall === 'banner' && dismissed() ? 'none' : current;
      card.hidden = shown === 'none';
      for (const block of card.querySelectorAll('[data-rb-install-mode]')) block.hidden = block.dataset.rbInstallMode !== shown;
      for (const action of card.querySelectorAll('[data-rb-install-action]')) action.hidden = shown !== 'native';
    }
  }

  document.addEventListener('click', async event => {
    if (event.target.closest('[data-rb-install-dismiss]')) {
      try { localStorage.setItem(DISMISS_KEY, '1'); } catch { /* private mode: dismissed until the page reloads */ }
      render();
    } else if (event.target.closest('[data-rb-install-action]') && deferred) {
      const prompt = deferred;
      deferred = null; // a prompt can be used once; the browser fires a new event if the user declines
      render();
      await prompt.prompt();
      if ((await prompt.userChoice).outcome === 'accepted') installed = true;
      render();
    }
  });

  render(); // the script is deferred: the markup above is already parsed
})();
