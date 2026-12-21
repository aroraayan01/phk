<?php
require __DIR__ . '/../../app/admin.php';
if (me()) redirect('/admin/');
$error = ''; $email = strtolower(post('email'));
// with one login the password is enough; a second person on the team (or a seller) brings the email box back
$solo = (int) qv('SELECT COUNT(*) FROM users WHERE disabled = 0') === 1;
if (is_post()) {
    csrf_check();
    if (too_many('login', 8, 15)) $error = 'Too many tries. Wait 15 minutes.';
    else {
        $u = $solo ? q1('SELECT * FROM users WHERE disabled = 0') : q1('SELECT * FROM users WHERE email = ? AND disabled = 0', [$email]);
        // an unknown email does the same slow work, so timing gives nothing away
        $ok = $u ? password_verify((string) ($_POST['password'] ?? ''), $u['hash']) : password_hash('x', PASSWORD_DEFAULT) === '';
        if ($u && $ok && $u['role'] === 'seller' && !qv("SELECT 1 FROM sellers WHERE id = ? AND status IN ('active', 'paused')", [(int) $u['seller_id']])) $error = 'This seller account is closed. Talk to the Pagal Hai Kya team.';
        elseif ($u && $ok) { sign_in($u); q("UPDATE users SET last_login = datetime('now') WHERE id = ?", [$u['id']]); log_act($u, 'Signed in'); redirect('/admin/'); }
        else { note_attempt('login'); $error = $solo ? 'That password is not right.' : 'That email and password do not match.'; }
    }
}
csrf(); head('Sign in'); ?>
<form method="post" class="card gate">
  <img class="mark" src="/img/brand/phk-logo.svg" alt="" width="559" height="377">
  <h1>Shop admin</h1>
  <?= csrf_field() ?>
  <?= $solo ? '' : field('Email', 'email', $email, 'type="email" autocomplete="username" required autofocus') ?>
  <?= field('Password', 'password', '', 'type="password" autocomplete="current-password" required' . ($solo ? ' autofocus' : '')) ?>
  <?php if ($error): ?><p class="flash bad" role="alert"><?= h($error) ?></p><?php endif ?>
  <button class="btn red">Sign in</button>
</form>
<?php foot();
