/* =====================================================================
   منطق UI فاکتور — شش مرحله، گرید کالا، پرداخت ترکیبی، مرور نهایی.
   ===================================================================== */
'use strict';

(() => {

const CFG = JSON.parse(document.getElementById('taskConfig').textContent);
const $  = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];

// ---------------------------------------------------------------------
// وضعیت فاکتور
// ---------------------------------------------------------------------
const state = {
  step: 1,
  customer: null,                 // {id, name, phone, address, debt}
  items: new Map(),               // productId → {qty, price}
  discount: 0,
  remainderChoice: null,          // 'balance' | 'discount'
  payMode: 'cash',
  payments: [],
  delivery: 'normal',
  note: '',
  submitting: false
};

// ترتیب مراحل؛ برای «دریافت پول بابت بدهی» مرحله کالا حذف می‌شود
const STEPS = CFG.paymentOnly ? [1, 3, 4, 5, 6] : [1, 2, 3, 4, 5, 6];

// =====================================================================
// ناوبری مراحل
// =====================================================================
function showStep(n, viaHistory) {
  state.step = n;

  $$('.step').forEach(s => s.classList.toggle('hidden', +s.dataset.step !== n));

  const idx = STEPS.indexOf(n);
  $$('#stepBar li').forEach((li, i) => {
    li.classList.toggle('done',   i < idx);
    li.classList.toggle('active', i === idx);
  });

  if (n === 3) { refreshPayment(); }
  if (n === 6) { renderReview(); }

  // فوکوس به ابتدای مرحله برای کاربر کیبورد/اسکرین‌ریدر
  const sec = $('.step[data-step="' + n + '"]');
  if (sec) {
    window.scrollTo({ top: 0, behavior: 'smooth' });
    const h = sec.querySelector('h2');
    if (h) { h.setAttribute('tabindex', '-1'); if (!viaHistory) { h.focus({ preventScroll: true }); } }
  }
}

function goNext() {
  const err = validateStep(state.step);
  if (err) { App.toast(err, 'error'); return; }

  const idx = STEPS.indexOf(state.step);
  if (idx < 0 || idx >= STEPS.length - 1) { return; }

  const from = state.step;
  const to   = STEPS[idx + 1];

  // ثبت در history تا دکمه بازگشت گوشی به مرحله قبل برگردد، نه خروج از سایت.
  // onRestore هم داده می‌شود تا دکمه «جلو» دقیقاً همین مرحله را برگرداند.
  App.pushOverlay('step:' + to,
    () => showStep(from, true),
    () => showStep(to, true));
  showStep(to);
}

function goPrev() {
  const idx = STEPS.indexOf(state.step);
  if (idx > 0) { App.popOverlay('step:' + state.step); }
}

function validateStep(n) {
  if (n === 1 && !state.customer) { return 'ابتدا مشتری را انتخاب کنید.'; }

  if (n === 2) {
    if (state.items.size === 0 && !CFG.allowEmpty) {
      return 'حداقل یک کالا انتخاب کنید.';
    }
    for (const [id, it] of state.items) {
      if (!(it.price > 0)) {
        const card = $('.product-card[data-id="' + id + '"]');
        if (card) {
          card.querySelector('.price-input').classList.add('missing');
          card.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
        return 'قیمت واحد همه کالاهای انتخاب‌شده را وارد کنید.';
      }
    }
  }

  if (n === 3) {
    const t = totals();
    if (CFG.paymentOnly && t.paid <= 0) { return 'مبلغ دریافتی را وارد کنید.'; }
    if (t.paid > t.total + 0.005 && !CFG.paymentOnly) {
      return 'مبلغ پرداختی از جمع فاکتور بیشتر است.';
    }
    if (t.remain > 0.005 && !state.remainderChoice && !CFG.paymentOnly) {
      return 'برای مبلغ باقیمانده، «مانده حساب» یا «تخفیف» را انتخاب کنید.';
    }
  }

  return null;
}

// =====================================================================
// محاسبات مالی — تنها مرجع اعداد در کل صفحه
// =====================================================================
function subtotal() {
  let s = 0;
  for (const it of state.items.values()) { s += it.qty * it.price; }
  return Math.round(s * 100) / 100;
}

function totals() {
  const sub   = CFG.paymentOnly ? 0 : subtotal();
  const disc  = Math.min(state.discount, sub);
  const total = Math.round((sub - disc) * 100) / 100;
  const paid  = paidAmount();
  return {
    sub,
    discount: disc,
    total,
    paid,
    remain: Math.round((total - paid) * 100) / 100
  };
}

function paidAmount() {
  if (state.payMode === 'mixed') {
    return App.num($('#mixCash').dataset.value || $('#mixCash').value)
         + App.num($('#mixPos').dataset.value || $('#mixPos').value)
         + App.num($('#mixTransfer').dataset.value || $('#mixTransfer').value);
  }
  const el = $('#payAmount');
  return App.num(el.dataset.value || el.value);
}

function buildPayments() {
  const out = [];
  if (state.payMode === 'mixed') {
    const ref = $('#mixRef').value.trim();
    [['cash', '#mixCash'], ['pos', '#mixPos'], ['transfer', '#mixTransfer']].forEach(([m, sel]) => {
      const el = $(sel);
      const amount = App.num(el.dataset.value || el.value);
      if (amount > 0) { out.push({ method: m, amount, ref_no: ref || null }); }
    });
  } else {
    const amount = paidAmount();
    if (amount > 0) { out.push({ method: state.payMode, amount, ref_no: null }); }
  }
  return out;
}

// =====================================================================
// مرحله ۱ — مشتری
// =====================================================================
let searchTimer = null;
let searchAbort = null;

function initCustomerStep() {
  const box = $('#custSearch');

  box.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => searchCustomers(box.value.trim()), 260);
  });

  // جست‌وجوی اولیه: آخرین مشتری‌ها
  searchCustomers('');

  $('#btnNewCustomer').addEventListener('click', () => {
    // اگر چیزی تایپ شده، همان را به‌عنوان نام پیشنهاد بده
    const typed = box.value.trim();
    if (typed && !/^\d+$/.test(App.en(typed))) { $('#ncName').value = typed; }
    App.openModal('newCustModal');
  });

  $('#btnSaveCustomer').addEventListener('click', saveNewCustomer);
}

async function searchCustomers(q) {
  const host = $('#custResults');

  if (searchAbort) { searchAbort.abort(); }
  searchAbort = new AbortController();

  try {
    const r = await App.api(CFG.apiCustomers + '?q=' + encodeURIComponent(q), null,
                            { signal: searchAbort.signal });
    renderCustomers(r.customers || []);
  } catch (e) {
    if (e.name === 'AbortError') { return; }
    // آفلاین: از کش محلی بخوان
    if (window.OfflineStore) {
      const cached = await window.OfflineStore.searchCustomers(q);
      renderCustomers(cached);
      if (cached.length === 0) {
        host.innerHTML = '<div class="empty small">در حالت آفلاین مشتری‌ای پیدا نشد. ' +
                         'می‌توانید مشتری جدید ثبت کنید.</div>';
      }
    } else {
      host.innerHTML = '<div class="empty small">جست‌وجو ممکن نشد.</div>';
    }
  }
}

function renderCustomers(list) {
  const host = $('#custResults');
  host.innerHTML = '';

  if (!list.length) {
    host.innerHTML = '<div class="empty small" style="padding:20px">مشتری‌ای یافت نشد.</div>';
    return;
  }

  const frag = document.createDocumentFragment();
  list.forEach(c => {
    const row = document.createElement('button');
    row.type = 'button';
    row.className = 'list-row';
    row.style.width = '100%';
    row.style.background = 'none';
    row.style.border = '0';
    row.style.borderBottom = '1px solid var(--border)';
    row.style.font = 'inherit';
    row.style.color = 'inherit';
    row.style.cursor = 'pointer';
    row.setAttribute('role', 'option');

    const initial = (c.name || '؟').trim().charAt(0);
    const debt = +c.debt || 0;

    row.innerHTML =
      '<span class="avatar"></span>' +
      '<span class="main">' +
        '<span class="title"></span>' +
        '<span class="meta"></span>' +
      '</span>' +
      (debt > 0 ? '<span class="trail"><span class="badge pending plain">بدهی ' +
                  App.money(debt) + '</span></span>' : '');

    row.querySelector('.avatar').textContent = initial;
    row.querySelector('.title').textContent  = c.name;
    row.querySelector('.meta').textContent   = c.phone ? App.fa(c.phone) : 'بدون شماره';

    row.addEventListener('click', () => pickCustomer(c));
    frag.appendChild(row);
  });

  host.appendChild(frag);
}

function pickCustomer(c) {
  state.customer = c;

  const box = $('#custPicked');
  box.classList.remove('hidden');
  box.innerHTML =
    '<div class="list-row" style="border:1px solid var(--amber-line);border-radius:12px;' +
    'background:var(--amber-soft)">' +
      '<span class="avatar"></span>' +
      '<span class="main"><span class="title"></span><span class="meta"></span></span>' +
      '<button type="button" class="icon-btn" id="btnUnpick" aria-label="تغییر مشتری">' +
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" ' +
        'stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>' +
      '</button>' +
    '</div>';

  box.querySelector('.avatar').textContent = (c.name || '؟').trim().charAt(0);
  box.querySelector('.title').textContent  = c.name;

  const bits = [];
  if (c.phone) { bits.push(App.fa(c.phone)); }
  if (+c.debt > 0) { bits.push('بدهی: ' + App.money(c.debt) + ' تومان'); }
  box.querySelector('.meta').textContent = bits.join(' • ') || 'بدون اطلاعات تماس';

  $('#btnUnpick').addEventListener('click', () => {
    state.customer = null;
    box.classList.add('hidden');
    box.innerHTML = '';
    $('#next1').disabled = true;
    $('#custResults').classList.remove('hidden');
  });

  $('#custResults').classList.add('hidden');
  $('#next1').disabled = false;

  const debtView = $('#customerDebtView');
  if (debtView) { debtView.textContent = App.money(c.debt || 0) + ' تومان'; }
}

async function saveNewCustomer() {
  const name    = $('#ncName').value.trim();
  const phone   = $('#ncPhone').value.trim();
  const address = $('#ncAddress').value.trim();

  if (!name) { App.toast('نام مشتری الزامی است.', 'error'); $('#ncName').focus(); return; }

  const btn = $('#btnSaveCustomer');
  btn.disabled = true;

  try {
    const r = await App.api(CFG.apiCustomers, { name, phone, address });
    pickCustomer(r.customer);
    App.closeModal('newCustModal');
    App.toast('مشتری «' + r.customer.name + '» ثبت شد.', 'success');
    $('#ncName').value = ''; $('#ncPhone').value = ''; $('#ncAddress').value = '';

  } catch (e) {
    // آفلاین: مشتری همراه خود فاکتور ثبت می‌شود
    if (!navigator.onLine) {
      pickCustomer({ id: 0, name, phone, address, debt: 0, isNew: true });
      App.closeModal('newCustModal');
      App.toast('مشتری همراه فاکتور ثبت می‌شود (آفلاین).', 'info');
    } else {
      App.toast(e.message, 'error');
    }
  } finally {
    btn.disabled = false;
  }
}

// =====================================================================
// مرحله ۲ — گرید کالا (لحظه امضادار)
// =====================================================================
function initProductStep() {
  if (CFG.paymentOnly) { return; }

  if (!CFG.products.length) {
    $('#productGrid').classList.add('hidden');
    $('#noProducts').classList.remove('hidden');
    return;
  }

  renderProducts(CFG.products);

  $('#prodSearch').addEventListener('input', (ev) => {
    const q = App.en(ev.target.value.trim().toLowerCase());
    const list = q === ''
      ? CFG.products
      : CFG.products.filter(p => App.en(p.name.toLowerCase()).includes(q));
    renderProducts(list);
  });
}

function renderProducts(list) {
  const grid = $('#productGrid');
  grid.innerHTML = '';

  const frag = document.createDocumentFragment();

  list.forEach(p => {
    const sel  = state.items.get(p.id);
    const card = document.createElement('div');
    card.className = 'product-card' + (sel ? ' selected' : '');
    card.dataset.id = p.id;

    const img = p.image
      ? '<img src="' + p.image + '" alt="" loading="lazy" decoding="async">'
      : '<span class="noimg"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
        'stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' +
        '<path d="M21 16V8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7' +
        'l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="m3.3 7 8.7 5 8.7-5"/>' +
        '<path d="M12 22V12"/></svg></span>';

    card.innerHTML =
      '<span class="qty-bubble" aria-hidden="true">' + App.fa(sel ? sel.qty : 0) + '</span>' +
      '<button type="button" class="qty-clear" title="حذف این قلم" aria-label="حذف">' +
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" ' +
        'stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>' +
      '</button>' +
      '<button type="button" class="product-tap">' +
        '<span class="product-img">' + img + '</span>' +
        '<span class="product-name"></span>' +
        '<span class="product-points">' + App.fa(p.points) + ' امتیاز</span>' +
      '</button>' +
      '<div class="qty-row">' +
        '<input class="qty-input" type="text" inputmode="numeric" value="' +
          (sel ? App.fa(sel.qty) : '') + '" placeholder="تعداد" aria-label="تعداد ' + p.name + '">' +
      '</div>' +
      '<div class="price-row">' +
        '<input class="price-input" type="text" inputmode="numeric" placeholder="قیمت واحد" ' +
          'value="' + (sel && sel.price ? App.money(sel.price) : '') + '" ' +
          'aria-label="قیمت واحد ' + p.name + '">' +
      '</div>';

    card.querySelector('.product-name').textContent = p.name;

    // --- تپ روی کارت: +۱ و پالس شمارنده ---
    card.querySelector('.product-tap').addEventListener('click', () => {
      const cur = state.items.get(p.id);
      setQty(p.id, (cur ? cur.qty : 0) + 1, true);
    });

    // --- ضربدر قرمز: صفر کردن قلم ---
    card.querySelector('.qty-clear').addEventListener('click', (ev) => {
      ev.stopPropagation();
      setQty(p.id, 0);
    });

    // --- فیلد متنی تعداد: برای عددهای بزرگ ---
    const qtyInput = card.querySelector('.qty-input');
    qtyInput.addEventListener('input', () => {
      const raw = App.en(qtyInput.value).replace(/[^\d]/g, '');
      qtyInput.value = raw === '' ? '' : App.fa(raw);
      setQty(p.id, raw === '' ? 0 : parseInt(raw, 10), false, true);
    });
    qtyInput.addEventListener('focus', () => qtyInput.select());

    // --- قیمت واحد ---
    const priceInput = card.querySelector('.price-input');
    priceInput.addEventListener('input', () => {
      const raw = App.en(priceInput.value).replace(/[^\d]/g, '');
      priceInput.value = raw === '' ? '' : App.money(raw);
      priceInput.classList.remove('missing');

      const it = state.items.get(p.id);
      if (it) { it.price = raw === '' ? 0 : parseInt(raw, 10); }
      updateSummary();
    });

    frag.appendChild(card);
  });

  grid.appendChild(frag);
  updateSummary();
}

/**
 * تعیین تعداد یک کالا.
 * @param pulse    آیا شمارنده پالس بزند (فقط هنگام تپ روی کارت)
 * @param fromText آیا از فیلد متنی آمده (نباید مقدار همان فیلد را بازنویسی کنیم)
 */
function setQty(productId, qty, pulse = false, fromText = false) {
  qty = Math.max(0, Math.min(100000, Math.floor(qty) || 0));

  const card = $('.product-card[data-id="' + productId + '"]');

  if (qty === 0) {
    state.items.delete(productId);
    if (card) {
      card.classList.remove('selected');
      if (!fromText) { card.querySelector('.qty-input').value = ''; }
      card.querySelector('.price-input').value = '';
      card.querySelector('.price-input').classList.remove('missing');
    }
    updateSummary();
    return;
  }

  const prev = state.items.get(productId);
  state.items.set(productId, { qty, price: prev ? prev.price : 0 });

  if (card) {
    card.classList.add('selected');

    const bubble = card.querySelector('.qty-bubble');
    bubble.textContent = App.fa(qty);

    if (!fromText) { card.querySelector('.qty-input').value = App.fa(qty); }

    if (pulse) {
      bubble.classList.remove('pulse');
      // اجبار مرورگر به شروع دوباره انیمیشن
      void bubble.offsetWidth;
      bubble.classList.add('pulse');

      if (navigator.vibrate) { try { navigator.vibrate(12); } catch (e) { /* پشتیبانی ندارد */ } }
    }
  }

  updateSummary();
}

function updateSummary() {
  const sub = subtotal();
  const cnt = state.items.size;

  const cntEl = $('#itemCount');
  const subEl = $('#subtotalView');
  if (cntEl) { cntEl.textContent = App.fa(cnt); }
  if (subEl) { subEl.textContent = App.money(sub); }
}

// =====================================================================
// مرحله ۳ — پرداخت
// =====================================================================
function initPaymentStep() {
  $$('#methodChips input').forEach(r => {
    r.addEventListener('change', () => {
      state.payMode = r.value;
      $('#singlePay').classList.toggle('hidden', r.value === 'mixed');
      $('#mixedPay').classList.toggle('hidden', r.value !== 'mixed');
      resetRemainderChoice();
      refreshPayment();
    });
  });

  ['#payAmount', '#mixCash', '#mixPos', '#mixTransfer'].forEach(sel => {
    $(sel).addEventListener('input', () => { resetRemainderChoice(); refreshPayment(); });
  });

  $('#btnPayFull').addEventListener('click', () => {
    const t = totals();
    const el = $('#payAmount');
    el.value = App.money(t.total);
    el.dataset.value = String(t.total);
    resetRemainderChoice();
    refreshPayment();
  });

  $('#btnAsBalance').addEventListener('click', () => {
    state.remainderChoice = 'balance';
    state.discount = 0;
    refreshPayment();
    App.toast('مبلغ باقیمانده به حساب بدهی مشتری اضافه می‌شود.', 'info');
  });

  $('#btnAsDiscount').addEventListener('click', askDiscountConfirm);
  $('#btnConfirmDiscount').addEventListener('click', applyDiscount);
}

function resetRemainderChoice() {
  state.remainderChoice = null;
  state.discount = 0;
}

/** تایید صریح دوم برای تخفیف — طبق مشخصات */
function askDiscountConfirm() {
  const t = totals();
  const amount = t.remain;
  if (amount <= 0) { return; }

  $('#discountQuestion').textContent =
    'مطمئنی می‌خوای ' + App.money(amount) + ' تومان تخفیف بدی؟';

  // هشدار وقتی از سقف تنظیم‌شده رد شده — نیاز به تایید سرپرست
  const extra = $('#discountExtra');
  extra.textContent = '';
  if (CFG.discountCap.on && t.sub > 0) {
    const pct = amount / t.sub * 100;
    const overPct = pct > CFG.discountCap.percent;
    const overAmt = CFG.discountCap.amount > 0 && amount > CFG.discountCap.amount;
    if (overPct || overAmt) {
      extra.textContent = 'این تخفیف (' + App.fa(pct.toFixed(1)) + '٪) از سقف مجاز بیشتر است ' +
                          'و فاکتور برای تایید سرپرست علامت‌گذاری می‌شود.';
    }
  }

  App.openModal('discountModal');
}

function applyDiscount() {
  const t = totals();
  state.discount = t.remain;
  state.remainderChoice = 'discount';
  App.closeModal('discountModal');
  refreshPayment();
  App.toast(App.money(state.discount) + ' تومان تخفیف اعمال شد.', 'success');
}

function refreshPayment() {
  const t = totals();

  const subEl = $('#payySubtotal');
  if (subEl) { subEl.textContent = App.money(t.sub); }

  $('#brkTotal').textContent = App.money(CFG.paymentOnly ? t.paid : t.total);
  $('#brkPaid').textContent  = App.money(t.paid);

  $('#brkDiscountRow').classList.toggle('hidden', t.discount <= 0);
  $('#brkDiscount').textContent = App.money(t.discount);

  const remainEl = $('#brkRemain');
  const remainLabel = $('#brkRemainLabel');

  if (CFG.paymentOnly) {
    // در «دریافت پول بابت بدهی» باقیمانده یعنی بدهی پس از این پرداخت
    const debt = state.customer ? (+state.customer.debt || 0) : 0;
    remainLabel.textContent = 'بدهی پس از این پرداخت';
    remainEl.textContent = App.money(Math.max(0, debt - t.paid));
    $('#remainderBox').classList.add('hidden');
  } else {
    remainLabel.textContent = state.remainderChoice === 'balance' ? 'مانده حساب مشتری' : 'باقیمانده';
    remainEl.textContent = App.money(t.remain);

    const needsChoice = t.remain > 0.005 && !state.remainderChoice;
    $('#remainderBox').classList.toggle('hidden', !needsChoice);
    $('#remainderAmount').textContent = App.money(t.remain);
  }

  $('#next3').disabled = false;
}

// =====================================================================
// مرحله ۴ و ۵
// =====================================================================
function initSimpleSteps() {
  $$('#deliveryChips input').forEach(r => {
    r.addEventListener('change', () => { state.delivery = r.value; });
  });
  $('#note').addEventListener('input', (ev) => { state.note = ev.target.value; });
}

// =====================================================================
// مرحله ۶ — مرور نهایی
// =====================================================================
function renderReview() {
  const t = totals();
  const c = state.customer || {};
  const box = $('#reviewBox');

  const line = (label, value, cls = '') =>
    '<div class="between mb-2"><span class="muted">' + label + '</span>' +
    '<span class="num ' + cls + '">' + value + '</span></div>';

  let html = '<h3>' + esc(CFG.taskLabel) + '</h3>';

  html += line('مشتری', esc(c.name || '—'));
  if (c.phone) { html += line('تلفن', App.fa(esc(c.phone))); }

  // --- اقلام ---
  if (!CFG.paymentOnly) {
    if (state.items.size) {
      html += '<div class="section-title" style="margin-top:16px">اقلام فاکتور</div>' +
              '<div class="table-wrap"><table class="data"><thead><tr>' +
              '<th>کالا</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th>' +
              '</tr></thead><tbody>';

      let points = 0;
      for (const [id, it] of state.items) {
        const p = CFG.products.find(x => x.id === id);
        points += (p ? p.points : 0) * it.qty;
        html += '<tr>' +
          '<td class="wrap">' + esc(p ? p.name : '—') + '</td>' +
          '<td class="num">' + App.fa(it.qty) + '</td>' +
          '<td class="num">' + App.money(it.price) + '</td>' +
          '<td class="num bold">' + App.money(it.qty * it.price) + '</td>' +
        '</tr>';
      }
      html += '</tbody></table></div>';
      html += '<div class="section-title">مبالغ</div>';
      html += line('جمع اقلام', App.money(t.sub) + ' تومان');
      html += line('امتیاز این فاکتور', App.fa(points), 'gold');
    } else {
      html += '<div class="alert info" style="margin-top:16px">' +
              '<div>این ویزیت بدون ثبت سفارش کالا ذخیره می‌شود.</div></div>';
    }
  }

  if (t.discount > 0) { html += line('تخفیف', '−' + App.money(t.discount) + ' تومان', 'amber'); }
  if (!CFG.paymentOnly) { html += line('مبلغ قابل پرداخت', App.money(t.total) + ' تومان', 'bold'); }

  // --- پرداخت ---
  html += '<div class="section-title">پرداخت</div>';
  const pays = buildPayments();
  if (pays.length) {
    const names = { cash: 'نقدی', pos: 'کارت‌خوان', transfer: 'حواله بانکی' };
    pays.forEach(p => { html += line(names[p.method], App.money(p.amount) + ' تومان', 'green'); });
  } else {
    html += line('پرداخت', 'بدون پرداخت');
  }

  if (!CFG.paymentOnly && t.remain > 0.005) {
    html += line('مانده حساب مشتری', App.money(t.remain) + ' تومان', 'gold bold');
  }
  if (CFG.paymentOnly) {
    const debt = +c.debt || 0;
    html += line('بدهی قبلی', App.money(debt) + ' تومان');
    html += line('بدهی پس از این پرداخت', App.money(Math.max(0, debt - t.paid)) + ' تومان', 'bold');
  }

  // --- سایر ---
  html += '<div class="section-title">سایر</div>';
  const dnames = { normal: 'ارسال معمولی', urgent: 'فوری', tomorrow: 'فردا ارسال شود' };
  html += line('زمان ارسال', dnames[state.delivery] || '—');
  if (state.note.trim()) {
    html += '<div class="mb-2"><span class="muted">توضیحات</span><br>' +
            '<span class="small">' + esc(state.note.trim()) + '</span></div>';
  }

  box.innerHTML = html;
}

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s == null ? '' : String(s);
  return d.innerHTML;
}

// =====================================================================
// ثبت نهایی
// =====================================================================
function buildPayload() {
  const t = totals();

  const items = [];
  for (const [id, it] of state.items) {
    items.push({ product_id: id, qty: it.qty, unit_price: it.price });
  }

  const payload = {
    task_type: CFG.taskType,
    items,
    discount: t.discount,
    payments: buildPayments(),
    delivery_type: state.delivery,
    note: state.note.trim(),
    idempotency_key: newKey(),
    client_created_at: new Date().toISOString()
  };

  // مشتری موجود یا مشتری‌ای که آفلاین ثبت شده
  if (state.customer && state.customer.id > 0) {
    payload.customer_id = state.customer.id;
  } else if (state.customer) {
    payload.customer_new = {
      name: state.customer.name,
      phone: state.customer.phone || '',
      address: state.customer.address || ''
    };
  }

  return payload;
}

/** کلید یکتا برای جلوگیری از ثبت تکراری هنگام sync */
function newKey() {
  if (window.crypto && crypto.randomUUID) { return crypto.randomUUID().replace(/-/g, ''); }
  const rnd = new Uint8Array(16);
  (window.crypto || {}).getRandomValues
    ? crypto.getRandomValues(rnd)
    : rnd.forEach((_, i) => { rnd[i] = Math.floor(Math.random() * 256); });
  return [...rnd].map(b => b.toString(16).padStart(2, '0')).join('');
}

async function submitInvoice() {
  if (state.submitting) { return; }

  for (const s of STEPS) {
    const err = validateStep(s);
    if (err) { App.toast(err, 'error'); return; }
  }

  const btn = $('#btnSubmit');
  state.submitting = true;
  btn.disabled = true;
  btn.textContent = 'در حال ثبت…';

  const payload = buildPayload();

  try {
    const r = await App.api(CFG.apiInvoice, payload);
    App.toast(r.message, 'success');
    if (r.approval) {
      App.toast('این فاکتور برای تایید سرپرست علامت‌گذاری شد.', 'info', 5000);
    }
    setTimeout(() => { location.href = r.view_url; }, 700);

  } catch (e) {
    // خطای اعتبارسنجی سرور — صف کردن فایده ندارد
    if (e.status === 422 || e.status === 403 || e.status === 401) {
      App.toast(e.message, 'error', 6000);
      state.submitting = false;
      btn.disabled = false;
      btn.textContent = 'ثبت قطعی فاکتور';
      return;
    }

    // قطعی شبکه — در صف آفلاین بگذار
    if (window.OfflineQueue) {
      await window.OfflineQueue.add('invoice', payload);
      App.toast('ارتباط برقرار نیست. فاکتور در صف ذخیره شد و به‌محض اتصال ثبت می‌شود.',
                'success', 6000);
      setTimeout(() => { location.href = CFG.homeUrl; }, 1400);
    } else {
      App.toast(e.message, 'error', 6000);
      state.submitting = false;
      btn.disabled = false;
      btn.textContent = 'ثبت قطعی فاکتور';
    }
  }
}

// =====================================================================
// راه‌اندازی
// =====================================================================
function init() {
  initCustomerStep();
  initProductStep();
  initPaymentStep();
  initSimpleSteps();

  $$('[data-next]').forEach(b => b.addEventListener('click', goNext));
  $$('[data-prev]').forEach(b => b.addEventListener('click', goPrev));
  $('#btnSubmit').addEventListener('click', submitInvoice);

  // برای «دریافت پول» نوار مراحل یک قدم کوتاه‌تر است
  if (CFG.paymentOnly) {
    const bar = $('#stepBar');
    if (bar && bar.children.length > STEPS.length) { bar.removeChild(bar.lastElementChild); }
  }

  // viaHistory=true تا در اولین رندر، عنوان مرحله فوکوس نگیرد؛
  // حلقه فوکوس فقط هنگام جابه‌جایی بین مراحل معنا دارد.
  showStep(1, true);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}

})();
