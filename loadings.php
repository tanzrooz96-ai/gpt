<?php
/** فهرست بارگیری‌ها. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();
Auth::requireFeature('feature_loading');

$pg     = paginate(App::getInt('items_per_page', 25));
$rangeK = (string)input('range', 'last30');
$range  = Jalali::range($rangeK);

$where  = ['l.created_at >= ?', 'l.created_at < ?'];
$params = [$range['from'], $range['to']];

// کارمند فقط بارگیری‌های خودش (ثبت‌شده یا تحویل‌گرفته)
if (!Auth::can('loading.view.all')) {
    $where[]  = '(l.recorded_by = ? OR l.receiver_id = ?)';
    $params[] = Auth::id();
    $params[] = Auth::id();
}

$sql   = 'WHERE ' . implode(' AND ', $where);
$total = (int)DB::scalar("SELECT COUNT(*) FROM loadings l $sql", $params);

$rows = DB::all(
    "SELECT l.id, l.loading_no, l.total_qty, l.created_at,
            r.full_name AS receiver_name, u.full_name AS recorder_name
     FROM loadings l
     JOIN users r ON r.id = l.receiver_id
     JOIN users u ON u.id = l.recorded_by
     $sql
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

$actions = Auth::can('loading.create')
    ? '<a class="icon-btn" href="' . e(url('loading.php')) . '" aria-label="بارگیری جدید">' . icon('plus') . '</a>'
    : '';

layout_header('بارگیری‌ها', ['sub' => $range['label'], 'actions' => $actions]);
?>

<form class="filters" method="get">
  <div class="field">
    <label for="frange">بازه</label>
    <select id="frange" name="range" onchange="this.form.submit()">
      <?php foreach (['today'=>'امروز','week'=>'این هفته','last7'=>'۷ روز اخیر','month'=>'این ماه','last30'=>'۳۰ روز اخیر','year'=>'امسال'] as $k=>$lbl): ?>
        <option value="<?= e($k) ?>" <?= $rangeK === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
</form>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('بارگیری‌ای در این بازه ثبت نشده است.', 'box'); ?></div>
<?php else: ?>
  <div class="card flush">
    <?php foreach ($rows as $l): ?>
      <a class="list-row" href="<?= e(url('loading-view.php?id=' . (int)$l['id'])) ?>">
        <span class="avatar teal"><?= e(mb_substr($l['receiver_name'], 0, 1, 'UTF-8')) ?></span>
        <span class="main">
          <span class="title"><?= e($l['receiver_name']) ?></span>
          <span class="meta">
            <span><?= e(Jalali::faDigits($l['loading_no'])) ?></span>
            <span><?= e(Jalali::dateTime($l['created_at'])) ?></span>
            <span>ثبت: <?= e($l['recorder_name']) ?></span>
          </span>
        </span>
        <span class="trail"><span class="badge shipped plain num"><?= faNum($l['total_qty']) ?> عدد</span></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
