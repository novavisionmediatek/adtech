<?php
declare(strict_types=1);
/*
 * Removes the sample content that a new installation comes with, so the portal can be used for real.
 * Only the two sample schools (recognised by their DEMO- UDISE codes) are touched; the super admin and every other school stay.
 */
const DEMO_UDISE = ['DEMO-0000001', 'DEMO-0000002'];
const DEMO_POSTS = ['why-digital-attendance-matters', 'involving-parents-in-learning', 'data-protection-in-schools']; // plus the ones in seed_posts.php
const DEMO_JOBS = ['Full-stack Developer (PHP / JavaScript)', 'School Onboarding Executive', 'Customer Support Intern'];
const DEMO_NOTICE = ['Platform maintenance', 'Scheduled maintenance on Sunday 2:00-4:00 AM. The portal may be briefly unavailable.'];

function demo_schools(): array { return q('SELECT * FROM schools WHERE udise IN (?,?) ORDER BY id', DEMO_UDISE); }
function demo_post_slugs(): array { return array_merge(DEMO_POSTS, array_column(require APP . '/seed_posts.php', 0)); }

/** What is inside a sample school, shown before anything is deleted. */
function demo_school_counts(int $school): array {
    $c = fn(string $sql) => (int)val($sql, [$school]);
    return [
        'Logins' => $c('SELECT COUNT(*) FROM users WHERE school_id=?'),
        'Students' => $c('SELECT COUNT(*) FROM students WHERE school_id=?'),
        'Attendance records' => $c('SELECT COUNT(*) FROM attendance WHERE school_id=?'),
        'Homework' => $c('SELECT COUNT(*) FROM homework WHERE school_id=?'),
        'Exams' => $c('SELECT COUNT(*) FROM exams WHERE school_id=?'),
        'Fee entries' => $c('SELECT COUNT(*) FROM fee_dues WHERE school_id=?'),
        // sample accounts all use .test addresses: anything else was probably added by a real person
        'Logins with a real e-mail address' => $c("SELECT COUNT(*) FROM users WHERE school_id=? AND email IS NOT NULL AND email<>'' AND lower(email) NOT LIKE '%.test'"),
        'Admission applications from real addresses' => $c("SELECT COUNT(*) FROM admissions WHERE school_id=? AND lower(parent_email) NOT LIKE '%.test'"),
    ];
}

/** Deletes one school with everything that belongs to it. Returns the uploaded files to remove afterwards. */
function demo_delete_school(int $s): array {
    $files = array_merge(
        array_column(q("SELECT file_path FROM homework WHERE school_id=? AND file_path IS NOT NULL AND file_path<>''", [$s]), 'file_path'),
        array_column(q("SELECT i.file_path FROM lecture_items i JOIN lectures l ON l.id=i.lecture_id WHERE l.school_id=? AND i.kind='file'", [$s]), 'file_path'),
        array_column(q('SELECT f.file_path FROM submission_files f JOIN homework_submissions x ON x.id=f.submission_id JOIN homework h ON h.id=x.homework_id WHERE h.school_id=?', [$s]), 'file_path'));
    $hw = 'SELECT id FROM homework WHERE school_id=?'; $users = 'SELECT id FROM users WHERE school_id=?';
    // children first, so that the database's own links are never broken
    foreach ([
        "DELETE FROM submission_files WHERE submission_id IN (SELECT id FROM homework_submissions WHERE homework_id IN ($hw))",
        "DELETE FROM homework_submissions WHERE homework_id IN ($hw)",
        "DELETE FROM homework_status WHERE homework_id IN ($hw)",
        'DELETE FROM homework WHERE school_id=?',
        'DELETE FROM quiz_answers WHERE attempt_id IN (SELECT a.id FROM quiz_attempts a JOIN quizzes z ON z.id=a.quiz_id WHERE z.school_id=?)',
        'DELETE FROM quiz_attempts WHERE quiz_id IN (SELECT id FROM quizzes WHERE school_id=?)',
        'DELETE FROM quiz_questions WHERE quiz_id IN (SELECT id FROM quizzes WHERE school_id=?)',
        'DELETE FROM quizzes WHERE school_id=?',
        'DELETE FROM lecture_item_names WHERE item_id IN (SELECT i.id FROM lecture_items i JOIN lectures l ON l.id=i.lecture_id WHERE l.school_id=?)',
        'DELETE FROM lecture_watched WHERE lecture_id IN (SELECT id FROM lectures WHERE school_id=?)',
        'DELETE FROM lecture_info WHERE lecture_id IN (SELECT id FROM lectures WHERE school_id=?)',
        'DELETE FROM lecture_items WHERE lecture_id IN (SELECT id FROM lectures WHERE school_id=?)',
        'DELETE FROM lectures WHERE school_id=?',
        'DELETE FROM exam_marks WHERE paper_id IN (SELECT p.id FROM exam_papers p JOIN exams x ON x.id=p.exam_id WHERE x.school_id=?)',
        'DELETE FROM exam_papers WHERE exam_id IN (SELECT id FROM exams WHERE school_id=?)',
        'DELETE FROM exams WHERE school_id=?',
        'DELETE FROM fee_payments WHERE school_id=?', 'DELETE FROM fee_dues WHERE school_id=?',
        'DELETE FROM library_loans WHERE school_id=?', 'DELETE FROM library_books WHERE school_id=?',
        'DELETE FROM transport_students WHERE school_id=?', 'DELETE FROM transport_routes WHERE school_id=?',
        'DELETE FROM certificates WHERE school_id=?', 'DELETE FROM admissions WHERE school_id=?', 'DELETE FROM leave_requests WHERE school_id=?', 'DELETE FROM msg_log WHERE school_id=?',
        "DELETE FROM user_prefs WHERE user_id IN ($users)", "DELETE FROM password_resets WHERE user_id IN ($users)",
        'DELETE FROM absence_alerts WHERE student_id IN (SELECT id FROM students WHERE school_id=?)',
        'DELETE FROM attendance WHERE school_id=?', 'DELETE FROM substitutions WHERE school_id=?', 'DELETE FROM holidays WHERE school_id=?',
        'DELETE FROM faculty_leave WHERE school_id=?', 'DELETE FROM faculty_attendance WHERE school_id=?', 'DELETE FROM timetable WHERE school_id=?',
        'DELETE FROM notices WHERE school_id=?', 'DELETE FROM outbox WHERE school_id=?',
        'DELETE FROM students WHERE school_id=?', 'DELETE FROM classes WHERE school_id=?', 'DELETE FROM subjects WHERE school_id=?', 'DELETE FROM faculty WHERE school_id=?',
        'DELETE FROM users WHERE school_id=?', 'DELETE FROM schools WHERE id=?',
    ] as $sql) run($sql, [$s]);
    return $files;
}

/** Removes the sample schools and, if asked, the sample blog posts and job openings. A backup is made first. */
function remove_demo_data(bool $posts, bool $jobs): string {
    @set_time_limit(0);
    $backup = backup_database('manual'); // if this fails, nothing is deleted
    $files = []; $schools = 0; $nPosts = 0; $nJobs = 0; $kept = 0;
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach (demo_schools() as $sc) { $files = array_merge($files, demo_delete_school((int)$sc['id'])); $schools++; }
        run('DELETE FROM notices WHERE school_id IS NULL AND title=? AND body=?', DEMO_NOTICE);
        if ($posts) foreach (demo_post_slugs() as $slug) $nPosts += run('DELETE FROM posts WHERE slug=?', [$slug]);
        if ($jobs) foreach (DEMO_JOBS as $title) foreach (q('SELECT id FROM jobs WHERE title=?', [$title]) as $j) {
            // never throw away somebody's application: such an opening is only closed
            if (val('SELECT 1 FROM applications WHERE job_id=?', [$j['id']])) { run('UPDATE jobs SET active=0 WHERE id=?', [$j['id']]); $kept++; }
            else $nJobs += run('DELETE FROM jobs WHERE id=?', [$j['id']]);
        }
        $pdo->commit();
    } catch (Throwable $t) { $pdo->rollBack(); throw $t; }
    foreach ($files as $f) if (preg_match('#^(homework|lectures|submissions)/[\w.\-]+$#', (string)$f)) @unlink(UPLOAD_DIR . '/' . $f);
    audit('demo_data_removed', "$schools school(s), $nPosts post(s), $nJobs job(s); backup $backup");
    return "Removed $schools sample school(s)" . ($posts ? ", $nPosts sample blog post(s)" : '') . ($jobs ? ", $nJobs sample job opening(s)" : '') . '.' .
        ($kept ? " $kept opening(s) with applications were closed, not deleted." : '') . ' A backup from just before is saved on the Backup page.';
}
