<?php
$u = me();
$pairs = q('SELECT DISTINCT t.class_id, t.subject_id, c.name cname, c.section, sub.name sname FROM timetable t JOIN classes c ON c.id=t.class_id JOIN subjects sub ON sub.id=t.subject_id
   WHERE t.faculty_id=? ORDER BY (c.name+0), c.section, sub.name', [$u['id']]);
if (is_post()) {
    try {
        if (post('action') === 'delete') {
            $l = row('SELECT * FROM lectures WHERE id=? AND faculty_id=?', [(int)post('id'), $u['id']]);
            if ($l) { delete_lecture($l); flash('Lecture deleted.'); }
        } else {
            if (!empty($_SERVER['CONTENT_LENGTH']) && empty($_POST) && empty($_FILES)) throw new RuntimeException('Upload too large for the server limit (max 300 MB).');
            [$cid, $sid2] = array_map('intval', explode('-', post('pair') . '-0'));
            $ok = false; foreach ($pairs as $p) if ((int)$p['class_id'] === $cid && (int)$p['subject_id'] === $sid2) $ok = true;
            if (!$ok) throw new RuntimeException('Choose one of your classes/subjects.');
            if (post('title') === '') throw new RuntimeException('Title is required.');
            $date = post('date') ?: date('Y-m-d'); if (!valid_date($date)) throw new RuntimeException('Invalid lecture date.');
            $links = []; // url => video name
            $names = array_values((array)($_POST['link_names'] ?? []));
            foreach (array_values((array)($_POST['links'] ?? [])) as $i => $lk) {
                $lk = trim((string)$lk); if ($lk === '') continue;
                if (!preg_match('#^https?://[^\s]+$#i', $lk)) throw new RuntimeException('Link "' . mb_strimwidth($lk, 0, 40, '...') . '" must start with http:// or https://');
                $links[$lk] ??= is_string($names[$i] ?? null) ? $names[$i] : '';
            }
            $files = save_uploads('files', 'lectures', ['mp4', 'webm', 'ogg', 'mp3', 'wav', 'm4a', 'pdf', 'ppt', 'pptx', 'doc', 'docx', 'jpg', 'jpeg', 'png'], 300 * 1048576);
            if (!$files && !$links) throw new RuntimeException('Add at least one file or link (YouTube, Google Drive, etc.).');
            $lid = ins('INSERT INTO lectures(school_id,class_id,subject_id,faculty_id,title,description,lecture_date) VALUES(?,?,?,?,?,?,?)',
                [$u['school_id'], $cid, $sid2, $u['id'], post('title'), post('description'), $date]);
            set_lecture_period($lid, (int)post('period'));
            $fileName = trim(post('file_title'));
            foreach ($files as $n => $f) {
                $item = ins("INSERT INTO lecture_items(lecture_id,kind,file_name,file_path) VALUES(?,'file',?,?)", [$lid, $f['name'], $f['path']]);
                if ($fileName !== '') set_item_name($item, $fileName . (count($files) > 1 ? ' - part ' . ($n + 1) : ''));
            }
            foreach ($links as $lk => $name) set_item_name(ins("INSERT INTO lecture_items(lecture_id,kind,url) VALUES(?,'link',?)", [$lid, $lk]), $name);
            audit('lecture_added', post('title')); flash('Lecture published with ' . count($files) . ' file(s) and ' . count($links) . ' link(s). Students of the class can see it now.');
            if (post('next') === 'test') redirect("faculty/quiz?lecture=$lid");
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    redirect('faculty/lectures');
}
$mine = q('SELECT DISTINCT s.id, s.name FROM lectures l JOIN subjects s ON s.id=l.subject_id WHERE l.faculty_id=? ORDER BY s.name', [$u['id']]);
[$view, $subject, $period, $bar] = list_toolbar($mine);
$w = 'l.faculty_id=?'; $p = [$u['id']];
if ($subject) { $w .= ' AND l.subject_id=?'; $p[] = $subject; }
if ($period) { $w .= ' AND li.period=?'; $p[] = $period; }
[$rows, $pager] = paginate('SELECT l.*, c.name cname, c.section, sub.name sname, COALESCE(li.period,0) period FROM lectures l JOIN classes c ON c.id=l.class_id JOIN subjects sub ON sub.id=l.subject_id LEFT JOIN lecture_info li ON li.lecture_id=l.id WHERE ' . $w . ' ORDER BY ' . list_order($view), $p, 10);
$ids = array_column($rows, 'id'); $items = lecture_items($ids); $tests = quizzes_for_lectures($ids);
dash_header('Lectures');
?>
<div class="card"><h3>Upload a lecture</h3>
<?php if (!$pairs): ?><p class="muted">You have no classes in the timetable yet. Ask the school admin to assign periods.</p><?php else: ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><div class="form-grid">
  <div><label>Class &amp; subject *</label><select name="pair" required><?php foreach ($pairs as $p) echo '<option value="' . (int)$p['class_id'] . '-' . (int)$p['subject_id'] . '">Class ' . e(cls($p)) . ' - ' . e($p['sname']) . '</option>'; ?></select></div>
  <div><label>Lecture date</label><input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
  <div><label>Period</label><select name="period"><option value="0">Not set</option><?php for ($i = 1; $i <= 8; $i++) echo '<option value="' . $i . '">Period ' . $i . ' (' . e(period_time($i)) . ')</option>'; ?></select></div>
  <div class="full"><label>Lecture name *</label><input name="title" required maxlength="150" placeholder="e.g. Fractions - Chapter 3"></div>
  <div class="full"><label>Description</label><textarea name="description" placeholder="What is covered in this lecture?"></textarea></div>
  <div class="full"><label>Video links <span class="muted">(YouTube, Google Drive, etc.) with the name to show on the player</span></label>
    <div id="link-list"><div class="link-row"><input name="link_names[]" maxlength="150" placeholder="Video name (optional)" aria-label="Video name"><input type="url" name="links[]" placeholder="https://youtube.com/..." aria-label="Video link"></div></div>
    <button type="button" class="btn btn-sm" id="add-link" style="margin-top:8px">+ Add another link</button></div>
  <div class="full"><label>Upload files <span class="muted">(video, audio, PDF, slides - several at once)</span></label>
    <div id="file-box"><input type="file" name="files[]" multiple accept=".mp4,.webm,.ogg,.mp3,.wav,.m4a,.pdf,.ppt,.pptx,.doc,.docx,.jpg,.jpeg,.png"></div>
    <button type="button" class="btn btn-sm" id="add-file" style="margin-top:8px">+ Add another file</button><div class="small muted" id="file-list"></div></div>
  <div class="full"><label>Name for the uploaded video / file <span class="muted">(optional)</span></label><input name="file_title" maxlength="150" placeholder="Shown on the player instead of the file name"></div></div>
  <p class="small muted">Each file up to 300 MB. A video you upload here plays in the portal's own player with no outside branding. MP4 (H.264) plays in every browser.</p>
  <p><button class="btn btn-primary" name="next" value="">Publish lecture</button> <button class="btn" name="next" value="test">Publish and add MCQ test</button></p></form><?php endif; ?></div>
<div class="card"><h3>My lectures</h3><?= $bar ?><div class="table-wrap" style="margin-top:14px"><table class="stack"><tr><th>Lecture</th><th>Class</th><th>Subject &amp; period</th><th>Videos &amp; files</th><th>MCQ test</th><th></th></tr>
<?php $group = null; foreach ($rows as $r): $g = group_label($view, $r); if ($g !== $group) { echo '<tr class="group-row"><td colspan="6">' . e($g) . '</td></tr>'; $group = $g; } $z = $tests[(int)$r['id']] ?? null; ?><tr>
  <td class="who-cell"><b><?= e($r['title']) ?></b><br><span class="muted small"><?= e(fmt_date($r['lecture_date'] ?: $r['created_at'])) ?></span></td><td data-label="Class"><?= e(cls($r)) ?></td><td data-label="Subject"><?= e($r['sname']) ?><?= $r['period'] ? '<br><span class="muted small">Period ' . (int)$r['period'] . '</span>' : '' ?></td>
  <td data-label="Content"><?= lecture_items_links($items[$r['id']] ?? [], (string)$r['title']) ?></td>
  <td data-label="MCQ test"><a class="btn btn-sm <?= $z ? '' : 'btn-primary' ?>" href="/faculty/quiz?lecture=<?= (int)$r['id'] ?>"><?= $z ? (int)$z['nq'] . ' Q &middot; ' . (int)$z['total'] . ' marks' : '+ Add MCQ test' ?></a><?= $z && (!$z['published'] || !$z['nq']) ? ' ' . badge('Not published', 'amber') : '' ?></td>
  <td class="right"><a class="btn btn-sm" href="/faculty/lecture_edit?id=<?= (int)$r['id'] ?>">Edit</a> <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger"<?= confirm_attr('Delete this lecture with its test and marks?') ?>>Delete</button></form></td></tr>
<?php endforeach; if (!$rows) echo empty_row(6, 'No lectures yet.'); ?></table></div><?= $pager ?></div>
<?php dash_footer(); ?>
