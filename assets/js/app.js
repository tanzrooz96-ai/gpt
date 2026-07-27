/* =====================================================================
   هسته سمت کلاینت — ابزارهای مشترک همه صفحات.
   بدون هیچ کتابخانه خارجی؛ همه چیز سلف‌هاست.
   ===================================================================== */
'use strict';

const App = (() => {

  // -------------------------------------------------------------------
  // ارقام و پول
  // -------------------------------------------------------------------
  const FA = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];

  /** ۱۲۳۴ → ۱۲۳۴ (ارقام فارسی) */
  function fa(v) {
    return String(v).replace(/[0-9]/g, d => FA[+d]);
  }

  /** ارقام فارسی/عربی ورودی کاربر → لاتین */
  function en(v) {
    return String(v)
      .replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
      .replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
  }

  /** خواندن عدد از ورودی کاربر — جداکننده و ارقام فارسی را تحمل می‌کند */
  function num(v) {
    if (typeof v === 'number') return isFinite(v) ? v : 0;
    const s = en(v == null ? '' : v)
      .replace(/[٬,،\s‌]/g, '')
      .replace(/٫/g, '.');
    const n = parseFloat(s);
    return isFinite(n) ? n : 0;
  }

  /** ۱۲۵۰۰۰۰ → ۱٬۲۵۰٬۰۰۰ */
  function money(v) {
    const n = num(v);
    const neg = n < 0;
    const abs = Math.abs(n);
    const int = Math.round(abs);
    const s = String(int).replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
    return (neg ? '−' : '') + fa(s);
  }

  // -------------------------------------------------------------------
  // درخواست به سرور
  // -------------------------------------------------------------------
  function csrfToken() {
    const m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  function basePath() {
    const m = document.querySelector('meta[name="base-path"]');
    return m ? m.getAttribute('content') : '';
  }

  function url(path) {
    return basePath() + '/' + String(path).replace(/^\/+/, '');
  }

  /**
   * فراخوانی API. خطاها به‌صورت Error با پیام فارسی پرتاب می‌شوند.
   * توکن CSRF از تگ meta خوانده می‌شود (نه از localStorage/sessionStorage).
   */
  async function api(endpoint, data, opts = {}) {
    const isGet = data === undefined || data === null;
    const res = await fetch(endpoint, {
      method: isGet ? 'GET' : 'POST',
      credentials: 'same-origin',
      signal: opts.signal,
      headers: Object.assign({
        'Accept': 'application/json',
        'X-Requested-With': 'fetch'
      }, isGet ? {} : {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken()
      }),
      body: isGet ? undefined : JSON.stringify(data)
    });

    let payload = null;
    try { payload = await res.json(); } catch (e) { /* پاسخ JSON نبود */ }

    if (!res.ok || !payload || payload.ok === false) {
      const msg = (payload && payload.error) || 'ارتباط با سرور برقرار نشد.';
      const err = new Error(msg);
      err.status = res.status;
      err.payload = payload;
      throw err;
    }
    return payload;
  }

  // -------------------------------------------------------------------
  // توست
  // -------------------------------------------------------------------
  function toast(message, type = 'info', ms = 3600) {
    const host = document.getElementById('toastHost');
    if (!host) { return; }

    const el = document.createElement('div');
    el.className = 'toast ' + type;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.textContent = message;
    host.appendChild(el);

    const kill = () => {
      el.classList.add('leaving');
      setTimeout(() => el.remove(), 220);
    };
    const timer = setTimeout(kill, ms);
    el.addEventListener('click', () => { clearTimeout(timer); kill(); });
  }

  // -------------------------------------------------------------------
  // پشته لایه‌ها — دکمه بازگشت گوشی نباید سایت را ببندد
  // -------------------------------------------------------------------
  /**
   * هر لایه‌ای که «باز» می‌شود (مودال، مرحله فرم) یک ورودی در پشته و یک
   * ورودی در history می‌گذارد. با فشردن دکمه بازگشت، فقط لایه رویی بسته
   * می‌شود؛ وقتی پشته خالی شد، بازگشت طبیعیِ مرورگر انجام می‌شود.
   *
   * پشته دوطرفه است: لایه‌های بسته‌شده حذف نمی‌شوند بلکه فقط نشانگر عمق
   * عقب می‌رود، تا دکمه «جلو»ی مرورگر هم بتواند همان لایه را برگرداند.
   * بدون این کار، history و رابط کاربری از هم جدا می‌افتادند.
   */
  const layers = [];   // همه لایه‌ها به ترتیب عمق
  let depth = 0;       // عمق فعلی — همیشه با state.depth همگام است
  let exitArmed = false;

  /**
   * @param onClose   وقتی با بازگشت بسته می‌شود
   * @param onRestore وقتی با دکمه جلو دوباره باز می‌شود (اختیاری)
   */
  function pushOverlay(name, onClose, onRestore) {
    // شاخه جدید: هرچه جلوتر از عمق فعلی بوده بی‌اعتبار می‌شود
    layers.length = depth;
    layers.push({ name, onClose, onRestore });
    depth++;
    history.pushState({ overlay: name, depth: depth }, '');
  }

  /** بستن برنامه‌ای یک لایه (مثلاً با دکمه «بستن») */
  function popOverlay(name) {
    let idx = -1;
    for (let i = depth - 1; i >= 0; i--) {
      if (layers[i] && layers[i].name === name) { idx = i; break; }
    }
    if (idx === -1) { return; }
    // history.back باعث اجرای popstate و در نتیجه فراخوانی onClose می‌شود
    history.go(-(depth - idx));
  }

  window.addEventListener('popstate', (ev) => {
    const st = ev.state || {};
    const target = st.overlay ? st.depth : 0;

    // عقب: بستن لایه‌های بالاتر از مقصد
    while (depth > target) {
      depth--;
      const layer = layers[depth];
      if (layer && layer.onClose) {
        try { layer.onClose(); } catch (e) { /* بستن نباید صفحه را بشکند */ }
      }
    }

    // جلو: بازگرداندن لایه‌هایی که دوباره در مسیر قرار گرفته‌اند
    while (depth < target && depth < layers.length) {
      const layer = layers[depth];
      depth++;
      if (layer && layer.onRestore) {
        try { layer.onRestore(); } catch (e) { /* بازگرداندن نباید صفحه را بشکند */ }
      }
    }
  });

  /**
   * محافظ خروج — روی صفحه اول (وقتی جای دیگری برای برگشتن نیست)
   * بازگشت اول فقط هشدار می‌دهد، بازگشت دوم واقعاً خارج می‌شود.
   */
  function guardExit() {
    // اگر جای دیگری برای برگشتن هست، بازگشت طبیعی مرورگر درست کار می‌کند
    if (history.length > 1 && document.referrer) { return; }

    history.pushState({ guard: true }, '');

    window.addEventListener('popstate', (ev) => {
      // فقط وقتی به ورودیِ اولِ تاریخچه (state تهی) رسیدیم یعنی کاربر واقعاً
      // می‌خواهد از برنامه خارج شود. بستنِ یک مودال یا بازگشت به مرحله قبل
      // state خودش را دارد و نباید این هشدار را نشان دهد.
      if (ev.state) { return; }
      if (depth > 0) { return; }
      if (exitArmed) { return; }

      exitArmed = true;
      history.pushState({ guard: true }, '');
      toast('برای خروج از برنامه، دوباره دکمه بازگشت را بزنید.', 'info', 2200);
      setTimeout(() => { exitArmed = false; }, 2400);
    });
  }

  // -------------------------------------------------------------------
  // مودال
  // -------------------------------------------------------------------
  const modalState = new WeakMap();

  function openModal(el) {
    if (typeof el === 'string') { el = document.getElementById(el); }
    if (!el || el.classList.contains('open')) { return; }

    modalState.set(el, { lastFocus: document.activeElement });
    el.classList.add('open');
    document.body.style.overflow = 'hidden';

    const focusable = el.querySelector('input:not([type=hidden]), textarea, select, button');
    if (focusable) { setTimeout(() => focusable.focus(), 60); }

    pushOverlay('modal:' + (el.id || Math.random()),
      () => reallyCloseModal(el),
      () => { el.classList.add('open'); document.body.style.overflow = 'hidden'; });
  }

  function reallyCloseModal(el) {
    el.classList.remove('open');
    document.body.style.overflow = '';
    const st = modalState.get(el);
    if (st && st.lastFocus && st.lastFocus.focus) {
      try { st.lastFocus.focus(); } catch (e) { /* عنصر دیگر در صفحه نیست */ }
    }
    modalState.delete(el);
  }

  function closeModal(el) {
    if (typeof el === 'string') { el = document.getElementById(el); }
    if (!el || !el.classList.contains('open')) { return; }
    popOverlay('modal:' + el.id);
  }

  // بستن با کلیک روی پس‌زمینه، دکمه بستن و Escape
  document.addEventListener('click', (ev) => {
    const backdrop = ev.target.closest('.modal-backdrop');
    if (backdrop && ev.target === backdrop) { closeModal(backdrop); return; }

    const closeBtn = ev.target.closest('[data-close]');
    if (closeBtn) {
      const m = closeBtn.closest('.modal-backdrop');
      if (m) { closeModal(m); }
    }
  });

  document.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Escape') { return; }
    const open = document.querySelector('.modal-backdrop.open');
    if (open) { ev.preventDefault(); closeModal(open); }
  });

  // نگه‌داشتن فوکوس داخل مودال باز
  document.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Tab') { return; }
    const modal = document.querySelector('.modal-backdrop.open .modal');
    if (!modal) { return; }

    const items = [...modal.querySelectorAll(
      'a[href], button:not([disabled]), input:not([type=hidden]), select, textarea, [tabindex]:not([tabindex="-1"])'
    )].filter(el => el.offsetParent !== null);
    if (!items.length) { return; }

    const first = items[0];
    const last  = items[items.length - 1];

    if (ev.shiftKey && document.activeElement === first) {
      ev.preventDefault(); last.focus();
    } else if (!ev.shiftKey && document.activeElement === last) {
      ev.preventDefault(); first.focus();
    }
  });

  // -------------------------------------------------------------------
  // تایید
  // -------------------------------------------------------------------
  /** جایگزین confirm بومی، با ظاهر خودمان */
  function confirmBox({ title = 'تایید', message = '', okText = 'تایید', okClass = 'btn-primary', cancelText = 'انصراف' }) {
    return new Promise((resolve) => {
      const el = document.createElement('div');
      el.className = 'modal-backdrop';
      el.innerHTML =
        '<div class="modal" role="dialog" aria-modal="true">' +
          '<div class="modal-grip"></div>' +
          '<div class="modal-head"><h3></h3></div>' +
          '<div class="modal-body"><p class="msg" style="margin:0"></p></div>' +
          '<div class="modal-foot">' +
            '<button type="button" class="btn btn-ghost cancel"></button>' +
            '<button type="button" class="btn ok"></button>' +
          '</div>' +
        '</div>';

      el.querySelector('h3').textContent = title;
      el.querySelector('.msg').textContent = message;
      const okBtn = el.querySelector('.ok');
      okBtn.textContent = okText;
      okBtn.classList.add(okClass);
      el.querySelector('.cancel').textContent = cancelText;

      document.body.appendChild(el);

      let settled = false;
      const finish = (val) => {
        if (settled) { return; }
        settled = true;
        resolve(val);
        setTimeout(() => el.remove(), 260);
      };

      okBtn.addEventListener('click', () => { finish(true); closeModal(el); });
      el.querySelector('.cancel').addEventListener('click', () => { finish(false); closeModal(el); });

      modalState.set(el, { lastFocus: document.activeElement });
      el.classList.add('open');
      document.body.style.overflow = 'hidden';
      pushOverlay('confirm', () => { reallyCloseModal(el); finish(false); });
      setTimeout(() => okBtn.focus(), 60);
    });
  }

  // -------------------------------------------------------------------
  // چیپ‌های رادیویی
  // -------------------------------------------------------------------
  document.addEventListener('change', (ev) => {
    const input = ev.target;
    if (!input.matches || !input.matches('.chip input[type=radio]')) { return; }

    const group = input.closest('.chips');
    if (!group) { return; }
    group.querySelectorAll('.chip').forEach(c => c.classList.remove('on'));
    input.closest('.chip').classList.add('on');
  });

  // -------------------------------------------------------------------
  // فرم‌های حساس: جلوگیری از ارسال دوباره با دابل‌کلیک
  // -------------------------------------------------------------------
  document.addEventListener('submit', (ev) => {
    const form = ev.target;
    if (!form.matches('form[data-once]')) { return; }
    if (form.dataset.submitted === '1') { ev.preventDefault(); return; }

    form.dataset.submitted = '1';
    const btn = form.querySelector('[type=submit]');
    if (btn) {
      btn.disabled = true;
      btn.dataset.label = btn.textContent;
      btn.textContent = 'در حال ثبت…';
    }
  });

  // -------------------------------------------------------------------
  // ورودی مبلغ: قالب‌بندی زنده
  // -------------------------------------------------------------------
  document.addEventListener('input', (ev) => {
    const el = ev.target;
    if (!el.matches || !el.matches('.money-input')) { return; }

    const raw = en(el.value).replace(/[^\d]/g, '');
    el.value = raw === '' ? '' : money(raw);
    el.dataset.value = raw;
  });

  document.addEventListener('focus', (ev) => {
    const el = ev.target;
    if (el.matches && el.matches('.money-input') && num(el.value) === 0) {
      el.value = '';
    }
  }, true);

  document.addEventListener('blur', (ev) => {
    const el = ev.target;
    if (el.matches && el.matches('.money-input') && el.value.trim() === '') {
      el.value = money(0);
    }
  }, true);

  // -------------------------------------------------------------------
  // تم روز / شب
  // -------------------------------------------------------------------
  /**
   * انتخاب کاربر در کوکی نگهداری می‌شود (نه localStorage) تا سرور هم
   * آن را بخواند و صفحه از همان اول با رنگ درست رندر شود — بدون چشمک.
   */
  function setTheme(theme, remember = true) {
    const root = document.documentElement;
    root.dataset.theme = theme;
    delete root.dataset.themeAuto;

    if (remember) {
      const base = basePath() || '/';
      document.cookie = 'theme=' + theme +
        ';path=' + (base.endsWith('/') ? base : base + '/') +
        ';max-age=' + (60 * 60 * 24 * 365) + ';samesite=Lax';
    }

    // نوار وضعیت مرورگر/گوشی هم باید همرنگ شود
    const meta = document.getElementById('metaThemeColor');
    if (meta) { meta.setAttribute('content', theme === 'light' ? '#F5F1E9' : '#0B1220'); }

    // نمودارهای رسم‌شده رنگ‌هایشان را از CSS می‌خوانند، پس باید دوباره کشیده شوند
    document.dispatchEvent(new CustomEvent('themechange', { detail: { theme } }));
  }

  function currentTheme() {
    return document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
  }

  function initTheme() {
    document.querySelectorAll('#themeToggle, [data-theme-toggle]').forEach(btn => {
      btn.addEventListener('click', () => {
        setTheme(currentTheme() === 'light' ? 'dark' : 'light');
      });
    });

    // تا وقتی کاربر خودش انتخاب نکرده، تمِ سیستم‌عامل دنبال می‌شود
    if (document.documentElement.dataset.themeAuto === '1' && window.matchMedia) {
      const mq = window.matchMedia('(prefers-color-scheme: light)');
      const follow = (ev) => {
        if (document.documentElement.dataset.themeAuto !== '1') { return; }
        const root = document.documentElement;
        root.dataset.theme = ev.matches ? 'light' : 'dark';
        root.dataset.themeAuto = '1';
        document.dispatchEvent(new CustomEvent('themechange',
          { detail: { theme: root.dataset.theme } }));
      };
      if (mq.addEventListener) { mq.addEventListener('change', follow); }
      else if (mq.addListener) { mq.addListener(follow); }
    }
  }

  // -------------------------------------------------------------------
  // ثبت Service Worker
  // -------------------------------------------------------------------
  function registerSW() {
    if (!('serviceWorker' in navigator)) { return; }
    window.addEventListener('load', () => {
      navigator.serviceWorker.register(url('sw.js'), { scope: url('') })
        .catch(() => { /* اگر ثبت نشد، برنامه بدون آفلاین کار می‌کند */ });
    });
  }

  // -------------------------------------------------------------------
  // راه‌اندازی
  // -------------------------------------------------------------------
  function init() {
    initTheme();
    guardExit();
    registerSW();

    // دکمه بازگشت نوار بالا: ترجیحاً بازگشت واقعی مرورگر
    document.querySelectorAll('[data-back]').forEach(a => {
      a.addEventListener('click', (ev) => {
        if (history.length > 1 && document.referrer &&
            new URL(document.referrer, location.href).origin === location.origin) {
          ev.preventDefault();
          history.back();
        }
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  return {
    fa, en, num, money, api, url, csrfToken,
    toast, openModal, closeModal, confirmBox,
    pushOverlay, popOverlay,
    setTheme, currentTheme
  };
})();
