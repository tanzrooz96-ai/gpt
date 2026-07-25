<?php
/**
 * ساخت آیکون‌های PWA با GD — بدون وابستگی به ابزار بیرونی.
 * نشانه: یک جعبه ایزومتریک کهربایی روی زمینه سرمه‌ای تیره (هماهنگ با تم).
 * اجرا:  php tools/make-icons.php
 */
declare(strict_types=1);

$out = dirname(__DIR__) . '/assets/icons';
if (!is_dir($out)) { mkdir($out, 0775, true); }

/** رسم مستطیل با گوشه گرد */
function roundedRect($img, float $x, float $y, float $w, float $h, float $r, int $color): void
{
    imagefilledrectangle($img, (int)($x + $r), (int)$y, (int)($x + $w - $r), (int)($y + $h), $color);
    imagefilledrectangle($img, (int)$x, (int)($y + $r), (int)($x + $w), (int)($y + $h - $r), $color);
    $d = (int)($r * 2);
    imagefilledellipse($img, (int)($x + $r),      (int)($y + $r),      $d, $d, $color);
    imagefilledellipse($img, (int)($x + $w - $r), (int)($y + $r),      $d, $d, $color);
    imagefilledellipse($img, (int)($x + $r),      (int)($y + $h - $r), $d, $d, $color);
    imagefilledellipse($img, (int)($x + $w - $r), (int)($y + $h - $r), $d, $d, $color);
}

/**
 * @param bool $maskable ناحیه امن کوچک‌تر برای آیکون‌های maskable اندروید
 */
function makeIcon(int $size, string $file, bool $maskable = false, bool $transparentBg = false): void
{
    $img = imagecreatetruecolor($size, $size);
    imagealphablending($img, true);
    imagesavealpha($img, true);
    imageantialias($img, true);

    if ($transparentBg) {
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    } else {
        // زمینه سرمه‌ای با گرادیان عمودی ملایم
        for ($y = 0; $y < $size; $y++) {
            $t = $y / max(1, $size - 1);
            $r = (int)round(0x0B + (0x12 - 0x0B) * $t);
            $g = (int)round(0x12 + (0x1D - 0x12) * $t);
            $b = (int)round(0x20 + (0x33 - 0x20) * $t);
            imageline($img, 0, $y, $size, $y, imagecolorallocate($img, $r, $g, $b));
        }
        // ماسک گوشه‌گرد فقط برای آیکون غیر maskable (اندروید خودش برش می‌زند)
        if (!$maskable) {
            $mask = imagecreatetruecolor($size, $size);
            imagealphablending($mask, false);
            imagesavealpha($mask, true);
            imagefill($mask, 0, 0, imagecolorallocatealpha($mask, 0, 0, 0, 127));
            roundedRect($mask, 0, 0, $size - 1, $size - 1, $size * 0.22, imagecolorallocate($mask, 255, 255, 255));

            $final = imagecreatetruecolor($size, $size);
            imagealphablending($final, false);
            imagesavealpha($final, true);
            for ($y = 0; $y < $size; $y++) {
                for ($x = 0; $x < $size; $x++) {
                    $m = imagecolorat($mask, $x, $y);
                    $alpha = ($m >> 24) & 0x7F;
                    $src = imagecolorat($img, $x, $y);
                    imagesetpixel($final, $x, $y, ($alpha << 24) | ($src & 0xFFFFFF));
                }
            }
            imagedestroy($mask);
            imagedestroy($img);
            $img = $final;
            imagealphablending($img, true);
        }
    }

    // --- جعبه ایزومتریک ---
    $scale = $maskable ? 0.40 : 0.52;
    $cx = $size / 2;
    $cy = $size / 2;
    $w  = $size * $scale;        // نصف پهنا
    $hw = $w / 2;
    $hh = $hw * 0.5;             // ارتفاع لوزی بالا
    $bh = $hw * 0.86;            // ارتفاع بدنه

    $amber     = imagecolorallocate($img, 0xF5, 0xA6, 0x23);
    $amberDark = imagecolorallocate($img, 0xC4, 0x82, 0x14);
    $gold      = imagecolorallocate($img, 0xD4, 0xAF, 0x37);
    $teal      = imagecolorallocate($img, 0x2D, 0xD4, 0xBF);

    $top = $cy - $hh - $bh / 2;

    // وجه بالا (لوزی)
    imagefilledpolygon($img, [
        (int)$cx,        (int)$top,
        (int)($cx + $hw), (int)($top + $hh),
        (int)$cx,        (int)($top + $hh * 2),
        (int)($cx - $hw), (int)($top + $hh),
    ], $amber);

    // وجه راست
    imagefilledpolygon($img, [
        (int)($cx + $hw), (int)($top + $hh),
        (int)($cx + $hw), (int)($top + $hh + $bh),
        (int)$cx,        (int)($top + $hh * 2 + $bh),
        (int)$cx,        (int)($top + $hh * 2),
    ], $amberDark);

    // وجه چپ
    imagefilledpolygon($img, [
        (int)($cx - $hw), (int)($top + $hh),
        (int)($cx - $hw), (int)($top + $hh + $bh),
        (int)$cx,        (int)($top + $hh * 2 + $bh),
        (int)$cx,        (int)($top + $hh * 2),
    ], $gold);

    // نوار فیروزه‌ای روی وجه بالا — تاکید سرد تم
    $bw = $hw * 0.20;
    imagefilledpolygon($img, [
        (int)($cx - $bw), (int)($top + $hh * 0.62),
        (int)($cx + $bw), (int)($top + $hh * 0.62),
        (int)($cx + $bw), (int)($top + $hh * 1.38),
        (int)($cx - $bw), (int)($top + $hh * 1.38),
    ], $teal);

    imagepng($img, $file, 9);
    imagedestroy($img);
    echo "  ساخته شد: " . basename($file) . " (" . $size . "×" . $size . ")\n";
}

makeIcon(192, $out . '/icon-192.png');
makeIcon(512, $out . '/icon-512.png');
makeIcon(512, $out . '/icon-maskable-512.png', true);
makeIcon(180, $out . '/apple-touch-icon.png');
makeIcon(32,  $out . '/favicon-32.png');

echo "تمام شد.\n";
