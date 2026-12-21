<?php
/* How uploaded photos are treated: a cut-out stays whole and see-through, a white-background shot stays whole
   (the shop blends the white into the tile), a real photo is cropped to fill the shape.   php test/photos.php */
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
function ok(string $what, bool $pass): void { global $fails; echo ($pass ? '  ok ' : '  FAIL ') . "$what\n"; if (!$pass) $fails++; }
function make(string $kind): string {
    $im = imagecreatetruecolor(1400, 900); imagealphablending($im, false); imagesavealpha($im, true);
    imagefill($im, 0, 0, match ($kind) { 'cutout' => imagecolorallocatealpha($im, 0, 0, 0, 127), 'white' => imagecolorallocate($im, 252, 252, 252), 'photo' => imagecolorallocate($im, 120, 96, 70) });
    imagefilledrectangle($im, 500, 250, 900, 650, imagecolorallocate($im, 160, 80, 30));   // the bag
    $f = tempnam(sys_get_temp_dir(), 'phk'); $kind === 'cutout' ? imagepng($im, $f) : imagejpeg($im, $f, 90);
    return $f;
}
$made = [];
foreach (['cutout' => 0, 'white' => 1, 'photo' => 2] as $name => $want) {
    $f = make($name); [$path, $kind] = save_photo($f, filesize($f)); unlink($f); $made[] = $file = ROOT . '/site/' . $path;
    ok("$name upload is kind $want", $kind === $want);
    $out = imagecreatefromwebp($file); $corner = imagecolorat($out, 0, 0);
    ok("$name upload is 900 x 1000", imagesx($out) === 900 && imagesy($out) === 1000);
    if ($want === 0) ok('cut-out keeps a see-through edge', (($corner >> 24) & 127) > 100);
    if ($want === 1) ok('white shot is fitted, with white above and below', ($corner & 255) > 240);
    if ($want === 2) ok('real photo fills the shape, no white bars', ($corner & 255) < 200 && (imagecolorat($out, 450, 999) & 255) < 200);
}
foreach ($made as $f) @unlink($f);
echo $fails ? "$fails photo checks failed\n" : "photo checks passed\n";
exit($fails ? 1 : 0);
