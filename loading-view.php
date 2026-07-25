<?php
/** نمایش رکورد بارگیری. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();

$id = inputInt('id', 0);
$l  = DB::one(
    'SELECT l.*, r.full_name AS receiver_name, u.full_name AS recorder_name
     FROM loadings l
     JOIN users r ON r.id = l.receiver_id
     JOIN users u ON u.id = l.recorded_by
     WHERE l.id = ? LIMIT 1',
    [$id]
);

if (!$l) {
    http_response_code(404);
    layout_header('یافت نشد', ['back' => 'loadings.php']);
    empty_state('این رکورد بارگیری وجود ندارد.', 'box');
    layout_footer();
    exit;
}

// کارمند فقط بارگیری‌هایی که خودش ثبت کرده یا تحویل گرفته
if (!Auth::can('loading.view.all')
    && (int)$l['recorded_by'] !== (int)Auth::id()
    && (int)$l['receiver_id'] !== (int)Auth::id()) {
    Audit::log('access_denied', 'loading', $id);
    http_response_code(403);
    require APP_ROOT . '/pages/_403.php';
    exit;
}

$items = DB::all('SELECT * FROM loading_items WHERE loading_id = ? ORDER BY id LIMIT 500', [$id]);

$actions = '<button type="button" class="icon-btn no-print" onclick="window.print()" aria-label="چاپ">'
         . icon('print') . '</button>';

layout_header('بارگیری ' . Jalali::faDigits($l['loading_no']), [
    'back' => 'loadings.php', 'actions' => $actions, 'narrow' => true,
]);
?>

<div class="card">
  <div class="receipt">
    <div class="r-head">
      <h2 style="margin-bottom:2px"><?= e(App::get('company_name', 'سامانه پخش')) ?></h2>
      <div class="small faint">حواله بارگیری — بدون اثر مالی</div>
      <div class="bold gold mt-2 num"><?= e(Jalali::faDigits($l['loading_no'])) ?></div>
      <div class="small faint"><?= e(Jalali::full($l['created_at'])) ?> — ساعت <?= e(Jalali::format('H:i', $l['created_at'])) ?></div>
    </div>

    <div class="r-line"><span class="lbl">تحویل‌گیرنده</span><span class="bold"><?= e($l['receiver_name']) ?></span></div>
    <div class="r-line"><span class="lbl">ثبت‌کننده</span><span><?= e($l['recorder_name']) ?></span></div>

    <div class="section-title">اقلام</div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>کالا</th><th>تعداد</th></tr></thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr><td class="wrap"><?= e($it['product_name']) ?></td>
                <td class="num bold"><?= faNum($it['qty']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="r-line total"><span>جمع کل</span><span class="num"><?= faNum($l['total_qty']) ?> عدد</span></div>

    <?php if ($l['note']): ?>
      <div class="section-title">توضیحات</div>
      <p class="small"><?= nl2br(e($l['note'])) ?></p>
    <?php endif; ?>

    <div class="row mt-4" style="gap:24px;padding-top:24px">
      <div class="col center small faint">امضای تحویل‌دهنده</div>
      <div class="col center small faint">امضای تحویل‌گیرنده</div>
    </div>
  </div>
</div>

<?php layout_footer();
