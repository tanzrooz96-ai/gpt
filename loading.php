<?php
/**
 * نوع کار ۴ — تحویل بار به افراد شرکت (بارگیری روزانه).
 * رکورد مستندسازی ساده: تاریخ + تحویل‌گیرنده + لیست کالا و تعداد.
 * هیچ اثر مالی و هیچ کسری از موجودی ندارد.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('loading.create');
Auth::requireFeature('feature_loading');

$products = [];
foreach (DB::all(
    'SELECT id, name, image_path FROM products WHERE is_active = 1 ORDER BY sort_order, name LIMIT 1000'
) as $p) {
    $products[] = [
        'id'    => (int)$p['id'],
        'name'  => $p['name'],
        'image' => $p['image_path'] ? url('uploads/products/' . $p['image_path']) : null,
    ];
}

$receivers = DB::all(
    'SELECT id, full_name, role FROM users WHERE is_active = 1 ORDER BY full_name LIMIT 200'
);

$cfg = [
    'products'   => $products,
    'apiLoading' => url('api/loading.php'),
    'homeUrl'    => url('home.php'),
];

layout_header('تحویل بار به افراد شرکت', ['back' => 'home.php', 'sub' => Jalali::full()]);
?>

<div class="alert info">
  <?= icon('info') ?>
  <div>این فرم فقط برای مستندسازی بارگیری روزانه است — هیچ اثر مالی ندارد
    و از موجودی انبار کسر نمی‌شود.</div>
</div>

<div class="card">
  <div class="field" style="margin-bottom:0">
    <label for="receiver">تحویل‌گیرنده (ویزیتور / راننده) <span class="req">*</span></label>
    <select id="receiver">
      <option value="">— انتخاب کنید —</option>
      <?php foreach ($receivers as $u): ?>
        <option value="<?= (int)$u['id'] ?>">
          <?= e($u['full_name']) ?> (<?= e(Auth::ROLE_LABELS[$u['role']] ?? '') ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </div>
</div>

<div class="search-box mb-3">
  <span class="ico"><?= icon('search') ?></span>
  <input type="search" id="prodSearch" placeholder="جست‌وجوی کالا…" autocomplete="off">
</div>

<?php if (!$products): ?>
  <div class="card"><?php empty_state('هنوز کالایی ثبت نشده است.', 'box'); ?></div>
<?php else: ?>

<p class="hint mb-3">هر لمس کارت یک عدد اضافه می‌کند؛ برای تعدادهای بزرگ عدد را
  مستقیم در کادر پایین کارت بنویسید.</p>

<div class="product-grid" id="productGrid"></div>

<div class="card mt-4">
  <div class="field" style="margin-bottom:0">
    <label for="note">توضیحات (اختیاری)</label>
    <textarea id="note" maxlength="1000" placeholder="مثلاً: بارگیری نوبت صبح"></textarea>
  </div>
</div>

<div class="sticky-summary">
  <div class="sum-main">
    <div class="sum-label"><span id="itemCount">۰</span> قلم</div>
    <div class="sum-value"><span id="totalQty">۰</span> عدد</div>
  </div>
  <button type="button" class="btn btn-primary" id="btnSubmit"><?= icon('check') ?> ثبت بارگیری</button>
</div>

<script id="loadingConfig" type="application/json"<?= nonceAttr() ?>><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script<?= nonceAttr() ?>>
(() => {
  const CFG = JSON.parse(document.getElementById('loadingConfig').textContent);
  const items = new Map();
  const grid  = document.getElementById('productGrid');

  const boxSvg = '<span class="noimg"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
    'stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.7' +
    'l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>' +
    '<path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg></span>';

  function render(list) {
    grid.innerHTML = '';
    const frag = document.createDocumentFragment();

    list.forEach(p => {
      const qty  = items.get(p.id) || 0;
      const card = document.createElement('div');
      card.className = 'product-card' + (qty ? ' selected' : '');
      card.dataset.id = p.id;
      card.innerHTML =
        '<span class="qty-bubble">' + App.fa(qty) + '</span>' +
        '<button type="button" class="qty-clear" aria-label="حذف">' +
          '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" ' +
          'stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>' +
        '<button type="button" class="product-tap">' +
          '<span class="product-img">' +
            (p.image ? '<img src="' + p.image + '" alt="" loading="lazy">' : boxSvg) +
          '</span>' +
          '<span class="product-name"></span>' +
        '</button>' +
        '<div class="qty-row"><input class="qty-input" type="text" inputmode="numeric" ' +
          'value="' + (qty ? App.fa(qty) : '') + '" placeholder="تعداد" aria-label="تعداد"></div>';

      card.querySelector('.product-name').textContent = p.name;

      card.querySelector('.product-tap').addEventListener('click', () => setQty(p.id, (items.get(p.id) || 0) + 1, true));
      card.querySelector('.qty-clear').addEventListener('click', (e) => { e.stopPropagation(); setQty(p.id, 0); });

      const qi = card.querySelector('.qty-input');
      qi.addEventListener('input', () => {
        const raw = App.en(qi.value).replace(/[^\d]/g, '');
        qi.value = raw === '' ? '' : App.fa(raw);
        setQty(p.id, raw === '' ? 0 : parseInt(raw, 10), false, true);
      });
      qi.addEventListener('focus', () => qi.select());

      frag.appendChild(card);
    });

    grid.appendChild(frag);
    updateSummary();
  }

  function setQty(id, qty, pulse, fromText) {
    qty = Math.max(0, Math.min(100000, Math.floor(qty) || 0));
    const card = grid.querySelector('.product-card[data-id="' + id + '"]');

    if (qty === 0) {
      items.delete(id);
      if (card) {
        card.classList.remove('selected');
        if (!fromText) { card.querySelector('.qty-input').value = ''; }
      }
    } else {
      items.set(id, qty);
      if (card) {
        card.classList.add('selected');
        const b = card.querySelector('.qty-bubble');
        b.textContent = App.fa(qty);
        if (!fromText) { card.querySelector('.qty-input').value = App.fa(qty); }
        if (pulse) {
          b.classList.remove('pulse'); void b.offsetWidth; b.classList.add('pulse');
          if (navigator.vibrate) { try { navigator.vibrate(12); } catch (e) {} }
        }
      }
    }
    updateSummary();
  }

  function updateSummary() {
    let total = 0;
    for (const q of items.values()) { total += q; }
    document.getElementById('itemCount').textContent = App.fa(items.size);
    document.getElementById('totalQty').textContent  = App.fa(total);
  }

  document.getElementById('prodSearch').addEventListener('input', (ev) => {
    const q = App.en(ev.target.value.trim().toLowerCase());
    render(q === '' ? CFG.products : CFG.products.filter(p => App.en(p.name.toLowerCase()).includes(q)));
  });

  function newKey() {
    if (window.crypto && crypto.randomUUID) { return crypto.randomUUID().replace(/-/g, ''); }
    return String(Date.now()) + Math.random().toString(16).slice(2, 10);
  }

  document.getElementById('btnSubmit').addEventListener('click', async () => {
    const receiver = document.getElementById('receiver').value;
    if (!receiver) { App.toast('تحویل‌گیرنده را انتخاب کنید.', 'error'); return; }
    if (items.size === 0) { App.toast('حداقل یک کالا انتخاب کنید.', 'error'); return; }

    const btn = document.getElementById('btnSubmit');
    btn.disabled = true;
    btn.textContent = 'در حال ثبت…';

    const payload = {
      receiver_id: parseInt(receiver, 10),
      items: [...items].map(([product_id, qty]) => ({ product_id, qty })),
      note: document.getElementById('note').value.trim(),
      idempotency_key: newKey(),
      client_created_at: new Date().toISOString()
    };

    try {
      const r = await App.api(CFG.apiLoading, payload);
      App.toast(r.message, 'success');
      setTimeout(() => { location.href = r.view_url; }, 700);
    } catch (e) {
      if (e.status === 422 || e.status === 403) {
        App.toast(e.message, 'error', 6000);
        btn.disabled = false; btn.textContent = 'ثبت بارگیری';
        return;
      }
      if (window.OfflineQueue) {
        await window.OfflineQueue.add('loading', payload);
        App.toast('ارتباط برقرار نیست. بارگیری در صف ذخیره شد.', 'success', 6000);
        setTimeout(() => { location.href = CFG.homeUrl; }, 1400);
      } else {
        App.toast(e.message, 'error', 6000);
        btn.disabled = false; btn.textContent = 'ثبت بارگیری';
      }
    }
  });

  // app.js با defer بارگذاری می‌شود، پس تا DOMContentLoaded شیء App وجود ندارد.
  // اولین رندر باید بعد از آن اجرا شود وگرنه App.fa تعریف‌نشده است.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => render(CFG.products));
  } else {
    render(CFG.products);
  }
})();
</script>
<?php endif; ?>

<?php layout_footer();
