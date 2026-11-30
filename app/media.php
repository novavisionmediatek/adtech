<?php
declare(strict_types=1);
/* Lecture lists (subject / period / lecture wise) and the portal's video player buttons. */

const LIST_VIEWS = ['subject' => 'Subject wise', 'period' => 'Period wise', 'lecture' => 'Lecture wise'];

/**
 * "View by" tabs plus subject and period filters. Other values in the address (e.g. the parent's child and tab) are kept.
 * Returns [view, subject id, period, html].
 */
function list_toolbar(array $subjects, string $extraFields = ''): array {
    $view = isset(LIST_VIEWS[inp('view')]) ? inp('view') : 'subject';
    $subject = (int)inp('subject'); $period = max(0, min(8, (int)inp('period')));
    $keep = array_diff_key($_GET, array_flip(['view', 'subject', 'period', 'pg', 'pgs', 'export', 'school', 'class', 'test']));
    $o = '<div class="tabs view-tabs">';
    foreach (LIST_VIEWS as $k => $l) $o .= '<a href="?' . e(http_build_query(array_filter($keep + ['view' => $k, 'subject' => $subject, 'period' => $period], fn($v) => $v !== 0))) . '"' . ($view === $k ? ' class="active"' : '') . '>' . $l . '</a>';
    $o .= '</div><form method="get" class="inline-form">';
    foreach ($keep as $k => $v) if (is_string($v)) $o .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    $o .= '<input type="hidden" name="view" value="' . e($view) . '">' . $extraFields . '<div><label>Subject</label><select name="subject" data-autosubmit><option value="0">All subjects</option>';
    foreach ($subjects as $s) $o .= '<option value="' . (int)$s['id'] . '"' . ($subject === (int)$s['id'] ? ' selected' : '') . '>' . e($s['name']) . '</option>';
    $o .= '</select></div><div><label>Period</label><select name="period" data-autosubmit><option value="0">All periods</option>';
    for ($p = 1; $p <= 8; $p++) $o .= '<option value="' . $p . '"' . ($period === $p ? ' selected' : '') . '>Period ' . $p . ' (' . e(period_time($p)) . ')</option>';
    return [$view, $subject, $period, $o . '</select></div></form>'];
}
/** ORDER BY for a query that has the aliases sub (subjects), li (lecture_info) and l (lectures). */
function list_order(string $view): string {
    $newest = "COALESCE(l.lecture_date, substr(l.created_at,1,10)) DESC, l.id DESC";
    return match ($view) { 'subject' => "sub.name, $newest", 'period' => "COALESCE(li.period,99), $newest", default => $newest };
}
function group_label(string $view, array $r): string {
    return match ($view) {
        'subject' => (string)$r['sname'],
        'period' => $r['period'] ? 'Period ' . (int)$r['period'] . ' (' . period_time((int)$r['period']) . ')' : 'Period not set',
        default => 'Lectures, newest first',
    };
}

/** Names the teacher gave to files and links of a lecture: [item_id => name]. */
function item_names(array $itemIds): array {
    if (!$itemIds) return [];
    $o = []; foreach (q('SELECT item_id, name FROM lecture_item_names WHERE item_id IN (' . implode(',', array_map('intval', $itemIds)) . ')') as $r) $o[$r['item_id']] = $r['name'];
    return $o;
}
function set_item_name(int $itemId, string $name): void {
    run('DELETE FROM lecture_item_names WHERE item_id=?', [$itemId]);
    $name = mb_substr(trim($name), 0, 150);
    if ($name !== '') run('INSERT INTO lecture_item_names(item_id,name) VALUES(?,?)', [$itemId, $name]);
}
function set_lecture_period(int $lectureId, int $period): void {
    run('DELETE FROM lecture_info WHERE lecture_id=?', [$lectureId]);
    if ($period >= 1 && $period <= 8) run('INSERT INTO lecture_info(lecture_id,period) VALUES(?,?)', [$lectureId, $period]);
}
/** [kind, source, start] when the item can play inside the portal: a YouTube link or an uploaded video. */
function playable(array $item): ?array {
    if ($item['kind'] === 'link') { $v = youtube_video((string)$item['url']); return $v ? ['yt', $v[0], $v[1]] : null; }
    return preg_match('/\.(mp4|webm|ogg)$/i', (string)$item['file_name']) ? ['file', '/file/lecture/' . (int)$item['id'], 0] : null;
}
/**
 * A button that opens the pop-up player (public/assets/js/app.js).
 * $x: title (video name shown on the player), sub, lecture (id), track (report "watched"), test (address) and info (about the test).
 */
function play_button(array $media, array $x, string $class, string $inner): string {
    $a = ['data-play' => $media[0], 'data-src' => $media[1], 'data-start' => (string)$media[2], 'data-title' => $x['title'] ?? 'Lecture video', 'data-sub' => $x['sub'] ?? ''];
    if (!empty($x['track'])) $a += ['data-lecture' => (string)$x['lecture'], 'data-csrf' => csrf()];
    if (!empty($x['test'])) $a += ['data-test' => $x['test'], 'data-testinfo' => $x['info'] ?? ''];
    $o = '<button type="button" class="' . e($class) . '"'; foreach ($a as $k => $v) $o .= ' ' . $k . '="' . e($v) . '"';
    return $o . '>' . $inner . '</button>';
}

/** Lecture library of a class for a student or a parent: subject, period or lecture wise, with videos and tests. */
function view_lectures(int $classId, int $studentId = 0, string $viewer = 'student'): string {
    if ($studentId) quiz_expire();
    $subs = q('SELECT DISTINCT s.id, s.name FROM lectures l JOIN subjects s ON s.id=l.subject_id WHERE l.class_id=? ORDER BY s.name', [$classId]);
    [$view, $subject, $period, $bar] = list_toolbar($subs);
    $w = 'l.class_id=?'; $p = [$classId];
    if ($subject) { $w .= ' AND l.subject_id=?'; $p[] = $subject; }
    if ($period) { $w .= ' AND li.period=?'; $p[] = $period; }
    [$rows, $pager] = paginate('SELECT l.*, sub.name sname, u.name fname, COALESCE(li.period,0) period FROM lectures l JOIN subjects sub ON sub.id=l.subject_id JOIN users u ON u.id=l.faculty_id LEFT JOIN lecture_info li ON li.lecture_id=l.id WHERE ' . $w . ' ORDER BY ' . list_order($view), $p, 10);
    $ids = array_column($rows, 'id'); $items = lecture_items($ids); $tests = quizzes_for_lectures($ids);
    $names = item_names(array_merge([], ...array_values(array_map(fn($l) => array_column($l, 'id'), $items))));
    $o = $bar; $group = null;
    foreach ($rows as $l) {
        $g = group_label($view, $l); if ($g !== $group) { $o .= '<h4 class="group-head">' . e($g) . '</h4>'; $group = $g; }
        $z = $tests[(int)$l['id']] ?? null; if ($z && (!$z['published'] || !$z['nq'])) $z = null;
        $attempt = $z && $studentId ? quiz_attempt((int)$z['id'], $studentId) : null;
        $media = ''; $btn = ''; $videos = 0; $d = $l['lecture_date'] ?: substr((string)$l['created_at'], 0, 10);
        foreach ($items[$l['id']] ?? [] as $i) {
            $name = $names[$i['id']] ?? '';
            if ($m = playable($i)) {
                $videos++; $title = $name !== '' ? $name : $l['title'] . ($videos > 1 ? ' - part ' . $videos : '');
                $x = ['title' => $title, 'sub' => $l['sname'] . ($l['period'] ? ' · Period ' . (int)$l['period'] : '') . ' · ' . $l['fname'], 'lecture' => (int)$l['id'], 'track' => $viewer === 'student' && $studentId,
                    'test' => $viewer === 'student' && $z && (!$attempt || $attempt['submitted_at'] === null) ? '/student/test?id=' . (int)$z['id'] : '', 'info' => $z ? quiz_info($z) : ''];
                $media .= play_button($m, $x, 'video-card', '<span class="vc-art"><img src="/assets/img/video.svg" alt=""><i aria-hidden="true">&#9654;</i></span><span class="vc-text"><b>' . e($title) . '</b><small>' . e($l['sname']) . ' &middot; tap to play</small></span>') .
                    ($i['kind'] === 'file' ? '<p class="small vc-dl"><a href="' . $m[1] . '?dl=1">&#8681; Download ' . e($i['file_name']) . '</a></p>' : '');
                continue;
            }
            if ($i['kind'] === 'link') { $btn .= '<a class="btn btn-sm btn-accent" target="_blank" rel="noopener noreferrer" href="' . e($i['url']) . '">' . e($name !== '' ? $name : preg_replace('#^https?://(www\.)?#', '', mb_strimwidth((string)$i['url'], 0, 38, '...'))) . ' &#8599;</a> '; continue; }
            $ext = strtolower(pathinfo((string)$i['file_name'], PATHINFO_EXTENSION)); $src = '/file/lecture/' . (int)$i['id']; $label = $name !== '' ? $name : $i['file_name'];
            if (in_array($ext, ['mp3', 'wav', 'm4a'], true)) $media .= '<div class="lec-cap">' . e($label) . ' &middot; <a href="' . $src . '?dl=1">Download</a></div><audio class="lec-media" controls preload="none" src="' . $src . '"></audio>';
            else $btn .= '<a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="' . $src . '">' . e($label) . '</a><a class="btn btn-sm" href="' . $src . '?dl=1" title="Download">&#8681;</a> ';
        }
        $o .= '<div class="lecture"><div class="lec-head"><div><b>' . e($l['title']) . '</b> ' . badge($l['sname'], 'blue') . ($l['period'] ? ' ' . badge('Period ' . (int)$l['period']) : '') . '</div><span class="muted small">' . e(fmt_date($d, 'D, d M Y')) . '</span></div>' .
            ($l['description'] ? '<p>' . nl2br(e((string)$l['description'])) . '</p>' : '') . ($media ? '<div class="video-grid">' . $media . '</div>' : '') .
            ($z ? quiz_strip($z, $attempt, $viewer === 'student' && quiz_unlocked($z, $studentId), $viewer, $studentId) : '') .
            '<div class="lec-foot"><span class="muted small">By ' . e($l['fname']) . '</span><span class="lec-btns">' . $btn . '</span></div></div>';
    }
    return $o . ($rows ? '' : '<div class="empty-art"><img src="/assets/img/video.svg" alt=""><p>No lectures found.</p></div>') . $pager;
}

/** Lecture list for the school admin and the super admin: watch the videos and open the tests. */
function lecture_staff_page(string $area): void {
    $super = $area === 'super';
    if (is_post() && !$super && post('action') === 'delete') {
        $l = row('SELECT * FROM lectures WHERE id=? AND school_id=?', [(int)post('id'), sid()]);
        if ($l) { delete_lecture($l); audit('lecture_deleted', (string)$l['id']); flash('Lecture removed.'); }
        redirect('admin/lectures');
    }
    $scope = $super ? '1=1' : 'l.school_id=?'; $sp = $super ? [] : [sid()];
    $school = (int)inp('school'); $class = (int)inp('class');
    $filter = $super ? q('SELECT DISTINCT sc.id, sc.name FROM lectures l JOIN schools sc ON sc.id=l.school_id ORDER BY sc.name') : q("SELECT DISTINCT c.id, c.name, c.section FROM lectures l JOIN classes c ON c.id=l.class_id WHERE $scope ORDER BY c.name, c.section", $sp);
    $extra = '<div><label>' . ($super ? 'School' : 'Class') . '</label><select name="' . ($super ? 'school' : 'class') . '" data-autosubmit><option value="0">All</option>';
    foreach ($filter as $x) $extra .= '<option value="' . (int)$x['id'] . '"' . (($super ? $school : $class) === (int)$x['id'] ? ' selected' : '') . '>' . e($super ? $x['name'] : class_label($x)) . '</option>';
    $subs = q("SELECT DISTINCT s.id, s.name FROM lectures l JOIN subjects s ON s.id=l.subject_id WHERE $scope ORDER BY s.name, s.id", $sp);
    [$view, $subject, $period, $bar] = list_toolbar($subs, $extra . '</select></div>');
    $w = $scope; $p = $sp;
    if ($super && $school) { $w .= ' AND l.school_id=?'; $p[] = $school; }
    if (!$super && $class) { $w .= ' AND l.class_id=?'; $p[] = $class; }
    if ($subject) { $w .= ' AND l.subject_id=?'; $p[] = $subject; }
    if ($period) { $w .= ' AND li.period=?'; $p[] = $period; }
    [$rows, $pager] = paginate('SELECT l.*, c.name cname, c.section, sub.name sname, u.name fname, sc.name school, COALESCE(li.period,0) period FROM lectures l JOIN classes c ON c.id=l.class_id JOIN subjects sub ON sub.id=l.subject_id JOIN users u ON u.id=l.faculty_id JOIN schools sc ON sc.id=l.school_id LEFT JOIN lecture_info li ON li.lecture_id=l.id WHERE ' . $w . ' ORDER BY ' . list_order($view), $p, 20);
    $ids = array_column($rows, 'id'); $items = lecture_items($ids); $tests = quizzes_for_lectures($ids);
    dash_header($super ? 'Lectures (all schools)' : 'Lectures (all classes)');
    echo '<div class="card">' . $bar . '</div><div class="card"><div class="table-wrap"><table class="stack"><tr><th>Lecture</th><th>' . ($super ? 'School / class' : 'Class') . '</th><th>Subject &amp; period</th><th>Teacher</th><th>Videos &amp; files</th><th>MCQ test</th>' . ($super ? '' : '<th></th>') . '</tr>';
    $group = null;
    foreach ($rows as $r) {
        $g = group_label($view, $r); if ($g !== $group) { echo '<tr class="group-row"><td colspan="' . ($super ? 6 : 7) . '">' . e($g) . '</td></tr>'; $group = $g; }
        $z = $tests[(int)$r['id']] ?? null;
        echo '<tr><td class="who-cell"><b>' . e($r['title']) . '</b><br><span class="muted small">' . e(fmt_date($r['lecture_date'] ?: $r['created_at'])) . '</span></td><td data-label="Class">' . ($super ? e($r['school']) . '<br>' : '') . e(cls($r)) . '</td><td data-label="Subject">' . e($r['sname']) . ($r['period'] ? '<br><span class="muted small">Period ' . (int)$r['period'] . '</span>' : '') . '</td><td data-label="Teacher">' . e($r['fname']) . '</td><td data-label="Content">' . lecture_items_links($items[$r['id']] ?? [], (string)$r['title']) . '</td>' .
            '<td data-label="MCQ test">' . ($z ? '<a class="btn btn-sm" href="/' . $area . '/tests?id=' . (int)$z['id'] . '">' . (int)$z['nq'] . ' Q &middot; ' . (int)$z['total'] . ' marks</a>' : '<span class="muted">-</span>') . '</td>' .
            ($super ? '' : '<td class="right"><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="btn btn-sm btn-danger"' . confirm_attr('Delete this lecture with its test and marks?') . '>Delete</button></form></td>') . '</tr>';
    }
    if (!$rows) echo empty_row($super ? 6 : 7, 'No lectures yet.');
    echo '</table></div>' . $pager . '</div>';
    dash_footer();
}
