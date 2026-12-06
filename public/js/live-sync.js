/**
 * Shared 5-second non-flickering live-sync engine for MMWGH LINGKOD portals.
 * - Pauses automatically while document.hidden === true; syncs immediately on tab return.
 * - Stops cleanly on 401/403 (expired session) without console errors.
 * - Never interferes with session-guard.js tab-close auto-logout or isInternalNavigation.
 */
(function (global) {
  'use strict';

  function fnv1a(str) {
    let h = 0x811c9dc5;
    for (let i = 0; i < str.length; i++) {
      h ^= str.charCodeAt(i);
      h = Math.imul(h, 0x01000193);
    }
    return (h >>> 0).toString(36);
  }

  function signature(value) {
    try {
      const s = typeof value === 'string' ? value : JSON.stringify(value);
      return s ? (s.length + ':' + fnv1a(s)) : '0:0';
    } catch (_) {
      return '';
    }
  }

  function isEditingForm(root) {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return false;
    if (root) {
      const container = typeof root === 'string' ? document.querySelector(root) : root;
      if (!container || !container.contains(el)) return false;
    }
    if (el.isContentEditable) return true;
    const tag = (el.tagName || '').toUpperCase();
    if (tag === 'TEXTAREA' || tag === 'SELECT') return true;
    if (tag === 'INPUT') {
      const type = String(el.type || 'text').toLowerCase();
      return !['button', 'submit', 'reset', 'checkbox', 'radio', 'file', 'hidden'].includes(type);
    }
    return false;
  }

  function hasOpenElement(selector) {
    if (!selector) return false;
    try {
      const nodes = document.querySelectorAll(selector);
      for (let i = 0; i < nodes.length; i++) {
        const n = nodes[i];
        if (!n || n.hidden) continue;
        const st = window.getComputedStyle ? window.getComputedStyle(n) : null;
        if (st && (st.display === 'none' || st.visibility === 'hidden')) continue;
        return true;
      }
    } catch (_) {}
    return false;
  }

  function createPoller(options) {
    const intervalMs = Math.max(2000, Number(options && options.intervalMs) || 5000);
    const onTick = options && options.onTick;
    let timerId = null;
    let inFlight = false;
    let stopped = false;

    const ctrl = {
      stop: function () {
        stopped = true;
        if (timerId !== null) {
          clearInterval(timerId);
          timerId = null;
        }
        document.removeEventListener('visibilitychange', onVisibilityChange);
      },
      isStopped: function () {
        return stopped;
      }
    };

    async function runOnce() {
      if (stopped || inFlight || document.hidden) return;
      if (typeof onTick !== 'function') return;
      inFlight = true;
      try {
        await onTick(ctrl);
      } catch (_) {
        // Silent on transient network hiccups; next tick will retry
      } finally {
        inFlight = false;
      }
    }

    function onVisibilityChange() {
      if (!document.hidden && !stopped) {
        runOnce();
      }
    }

    return {
      start: function () {
        if (stopped || timerId !== null) return;
        timerId = setInterval(runOnce, intervalMs);
        document.addEventListener('visibilitychange', onVisibilityChange);
      },
      stop: function () {
        ctrl.stop();
        document.removeEventListener('visibilitychange', onVisibilityChange);
      },
      triggerNow: runOnce
    };
  }

  global.LingkodLiveSync = {
    createPoller: createPoller,
    signature: signature,
    isEditingForm: isEditingForm,
    hasOpenElement: hasOpenElement
  };
})(window);
