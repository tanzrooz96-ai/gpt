/* ============ سیستم مدیریت تور ویزیت ============ */

/* ---------- تم روز / شب ---------- */
var THEME_MODES = ['auto', 'light', 'dark'];
var THEME_ICONS = { auto: '🌓', light: '☀️', dark: '🌙' };
var THEME_LABELS = { auto: 'تم: خودکار (طبق تنظیم گوشی)', light: 'تم: روز', dark: 'تم: شب' };

function getTheme() {
    var t = null;
    try { t = localStorage.getItem('theme'); } catch (e) {}
    return THEME_MODES.indexOf(t) >= 0 ? t : 'auto';
}

function applyTheme() {
    var t = getTheme();
    document.documentElement.setAttribute('data-theme', t);
    var btn = document.getElementById('theme-btn');
    if (btn) {
        btn.textContent = THEME_ICONS[t];
        btn.title = THEME_LABELS[t] + ' — برای تغییر کلیک کنید';
    }
}

function cycleTheme() {
    var next = THEME_MODES[(THEME_MODES.indexOf(getTheme()) + 1) % THEME_MODES.length];
    try { localStorage.setItem('theme', next); } catch (e) {}
    applyTheme();
}

applyTheme();

/* ---------- سرویس‌ورکر (کش آفلاین) ---------- */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('sw.js').catch(function () {});
    });
}

/* ---------- نوار وضعیت ---------- */
function showBanner(text, cls) {
    var b = document.getElementById('net-banner');
    if (!b) return;
    b.textContent = text;
    b.className = 'net-banner ' + (cls || '');
    b.hidden = false;
}

function hideBanner() {
    var b = document.getElementById('net-banner');
    if (b) b.hidden = true;
}

function refreshNetBanner() {
    var n = queueGet().length;
    if (n > 0) {
        showBanner('⏳ ' + n + ' ویزیت در صف ارسال' + (navigator.onLine ? ' — در حال ارسال...' : ' (آفلاین)'),
                   navigator.onLine ? 'syncing' : 'offline');
    } else if (!navigator.onLine) {
        showBanner('📡 اینترنت قطع است — ویزیت‌ها ذخیره و بعداً ارسال می‌شوند', 'offline');
    } else {
        hideBanner();
    }
}

/* ---------- صف آفلاین ویزیت‌ها ---------- */
var QUEUE_KEY = 'visit_queue';

function queueGet() {
    try { return JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]'); } catch (e) { return []; }
}

function queueSet(items) {
    try { localStorage.setItem(QUEUE_KEY, JSON.stringify(items)); } catch (e) {}
}

function queueAdd(item) {
    var q = queueGet();
    /* هر مشتری در هر تور فقط یک رکورد در صف دارد (آخرین ثبت جایگزین می‌شود) */
    q = q.filter(function (it) {
        return !(it.tour === item.tour && it.fields.customer_id === item.fields.customer_id);
    });
    q.push(item);
    queueSet(q);
    refreshNetBanner();
}

var flushing = false;

function flushQueue() {
    if (flushing || !navigator.onLine) return;
    var q = queueGet();
    if (!q.length) { refreshNetBanner(); return; }

    flushing = true;
    refreshNetBanner();

    var item = q[0];
    var fd = new FormData();
    Object.keys(item.fields).forEach(function (k) { fd.append(k, item.fields[k]); });

    fetch('tour-run.php?tour=' + encodeURIComponent(item.tour), {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
    })
    .then(function (r) { return r.text(); })
    .then(function (txt) {
        var res;
        try { res = JSON.parse(txt); }
        catch (e) {
            /* پاسخ JSON نبود: احتمالاً نشست منقضی شده - در صف بماند */
            throw new Error('session');
        }
        /* سرور پاسخ داده؛ چه موفق چه ناموفق، این مورد تعیین‌تکلیف شده است */
        var rest = queueGet().filter(function (it) {
            return !(it.tour === item.tour && it.fields.customer_id === item.fields.customer_id);
        });
        queueSet(rest);
        if (!res.ok) {
            showBanner('⚠ ویزیت «' + (item.label || '') + '» ثبت نشد: ' + (res.msg || 'خطا'), '');
            setTimeout(refreshNetBanner, 6000);
        }
        flushing = false;
        if (rest.length) flushQueue(); else refreshNetBanner();
    })
    .catch(function (err) {
        flushing = false;
        if (err && err.message === 'session') {
            showBanner('🔑 نشست شما منقضی شده — دوباره وارد شوید تا ویزیت‌ها ارسال شوند', 'offline');
        } else {
            refreshNetBanner();
        }
    });
}

window.addEventListener('online', function () { refreshNetBanner(); flushQueue(); });
window.addEventListener('offline', refreshNetBanner);
document.addEventListener('DOMContentLoaded', function () { refreshNetBanner(); flushQueue(); });
setInterval(function () { if (queueGet().length) flushQueue(); }, 30000);

/* ---------- موقعیت‌یابی ---------- */

/* داخل اپ اندروید: پل بومی (روی سایت http هم کار می‌کند)
   داخل مرورگر: navigator.geolocation (نیازمند HTTPS) */
var inApp = !!(window.AndroidApp && window.AndroidApp.isApp);

var geoOk = null, geoErr = null;

window.onNativeLocation = function (lat, lng, acc) {
    if (geoOk) { var f = geoOk; geoOk = geoErr = null; f(lat, lng, acc); }
};

window.onNativeLocationError = function (reason) {
    if (geoErr) { var f = geoErr; geoOk = geoErr = null; f(reason); }
};

var GEO_MESSAGES = {
    'permission': '⚠ اجازه دسترسی به موقعیت داده نشده است.',
    'gps-off': '⚠ GPS خاموش است. آن را روشن کنید.',
    'timeout': '⚠ موقعیت پیدا نشد. زیر سقف یا داخل مغازه دریافت GPS سخت است.',
    'unavailable': '⚠ موقعیت‌یاب در دسترس نیست.',
    'unsupported': '⚠ این دستگاه از موقعیت‌یابی پشتیبانی نمی‌کند.',
    'failed': '⚠ دریافت لوکیشن ناموفق بود. GPS و دسترسی مرورگر را بررسی کنید.',
};

function getPosition(onOk, onErr) {
    if (inApp) {
        geoOk = onOk;
        geoErr = onErr;
        try {
            window.AndroidApp.requestLocation();
            return;
        } catch (e) {
            geoOk = geoErr = null;
        }
    }
    if (!navigator.geolocation) { onErr('unsupported'); return; }
    navigator.geolocation.getCurrentPosition(
        function (pos) { onOk(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy); },
        function () { onErr('failed'); },
        { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 }
    );
}

/* ---------- ثبت لوکیشن (صفحه مشتریان) ---------- */
function captureLocation() {
    var status = document.getElementById('geo-status');
    var btn = document.getElementById('btn-geo');

    btn.disabled = true;
    status.classList.remove('ok');
    status.textContent = '⏳ در حال دریافت لوکیشن...';

    getPosition(function (lat, lng, acc) {
        document.getElementById('lat').value = Number(lat).toFixed(7);
        document.getElementById('lng').value = Number(lng).toFixed(7);
        status.textContent = '✔ لوکیشن ثبت شد (دقت ' + Math.round(acc) + ' متر)';
        status.classList.add('ok');
        btn.disabled = false;
    }, function (reason) {
        status.textContent = GEO_MESSAGES[reason] || GEO_MESSAGES.failed;
        btn.disabled = false;
    });
}

function clearLocation() {
    document.getElementById('lat').value = '';
    document.getElementById('lng').value = '';
    var status = document.getElementById('geo-status');
    status.textContent = 'لوکیشن حذف شد';
    status.classList.remove('ok');
}

/* ---------- مودال ویزیت (اجرای تور) ---------- */
var currentCard = null;

function openVisitModal(card) {
    currentCard = card;
    var d = card.dataset;
    document.getElementById('vm-name').textContent = d.name;
    document.getElementById('vm-cid').value = d.id;

    /* دکمه‌های تماس / لوکیشن / آدرس */
    var contact = document.getElementById('vm-contact');
    contact.innerHTML = '';
    if (d.phone) {
        var a = document.createElement('a');
        a.className = 'btn btn-teal';
        a.href = 'tel:' + d.phone;
        a.textContent = '📞 ' + d.phone;
        contact.appendChild(a);
    }
    if (d.lat && d.lng) {
        var m = document.createElement('a');
        m.className = 'btn btn-primary';
        m.href = 'https://maps.google.com/?q=' + d.lat + ',' + d.lng;
        m.target = '_blank';
        m.textContent = '📍 مسیریابی در نقشه';
        contact.appendChild(m);
    }
    if (d.address) {
        var ad = document.createElement('div');
        ad.className = 'vm-address';
        ad.textContent = '🏠 ' + d.address;
        contact.appendChild(ad);
    }
    if (!d.phone && !d.lat && !d.address) {
        var no = document.createElement('div');
        no.className = 'vm-address';
        no.textContent = 'اطلاعات تماس ثبت نشده است';
        contact.appendChild(no);
    }

    /* سابقه ویزیت قبلی همین مشتری در این تور */
    var prevBox = document.getElementById('vm-prev');
    if (prevBox) {
        if (d.prev) {
            prevBox.textContent = d.prev;
            prevBox.style.display = 'block';
        } else {
            prevBox.style.display = 'none';
        }
    }

    /* ریست فرم */
    var form = document.getElementById('visit-form');
    form.reset();
    document.getElementById('vm-cid').value = d.id;
    document.getElementById('vm-err').style.display = 'none';

    /* اگر قبلاً در همین جلسه ویزیت شده، مقادیر را برگردان */
    if (d.visit) {
        try {
            var v = JSON.parse(d.visit);
            setRadio(form, 'visit_type', v.visit_type);
            setRadio(form, 'bought', String(v.bought));
            if (v.bought === 1) document.getElementById('vm-packages').value = v.packages || '';
            if (v.bought === 0) document.getElementById('vm-reason').value = v.no_buy_reason || '';
            document.getElementById('vm-note').value = v.note || '';
        } catch (e) {}
    }
    toggleResult();

    document.getElementById('visit-modal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function setRadio(form, name, value) {
    var els = form.querySelectorAll('input[name="' + name + '"]');
    els.forEach(function (el) { el.checked = (el.value === value); });
}

function closeVisitModal() {
    document.getElementById('visit-modal').style.display = 'none';
    document.body.style.overflow = '';
    currentCard = null;
}

function toggleResult() {
    var form = document.getElementById('visit-form');
    var val = (form.querySelector('input[name="bought"]:checked') || {}).value;
    document.getElementById('box-bought').style.display = val === '1' ? 'block' : 'none';
    document.getElementById('box-nobuy').style.display = val === '0' ? 'block' : 'none';
}

function stepQty(delta) {
    var inp = document.getElementById('vm-packages');
    var v = parseInt(inp.value || '0', 10) + delta;
    if (v < 1) v = 1;
    inp.value = v;
}

/* اعتبارسنجی سمت کاربر - همان قواعد سرور تا در حالت آفلاین هم رعایت شود */
function validateVisit(fd) {
    if (!fd.get('visit_type')) return 'نوع ویزیت را انتخاب کنید.';
    var b = fd.get('bought');
    if (b !== '0' && b !== '1') return 'نتیجه ویزیت را مشخص کنید.';
    if (b === '1' && !(parseInt(fd.get('packages') || '0', 10) >= 1)) return 'تعداد بسته را وارد کنید.';
    if (b === '0' && !fd.get('no_buy_reason')) return 'دلیل نخریدن را انتخاب کنید.';
    return null;
}

/* علامت‌گذاری کارت مشتری پس از ثبت (چه آنلاین چه در صف) */
function markCard(card, fd, queued) {
    if (!card) return;
    var bought = fd.get('bought') === '1';
    card.classList.remove('bought', 'nobuy', 'pending', 'queued');
    card.classList.add(bought ? 'bought' : 'nobuy');
    if (queued) card.classList.add('queued');
    card.querySelector('.cust-status').textContent = queued ? '⏳' : (bought ? '✅' : '❌');
    card.dataset.visit = JSON.stringify({
        visit_type: fd.get('visit_type'),
        bought: bought ? 1 : 0,
        packages: parseInt(fd.get('packages') || '0', 10),
        no_buy_reason: fd.get('no_buy_reason') || '',
        note: fd.get('note') || '',
    });
    updateLocalStats();
}

/* شمارش آمار از روی کارت‌ها (برای حالت آفلاین) */
function updateLocalStats() {
    var cards = document.querySelectorAll('.cust-card');
    var done = 0, bought = 0, pkg = 0;
    cards.forEach(function (c) {
        if (!c.dataset.visit) return;
        done++;
        try {
            var v = JSON.parse(c.dataset.visit);
            if (v.bought === 1) { bought++; pkg += (v.packages || 0); }
        } catch (e) {}
    });
    setStats(done, bought, done - bought, pkg);
}

function setStats(done, bought, nobuy, pkg) {
    var el = function (id) { return document.getElementById(id); };
    if (el('st-done')) el('st-done').textContent = done;
    if (el('st-bought')) el('st-bought').textContent = bought;
    if (el('st-nobuy')) el('st-nobuy').textContent = nobuy;
    if (el('st-pkg')) el('st-pkg').textContent = pkg;
    var bar = el('progress-fill');
    if (bar) {
        var total = parseInt(bar.dataset.total || '0', 10);
        bar.style.width = total > 0 ? Math.round(100 * done / total) + '%' : '0%';
    }
}

function submitVisit(ev) {
    ev.preventDefault();
    var form = document.getElementById('visit-form');
    var err = document.getElementById('vm-err');
    err.style.display = 'none';

    var fd = new FormData(form);
    var problem = validateVisit(fd);
    if (problem) {
        err.textContent = problem;
        err.style.display = 'block';
        return false;
    }

    var card = currentCard;
    var btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    btn.textContent = '⏳ در حال ثبت...';

    var restore = function () {
        btn.disabled = false;
        btn.textContent = '💾 ثبت ویزیت';
    };

    /* آفلاین: مستقیم به صف برود */
    if (!navigator.onLine) {
        enqueueCurrent(fd, card);
        restore();
        closeVisitModal();
        return false;
    }

    fetch('tour-run.php?tour=' + encodeURIComponent(fd.get('tour')), {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
    })
    .then(function (r) { return r.text(); })
    .then(function (txt) {
        var res;
        try { res = JSON.parse(txt); } catch (e) { throw new Error('bad-json'); }
        restore();
        if (!res.ok) {
            err.textContent = res.msg || 'خطا در ثبت';
            err.style.display = 'block';
            return;
        }
        markCard(card, fd, false);
        if (res.stats) setStats(res.stats.v, res.stats.b, res.stats.v - res.stats.b, res.stats.p);
        closeVisitModal();
    })
    .catch(function (e) {
        restore();
        if (e && e.message === 'bad-json') {
            err.textContent = 'نشست شما منقضی شده است. دوباره وارد شوید.';
            err.style.display = 'block';
            return;
        }
        /* قطعی شبکه: در صف ذخیره شود تا بعداً ارسال شود */
        enqueueCurrent(fd, card);
        closeVisitModal();
    });
    return false;
}

function enqueueCurrent(fd, card) {
    var fields = {};
    fd.forEach(function (v, k) { fields[k] = v; });
    queueAdd({
        tour: fd.get('tour'),
        fields: fields,
        label: card ? card.dataset.name : '',
        ts: Date.now(),
    });
    markCard(card, fd, true);
}

/* ---------- فیلتر و چیدمان لیست مشتریان ---------- */
var currentFilter = 'all';

function filterCustomers() {
    var box = document.getElementById('cust-filter');
    var term = (box ? box.value : '').trim().toLowerCase();
    var cards = document.querySelectorAll('.cust-card');
    var shown = 0;

    cards.forEach(function (c) {
        var hay = (c.dataset.name + ' ' + (c.dataset.phone || '') + ' ' + (c.dataset.address || '')).toLowerCase();
        var matchText = !term || hay.indexOf(term) !== -1;

        var visited = !!c.dataset.visit;
        var bought = visited && c.classList.contains('bought');
        var matchState =
            currentFilter === 'all' ? true :
            currentFilter === 'pending' ? !visited :
            currentFilter === 'bought' ? bought :
            currentFilter === 'nobuy' ? (visited && !bought) : true;

        var show = matchText && matchState;
        c.style.display = show ? '' : 'none';
        if (show) shown++;
    });

    var empty = document.getElementById('filter-empty');
    if (empty) empty.style.display = shown ? 'none' : 'block';
}

function setFilter(name, btn) {
    currentFilter = name;
    document.querySelectorAll('.fchip').forEach(function (b) { b.classList.remove('active'); });
    if (btn) btn.classList.add('active');
    filterCustomers();
}

/* مرتب‌سازی بر اساس نزدیک‌ترین مشتری به موقعیت فعلی */
function sortByDistance(btn) {
    var label = btn.textContent;
    btn.disabled = true;
    btn.textContent = '⏳ در حال یافتن موقعیت...';

    getPosition(function (lat0, lng0) {
        var list = document.getElementById('customer-list');
        var cards = Array.prototype.slice.call(list.querySelectorAll('.cust-card'));

        cards.forEach(function (c) {
            var lat = parseFloat(c.dataset.lat), lng = parseFloat(c.dataset.lng);
            if (isNaN(lat) || isNaN(lng)) { c.dataset.dist = '999999'; return; }
            /* فاصله تقریبی هاورساین بر حسب کیلومتر */
            var R = 6371, dLat = (lat - lat0) * Math.PI / 180, dLng = (lng - lng0) * Math.PI / 180;
            var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                    Math.cos(lat0 * Math.PI / 180) * Math.cos(lat * Math.PI / 180) *
                    Math.sin(dLng / 2) * Math.sin(dLng / 2);
            var d = R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            c.dataset.dist = String(d);

            var badge = c.querySelector('.dist-badge');
            if (!badge) {
                badge = document.createElement('div');
                badge.className = 'dist-badge';
                c.querySelector('.list-main').appendChild(badge);
            }
            badge.textContent = d < 1 ? '📍 ' + Math.round(d * 1000) + ' متر' : '📍 ' + d.toFixed(1) + ' کیلومتر';
        });

        cards.sort(function (x, y) { return parseFloat(x.dataset.dist) - parseFloat(y.dataset.dist); });
        cards.forEach(function (c) { list.appendChild(c); });

        btn.disabled = false;
        btn.textContent = '📍 نزدیک‌ترین ✓';
    }, function (reason) {
        btn.disabled = false;
        btn.textContent = label;
        alert(GEO_MESSAGES[reason] || GEO_MESSAGES.failed);
    });
}

/* جلوگیری از بسته شدن مودال هنگام کلیک روی لینک تماس/نقشه */
document.addEventListener('click', function (ev) {
    if (ev.target.closest && ev.target.closest('.vm-contact a')) {
        ev.stopPropagation();
    }
});
