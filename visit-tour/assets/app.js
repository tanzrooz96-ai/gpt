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

/* ---------- ثبت لوکیشن (صفحه مشتریان) ---------- */
function captureLocation() {
    var status = document.getElementById('geo-status');
    var btn = document.getElementById('btn-geo');
    if (!navigator.geolocation) {
        status.textContent = 'مرورگر شما از GPS پشتیبانی نمی‌کند';
        return;
    }
    btn.disabled = true;
    status.classList.remove('ok');
    status.textContent = '⏳ در حال دریافت لوکیشن...';
    navigator.geolocation.getCurrentPosition(
        function (pos) {
            document.getElementById('lat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('lng').value = pos.coords.longitude.toFixed(7);
            status.textContent = '✔ لوکیشن ثبت شد (دقت ' + Math.round(pos.coords.accuracy) + ' متر)';
            status.classList.add('ok');
            btn.disabled = false;
        },
        function (err) {
            status.textContent = '⚠ دریافت لوکیشن ناموفق بود. GPS و دسترسی مرورگر را بررسی کنید.';
            btn.disabled = false;
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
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

function submitVisit(ev) {
    ev.preventDefault();
    var form = document.getElementById('visit-form');
    var err = document.getElementById('vm-err');
    err.style.display = 'none';

    var fd = new FormData(form);
    var btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    btn.textContent = '⏳ در حال ثبت...';

    fetch('tour-run.php?tour=' + encodeURIComponent(fd.get('tour')), {
        method: 'POST',
        body: fd,
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
        btn.disabled = false;
        btn.textContent = '💾 ثبت ویزیت';
        if (!res.ok) {
            err.textContent = res.msg || 'خطا در ثبت';
            err.style.display = 'block';
            return;
        }
        /* به‌روزرسانی کارت و آمار */
        if (currentCard) {
            var bought = fd.get('bought') === '1';
            currentCard.classList.remove('bought', 'nobuy', 'pending');
            currentCard.classList.add(bought ? 'bought' : 'nobuy');
            currentCard.querySelector('.cust-status').textContent = bought ? '✅' : '❌';
            currentCard.dataset.visit = JSON.stringify({
                visit_type: fd.get('visit_type'),
                bought: bought ? 1 : 0,
                packages: parseInt(fd.get('packages') || '0', 10),
                no_buy_reason: fd.get('no_buy_reason') || '',
                note: fd.get('note') || '',
            });
        }
        if (res.stats) {
            document.getElementById('st-done').textContent = res.stats.v;
            document.getElementById('st-bought').textContent = res.stats.b;
            document.getElementById('st-nobuy').textContent = res.stats.v - res.stats.b;
            document.getElementById('st-pkg').textContent = res.stats.p;
        }
        closeVisitModal();
    })
    .catch(function () {
        btn.disabled = false;
        btn.textContent = '💾 ثبت ویزیت';
        err.textContent = 'خطا در ارتباط با سرور. اینترنت را بررسی کنید.';
        err.style.display = 'block';
    });
    return false;
}

/* جلوگیری از بسته شدن مودال هنگام کلیک روی لینک تماس/نقشه */
document.addEventListener('click', function (ev) {
    if (ev.target.closest && ev.target.closest('.vm-contact a')) {
        ev.stopPropagation();
    }
});
