/**
 * public/js/date-input-mobile.js
 * Enhances <input type="date"> fields with a mobile mm/dd/yyyy placeholder
 * and a right-edge calendar picker button without blocking direct keyboard typing.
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

  function syncDateState(input, opts) {
    if (!input) return;
    const hasBadInput = Boolean(input.validity && input.validity.badInput);
    const isEmpty = !input.value && !hasBadInput;
    const isFocused = (opts && typeof opts.focused === 'boolean')
      ? opts.focused
      : (document.activeElement === input);
    const emptyVal = isEmpty ? 'true' : 'false';
    const focusVal = isFocused ? 'true' : 'false';

    input.setAttribute('data-empty', emptyVal);
    input.setAttribute('data-focused', focusVal);
    const wrap = input.parentElement;
    if (wrap && wrap.classList && wrap.classList.contains('lk-date-wrap')) {
      wrap.setAttribute('data-empty', emptyVal);
      wrap.setAttribute('data-focused', focusVal);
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

    const supportsShowPicker = typeof input.showPicker === 'function';
    const ico = document.createElement('button');
    ico.type = 'button';
    ico.className = 'lk-date-ico' + (supportsShowPicker ? '' : ' is-passthrough');
    ico.tabIndex = -1;
    ico.setAttribute('aria-label', 'Open calendar picker');
    ico.innerHTML = CALENDAR_SVG;
    wrap.appendChild(ico);

    // Trigger native calendar picker ONLY when the right-edge calendar icon button is clicked
    ico.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (input.disabled || input.readOnly) return;
      if (typeof input.showPicker === 'function') {
        try {
          input.showPicker();
          return;
        } catch (_) {}
      }
      input.focus();
    });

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

    input.addEventListener('focus', () => syncDateState(input, { focused: true }));
    input.addEventListener('keydown', () => syncDateState(input, { focused: true }));
    input.addEventListener('input', () => syncDateState(input));
    input.addEventListener('change', () => syncDateState(input));
    input.addEventListener('blur', () => syncDateState(input, { focused: false }));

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
          form.querySelectorAll('input[type="date"]').forEach((el) => syncDateState(el));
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
