<?php
/**
 * مدیریت کالا — ادمین و سرپرست.
 * فیلدها فقط: نام، عکس، امتیاز، فعال/غیرفعال. هیچ فیلد موجودی/انبار ندارد.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();
Auth::requireFeature('feature_products');

$canManage = Auth::can('product.manage');

// ---------------------------------------------------------------------
// عملیات
// ---------------------------------------------------------------------
if (isPost()) {
    Auth::requireCan('product.manage');
    Csrf::verify();

    $action = (string)input('action', '');
    $now    = date('Y-m-d H:i:s');

    if ($action === 'save') {
        $id     = inputInt('id', 0);
        $name   = trim((string)input('name', ''));
        $points = (int)parseNumber(input('points', 1));
        $sort   = (int)parseNumber(input('sort_order', 0));

        if ($name === '') {
            flash('error', 'نام کالا الزامی است.');
        } elseif ($points < 0 || $points > 100000) {
            flash('error', 'امتیاز باید عددی بین ۰ تا ۱۰۰۰۰۰ باشد.');
        } else {
            $name  = mb_substr($name, 0, 160, 'UTF-8');
            $image = handleImageUpload();

            if ($image === false) {
                // پیام خطا داخل تابع ثبت شده
            } elseif ($id > 0) {
                $data = ['name' => $name, 'points' => $points, 'sort_order' => $sort, 'updated_at' => $now];
                if ($image !== null) {
                    $old = DB::scalar('SELECT image_path FROM products WHERE id = ? LIMIT 1', [$id]);
                    $data['image_path'] = $image;
                    if ($old) {
                        @unlink(APP_ROOT . '/uploads/products/' . $old);
                    }
                }
                DB::update('products', $data, 'id = ?', [$id]);
                Audit::log('product_update', 'product', $id, ['name' => $name]);
                flash('success', 'کالا ویرایش شد.');
            } else {
                if (DB::scalar('SELECT id FROM products WHERE name = ? LIMIT 1', [$name])) {
                    flash('error', 'کالایی با همین نام از قبل ثبت شده است.');
                } else {
                    $newId = DB::insert('products', [
                        'name'       => $name,
                        'points'     => $points,
                        'sort_order' => $sort,
                        'image_path' => $image,
                        'is_active'  => 1,
                        'created_by' => Auth::id(),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    Audit::log('product_create', 'product', $newId, ['name' => $name]);
                    flash('success', 'کالا «' . $name . '» اضافه شد.');
                }
            }
        }
    }

    if ($action === 'toggle') {
        $id = inputInt('id', 0);
        $p  = DB::one('SELECT id, is_active, name FROM products WHERE id = ? LIMIT 1', [$id]);
        if ($p) {
            $new = (int)$p['is_active'] === 1 ? 0 : 1;
            DB::update('products', ['is_active' => $new, 'updated_at' => $now], 'id = ?', [$id]);
            Audit::log('product_toggle', 'product', $id, ['name' => $p['name'], 'active' => $new]);
            flash('success', 'کالا «' . $p['name'] . '» ' . ($new ? 'فعال' : 'غیرفعال') . ' شد.');
        }
    }

    redirect('products.php' . ($_GET ? ('?' . http_build_query($_GET)) : ''));
}

/**
 * آپلود عکس کالا: فقط تصویر واقعی، حداکثر ۵ مگابایت، تغییر اندازه به ۵۰۰ پیکسل.
 * @return string|null|false نام فایل، یا null اگر عکسی نیامده، یا false در صورت خطا
 */
function handleImageUpload()
{
    if (empty($_FILES['image']['name'])) {
        return null;
    }

    $f = $_FILES['image'];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        flash('error', 'آپلود عکس ناموفق بود' .
            ($f['error'] === UPLOAD_ERR_INI_SIZE ? ' (حجم فایل بیش از حد مجاز سرور است).' : '.'));
        return false;
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        flash('error', 'حجم عکس نباید بیشتر از ۵ مگابایت باشد.');
        return false;
    }

    // تشخیص نوع از محتوای فایل، نه از پسوند یا هدر مرورگر
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) {
        flash('error', 'فایل انتخاب‌شده تصویر معتبری نیست.');
        return false;
    }

    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!isset($allowed[$info[2]])) {
        flash('error', 'فقط فرمت‌های JPG، PNG و WebP پشتیبانی می‌شوند.');
        return false;
    }

    $dir = APP_ROOT . '/uploads/products';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        flash('error', 'پوشه آپلود قابل نوشتن نیست.');
        return false;
    }

    $filename = 'p' . date('YmdHis') . bin2hex(random_bytes(4)) . '.jpg';
    $target   = $dir . '/' . $filename;

    // با GD تصویر را بازسازی می‌کنیم — این هرگونه محتوای مخرب جاسازی‌شده را هم حذف می‌کند
    if (extension_loaded('gd')) {
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']),
            IMAGETYPE_PNG  => @imagecreatefrompng($f['tmp_name']),
            IMAGETYPE_WEBP => @imagecreatefromwebp($f['tmp_name']),
            default        => false,
        };

        if ($src) {
            $w = imagesx($src);
            $h = imagesy($src);
            $max = 500;
            $scale = min(1, $max / max($w, $h));
            $nw = max(1, (int)round($w * $scale));
            $nh = max(1, (int)round($h * $scale));

            $dst = imagecreatetruecolor($nw, $nh);
            // پس‌زمینه سفید برای PNG شفاف
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagejpeg($dst, $target, 82);
            imagedestroy($src);
            imagedestroy($dst);

            @chmod($target, 0644);
            return $filename;
        }
    }

    // بدون GD: فایل را همان‌طور ذخیره کن ولی با پسوند امن
    $filename = 'p' . date('YmdHis') . bin2hex(random_bytes(4)) . '.' . $allowed[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $filename)) {
        flash('error', 'ذخیره عکس ممکن نشد.');
        return false;
    }
    @chmod($dir . '/' . $filename, 0644);
    return $filename;
}

// ---------------------------------------------------------------------
// لیست
// ---------------------------------------------------------------------
$q      = trim((string)input('q', ''));
$filter = (string)input('f', 'all');
$pg     = paginate(App::getInt('items_per_page', 25));

$where  = [];
$params = [];

if ($q !== '') {
    $where[]  = 'name LIKE ?';
    $params[] = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
}
if ($filter === 'active') {
    $where[] = 'is_active = 1';
} elseif ($filter === 'inactive') {
    $where[] = 'is_active = 0';
}
if (!$canManage) {
    $where[] = 'is_active = 1';
}

$sql   = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$total = (int)DB::scalar("SELECT COUNT(*) FROM products $sql", $params);

$rows = DB::all(
    "SELECT id, name, image_path, points, is_active, sort_order
     FROM products $sql
     ORDER BY is_active DESC, sort_order, name
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

$actions = $canManage
    ? '<button type="button" class="icon-btn" id="btnAdd" aria-label="افزودن کالا">' . icon('plus') . '</button>'
    : '';

layout_header('کالاها', ['actions' => $actions]);
?>

<form class="filters" method="get">
  <div class="field search-box" style="flex:2">
    <span class="ico" style="top:auto;bottom:13px;transform:none"><?= icon('search') ?></span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="جست‌وجوی کالا…">
  </div>
  <?php if ($canManage): ?>
  <div class="field" style="flex:0 0 150px">
    <select name="f" onchange="this.form.submit()">
      <option value="all"      <?= $filter === 'all' ? 'selected' : '' ?>>همه</option>
      <option value="active"   <?= $filter === 'active' ? 'selected' : '' ?>>فقط فعال</option>
      <option value="inactive" <?= $filter === 'inactive' ? 'selected' : '' ?>>فقط غیرفعال</option>
    </select>
  </div>
  <?php endif; ?>
  <button class="btn btn-ghost" type="submit"><?= icon('search') ?> جست‌وجو</button>
</form>

<?php if (!$rows): ?>
  <div class="card">
    <?php empty_state(
        $q !== '' ? 'کالایی با این نام پیدا نشد.' : 'هنوز کالایی ثبت نشده است.',
        'box',
        $canManage ? '<button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById(\'btnAdd\').click()">افزودن اولین کالا</button>' : ''
    ); ?>
  </div>
<?php else: ?>

  <div class="card flush">
    <?php foreach ($rows as $r): ?>
      <div class="list-row" style="<?= (int)$r['is_active'] === 0 ? 'opacity:.5' : '' ?>">
        <?php if ($r['image_path']): ?>
          <img src="<?= e(url('uploads/products/' . $r['image_path'])) ?>" alt=""
               width="44" height="44" loading="lazy"
               style="width:44px;height:44px;flex:0 0 44px;border-radius:12px;object-fit:cover;border:1px solid var(--border)">
        <?php else: ?>
          <span class="avatar gold"><?= e(mb_substr($r['name'], 0, 1, 'UTF-8')) ?></span>
        <?php endif; ?>

        <span class="main">
          <span class="title"><?= e($r['name']) ?></span>
          <span class="meta">
            <span class="gold"><?= faNum($r['points']) ?> امتیاز</span>
            <?php if ((int)$r['is_active'] === 0): ?><span class="badge muted">غیرفعال</span><?php endif; ?>
          </span>
        </span>

        <?php if ($canManage): ?>
          <span class="trail" style="display:flex;gap:6px">
            <button type="button" class="icon-btn btn-edit"
                    data-id="<?= (int)$r['id'] ?>"
                    data-name="<?= e($r['name']) ?>"
                    data-points="<?= (int)$r['points'] ?>"
                    data-sort="<?= (int)$r['sort_order'] ?>"
                    aria-label="ویرایش <?= e($r['name']) ?>"><?= icon('edit') ?></button>

            <form method="post" style="display:inline">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="icon-btn"
                      aria-label="<?= (int)$r['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن' ?>"
                      title="<?= (int)$r['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن' ?>">
                <?= icon((int)$r['is_active'] === 1 ? 'eye' : 'check') ?>
              </button>
            </form>
          </span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php if ($canManage): ?>
<div class="modal-backdrop" id="prodModal" role="dialog" aria-modal="true" aria-labelledby="prodTitle">
  <form class="modal" method="post" enctype="multipart/form-data" data-once>
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="pId" value="0">

    <div class="modal-grip"></div>
    <div class="modal-head">
      <h3 id="prodTitle">افزودن کالا</h3>
      <button type="button" class="icon-btn" data-close aria-label="بستن"><?= icon('x') ?></button>
    </div>

    <div class="modal-body">
      <div class="field">
        <label for="pName">نام کالا <span class="req">*</span></label>
        <input id="pName" name="name" required maxlength="160">
      </div>

      <div class="row">
        <div class="field col">
          <label for="pPoints">امتیاز <span class="req">*</span></label>
          <input id="pPoints" name="points" type="number" min="0" max="100000" value="1" required>
          <div class="hint">مبنای پورسانت — کالای پرسود امتیاز بیشتر می‌گیرد.</div>
        </div>
        <div class="field col">
          <label for="pSort">ترتیب نمایش</label>
          <input id="pSort" name="sort_order" type="number" value="0">
          <div class="hint">عدد کوچک‌تر، بالاتر.</div>
        </div>
      </div>

      <div class="field">
        <label for="pImage">عکس کالا</label>
        <input id="pImage" name="image" type="file" accept="image/jpeg,image/png,image/webp">
        <div class="hint">حداکثر ۵ مگابایت. به‌صورت خودکار به ۵۰۰ پیکسل کوچک می‌شود.</div>
        <img id="pPreview" alt="" class="hidden mt-3"
             style="width:96px;height:96px;border-radius:14px;object-fit:cover;border:1px solid var(--border)">
      </div>
    </div>

    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" data-close>انصراف</button>
      <button type="submit" class="btn btn-primary">ذخیره</button>
    </div>
  </form>
</div>

<script<?= nonceAttr() ?>>
(() => {
  const modal = document.getElementById('prodModal');

  function openFor(data) {
    document.getElementById('prodTitle').textContent = data ? 'ویرایش کالا' : 'افزودن کالا';
    document.getElementById('pId').value     = data ? data.id : 0;
    document.getElementById('pName').value   = data ? data.name : '';
    document.getElementById('pPoints').value = data ? data.points : 1;
    document.getElementById('pSort').value   = data ? data.sort : 0;
    document.getElementById('pImage').value  = '';
    document.getElementById('pPreview').classList.add('hidden');
    modal.querySelector('form').dataset.submitted = '';
    const btn = modal.querySelector('[type=submit]');
    btn.disabled = false; btn.textContent = 'ذخیره';
    App.openModal(modal);
  }

  const addBtn = document.getElementById('btnAdd');
  if (addBtn) { addBtn.addEventListener('click', () => openFor(null)); }

  document.querySelectorAll('.btn-edit').forEach(b => {
    b.addEventListener('click', () => openFor({
      id: b.dataset.id, name: b.dataset.name,
      points: b.dataset.points, sort: b.dataset.sort
    }));
  });

  // پیش‌نمایش عکس انتخاب‌شده
  document.getElementById('pImage').addEventListener('change', (ev) => {
    const file = ev.target.files && ev.target.files[0];
    const prev = document.getElementById('pPreview');
    if (!file) { prev.classList.add('hidden'); return; }
    prev.src = URL.createObjectURL(file);
    prev.classList.remove('hidden');
  });
})();
</script>
<?php endif; ?>

<?php layout_footer();
