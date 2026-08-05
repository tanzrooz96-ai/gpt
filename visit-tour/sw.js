/* سرویس‌ورکر - کش فایل‌های ثابت و پشتیبانی آفلاین */
var VERSION = 'vt-v2';
var STATIC_CACHE = VERSION + '-static';
var PAGE_CACHE = VERSION + '-pages';

var STATIC_ASSETS = [
    'assets/style.css',
    'assets/app.js',
    'assets/fonts/Vazirmatn-Regular.woff2',
    'assets/fonts/Vazirmatn-Medium.woff2',
    'assets/fonts/Vazirmatn-Bold.woff2',
    'assets/icons/icon-192.png',
    'assets/icons/icon-512.png',
    'offline.html',
];

self.addEventListener('install', function (ev) {
    ev.waitUntil(
        caches.open(STATIC_CACHE)
            .then(function (c) { return c.addAll(STATIC_ASSETS); })
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (ev) {
    ev.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.map(function (k) {
                if (k.indexOf(VERSION) !== 0) return caches.delete(k);
            }));
        }).then(function () { return self.clients.claim(); })
    );
});

/* پاک کردن کش صفحات هنگام خروج از حساب */
function purgePages() {
    return caches.delete(PAGE_CACHE);
}

self.addEventListener('message', function (ev) {
    if (ev.data === 'purge-pages') purgePages();
});

self.addEventListener('fetch', function (ev) {
    var req = ev.request;

    /* فقط GET کش می‌شود؛ ثبت ویزیت و فرم‌ها همیشه مستقیم به شبکه می‌روند */
    if (req.method !== 'GET') return;

    var url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    /* خروج از حساب: کش صفحات را پاک کن */
    if (url.pathname.indexOf('logout.php') !== -1) {
        ev.respondWith(purgePages().then(function () { return fetch(req); }));
        return;
    }

    /* فایل‌های ثابت: اول کش */
    if (/\.(css|js|woff2|png|svg|json)$/.test(url.pathname)) {
        ev.respondWith(
            caches.match(req).then(function (hit) {
                return hit || fetch(req).then(function (res) {
                    if (res.ok) {
                        var copy = res.clone();
                        caches.open(STATIC_CACHE).then(function (c) { c.put(req, copy); });
                    }
                    return res;
                });
            })
        );
        return;
    }

    /* صفحات: اول شبکه، در نبود اینترنت از کش، در نهایت صفحه آفلاین */
    ev.respondWith(
        fetch(req).then(function (res) {
            if (res.ok && res.type === 'basic') {
                var copy = res.clone();
                caches.open(PAGE_CACHE).then(function (c) { c.put(req, copy); });
            }
            return res;
        }).catch(function () {
            return caches.match(req).then(function (hit) {
                return hit || caches.match('offline.html');
            });
        })
    );
});
