<?php
declare(strict_types=1);
/* Pictures and simple charts: page banners, score rings, bars. All drawings are our own files in public/assets/img. */

/** Round meter for a percentage. */
function ring(float $pct, string $label, string $sub = ''): string {
    $p = max(0, min(100, $pct)); $c = 2 * M_PI * 52;
    $tone = $p >= 75 ? '#008f65' : ($p >= 40 ? '#ff9933' : '#d92d54');
    return '<figure class="ring"><svg viewBox="0 0 120 120" role="img" aria-label="' . e($label . ' ' . $pct . ' percent') . '"><circle cx="60" cy="60" r="52" fill="none" stroke="#e9eef7" stroke-width="12"/>' .
        '<circle class="ring-fill" cx="60" cy="60" r="52" fill="none" stroke="' . $tone . '" stroke-width="12" stroke-linecap="round" stroke-dasharray="' . round($c * $p / 100, 2) . ' ' . round($c, 2) . '" transform="rotate(-90 60 60)"/>' .
        '<text x="60" y="68" text-anchor="middle">' . e((string)round($pct)) . '%</text></svg><figcaption><b>' . e($label) . '</b>' . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</figcaption></figure>';
}
/** Horizontal bars: rows of [label, percent, text on the right]. */
function hbars(array $rows): string {
    if (!$rows) return '<p class="muted">Nothing to show yet.</p>';
    $o = '<div class="hbars">';
    foreach ($rows as [$label, $p, $text]) $o .= '<div class="hbar"><span>' . e($label) . '</span><div><i class="' . ($p >= 75 ? 'ok' : ($p >= 40 ? 'mid' : 'bad')) . '" style="width:' . max(2, min(100, (float)$p)) . '%"></i></div><b>' . e($p . '%') . '</b><small>' . e($text) . '</small></div>';
    return $o . '</div>';
}
/** Upright columns: rows of [label, percent or null, tooltip]. */
function columns_chart(array $rows): string {
    $o = '<div class="cols">';
    foreach ($rows as [$label, $p, $tip]) $o .= '<div class="col" title="' . e($tip) . '"><b>' . ($p === null ? '-' : e(round($p) . '%')) . '</b><div><i class="' . ($p === null ? 'none' : ($p >= 75 ? 'ok' : ($p >= 40 ? 'mid' : 'bad'))) . '" style="height:' . ($p === null ? 2 : max(2, min(100, $p))) . '%"></i></div><span>' . e($label) . '</span></div>';
    return $o . '</div>';
}

/** A large school picture: the super admin's photo for this place, otherwise the demo drawing (see site_images.php). */
function scene(string $name, string $alt = ''): string { return '<img class="scene" src="' . e(site_picture($name)) . '" alt="' . e($alt) . '" width="640" height="420" loading="lazy">'; }
/** A heading with picture cards: $items = [[picture, title, text], ...] */
function gallery_section(string $kicker, string $title, array $items, string $class = 'section'): string {
    $o = '<section class="' . e($class) . '"><div class="container">' . section_head($kicker, $title) . '<div class="gallery">';
    foreach ($items as [$img, $t, $text]) $o .= '<figure>' . scene($img, $t) . '<figcaption><b>' . e($t) . '</b><span>' . e($text) . '</span></figcaption></figure>';
    return $o . '</div></div></section>';
}
/** A picture beside a short text and a list of points; $flip puts the picture on the right. */
function story_section(string $img, string $kicker, string $title, string $text, array $points = [], bool $flip = false, string $class = 'section alt'): string {
    $o = '<section class="' . e($class) . '"><div class="container story' . ($flip ? ' flip' : '') . '"><div class="story-pic">' . scene($img, $title) . '</div><div class="story-text"><span class="kicker">' . e($kicker) . '</span><h2 class="title">' . e($title) . '</h2><p>' . e($text) . '</p>';
    if ($points) { $o .= '<ul class="check">'; foreach ($points as $x) $o .= '<li>' . e($x) . '</li>'; $o .= '</ul>'; }
    return $o . '</div></div></section>';
}

/** Coloured strip with a picture at the top of every dashboard page. */
function page_banner(string $path, array $user): string {
    $parts = explode('/', $path); $page = $parts[1] ?? '';
    if (($parts[0] ?? '') === 'print' || ($parts[0] ?? '') === 'account' || $page === 'test') return ''; // no picture while writing a test
    $map = [ // page => [picture, line]
        '' => ['welcome', ''], 'attendance' => ['chart', 'Every period, every student - clear at a glance.'], 'staff_attendance' => ['chart', 'Teacher presence, day by day.'], 'my_attendance' => ['chart', 'Your attendance record.'], 'reports' => ['chart', 'Numbers that tell what is happening.'],
        'timetable' => ['school', 'Who teaches what, and when.'], 'homework' => ['books', 'Set it, submit it, check it.'], 'homework_check' => ['books', 'Who has done the work.'], 'homework_report' => ['books', 'The whole class on one sheet.'],
        'lectures' => ['video', 'Watch, revise and take the test.'], 'lecture_edit' => ['video', 'Name your videos and set the period.'], 'tests' => ['exam', 'MCQ tests and marks.'], 'quiz' => ['exam', 'Write the questions, set marks and time.'], 'marks' => ['exam', 'Enter marks with care.'], 'exams' => ['exam', 'Plan exams and publish results.'], 'results' => ['trophy', 'Results and report cards.'],
        'fees' => ['wallet', 'Fees, payments and receipts.'], 'admissions' => ['family', 'New families joining the school.'], 'certificates' => ['trophy', 'Certificates, ready to print.'], 'library' => ['books', 'Books that travel home and back.'], 'transport' => ['bus', 'Routes, stops and timings.'], 'campus' => ['bus', 'Your books and your bus.'],
        'notices' => ['mail', 'News that reaches everyone.'], 'outbox' => ['mail', 'Every message the portal wrote.'], 'emails' => ['mail', 'Messages sent to you.'], 'alerts' => ['mail', 'SMS and WhatsApp alerts.'], 'messages' => ['mail', 'Messages from the website.'],
        'students' => ['study', 'Your students.'], 'faculty' => ['teach', 'Your teaching team.'], 'classes' => ['school', 'Classes and sections.'], 'subjects' => ['books', 'What the school teaches.'], 'schools' => ['school', 'Schools on the platform.'], 'users' => ['family', 'Everyone with a login.'],
        'leave' => ['family', 'Holidays, leave and substitutes.'], 'requests' => ['family', 'Leave requests waiting for you.'], 'backup' => ['chart', 'Keep a safe copy.'], 'system' => ['chart', 'Is everything ready?'], 'blog' => ['books', 'Articles for the public website.'], 'careers' => ['teach', 'Openings and applications.'],
    ];
    [$art, $line] = $map[$page] ?? ['school', cfg('tagline')];
    $title = '';
    if ($page === '') {
        $h = (int)date('G'); $title = ($h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening')) . ', ' . $user['name'];
        $line = ['super_admin' => 'All schools on one screen.', 'school_admin' => 'Here is your school today.', 'faculty' => 'Your classes, lectures and tests.', 'student' => 'Learn, watch and test yourself.', 'parent' => 'Follow your child\'s school day.'][$user['role']] ?? cfg('tagline');
    }
    return '<div class="banner bn-' . e($art) . ($page === '' ? ' big' : '') . '"><div>' . ($title !== '' ? '<h2>' . e($title) . '</h2>' : '') . '<p>' . e($line) . '</p></div><img src="' . asset('/assets/img/' . $art . '.svg') . '" alt=""></div>';
}

/** Charts under each overview page. */
function dashboard_charts(string $role): string {
    $card = fn(string $title, string $body, string $link = '') => '<div class="card chart-card"><div class="card-head"><h3>' . e($title) . '</h3>' . ($link ? '<a class="btn btn-sm" href="' . $link . '">Open</a>' : '') . '</div>' . $body . '</div>';
    $testBars = function (string $label, string $where, array $p) {
        $rows = []; foreach (q("SELECT $label name, SUM(a.score) s, SUM(a.total) t, COUNT(*) n FROM quiz_attempts a JOIN quizzes qz ON qz.id=a.quiz_id JOIN lectures l ON l.id=qz.lecture_id JOIN subjects sub ON sub.id=l.subject_id JOIN schools sc ON sc.id=qz.school_id WHERE a.submitted_at IS NOT NULL $where GROUP BY $label ORDER BY MAX(a.submitted_at) DESC LIMIT 8", $p) as $r)
            $rows[] = [$r['name'], pct((float)$r['s'], (float)$r['t']), $r['n'] . ' attempt' . ($r['n'] == 1 ? '' : 's')];
        return hbars($rows);
    };
    quiz_expire();
    if ($role === 'school_admin') {
        $days = []; for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $r = row("SELECT COUNT(*) t, COALESCE(SUM(status IN ('P','L')),0) p FROM attendance WHERE school_id=? AND date=?", [sid(), $d]); $days[] = [date('D', strtotime($d)), $r['t'] ? pct((float)$r['p'], (float)$r['t']) : null, fmt_date($d)]; }
        return '<div class="grid g2">' . $card('Attendance, last 7 days', columns_chart($days), '/admin/attendance') . $card('Test marks by subject', $testBars('sub.name', 'AND qz.school_id=?', [sid()]), '/admin/tests') . '</div>';
    }
    if ($role === 'super_admin') {
        $rows = []; foreach (q("SELECT sc.name, COUNT(a.id) t, SUM(a.status IN ('P','L')) p FROM attendance a JOIN schools sc ON sc.id=a.school_id WHERE a.date>=? GROUP BY sc.id, sc.name ORDER BY sc.name LIMIT 10", [date('Y-m-d', strtotime('-30 day'))]) as $r) $rows[] = [$r['name'], pct((float)$r['p'], (float)$r['t']), $r['t'] . ' records'];
        return '<div class="grid g2">' . $card('Attendance by school, 30 days', hbars($rows), '/super/reports') . $card('Test marks by school', $testBars('sc.name', '', []), '/super/tests') . '</div>';
    }
    if ($role === 'faculty') return $card('My latest tests', $testBars('qz.title', 'AND qz.faculty_id=?', [me()['id']]), '/faculty/tests');
    if ($role === 'student') {
        $st = my_student(); $att = student_attendance_summary((int)$st['id']);
        $t = row('SELECT COALESCE(SUM(score),0) s, COALESCE(SUM(total),0) t, COUNT(*) n FROM quiz_attempts WHERE student_id=? AND submitted_at IS NOT NULL', [$st['id']]);
        return $card('My progress', '<div class="rings">' . ring((float)$att['pct'], 'Attendance', $att['present'] . ' of ' . $att['total'] . ' periods') . ring(pct((float)$t['s'], (float)$t['t']), 'Test marks', $t['n'] . ' test(s) taken') . '</div>', '/student/tests');
    }
    return '';
}
