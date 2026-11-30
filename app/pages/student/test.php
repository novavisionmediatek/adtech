<?php
/* A student takes one MCQ test: instructions, timed questions, result. */
$st = my_student(); quiz_expire();
$z = quiz_row((int)inp('id'));
if (!$z || (int)$z['class_id'] !== (int)$st['class_id'] || (int)$z['school_id'] !== (int)$st['school_id']) render_error(404, 'Test not found', 'This test is not for your class.');
$a = quiz_attempt((int)$z['id'], (int)$st['id']);
$open = $z['published'] && $z['nq'] > 0;
if (!$a && !$open) render_error(404, 'Test not available', 'Your teacher has not published this test.');
$here = 'student/test?id=' . (int)$z['id'];
if (is_post()) {
    $action = post('action');
    if ($action === 'start' && !$a && $open) {
        if (!quiz_unlocked($z, (int)$st['id'])) flash('Watch the lecture video to the end first. The test opens after that.', 'warn');
        else { quiz_start($z, (int)$st['id']); audit('quiz_started', $z['title']); }
        redirect($here);
    }
    if ($a && ($action === 'save' || $action === 'submit')) {
        quiz_save_answers($a, (array)($_POST['q'] ?? []));
        if ($action === 'save') { http_response_code(204); exit; }
        $late = time() > (int)$a['deadline'] + QUIZ_GRACE;
        if ($a['submitted_at'] === null) { quiz_finalize($a); audit('quiz_submitted', $z['title']); if (!$late) flash('Your test was submitted.'); }
        if ($late) flash('Time was over. The answers saved in time were marked.', 'warn');
        redirect($here);
    }
    redirect($here);
}
$head = '<p class="muted" style="margin:0">' . e($z['sname']) . ' &middot; lecture: <b>' . e($z['ltitle']) . '</b>' . ($z['period'] ? ' &middot; Period ' . (int)$z['period'] : '') . ' &middot; ' . e($z['fname']) . '</p>';
dash_header($z['title'], '<a class="btn btn-sm" href="/student/tests">&larr; All tests</a>');
if (!$a): $unlocked = quiz_unlocked($z, (int)$st['id']); ?>
<div class="card test-intro"><img src="/assets/img/exam.svg" alt=""><div><h3><?= e($z['title']) ?></h3><?= $head ?>
  <div class="facts-row"><span><b><?= (int)$z['nq'] ?></b>questions</span><span><b><?= (int)$z['total'] ?></b>marks</span><span><b><?= (int)$z['minutes'] ?></b>minutes</span><span><b><?= (int)$z['pass_pct'] ?>%</b>to pass</span></div>
  <ul class="check"><li>The clock starts when you press <b>Start test</b> and does not stop.</li><li>You have one attempt. Your answers are saved as you choose them.</li><li>When the time ends the test is submitted automatically.</li></ul>
  <?php if ($unlocked): ?><form method="post"><?= csrf_field() ?><button class="btn btn-primary btn-lg" name="action" value="start">Start test</button></form>
  <?php else: ?><div class="alert alert-warn">&#128274; Watch the lecture video to the end to open this test.</div><a class="btn btn-primary" href="/student/lectures">Go to lectures</a><?php endif; ?></div></div>
<?php elseif ($a['submitted_at'] === null): $left = max(0, (int)$a['deadline'] - time());
    $chosen = []; foreach (q('SELECT question_id, choice FROM quiz_answers WHERE attempt_id=?', [$a['id']]) as $r) $chosen[$r['question_id']] = $r['choice'];
    $questions = q('SELECT id, question, opt_a, opt_b, opt_c, opt_d, marks FROM quiz_questions WHERE quiz_id=? ORDER BY sort_no, id', [$z['id']]); // the right answer is not selected ?>
<div class="timer-bar" id="quiz-timer" data-left="<?= $left ?>" data-total="<?= (int)$z['minutes'] * 60 ?>"><span>Time left</span><b><?= sprintf('%02d:%02d', intdiv($left, 60), $left % 60) ?></b><div><i></i></div><small><span id="quiz-done"><?= count($chosen) ?></span> of <?= count($questions) ?> answered</small></div>
<form method="post" id="quiz-form" action="/<?= e($here) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="submit">
<?php foreach ($questions as $n => $x): ?><fieldset class="mcq take"><legend class="mcq-head"><b><span class="mcq-no"><?= $n + 1 ?></span> <?= nl2br(e($x['question'])) ?></b><?= badge($x['marks'] . ' mark' . ($x['marks'] == 1 ? '' : 's'), 'blue') ?></legend>
  <input type="radio" name="q[<?= (int)$x['id'] ?>]" value=""<?= isset($chosen[$x['id']]) ? '' : ' checked' ?> hidden>
  <?php foreach (QUIZ_OPTIONS as $k => $col) if ((string)$x[$col] !== '') echo '<label class="opt"><input type="radio" name="q[' . (int)$x['id'] . ']" value="' . $k . '"' . (($chosen[$x['id']] ?? '') === $k ? ' checked' : '') . '><i>' . $k . '</i><span>' . e($x[$col]) . '</span></label>'; ?></fieldset>
<?php endforeach; ?>
<p><button class="btn btn-primary btn-lg"<?= confirm_attr('Submit your test now? You cannot change answers afterwards.') ?>>Submit test</button></p></form>
<?php else: $r = quiz_result($a, (int)$z['pass_pct']); ?>
<div class="card result-card <?= $r['result'] === 'Pass' ? 'pass' : 'fail' ?>"<?= $r['result'] === 'Pass' && time() - strtotime((string)$a['submitted_at']) < 90 ? ' data-confetti' : '' ?>>
  <img src="/assets/img/<?= $r['result'] === 'Pass' ? 'trophy' : 'books' ?>.svg" alt="">
  <div><h3><?= $r['result'] === 'Pass' ? 'Well done!' : 'Keep practising!' ?></h3><?= $head ?><p class="score"><b><?= (int)$a['score'] ?></b> / <?= (int)$a['total'] ?> marks</p>
  <p><?= result_badge($r['result']) ?> <?= badge('Grade ' . $r['grade'], 'blue') ?> <span class="muted small">Time taken: <?= e(duration_text($r['seconds'])) ?></span></p></div>
  <?= ring((float)$r['pct'], 'Score') ?></div>
<div class="card"><h3>Your answers</h3><?= quiz_review_html((int)$z['id'], $a) ?></div>
<?php endif; dash_footer(); ?>
