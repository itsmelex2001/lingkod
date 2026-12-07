/**
 * public/js/date-input-mobile.js
 * Enhances all <input type="date"> fields with a clean mm/dd/yyyy format hint
 * and right-aligned calendar icon so mobile browsers (iOS Safari, Android Chrome/Brave)
 * never render empty date inputs as blank white boxes.
 */
(function () {
  'use strict';

  const CALENDAR_SVG =
    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>' +
      '<line x1="16" y1="2" x2="16" y2="6"></line>' +
      '<line x1="8" y1="2" x2="8" y2="6"></line>' +
      '<line x1="3" y1="10" x2="21" y2="10"></line>' +
    '</svg>';

  const nativeValueDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

  function isCompactDateInput(input) {
    if (input.classList.contains('records-date-input') || input.classList.contains('agov-date')) {
      return true;
    }
    return Boolean(input.closest('.date-filter-field, .records-date-range, .agov-toolbar, .agov-filters'));
  }

  function syncDateState(input) {
    if (!input) return;
    const isEmpty = !input.value;
    const val = isEmpty ? 'true' : 'false';
    input.setAttribute('data-empty', val);
    const wrap = input.parentElement;
    if (wrap && wrap.classList && wrap.classList.contains('lk-date-wrap')) {
      wrap.setAttribute('data-empty', val);
    }
  }

  function enhanceDateInput(input) {
    if (!input || input.tagName !== 'INPUT' || input.type !== 'date') return;
    if (input.dataset.lkDateEnhanced === '1') {
      syncDateState(input);
      return;
    }
    if (!input.parentNode) return;

    input.dataset.lkDateEnhanced = '1';

    const wrap = document.createElement('span');
    wrap.className = 'lk-date-wrap' + (isCompactDateInput(input) ? ' is-compact' : '');
    if (input.style.width) {
      wrap.style.width = input.style.width;
      input.style.width = '100%';
    }

    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    const ph = document.createElement('span');
    ph.className = 'lk-date-ph';
    ph.setAttribute('aria-hidden', 'true');
    ph.textContent = input.getAttribute('data-placeholder') || input.getAttribute('placeholder') || 'mm/dd/yyyy';
    wrap.appendChild(ph);

    const ico = document.createElement('span');
    ico.className = 'lk-date-ico';
    ico.setAttribute('aria-hidden', 'true');
    ico.innerHTML = CALENDAR_SVG;
    wrap.appendChild(ico);

    // Sync immediately whenever JS assigns input.value programmatically
    if (nativeValueDesc && nativeValueDesc.get && nativeValueDesc.set) {
      try {
        Object.defineProperty(input, 'value', {
          configurable: true,
          get() {
            return nativeValueDesc.get.call(this);
          },
          set(v) {
            nativeValueDesc.set.call(this, v);
            syncDateState(this);
          }
        });
      } catch (_) {}
    }

    ['input', 'change', 'blur', 'focus'].forEach((ev) => {
      input.addEventListener(ev, () => syncDateState(input));
    });

    input.addEventListener('click', (e) => {
      if (e.target !== input || input.disabled || input.readOnly) return;
      if (typeof input.showPicker === 'function') {
        try { input.showPicker(); } catch (_) {}
      }
    });

    syncDateState(input);
  }

  function enhanceAll(root) {
    const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
    scope.querySelectorAll('input[type="date"]').forEach(enhanceDateInput);
  }

  function init() {
    enhanceAll(document);

    // Refresh date inputs after any form.reset()
    document.addEventListener('reset', (e) => {
      const form = e.target;
      setTimeout(() => {
        if (form && typeof form.querySelectorAll === 'function') {
          form.querySelectorAll('input[type="date"]').forEach(syncDateState);
        }
      }, 0);
    }, true);

    // Auto-enhance dynamically injected date inputs (modals, views)
    if (typeof MutationObserver === 'function' && document.body) {
      const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
          for (const node of m.addedNodes) {
            if (!node || node.nodeType !== 1) continue;
            if (node.tagName === 'INPUT' && node.type === 'date') {
              enhanceDateInput(node);
            } else if (node.querySelectorAll) {
              node.querySelectorAll('input[type="date"]').forEach(enhanceDateInput);
            }
          }
        }
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  window.syncLingkodDateInputs = () => enhanceAll(document);
})();
