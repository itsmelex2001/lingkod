/**
 * Unified custom dialogs & toast helper for MMWGH LINGKOD.
 * Replaces native window.confirm(), window.prompt(), and window.alert().
 *
 * Exports:
 *   window.showConfirmDialog({ title, message, confirmText, cancelText, variant }) -> Promise<boolean>
 *   window.showPromptDialog({ title, message, placeholder, defaultValue, confirmText, cancelText }) -> Promise<string|null>
 *   window.showLingkodToast(message, type = 'success')
 *   window.showToast (defined if page does not already register one)
 */
(function (global) {
  'use strict';

  const STYLE_ID = 'lingkod-dialogs-style';
  const TOAST_STACK_ID = 'lingkod-toast-stack';

  function ensureStyles() {
    if (typeof document === 'undefined' || document.getElementById(STYLE_ID)) return;
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = [
      '.lk-dlg-backdrop{position:fixed;inset:0;z-index:100000;background:rgba(15,23,42,0.42);backdrop-filter:blur(1.5px);display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box;}',
      '.lk-dlg-card{background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;max-width:448px;width:100%;padding:20px;box-shadow:0 10px 25px -5px rgba(15,23,42,0.12),0 4px 10px -4px rgba(15,23,42,0.06);font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;box-sizing:border-box;color:#0f172a;}',
      '.lk-dlg-head{display:flex;align-items:flex-start;gap:12px;}',
      '.lk-dlg-icon{width:34px;height:34px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}',
      '.lk-dlg-icon.is-danger{background:#fff1f2;color:#e11d48;}',
      '.lk-dlg-icon.is-primary{background:#ecfdf5;color:#15803d;}',
      '.lk-dlg-body{flex:1;min-width:0;}',
      '.lk-dlg-title{margin:0;font-size:15px;font-weight:600;line-height:1.35;color:#0f172a;}',
      '.lk-dlg-msg{margin:6px 0 0;font-size:13px;line-height:1.55;color:#475569;word-break:break-word;}',
      '.lk-dlg-input{margin-top:12px;width:100%;height:36px;padding:0 11px;border-radius:8px;border:1px solid #cbd5e1;background:#ffffff;font-family:inherit;font-size:13px;color:#0f172a;box-sizing:border-box;outline:none;transition:border-color .14s ease;}',
      '.lk-dlg-input:focus{border-color:#15803d;box-shadow:0 0 0 2px rgba(21,128,61,0.12);}',
      '.lk-dlg-foot{display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:20px;padding-top:14px;border-top:1px solid #f1f5f9;}',
      '.lk-dlg-btn{height:36px;padding:0 14px;border-radius:8px;font-family:inherit;font-size:13px;font-weight:500;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;transition:background-color .14s ease,border-color .14s ease,color .14s ease;}',
      '.lk-dlg-btn-cancel{border:1px solid #e2e8f0;background:#ffffff;color:#334155;}',
      '.lk-dlg-btn-cancel:hover{background:#f8fafc;border-color:#cbd5e1;}',
      '.lk-dlg-btn-danger{border:1px solid #dc2626;background:#dc2626;color:#ffffff;padding:0 16px;}',
      '.lk-dlg-btn-danger:hover{background:#b91c1c;border-color:#b91c1c;}',
      '.lk-dlg-btn-primary{border:1px solid #15803d;background:#15803d;color:#ffffff;padding:0 16px;}',
      '.lk-dlg-btn-primary:hover{background:#166534;border-color:#166534;}',
      '.lk-toast-stack{position:fixed;top:16px;right:16px;z-index:110000;display:flex;flex-direction:column;gap:8px;max-width:384px;width:calc(100vw - 32px);pointer-events:none;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}',
      '.lk-toast{pointer-events:auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:9px;padding:10px 14px;box-shadow:0 6px 18px -4px rgba(15,23,42,0.12);display:flex;align-items:center;gap:10px;font-size:13px;line-height:1.4;color:#1e293b;opacity:1;transition:opacity .15s ease,transform .15s ease;}',
      '.lk-toast.is-hiding{opacity:0;transform:translateY(-4px);}',
      '.lk-toast-icon{flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;}',
      '.lk-toast-icon.is-success{color:#059669;}',
      '.lk-toast-icon.is-error{color:#e11d48;}',
      '.lk-toast-icon.is-warning{color:#d97706;}',
      '.lk-toast-icon.is-info{color:#0284c7;}',
      '.lk-toast-text{flex:1;min-width:0;word-break:break-word;}',
      '.lk-toast-close{border:0;background:transparent;color:#94a3b8;cursor:pointer;padding:2px;display:inline-flex;align-items:center;justify-content:center;border-radius:4px;}',
      '.lk-toast-close:hover{color:#334155;background:#f1f5f9;}'
    ].join('\n');
    (document.head || document.documentElement).appendChild(style);
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  const ICONS = {
    danger: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>',
    primary: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
    success: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="9 12 11.2 14.2 15.5 9.5"/></svg>',
    error: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
    warning: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    info: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
  };

  function showConfirmDialog(options) {
    ensureStyles();
    const opts = typeof options === 'string' ? { message: options } : (options || {});
    const variant = opts.variant === 'danger' ? 'danger' : 'primary';
    const title = opts.title || (variant === 'danger' ? 'Confirm Action' : 'Please Confirm');
    const message = opts.message || 'Are you sure you want to continue?';
    const confirmText = opts.confirmText || (variant === 'danger' ? 'Delete' : 'Confirm');
    const cancelText = opts.cancelText || 'Cancel';

    return new Promise(function (resolve) {
      const prevFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      const backdrop = document.createElement('div');
      backdrop.className = 'lk-dlg-backdrop';
      backdrop.setAttribute('role', 'presentation');
      backdrop.innerHTML =
        '<div class="lk-dlg-card" role="dialog" aria-modal="true" aria-labelledby="lkDlgTitle">' +
          '<div class="lk-dlg-head">' +
            '<span class="lk-dlg-icon ' + (variant === 'danger' ? 'is-danger' : 'is-primary') + '">' +
              (variant === 'danger' ? ICONS.danger : ICONS.primary) +
            '</span>' +
            '<div class="lk-dlg-body">' +
              '<h3 id="lkDlgTitle" class="lk-dlg-title">' + esc(title) + '</h3>' +
              '<p class="lk-dlg-msg">' + esc(message) + '</p>' +
            '</div>' +
          '</div>' +
          '<div class="lk-dlg-foot">' +
            '<button type="button" class="lk-dlg-btn lk-dlg-btn-cancel" data-lk-cancel>' + esc(cancelText) + '</button>' +
            '<button type="button" class="lk-dlg-btn ' + (variant === 'danger' ? 'lk-dlg-btn-danger' : 'lk-dlg-btn-primary') + '" data-lk-ok>' + esc(confirmText) + '</button>' +
          '</div>' +
        '</div>';

      let settled = false;
      function close(result) {
        if (settled) return;
        settled = true;
        document.removeEventListener('keydown', onKey);
        backdrop.remove();
        if (prevFocus && prevFocus.isConnected) {
          try { prevFocus.focus(); } catch (_) {}
        }
        resolve(result);
      }
      function onKey(e) {
        if (e.key === 'Escape') {
          e.preventDefault();
          close(false);
        }
      }

      backdrop.addEventListener('click', function (e) {
        if (e.target === backdrop) close(false);
      });
      backdrop.querySelector('[data-lk-cancel]').addEventListener('click', function () { close(false); });
      backdrop.querySelector('[data-lk-ok]').addEventListener('click', function () { close(true); });
      document.addEventListener('keydown', onKey);
      document.body.appendChild(backdrop);

      const focusTarget = variant === 'danger'
        ? backdrop.querySelector('[data-lk-cancel]')
        : backdrop.querySelector('[data-lk-ok]');
      if (focusTarget) focusTarget.focus();
    });
  }

  function showPromptDialog(options) {
    ensureStyles();
    const opts = typeof options === 'string' ? { message: options } : (options || {});
    const title = opts.title || 'Input Required';
    const message = opts.message || '';
    const placeholder = opts.placeholder || '';
    const defaultValue = opts.defaultValue != null ? String(opts.defaultValue) : '';
    const confirmText = opts.confirmText || 'Submit';
    const cancelText = opts.cancelText || 'Cancel';

    return new Promise(function (resolve) {
      const prevFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      const backdrop = document.createElement('div');
      backdrop.className = 'lk-dlg-backdrop';
      backdrop.setAttribute('role', 'presentation');
      backdrop.innerHTML =
        '<div class="lk-dlg-card" role="dialog" aria-modal="true" aria-labelledby="lkPromptTitle">' +
          '<div class="lk-dlg-head">' +
            '<span class="lk-dlg-icon is-primary">' + ICONS.primary + '</span>' +
            '<div class="lk-dlg-body">' +
              '<h3 id="lkPromptTitle" class="lk-dlg-title">' + esc(title) + '</h3>' +
              (message ? '<p class="lk-dlg-msg">' + esc(message) + '</p>' : '') +
              '<input type="text" class="lk-dlg-input" data-lk-input placeholder="' + esc(placeholder) + '" value="' + esc(defaultValue) + '">' +
            '</div>' +
          '</div>' +
          '<div class="lk-dlg-foot">' +
            '<button type="button" class="lk-dlg-btn lk-dlg-btn-cancel" data-lk-cancel>' + esc(cancelText) + '</button>' +
            '<button type="button" class="lk-dlg-btn lk-dlg-btn-primary" data-lk-ok>' + esc(confirmText) + '</button>' +
          '</div>' +
        '</div>';

      const inputEl = backdrop.querySelector('[data-lk-input]');
      let settled = false;
      function close(val) {
        if (settled) return;
        settled = true;
        document.removeEventListener('keydown', onKey);
        backdrop.remove();
        if (prevFocus && prevFocus.isConnected) {
          try { prevFocus.focus(); } catch (_) {}
        }
        resolve(val);
      }
      function onKey(e) {
        if (e.key === 'Escape') {
          e.preventDefault();
          close(null);
        } else if (e.key === 'Enter' && document.activeElement === inputEl) {
          e.preventDefault();
          close(inputEl.value);
        }
      }

      backdrop.addEventListener('click', function (e) {
        if (e.target === backdrop) close(null);
      });
      backdrop.querySelector('[data-lk-cancel]').addEventListener('click', function () { close(null); });
      backdrop.querySelector('[data-lk-ok]').addEventListener('click', function () { close(inputEl.value); });
      document.addEventListener('keydown', onKey);
      document.body.appendChild(backdrop);

      if (inputEl) {
        inputEl.focus();
        inputEl.select();
      }
    });
  }

  function showLingkodToast(message, type) {
    ensureStyles();
    const rawType = String(type || 'success').toLowerCase();
    const variant = (rawType === 'error' || rawType === 'danger')
      ? 'error'
      : (rawType === 'warning' || rawType === 'warn')
        ? 'warning'
        : (rawType === 'info' ? 'info' : 'success');

    let stack = document.getElementById(TOAST_STACK_ID);
    if (!stack) {
      stack = document.createElement('div');
      stack.id = TOAST_STACK_ID;
      stack.className = 'lk-toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    while (stack.children.length >= 3) {
      stack.firstElementChild.remove();
    }

    const toast = document.createElement('div');
    toast.className = 'lk-toast';
    toast.setAttribute('role', variant === 'error' ? 'alert' : 'status');
    toast.innerHTML =
      '<span class="lk-toast-icon is-' + variant + '">' + ICONS[variant] + '</span>' +
      '<span class="lk-toast-text">' + esc(message) + '</span>' +
      '<button type="button" class="lk-toast-close" aria-label="Dismiss notification">' +
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>' +
      '</button>';

    let timer = null;
    function dismiss() {
      if (timer) { clearTimeout(timer); timer = null; }
      if (!toast.parentNode) return;
      toast.classList.add('is-hiding');
      setTimeout(function () { if (toast.parentNode) toast.remove(); }, 160);
    }

    toast.querySelector('.lk-toast-close').addEventListener('click', dismiss);
    stack.appendChild(toast);
    timer = setTimeout(dismiss, 3500);
  }

  global.showConfirmDialog = showConfirmDialog;
  global.showPromptDialog = showPromptDialog;
  global.showLingkodToast = showLingkodToast;
  if (typeof global.showToast !== 'function') {
    global.showToast = function (message, type) {
      showLingkodToast(message, type || 'success');
    };
  }
})(window);
