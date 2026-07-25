/* =====================================================================
   Service Worker — کش دارایی‌ها و کارکرد آفلاین.

   راهبرد:
     ناوبری (صفحه)   → شبکه اول، در نبود شبکه از کش، وگرنه صفحه آفلاین
     دارایی ثابت     → کش اول با به‌روزرسانی در پس‌زمینه
     API خواندنی     → شبکه اول با کش پشتیبان (کالا/مشتری برای کار آفلاین)
     API نوشتنی      → هرگز کش نمی‌شود؛ اپ خودش در IndexedDB صف می‌کند

   نکته امنیتی: صفحه‌های کش‌شده ممکن است داده کاربر را داشته باشند،
   پس هنگام خروج از حساب کل کش صفحات پاک می‌شود.
   ===================================================================== */
'use strict';

const VERSION      = 'v1.0.0';
const CACHE_STATIC = 'pakhsh-static-' + VERSION;
const CACHE_PAGES  = 'pakhsh-pages-'  + VERSION;
const CACHE_DATA   = 'pakhsh-data-'   + VERSION;

// ریشه نصب از scope خود SW گرفته می‌شود تا نصب در زیرپوشه هم کار کند
const SCOPE = new URL(self.registration.scope);
const BASE  = SCOPE.pathname.replace(/\/$/, '');

const p = (path) => BASE + '/' + path.replace(/^\/+/, '');

/** حداقل چیزهایی که برای بالا آمدن رابط لازم است */
const PRECACHE = [
  p('offline.html'),
  p('assets/css/app.css'),
  p('assets/js/app.js'),
  p('assets/js/offline.js'),
  p('assets/js/invoice.js'),
  p('assets/js/charts.js'),
  p('assets/fonts/Vazirmatn-Regular.woff2'),
  p('assets/fonts/Vazirmatn-Medium.woff2'),
  p('assets/fonts/Vazirmatn-SemiBold.woff2'),
  p('assets/fonts/Vazirmatn-Bold.woff2'),
  p('assets/icons/icon.svg'),
  p('assets/icons/icon-192.png'),
];

// ---------------------------------------------------------------------
// نصب
// ---------------------------------------------------------------------
self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const cache = await caches.open(CACHE_STATIC);
    // هر فایل جدا اضافه می‌شود تا یک خطا کل نصب را باطل نکند
    await Promise.all(PRECACHE.map(async (url) => {
      try {
        const res = await fetch(url, { cache: 'reload' });
        if (res.ok) { await cache.put(url, res); }
      } catch (e) { /* این فایل بعداً هنگام استفاده کش می‌شود */ }
    }));
    await self.skipWaiting();
  })());
});

// ---------------------------------------------------------------------
// فعال‌سازی — پاک کردن کش نسخه‌های قدیمی
// ---------------------------------------------------------------------
self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(
      keys.filter(k => k.startsWith('pakhsh-') && !k.endsWith(VERSION))
          .map(k => caches.delete(k))
    );
    await self.clients.claim();
  })());
});

// ---------------------------------------------------------------------
// پیام از سمت اپ
// ---------------------------------------------------------------------
self.addEventListener('message', (event) => {
  const data = event.data || {};

  if (data.type === 'purge-pages') {
    // هنگام خروج از حساب — تا کاربر بعدی صفحات کاربر قبلی را نبیند
    event.waitUntil(Promise.all([
      caches.delete(CACHE_PAGES),
      caches.delete(CACHE_DATA)
    ]));
  }

  if (data.type === 'skip-waiting') {
    self.skipWaiting();
  }
});

// ---------------------------------------------------------------------
// درخواست‌ها
// ---------------------------------------------------------------------
self.addEventListener('fetch', (event) => {
  const req = event.request;

  // فقط GET همان دامنه کش می‌شود
  if (req.method !== 'GET') { return; }

  const url = new URL(req.url);
  if (url.origin !== location.origin) { return; }

  // ناوبری بین صفحات
  if (req.mode === 'navigate') {
    event.respondWith(handleNavigate(req));
    return;
  }

  // دارایی‌های ثابت و عکس کالا
  if (url.pathname.startsWith(BASE + '/assets/') || url.pathname.startsWith(BASE + '/uploads/')) {
    event.respondWith(staleWhileRevalidate(req, CACHE_STATIC));
    return;
  }

  // مانیفست
  if (url.pathname.endsWith('/manifest.php')) {
    event.respondWith(staleWhileRevalidate(req, CACHE_STATIC));
    return;
  }

  // API خواندنی — فهرست کالا و مشتری باید آفلاین هم در دسترس باشد
  if (url.pathname.startsWith(BASE + '/api/')) {
    event.respondWith(networkFirst(req, CACHE_DATA));
    return;
  }
});

// ---------------------------------------------------------------------
// راهبردها
// ---------------------------------------------------------------------

async function handleNavigate(req) {
  try {
    const res = await fetch(req);

    // اگر سرور به صفحه ورود هدایت کرد یعنی نشست تمام شده — کش صفحات را پاک کن
    if (res.redirected && res.url.includes('login.php')) {
      await caches.delete(CACHE_PAGES);
      return res;
    }

    if (res.ok && res.type === 'basic') {
      const cache = await caches.open(CACHE_PAGES);
      cache.put(req, res.clone());
    }
    return res;

  } catch (e) {
    const cached = await caches.match(req, { ignoreSearch: false });
    if (cached) { return cached; }

    // تلاش دوباره بدون کوئری‌استرینگ (مثلاً task.php?type=2)
    const loose = await caches.match(req, { ignoreSearch: true });
    if (loose) { return loose; }

    const offline = await caches.match(p('offline.html'));
    return offline || new Response(
      '<!doctype html><meta charset="utf-8"><div style="font-family:sans-serif;direction:rtl;padding:2rem">' +
      'ارتباط با اینترنت برقرار نیست.</div>',
      { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
    );
  }
}

async function staleWhileRevalidate(req, cacheName) {
  const cache  = await caches.open(cacheName);
  const cached = await cache.match(req);

  const network = fetch(req).then(res => {
    if (res && res.ok) { cache.put(req, res.clone()); }
    return res;
  }).catch(() => null);

  return cached || network || fetch(req);
}

async function networkFirst(req, cacheName) {
  try {
    const res = await fetch(req);
    if (res && res.ok) {
      const cache = await caches.open(cacheName);
      cache.put(req, res.clone());
    }
    return res;
  } catch (e) {
    const cached = await caches.match(req);
    if (cached) { return cached; }
    return new Response(
      JSON.stringify({ ok: false, error: 'آفلاین', offline: true }),
      { status: 503, headers: { 'Content-Type': 'application/json; charset=utf-8' } }
    );
  }
}
