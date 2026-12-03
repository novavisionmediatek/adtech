<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
define('APP', __DIR__);
define('DATA_DIR', ROOT . '/data');
define('UPLOAD_DIR', DATA_DIR . '/uploads');
define('DB_FILE', DATA_DIR . '/vidyasetu.sqlite');

$GLOBALS['config'] = require ROOT . '/config.php';
// The portal was renamed. A config.php that still holds the old standard texts shows the new ones; values you set yourself are kept.
foreach (['app_name' => ['VidyaSetu', 'IND'], 'admin_email' => ['support@vidyasetu.test', 'support@ind.test']] as $k => [$old, $new])
    if (($GLOBALS['config'][$k] ?? '') === $old) $GLOBALS['config'][$k] = $new;
// brand texts (guidelines v1.0); older standard taglines are replaced, your own texts are kept
if (in_array($GLOBALS['config']['tagline'] ?? '', ['', 'One portal for attendance, homework & parent communication', 'Innovative Network for Digital Education'], true)) $GLOBALS['config']['tagline'] = 'One Nation. One Platform. Connected Education.';
$GLOBALS['config'] += ['full_name' => 'Innovative Network of Digital Education', 'owner' => 'Matrigyan Pvt. Ltd.'];
foreach (['from' => ['noreply@vidyasetu.test', 'noreply@ind.test'], 'from_name' => ['VidyaSetu', 'IND']] as $k => [$old, $new])
    if (($GLOBALS['config']['smtp'][$k] ?? '') === $old) $GLOBALS['config']['smtp'][$k] = $new;
require APP . '/lib.php';
require APP . '/mail.php';
require APP . '/layout.php';
require APP . '/views.php';
require APP . '/icons.php';
require APP . '/homework_track.php';
require APP . '/leave.php';
require APP . '/staff_attendance.php';
require APP . '/pager.php';
require APP . '/class_log.php';
foreach (['schema_extra', 'security', 'backup', 'alerts', 'exams', 'requests', 'submissions', 'fees', 'office', 'campus', 'i18n', 'quiz', 'media', 'visuals', 'site_images'] as $m) require APP . "/$m.php";
date_default_timezone_set(cfg('timezone', 'Asia/Kolkata'));

if (!is_dir(DATA_DIR)) { mkdir(DATA_DIR, 0775, true); }
foreach (['homework', 'resumes', 'lectures', 'blog', 'submissions', 'site'] as $d) { if (!is_dir(UPLOAD_DIR . '/' . $d)) { mkdir(UPLOAD_DIR . '/' . $d, 0775, true); } }

session_name('vsid');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();

auto_backup();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-src https://www.youtube-nocookie.com; frame-ancestors 'none'");
