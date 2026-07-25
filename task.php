<?php
/**
 * UI فاکتور — مشترک بین ۷ نوع کار (همه به‌جز نوع ۴ بارگیری).
 *
 * شش مرحله: مشتری → کالا → پرداخت → زمان ارسال → توضیحات → مرور نهایی
 * مراحل سمت کلاینت جابه‌جا می‌شوند تا در حالت آفلاین هم کامل کار کند؛
 * ثبت نهایی از طریق api/invoice.php یا صف آفلاین انجام می‌شود.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('invoice.create');

$type = inputInt('type', 0);
if (!isset(TASK_TYPES[$type]) || !TASK_TYPES[$type]['invoice']) {
    flash('error', 'نوع کار نامعتبر است.');
    redirect('home.php');
}

$paymentOnly = taskIsPaymentOnly($type);

// کالاهای فعال — داخل صفحه تزریق می‌شوند تا گرید بدون درخواست شبکه بالا بیاید
$products = [];
if (!$paymentOnly) {
    foreach (DB::all(
        'SELECT id, name, image_path, points FROM products
         WHERE is_active = 1 ORDER BY sort_order, name LIMIT 1000'
    ) as $p) {
        $products[] = [
            'id'     => (int)$p['id'],
            'name'   => $p['name'],
            'points' => (int)$p['points'],
            'image'  => $p['image_path'] ? url('uploads/products/' . $p['image_path']) : null,
        ];
    }
}

$config = [
    'taskType'     => $type,
    'taskLabel'    => taskLabel($type),
    'paymentOnly'  => $paymentOnly,
    'allowEmpty'   => App::enabled('allow_empty_visit') && in_array($type, [1, 2], true),
    'apiInvoice'   => url('api/invoice.php'),
    'apiCustomers' => url('api/customers.php'),
    'homeUrl'      => url('home.php'),
    'products'     => $products,
    'discountCap'  => [
        'on'      => App::enabled('enforce_discount_cap'),
        'percent' => App::getFloat('discount_cap_percent', 100),
        'amount'  => App::getFloat('discount_cap_amount', 0),
    ],
];

layout_header(taskLabel($type), ['back' => 'home.php', 'sub' => Jalali::full()]);
?>

<ol class="steps" id="stepBar" aria-hidden="true">
  <li class="active"></li><li></li><li></li><li></li><li></li><li></li>
</ol>

<form id="invoiceForm" novalidate>

<!-- ================= مرحله ۱: انتخاب مشتری ================= -->
<section class="step" data-step="1">
  <div class="step-head"><span class="n">۱</span><h2>انتخاب مشتری</h2></div>

  <div class="card">
    <div class="search-box">
      <span class="ico"><?= icon('search') ?></span>
      <input type="search" id="custSearch" placeholder="نام یا شماره تلفن مشتری…"
             autocomplete="off" enterkeyhint="search" aria-label="جست‌وجوی مشتری">
    </div>
    <div class="search-results" id="custResults" role="listbox" aria-label="نتایج جست‌وجو"></div>

    <div id="custPicked" class="hidden mt-3"></div>

    <button type="button" class="btn btn-ghost btn-block mt-3" id="btnNewCustomer">
      <?= icon('plus') ?> ثبت سریع مشتری جدید
    </button>
  </div>

  <div class="btn-row">
    <button type="button" class="btn btn-primary" data-next disabled id="next1">ادامه</button>
  </div>
</section>

<!-- ================= مرحله ۲: انتخاب کالا ================= -->
<?php if (!$paymentOnly): ?>
<section class="step hidden" data-step="2">
  <div class="step-head"><span class="n">۲</span><h2>انتخاب کالا</h2></div>

  <div class="search-box mb-3">
    <span class="ico"><?= icon('search') ?></span>
    <input type="search" id="prodSearch" placeholder="جست‌وجوی کالا…" autocomplete="off"
           aria-label="جست‌وجوی کالا">
  </div>

  <p class="hint mb-3">
    هر بار لمس کارت، یک عدد اضافه می‌کند. برای تعدادهای بزرگ، عدد را مستقیم
    در کادر پایین کارت بنویسید. قیمت واحد را هم برای هر قلم وارد کنید.
  </p>

  <div class="product-grid" id="productGrid"></div>

  <div id="noProducts" class="empty hidden">
    <?= icon('box') ?>
    <p>هنوز کالایی ثبت نشده است.</p>
    <?php if (Auth::can('product.manage')): ?>
      <a class="btn btn-primary btn-sm" href="<?= e(url('products.php')) ?>">افزودن کالا</a>
    <?php endif; ?>
  </div>

  <div class="sticky-summary">
    <div class="sum-main">
      <div class="sum-label"><span id="itemCount">۰</span> قلم انتخاب شده</div>
      <div class="sum-value"><span id="subtotalView">۰</span> تومان</div>
    </div>
    <button type="button" class="btn btn-ghost btn-sm" data-prev>قبلی</button>
    <button type="button" class="btn btn-primary btn-sm" data-next>ادامه</button>
  </div>
</section>
<?php endif; ?>

<!-- ================= مرحله ۳: پرداخت ================= -->
<section class="step hidden" data-step="3">
  <div class="step-head"><span class="n"><?= $paymentOnly ? '۲' : '۳' ?></span><h2>پرداخت</h2></div>

  <?php if ($paymentOnly): ?>
    <div class="card">
      <div class="between">
        <span class="muted">بدهی فعلی مشتری</span>
        <span class="bold gold num" id="customerDebtView">—</span>
      </div>
    </div>
  <?php else: ?>
    <div class="card">
      <div class="between"><span class="muted">جمع اقلام</span>
        <span class="bold num" id="payySubtotal">۰</span></div>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="label">روش پرداخت</div>
    <div class="chips mb-4" id="methodChips">
      <label class="chip on"><input type="radio" name="paymode" value="cash" checked><?= icon('cash') ?> نقدی</label>
      <label class="chip"><input type="radio" name="paymode" value="pos"><?= icon('card') ?> کارت‌خوان</label>
      <label class="chip"><input type="radio" name="paymode" value="transfer"><?= icon('bank') ?> حواله بانکی</label>
      <label class="chip"><input type="radio" name="paymode" value="mixed"><?= icon('list') ?> ترکیبی</label>
    </div>

    <!-- تک‌روشی -->
    <div id="singlePay">
      <div class="field">
        <label for="payAmount">مبلغ دریافتی (تومان)</label>
        <input id="payAmount" class="money-input" type="text" inputmode="numeric" value="0">
        <div class="hint">
          <button type="button" class="btn btn-sm btn-ghost" id="btnPayFull">پرداخت کامل</button>
        </div>
      </div>
    </div>

    <!-- ترکیبی: جمع سه روش باید با کل فاکتور برابر شود -->
    <div id="mixedPay" class="hidden">
      <div class="field"><label for="mixCash">نقدی</label>
        <input id="mixCash" class="money-input mix" type="text" inputmode="numeric" value="0"></div>
      <div class="field"><label for="mixPos">کارت‌خوان</label>
        <input id="mixPos" class="money-input mix" type="text" inputmode="numeric" value="0"></div>
      <div class="field"><label for="mixTransfer">حواله بانکی</label>
        <input id="mixTransfer" class="money-input mix" type="text" inputmode="numeric" value="0"></div>
      <div class="field"><label for="mixRef">شماره پیگیری / مرجع (اختیاری)</label>
        <input id="mixRef" type="text" inputmode="numeric"></div>
    </div>
  </div>

  <!-- خلاصه مالی زنده -->
  <div class="card" id="payBreakdown">
    <div class="between mb-2"><span class="muted">جمع فاکتور</span>
      <span class="num bold" id="brkTotal">۰</span></div>
    <div class="between mb-2"><span class="muted">پرداخت شده</span>
      <span class="num green" id="brkPaid">۰</span></div>
    <div class="between mb-2 hidden" id="brkDiscountRow"><span class="muted">تخفیف</span>
      <span class="num amber" id="brkDiscount">۰</span></div>
    <hr style="margin:12px 0">
    <div class="between"><span class="bold" id="brkRemainLabel">باقیمانده</span>
      <span class="num bold gold" id="brkRemain">۰</span></div>
  </div>

  <!-- تصمیم برای باقیمانده -->
  <div class="card accent hidden" id="remainderBox">
    <h3><?= icon('alert') ?> مبلغ <span class="num gold" id="remainderAmount">۰</span> تومان باقی مانده است</h3>
    <p class="muted small">مانده حساب کنم یا تخفیف بدم؟</p>
    <div class="btn-row">
      <button type="button" class="btn btn-teal" id="btnAsBalance"><?= icon('wallet') ?> مانده حساب</button>
      <button type="button" class="btn btn-ghost" id="btnAsDiscount"><?= icon('tag') ?> تخفیف بده</button>
    </div>
  </div>

  <div class="btn-row">
    <button type="button" class="btn btn-ghost" data-prev>قبلی</button>
    <button type="button" class="btn btn-primary" data-next id="next3">ادامه</button>
  </div>
</section>

<!-- ================= مرحله ۴: زمان ارسال ================= -->
<section class="step hidden" data-step="4">
  <div class="step-head"><span class="n"><?= $paymentOnly ? '۳' : '۴' ?></span><h2>زمان ارسال</h2></div>

  <div class="card">
    <div class="chips" id="deliveryChips">
      <?php foreach (DELIVERY_TYPES as $k => $label): ?>
        <label class="chip <?= $k === 'normal' ? 'on' : '' ?>">
          <input type="radio" name="delivery" value="<?= e($k) ?>" <?= $k === 'normal' ? 'checked' : '' ?>>
          <?= icon($k === 'urgent' ? 'fire' : ($k === 'tomorrow' ? 'calendar' : 'truck')) ?>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="btn-row">
    <button type="button" class="btn btn-ghost" data-prev>قبلی</button>
    <button type="button" class="btn btn-primary" data-next>ادامه</button>
  </div>
</section>

<!-- ================= مرحله ۵: توضیحات ================= -->
<section class="step hidden" data-step="5">
  <div class="step-head"><span class="n"><?= $paymentOnly ? '۴' : '۵' ?></span><h2>توضیحات</h2></div>

  <div class="card">
    <div class="field">
      <label for="note">توضیحات (اختیاری)</label>
      <textarea id="note" maxlength="1000" placeholder="هر نکته‌ای که لازم است ثبت شود…"></textarea>
    </div>
  </div>

  <div class="btn-row">
    <button type="button" class="btn btn-ghost" data-prev>قبلی</button>
    <button type="button" class="btn btn-primary" data-next>مرور نهایی</button>
  </div>
</section>

<!-- ================= مرحله ۶: مرور نهایی ================= -->
<section class="step hidden" data-step="6">
  <div class="step-head"><span class="n"><?= $paymentOnly ? '۵' : '۶' ?></span><h2>مرور نهایی</h2></div>

  <div class="card" id="reviewBox"></div>

  <div class="alert info">
    <?= icon('info') ?>
    <div>پس از ثبت، وضعیت سفارش «در دست بررسی» خواهد بود و سرپرست آن را
      به «ارسال شد» یا «لغو شد» تغییر می‌دهد.</div>
  </div>

  <div class="btn-row">
    <button type="button" class="btn btn-ghost" data-prev>ویرایش</button>
    <button type="button" class="btn btn-primary btn-lg" id="btnSubmit">
      <?= icon('check') ?> ثبت قطعی فاکتور
    </button>
  </div>
</section>

</form>

<!-- ================= مودال مشتری جدید ================= -->
<div class="modal-backdrop" id="newCustModal" role="dialog" aria-modal="true" aria-labelledby="newCustTitle">
  <div class="modal">
    <div class="modal-grip"></div>
    <div class="modal-head">
      <h3 id="newCustTitle">ثبت سریع مشتری</h3>
      <button type="button" class="icon-btn" data-close aria-label="بستن"><?= icon('x') ?></button>
    </div>
    <div class="modal-body">
      <div class="field">
        <label for="ncName">نام مشتری <span class="req">*</span></label>
        <input id="ncName" required maxlength="160">
      </div>
      <div class="field">
        <label for="ncPhone">تلفن (اختیاری)</label>
        <input id="ncPhone" type="tel" inputmode="tel" maxlength="20" dir="ltr" style="text-align:left">
      </div>
      <div class="field">
        <label for="ncAddress">آدرس (اختیاری)</label>
        <textarea id="ncAddress" maxlength="400"></textarea>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" data-close>انصراف</button>
      <button type="button" class="btn btn-primary" id="btnSaveCustomer">ثبت مشتری</button>
    </div>
  </div>
</div>

<!-- ================= مودال تایید تخفیف ================= -->
<div class="modal-backdrop" id="discountModal" role="dialog" aria-modal="true" aria-labelledby="discTitle">
  <div class="modal">
    <div class="modal-grip"></div>
    <div class="modal-head">
      <h3 id="discTitle">تایید تخفیف</h3>
      <button type="button" class="icon-btn" data-close aria-label="بستن"><?= icon('x') ?></button>
    </div>
    <div class="modal-body">
      <div class="alert warning">
        <?= icon('alert') ?>
        <div id="discountQuestion">مطمئنی می‌خوای تخفیف بدی؟</div>
      </div>
      <p class="muted small" id="discountExtra"></p>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" data-close>نه، برگرد</button>
      <button type="button" class="btn btn-primary" id="btnConfirmDiscount">بله، تخفیف بده</button>
    </div>
  </div>
</div>

<script id="taskConfig" type="application/json"<?= nonceAttr() ?>><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php layout_footer(['scripts' => ['js/invoice.js']]);
