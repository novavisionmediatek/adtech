<?php
/* Called by the video player when a lecture video has finished: this opens the lecture's test. */
header('Content-Type: application/json');
if (!is_post()) { http_response_code(405); echo '{"ok":false}'; return; }
$st = my_student();
$l = row('SELECT id FROM lectures WHERE id=? AND class_id=? AND school_id=?', [(int)post('lecture'), $st['class_id'], $st['school_id']]);
if (!$l) { http_response_code(404); echo '{"ok":false}'; return; }
run(sql_insert_ignore() . ' INTO lecture_watched(lecture_id,student_id,watched_at) VALUES(?,?,?)', [$l['id'], $st['id'], date('Y-m-d H:i:s')]);
echo '{"ok":true}';
