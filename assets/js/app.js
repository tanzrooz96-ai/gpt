/* هسته‌ی فرانت: fetch با CSRF، توست، مودالِ سازگار با دکمه‌ی بازگشت، وضعیت آفلاین */
(function () {
  'use strict';

  var meta = function (name) {
    var el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.getAttribute('content') : '';
  };
  var BASE = meta('base-url') || '';
  var CSRF = meta('csrf-token') || '';

  /* ---------- fetch با CSRF (توکن از سشن سرور، نه storage) ---------- */
  function api(path, options) {
    options = options || {};
    var headers = Object.assign(
      { 'X-CSRF-Token': CSRF, 'Accept': 'application/json' },
      options.headers || {}
    );
    if (options.json !== undefined) {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(options.json);
      if (!options.method) options.method = 'POST';
    }
    return fetch(BASE + path, {
      method: options.method || 'GET',
      headers: headers,
      body: options.body,
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().catch(function () {
        throw new Error('پاسخ نامعتبر از سرور');
      }).then(function (data) {
        if (!res.ok || data.ok === false) {
          var err = new Error(data.message || 'خطا در ارتباط با سرور');
          err.data = data;
          err.status = res.status;
          throw err;
        }
        return data;
      });
    });
  }

  /* ---------- توست ---------- */
  function toast(msg, kind) {
    var root = document.getElementById('toast-root');
    if (!root) return;
    var el = document.createElement('div');
    el.className = 'toast' + (kind ? ' ' + kind : '');
    el.textContent = msg;
    root.appendChild(el);
    setTimeout(function () {
      el.style.opacity = '0';
      el.style.transition = 'opacity .3s';
      setTimeout(function () { el.remove(); }, 320);
    }, 2600);
  }

  /* ---------- مودال + مدیریت History API ----------
     هر مودالِ باز یک state در تاریخچه می‌گذارد تا دکمه‌ی بازگشتِ
     گوشی/مرورگر به‌جای بستن سایت، فقط مودال را ببندد. */
  var modalStack = [];

  function openModal(contentEl, opts) {
    opts = opts || {};
    var backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    var box = document.createElement('div');
    box.className = 'modal';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    if (typeof contentEl === 'string') box.innerHTML = contentEl;
    else box.appendChild(contentEl);
    backdrop.appendChild(box);
    document.getElementById('modal-root').appendChild(backdrop);

    var entry = { el: backdrop, onClose: opts.onClose || null };
    modalStack.push(entry);
    history.pushState({ modal: modalStack.length }, '');

    backdrop.addEventListener('click', function (e) {
      if (e.target === backdrop && opts.dismissible !== false) history.back();
    });
    var focusable = box.querySelector('input, select, textarea, button');
    if (focusable && opts.autofocus !== false) setTimeout(function () { focusable.focus(); }, 60);
    return {
      close: function () { if (modalStack.indexOf(entry) !== -1) history.back(); },
      el: box
    };
  }

  function closeTopModal() {
    var entry = modalStack.pop();
    if (!entry) return false;
    entry.el.remove();
    if (entry.onClose) entry.onClose();
    return true;
  }

  window.addEventListener('popstate', function (e) {
    // اگر مودالی باز است، back فقط همان را می‌بندد؛
    // وگرنه اگر صفحه هندلر مرحله دارد (مثل ویزارد فاکتور)، به او واگذار می‌شود
    if (closeTopModal()) return;
    if (typeof window.AppPop === 'function') window.AppPop(e);
  });

  /* ---------- confirm سفارشی (سازگار با back) ---------- */
  function confirmDialog(message, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var wrap = document.createElement('div');
      wrap.innerHTML =
        '<h3>' + (opts.title || 'تایید') + '</h3>' +
        '<p style="font-size:.9rem;color:var(--text-dim)">' + message + '</p>' +
        '<div class="modal-actions">' +
        '<button class="btn btn-ghost" data-no>' + (opts.noText || 'انصراف') + '</button>' +
        '<button class="btn ' + (opts.danger ? 'btn-danger' : 'btn-primary') + '" data-yes>' + (opts.yesText || 'تایید') + '</button>' +
        '</div>';
      var answered = false;
      var m = openModal(wrap, {
        onClose: function () { if (!answered) resolve(false); }
      });
      wrap.querySelector('[data-no]').addEventListener('click', function () {
        answered = true; resolve(false); m.close();
      });
      wrap.querySelector('[data-yes]').addEventListener('click', function () {
        answered = true; resolve(true); m.close();
      });
    });
  }

  /* لینک‌های data-confirm */
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-confirm]');
    if (!a) return;
    e.preventDefault();
    confirmDialog(a.getAttribute('data-confirm')).then(function (yes) {
      if (yes) window.location.href = a.href;
    });
  });

  /* ---------- وضعیت آنلاین/آفلاین ---------- */
  function refreshOnline() {
    var b = document.getElementById('offline-badge');
    if (b) b.hidden = navigator.onLine;
    if (navigator.onLine && window.OfflineQueue) window.OfflineQueue.sync();
  }
  window.addEventListener('online', refreshOnline);
  window.addEventListener('offline', refreshOnline);
  document.addEventListener('DOMContentLoaded', refreshOnline);

  /* ---------- تم روز/شب (سوییچ دستی، ذخیره در دستگاه) ---------- */
  function applyThemeColor() {
    var m = document.querySelector('meta[name="theme-color"]');
    if (m) {
      m.setAttribute('content',
        document.documentElement.getAttribute('data-theme') === 'light' ? '#EDF0F6' : '#0B1220');
    }
  }
  function toggleTheme() {
    var root = document.documentElement;
    var light = root.getAttribute('data-theme') !== 'light';
    if (light) root.setAttribute('data-theme', 'light');
    else root.removeAttribute('data-theme');
    try { localStorage.setItem('pakhsh_theme', light ? 'light' : 'dark'); } catch (e) {}
    applyThemeColor();
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-theme-toggle]')) toggleTheme();
  });
  document.addEventListener('DOMContentLoaded', applyThemeColor);

  /* ---------- Service Worker ---------- */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(BASE + '/sw.js').catch(function () {});
    });
  }

  /* ---------- ورودی‌های عددی مبلغ: جداکننده هزارگان + ارقام فارسی ---------- */
  function attachMoneyInput(input) {
    input.setAttribute('inputmode', 'numeric');
    input.addEventListener('input', function () {
      var raw = window.Jalali.enDigits(input.value).replace(/[^\d]/g, '');
      input.dataset.raw = raw;
      input.value = raw ? Number(raw).toLocaleString('en-US').replace(/,/g, '٬') : '';
    });
  }
  function moneyValue(input) {
    return Number(input.dataset.raw || window.Jalali.enDigits(input.value).replace(/[^\d]/g, '') || 0);
  }
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input[data-money]').forEach(attachMoneyInput);
  });

  /* ---------- تبدیل خودکار تاریخ‌های سرور به شمسی ---------- */
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-jdate]').forEach(function (el) {
      el.textContent = window.Jalali.jshort(el.getAttribute('data-jdate'));
    });
    document.querySelectorAll('[data-jfull]').forEach(function (el) {
      el.textContent = window.Jalali.jfull(el.getAttribute('data-jfull'));
    });
  });

  window.App = {
    api: api,
    toast: toast,
    openModal: openModal,
    confirm: confirmDialog,
    attachMoneyInput: attachMoneyInput,
    moneyValue: moneyValue,
    BASE: BASE
  };
})();
