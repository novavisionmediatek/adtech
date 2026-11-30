<?php
$u = me();
$l = row('SELECT l.*, c.name cname, c.section, sub.name sname, COALESCE(li.period,0) period FROM lectures l JOIN classes c ON c.id=l.class_id JOIN subjects sub ON sub.id=l.subject_id LEFT JOIN lecture_info li ON li.lecture_id=l.id WHERE l.id=? AND l.faculty_id=?', [(int)inp('id'), $u['id']]);
if (!$l) render_error(404, 'Lecture not found', 'This lecture does not exist or is not yours.');
$items = lecture_items([(int)$l['id']])[$l['id']] ?? [];
if (is_post()) {
    try {
        $title = post('title'); if ($title === '') throw new RuntimeException('Lecture name is required.');
        $date = post('date') ?: date('Y-m-d'); if (!valid_date($date)) throw new RuntimeException('Invalid lecture date.');
        run('UPDATE lectures SET title=?, description=?, lecture_date=? WHERE id=?', [mb_substr($title, 0, 150), post('description'), $date, $l['id']]);
        set_lecture_period((int)$l['id'], (int)post('period'));
        $names = (array)($_POST['name'] ?? []);
        foreach ($items as $i) if (isset($names[$i['id']]) && is_string($names[$i['id']])) set_item_name((int)$i['id'], $names[$i['id']]);
        $new = trim(post('new_link'));
        if ($new !== '') {
            if (!preg_match('#^https?://[^\s]+$#i', $new)) throw new RuntimeException('The new link must start with http:// or https://');
            set_item_name(ins("INSERT INTO lecture_items(lecture_id,kind,url) VALUES(?,'link',?)", [$l['id'], $new]), post('new_name'));
        }
        audit('lecture_edited', $title); flash('Lecture saved.'); redirect('faculty/lectures');
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    redirect('faculty/lecture_edit?id=' . (int)$l['id']);
}
$names = item_names(array_column($items, 'id'));
dash_header('Edit lecture', '<a class="btn btn-sm" href="/faculty/lectures">&larr; Lectures</a><a class="btn btn-sm btn-primary" href="/faculty/quiz?lecture=' . (int)$l['id'] . '">MCQ test</a>');
?>
<div class="card"><h3>Class <?= e(cls($l)) ?> &middot; <?= e($l['sname']) ?></h3><form method="post"><?= csrf_field() ?><div class="form-grid">
  <div class="full"><label>Lecture name *</label><input name="title" required maxlength="150" value="<?= e($l['title']) ?>"></div>
  <div><label>Lecture date</label><input type="date" name="date" value="<?= e($l['lecture_date'] ?: substr((string)$l['created_at'], 0, 10)) ?>"></div>
  <div><label>Period</label><select name="period"><option value="0">Not set</option><?php for ($i = 1; $i <= 8; $i++) echo '<option value="' . $i . '"' . ((int)$l['period'] === $i ? ' selected' : '') . '>Period ' . $i . ' (' . e(period_time($i)) . ')</option>'; ?></select></div>
  <div class="full"><label>Description</label><textarea name="description"><?= e($l['description']) ?></textarea></div></div>
  <h3 style="margin-top:20px">Video and file names</h3><p class="muted small">The name appears on the video player. Leave empty to use the lecture name.</p>
  <?php foreach ($items as $i): ?><p><label><?= e($i['kind'] === 'file' ? $i['file_name'] : mb_strimwidth((string)$i['url'], 0, 80, '...')) ?></label><input name="name[<?= (int)$i['id'] ?>]" maxlength="150" value="<?= e($names[$i['id']] ?? '') ?>" placeholder="Name shown to students"></p><?php endforeach; ?>
  <div class="link-row"><input name="new_name" maxlength="150" placeholder="New video name (optional)" aria-label="New video name"><input type="url" name="new_link" placeholder="Add another video link (optional)" aria-label="New video link"></div>
  <p><button class="btn btn-primary">Save lecture</button></p></form></div>
<?php dash_footer(); ?>
