/**
 * Shared tab-close auto-logout & inactivity guard for MMWGH LINGKOD portals.
 * Include with:
 *   <script src="/sdn/public/js/session-guard.js"
 *           data-portal="patient|staff|admin"
 *           data-login="/sdn/pages/..."
 *           data-timeout-mins="30"></script>
 */
(function (global) {
  'use strict';

  const scriptEl = document.currentScript || document.querySelector('script[data-portal][src*="session-guard.js"]');
  const portal = (scriptEl && scriptEl.getAttribute('data-portal')) || '';
  const loginUrl = (scriptEl && scriptEl.getAttribute('data-login')) || '/sdn/pages/patient-login.php';
  const timeoutMins = Math.max(5, parseInt((scriptEl && scriptEl.getAttribute('data-timeout-mins')) || '30', 10) || 30);
  if (!portal) return;

  const ENDPOINT = '/sdn/api/auto-logout.php';
  let isInternalNavigation = false;
  let internalNavTimer = null;
  let closeBeaconSent = false;

  function markInternalNavigation(durationMs) {
    isInternalNavigation = true;
    if (internalNavTimer) clearTimeout(internalNavTimer);
    internalNavTimer = setTimeout(function () {
      isInternalNavigation = false;
      internalNavTimer = null;
    }, Math.max(500, Number(durationMs) || 1500));
  }
  global.markInternalNavigation = markInternalNavigation;

  function sendLogoutBeacon(mode) {
    const body = 'portal=' + encodeURIComponent(portal) + '&mode=' + encodeURIComponent(mode || 'close');
    try {
      if (navigator && typeof navigator.sendBeacon === 'function') {
        const blob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
        if (navigator.sendBeacon(ENDPOINT, blob)) {
          return;
        }
      }
    } catch (_) { /* fallback below */ }

    try {
      fetch(ENDPOINT, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
      }).catch(function () {});
    } catch (_) {}
  }

  // Guard 1: Same-origin internal link clicks (exclude external links, new tabs, downloads, hash-only)
  document.addEventListener('click', function (e) {
    const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!link) return;
    if (link.hasAttribute('download')) {
      markInternalNavigation(1500);
      return;
    }
    const target = (link.getAttribute('target') || '').trim().toLowerCase();
    if (target && target !== '_self') return;
    const href = (link.getAttribute('href') || '').trim();
    if (!href || href.startsWith('#') || /^javascript:/i.test(href) || /^mailto:|^tel:/i.test(href)) return;
    try {
      const dest = new URL(link.href, window.location.origin);
      if (dest.origin === window.location.origin) {
        markInternalNavigation(1500);
      }
    } catch (_) {}
  }, true);

  // Guard 2: Form submissions
  document.addEventListener('submit', function () {
    markInternalNavigation(1500);
  }, true);

  // Guard 3: Keyboard refresh shortcuts (F5, Ctrl+R, Cmd+R)
  document.addEventListener('keydown', function (e) {
    const key = (e.key || '').toLowerCase();
    if (e.key === 'F5' || ((e.ctrlKey || e.metaKey) && key === 'r')) {
      markInternalNavigation(1500);
    }
  }, true);

  // Guard 4: Print dialogs & popup print windows must never log the user out
  if (typeof global.print === 'function') {
    const origPrint = global.print.bind(global);
    global.print = function () {
      markInternalNavigation(2000);
      return origPrint();
    };
  }
  if (typeof global.open === 'function') {
    const origOpen = global.open.bind(global);
    global.open = function () {
      markInternalNavigation(1500);
      return origOpen.apply(global, arguments);
    };
  }
  global.addEventListener('beforeprint', function () {
    markInternalNavigation(2000);
  });

  // Tab / window close beacon (server applies a 3-second grace window so manual browser Reload stays logged in)
  function handleTabUnload() {
    if (isInternalNavigation || closeBeaconSent) return;
    closeBeaconSent = true;
    sendLogoutBeacon('close');
  }
  global.addEventListener('pagehide', handleTabUnload);
  global.addEventListener('beforeunload', handleTabUnload);
  global.addEventListener('pageshow', function (e) {
    closeBeaconSent = false;
    isInternalNavigation = false;
    if (e && e.persisted) {
      sendLogoutBeacon('cancel');
    }
  });

  // Lightweight inactivity auto-timeout guard (for shared hospital terminals)
  const idleLimitMs = timeoutMins * 60 * 1000;
  let lastActivityAt = Date.now();
  let lastThrottleAt = 0;
  let idleFired = false;

  function noteActivity() {
    const now = Date.now();
    if (now - lastThrottleAt < 5000) return;
    lastThrottleAt = now;
    lastActivityAt = now;
  }

  ['mousemove', 'keydown', 'mousedown', 'touchstart', 'scroll'].forEach(function (evt) {
    document.addEventListener(evt, noteActivity, { passive: true });
  });

  setInterval(function () {
    if (idleFired) return;
    if ((Date.now() - lastActivityAt) >= idleLimitMs) {
      idleFired = true;
      markInternalNavigation(3000);
      sendLogoutBeacon('timeout');
      const sep = loginUrl.includes('?') ? '&' : '?';
      window.location.href = loginUrl + sep + 'timeout=1';
    }
  }, 30000);
})(window);
