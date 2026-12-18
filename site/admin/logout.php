<?php
require __DIR__ . '/../../app/admin.php';
if (is_post()) { csrf_check(); $_SESSION = []; session_destroy(); setcookie('phk_admin', '', ['expires' => 1, 'path' => '/']); }
redirect('/admin/login.php');
