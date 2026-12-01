/* Clears search fields on load so the browser does not restore a previous query. */
(function () {
  var SELECTOR = 'input[type="search"], input[data-no-retain]';

  function arm(el) {
    if (!el || el.dataset.noRetainReady === '1') return;
    el.dataset.noRetainReady = '1';
    el.setAttribute('autocomplete', 'off');
    el.setAttribute('autocorrect', 'off');
    el.setAttribute('autocapitalize', 'none');
    el.setAttribute('spellcheck', 'false');
    el.setAttribute('data-lpignore', 'true');
    el.setAttribute('data-1p-ignore', 'true');
    el.removeAttribute('name');
    if (!el.hasAttribute('readonly')) el.setAttribute('readonly', 'readonly');
    el.addEventListener('focus', function () {
      el.removeAttribute('readonly');
    });
    el.addEventListener('keydown', function () {
      el.dataset.userEdited = '1';
    });
  }

  function clearUntouched(el) {
    arm(el);
    if (el.dataset.userEdited === '1') return;
    if (!el.value) return;
    el.value = '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function sweep() {
    document.querySelectorAll(SELECTOR).forEach(clearUntouched);
  }

  function boot() {
    sweep();
    window.setTimeout(sweep, 50);
    window.setTimeout(sweep, 500);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  window.addEventListener('pageshow', function () {
    document.querySelectorAll(SELECTOR).forEach(function (el) {
      delete el.dataset.userEdited;
    });
    sweep();
  });
})();
