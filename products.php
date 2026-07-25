<?php
require_once __DIR__ . '/includes/header.php';
$u = require_role('admin', 'supervisor');

$rows = qAll('SELECT * FROM products ORDER BY is_active DESC, sort_order, name');

page_header('مدیریت کالاها', ['nav' => $u['role'] === 'supervisor' ? 'products' : 'admin', 'back' => 'dashboard.php']);
?>

<button class="btn btn-primary btn-block mb" id="add-p"><svg class="ic"><use href="#i-plus"/></svg> کالای جدید</button>

<?php if (!$rows): ?>
<div class="card glass empty-state"><p>هنوز کالایی ثبت نشده است.</p></div>
<?php endif; ?>

<?php foreach ($rows as $p): ?>
<div class="list-item glass" style="<?= $p['is_active'] ? '' : 'opacity:.55' ?>">
  <img src="<?= $p['image_path'] ? BASE_URL . '/' . h($p['image_path']) : BASE_URL . '/assets/img/product-placeholder.svg' ?>"
       alt="" style="width:48px;height:48px;border-radius:10px;object-fit:cover;background:rgba(8,14,26,.6)">
  <div class="grow">
    <div class="list-title"><?= h($p['name']) ?></div>
    <div class="list-sub num">امتیاز: <?= fa_digits($p['points']) ?><?= $p['is_active'] ? '' : ' · غیرفعال' ?></div>
  </div>
  <button class="icon-btn" data-edit="<?= (int) $p['id'] ?>" data-name="<?= h($p['name']) ?>" data-points="<?= (int) $p['points'] ?>" aria-label="ویرایش">
    <svg class="ic"><use href="#i-edit"/></svg>
  </button>
  <button class="btn btn-sm <?= $p['is_active'] ? 'btn-ghost' : 'btn-teal' ?>" data-toggle="<?= (int) $p['id'] ?>">
    <?= $p['is_active'] ? 'غیرفعال' : 'فعال' ?>
  </button>
</div>
<?php endforeach; ?>

<script>
function productForm(opts) {
  var wrap = document.createElement('div');
  wrap.innerHTML = '<h3>' + (opts.id ? 'ویرایش کالا' : 'کالای جدید') + '</h3>' +
    '<div class="field"><label>نام کالا</label><input class="input" id="pf-name" value="' + (opts.name || '').replace(/"/g, '&quot;') + '"></div>' +
    '<div class="field"><label>امتیاز (برای پورسانت)</label><input class="input input-num" id="pf-points" inputmode="numeric" value="' + (opts.points != null ? opts.points : 1) + '"></div>' +
    '<div class="field"><label>عکس کالا (اختیاری)</label><input class="input" type="file" id="pf-image" accept="image/jpeg,image/png,image/webp"></div>' +
    '<div class="modal-actions"><button class="btn btn-ghost" data-no>انصراف</button>' +
    '<button class="btn btn-primary" data-yes>ذخیره</button></div>';
  var m = App.openModal(wrap);
  wrap.querySelector('[data-no]').addEventListener('click', function () { m.close(); });
  wrap.querySelector('[data-yes]').addEventListener('click', function () {
    var fd = new FormData();
    if (opts.id) fd.append('id', opts.id);
    fd.append('name', wrap.querySelector('#pf-name').value.trim());
    fd.append('points', Jalali.enDigits(wrap.querySelector('#pf-points').value).replace(/\D/g, '') || '0');
    var f = wrap.querySelector('#pf-image').files[0];
    if (f) fd.append('image', f);
    App.api('/api/products.php', { method: 'POST', body: fd })
      .then(function () { location.reload(); })
      .catch(function (err) { App.toast(err.message, 'err'); });
  });
}
document.getElementById('add-p').addEventListener('click', function () { productForm({}); });
document.addEventListener('click', function (e) {
  var ed = e.target.closest('[data-edit]');
  if (ed) {
    productForm({ id: ed.dataset.edit, name: ed.dataset.name, points: ed.dataset.points });
    return;
  }
  var tg = e.target.closest('[data-toggle]');
  if (tg) {
    App.api('/api/products.php', { json: { toggle: parseInt(tg.dataset.toggle, 10) } })
      .then(function () { location.reload(); })
      .catch(function (err) { App.toast(err.message, 'err'); });
  }
});
</script>

<?php page_footer(); ?>
