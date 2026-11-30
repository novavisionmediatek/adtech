<?php
$st = my_student();
dash_header('MCQ tests & marks');
echo quiz_student_list($st, 'student');
dash_footer();
