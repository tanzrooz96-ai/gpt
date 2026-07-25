<?php
/**
 * تنظیمات سیستم — همه مقادیر کاری از اینجا قابل تغییرند و
 * هیچ‌کدام در کد هاردکد نشده‌اند.
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('admin.settings');

$uid = (int)Auth::id();

if (isPost()) {
    Csrf::verify();
    $action = (string)input('action', 'save');

    // --- پله‌های پورسانت ---
    if ($action === 'tiers') {
        $mins   = $_POST['tier_min']  ?? [];
        $maxs   = $_POST['tier_max']  ?? [];
        $rates  = $_POST['tier_rate'] ?? [];

        DB::run('DELETE FROM commission_tiers');
        $order = 0;
        foreach ($mins as $i => $min) {
            $min  = (int)parseNumber($min);
            $max  = trim((string)($maxs[$i] ?? ''));
            $rate = parseNumber($rates[$i] ?? 0);
            if ($rate <= 0 && $min === 0 && $max === '') {
                continue;
            }
            DB::insert('commission_tiers', [
                'min_points'     => $min,
                'max_points'     => $max === '' ? null : (int)parseNumber($max),
                'rate_per_point' => $rate,
                'sort_order'     => $order++,
            ]);
        }
        Audit::log('settings_update', 'commission_tiers', null, ['count' => $order]);
        flash('success', 'پله‌های پورسانت ذخیره شد.');
        redirect('admin/settings.php#commission');
    }

    // --- تنظیمات عمومی ---
    $booleans = [
        'enforce_price_floor', 'enforce_discount_cap', 'allow_empty_visit',
        'feature_reports', 'feature_customers', 'feature_products',
        'feature_loading', 'feature_offline', 'feature_debt_report',
        'backup_enabled',
    ];
    $texts = [
        'company_name', 'commission_mode', 'invoice_prefix', 'loading_prefix',
    ];
    $numbers = [
        'commission_rate', 'discount_cap_percent', 'discount_cap_amount',
        'price_floor_percent', 'backup_keep', 'items_per_page',
    ];

    $changed = [];

    foreach ($booleans as $k) {
        $v = isset($_POST[$k]) ? '1' : '0';
        if ((string)App::get($k) !== $v) { $changed[$k] = $v; }
        App::set($k, $v, $uid);
    }
    foreach ($texts as $k) {
        if (!array_key_exists($k, $_POST)) { continue; }
        $v = mb_substr(trim((string)$_POST[$k]), 0, 200, 'UTF-8');
        if ((string)App::get($k) !== $v) { $changed[$k] = $v; }
        App::set($k, $v, $uid);
    }
    foreach ($numbers as $k) {
        if (!array_key_exists($k, $_POST)) { continue; }
        $v = (string)max(0, parseNumber($_POST[$k]));
        if ((string)App::get($k) !== $v) { $changed[$k] = $v; }
        App::set($k, $v, $uid);
    }

    // نگهبان: صفحه‌بندی صفر یعنی کوئری بدون LIMIT
    if (App::getInt('items_per_page', 25) < 5) {
        App::set('items_per_page', '25', $uid);
    }

    Audit::log('settings_update', 'settings', null, $changed);
    flash('success', 'تنظیمات ذخیره شد.');
    redirect('admin/settings.php');
}

$s     = App::all();
$tiers = DB::all('SELECT * FROM commission_tiers ORDER BY sort_order, min_points LIMIT 50');

/** رندر یک سوییچ */
function settingSwitch(string $key, string $label, string $hint = ''): void
{
    $on = App::enabled($key);
    ?>
    <div class="field">
      <label class="switch">
        <input type="checkbox" name="<?= e($key) ?>" <?= $on ? 'checked' : '' ?>>
        <span class="track"></span>
        <span><?= e($label) ?></span>
      </label>
      <?php if ($hint !== ''): ?><div class="hint" style="margin-inline-start:58px"><?= e($hint) ?></div><?php endif; ?>
    </div>
    <?php
}

layout_header('تنظیمات', ['back' => 'admin/']);
?>

<form method="post" data-once>
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="save">

  <!-- ================= عمومی ================= -->
  <div class="card">
    <div class="card-head"><h3><?= icon('settings') ?> عمومی</h3></div>

    <div class="field">
      <label for="company_name">نام شرکت</label>
      <input id="company_name" name="company_name" maxlength="120" value="<?= e($s['company_name']) ?>">
      <div class="hint">در بالای رسیدها و عنوان صفحات نمایش داده می‌شود.</div>
    </div>

    <div class="row">
      <div class="field col">
        <label for="invoice_prefix">پیشوند شماره فاکتور</label>
        <input id="invoice_prefix" name="invoice_prefix" maxlength="8" dir="ltr"
               style="text-align:left" value="<?= e($s['invoice_prefix']) ?>">
        <div class="hint">مثال: F-۱۴۰۵-۰۰۰۴۲</div>
      </div>
      <div class="field col">
        <label for="loading_prefix">پیشوند شماره بارگیری</label>
        <input id="loading_prefix" name="loading_prefix" maxlength="8" dir="ltr"
               style="text-align:left" value="<?= e($s['loading_prefix']) ?>">
      </div>
    </div>

    <div class="field">
      <label for="items_per_page">تعداد ردیف در هر صفحه</label>
      <input id="items_per_page" name="items_per_page" type="number" min="5" max="100"
             value="<?= e($s['items_per_page']) ?>">
      <div class="hint">بین ۵ تا ۱۰۰. عدد بزرگ‌تر یعنی صفحات سنگین‌تر.</div>
    </div>

    <?php settingSwitch('allow_empty_visit', 'ثبت ویزیت بدون سفارش مجاز باشد',
        'اجازه می‌دهد ویزیت تلفنی/حضوریِ بی‌نتیجه هم ثبت شود.'); ?>
  </div>

  <!-- ================= پورسانت ================= -->
  <div class="card" id="commission">
    <div class="card-head"><h3><?= icon('star') ?> امتیاز و پورسانت</h3></div>

    <div class="field">
      <label for="commission_mode">شیوه محاسبه</label>
      <select id="commission_mode" name="commission_mode">
        <option value="flat"   <?= $s['commission_mode'] === 'flat' ? 'selected' : '' ?>>نرخ ثابت</option>
        <option value="tiered" <?= $s['commission_mode'] === 'tiered' ? 'selected' : '' ?>>پله‌ای</option>
      </select>
    </div>

    <div class="field">
      <label for="commission_rate">نرخ ثابت — تومان به ازای هر امتیاز</label>
      <input id="commission_rate" name="commission_rate" class="money-input" inputmode="numeric"
             value="<?= e(money($s['commission_rate'], false)) ?>">
      <div class="hint">مثال: اگر ۱۰۰۰ باشد، ۲۵۰ امتیاز = <?= toman(250 * (float)$s['commission_rate']) ?></div>
    </div>
  </div>

  <!-- ================= کنترل قیمت و تخفیف ================= -->
  <div class="card">
    <div class="card-head"><h3><?= icon('lock') ?> کنترل قیمت و تخفیف</h3></div>
    <p class="hint mb-4">هر دو کنترل به‌صورت پیش‌فرض خاموش‌اند. با روشن کردن آن‌ها،
      فاکتوری که از حد بگذرد برای تایید سرپرست علامت‌گذاری می‌شود (ثبت آن متوقف نمی‌شود).</p>

    <?php settingSwitch('enforce_discount_cap', 'اعمال سقف تخفیف'); ?>

    <div class="row">
      <div class="field col">
        <label for="discount_cap_percent">سقف تخفیف بدون تایید (درصد)</label>
        <input id="discount_cap_percent" name="discount_cap_percent" type="number" min="0" max="100"
               value="<?= e($s['discount_cap_percent']) ?>">
      </div>
      <div class="field col">
        <label for="discount_cap_amount">سقف مبلغی تخفیف (تومان)</label>
        <input id="discount_cap_amount" name="discount_cap_amount" class="money-input" inputmode="numeric"
               value="<?= e(money($s['discount_cap_amount'], false)) ?>">
        <div class="hint">۰ یعنی بدون سقف مبلغی.</div>
      </div>
    </div>

    <hr>

    <?php settingSwitch('enforce_price_floor', 'اعمال کف قیمت فروش'); ?>

    <div class="field">
      <label for="price_floor_percent">کف قیمت (درصدی از میانگین فروش ۹۰ روز اخیر همان کالا)</label>
      <input id="price_floor_percent" name="price_floor_percent" type="number" min="0" max="100"
             value="<?= e($s['price_floor_percent']) ?>">
      <div class="hint">چون کالاها قیمت ثابت ندارند، مبنای مقایسه میانگین قیمت فروش اخیر
        همان کالاست. کالای بدون سابقه فروش مشمول این کنترل نمی‌شود.</div>
    </div>
  </div>

  <!-- ================= بخش‌های سیستم ================= -->
  <div class="card">
    <div class="card-head"><h3><?= icon('list') ?> فعال/غیرفعال کردن بخش‌ها</h3></div>
    <p class="hint mb-4">بخش خاموش‌شده برای همه پنهان می‌شود؛ فقط شما به‌عنوان مدیر
      همچنان دسترسی دارید تا بتوانید دوباره روشنش کنید.</p>

    <?php
    settingSwitch('feature_reports',     'گزارش‌ها و داشبورد');
    settingSwitch('feature_customers',   'بخش مشتریان');
    settingSwitch('feature_products',    'بخش کالاها');
    settingSwitch('feature_loading',     'تحویل بار به افراد شرکت (نوع کار ۴)');
    settingSwitch('feature_debt_report', 'گزارش بدهی مشتریان');
    settingSwitch('feature_offline',     'حالت آفلاین و صف‌بندی محلی',
        'اگر خاموش شود، ثبت کار فقط با اینترنت فعال ممکن است.');
    ?>
  </div>

  <!-- ================= بک‌آپ ================= -->
  <div class="card">
    <div class="card-head"><h3><?= icon('database') ?> بک‌آپ</h3></div>
    <?php settingSwitch('backup_enabled', 'بک‌آپ خودکار شبانه فعال باشد'); ?>
    <div class="field">
      <label for="backup_keep">تعداد بک‌آپی که نگه داشته شود</label>
      <input id="backup_keep" name="backup_keep" type="number" min="1" max="365"
             value="<?= e($s['backup_keep']) ?>">
      <div class="hint">بک‌آپ‌های قدیمی‌تر خودکار حذف می‌شوند.</div>
    </div>
    <a class="btn btn-ghost btn-block" href="<?= e(url('admin/backup.php')) ?>">مدیریت بک‌آپ‌ها</a>
  </div>

  <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('check') ?> ذخیره تنظیمات</button>
</form>

<!-- ================= پله‌های پورسانت ================= -->
<form method="post" class="mt-4">
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="tiers">

  <div class="card">
    <div class="card-head">
      <h3>جدول پله‌ای پورسانت</h3>
      <button type="button" class="btn btn-sm btn-ghost" id="addTier"><?= icon('plus') ?> پله</button>
    </div>
    <p class="hint mb-4">فقط وقتی «شیوه محاسبه» روی پله‌ای باشد استفاده می‌شود.
      هر پله نرخ خودش را روی امتیازهای همان بازه اعمال می‌کند.
      ستون «تا» را برای آخرین پله خالی بگذارید.</p>

    <div id="tierRows">
      <?php foreach ($tiers ?: [['min_points' => 0, 'max_points' => null, 'rate_per_point' => 0]] as $t): ?>
        <div class="row tier-row" style="align-items:flex-end">
          <div class="field col"><label>از امتیاز</label>
            <input name="tier_min[]" type="number" min="0" value="<?= e((string)$t['min_points']) ?>"></div>
          <div class="field col"><label>تا امتیاز</label>
            <input name="tier_max[]" type="number" min="0" value="<?= e($t['max_points'] === null ? '' : (string)$t['max_points']) ?>"
                   placeholder="بی‌نهایت"></div>
          <div class="field col"><label>تومان به ازای هر امتیاز</label>
            <input name="tier_rate[]" inputmode="numeric" value="<?= e((string)(int)$t['rate_per_point']) ?>"></div>
          <div class="field" style="flex:0 0 46px">
            <button type="button" class="icon-btn del-tier" aria-label="حذف پله"><?= icon('trash') ?></button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <button class="btn btn-primary btn-block" type="submit">ذخیره پله‌ها</button>
  </div>
</form>

<script<?= nonceAttr() ?>>
(() => {
  const host = document.getElementById('tierRows');

  host.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.del-tier');
    if (!btn) { return; }
    if (host.querySelectorAll('.tier-row').length > 1) {
      btn.closest('.tier-row').remove();
    } else {
      btn.closest('.tier-row').querySelectorAll('input').forEach(i => { i.value = ''; });
    }
  });

  document.getElementById('addTier').addEventListener('click', () => {
    const row = host.querySelector('.tier-row').cloneNode(true);
    row.querySelectorAll('input').forEach(i => { i.value = ''; });
    host.appendChild(row);
  });
})();
</script>

<?php layout_footer();
