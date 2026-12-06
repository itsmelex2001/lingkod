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
  const isFreshLogin = Boolean(scriptEl && scriptEl.getAttribute('data-fresh-login') === '1');
  if (!portal) return;

  const ENDPOINT = '/sdn/api/auto-logout.php';
  const CLOSE_STORAGE_KEY = 'lingkod_close_beacon_' + portal;
  const TAB_ALIVE_KEY = 'lingkod_tab_alive_' + portal;
  const pageLoadedAt = Math.floor(Date.now() / 1000);
  let isInternalNavigation = false;
  let internalNavTimer = null;
  let closeBeaconSent = false;

  function getNavigationType() {
    try {
      const navEntries = performance && performance.getEntriesByType ? performance.getEntriesByType('navigation') : [];
      if (navEntries && navEntries[0] && navEntries[0].type) {
        return String(navEntries[0].type);
      }
      if (performance && performance.navigation) {
        if (performance.navigation.type === 1) return 'reload';
        if (performance.navigation.type === 2) return 'back_forward';
      }
    } catch (_) {}
    return 'navigate';
  }

  function hasSameOriginReferrer() {
    if (!document.referrer) return false;
    try {
      return new URL(document.referrer).origin === window.location.origin;
    } catch (_) {
      return false;
    }
  }

  function markInternalNavigation(durationMs) {
    isInternalNavigation = true;
    if (internalNavTimer) clearTimeout(internalNavTimer);
    internalNavTimer = setTimeout(function () {
      isInternalNavigation = false;
      internalNavTimer = null;
    }, Math.max(1000, Number(durationMs) || 10000));
  }
  global.markInternalNavigation = markInternalNavigation;

  function isLogoutUrl(urlStr) {
    return /logout\.php/i.test(String(urlStr || ''));
  }

  function resolveElementNode(el) {
    if (!el) return null;
    return el.nodeType === 3 ? el.parentElement : el;
  }

  function isInternalLinkEl(el) {
    const node = resolveElementNode(el);
    if (!node || !node.closest) return false;
    const link = node.closest('a[href]');
    if (!link) return false;
    if (link.hasAttribute('download')) return true;
    const target = (link.getAttribute('target') || '').trim().toLowerCase();
    if (target && target !== '_self') return false;
    const href = (link.getAttribute('href') || '').trim();
    if (!href || href.startsWith('#') || /^javascript:/i.test(href) || /^mailto:|^tel:/i.test(href)) return false;
    if (isLogoutUrl(href)) return false;
    try {
      const dest = new URL(link.href, window.location.origin);
      return dest.origin === window.location.origin;
    } catch (_) {
      return false;
    }
  }

  function resetNavigationFlags() {
    isInternalNavigation = false;
    closeBeaconSent = false;
    if (internalNavTimer) {
      clearTimeout(internalNavTimer);
      internalNavTimer = null;
    }
  }

  document.addEventListener('DOMContentLoaded', resetNavigationFlags);

  function isInternalNavButtonEl(el) {
    const node = resolveElementNode(el);
    if (!node || !node.closest) return false;
    const btn = node.closest('button, [role="button"], [onclick]');
    if (!btn) return false;
    const onclickAttr = String(btn.getAttribute('onclick') || '');
    if (onclickAttr && !isLogoutUrl(onclickAttr) && /(?:window\.)?location(?:\.href|\.assign|\.replace)?\s*[=(]|history\.(?:back|forward|go)\s*\(|patient-book-appointment|patient-dashboard|schedules\.php|staff-dashboard|admin-dashboard/i.test(onclickAttr)) {
      return true;
    }
    const dataHref = String(btn.getAttribute('data-href') || btn.getAttribute('data-nav') || '');
    if (dataHref && !isLogoutUrl(dataHref)) return true;
    return false;
  }

  function sendLogoutBeacon(mode) {
    const effectiveMode = mode || 'close';
    const body = 'action=auto_logout'
      + '&portal=' + encodeURIComponent(portal)
      + '&mode=' + encodeURIComponent(effectiveMode)
      + '&page_ts=' + encodeURIComponent(String(pageLoadedAt));

    if (effectiveMode === 'cancel') {
      try {
        if (navigator && typeof navigator.sendBeacon === 'function') {
          const cancelBlob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
          if (navigator.sendBeacon(ENDPOINT, cancelBlob)) return;
        }
      } catch (_) {}
      try {
        fetch(ENDPOINT, {
          method: 'POST',
          credentials: 'include',
          keepalive: true,
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body
        }).catch(function () {});
      } catch (_) {}
      return;
    }

    // Fire BOTH sendBeacon and keepalive fetch so the session cookie reaches PHP before tab termination
    try {
      if (navigator && typeof navigator.sendBeacon === 'function') {
        const blob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
        navigator.sendBeacon(ENDPOINT, blob);
      }
    } catch (_) {}

    try {
      fetch(ENDPOINT, {
        method: 'POST',
        credentials: 'include',
        keepalive: true,
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
      }).catch(function () {});
    } catch (_) {}
  }

  // Tab-lifetime guard for patient portal:
  // - Reloads (toolbar button, F5, Ctrl+R) and same-tab internal navigation keep sessionStorage intact -> stay logged in.
  // - Closing the tab and reopening in a new tab (empty sessionStorage) or Ctrl+Shift+T (stale close marker) -> immediate logout.
  if (portal === 'patient') {
    const navType = getNavigationType();
    let hasTabAlive = false;
    let hasCloseMarker = false;
    try {
      hasTabAlive = sessionStorage.getItem(TAB_ALIVE_KEY) === '1';
      hasCloseMarker = Boolean(sessionStorage.getItem(CLOSE_STORAGE_KEY));
    } catch (_) {}

    if (isFreshLogin || navType === 'reload') {
      try {
        sessionStorage.setItem(TAB_ALIVE_KEY, '1');
        sessionStorage.removeItem(CLOSE_STORAGE_KEY);
      } catch (_) {}
      if (navType === 'reload') {
        sendLogoutBeacon('cancel');
      }
    } else if (hasCloseMarker || (!hasTabAlive && !hasSameOriginReferrer())) {
      try {
        if (document.documentElement) document.documentElement.style.visibility = 'hidden';
        sessionStorage.removeItem(CLOSE_STORAGE_KEY);
        sessionStorage.removeItem(TAB_ALIVE_KEY);
      } catch (_) {}
      markInternalNavigation(5000);
      sendLogoutBeacon('immediate');
      window.location.replace(loginUrl);
      return;
    } else {
      try {
        sessionStorage.setItem(TAB_ALIVE_KEY, '1');
        sessionStorage.removeItem(CLOSE_STORAGE_KEY);
      } catch (_) {}
    }
  }

  // Guard 1: Same-origin internal link clicks & navigation buttons (exclude external links, new tabs, logout)
  document.addEventListener('click', function (e) {
    if (isInternalLinkEl(e.target) || isInternalNavButtonEl(e.target)) {
      markInternalNavigation(10000);
    }
  }, true);

  // Guard 2: Non-AJAX full-page form submissions (ignore forms handled via fetch/preventDefault)
  document.addEventListener('submit', function (e) {
    if (!e || !e.defaultPrevented) {
      markInternalNavigation(10000);
    }
  }, false);

  // Guard 3: Browser Back / Forward navigation (popstate + Navigation API when supported)
  global.addEventListener('popstate', function () {
    markInternalNavigation(10000);
  });
  if (global.navigation && typeof global.navigation.addEventListener === 'function') {
    try {
      global.navigation.addEventListener('navigate', function (e) {
        const destUrl = e && e.destination && e.destination.url ? String(e.destination.url) : '';
        if (!destUrl || isLogoutUrl(destUrl)) return;
        try {
          const dest = new URL(destUrl, window.location.origin);
          if (dest.origin === window.location.origin) {
            markInternalNavigation(10000);
          }
        } catch (_) {}
      });
    } catch (_) {}
  }

  // Guard 4: Keyboard refresh, browser Back/Forward shortcuts, and Enter on internal links
  document.addEventListener('keydown', function (e) {
    const key = (e.key || '').toLowerCase();
    if (
      e.key === 'F5'
      || ((e.ctrlKey || e.metaKey) && key === 'r')
      || (e.altKey && (e.key === 'ArrowLeft' || e.key === 'ArrowRight'))
      || (e.key === 'Enter' && (isInternalLinkEl(e.target) || isInternalNavButtonEl(e.target)))
    ) {
      markInternalNavigation(10000);
    }
  }, true);

  // Guard 5: Print dialogs & popup print windows must never log the user out
  if (typeof global.print === 'function') {
    const origPrint = global.print.bind(global);
    global.print = function () {
      markInternalNavigation(3000);
      return origPrint();
    };
  }
  if (typeof global.open === 'function') {
    const origOpen = global.open.bind(global);
    global.open = function () {
      markInternalNavigation(2000);
      return origOpen.apply(global, arguments);
    };
  }
  global.addEventListener('beforeprint', function () {
    markInternalNavigation(3000);
  });

  // Tab / window close auto-logout (fires immediately when !isInternalNavigation)
  function handleTabUnload(e) {
    if (e && e.persisted) return;
    if (isInternalNavigation || closeBeaconSent) return;
    closeBeaconSent = true;
    try { sessionStorage.setItem(CLOSE_STORAGE_KEY, String(Date.now())); } catch (_) {}
    sendLogoutBeacon('close');
  }
  global.addEventListener('pagehide', handleTabUnload);
  global.addEventListener('beforeunload', handleTabUnload);
  global.addEventListener('pageshow', function (e) {
    resetNavigationFlags();
    const navType = getNavigationType();
    let hadPendingClose = false;
    try {
      if (sessionStorage.getItem(CLOSE_STORAGE_KEY)) {
        hadPendingClose = true;
        sessionStorage.removeItem(CLOSE_STORAGE_KEY);
      }
    } catch (_) {}
    if ((e && e.persisted) || hadPendingClose || navType === 'reload' || navType === 'back_forward') {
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
