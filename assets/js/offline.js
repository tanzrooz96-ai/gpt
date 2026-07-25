/* =====================================================================
   کارکرد آفلاین — صف محلی روی IndexedDB + همگام‌سازی خودکار.

   قرارداد ایمنی: هر آیتم صف یک idempotency_key دارد که همان موقعِ
   ساختنِ فاکتور تولید شده. اگر sync دو بار اجرا شود یا پاسخ سرور در
   راه گم شود، سرور با همان کلید فاکتور تکراری نمی‌سازد.
   ===================================================================== */
'use strict';

(() => {

const DB_NAME    = 'pakhsh';
const DB_VERSION = 1;
const STORE_Q    = 'queue';
const STORE_C    = 'customers';
const STORE_M    = 'meta';

const MAX_ATTEMPTS = 12;   // بعد از این تعداد، آیتم برای بررسی دستی نگه داشته می‌شود
const BATCH        = 20;

let dbPromise = null;

// ---------------------------------------------------------------------
// IndexedDB
// ---------------------------------------------------------------------
function openDb() {
  if (dbPromise) { return dbPromise; }

  dbPromise = new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) { reject(new Error('IndexedDB در دسترس نیست')); return; }

    const req = indexedDB.open(DB_NAME, DB_VERSION);

    req.onupgradeneeded = (ev) => {
      const db = ev.target.result;
      if (!db.objectStoreNames.contains(STORE_Q)) {
        const s = db.createObjectStore(STORE_Q, { keyPath: 'local_id' });
        s.createIndex('created', 'created', { unique: false });
      }
      if (!db.objectStoreNames.contains(STORE_C)) {
        const s = db.createObjectStore(STORE_C, { keyPath: 'id' });
        s.createIndex('name', 'n', { unique: false });
      }
      if (!db.objectStoreNames.contains(STORE_M)) {
        db.createObjectStore(STORE_M, { keyPath: 'k' });
      }
    };

    req.onsuccess = () => resolve(req.result);
    req.onerror   = () => reject(req.error);
  });

  return dbPromise;
}

function tx(store, mode, fn) {
  return openDb().then(db => new Promise((resolve, reject) => {
    const t = db.transaction(store, mode);
    const s = t.objectStore(store);
    let result;
    try { result = fn(s); } catch (e) { reject(e); return; }
    t.oncomplete = () => resolve(result && result.__req ? result.__req.result : result);
    t.onerror    = () => reject(t.error);
    t.onabort    = () => reject(t.error);
  }));
}

function reqAsValue(request) {
  return { __req: request };
}

// ---------------------------------------------------------------------
// صف
// ---------------------------------------------------------------------
const OfflineQueue = {

  /** افزودن یک کار به صف محلی */
  async add(kind, payload) {
    const item = {
      local_id: (payload && payload.idempotency_key) || newId(),
      kind: kind,
      payload: payload,
      attempts: 0,
      last_error: null,
      created: Date.now()
    };
    await tx(STORE_Q, 'readwrite', s => reqAsValue(s.put(item)));
    updateBadge();
    return item.local_id;
  },

  async count() {
    try {
      return await tx(STORE_Q, 'readonly', s => reqAsValue(s.count()));
    } catch (e) {
      return 0;
    }
  },

  async all() {
    try {
      return await tx(STORE_Q, 'readonly', s => reqAsValue(s.getAll())) || [];
    } catch (e) {
      return [];
    }
  },

  async remove(localId) {
    await tx(STORE_Q, 'readwrite', s => reqAsValue(s.delete(localId)));
    updateBadge();
  },

  /**
   * ارسال صف به سرور.
   * @param loud اگر true باشد، نتیجه را با توست به کاربر نشان می‌دهد
   */
  async sync(loud = false) {
    if (syncing) { return; }
    if (!navigator.onLine) {
      if (loud) { App.toast('اینترنت در دسترس نیست.', 'error'); }
      return;
    }

    const items = await this.all();
    const ready = items.filter(i => i.attempts < MAX_ATTEMPTS);

    if (!ready.length) {
      if (loud) { App.toast('چیزی برای همگام‌سازی نیست.', 'info'); }
      return;
    }

    syncing = true;
    showBanner('syncing', 'در حال ارسال ' + App.fa(ready.length) + ' کار ذخیره‌شده…');

    let done = 0, failed = 0;

    try {
      for (let i = 0; i < ready.length; i += BATCH) {
        const chunk = ready.slice(i, i + BATCH);

        const res = await App.api(App.url('api/sync.php'), {
          items: chunk.map(it => ({
            local_id: it.local_id,
            kind: it.kind,
            payload: it.payload
          }))
        });

        for (const r of (res.results || [])) {
          if (r.status === 'done' || r.status === 'rejected') {
            await this.remove(r.local_id);
            if (r.status === 'done') { done++; } else { failed++; }

            if (r.status === 'rejected') {
              // داده‌ای که سرور نپذیرفت — کاربر باید بداند
              App.toast('یک کار ذخیره‌شده ثبت نشد: ' + (r.error || 'داده نامعتبر'), 'error', 8000);
            }
          } else {
            await bumpAttempt(r.local_id, r.error || 'خطای موقت');
          }
        }
      }

      if (done > 0) {
        App.toast(App.fa(done) + ' کار ذخیره‌شده با موفقیت ثبت شد.', 'success', 5000);
      } else if (loud && failed === 0) {
        App.toast('همگام‌سازی انجام شد.', 'info');
      }

    } catch (e) {
      // نشست منقضی شده — کاربر باید دوباره وارد شود، صف دست‌نخورده می‌ماند
      if (e.status === 401 || e.status === 419) {
        App.toast('نشست شما منقضی شده. برای ارسال کارهای ذخیره‌شده دوباره وارد شوید.', 'error', 8000);
      } else if (loud) {
        App.toast('همگام‌سازی ناموفق بود: ' + e.message, 'error');
      }
      for (const it of ready) { await bumpAttempt(it.local_id, e.message); }

    } finally {
      syncing = false;
      hideBanner();
      updateBadge();
    }
  }
};

let syncing = false;

async function bumpAttempt(localId, error) {
  try {
    const db = await openDb();
    await new Promise((resolve, reject) => {
      const t = db.transaction(STORE_Q, 'readwrite');
      const s = t.objectStore(STORE_Q);
      const g = s.get(localId);
      g.onsuccess = () => {
        const it = g.result;
        if (it) {
          it.attempts = (it.attempts || 0) + 1;
          it.last_error = String(error || '').slice(0, 300);
          s.put(it);
        }
        resolve();
      };
      g.onerror = () => reject(g.error);
      t.onerror = () => reject(t.error);
    });
  } catch (e) { /* شمارش تلاش حیاتی نیست */ }
}

function newId() {
  if (window.crypto && crypto.randomUUID) { return crypto.randomUUID().replace(/-/g, ''); }
  return String(Date.now()) + Math.random().toString(16).slice(2, 10);
}

// ---------------------------------------------------------------------
// کش مشتریان برای جست‌وجوی آفلاین
// ---------------------------------------------------------------------
const OfflineStore = {

  /** به‌روزرسانی فهرست مشتریان (روزی یک بار کافی است) */
  async refreshCustomers(force = false) {
    if (!navigator.onLine) { return; }

    try {
      const last = await getMeta('customers_at');
      if (!force && last && (Date.now() - last) < 6 * 3600 * 1000) { return; }

      const res = await App.api(App.url('api/customers.php?sync=1'), null);
      const list = res.customers || [];

      const db = await openDb();
      await new Promise((resolve, reject) => {
        const t = db.transaction(STORE_C, 'readwrite');
        const s = t.objectStore(STORE_C);
        s.clear();
        list.forEach(c => s.put(c));
        t.oncomplete = resolve;
        t.onerror = () => reject(t.error);
      });

      await setMeta('customers_at', Date.now());
    } catch (e) { /* آفلاین یا خطای شبکه — کش قبلی می‌ماند */ }
  },

  /** جست‌وجوی محلی — همان شکل خروجی API تا UI تفاوتی نبیند */
  async searchCustomers(q) {
    try {
      const all = await tx(STORE_C, 'readonly', s => reqAsValue(s.getAll())) || [];
      const needle = App.en(String(q || '').trim().toLowerCase());

      const match = needle === ''
        ? all.slice(0, 20)
        : all.filter(c =>
            App.en(String(c.n || '').toLowerCase()).includes(needle) ||
            App.en(String(c.p || '')).includes(needle)
          ).slice(0, 30);

      return match.map(c => ({
        id: c.id, name: c.n, phone: c.p, address: null, debt: 0
      }));
    } catch (e) {
      return [];
    }
  }
};

function getMeta(k) {
  return tx(STORE_M, 'readonly', s => reqAsValue(s.get(k)))
    .then(r => (r ? r.v : null))
    .catch(() => null);
}

function setMeta(k, v) {
  return tx(STORE_M, 'readwrite', s => reqAsValue(s.put({ k, v }))).catch(() => null);
}

// ---------------------------------------------------------------------
// نشانگرهای رابط
// ---------------------------------------------------------------------
function showBanner(kind, text) {
  const b = document.getElementById('netBanner');
  if (!b) { return; }
  b.classList.add('show');
  b.classList.toggle('syncing', kind === 'syncing');
  const t = document.getElementById('netBannerText');
  if (t) { t.textContent = text; }
}

function hideBanner() {
  const b = document.getElementById('netBanner');
  if (!b) { return; }
  if (!navigator.onLine) {
    showBanner('offline', 'حالت آفلاین — کارها ذخیره می‌شوند و بعداً ارسال می‌شوند');
    return;
  }
  b.classList.remove('show', 'syncing');
}

async function updateBadge() {
  const pill  = document.getElementById('queuePill');
  const count = document.getElementById('queueCount');
  if (!pill || !count) { return; }

  const n = await OfflineQueue.count();
  pill.classList.toggle('hidden', n === 0);
  count.textContent = App.fa(n);
}

// ---------------------------------------------------------------------
// راه‌اندازی
// ---------------------------------------------------------------------
function init() {
  window.OfflineQueue = OfflineQueue;
  window.OfflineStore = OfflineStore;

  if (!navigator.onLine) {
    showBanner('offline', 'حالت آفلاین — کارها ذخیره می‌شوند و بعداً ارسال می‌شوند');
  }

  window.addEventListener('online', () => {
    hideBanner();
    OfflineQueue.sync();
    OfflineStore.refreshCustomers();
  });

  window.addEventListener('offline', () => {
    showBanner('offline', 'حالت آفلاین — کارها ذخیره می‌شوند و بعداً ارسال می‌شوند');
  });

  // هنگام بازگشت به تب، اگر چیزی در صف مانده بفرست
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && navigator.onLine) {
      OfflineQueue.sync();
    }
  });

  // خروج از حساب: کش صفحات پاک شود تا کاربر بعدی داده قبلی را نبیند
  document.querySelectorAll('form[action*="logout"]').forEach(f => {
    f.addEventListener('submit', () => {
      if (navigator.serviceWorker && navigator.serviceWorker.controller) {
        navigator.serviceWorker.controller.postMessage({ type: 'purge-pages' });
      }
    });
  });

  updateBadge();
  OfflineQueue.sync();
  OfflineStore.refreshCustomers();

  // تلاش دوره‌ای برای خالی کردن صف
  setInterval(() => {
    if (navigator.onLine) { OfflineQueue.sync(); }
  }, 120000);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}

})();
