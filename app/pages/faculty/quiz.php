<?php
/* The teacher writes the MCQ test of one lecture. */
$u = me();
$l = row('SELECT l.*, c.name cname, c.section, sub.name sname FROM lectures l JOIN classes c ON c.id=l.class_id JOIN subjects sub ON sub.id=l.subject_id WHERE l.id=? AND l.faculty_id=?', [(int)inp('lecture'), $u['id']]);
if (!$l) render_error(404, 'Lecture not found', 'This lecture does not exist or is not yours.');
$z = row('SELECT * FROM quizzes WHERE lecture_id=?', [$l['id']]);
$here = 'faculty/quiz?lecture=' . (int)$l['id'];
if (is_post()) {
    $a = post('action');
    try {
        if ($a === 'settings') {
            $title = mb_substr(post('title'), 0, 150); $min = (int)post('minutes'); $pass = (int)post('pass');
            if ($title === '') throw new RuntimeException('Give the test a name.');
            if ($min < 1 || $min > 180) throw new RuntimeException('Time must be between 1 and 180 minutes.');
            if ($pass < 0 || $pass > 100) throw new RuntimeException('Pass mark must be between 0 and 100 percent.');
            if ($z) { run('UPDATE quizzes SET title=?, minutes=?, pass_pct=? WHERE id=?', [$title, $min, $pass, $z['id']]); flash('Test settings saved.'); }
            else { run('INSERT INTO quizzes(school_id,lecture_id,faculty_id,title,minutes,pass_pct,published,created_at) VALUES(?,?,?,?,?,?,0,?)', [$u['school_id'], $l['id'], $u['id'], $title, $min, $pass, date('Y-m-d H:i:s')]); flash('Test created. Now add the questions.'); }
            audit('quiz_saved', $title);
        } elseif ($z) {
            $locked = (bool)val('SELECT 1 FROM quiz_attempts WHERE quiz_id=?', [$z['id']]);
            if (in_array($a, ['add', 'update', 'remove', 'import'], true) && $locked) throw new RuntimeException('Students have already taken this test, so its questions are locked. Use "Remove all attempts" first if you must change them.');
            if ($a === 'add') { if ((int)val('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id=?', [$z['id']]) >= QUIZ_MAX_QUESTIONS) throw new RuntimeException('A test can have at most ' . QUIZ_MAX_QUESTIONS . ' questions.'); quiz_add_question((int)$z['id'], quiz_question_values($_POST)); flash('Question added.'); }
            elseif ($a === 'update') { $v = quiz_question_values($_POST); run('UPDATE quiz_questions SET question=?, opt_a=?, opt_b=?, opt_c=?, opt_d=?, correct=?, marks=? WHERE id=? AND quiz_id=?', array_merge($v, [(int)post('qid'), $z['id']])); flash('Question saved.'); }
            elseif ($a === 'remove') { run('DELETE FROM quiz_questions WHERE id=? AND quiz_id=?', [(int)post('qid'), $z['id']]); flash('Question removed.'); }
            elseif ($a === 'import') {
                if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) throw new RuntimeException('Choose a CSV file.');
                $n = quiz_import_csv((int)$z['id'], $_FILES['csv']['tmp_name']); flash("$n question(s) added from the file."); audit('quiz_imported', $z['title'] . " ($n)");
            } elseif ($a === 'publish') {
                $on = $z['published'] ? 0 : 1;
                if ($on && !val('SELECT 1 FROM quiz_questions WHERE quiz_id=?', [$z['id']])) throw new RuntimeException('Add at least one question before publishing.');
                run('UPDATE quizzes SET published=? WHERE id=?', [$on, $z['id']]); audit($on ? 'quiz_published' : 'quiz_unpublished', $z['title']);
                flash($on ? 'Test published. Students can take it after watching the lecture.' : 'Test hidden from students.');
            } elseif ($a === 'reset') { run('DELETE FROM quiz_answers WHERE attempt_id IN (SELECT id FROM quiz_attempts WHERE quiz_id=?)', [$z['id']]); run('DELETE FROM quiz_attempts WHERE quiz_id=?', [$z['id']]); audit('quiz_attempts_removed', $z['title']); flash('All attempts and marks of this test were removed.'); }
            elseif ($a === 'delete') { quiz_delete((int)$z['id']); audit('quiz_deleted', $z['title']); flash('Test deleted.'); redirect('faculty/lectures'); }
        }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); redirect($here . ($a === 'update' ? '&q=' . (int)post('qid') : '')); }
    redirect($here);
}
$questions = $z ? q('SELECT * FROM quiz_questions WHERE quiz_id=? ORDER BY sort_no, id', [$z['id']]) : [];
$attempts = $z ? (int)val('SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id=?', [$z['id']]) : 0;
$edit = null; foreach ($questions as $x) if ((int)$x['id'] === (int)inp('q')) $edit = $x;
$total = array_sum(array_column($questions, 'marks'));
$form = function (?array $x) {
    $v = fn(string $k) => e($x[$k] ?? '');
    echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="' . ($x ? 'update' : 'add') . '">' . ($x ? '<input type="hidden" name="qid" value="' . (int)$x['id'] . '">' : '') . '<div class="form-grid">' .
        '<div class="full"><label>Question *</label><textarea name="question" required maxlength="1000">' . $v('question') . '</textarea></div>';
    foreach (QUIZ_OPTIONS as $k => $col) echo '<div><label>Option ' . $k . ($k < 'C' ? ' *' : '') . '</label><input name="option_' . strtolower($k) . '" maxlength="500" value="' . $v($col) . '"' . ($k < 'C' ? ' required' : '') . '></div>';
    echo '<div><label>Correct answer *</label><select name="correct" required><option value="">Choose...</option>'; foreach (array_keys(QUIZ_OPTIONS) as $k) echo '<option' . (($x['correct'] ?? '') === $k ? ' selected' : '') . '>' . $k . '</option>';
    echo '</select></div><div><label>Marks *</label><input type="number" name="marks" min="1" max="100" required value="' . (int)($x['marks'] ?? 1) . '"></div></div><p><button class="btn btn-primary">' . ($x ? 'Save question' : 'Add question') . '</button></p></form>';
};
dash_header('MCQ test', '<a class="btn btn-sm" href="/faculty/lectures">&larr; Lectures</a>' . ($z ? '<a class="btn btn-sm btn-primary" href="/faculty/tests?id=' . (int)$z['id'] . '">Marks</a>' : ''));
?>
<div class="card"><h3><?= e($l['title']) ?></h3><p class="muted">Class <?= e(cls($l)) ?> &middot; <?= e($l['sname']) ?><?php if ($z): ?> &middot; <b><?= count($questions) ?></b> question(s) &middot; <b><?= (int)$total ?></b> marks &middot; <?= $z['published'] ? badge('Published', 'green') : badge('Not published', 'amber') ?><?php endif; ?></p>
<form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
  <div><label>Test name *</label><input name="title" required maxlength="150" value="<?= e($z['title'] ?? $l['title'] . ' - test') ?>"></div>
  <div><label>Time (minutes) *</label><input type="number" name="minutes" min="1" max="180" required value="<?= (int)($z['minutes'] ?? 10) ?>"></div>
  <div><label>Pass mark (%) *</label><input type="number" name="pass" min="0" max="100" required value="<?= (int)($z['pass_pct'] ?? 33) ?>"></div>
  <div style="flex:0"><button class="btn <?= $z ? '' : 'btn-primary' ?>"><?= $z ? 'Save settings' : 'Create test' ?></button></div></form></div>
<?php if ($z): ?>
<div class="card"><div class="card-head"><h3><?= $z['published'] ? 'Students can take this test' : 'Step 3: publish the test' ?></h3>
  <form method="post"><?= csrf_field() ?><button class="btn btn-primary" name="action" value="publish"><?= $z['published'] ? 'Hide from students' : 'Publish test' ?></button></form></div>
  <?php if ($attempts): ?><div class="alert alert-warn"><?= $attempts ?> student(s) have taken or are taking this test. Questions are locked.</div>
  <form method="post"><?= csrf_field() ?><button class="btn btn-sm btn-danger" name="action" value="reset"<?= confirm_attr('Remove all attempts and marks of this test?') ?>>Remove all attempts</button></form><?php else: ?><p class="muted" style="margin:0">A student can start after watching the lecture video, and has one attempt.</p><?php endif; ?></div>
<?php if (!$attempts): ?>
<div class="card" id="qform"><h3><?= $edit ? 'Edit question' : 'Add a question' ?></h3><?php $form($edit); ?><?php if ($edit): ?><a class="btn btn-sm" href="/<?= e($here) ?>">Cancel</a><?php endif; ?></div>
<div class="card"><h3>Add many questions from a file (CSV)</h3><p class="muted small">Columns: <code>question, option_a, option_b, option_c, option_d, correct, marks</code>. In Excel use "Save As" and choose <b>CSV UTF-8</b>.</p>
  <form method="post" enctype="multipart/form-data" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="import"><div><input type="file" name="csv" accept=".csv" required aria-label="CSV file"></div><div style="flex:0"><button class="btn">Upload questions</button></div></form>
  <p class="small"><a href="data:text/csv;charset=utf-8,question%2Coption_a%2Coption_b%2Coption_c%2Coption_d%2Ccorrect%2Cmarks%0AWhat%20is%202%20%2B%202%3F%2C3%2C4%2C5%2C6%2CB%2C1%0AThe%20capital%20of%20India%20is%3F%2CMumbai%2CNew%20Delhi%2CKolkata%2CChennai%2CB%2C2%0A" download="mcq_template.csv">Download template</a></p></div>
<?php endif; ?>
<div class="card"><h3>Questions (<?= count($questions) ?>)</h3>
<?php foreach ($questions as $n => $x): ?><div class="mcq"><div class="mcq-head"><b><span class="mcq-no"><?= $n + 1 ?></span> <?= nl2br(e($x['question'])) ?></b><?= badge($x['marks'] . ' mark' . ($x['marks'] == 1 ? '' : 's'), 'blue') ?></div>
  <ul><?php foreach (QUIZ_OPTIONS as $k => $col) if ((string)$x[$col] !== '') echo '<li class="' . ($k === $x['correct'] ? 'is-right' : '') . '"><i>' . $k . '</i><span>' . e($x[$col]) . '</span>' . ($k === $x['correct'] ? '<em>Correct answer</em>' : '') . '</li>'; ?></ul>
  <?php if (!$attempts): ?><p class="right"><a class="btn btn-sm" href="/<?= e($here) ?>&amp;q=<?= (int)$x['id'] ?>#qform">Edit</a> <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="qid" value="<?= (int)$x['id'] ?>"><button class="btn btn-sm btn-danger"<?= confirm_attr('Remove this question?') ?>>Remove</button></form></p><?php endif; ?></div>
<?php endforeach; if (!$questions) echo '<p class="muted">No questions yet.</p>'; ?></div>
<form method="post"><?= csrf_field() ?><button class="btn btn-sm btn-danger" name="action" value="delete"<?= confirm_attr('Delete this test with all marks?') ?>>Delete this test</button></form>
<?php endif; dash_footer(); ?>
