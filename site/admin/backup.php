<?php
/* Copies of the database, one a day. Only the owner can download them: they hold every customer's details. */
require __DIR__ . '/../../app/admin.php';
$u = admin('team'); if ($u['role'] !== 'owner') redirect('/admin/');
$files = array_reverse(glob(backup_dir() . '/phk-*.sqlite') ?: []);
$send = function (string $path, string $name, string $type) {
    header("Content-Type: $type"); header('Content-Length: ' . filesize($path)); header("Content-Disposition: attachment; filename=\"$name\""); header('Cache-Control: no-store'); while (ob_get_level()) ob_end_clean(); readfile($path);
};
if (is_post()) {
    if (post('do') === 'now') { $err = backup_db(true); if (!$err) log_act($u, 'Made a backup', '/admin/backup.php'); flash($err ? "The backup did not work: $err." : 'Backup made.', $err ? 'bad' : 'ok'); }
    if (post('do') === 'get') foreach ($files as $f) if (basename($f) === post('file')) { log_act($u, 'Downloaded the backup ' . basename($f)); $send($f, basename($f), 'application/vnd.sqlite3'); exit; }
    if (post('do') === 'photos' && class_exists('ZipArchive')) {
        set_time_limit(300); $tmp = tempnam(sys_get_temp_dir(), 'phk'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
        foreach (glob(__DIR__ . '/../uploads/*.webp') ?: [] as $p) { $z->addFile($p, 'uploads/' . basename($p)); $z->setCompressionName('uploads/' . basename($p), ZipArchive::CM_STORE); }
        $any = $z->numFiles; $z->close();
        if ($any) { log_act($u, 'Downloaded the product photos'); $send($tmp, 'phk-photos-' . date('Y-m-d') . '.zip', 'application/zip'); unlink($tmp); exit; }
        @unlink($tmp); flash('No photos have been uploaded yet.', 'bad');
    }
    redirect('/admin/backup.php');
}
$err = backup_db(); $files = array_reverse(glob(backup_dir() . '/phk-*.sqlite') ?: []);
head('Backups', 'team', $u); ?>
<div class="top"><h1>Backups</h1><a class="btn" href="/admin/team.php">Back to Team</a></div>
<div class="narrow">
<p>The shop copies its database every day and keeps the last <?= BACKUPS ?> copies. They hold orders, customers, products, stock and settings.</p>
<p class="flash warn">These copies are on the same server as the shop. If the server dies, they go with it. Download one every week and keep it somewhere only you can open, because it has every customer's address.</p>
<?php if ($err): ?><p class="flash bad">Today's backup did not work: <?= h($err) ?>.</p><?php endif ?>
<div class="row"><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="now"><button class="btn">Make one now</button></form><?php if (class_exists('ZipArchive')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="photos"><button class="btn">Download the photos</button></form><?php endif ?></div>
<?php if (!$files): ?><p class="none">No backups yet.</p><?php else: ?><ul class="log gap"><?php foreach ($files as $f): ?>
  <li class="person"><b><?= h(date('j M Y', strtotime(substr(basename($f), 4, 10)))) ?></b><span><?= number_format(filesize($f) / 1048576, 1) ?> MB <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="get"><input type="hidden" name="file" value="<?= h(basename($f)) ?>"><button class="link">Download</button></form></span></li><?php endforeach ?></ul><?php endif ?>
</div>
<?php foot();
