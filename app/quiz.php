<?php
declare(strict_types=1);
/*
 * MCQ tests that belong to a lecture. The teacher writes the questions and sets marks and time; the student can start
 * after watching the lecture video; marks are worked out on the server. Correct answers never reach the student's
 * browser before the test is submitted.
 */
const QUIZ_OPTIONS = ['A' => 'opt_a', 'B' => 'opt_b', 'C' => 'opt_c', 'D' => 'opt_d'];
const QUIZ_GRACE = 45;           // seconds allowed after the clock reaches zero (slow connections)
const QUIZ_MAX_QUESTIONS = 200;

/* ------------------------------ data ------------------------------ */
function quiz_sql(): string {
    return 'SELECT qz.id, qz.school_id, qz.lecture_id, qz.faculty_id, qz.title, qz.minutes, qz.pass_pct, qz.published, l.title ltitle, l.lecture_date, l.class_id, l.subject_id,
        sub.name sname, c.name cname, c.section, u.name fname, sc.name school, COALESCE(li.period,0) period,
        (SELECT COUNT(*) FROM quiz_questions x WHERE x.quiz_id=qz.id) nq, (SELECT COALESCE(SUM(marks),0) FROM quiz_questions y WHERE y.quiz_id=qz.id) total
        FROM quizzes qz JOIN lectures l ON l.id=qz.lecture_id JOIN classes c ON c.id=l.class_id JOIN subjects sub ON sub.id=l.subject_id
        JOIN users u ON u.id=qz.faculty_id JOIN schools sc ON sc.id=qz.school_id LEFT JOIN lecture_info li ON li.lecture_id=l.id WHERE 1=1';
}
function quiz_row(int $id): ?array { return row(quiz_sql() . ' AND qz.id=?', [$id]); }
/** Tests that students can see (published, with questions) for a set of lectures: [lecture_id => quiz]. */
function quizzes_for_lectures(array $ids): array {
    if (!$ids) return [];
    $out = []; foreach (q(quiz_sql() . ' AND qz.lecture_id IN (' . implode(',', array_map('intval', $ids)) . ')') as $r) $out[(int)$r['lecture_id']] = $r;
    return $out;
}
function quiz_info(array $z): string { return (int)$z['nq'] . ' question' . ($z['nq'] == 1 ? '' : 's') . ' · ' . (int)$z['total'] . ' marks · ' . (int)$z['minutes'] . ' minutes'; }
function lecture_has_video(array $items): bool {
    foreach ($items as $i) if (($i['kind'] === 'link' && youtube_video((string)$i['url'])) || ($i['kind'] === 'file' && preg_match('/\.(mp4|webm|ogg)$/i', (string)$i['file_name']))) return true;
    return false;
}
function lecture_watched(int $lectureId, int $studentId): bool { return (bool)val('SELECT 1 FROM lecture_watched WHERE lecture_id=? AND student_id=?', [$lectureId, $studentId]); }
/** A test opens after the lecture video was watched; a lecture without a video has nothing to wait for. */
function quiz_unlocked(array $z, int $studentId): bool {
    $items = lecture_items([(int)$z['lecture_id']])[(int)$z['lecture_id']] ?? [];
    return !lecture_has_video($items) || lecture_watched((int)$z['lecture_id'], $studentId);
}
function quiz_attempt(int $quizId, int $studentId): ?array { return row('SELECT * FROM quiz_attempts WHERE quiz_id=? AND student_id=?', [$quizId, $studentId]); }
function quiz_score(int $attemptId): int { return (int)val('SELECT COALESCE(SUM(qq.marks),0) FROM quiz_answers a JOIN quiz_questions qq ON qq.id=a.question_id AND qq.correct=a.choice WHERE a.attempt_id=?', [$attemptId]); }
function quiz_finalize(array $a): void {
    $at = min(time(), (int)$a['deadline']);
    run('UPDATE quiz_attempts SET submitted_at=?, score=? WHERE id=? AND submitted_at IS NULL', [date('Y-m-d H:i:s', $at), quiz_score((int)$a['id']), $a['id']]);
}
/** Marks the tests whose time ran out while the student was away, from the answers saved until then. */
function quiz_expire(): void { foreach (q('SELECT * FROM quiz_attempts WHERE submitted_at IS NULL AND deadline<? LIMIT 500', [time() - QUIZ_GRACE]) as $a) quiz_finalize($a); }
function quiz_start(array $z, int $studentId): void {
    if (quiz_attempt((int)$z['id'], $studentId)) return;
    run(sql_insert_ignore() . ' INTO quiz_attempts(quiz_id,student_id,started_at,deadline,total) VALUES(?,?,?,?,?)', [$z['id'], $studentId, time(), time() + (int)$z['minutes'] * 60, $z['total']]);
}
/** Stores the chosen options of a running test. Unknown questions or letters are ignored. */
function quiz_save_answers(array $a, array $answers): void {
    if ($a['submitted_at'] !== null || time() > (int)$a['deadline'] + QUIZ_GRACE) return;
    $valid = array_column(q('SELECT id FROM quiz_questions WHERE quiz_id=?', [$a['quiz_id']]), 'id');
    $pdo = db(); $pdo->beginTransaction();
    foreach ($valid as $qid) {
        if (!array_key_exists($qid, $answers)) continue;
        run('DELETE FROM quiz_answers WHERE attempt_id=? AND question_id=?', [$a['id'], $qid]);
        $c = is_string($answers[$qid]) ? $answers[$qid] : '';
        if (isset(QUIZ_OPTIONS[$c])) run('INSERT INTO quiz_answers(attempt_id,question_id,choice) VALUES(?,?,?)', [$a['id'], $qid, $c]);
    }
    $pdo->commit();
}
/** Percentage, grade and pass/fail of a submitted attempt. */
function quiz_result(array $a, int $passPct): array {
    $p = pct((float)$a['score'], (float)$a['total']);
    return ['pct' => $p, 'grade' => grade_of($p), 'result' => $p >= $passPct ? 'Pass' : 'Fail', 'seconds' => max(0, (int)strtotime((string)$a['submitted_at']) - (int)$a['started_at'])];
}
function duration_text(int $s): string { return $s >= 60 ? intdiv($s, 60) . ' min ' . ($s % 60) . ' s' : $s . ' s'; }
function quiz_delete(int $quizId): void {
    run('DELETE FROM quiz_answers WHERE attempt_id IN (SELECT id FROM quiz_attempts WHERE quiz_id=?)', [$quizId]);
    run('DELETE FROM quiz_attempts WHERE quiz_id=?', [$quizId]); run('DELETE FROM quiz_questions WHERE quiz_id=?', [$quizId]); run('DELETE FROM quizzes WHERE id=?', [$quizId]);
}
/** Everything the newer modules store about a lecture (call before the lecture itself is deleted). */
function lecture_extras_delete(int $lectureId): void {
    foreach (q('SELECT id FROM quizzes WHERE lecture_id=?', [$lectureId]) as $z) quiz_delete((int)$z['id']);
    run('DELETE FROM lecture_item_names WHERE item_id IN (SELECT id FROM lecture_items WHERE lecture_id=?)', [$lectureId]);
    run('DELETE FROM lecture_watched WHERE lecture_id=?', [$lectureId]); run('DELETE FROM lecture_info WHERE lecture_id=?', [$lectureId]);
}

/* ------------------------ writing questions ------------------------ */
/** Checks one question from the form or a CSV row and returns the values to store. */
function quiz_question_values(array $d): array {
    $t = fn(string $k, int $max) => mb_substr(trim((string)(is_string($d[$k] ?? null) ? $d[$k] : '')), 0, $max);
    $question = $t('question', 1000); $o = [$t('option_a', 500), $t('option_b', 500), $t('option_c', 500), $t('option_d', 500)];
    $correct = strtoupper($t('correct', 5)); $marks = $t('marks', 6); if ($marks === '') $marks = '1';
    if ($question === '') throw new RuntimeException('Write the question.');
    if ($o[0] === '' || $o[1] === '') throw new RuntimeException('Give at least options A and B.');
    if ($o[2] === '' && $o[3] !== '') throw new RuntimeException('Fill option C before option D.');
    $i = array_search($correct, ['A', 'B', 'C', 'D'], true);
    if ($i === false || $o[$i] === '') throw new RuntimeException('The correct answer must be A, B, C or D and that option must be filled.');
    if (!ctype_digit($marks) || (int)$marks < 1 || (int)$marks > 100) throw new RuntimeException('Marks must be a whole number from 1 to 100.');
    return [$question, $o[0], $o[1], $o[2] === '' ? null : $o[2], $o[3] === '' ? null : $o[3], $correct, (int)$marks];
}
function quiz_add_question(int $quizId, array $v): void {
    $n = (int)val('SELECT COALESCE(MAX(sort_no),0) FROM quiz_questions WHERE quiz_id=?', [$quizId]) + 1;
    run('INSERT INTO quiz_questions(quiz_id,sort_no,question,opt_a,opt_b,opt_c,opt_d,correct,marks) VALUES(?,?,?,?,?,?,?,?,?)', array_merge([$quizId, $n], $v));
}
/** Adds all rows of a CSV file (question, option_a, option_b, option_c, option_d, correct, marks) - all or nothing. */
function quiz_import_csv(int $quizId, string $path): int {
    $text = (string)file_get_contents($path, false, null, 0, 1048576);
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252'); // Excel's plain "CSV"
    $h = fopen('php://temp', 'r+'); fwrite($h, preg_replace('/^\xEF\xBB\xBF/', '', $text)); rewind($h);
    $first = fgets($h) ?: ''; $sep = substr_count($first, ';') > substr_count($first, ',') ? ';' : ','; rewind($h);
    $head = array_map(fn($x) => strtolower(trim((string)$x)), fgetcsv($h, null, $sep, '"', '') ?: []);
    foreach (['question', 'option_a', 'option_b', 'correct'] as $c) if (!in_array($c, $head, true)) throw new RuntimeException("CSV column missing: $c. Use the template.");
    $rows = []; $line = 1;
    while (($r = fgetcsv($h, null, $sep, '"', '')) !== false) {
        $line++; if (count(array_filter($r, fn($x) => trim((string)$x) !== '')) === 0) continue;
        $d = array_combine($head, array_slice(array_pad($r, count($head), ''), 0, count($head)));
        try { $rows[] = quiz_question_values($d); } catch (RuntimeException $x) { throw new RuntimeException("Line $line: " . $x->getMessage() . ' Nothing was added.'); }
    }
    if (!$rows) throw new RuntimeException('The file has no questions.');
    if ((int)val('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id=?', [$quizId]) + count($rows) > QUIZ_MAX_QUESTIONS) throw new RuntimeException('A test can have at most ' . QUIZ_MAX_QUESTIONS . ' questions.');
    $pdo = db(); $pdo->beginTransaction(); foreach ($rows as $v) quiz_add_question($quizId, $v); $pdo->commit();
    return count($rows);
}

/* ------------------------------ screens ------------------------------ */
/** The questions with the right answers; with an attempt it also shows what the student chose. */
function quiz_review_html(int $quizId, ?array $attempt = null): string {
    $chosen = []; if ($attempt) foreach (q('SELECT question_id, choice FROM quiz_answers WHERE attempt_id=?', [$attempt['id']]) as $r) $chosen[$r['question_id']] = $r['choice'];
    $o = ''; $n = 0;
    foreach (q('SELECT * FROM quiz_questions WHERE quiz_id=? ORDER BY sort_no, id', [$quizId]) as $x) {
        $c = $chosen[$x['id']] ?? ''; $right = $c === $x['correct'];
        $mark = !$attempt ? badge($x['marks'] . ' mark' . ($x['marks'] == 1 ? '' : 's'), 'blue') : ($right ? badge('+' . $x['marks'] . ' of ' . $x['marks'], 'green') : badge('0 of ' . $x['marks'] . ($c === '' ? ' - not answered' : ''), 'red'));
        $o .= '<div class="mcq ' . ($attempt ? ($right ? 'ok' : 'no') : '') . '"><div class="mcq-head"><b><span class="mcq-no">' . (++$n) . '</span> ' . nl2br(e($x['question'])) . '</b>' . $mark . '</div><ul>';
        foreach (QUIZ_OPTIONS as $k => $col) {
            if ((string)$x[$col] === '') continue;
            $cls = $k === $x['correct'] ? 'is-right' : ($k === $c ? 'is-wrong' : '');
            $o .= '<li class="' . $cls . '"><i>' . $k . '</i><span>' . e($x[$col]) . '</span>' . ($k === $x['correct'] ? '<em>Correct answer</em>' : '') . ($k === $c ? '<em>Chosen</em>' : '') . '</li>';
        }
        $o .= '</ul></div>';
    }
    return $o ?: '<p class="muted">No questions yet.</p>';
}
/** What a lecture card says about its test, for a student or a parent. */
function quiz_strip(array $z, ?array $a, bool $unlocked, string $viewer, int $studentId): string {
    $head = '<div class="test-strip"><img src="/assets/img/exam.svg" alt=""><div><b>MCQ test: ' . e($z['title']) . '</b><small>' . e(quiz_info($z)) . '</small></div>';
    $link = $viewer === 'student' ? '/student/test?id=' . (int)$z['id'] : '/parent?s=' . $studentId . '&amp;tab=tests&amp;test=' . (int)$z['id'];
    if ($a && $a['submitted_at'] !== null) { $r = quiz_result($a, (int)$z['pass_pct']); return $head . '<span class="ts-end">' . badge((int)$a['score'] . ' / ' . (int)$a['total'] . ' marks', $r['result'] === 'Pass' ? 'green' : 'red') . ' <a class="btn btn-sm" href="' . $link . '">View answers</a></span></div>'; }
    if ($viewer !== 'student') return $head . '<span class="ts-end">' . badge($a ? 'Being written' : 'Not attempted yet', 'amber') . '</span></div>';
    if ($a) return $head . '<span class="ts-end"><a class="btn btn-sm btn-primary" href="' . $link . '">Continue test</a></span></div>';
    return $head . '<span class="ts-end">' . ($unlocked ? '<a class="btn btn-sm btn-primary" href="' . $link . '">Start test</a>' : '<span class="muted small ts-lock">&#128274; Watch the video to unlock</span>') . '</span></div>';
}
/** All tests of one student, grouped subject / period / lecture wise (student page and parent tab). */
function quiz_student_list(array $st, string $viewer): string {
    quiz_expire();
    $subjects = q('SELECT DISTINCT s.id, s.name FROM quizzes qz JOIN lectures l ON l.id=qz.lecture_id JOIN subjects s ON s.id=l.subject_id WHERE l.class_id=? ORDER BY s.name', [$st['class_id']]);
    [$view, $subject, $period, $bar] = list_toolbar($subjects);
    $w = ' AND l.class_id=? AND qz.school_id=? AND qz.published=1 AND EXISTS (SELECT 1 FROM quiz_questions k WHERE k.quiz_id=qz.id)'; $p = [$st['class_id'], $st['school_id']];
    if ($subject) { $w .= ' AND l.subject_id=?'; $p[] = $subject; }
    if ($period) { $w .= ' AND li.period=?'; $p[] = $period; }
    $all = q('SELECT a.score, a.total, a.submitted_at, a.started_at, qz.pass_pct, qz.title, sub.name sname FROM quiz_attempts a JOIN quizzes qz ON qz.id=a.quiz_id JOIN lectures l ON l.id=qz.lecture_id JOIN subjects sub ON sub.id=l.subject_id WHERE a.student_id=? AND a.submitted_at IS NOT NULL ORDER BY a.submitted_at', [$st['id']]);
    $got = array_sum(array_column($all, 'score')); $max = array_sum(array_column($all, 'total'));
    $o = '';
    if ($all) {
        $by = []; foreach ($all as $r) { $by[$r['sname']][0] = ($by[$r['sname']][0] ?? 0) + $r['score']; $by[$r['sname']][1] = ($by[$r['sname']][1] ?? 0) + $r['total']; }
        $bars = []; foreach ($by as $name => [$g, $m]) $bars[] = [$name, pct((float)$g, (float)$m), $g . ' / ' . $m];
        $o .= '<div class="grid g2"><div class="card chart-card"><h3>Test marks</h3><div class="rings">' . ring(pct((float)$got, (float)$max), 'Average', (int)$got . ' of ' . (int)$max . ' marks') . ring(pct((float)count(array_filter($all, fn($r) => quiz_result($r, (int)$r['pass_pct'])['result'] === 'Pass')), (float)count($all)), 'Passed', count($all) . ' test(s) taken') . '</div></div>' .
            '<div class="card chart-card"><h3>Subject-wise marks</h3>' . hbars($bars) . '</div></div>';
    }
    [$rows, $pager] = paginate(quiz_sql() . $w . ' ORDER BY ' . list_order($view), $p, 10);
    $mine = []; foreach (q('SELECT * FROM quiz_attempts WHERE student_id=?', [$st['id']]) as $a) $mine[$a['quiz_id']] = $a;
    $o .= '<div class="card"><h3>Tests</h3>' . $bar; $group = null;
    foreach ($rows as $z) {
        $g = group_label($view, $z); if ($g !== $group) { $o .= '<h4 class="group-head">' . e($g) . '</h4>'; $group = $g; }
        $o .= '<div class="test-item"><div class="small muted">' . e($z['sname']) . ' &middot; lecture: ' . e($z['ltitle']) . ($z['period'] ? ' &middot; Period ' . (int)$z['period'] : '') . '</div>' .
            quiz_strip($z, $mine[$z['id']] ?? null, $viewer === 'student' && quiz_unlocked($z, (int)$st['id']), $viewer, (int)$st['id']) . '</div>';
    }
    if (!$rows) $o .= '<div class="empty-art"><img src="/assets/img/exam.svg" alt=""><p>No tests yet.</p></div>';
    return $o . $pager . '</div>';
}
/** Tests for teachers (their own), school admins (their school) and the super admin (all schools): list, one test, marks, Excel. */
function quiz_staff_page(string $area): void {
    quiz_expire(); $me = me(); $base = "/$area/tests";
    $scope = ''; $sp = [];
    if ($area === 'faculty') { $scope = ' AND qz.faculty_id=?'; $sp = [$me['id']]; }
    elseif ($area === 'admin') { $scope = ' AND qz.school_id=?'; $sp = [sid()]; }
    $id = (int)inp('id');
    if ($id) {
        $z = row(quiz_sql() . $scope . ' AND qz.id=?', array_merge($sp, [$id]));
        if (!$z) render_error(404, 'Test not found', 'This test does not exist or you do not have access.');
        if (is_post() && $area === 'faculty' && post('action') === 'retake') {
            $a = row('SELECT * FROM quiz_attempts WHERE id=? AND quiz_id=?', [(int)post('attempt'), $id]);
            if ($a) { run('DELETE FROM quiz_answers WHERE attempt_id=?', [$a['id']]); run('DELETE FROM quiz_attempts WHERE id=?', [$a['id']]); audit('quiz_retake_allowed', $z['title']); flash('The student can write this test again.'); }
            redirect("$area/tests?id=$id");
        }
        $students = q('SELECT st.id sid, st.roll_no, st.admission_no, u.name, a.id, a.score, a.total, a.started_at, a.submitted_at FROM students st JOIN users u ON u.id=st.user_id LEFT JOIN quiz_attempts a ON a.student_id=st.id AND a.quiz_id=? WHERE st.class_id=? AND st.school_id=? AND st.active=1 ORDER BY st.roll_no, u.name', [$id, $z['class_id'], $z['school_id']]);
        if (inp('export')) quiz_excel([$z], "test_marks_$id");
        $view = (int)inp('attempt'); $va = null; foreach ($students as $s) if ((int)$s['id'] === $view && $view) $va = $s;
        $done = array_filter($students, fn($s) => $s['submitted_at'] !== null);
        $pass = count(array_filter($done, fn($s) => quiz_result($s, (int)$z['pass_pct'])['result'] === 'Pass'));
        $avg = $done ? pct((float)array_sum(array_column($done, 'score')), (float)array_sum(array_column($done, 'total'))) : 0;
        dash_header($z['title'], '<a class="btn btn-sm" href="' . $base . '">&larr; All tests</a>' . ($area === 'faculty' ? '<a class="btn btn-sm btn-primary" href="/faculty/quiz?lecture=' . (int)$z['lecture_id'] . '">Edit questions</a>' : ''));
        echo '<div class="card"><p class="muted" style="margin:0">' . ($area === 'super' ? e($z['school']) . ' &middot; ' : '') . 'Class ' . e(cls($z)) . ' &middot; ' . e($z['sname']) . ' &middot; lecture <b>' . e($z['ltitle']) . '</b>' . ($z['period'] ? ' &middot; Period ' . (int)$z['period'] : '') . ' &middot; by ' . e($z['fname']) . '<br>' . e(quiz_info($z)) . ' &middot; pass mark ' . (int)$z['pass_pct'] . '% &middot; ' . ($z['published'] ? badge('Published', 'green') : badge('Not published', 'amber')) . '</p></div>';
        if ($va && $va['submitted_at'] !== null) {
            echo '<div class="card"><div class="card-head"><h3>Answers of ' . e($va['name']) . ' &middot; ' . (int)$va['score'] . ' / ' . (int)$va['total'] . '</h3><a class="btn btn-sm" href="' . $base . '?id=' . $id . '">Close</a></div>' . quiz_review_html($id, $va) . '</div>';
        }
        echo '<div class="stats">' . kpi('Students', count($students)) . kpi('Attempted', count($done), '', 'green') . kpi('Passed', $pass, '', 'green') . kpi('Not attempted', count($students) - count($done), '', 'saffron') . kpi('Average', $done ? $avg . '%' : '-') . '</div>';
        echo '<div class="card"><div class="card-head"><h3>Marks</h3><a class="btn btn-sm btn-primary" href="' . $base . '?id=' . $id . '&amp;export=1">&#8681; Download Excel</a></div><div class="table-wrap"><table class="stack stack-nums"><tr><th>Student</th><th>Roll</th><th>Marks</th><th>%</th><th>Grade</th><th>Result</th><th>Time taken</th><th></th></tr>';
        foreach ($students as $s) {
            $r = $s['submitted_at'] !== null ? quiz_result($s, (int)$z['pass_pct']) : null;
            echo '<tr><td class="who-cell"><b>' . e($s['name']) . '</b> <span class="muted small">' . e($s['admission_no']) . '</span></td><td data-label="Roll">' . (int)$s['roll_no'] . '</td><td data-label="Marks">' . ($r ? '<b>' . (int)$s['score'] . '</b> / ' . (int)$s['total'] : '-') . '</td><td data-label="%">' . ($r ? $r['pct'] . '%' : '-') . '</td><td data-label="Grade">' . ($r['grade'] ?? '-') . '</td><td data-label="Result">' . ($r ? result_badge($r['result']) : badge($s['id'] ? 'Writing now' : 'Not attempted', $s['id'] ? 'amber' : 'gray')) . '</td><td data-label="Time">' . ($r ? e(duration_text($r['seconds'])) . '<br><span class="muted small">' . e(fmt_date($s['submitted_at'], 'd M, h:i A')) . '</span>' : '-') . '</td><td class="right">';
            if ($r) echo '<a class="btn btn-sm" href="' . $base . '?id=' . $id . '&amp;attempt=' . (int)$s['id'] . '">Answers</a> ';
            if ($s['id'] && $area === 'faculty') echo '<form method="post" action="' . $base . '?id=' . $id . '" style="display:inline">' . csrf_field() . '<input type="hidden" name="attempt" value="' . (int)$s['id'] . '"><button class="btn btn-sm btn-danger" name="action" value="retake"' . confirm_attr('Delete these marks and let the student write the test again?') . '>Allow retake</button></form>';
            echo '</td></tr>';
        }
        if (!$students) echo empty_row(8, 'No students in this class.');
        echo '</table></div></div><div class="card"><h3>Questions and correct answers</h3>' . quiz_review_html($id) . '</div>';
        dash_footer(); return;
    }
    $subjects = q('SELECT DISTINCT s.id, s.name FROM quizzes qz JOIN lectures l ON l.id=qz.lecture_id JOIN subjects s ON s.id=l.subject_id WHERE 1=1' . $scope . ' ORDER BY s.name, s.id', $sp);
    $schools = $area === 'super' ? q('SELECT DISTINCT sc.id, sc.name FROM quizzes qz JOIN schools sc ON sc.id=qz.school_id ORDER BY sc.name') : [];
    $school = (int)inp('school'); $class = (int)inp('class');
    $classes = $area === 'super' ? [] : q('SELECT DISTINCT c.id, c.name, c.section FROM quizzes qz JOIN lectures l ON l.id=qz.lecture_id JOIN classes c ON c.id=l.class_id WHERE 1=1' . $scope . ' ORDER BY c.name, c.section', $sp);
    $extra = '';
    if ($schools) { $extra .= '<div><label>School</label><select name="school" data-autosubmit><option value="0">All schools</option>'; foreach ($schools as $x) $extra .= '<option value="' . (int)$x['id'] . '"' . ($school === (int)$x['id'] ? ' selected' : '') . '>' . e($x['name']) . '</option>'; $extra .= '</select></div>'; }
    if ($classes) { $extra .= '<div><label>Class</label><select name="class" data-autosubmit><option value="0">All classes</option>'; foreach ($classes as $x) $extra .= '<option value="' . (int)$x['id'] . '"' . ($class === (int)$x['id'] ? ' selected' : '') . '>' . e(class_label($x)) . '</option>'; $extra .= '</select></div>'; }
    [$view, $subject, $period, $bar] = list_toolbar($subjects, $extra);
    $w = $scope; $p = $sp;
    if ($school && $area === 'super') { $w .= ' AND qz.school_id=?'; $p[] = $school; }
    if ($class) { $w .= ' AND l.class_id=?'; $p[] = $class; }
    if ($subject) { $w .= ' AND l.subject_id=?'; $p[] = $subject; }
    if ($period) { $w .= ' AND li.period=?'; $p[] = $period; }
    if (inp('export') === 'all') quiz_excel(q(quiz_sql() . $w . ' ORDER BY ' . list_order($view) . ' LIMIT 500', $p), 'all_test_marks');
    [$rows, $pager] = paginate(quiz_sql() . $w . ' ORDER BY ' . list_order($view), $p, 20);
    $stat = []; if ($rows) foreach (q('SELECT quiz_id, COUNT(*) n, SUM(score) s, SUM(total) t FROM quiz_attempts WHERE submitted_at IS NOT NULL AND quiz_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ') GROUP BY quiz_id') as $x) $stat[$x['quiz_id']] = $x;
    dash_header('MCQ tests & marks', $area === 'faculty' ? '<a class="btn btn-sm btn-primary" href="/faculty/lectures">+ Add test to a lecture</a>' : '');
    $query = $_GET; $query['export'] = 'all'; unset($query['pg'], $query['pgs']);
    echo '<div class="card">' . $bar . '<p style="margin:12px 0 0"><a class="btn btn-sm" href="' . $base . '?' . e(http_build_query($query)) . '">&#8681; Download all marks (Excel)</a></p></div><div class="card">';
    $group = null;
    foreach ($rows as $z) {
        $g = group_label($view, $z); if ($g !== $group) { echo ($group === null ? '' : '</div>') . '<h4 class="group-head">' . e($g) . '</h4><div class="test-grid">'; $group = $g; }
        $x = $stat[$z['id']] ?? null; $avg = $x ? pct((float)$x['s'], (float)$x['t']) : null;
        echo '<a class="test-card" href="' . $base . '?id=' . (int)$z['id'] . '"><div class="tc-top"><b>' . e($z['title']) . '</b>' . ($z['published'] && $z['nq'] ? badge('Published', 'green') : badge($z['nq'] ? 'Not published' : 'No questions', 'amber')) . '</div>' .
            '<small>' . ($area === 'super' ? e($z['school']) . ' &middot; ' : '') . 'Class ' . e(cls($z)) . ' &middot; ' . e($z['sname']) . ($z['period'] ? ' &middot; P' . (int)$z['period'] : '') . '</small><small>Lecture: ' . e($z['ltitle']) . '</small><small>' . e(quiz_info($z)) . ($area !== 'faculty' ? ' &middot; ' . e($z['fname']) : '') . '</small>' .
            '<div class="tc-foot"><span><b>' . (int)($x['n'] ?? 0) . '</b> attempted</span><span>Average <b>' . ($avg === null ? '-' : $avg . '%') . '</b></span></div>' . ($avg === null ? '' : bar($avg)) . '</a>';
    }
    if ($group !== null) echo '</div>';
    if (!$rows) echo '<div class="empty-art"><img src="/assets/img/exam.svg" alt=""><p>No tests yet.' . ($area === 'faculty' ? ' Open <a href="/faculty/lectures">Lectures</a> and press "MCQ test" on a lecture.' : '') . '</p></div>';
    echo $pager . '</div>';
    dash_footer();
}
/** Excel file with one row per student and test, plus the questions. Sends the file and stops. */
function quiz_excel(array $quizzes, string $name): never {
    require_once APP . '/xlsx.php';
    $head = fn(array $cols) => array_map(fn($c) => [$c, 1], $cols);
    $marks = [[[cfg('app_name') . ' - MCQ test marks', 2]], [['Generated ' . date('d M Y, h:i A'), 6]], [], $head(['School', 'Class', 'Subject', 'Period', 'Lecture', 'Test', 'Teacher', 'Roll', 'Admission No', 'Student', 'Marks', 'Out of', '%', 'Grade', 'Result', 'Submitted on', 'Seconds taken'])];
    $qs = [$head(['Test', 'No.', 'Question', 'A', 'B', 'C', 'D', 'Correct', 'Marks'])];
    foreach ($quizzes as $z) {
        foreach (q('SELECT st.roll_no, st.admission_no, u.name, a.score, a.total, a.started_at, a.submitted_at FROM students st JOIN users u ON u.id=st.user_id LEFT JOIN quiz_attempts a ON a.student_id=st.id AND a.quiz_id=? WHERE st.class_id=? AND st.school_id=? AND st.active=1 ORDER BY st.roll_no, u.name', [$z['id'], $z['class_id'], $z['school_id']]) as $s) {
            $r = $s['submitted_at'] !== null ? quiz_result($s, (int)$z['pass_pct']) : null;
            $marks[] = [$z['school'], cls($z), $z['sname'], $z['period'] ? [(int)$z['period'], 7] : '', $z['ltitle'], $z['title'], $z['fname'], [(int)$s['roll_no'], 7], $s['admission_no'], $s['name'],
                $r ? [(int)$s['score'], 7] : ['-', 7], [(int)($s['total'] ?? $z['total']), 7], $r ? [(float)$r['pct'], 7] : ['-', 7], [$r['grade'] ?? '-', 7], $r ? [$r['result'], $r['result'] === 'Pass' ? 3 : 4] : ['Not attempted', 5], $r ? date('d-m-Y H:i', (int)strtotime((string)$s['submitted_at'])) : '', $r ? [$r['seconds'], 7] : ''];
        }
        $n = 0; foreach (q('SELECT * FROM quiz_questions WHERE quiz_id=? ORDER BY sort_no, id', [$z['id']]) as $x) $qs[] = [$z['title'], [++$n, 7], $x['question'], $x['opt_a'], $x['opt_b'], (string)$x['opt_c'], (string)$x['opt_d'], [$x['correct'], 7], [(int)$x['marks'], 7]];
    }
    audit('quiz_export', $name);
    xlsx_download($name . '_' . date('Y-m-d') . '.xlsx', [['name' => 'Marks', 'rows' => $marks, 'freeze' => [4, 0], 'widths' => [24, 8, 16, 7, 28, 28, 20, 6, 14, 24, 8, 8, 7, 7, 14, 17, 13]], ['name' => 'Questions', 'rows' => $qs, 'freeze' => [1, 0], 'widths' => [28, 6, 50, 22, 22, 22, 22, 9, 7]]]);
}
