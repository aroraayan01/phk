<?php
require __DIR__ . '/../../app/admin.php';
$u = admin();
if (is_post()) {
    $do = post('do'); $new = (string) ($_POST['new'] ?? '');
    if ($do !== 'remove' && strlen($new) < 10) flash('Use at least 10 characters for the password.', 'bad');
    elseif ($do === 'password') {
        if (too_many('login', 8, 15)) flash('Too many tries. Wait 15 minutes.', 'bad');
        elseif (!password_verify((string) ($_POST['old'] ?? ''), $u['hash'])) { note_attempt('login'); flash('Your current password is not right.', 'bad'); }
        else { q('UPDATE users SET hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]); sign_in(q1('SELECT * FROM users WHERE id = ?', [$u['id']])); flash('Password changed. Other devices are signed out.'); }
    } elseif ($do === 'add') {
        $email = strtolower(post('email')); $name = clip(post('name'), 60);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') flash('Enter a name and a correct email.', 'bad');
        elseif (qv('SELECT 1 FROM users WHERE email = ?', [$email])) flash('That email is already on the team.', 'bad');
        else { q('INSERT INTO users (email, name, hash) VALUES (?, ?, ?)', [$email, $name, password_hash($new, PASSWORD_DEFAULT)]); flash("$name can sign in now."); }
    } elseif ($do === 'remove' && (int) post('id') !== (int) $u['id']) { q('DELETE FROM users WHERE id = ?', [(int) post('id')]); flash('Removed from the team.'); }
    redirect('/admin/team.php');
}
head('Team', 'team', $u); ?>
<h1>Team</h1>
<div class="narrow">
<div class="card"><h2>Who can sign in</h2><ul class="log"><?php foreach (q('SELECT * FROM users ORDER BY id') as $x): ?>
  <li class="person"><div><b><?= h($x['name']) ?></b><?= $x['id'] === $u['id'] ? ' (you)' : '' ?><br><small><?= h($x['email']) ?>, <?= $x['last_login'] ? 'last here ' . when($x['last_login']) : 'never signed in' ?></small></div>
    <?php if ($x['id'] !== $u['id']): ?><form method="post" onsubmit="return confirm('Remove this person?')"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="link">Remove</button></form><?php endif ?></li><?php endforeach ?></ul></div>
<form method="post" class="card"><h2>Add someone</h2><?= csrf_field() ?><input type="hidden" name="do" value="add">
  <div class="pair"><?= field('Name', 'name', '', 'required') ?><?= field('Email', 'email', '', 'type="email" required') ?></div>
  <?= field('Password for them', 'new', '', 'type="password" minlength="10" autocomplete="new-password" required', 'At least 10 characters. They can change it here. Everyone on the team can see and change everything.') ?><button class="btn">Add</button></form>
<form method="post" class="card"><h2>Change your password</h2><?= csrf_field() ?><input type="hidden" name="do" value="password">
  <?= field('Current password', 'old', '', 'type="password" autocomplete="current-password" required') ?><?= field('New password', 'new', '', 'type="password" minlength="10" autocomplete="new-password" required') ?><button class="btn">Change password</button></form>
</div>
<?php foot();
