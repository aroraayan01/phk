<?php
/* Owner only: who can sign in, and what each person can open. Seller logins live on each seller's page. */
require __DIR__ . '/../../app/admin.php';
$u = admin('team');
$areas = fn() => json_encode(array_values(array_intersect(array_keys(AREAS), is_array($_POST['areas'] ?? null) ? $_POST['areas'] : [])));
$owners = fn() => (int) qv("SELECT COUNT(*) FROM users WHERE role = 'owner' AND disabled = 0");
if (is_post()) {
    $do = post('do'); $id = (int) post('id'); $new = (string) ($_POST['new'] ?? '');
    $x = $id ? q1("SELECT * FROM users WHERE id = ? AND role <> 'seller'", [$id]) : null;
    $role = post('role') === 'owner' ? 'owner' : 'staff';
    if ($do === 'add') {
        $email = strtolower(post('email')); $name = clip(post('name'), 60);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') flash('Enter a name and a correct email.', 'bad');
        elseif (strlen($new) < 10) flash('Use at least 10 characters for the password.', 'bad');
        elseif (qv('SELECT 1 FROM users WHERE email = ?', [$email])) flash('That email can already sign in.', 'bad');
        elseif ($role === 'staff' && $areas() === '[]') flash('Tick at least one thing they can open.', 'bad');
        else { q('INSERT INTO users (email, name, hash, role, areas) VALUES (?, ?, ?, ?, ?)', [$email, $name, password_hash($new, PASSWORD_DEFAULT), $role, $role === 'owner' ? '[]' : $areas()]); log_act($u, "Added $name ($email) as " . ($role === 'owner' ? 'an owner' : 'staff'), '/admin/team.php'); flash("$name can sign in now with $email."); }
    } elseif (!$x || $x['id'] === $u['id']) flash('You cannot change your own login here. Use Your account.', 'bad');
    elseif ($do === 'access') {
        if ($x['role'] === 'owner' && $role === 'staff' && $owners() < 2) flash('The shop needs at least one owner.', 'bad');
        elseif ($role === 'staff' && $areas() === '[]') flash('Tick at least one thing they can open, or switch them off.', 'bad');
        else { q('UPDATE users SET role = ?, areas = ? WHERE id = ?', [$role, $role === 'owner' ? '[]' : $areas(), $id]); log_act($u, "Changed what {$x['name']} can open", '/admin/team.php'); flash("Saved. {$x['name']} sees the change on their next click."); }
    } elseif ($do === 'switch') {
        if (!$x['disabled'] && $x['role'] === 'owner' && $owners() < 2) flash('The shop needs at least one owner.', 'bad');
        else { q('UPDATE users SET disabled = 1 - disabled WHERE id = ?', [$id]); log_act($u, ($x['disabled'] ? 'Switched on ' : 'Switched off ') . $x['name'], '/admin/team.php'); flash($x['disabled'] ? "{$x['name']} can sign in again." : "{$x['name']} is signed out and cannot sign in."); }
    } elseif ($do === 'password') {
        if (strlen($new) < 10) flash('Use at least 10 characters for the password.', 'bad');
        else { q('UPDATE users SET hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $id]); log_act($u, "Set a new password for {$x['name']}", '/admin/team.php'); flash("New password set. {$x['name']} is signed out everywhere."); }
    } elseif ($do === 'remove') {
        if ($x['role'] === 'owner' && !$x['disabled'] && $owners() < 2) flash('The shop needs at least one owner.', 'bad');
        else { q('DELETE FROM users WHERE id = ?', [$id]); log_act($u, "Removed {$x['name']} ({$x['email']})", '/admin/team.php'); flash('Removed. Their past actions stay in the activity log.'); }
    }
    redirect('/admin/team.php');
}
$ticks = fn(array $on) => implode('', array_map(fn($k, $a) => '<label class="check small"><input type="checkbox" name="areas[]" value="' . $k . '"' . (in_array($k, $on, true) ? ' checked' : '') . '> <span><b>' . $a[0] . '</b><br><small>' . h($a[1]) . '</small></span></label>', array_keys(AREAS), AREAS));
$roles = fn(string $r) => '<label class="f"><span>Role</span><select name="role" class="role"><option value="staff">Staff: only what is ticked</option><option value="owner"' . ($r === 'owner' ? ' selected' : '') . '>Owner: everything, including this page</option></select></label>';
$people = q("SELECT * FROM users WHERE role <> 'seller' ORDER BY disabled, role = 'staff', name")->fetchAll();
head('Team', 'team', $u); ?>
<div class="top"><h1>Team</h1><div class="row"><a class="btn" href="/admin/backup.php">Backups</a><a class="btn" href="/admin/activity.php">Activity log</a></div></div>
<p>Owners can open everything. Staff only see what is ticked for them. Seller logins are on each <a href="/admin/sellers.php">seller's page</a>.</p>
<div class="cols">
<section>
<?php foreach ($people as $x): $mine = $x['id'] === $u['id']; $on = $x['seen_at'] && strtotime($x['seen_at'] . ' UTC') > time() - 300; ?>
  <div class="card <?= $x['disabled'] ? 'dim' : '' ?>">
    <div class="person"><div><h2><?= h($x['name']) ?><?= $mine ? ' (you)' : '' ?> <span class="pill <?= $x['role'] === 'owner' ? 'confirmed' : '' ?>"><?= $x['role'] === 'owner' ? 'Owner' : 'Staff' ?></span><?= $x['disabled'] ? ' <span class="pill cancelled">Switched off</span>' : ($on ? ' <span class="pill delivered">Online</span>' : '') ?></h2>
      <small><?= h($x['email']) ?>, <?= $x['last_login'] ? 'last signed in ' . when($x['last_login']) : 'never signed in' ?></small></div></div>
    <?php if (!$mine): ?>
    <details><summary>Change access, password or switch off</summary>
      <form method="post" class="gap"><?= csrf_field() ?><input type="hidden" name="do" value="access"><input type="hidden" name="id" value="<?= $x['id'] ?>">
        <?= $roles($x['role']) ?><fieldset class="areas"><legend>Can open</legend><?= $ticks(json_decode($x['areas'], true) ?: []) ?></fieldset><button class="btn">Save access</button></form>
      <form method="post" class="gap row"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input class="in" name="new" type="password" minlength="10" autocomplete="new-password" placeholder="New password for them" aria-label="New password for <?= h($x['name']) ?>" required><button class="btn">Set</button></form>
      <div class="row gap"><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="switch"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn"><?= $x['disabled'] ? 'Switch on' : 'Switch off' ?></button></form>
        <form method="post" onsubmit="return confirm('Remove this login for good?')"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="link">Remove</button></form></div>
    </details>
    <?php else: ?><p><a href="/admin/account.php">Change your password</a></p><?php endif ?>
  </div>
<?php endforeach ?>
</section>
<aside>
  <form method="post" class="card"><h2>Add someone</h2><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <?= field('Name', 'name', '', 'required') ?><?= field('Email', 'email', '', 'type="email" required') ?>
    <?= field('Password for them', 'new', '', 'type="password" minlength="10" autocomplete="new-password" required', 'At least 10 characters. Send it to them privately. They can change it under Your account.') ?>
    <?= $roles('staff') ?><fieldset class="areas"><legend>Can open</legend><?= $ticks(['orders']) ?></fieldset>
    <button class="btn red">Add</button></form>
</aside>
</div>
<script>for (const s of document.querySelectorAll('select.role')) { const f = s.closest('form').querySelector('.areas'), go = () => { f.hidden = s.value === 'owner' }; s.onchange = go; go() }</script>
<?php foot();
