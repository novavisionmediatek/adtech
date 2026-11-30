<?php
$st = my_student();
dash_header('Lectures');
?>
<div class="card"><h3>Class <?= e(cls($st)) ?> lectures</h3><p class="muted small">Watch the lecture, then take its MCQ test.</p>
<?= view_lectures((int)$st['class_id'], (int)$st['id'], 'student') ?></div>
<?php dash_footer(); ?>
