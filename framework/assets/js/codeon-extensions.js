/**
 * CodeOn Extensions tab — the toolbar's Refresh button.
 *
 * Forces a server-side catalog refresh by loading the button's
 * nonce-signed data-refresh-url. The install controls have their own script,
 * codeon-extensions-install.js, which WordPress.org builds leave out.
 *
 * Vanilla JS — no jQuery dependency.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.codeon-extensions-refresh').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.dataset.refreshUrl) {
          window.location.assign(btn.dataset.refreshUrl);
        }
      });
    });
  });
})();
