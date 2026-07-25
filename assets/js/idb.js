/* IndexedDB: کش داده‌ی bootstrap + صف آفلاین ثبت‌ها با idempotency key */
(function () {
  'use strict';

  var DB_NAME = 'pakhsh';
  var DB_VER = 1;
  var dbPromise = null;

  function openDB() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise(function (resolve, reject) {
      var req = indexedDB.open(DB_NAME, DB_VER);
      req.onupgradeneeded = function () {
        var db = req.result;
        if (!db.objectStoreNames.contains('cache')) db.createObjectStore('cache');
        if (!db.objectStoreNames.contains('outbox')) db.createObjectStore('outbox', { keyPath: 'id', autoIncrement: true });
      };
      req.onsuccess = function () { resolve(req.result); };
      req.onerror = function () { reject(req.error); };
    });
    return dbPromise;
  }

  function tx(store, mode, fn) {
    return openDB().then(function (db) {
      return new Promise(function (resolve, reject) {
        var t = db.transaction(store, mode);
        var s = t.objectStore(store);
        var out = fn(s);
        t.oncomplete = function () { resolve(out && out.result !== undefined ? out.result : out); };
        t.onerror = function () { reject(t.error); };
      });
    });
  }

  /* ---------- کش ---------- */
  var Cache = {
    set: function (key, value) {
      return tx('cache', 'readwrite', function (s) { s.put({ value: value, at: Date.now() }, key); });
    },
    get: function (key) {
      return openDB().then(function (db) {
        return new Promise(function (resolve) {
          var r = db.transaction('cache').objectStore('cache').get(key);
          r.onsuccess = function () { resolve(r.result ? r.result.value : null); };
          r.onerror = function () { resolve(null); };
        });
      });
    }
  };

  /* ---------- صف آفلاین ---------- */
  function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = crypto.getRandomValues(new Uint8Array(1))[0] % 16;
      var v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  var syncing = false;

  var OfflineQueue = {
    uuid: uuid,

    /** افزودن به صف — payload باید idempotency_key داشته باشد */
    enqueue: function (endpoint, payload) {
      return tx('outbox', 'readwrite', function (s) {
        s.add({ endpoint: endpoint, payload: payload, created: Date.now() });
      });
    },

    count: function () {
      return openDB().then(function (db) {
        return new Promise(function (resolve) {
          var r = db.transaction('outbox').objectStore('outbox').count();
          r.onsuccess = function () { resolve(r.result); };
          r.onerror = function () { resolve(0); };
        });
      });
    },

    all: function () {
      return openDB().then(function (db) {
        return new Promise(function (resolve) {
          var r = db.transaction('outbox').objectStore('outbox').getAll();
          r.onsuccess = function () { resolve(r.result || []); };
          r.onerror = function () { resolve([]); };
        });
      });
    },

    remove: function (id) {
      return tx('outbox', 'readwrite', function (s) { s.delete(id); });
    },

    /** ارسال صف به سرور — رکوردهای موفق (یا تکراری) حذف می‌شوند */
    sync: function (verbose) {
      if (syncing || !navigator.onLine) return Promise.resolve(0);
      syncing = true;
      var sent = 0;
      return OfflineQueue.all().then(function (items) {
        var chain = Promise.resolve();
        items.forEach(function (item) {
          chain = chain.then(function () {
            return window.App.api(item.endpoint, { json: item.payload })
              .then(function () {
                sent++;
                return OfflineQueue.remove(item.id);
              })
              .catch(function (err) {
                // خطای اعتبارسنجی (4xx به‌جز 401/419) یعنی داده خراب است — از صف حذف کن تا گیر نکند
                if (err.status && err.status >= 400 && err.status < 500 && err.status !== 401 && err.status !== 419) {
                  window.App.toast('یک ثبتِ در صف نامعتبر بود و حذف شد: ' + (err.message || ''), 'err');
                  return OfflineQueue.remove(item.id);
                }
                // خطای شبکه/نشست: بعداً دوباره تلاش می‌شود
                throw err;
              });
          });
        });
        return chain.then(function () { return sent; }).catch(function () { return sent; });
      }).then(function (n) {
        syncing = false;
        if (n > 0 && verbose !== false) {
          window.App.toast(window.Jalali.faDigits(n) + ' ثبتِ آفلاین ارسال شد', 'ok');
        }
        return n;
      }).catch(function () { syncing = false; return 0; });
    }
  };

  window.IDBCache = Cache;
  window.OfflineQueue = OfflineQueue;

  // تلاش برای sync در شروع هر صفحه
  document.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () { OfflineQueue.sync(); }, 1200);
  });
})();
