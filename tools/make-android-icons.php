<?php
/**
 * ساخت آیکون‌های لانچر اندروید از همان نشانه‌ای که در وب استفاده می‌شود.
 * اجرا: php tools/make-android-icons.php
 */
declare(strict_types=1);

$src = dirname(__DIR__) . '/assets/icons/icon-512.png';
$res = dirname(__DIR__) . '/android/app/src/main/res';

if (!is_file($src)) {
    exit("ابتدا php tools/make-icons.php را اجرا کنید.\n");
}

$sizes = [
    'mipmap-mdpi'    => 48,
    'mipmap-hdpi'    => 72,
    'mipmap-xhdpi'   => 96,
    'mipmap-xxhdpi'  => 144,
    'mipmap-xxxhdpi' => 192,
];

$img = imagecreatefrompng($src);
imagealphablending($img, false);
imagesavealpha($img, true);

foreach ($sizes as $dir => $px) {
    $target = $res . '/' . $dir;
    if (!is_dir($target)) {
        mkdir($target, 0775, true);
    }

    $out = imagecreatetruecolor($px, $px);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $img, 0, 0, 0, 0, $px, $px, imagesx($img), imagesy($img));
    imagepng($out, $target . '/ic_launcher.png', 9);
    imagedestroy($out);
    echo "  {$dir}/ic_launcher.png ({$px}×{$px})\n";
}

imagedestroy($img);
echo "تمام شد.\n";
