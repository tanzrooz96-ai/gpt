<?php
/**
 * فرم انتخاب بازه زمانی — مشترک بین همه گزارش‌ها.
 * پیش از include، متغیر $rangeK را تعیین کنید.
 */
declare(strict_types=1);

/** @param array $extra فیلدهای مخفی اضافی */
function range_filter(string $current, array $extra = []): void
{
    $presets = [
        'today'      => 'امروز',
        'yesterday'  => 'دیروز',
        'week'       => 'این هفته',
        'last7'      => '۷ روز اخیر',
        'month'      => 'این ماه',
        'last_month' => 'ماه قبل',
        'last30'     => '۳۰ روز اخیر',
        'year'       => 'امسال',
    ];
    ?>
    <form method="get" class="mb-4">
      <?php foreach ($extra as $k => $v): ?>
        <input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>">
      <?php endforeach; ?>
      <div class="tabbar">
        <?php foreach ($presets as $k => $label): ?>
          <a href="<?= e(pageUrl(['range' => $k, 'page' => null])) ?>"
             class="<?= $current === $k ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </div>
    </form>
    <?php
}
