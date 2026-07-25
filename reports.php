<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/charts.php';
$u = require_role('admin', 'supervisor');

if (!feature_enabled('feature_reports')) {
    page_header('گزارش‌ها');
    echo '<div class="card glass empty-state"><p>بخش گزارش‌ها غیرفعال است.</p></div>';
    page_footer();
    exit;
}

$isAdmin = $u['role'] === 'admin';

$tabs = [
    'sales'     => 'فروش',
    'employees' => 'کارمندان',
    'cashflow'  => 'نقدینگی',
    'leaders'   => 'لیدربرد',
    'products'  => 'کالاها',
];
if ($isAdmin) {
    $tabs['debts'] = 'بدهی‌ها';
}
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'sales';

$periods = ['today' => 'امروز', 'week' => 'این هفته', 'month' => 'این ماه', '30d' => '۳۰ روز', '90d' => '۹۰ روز'];
$period = isset($periods[$_GET['p'] ?? '']) ? $_GET['p'] : '30d';
[$from, $to] = $period === '90d'
    ? [date('Y-m-d', strtotime('-89 days')), date('Y-m-d')]
    : jrange($period === '30d' ? 'x30' : $period);

/** برچسب کوتاه شمسی برای محور روز: «۲ مرد» */
function day_label(string $ymd): string
{
    [$jy, $jm, $jd] = gregorian_to_jalali(...array_map('intval', explode('-', $ymd)));
    return fa_digits($jd) . ' ' . mb_substr(JALALI_MONTHS[$jm], 0, 3);
}

page_header('گزارش‌ها', ['nav' => 'reports']);
?>

<div class="seg mb" style="overflow-x:auto">
<?php foreach ($tabs as $k => $fa): ?>
  <a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>&p=<?= $period ?>"><?= $fa ?></a>
<?php endforeach; ?>
</div>
<?php if ($tab !== 'debts'): ?>
<div class="seg mb">
<?php foreach ($periods as $k => $fa): ?>
  <a class="<?= $period === $k ? 'on' : '' ?>" href="?tab=<?= $tab ?>&p=<?= $k ?>"><?= $fa ?></a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php /* ---------------- فروش ---------------- */ ?>
<?php if ($tab === 'sales'):
    $sum = qOne("SELECT COALESCE(SUM(total_amount),0) s, COUNT(*) c, COALESCE(SUM(discount_amount),0) d
                 FROM invoices WHERE status <> 'canceled' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
    $daily = qAll("SELECT DATE(created_at) d, SUM(total_amount) s
                   FROM invoices WHERE status <> 'canceled' AND DATE(created_at) BETWEEN ? AND ?
                   GROUP BY DATE(created_at) ORDER BY d", [$from, $to]);
    $map = array_column($daily, 's', 'd');
    $labels = [];
    $vals = [];
    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
        $key = date('Y-m-d', $d);
        $labels[] = day_label($key);
        $vals[] = (int) ($map[$key] ?? 0);
    }
    $byEmp = qAll("SELECT us.full_name, COALESCE(SUM(i.total_amount),0) s, COUNT(*) c
                   FROM invoices i JOIN users us ON us.id = i.employee_id
                   WHERE i.status <> 'canceled' AND DATE(i.created_at) BETWEEN ? AND ?
                   GROUP BY i.employee_id, us.full_name ORDER BY s DESC LIMIT 30", [$from, $to]);
?>
<div class="stats-row">
  <div class="stat-card glass"><div class="stat-label">فروش کل</div>
    <div class="stat-value accent-amber num"><?= fa_money($sum['s']) ?> <small>تومان</small></div></div>
  <div class="stat-card glass"><div class="stat-label">تعداد فاکتور</div>
    <div class="stat-value num"><?= fa_digits($sum['c']) ?></div></div>
  <div class="stat-card glass"><div class="stat-label">تخفیف داده‌شده</div>
    <div class="stat-value accent-red num"><?= fa_money($sum['d']) ?> <small>تومان</small></div></div>
</div>
<div class="card glass chart-card">
  <h3>روند فروش روزانه</h3>
  <?= chart_bars($labels, [['name' => 'فروش', 'values' => $vals]]) ?>
</div>
<div class="card glass chart-card">
  <h3>فروش به تفکیک کارمند</h3>
  <?= chart_hbars(array_map(fn($r) => [$r['full_name'], (int) $r['s'], fa_digits($r['c']) . ' فاکتور'], $byEmp), ['money' => true]) ?>
</div>
<?php endif; ?>

<?php /* ---------------- کارمندان ---------------- */ ?>
<?php if ($tab === 'employees'):
    $rows = qAll("SELECT us.full_name,
                         COALESCE(SUM(i.total_amount),0) sales,
                         SUM(CASE WHEN i.work_type IN (1,2) THEN 1 ELSE 0 END) visits,
                         COUNT(*) cnt,
                         COALESCE(SUM(i.points_total),0) pts
                  FROM invoices i JOIN users us ON us.id = i.employee_id
                  WHERE i.status <> 'canceled' AND DATE(i.created_at) BETWEEN ? AND ?
                  GROUP BY i.employee_id, us.full_name ORDER BY sales DESC LIMIT 30", [$from, $to]);
?>
<div class="card glass chart-card">
  <h3>مقایسه‌ی کارمندان</h3>
  <div class="table-wrap" style="box-shadow:none">
  <table class="tbl">
    <thead><tr><th>کارمند</th><th>فروش</th><th>ویزیت</th><th>کل ثبت‌ها</th><th>امتیاز</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= h($r['full_name']) ?></td>
        <td class="num accent-amber"><?= fa_money($r['sales']) ?></td>
        <td class="num"><?= fa_digits($r['visits']) ?></td>
        <td class="num"><?= fa_digits($r['cnt']) ?></td>
        <td class="num accent-gold"><?= fa_digits($r['pts']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="center hint">داده‌ای نیست</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</div>
<div class="card glass chart-card">
  <h3>فروش کارمندان</h3>
  <?= chart_hbars(array_map(fn($r) => [$r['full_name'], (int) $r['sales']], $rows), ['money' => true]) ?>
</div>
<div class="card glass chart-card">
  <h3>امتیاز کارمندان</h3>
  <?= chart_hbars(array_map(fn($r) => [$r['full_name'], (int) $r['pts']], $rows), ['color' => '#D4AF37']) ?>
</div>
<?php endif; ?>

<?php /* ---------------- نقدینگی ---------------- */ ?>
<?php if ($tab === 'cashflow'):
    $tot = qAll("SELECT method, COALESCE(SUM(amount),0) s FROM payments
                 WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY method", [$from, $to]);
    $totMap = array_column($tot, 's', 'method');
    $daily = qAll("SELECT DATE(created_at) d, method, SUM(amount) s FROM payments
                   WHERE DATE(created_at) BETWEEN ? AND ?
                   GROUP BY DATE(created_at), method ORDER BY d", [$from, $to]);
    $byDay = [];
    foreach ($daily as $r) {
        $byDay[$r['d']][$r['method']] = (int) $r['s'];
    }
    $labels = [];
    $sCash = [];
    $sCard = [];
    $sTrans = [];
    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
        $key = date('Y-m-d', $d);
        $labels[] = day_label($key);
        $sCash[] = $byDay[$key]['cash'] ?? 0;
        $sCard[] = $byDay[$key]['card'] ?? 0;
        $sTrans[] = $byDay[$key]['transfer'] ?? 0;
    }
?>
<div class="stats-row">
  <div class="stat-card glass"><div class="stat-label">نقدی</div>
    <div class="stat-value accent-amber num"><?= fa_money($totMap['cash'] ?? 0) ?> <small>تومان</small></div></div>
  <div class="stat-card glass"><div class="stat-label">کارت‌خوان</div>
    <div class="stat-value accent-teal num"><?= fa_money($totMap['card'] ?? 0) ?> <small>تومان</small></div></div>
  <div class="stat-card glass"><div class="stat-label">حواله بانکی</div>
    <div class="stat-value accent-gold num"><?= fa_money($totMap['transfer'] ?? 0) ?> <small>تومان</small></div></div>
</div>
<div class="card glass chart-card">
  <h3>جریان نقدینگی روزانه</h3>
  <?= chart_bars($labels, [
      ['name' => 'نقدی', 'values' => $sCash],
      ['name' => 'کارت‌خوان', 'values' => $sCard],
      ['name' => 'حواله', 'values' => $sTrans],
  ], ['stacked' => true]) ?>
</div>
<?php endif; ?>

<?php /* ---------------- لیدربرد ---------------- */ ?>
<?php if ($tab === 'leaders'):
    $rows = qAll("SELECT us.full_name, COALESCE(SUM(i.points_total),0) pts
                  FROM invoices i JOIN users us ON us.id = i.employee_id
                  WHERE i.status <> 'canceled' AND DATE(i.created_at) BETWEEN ? AND ?
                  GROUP BY i.employee_id, us.full_name
                  HAVING pts > 0 ORDER BY pts DESC LIMIT 20", [$from, $to]);
?>
<div class="card glass chart-card">
  <h3>لیدربرد امتیاز و پورسانت</h3>
  <?php if (!$rows): ?><p class="hint center">داده‌ای نیست</p><?php endif; ?>
  <?php foreach ($rows as $i => $r): ?>
  <div class="list-item" style="background:rgba(255,255,255,0.03);box-shadow:none">
    <span class="badge <?= $i === 0 ? 'badge-gold' : 'badge-muted' ?> num" style="min-width:30px;text-align:center"><?= fa_digits($i + 1) ?></span>
    <div class="grow"><div class="list-title"><?= h($r['full_name']) ?></div></div>
    <div style="text-align:left">
      <div class="num accent-gold" style="font-weight:700"><?= fa_digits($r['pts']) ?> امتیاز</div>
      <div class="meta num">≈ <?= fa_money(commission_for_points((int) $r['pts'])) ?> تومان پورسانت</div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php /* ---------------- کالاها ---------------- */ ?>
<?php if ($tab === 'products'):
    $rows = qAll("SELECT ii.product_name, SUM(ii.qty) q, SUM(ii.line_total) s
                  FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id
                  WHERE i.status <> 'canceled' AND DATE(i.created_at) BETWEEN ? AND ?
                  GROUP BY ii.product_name ORDER BY s DESC LIMIT 20", [$from, $to]);
?>
<div class="card glass chart-card">
  <h3>پرفروش‌ترین کالاها (مبلغ)</h3>
  <?= chart_hbars(array_map(fn($r) => [$r['product_name'], (int) $r['s'], fa_digits($r['q']) . ' عدد'], $rows), ['money' => true]) ?>
</div>
<div class="card glass chart-card">
  <h3>پرفروش‌ترین کالاها (تعداد)</h3>
  <?php
    $byQty = $rows;
    usort($byQty, fn($a, $b) => $b['q'] <=> $a['q']);
    echo chart_hbars(array_map(fn($r) => [$r['product_name'], (int) $r['q']], array_slice($byQty, 0, 20)), ['color' => '#2DD4BF']);
  ?>
</div>
<?php endif; ?>

<?php /* ---------------- بدهی‌ها (فقط ادمین) ---------------- */ ?>
<?php if ($tab === 'debts' && $isAdmin):
    [$page, $pp, $off] = paginate(30);
    $rows = qAll("SELECT c.id, c.name, c.phone,
                         COALESCE(d.debt,0) - COALESCE(p.paid,0) AS bal, d.oldest
                  FROM customers c
                  JOIN (SELECT customer_id, SUM(debt_amount) debt,
                               MIN(CASE WHEN debt_amount > 0 THEN created_at END) oldest
                        FROM invoices WHERE status <> 'canceled'
                        GROUP BY customer_id HAVING SUM(debt_amount) > 0) d ON d.customer_id = c.id
                  LEFT JOIN (SELECT customer_id, SUM(amount) paid FROM payments
                             WHERE kind = 'debt' GROUP BY customer_id) p ON p.customer_id = c.id
                  HAVING bal > 0 ORDER BY bal DESC LIMIT $pp OFFSET $off");
    $totalDebt = 0;
    foreach ($rows as $r) {
        $totalDebt += (int) $r['bal'];
    }
?>
<div class="stat-card glass mb">
  <div class="stat-label">جمع بدهی این صفحه</div>
  <div class="stat-value accent-red num"><?= fa_money($totalDebt) ?> <small>تومان</small></div>
</div>
<div class="table-wrap glass">
<table class="tbl">
  <thead><tr><th>مشتری</th><th>بدهی</th><th>از تاریخ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= h($r['name']) ?><div class="meta num"><?= $r['phone'] ? fa_digits(h($r['phone'])) : '' ?></div></td>
      <td class="num accent-red"><?= fa_money($r['bal']) ?></td>
      <td class="num"><?= jdate_short($r['oldest']) ?></td>
      <td><a class="btn btn-sm btn-ghost" href="<?= BASE_URL ?>/customer.php?id=<?= (int) $r['id'] ?>">پرونده</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="4" class="center hint">بدهکاری وجود ندارد 🎉</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?tab=debts&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <?php if (count($rows) === $pp): ?><a class="btn btn-sm btn-ghost" href="?tab=debts&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<?php page_footer(); ?>
