<?php
/**
 * نمودارهای SVG سمت سرور — بدون هیچ کتابخانه/CDN خارجی.
 * پالت: کهربایی (اصلی)، فیروزه‌ای (ثانویه)، طلایی (برجسته).
 */
require_once __DIR__ . '/jalali.php';

const CHART_COLORS = ['var(--amber)', 'var(--teal)', 'var(--gold)', '#8B9BD4', 'var(--red)', 'var(--green)'];

/** کوتاه‌سازی عدد برای محور: ۱.۲م (میلیون) / ۴۵۰ه (هزار) */
function chart_compact($n): string
{
    $n = (float) $n;
    if ($n >= 1000000) {
        return fa_digits(round($n / 1000000, 1)) . 'م';
    }
    if ($n >= 1000) {
        return fa_digits(round($n / 1000)) . 'ه';
    }
    return fa_digits((int) $n);
}

/**
 * نمودار ستونی (تک/چند سری، با امکان استک).
 * $labels: برچسب‌های محور X — $series: [['name'=>..,'values'=>[..]], ...]
 */
function chart_bars(array $labels, array $series, array $opts = []): string
{
    $H = $opts['height'] ?? 200;
    $stacked = !empty($opts['stacked']);
    $n = count($labels);
    if ($n === 0 || !$series) {
        return '<p class="hint center">داده‌ای برای نمایش نیست</p>';
    }

    $max = 0;
    for ($i = 0; $i < $n; $i++) {
        $sum = 0;
        foreach ($series as $s) {
            $v = (float) ($s['values'][$i] ?? 0);
            $sum = $stacked ? $sum + $v : max($sum, $v);
        }
        $max = max($max, $sum);
    }
    if ($max <= 0) {
        $max = 1;
    }

    $groupW = $stacked ? 26 : (14 * count($series) + 8);
    $gap = 12;
    $padX = 42;
    $padTop = 12;
    $padBot = 26;
    $W = max(300, $n * ($groupW + $gap) + $padX + 10);
    $plotH = $H - $padTop - $padBot;

    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '" role="img" style="min-width:100%">';

    // خطوط راهنما + محور اعداد (سمت راست برای RTL)
    for ($g = 0; $g <= 3; $g++) {
        $val = $max * $g / 3;
        $y = $padTop + $plotH - ($plotH * $g / 3);
        $svg .= '<line x1="0" y1="' . $y . '" x2="' . ($W - $padX) . '" y2="' . $y . '" stroke="var(--line)" stroke-width="1"/>';
        $svg .= '<text x="' . ($W - $padX + 6) . '" y="' . ($y + 4) . '" fill="var(--text-faint)" font-size="10" font-family="Vazirmatn,sans-serif">' . chart_compact($val) . '</text>';
    }

    for ($i = 0; $i < $n; $i++) {
        // راست‌به‌چپ: اولین برچسب سمت راست
        $gx = $W - $padX - (($i + 1) * ($groupW + $gap)) + $gap / 2;
        $cx = $gx + $groupW / 2;

        if ($stacked) {
            $yCursor = $padTop + $plotH;
            foreach ($series as $si => $s) {
                $v = (float) ($s['values'][$i] ?? 0);
                $h = $plotH * $v / $max;
                if ($h > 0.5) {
                    $yCursor -= $h;
                    $svg .= '<rect x="' . $gx . '" y="' . $yCursor . '" width="' . $groupW . '" height="' . $h . '" rx="3" fill="' . CHART_COLORS[$si % 6] . '" opacity="0.92"/>';
                }
            }
        } else {
            foreach ($series as $si => $s) {
                $v = (float) ($s['values'][$i] ?? 0);
                $h = max(0, $plotH * $v / $max);
                $bx = $gx + $si * 14;
                if ($h > 0.5) {
                    $svg .= '<rect x="' . $bx . '" y="' . ($padTop + $plotH - $h) . '" width="12" height="' . $h . '" rx="3" fill="' . CHART_COLORS[$si % 6] . '" opacity="0.92"/>';
                }
            }
        }
        $svg .= '<text x="' . $cx . '" y="' . ($H - 8) . '" fill="var(--text-dim)" font-size="10" text-anchor="middle" font-family="Vazirmatn,sans-serif">' . h($labels[$i]) . '</text>';
    }
    $svg .= '</svg>';

    $legend = '';
    if (count($series) > 1) {
        $legend = '<div class="chart-legend">';
        foreach ($series as $si => $s) {
            $legend .= '<span><span class="dot" style="background:' . CHART_COLORS[$si % 6] . '"></span>' . h($s['name'] ?? '') . '</span>';
        }
        $legend .= '</div>';
    }
    return '<div class="chart-box">' . $svg . '</div>' . $legend;
}

/** نمودار میله‌ای افقی — مناسب لیدربرد و پرفروش‌ها. $rows: [[label, value, subLabel?], ...] */
function chart_hbars(array $rows, array $opts = []): string
{
    if (!$rows) {
        return '<p class="hint center">داده‌ای برای نمایش نیست</p>';
    }
    $max = max(array_map(fn($r) => (float) $r[1], $rows));
    if ($max <= 0) {
        $max = 1;
    }
    $money = !empty($opts['money']);
    $color = $opts['color'] ?? 'var(--amber)';

    $out = '<div>';
    foreach ($rows as $i => $r) {
        $pct = round(100 * (float) $r[1] / $max);
        $val = $money ? fa_money($r[1]) : fa_digits($r[1]);
        $c = is_string($color) ? $color : CHART_COLORS[$i % 6];
        $out .= '<div style="margin-bottom:10px">'
              . '<div style="display:flex;justify-content:space-between;font-size:.8rem;margin-bottom:3px">'
              . '<span>' . h($r[0]) . (isset($r[2]) ? ' <span class="meta">' . h($r[2]) . '</span>' : '') . '</span>'
              . '<span class="num" style="color:' . $c . '">' . $val . '</span></div>'
              . '<div style="height:8px;border-radius:6px;background:var(--soft);overflow:hidden">'
              . '<div style="height:100%;width:' . $pct . '%;border-radius:6px;background:' . $c . '"></div></div></div>';
    }
    return $out . '</div>';
}
