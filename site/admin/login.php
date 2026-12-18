<?php
require __DIR__ . '/../../app/admin.php';
if (me()) redirect('/admin/');
$error = ''; $email = strtolower(post('email'));
if (is_post()) {
    csrf_check();
    if (too_many('login', 8, 15)) $error = 'Too many tries. Wait 15 minutes.';
    else {
        $u = q1('SELECT * FROM users WHERE email = ?', [$email]);
        // an unknown email does the same slow work, so timing gives nothing away
        $ok = $u ? password_verify((string) ($_POST['password'] ?? ''), $u['hash']) : password_hash('x', PASSWORD_DEFAULT) === '';
        if ($u && $ok) { sign_in($u); q("UPDATE users SET last_login = datetime('now') WHERE id = ?", [$u['id']]); redirect('/admin/'); }
        note_attempt('login'); $error = 'That email and password do not match.';
    }
}
csrf(); head('Sign in'); ?>
<form method="post" class="card gate">
  <h1>Shop admin</h1>
  <?= csrf_field() ?>
  <?= field('Email', 'email', $email, 'type="email" autocomplete="username" required autofocus') ?>
  <?= field('Password', 'password', '', 'type="password" autocomplete="current-password" required') ?>
  <?php if ($error): ?><p class="flash bad" role="alert"><?= h($error) ?></p><?php endif ?>
  <button class="btn red">Sign in</button>
</form>
<?php foot();
