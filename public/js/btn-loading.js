/**
 * Unified button loading helper for MMWGH LINGKOD portals.
 * Usage: setButtonLoading(btn, true, 'Saving...') / setButtonLoading(btn, false)
 */
(function (global) {
  'use strict';

  const STYLE_ID = 'lingkod-btn-loading-style';
  const LOADING_CLASSES = ['lingkod-btn-loading', 'opacity-80', 'cursor-not-allowed', 'pointer-events-none'];

  function ensureStyles() {
    if (typeof document === 'undefined' || document.getElementById(STYLE_ID)) return;
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = [
      '@keyframes lingkodBtnSpin { to { transform: rotate(360deg); } }',
      '.lingkod-btn-loading { opacity: 0.8 !important; cursor: not-allowed !important; pointer-events: none !important; }',
      '.lingkod-btn-loading-inner { display: inline-flex; align-items: center; justify-content: center; gap: 7px; white-space: nowrap; }',
      '.lingkod-btn-spinner { width: 14px; height: 14px; flex-shrink: 0; animation: lingkodBtnSpin 0.75s linear infinite; }'
    ].join('\n');
    (document.head || document.documentElement).appendChild(style);
  }

  function escapeText(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  const SPINNER_SVG =
    '<svg class="lingkod-btn-spinner animate-spin h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
      '<circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"></circle>' +
      '<path fill="currentColor" opacity="0.9" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>' +
    '</svg>';

  function setButtonLoading(btn, isLoading, loadingText) {
    if (!btn || !(btn instanceof HTMLElement)) return;
    ensureStyles();

    if (isLoading) {
      if (btn.dataset.originalHtml === undefined) {
        btn.dataset.originalHtml = btn.innerHTML;
      }
      if (btn.dataset.originalMinWidth === undefined) {
        const rect = btn.getBoundingClientRect ? btn.getBoundingClientRect() : null;
        btn.dataset.originalMinWidth = btn.style.minWidth || '';
        if (rect && rect.width > 0) {
          btn.style.minWidth = Math.ceil(rect.width) + 'px';
        }
      }
      const label = (loadingText !== undefined && loadingText !== null && String(loadingText).trim() !== '')
        ? String(loadingText).trim()
        : 'Processing...';
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      LOADING_CLASSES.forEach(function (cls) { btn.classList.add(cls); });
      btn.innerHTML =
        '<span class="lingkod-btn-loading-inner inline-flex items-center justify-center gap-2">' +
          SPINNER_SVG +
          '<span>' + escapeText(label) + '</span>' +
        '</span>';
      return;
    }

    if (btn.dataset.originalHtml !== undefined) {
      btn.innerHTML = btn.dataset.originalHtml;
      delete btn.dataset.originalHtml;
    }
    if (btn.dataset.originalMinWidth !== undefined) {
      btn.style.minWidth = btn.dataset.originalMinWidth;
      delete btn.dataset.originalMinWidth;
    }
    btn.disabled = false;
    btn.removeAttribute('aria-busy');
    LOADING_CLASSES.forEach(function (cls) { btn.classList.remove(cls); });
  }

  global.setButtonLoading = setButtonLoading;
  global.LINGKOD_BTN_SPINNER_SVG = SPINNER_SVG;
})(window);
