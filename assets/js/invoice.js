/* ویزارد فاکتور — همه‌ی انواع کار به‌جز بارگیری (نوع ۴)
   مراحل: مشتری ← کالا ← قیمت ← پرداخت ← ارسال/توضیح ← مرور نهایی
   آفلاین-فرست: داده از IndexedDB، ثبت در صف با idempotency key */
(function () {
  'use strict';

  var root = document.getElementById('inv-app');
  if (!root) return;

  var App = window.App, J = window.Jalali;
  var WORK_TYPE = parseInt(root.dataset.workType, 10);
  var IS_DEBT = WORK_TYPE === 6;                       // دریافت بدهی: بدون کالا
  var ITEMS_OPTIONAL = [1, 2, 8].indexOf(WORK_TYPE) !== -1; // ویزیت/تحویل فاکتور می‌تواند بدون قلم باشد

  var PLACEHOLDER = 'data:image/svg+xml;utf8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">' +
    '<rect width="100" height="100" rx="12" fill="#9aa3b5" fill-opacity="0.16"/>' +
    '<path d="M50 26 26 38v24l24 12 24-12V38z" fill="none" stroke="#9aa3b5" stroke-opacity="0.75" stroke-width="3"/>' +
    '<path d="M26 38l24 12 24-12M50 50v24" fill="none" stroke="#9aa3b5" stroke-opacity="0.75" stroke-width="3"/></svg>'
  );

  var data = null; // bootstrap: products, customers, limits, features
  var state = {
    step: 0,
    customer: null,        // {id,name} یا {isNew:true,name,phone,address}
    qty: {},               // productId → تعداد
    price: {},             // productId → قیمت واحد
    pay: { cash: 0, card: 0, transfer: 0 },
    discount: 0,
    debt: 0,
    delivery: 'normal',
    notes: '',
    done: null             // نتیجه‌ی ثبت
  };

  var STEPS = IS_DEBT
    ? ['customer', 'payment', 'notes', 'review']
    : ['customer', 'products', 'prices', 'payment', 'notes', 'review'];

  /* ---------- ابزار ---------- */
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
  function itemsList() {
    var out = [];
    Object.keys(state.qty).forEach(function (pid) {
      var q = state.qty[pid];
      if (q > 0) {
        var p = data.products.find(function (x) { return x.id == pid; });
        if (p) out.push({ product: p, qty: q, price: state.price[pid] || 0 });
      }
    });
    return out;
  }
  function total() {
    return itemsList().reduce(function (s, it) { return s + it.qty * it.price; }, 0);
  }
  function paidSum() {
    return (state.pay.cash | 0) + (state.pay.card | 0) + (state.pay.transfer | 0);
  }

  /* ---------- ناوبری مراحل (سازگار با دکمه‌ی بازگشت گوشی) ---------- */
  // مراحلی که در وضعیت فعلی معنا ندارند (مثلاً قیمت/پرداخت وقتی قلمی نیست) رد می‌شوند
  function isSkipped(name) {
    if (name === 'prices') return itemsList().length === 0;
    if (name === 'payment') return !IS_DEBT && total() === 0;
    return false;
  }
  function goTo(step) {
    if (step > state.step) history.pushState({ invStep: step }, '');
    state.step = step;
    render();
    window.scrollTo({ top: 0 });
  }
  function next() {
    var j = state.step + 1;
    while (j < STEPS.length - 1 && isSkipped(STEPS[j])) j++;
    goTo(j);
  }

  window.AppPop = function () {
    if (state.done) { history.back(); return; } // بعد از ثبت، back خروج است
    if (state.step > 0) {
      var j = state.step - 1;
      while (j > 0 && isSkipped(STEPS[j])) j--;
      state.step = j;
      render();
    }
  };
  // دکمه‌ی بازگشت نوار بالا: اول مرحله‌ی قبل
  var topBack = document.querySelector('[data-back]');
  if (topBack) {
    topBack.addEventListener('click', function (e) {
      if (state.step > 0 && !state.done) { e.preventDefault(); history.back(); }
    });
  }

  function renderSteps() {
    var bar = document.getElementById('inv-steps');
    bar.innerHTML = '';
    for (var i = 0; i < STEPS.length; i++) {
      bar.appendChild(el('<div class="step-dot' + (i <= state.step ? ' done' : '') + '"></div>'));
    }
  }

  /* ---------- بارگذاری داده (آنلاین → کش، آفلاین → از کش) ---------- */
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

  /* ---------- مرحله‌ی ۱: مشتری ---------- */
  function renderCustomer(body) {
    body.appendChild(el(
      '<div class="card glass">' +
      '<div class="field"><label>جست‌وجوی مشتری (نام یا تلفن)</label>' +
      '<div class="row"><input class="input grow" id="cu-q" placeholder="مثلاً سوپر مارکت رضا…" autocomplete="off"></div></div>' +
      '<div id="cu-list"></div>' +
      '<button class="btn btn-ghost btn-block mt" id="cu-new"><svg class="ic"><use href="#i-plus"/></svg> ثبت مشتری جدید</button>' +
      '</div>'
    ));
    var listEl = body.querySelector('#cu-list');
    var input = body.querySelector('#cu-q');

    function show(q) {
      q = (q || '').trim();
      var qn = J.enDigits(q);
      var rows = data.customers.filter(function (c) {
        return !q || (c.name && c.name.indexOf(q) !== -1) || (c.phone && c.phone.indexOf(qn) !== -1);
      }).slice(0, 30);
      listEl.innerHTML = '';
      if (!rows.length) {
        listEl.appendChild(el('<p class="hint center mt">مشتری‌ای پیدا نشد — از دکمه‌ی زیر ثبتش کنید.</p>'));
        return;
      }
      rows.forEach(function (c) {
        var item = el('<button class="list-item glass" style="width:100%;text-align:right;border:none;cursor:pointer">' +
          '<div class="grow"><div class="list-title">' + esc(c.name) + '</div>' +
          '<div class="list-sub num">' + (c.phone ? J.faDigits(esc(c.phone)) : 'بدون تلفن') + '</div></div>' +
          '<svg class="ic" style="color:var(--amber)"><use href="#i-back"/></svg></button>');
        item.addEventListener('click', function () {
          state.customer = { id: c.id, name: c.name };
          next();
        });
        listEl.appendChild(item);
      });
    }
    input.addEventListener('input', function () { show(input.value); });
    show('');

    body.querySelector('#cu-new').addEventListener('click', function () {
      var wrap = el(
        '<div><h3>مشتری جدید</h3>' +
        '<div class="field"><label>نام <span style="color:var(--red)">*</span></label><input class="input" id="nc-name"></div>' +
        '<div class="field"><label>تلفن (اختیاری)</label><input class="input input-num" id="nc-phone" inputmode="tel"></div>' +
        '<div class="field"><label>آدرس (اختیاری)</label><input class="input" id="nc-addr"></div>' +
        '<div class="modal-actions"><button class="btn btn-ghost" data-no>انصراف</button>' +
        '<button class="btn btn-primary" data-yes>ثبت و ادامه</button></div></div>'
      );
      var m = App.openModal(wrap);
      wrap.querySelector('[data-no]').addEventListener('click', function () { m.close(); });
      wrap.querySelector('[data-yes]').addEventListener('click', function () {
        var name = wrap.querySelector('#nc-name').value.trim();
        if (!name) { App.toast('نام مشتری الزامی است', 'err'); return; }
        state.customer = {
          isNew: true,
          name: name,
          phone: J.enDigits(wrap.querySelector('#nc-phone').value.trim()),
          address: wrap.querySelector('#nc-addr').value.trim()
        };
        m.close();
        next();
      });
    });
  }

  /* ---------- مرحله‌ی ۲: انتخاب کالا (لحظه‌ی امضادار) ---------- */
  function renderProducts(body) {
    var grid = el('<div class="product-grid"></div>');
    data.products.forEach(function (p) {
      var q = state.qty[p.id] || 0;
      var card = el(
        '<div class="p-card' + (q > 0 ? ' selected' : '') + '" data-pid="' + p.id + '">' +
        '<span class="p-qty-badge num" ' + (q > 0 ? '' : 'hidden') + '>' + J.faDigits(q) + '</span>' +
        '<button class="p-clear" type="button" aria-label="حذف" ' + (q > 0 ? '' : 'hidden') + '><svg class="ic"><use href="#i-x"/></svg></button>' +
        '<img class="p-card-img" loading="lazy" src="' + (p.image_path ? App.BASE + '/' + esc(p.image_path) : PLACEHOLDER) + '" alt="">' +
        '<div class="p-card-name">' + esc(p.name) + '</div>' +
        '<input class="p-qty-input num" inputmode="numeric" placeholder="تعداد" aria-label="تعداد ' + esc(p.name) + '" value="' + (q > 0 ? q : '') + '">' +
        '</div>'
      );
      var badge = card.querySelector('.p-qty-badge');
      var clearBtn = card.querySelector('.p-clear');
      var qtyInput = card.querySelector('.p-qty-input');

      function setQty(n, pulse) {
        n = Math.max(0, Math.min(100000, n | 0));
        state.qty[p.id] = n;
        badge.hidden = n === 0;
        clearBtn.hidden = n === 0;
        badge.textContent = J.faDigits(n);
        card.classList.toggle('selected', n > 0);
        if (document.activeElement !== qtyInput) qtyInput.value = n > 0 ? n : '';
        if (pulse && n > 0) {
          badge.classList.remove('pulse');
          void badge.offsetWidth; // ری‌استارت انیمیشن
          badge.classList.add('pulse');
        }
        updateBar();
      }

      // هر تپ روی کارت = +۱ (پالس روی دایره‌ی سبز)
      card.querySelector('.p-card-img').addEventListener('click', function () { setQty((state.qty[p.id] || 0) + 1, true); });
      card.querySelector('.p-card-name').addEventListener('click', function () { setQty((state.qty[p.id] || 0) + 1, true); });
      // ضربدر قرمز = صفر کردن قلم
      clearBtn.addEventListener('click', function (e) { e.stopPropagation(); setQty(0); });
      // فیلد متنی برای اعداد بزرگ (۱۰، ۵۰، ۲۰۰…)
      qtyInput.addEventListener('input', function () {
        var v = parseInt(J.enDigits(qtyInput.value).replace(/\D/g, ''), 10) || 0;
        setQty(v);
      });
      qtyInput.addEventListener('click', function (e) { e.stopPropagation(); });

      grid.appendChild(card);
    });
    body.appendChild(grid);

    var bar = el(
      '<div class="sticky-actions glass">' +
      '<div class="grow" style="padding-inline-start:6px"><div class="list-sub">اقلام انتخابی</div>' +
      '<div class="list-title num" id="sel-count">۰ قلم</div></div>' +
      '<button class="btn btn-primary" id="go-next">ادامه</button></div>'
    );
    body.appendChild(bar);

    function updateBar() {
      var n = itemsList().length;
      body.querySelector('#sel-count').textContent = J.faDigits(n) + ' قلم';
      body.querySelector('#go-next').disabled = !ITEMS_OPTIONAL && n === 0;
    }
    updateBar();

    bar.querySelector('#go-next').addEventListener('click', function () {
      if (itemsList().length === 0 && !ITEMS_OPTIONAL) {
        App.toast('حداقل یک کالا انتخاب کنید', 'err');
        return;
      }
      next(); // مراحل بی‌معنا (قیمت/پرداخت بدون قلم) خودکار رد می‌شوند
    });
  }

  /* ---------- مرحله‌ی ۳: قیمت واحد هر قلم ---------- */
  function renderPrices(body) {
    var card = el('<div class="card glass"></div>');
    itemsList().forEach(function (it) {
      var row = el(
        '<div class="line-row">' +
        '<div class="line-name">' + esc(it.product.name) +
        '<div class="line-qty num">' + J.faDigits(it.qty) + ' عدد</div></div>' +
        '<input class="input price-input num" data-money inputmode="numeric" placeholder="قیمت واحد" ' +
        'value="' + (it.price > 0 ? Number(it.price).toLocaleString('en-US').replace(/,/g, '٬') : '') + '">' +
        '</div>'
      );
      var inp = row.querySelector('input');
      if (it.price > 0) inp.dataset.raw = String(it.price);
      App.attachMoneyInput(inp);
      inp.addEventListener('input', function () {
        state.price[it.product.id] = App.moneyValue(inp);
        card.querySelector('#pr-total').textContent = J.money(total()) + ' تومان';
      });
      card.appendChild(row);
    });
    card.appendChild(el('<div class="total-bar"><span>جمع کل</span><span class="num accent-amber" id="pr-total">' + J.money(total()) + ' تومان</span></div>'));
    body.appendChild(card);

    var bar = el('<div class="sticky-actions glass"><button class="btn btn-ghost" id="go-back">قبلی</button>' +
      '<button class="btn btn-primary grow" id="go-next">ادامه</button></div>');
    body.appendChild(bar);
    bar.querySelector('#go-back').addEventListener('click', function () { history.back(); });
    bar.querySelector('#go-next').addEventListener('click', function () {
      var bad = itemsList().some(function (it) { return !(it.price > 0); });
      if (bad) { App.toast('قیمت واحد همه‌ی اقلام را وارد کنید', 'err'); return; }
      next();
    });
  }

  /* ---------- مرحله‌ی ۴: پرداخت ---------- */
  function renderPayment(body) {
    var t = total();
    var head = IS_DEBT
      ? '<div class="field"><label>مبلغ دریافتی بابت بدهی مشتری</label></div>'
      : '<div class="total-bar" style="padding-top:0"><span>مبلغ فاکتور</span><span class="num accent-amber">' + J.money(t) + ' تومان</span></div>';

    var card = el(
      '<div class="card glass">' + head +
      '<div class="field"><label>نقدی</label><input class="input input-num" data-money inputmode="numeric" id="pay-cash" placeholder="۰"></div>' +
      '<div class="field"><label>کارت‌خوان</label><input class="input input-num" data-money inputmode="numeric" id="pay-card" placeholder="۰"></div>' +
      '<div class="field"><label>حواله بانکی</label><input class="input input-num" data-money inputmode="numeric" id="pay-transfer" placeholder="۰"></div>' +
      '<hr class="divider">' +
      '<div class="total-bar" style="font-size:.95rem"><span>جمع پرداخت</span><span class="num" id="pay-sum">۰ تومان</span></div>' +
      (IS_DEBT ? '' : '<div class="total-bar" style="font-size:.95rem"><span>باقی‌مانده</span><span class="num accent-teal" id="pay-rem"></span></div>') +
      '</div>'
    );
    body.appendChild(card);

    ['cash', 'card', 'transfer'].forEach(function (k) {
      var inp = card.querySelector('#pay-' + k);
      if (state.pay[k] > 0) {
        inp.dataset.raw = String(state.pay[k]);
        inp.value = Number(state.pay[k]).toLocaleString('en-US').replace(/,/g, '٬');
      }
      App.attachMoneyInput(inp);
      inp.addEventListener('input', function () {
        state.pay[k] = App.moneyValue(inp);
        refresh();
      });
    });

    function refresh() {
      var s = paidSum();
      card.querySelector('#pay-sum').textContent = J.money(s) + ' تومان';
      if (!IS_DEBT) {
        var rem = t - s;
        var remEl = card.querySelector('#pay-rem');
        remEl.textContent = J.money(Math.abs(rem)) + ' تومان' + (rem < 0 ? ' (بیشتر از فاکتور!)' : '');
        remEl.className = 'num ' + (rem < 0 ? 'accent-red' : rem === 0 ? 'accent-green' : 'accent-teal');
      }
    }
    refresh();

    var bar = el('<div class="sticky-actions glass"><button class="btn btn-ghost" id="go-back">قبلی</button>' +
      '<button class="btn btn-primary grow" id="go-next">ادامه</button></div>');
    body.appendChild(bar);
    bar.querySelector('#go-back').addEventListener('click', function () { history.back(); });

    bar.querySelector('#go-next').addEventListener('click', function () {
      var s = paidSum();
      if (IS_DEBT) {
        if (s <= 0) { App.toast('مبلغ دریافتی را وارد کنید', 'err'); return; }
        state.discount = 0; state.debt = 0;
        next();
        return;
      }
      if (s > t) { App.toast('جمع پرداخت از مبلغ فاکتور بیشتر است', 'err'); return; }
      var rem = t - s;
      if (rem === 0) { state.debt = 0; state.discount = 0; next(); return; }

      // مانده حساب کنم یا تخفیف بدم؟
      var wrap = el(
        '<div><h3>باقی‌مانده: <span class="num accent-amber">' + J.money(rem) + ' تومان</span></h3>' +
        '<p style="font-size:.9rem;color:var(--text-dim)">مانده حساب کنم یا تخفیف بدم؟</p>' +
        '<div class="modal-actions">' +
        '<button class="btn btn-teal" data-debt>مانده حساب کن</button>' +
        '<button class="btn btn-ghost" data-disc>تخفیف بده</button>' +
        '</div></div>'
      );
      var m = App.openModal(wrap);
      wrap.querySelector('[data-debt]').addEventListener('click', function () {
        state.debt = rem; state.discount = 0;
        m.close();
        setTimeout(next, 60);
      });
      wrap.querySelector('[data-disc]').addEventListener('click', function () {
        m.close();
        setTimeout(function () {
          App.confirm('مطمئنی می‌خوای <b class="num">' + J.money(rem) + ' تومان</b> تخفیف بدی؟',
            { title: 'تایید تخفیف', yesText: 'بله، تخفیف بده', danger: true }
          ).then(function (yes) {
            if (!yes) return;
            state.discount = rem; state.debt = 0;
            var maxDisc = data.limits && data.limits.enabled ? data.limits.max_discount : 0;
            if (maxDisc > 0 && rem > maxDisc) {
              App.toast('تخفیف از سقف مجاز بیشتر است؛ ثبت با تایید سرپرست انجام می‌شود');
            }
            next();
          });
        }, 80);
      });
    });
  }

  /* ---------- مرحله‌ی ۵: زمان ارسال + توضیحات ---------- */
  function renderNotes(body) {
    var hasItems = itemsList().length > 0;
    var card = el(
      '<div class="card glass">' +
      (hasItems && !IS_DEBT
        ? '<div class="field"><label>زمان ارسال</label><div class="seg" id="dl-seg">' +
          '<button type="button" data-v="normal">ارسال معمولی</button>' +
          '<button type="button" data-v="urgent">فوری</button>' +
          '<button type="button" data-v="tomorrow">فردا ارسال شود</button>' +
          '</div></div>'
        : '') +
      '<div class="field"><label>توضیحات (اختیاری)</label>' +
      '<textarea class="input" id="inv-notes" placeholder="هر نکته‌ای درباره‌ی این ' + (IS_DEBT ? 'دریافت' : 'فاکتور') + '…"></textarea></div>' +
      '</div>'
    );
    body.appendChild(card);
    var seg = card.querySelector('#dl-seg');
    if (seg) {
      function paint() {
        seg.querySelectorAll('button').forEach(function (b) {
          b.classList.toggle('on', b.dataset.v === state.delivery);
        });
      }
      seg.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (b) { state.delivery = b.dataset.v; paint(); }
      });
      paint();
    }
    var ta = card.querySelector('#inv-notes');
    ta.value = state.notes;
    ta.addEventListener('input', function () { state.notes = ta.value; });

    var bar = el('<div class="sticky-actions glass"><button class="btn btn-ghost" id="go-back">قبلی</button>' +
      '<button class="btn btn-primary grow" id="go-next">مرور نهایی</button></div>');
    body.appendChild(bar);
    bar.querySelector('#go-back').addEventListener('click', function () { history.back(); });
    bar.querySelector('#go-next').addEventListener('click', next);
  }

  /* ---------- مرحله‌ی ۶: مرور نهایی و ثبت ---------- */
  function renderReview(body) {
    var t = total();
    var items = itemsList();
    var payRows = ['cash', 'card', 'transfer'].filter(function (k) { return state.pay[k] > 0; });
    var METHODS = { cash: 'نقدی', card: 'کارت‌خوان', transfer: 'حواله بانکی' };
    var needsApproval = false;
    if (data.limits && data.limits.enabled && !IS_DEBT) {
      if (data.limits.max_discount > 0 && state.discount > data.limits.max_discount) needsApproval = true;
      if (data.limits.min_unit_price > 0 && items.some(function (it) { return it.price < data.limits.min_unit_price; })) needsApproval = true;
    }

    var html = '<div class="card glass">' +
      '<h3 style="margin-bottom:12px">' + esc(root.dataset.workTitle) + '</h3>' +
      '<div class="line-row"><div class="line-name">مشتری</div><b>' + esc(state.customer.name) + (state.customer.isNew ? ' <span class="badge badge-gold">جدید</span>' : '') + '</b></div>';

    items.forEach(function (it) {
      html += '<div class="line-row"><div class="line-name">' + esc(it.product.name) +
        '<div class="line-qty num">' + J.faDigits(it.qty) + ' × ' + J.money(it.price) + '</div></div>' +
        '<span class="num">' + J.money(it.qty * it.price) + '</span></div>';
    });
    if (items.length) {
      html += '<div class="total-bar"><span>جمع کل</span><span class="num accent-amber">' + J.money(t) + ' تومان</span></div><hr class="divider">';
    }
    payRows.forEach(function (k) {
      html += '<div class="line-row"><div class="line-name">' + METHODS[k] + '</div><span class="num accent-green">' + J.money(state.pay[k]) + '</span></div>';
    });
    if (IS_DEBT) {
      html += '<div class="total-bar"><span>جمع دریافتی بابت بدهی</span><span class="num accent-gold">' + J.money(paidSum()) + ' تومان</span></div>';
    }
    if (state.debt > 0) {
      html += '<div class="line-row"><div class="line-name">مانده (به حساب مشتری)</div><span class="num accent-teal">' + J.money(state.debt) + '</span></div>';
    }
    if (state.discount > 0) {
      html += '<div class="line-row"><div class="line-name">تخفیف</div><span class="num accent-red">' + J.money(state.discount) + '</span></div>';
    }
    if (items.length && !IS_DEBT) {
      var DELIV = { normal: 'ارسال معمولی', urgent: 'فوری', tomorrow: 'فردا ارسال شود' };
      html += '<div class="line-row"><div class="line-name">زمان ارسال</div><span>' + DELIV[state.delivery] + '</span></div>';
    }
    if (state.notes.trim()) {
      html += '<div class="line-row"><div class="line-name">توضیحات</div><span style="font-size:.85rem;max-width:60%;white-space:normal">' + esc(state.notes.trim()) + '</span></div>';
    }
    if (needsApproval) {
      html += '<div class="badge badge-pending mt" style="display:block;text-align:center;padding:9px">این ثبت نیازمند تایید سرپرست خواهد بود (خارج از حدود مجاز)</div>';
    }
    html += '</div>';
    body.appendChild(el(html));

    var bar = el('<div class="sticky-actions glass"><button class="btn btn-ghost" id="go-back">ویرایش</button>' +
      '<button class="btn btn-primary grow" id="submit-inv"><svg class="ic"><use href="#i-check"/></svg> ثبت قطعی</button></div>');
    body.appendChild(bar);
    bar.querySelector('#go-back').addEventListener('click', function () { history.back(); });
    bar.querySelector('#submit-inv').addEventListener('click', submit);
  }

  function buildPayload() {
    var payload = {
      work_type: WORK_TYPE,
      idempotency_key: window.OfflineQueue.uuid(),
      items: itemsList().map(function (it) {
        return { product_id: it.product.id, qty: it.qty, unit_price: it.price };
      }),
      payments: ['cash', 'card', 'transfer'].filter(function (k) { return state.pay[k] > 0; })
        .map(function (k) { return { method: k, amount: state.pay[k] }; }),
      discount_amount: state.discount,
      debt_amount: state.debt,
      delivery: state.delivery,
      notes: state.notes.trim()
    };
    if (state.customer.isNew) {
      payload.new_customer = { name: state.customer.name, phone: state.customer.phone, address: state.customer.address };
    } else {
      payload.customer_id = state.customer.id;
    }
    return payload;
  }

  var submitting = false;
  function submit() {
    if (submitting) return;
    submitting = true;
    var btn = document.getElementById('submit-inv');
    if (btn) { btn.disabled = true; btn.textContent = 'در حال ثبت…'; }
    var payload = buildPayload();

    App.api('/api/invoices.php', { json: payload }).then(function (res) {
      state.done = { no: res.invoice_no, queued: false, approval: res.requires_approval };
      render();
    }).catch(function (err) {
      // خطای اعتبارسنجی: نمایش بده و اجازه‌ی اصلاح بده
      if (err.status && err.status >= 400 && err.status < 500) {
        App.toast(err.message || 'خطا در ثبت', 'err');
        submitting = false;
        if (btn) { btn.disabled = false; btn.innerHTML = '<svg class="ic"><use href="#i-check"/></svg> ثبت قطعی'; }
        return;
      }
      // آفلاین یا خطای شبکه: در صف بگذار
      window.OfflineQueue.enqueue('/api/invoices.php', payload).then(function () {
        state.done = { queued: true };
        render();
      });
    });
  }

  function renderDone(body) {
    var d = state.done;
    body.appendChild(el(
      '<div class="card glass empty-state">' +
      '<svg class="ic" style="width:52px;height:52px;color:var(--green);margin:0 auto 10px"><use href="#i-check"/></svg>' +
      (d.queued
        ? '<h3>در صف ارسال ذخیره شد</h3><p class="hint mt">اتصال که برقرار شود، خودکار ثبت می‌شود.</p>'
        : '<h3>ثبت شد — ' + esc(d.no || '') + '</h3>' +
          (d.approval ? '<p class="hint mt">به‌دلیل عبور از حدود مجاز، منتظر تایید سرپرست می‌ماند.</p>' : '<p class="hint mt">وضعیت: در دست بررسی</p>')) +
      '<div class="row mt" style="justify-content:center">' +
      '<a class="btn btn-primary" href="' + App.BASE + '/invoice.php?type=' + WORK_TYPE + '">ثبت جدید</a>' +
      '<a class="btn btn-ghost" href="' + App.BASE + '/dashboard.php">خانه</a>' +
      '</div></div>'
    ));
  }

  /* ---------- رندر ---------- */
  function render() {
    renderSteps();
    var body = document.getElementById('inv-body');
    body.innerHTML = '';
    if (state.done) { renderDone(body); return; }
    switch (STEPS[state.step]) {
      case 'customer': renderCustomer(body); break;
      case 'products': renderProducts(body); break;
      case 'prices':   renderPrices(body); break;
      case 'payment':  renderPayment(body); break;
      case 'notes':    renderNotes(body); break;
      case 'review':   renderReview(body); break;
    }
  }

  load().then(render).catch(function (e) {
    document.getElementById('inv-body').innerHTML =
      '<div class="card glass empty-state"><p>' + esc(e.message) + '</p>' +
      '<button class="btn btn-ghost" onclick="location.reload()">تلاش مجدد</button></div>';
  });
})();
