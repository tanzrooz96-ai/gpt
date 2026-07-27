/* Service Worker — کش اسکلت اپ + آفلاین‌پذیری صفحات ثبت کار
   استراتژی: asset ها cache-first، صفحات network-first با fallback،
   API هرگز کش نمی‌شود (داده‌ی سشن). */
'use strict';

var VERSION = 'pakhsh-v2';
var SCOPE = self.registration.scope; // مثل https://site.ir/ یا https://site.ir/app/

function u(path) { return new URL(path, SCOPE).href; }

var PRECACHE = [
  'assets/css/app.css?v=2',
  'assets/js/jalali.js?v=2',
  'assets/js/idb.js?v=2',
  'assets/js/app.js?v=2',
  'assets/js/invoice.js?v=2',
  'assets/js/loadout.js?v=2',
  'assets/fonts/Vazirmatn-Regular.woff2',
  'assets/fonts/Vazirmatn-Medium.woff2',
  'assets/fonts/Vazirmatn-SemiBold.woff2',
  'assets/fonts/Vazirmatn-Bold.woff2',
  'assets/icons/icon.svg',
  'assets/icons/icon-192.png',
  'assets/icons/icon-512.png',
  'assets/img/product-placeholder.svg',
  'offline.html',
  'manifest.json'
].map(u);

self.addEventListener('install', function (e) {
  e.waitUntil(
    caches.open(VERSION).then(function (c) { return c.addAll(PRECACHE); })
      .then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (e) {
  e.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return k !== VERSION; })
        .map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;

  var url = new URL(req.url);
  if (url.origin !== location.origin) return;

  // API هرگز کش نمی‌شود
  if (url.pathname.indexOf('/api/') !== -1 || url.pathname.indexOf('/cron/') !== -1) return;

  // asset ها و عکس‌ها: cache-first
  if (url.pathname.indexOf('/assets/') !== -1 || url.pathname.indexOf('/uploads/') !== -1) {
    e.respondWith(
      caches.match(req).then(function (hit) {
        if (hit) return hit;
        return fetch(req).then(function (res) {
          if (res.ok) {
            var copy = res.clone();
            caches.open(VERSION).then(function (c) { c.put(req, copy); });
          }
          return res;
        });
      })
    );
    return;
  }

  // صفحات: network-first با fallback به کش، بعد صفحه‌ی آفلاین
  e.respondWith(
    fetch(req).then(function (res) {
      // فقط صفحات موفقِ قابل کش (لاگین/خروج نه)
      if (res.ok && url.pathname.indexOf('login') === -1 && url.pathname.indexOf('logout') === -1) {
        var copy = res.clone();
        caches.open(VERSION).then(function (c) { c.put(req, copy); });
      }
      return res;
    }).catch(function () {
      return caches.match(req).then(function (hit) {
        return hit || caches.match(u('offline.html'));
      });
    })
  );
});
