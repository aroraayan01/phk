<?php
/* The picture people see when a product link is shared: the product on its colour, with its googly eyes. 1200 x 630. */
require __DIR__ . '/../app/bootstrap.php';
const TINTS = ['sky' => [169, 211, 245], 'haldi' => [255, 210, 63], 'pink' => [247, 168, 196], 'mint' => [143, 214, 180]];
$fallback = function (): never { header('Location: img/og-home.jpg'); exit; };
$p = q1('SELECT p.slug, p.bg, p.eyes, c.img, c.flat FROM products p JOIN colours c ON c.product_id = p.id WHERE p.slug = ? AND ' . ON_SALE . ' ORDER BY c.sort LIMIT 1', [get('p')]);
if (!$p || !function_exists('imagecreatefromwebp')) $fallback();

$dir = data_dir() . '/og'; $file = "$dir/{$p['slug']}-" . substr(hash('sha256', json_encode($p)), 0, 12) . '.jpg';
if (!is_file($file)) {
    $src = @imagecreatefromwebp(__DIR__ . '/' . $p['img']); if (!$src) $fallback();
    $k = 2; $W = 1200 * $k; $H = 630 * $k;   // drawn at double size, then shrunk, so the edges are smooth
    $im = imagecreatetruecolor($W, $H); $bg = $p['flat'] ? [255, 255, 255] : (TINTS[$p['bg']] ?? TINTS['sky']);
    imagefill($im, 0, 0, imagecolorallocate($im, ...$bg));
    // the middle of the photo is where the product is, so it is drawn larger than the frame
    $h = (int) ($H * 1.34); $w = (int) ($h * imagesx($src) / imagesy($src)); $x = intdiv($W - $w, 2); $y = (int) ($H * -.13);
    imagecopyresampled($im, $src, $x, $y, 0, 0, $w, $h, imagesx($src), imagesy($src));
    $e = json_decode($p['eyes'], true) ?: []; $ball = @imagecreatefromwebp(__DIR__ . '/img/eyeball.webp');
    if (count($e) === 5 && $ball) foreach ([[$e[0], $e[1]], [$e[2], $e[3]]] as [$ex, $ey]) {
        $d = (int) ($e[4] * 2 * $w); $cx = (int) ($x + $ex * $w); $cy = (int) ($y + $ey * $h);
        imagecopyresampled($im, $ball, $cx - intdiv($d, 2), $cy - intdiv($d, 2), 0, 0, $d, $d, imagesx($ball), imagesy($ball));
        $px = (int) ($cx - $d * .05); $py = (int) ($cy + $d * .08);
        imagefilledellipse($im, $px, $py, (int) ($d * .52), (int) ($d * .52), imagecolorallocate($im, 20, 7, 11));
        imagefilledellipse($im, (int) ($px - $d * .09), (int) ($py - $d * .1), (int) ($d * .14), (int) ($d * .14), imagecolorallocate($im, 255, 255, 255));
    }
    $out = imagecreatetruecolor(1200, 630); imagecopyresampled($out, $im, 0, 0, 0, 0, 1200, 630, $W, $H);
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    foreach (glob("$dir/{$p['slug']}-" . str_repeat('[0-9a-f]', 12) . '.jpg') ?: [] as $old) unlink($old);   // the picture from before the last edit
    if (!imagejpeg($out, $file, 86)) $fallback();
}
header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($file)); header('Cache-Control: public, max-age=3600');
readfile($file);
