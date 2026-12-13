(function () {
  'use strict';

  var BASE_PATH = '/absensi_sd/';
  var SW_URL = BASE_PATH + 'sw.js';
  var deferredPrompt = null;

  function isStandaloneMode() {
    try {
      return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
        window.navigator.standalone === true ||
        document.referrer.indexOf('android-app://') === 0;
    } catch (e) {
      return false;
    }
  }

  function isIosSafari() {
    try {
      var ua = window.navigator.userAgent || '';
      var isIos = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      var isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
      return isIos && isSafari;
    } catch (e) {
      return false;
    }
  }

  function showButtons(show) {
    document.querySelectorAll('[data-pwa-install]').forEach(function (btn) {
      btn.hidden = !show;
      if (show) {
        btn.style.removeProperty('display');
      } else {
        btn.style.display = 'none';
      }
    });
  }

  function showInfo(msg, kind) {
    if (typeof window.showAppToast === 'function') {
      window.showAppToast(msg, kind === 'error' ? 'error' : 'success');
      return;
    }
    window.alert(msg);
  }

  function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;
    var proto = window.location.protocol;
    var host = window.location.hostname;
    if (proto !== 'https:' && host !== 'localhost' && host !== '127.0.0.1') return;

    window.addEventListener('load', function () {
      navigator.serviceWorker.register(SW_URL, { scope: BASE_PATH }).catch(function () {});
    });
  }

  function bindInstallButtons() {
    if (isStandaloneMode()) {
      showButtons(false);
      return;
    }

    if (isIosSafari()) {
      showButtons(true);
    }

    document.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-pwa-install]') : null;
      if (!btn) return;
      e.preventDefault();

      if (deferredPrompt) {
        deferredPrompt.prompt();
        deferredPrompt.userChoice.then(function (choice) {
          if (choice && choice.outcome === 'accepted') {
            showButtons(false);
            showInfo('Aplikasi SICIBU sedang dipasang ke perangkat Anda.');
          }
          deferredPrompt = null;
        }).catch(function () {
          deferredPrompt = null;
        });
        return;
      }

      if (isIosSafari()) {
        showInfo('Untuk memasang di iPhone/iPad: tekan tombol Bagikan (Share ↑) di Safari, lalu pilih "Tambahkan ke Layar Utama".');
      } else {
        showInfo('Buka menu browser (⋮) lalu pilih "Install Aplikasi / Tambahkan ke Layar Utama" untuk memasang SICIBU.');
      }
    });
  }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredPrompt = e;
    if (!isStandaloneMode()) {
      showButtons(true);
    }
  });

  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    showButtons(false);
    showInfo('Aplikasi SICIBU berhasil terpasang di perangkat Anda.');
  });

  registerServiceWorker();
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindInstallButtons);
  } else {
    bindInstallButtons();
  }
})();
