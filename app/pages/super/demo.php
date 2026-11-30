<?php
require_once APP . '/demo_cleanup.php';
$u = me();
if (is_post()) {
    if (post('confirm') !== 'DELETE') flash('Nothing was removed. Type DELETE in capital letters to confirm.', 'err');
    elseif (!password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) flash('Nothing was removed. Your password is not correct.', 'err');
    else {
        try { flash(remove_demo_data(!empty($_POST['posts']), !empty($_POST['jobs']))); }
        catch (Throwable $x) { flash('Nothing was removed: ' . $x->getMessage(), 'err'); }
    }
    redirect('super/demo');
}
$schools = demo_schools(); $slugs = demo_post_slugs();
$nPosts = (int)val('SELECT COUNT(*) FROM posts WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')', $slugs);
$nJobs = (int)val('SELECT COUNT(*) FROM jobs WHERE title IN (?,?,?)', DEMO_JOBS);
dash_header('Demo data');
if (!$schools && !$nPosts && !$nJobs): ?>
<div class="card center"><h3>No demo data</h3><p class="muted">The sample school, posts and job openings have been removed.</p></div>
<?php dash_footer(); return; endif; ?>
<div class="alert alert-warn">Removing demo data <b>cannot be undone</b> from this screen. A database backup is made automatically before anything is deleted.</div>
<?php foreach ($schools as $sc): $counts = demo_school_counts((int)$sc['id']); $real = $counts['Logins with a real e-mail address'] + $counts['Admission applications from real addresses']; ?>
<div class="card"><div class="card-head"><h3><?= e($sc['name']) ?></h3><?= badge('Sample school', 'amber') ?></div>
  <?php if ($real): ?><div class="alert alert-err">This sample school contains <b><?= $real ?></b> record(s) with real e-mail addresses. If you used it for real work, do not delete it.</div><?php endif; ?>
  <div class="table-wrap"><table><?php foreach ($counts as $k => $v) echo '<tr><th style="width:320px">' . e($k) . '</th><td><b>' . $v . '</b></td></tr>'; ?></table></div></div>
<?php endforeach; ?>
<div class="card" style="max-width:640px"><h3>Remove demo data</h3>
  <p class="muted">Deletes <?= $schools ? 'the sample school(s) above with every login and record in them' : 'the sample content you tick' ?>. Your super admin login and all other schools stay.</p>
  <form method="post"><?= csrf_field() ?>
    <div class="pw-opts"><label><input type="checkbox" name="jobs" value="1" checked><span>Also remove the sample job openings (<?= $nJobs ?>)</span></label>
      <label><input type="checkbox" name="posts" value="1"><span>Also remove the sample blog articles (<?= $nPosts ?>)</span></label></div>
    <p><label>Type DELETE to confirm</label><input name="confirm" required autocomplete="off" placeholder="DELETE"></p>
    <p><label>Your password</label><input type="password" name="password" required autocomplete="current-password"></p>
    <button class="btn btn-danger"<?= confirm_attr('Delete the demo data now?') ?>>Delete demo data</button></form></div>
<?php dash_footer(); ?>
