/* ثبت بارگیری روزانه (نوع ۴): تحویل‌گیرنده + گرید کالا با شمارنده — آفلاین‌پذیر */
(function () {
  'use strict';

  var root = document.getElementById('lo-app');
  if (!root) return;

  var App = window.App, J = window.Jalali;
  var data = null;
  var state = { assignee: null, assigneeName: '', qty: {}, notes: '', done: false };

  var PLACEHOLDER = 'data:image/svg+xml;utf8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">' +
    '<rect width="100" height="100" rx="12" fill="#9aa3b5" fill-opacity="0.16"/>' +
    '<path d="M50 26 26 38v24l24 12 24-12V38z" fill="none" stroke="#9aa3b5" stroke-opacity="0.75" stroke-width="3"/>' +
    '<path d="M26 38l24 12 24-12M50 50v24" fill="none" stroke="#9aa3b5" stroke-opacity="0.75" stroke-width="3"/></svg>'
  );

  function el(html) {
    var t = document.createElement('template');
    t.innerHTML = html.trim();
    return t.content.firstChild;
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function items() {
    var out = [];
    Object.keys(state.qty).forEach(function (pid) {
      if (state.qty[pid] > 0) {
        var p = data.products.find(function (x) { return x.id == pid; });
        if (p) out.push({ product_id: p.id, name: p.name, qty: state.qty[pid] });
      }
    });
    return out;
  }

  function load() {
    return App.api('/api/bootstrap.php').then(function (res) {
      data = res;
      return window.IDBCache.set('bootstrap', res);
    }).catch(function () {
      return window.IDBCache.get('bootstrap').then(function (cached) {
        if (!cached) throw new Error('داده‌ای در دسترس نیست — یک‌بار آنلاین وارد شوید');
        data = cached;
      });
    });
  }

  function render() {
    var body = document.getElementById('lo-body');
    body.innerHTML = '';
    if (state.done) {
      body.appendChild(el(
        '<div class="card glass empty-state">' +
        '<svg class="ic" style="width:52px;height:52px;color:var(--green);margin:0 auto 10px"><use href="#i-check"/></svg>' +
        '<h3>' + (state.done === 'queued' ? 'در صف ارسال ذخیره شد' : 'بارگیری ثبت شد') + '</h3>' +
        '<div class="row mt" style="justify-content:center">' +
        '<a class="btn btn-primary" href="' + App.BASE + '/loadout.php">ثبت جدید</a>' +
        '<a class="btn btn-ghost" href="' + App.BASE + '/dashboard.php">خانه</a></div></div>'
      ));
      return;
    }

    var options = data.employees.map(function (e) {
      return '<option value="' + e.id + '">' + esc(e.full_name) + '</option>';
    }).join('');
    var card = el(
      '<div class="card glass mb">' +
      '<div class="field"><label>تحویل‌گیرنده (ویزیتور/راننده)</label>' +
      '<select class="input" id="lo-assignee"><option value="">— انتخاب از کارمندان —</option>' + options + '</select></div>' +
      '<div class="field"><label>یا نام آزاد (اگر در لیست نیست)</label>' +
      '<input class="input" id="lo-name" placeholder="مثلاً راننده‌ی موقت…"></div>' +
      '</div>'
    );
    body.appendChild(card);
    card.querySelector('#lo-assignee').addEventListener('change', function () {
      state.assignee = this.value ? parseInt(this.value, 10) : null;
    });
    card.querySelector('#lo-name').addEventListener('input', function () {
      state.assigneeName = this.value;
    });

    var grid = el('<div class="product-grid"></div>');
    data.products.forEach(function (p) {
      var q = state.qty[p.id] || 0;
      var c = el(
        '<div class="p-card' + (q > 0 ? ' selected' : '') + '">' +
        '<span class="p-qty-badge num"' + (q > 0 ? '' : ' hidden') + '>' + J.faDigits(q) + '</span>' +
        '<button class="p-clear" type="button"' + (q > 0 ? '' : ' hidden') + '><svg class="ic"><use href="#i-x"/></svg></button>' +
        '<img class="p-card-img" loading="lazy" src="' + (p.image_path ? App.BASE + '/' + esc(p.image_path) : PLACEHOLDER) + '" alt="">' +
        '<div class="p-card-name">' + esc(p.name) + '</div>' +
        '<input class="p-qty-input num" inputmode="numeric" placeholder="تعداد" value="' + (q > 0 ? q : '') + '">' +
        '</div>'
      );
      var badge = c.querySelector('.p-qty-badge');
      var clr = c.querySelector('.p-clear');
      var inp = c.querySelector('.p-qty-input');
      function setQty(n, pulse) {
        n = Math.max(0, Math.min(100000, n | 0));
        state.qty[p.id] = n;
        badge.hidden = n === 0;
        clr.hidden = n === 0;
        badge.textContent = J.faDigits(n);
        c.classList.toggle('selected', n > 0);
        if (document.activeElement !== inp) inp.value = n > 0 ? n : '';
        if (pulse && n > 0) {
          badge.classList.remove('pulse');
          void badge.offsetWidth;
          badge.classList.add('pulse');
        }
      }
      c.querySelector('.p-card-img').addEventListener('click', function () { setQty((state.qty[p.id] || 0) + 1, true); });
      c.querySelector('.p-card-name').addEventListener('click', function () { setQty((state.qty[p.id] || 0) + 1, true); });
      clr.addEventListener('click', function (e) { e.stopPropagation(); setQty(0); });
      inp.addEventListener('input', function () {
        setQty(parseInt(J.enDigits(inp.value).replace(/\D/g, ''), 10) || 0);
      });
      grid.appendChild(c);
    });
    body.appendChild(grid);

    var notes = el('<div class="card glass mt"><div class="field" style="margin:0"><label>توضیحات (اختیاری)</label>' +
      '<textarea class="input" id="lo-notes"></textarea></div></div>');
    body.appendChild(notes);
    notes.querySelector('#lo-notes').addEventListener('input', function () { state.notes = this.value; });

    var bar = el('<div class="sticky-actions glass">' +
      '<button class="btn btn-primary btn-block" id="lo-submit"><svg class="ic"><use href="#i-check"/></svg> ثبت بارگیری</button></div>');
    body.appendChild(bar);
    bar.querySelector('#lo-submit').addEventListener('click', submit);
  }

  var submitting = false;
  function submit() {
    if (submitting) return;
    if (!state.assignee && !state.assigneeName.trim()) {
      App.toast('تحویل‌گیرنده را مشخص کنید', 'err');
      return;
    }
    var list = items();
    if (!list.length) {
      App.toast('حداقل یک کالا انتخاب کنید', 'err');
      return;
    }
    submitting = true;
    var payload = {
      idempotency_key: window.OfflineQueue.uuid(),
      assignee_id: state.assignee || 0,
      assignee_name: state.assigneeName.trim(),
      items: list.map(function (i) { return { product_id: i.product_id, qty: i.qty }; }),
      notes: state.notes.trim()
    };
    App.api('/api/loadouts.php', { json: payload }).then(function () {
      state.done = true;
      render();
    }).catch(function (err) {
      if (err.status && err.status >= 400 && err.status < 500) {
        App.toast(err.message || 'خطا در ثبت', 'err');
        submitting = false;
        return;
      }
      window.OfflineQueue.enqueue('/api/loadouts.php', payload).then(function () {
        state.done = 'queued';
        render();
      });
    });
  }

  load().then(render).catch(function (e) {
    document.getElementById('lo-body').innerHTML =
      '<div class="card glass empty-state"><p>' + esc(e.message) + '</p></div>';
  });
})();
