<?php
declare(strict_types=1);
/*
 * Pictures of the public website. Each "place" shows a demo drawing until the super admin uploads a photo for it.
 * Uploaded photos are kept in data/uploads/site (outside the web root, so updates of the program keep them)
 * and are served by /siteimg/<name>.
 */
const SITE_IMAGE_MAX = 5 * 1048576;
const SITE_IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

/** place => [group, name, where it is shown, demo picture, suggested size] */
function site_places(): array {
    static $p = null; if ($p !== null) return $p;
    $p = ['logo' => ['Brand', 'Logo', 'Every page: website and all logins', '/assets/img/logo.svg', '480 x 200']];
    $big = fn(string $key, string $name, string $where) => ['Page pictures', $name, $where, "/assets/img/scenes/$key.svg", '1280 x 840'];
    foreach (['campus' => ['School building', 'Home, About, Register school'], 'classroom' => ['Classroom', 'Home, About, Careers, Admission'], 'attendance' => ['Attendance', 'Home, Features, Blog'], 'onlineclass' => ['Video lecture', 'Home, Features, Blog'],
        'examhall' => ['Tests and exams', 'Home, Features'], 'parents' => ['Parent and child', 'Home, About, Features, Blog'], 'library' => ['Library', 'Home, Careers, Blog'], 'office' => ['School office', 'About, Compliance, Blog'], 'results' => ['Results', 'Features'],
        'security' => ['Data protection', 'Compliance, Privacy, Blog'], 'teamwork' => ['Team', 'About, Careers'], 'support' => ['Help desk', 'Contact, Careers']] as $k => [$name, $where]) $p[$k] = $big($k, $name, $where);
    foreach (['home-lectures' => ['Watch lectures', 'study'], 'home-tests' => ['Take MCQ tests', 'exam'], 'home-parents' => ['Parents stay informed', 'family']] as $k => [$name, $art]) $p[$k] = ['Home page top cards', $name, 'Home, under the buttons', "/assets/img/$art.svg", '680 x 384'];
    $p['login'] = ['Login page', 'Login picture', 'Login (computer screens)', '/assets/img/study.svg', '760 x 430'];
    foreach (['about' => ['About', 'teach'], 'features' => ['Features', 'video'], 'compliance' => ['Compliance', 'chart'], 'blog' => ['Blog', 'books'], 'careers' => ['Careers', 'teach'], 'contact' => ['Contact', 'mail'], 'privacy' => ['Privacy', 'study'], 'signup' => ['Register school', 'school'], 'admission' => ['Admission', 'family'], 'forgot' => ['Forgot password', 'study']] as $k => [$name, $art])
        $p["head-$k"] = ['Page headers', "$name header", "Top right of the $name page (computer screens)", "/assets/img/$art.svg", '680 x 384'];
    return $p;
}
/** Uploaded file names by place: [place => file]. Read once per request. */
function site_uploads(bool $again = false): array {
    static $map = null;
    if ($map === null || $again) {
        $map = [];
        foreach (is_dir(UPLOAD_DIR . '/site') ? scandir(UPLOAD_DIR . '/site') : [] as $f)
            if (preg_match('/^([a-z][a-z-]*)-[a-f0-9]{12}\.(jpg|png|webp)$/', $f, $m)) $map[$m[1]] = $f;
    }
    return $map;
}
/** Address of the uploaded photo of a place, or null while the demo picture is used. */
function site_picture_custom(string $place): ?string { $f = site_uploads()[$place] ?? null; return $f ? "/siteimg/$f" : null; }
function site_picture(string $place): string { return site_picture_custom($place) ?? asset(site_places()[$place][3] ?? '/assets/img/school.svg'); }

function site_picture_remove(string $place): bool {
    $removed = false;
    foreach (glob(UPLOAD_DIR . "/site/$place-*") ?: [] as $f) if (preg_match('/^' . preg_quote($place, '/') . '-[a-f0-9]{12}\.(jpg|png|webp)$/', basename($f))) { @unlink($f); $removed = true; }
    site_uploads(true);
    return $removed;
}
/** Stores the uploaded file $_FILES[$field] for a place after checking that it really is a picture. */
function site_picture_upload(string $place, string $field): void {
    if (!isset(site_places()[$place])) throw new RuntimeException('Unknown picture place.');
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_string($f['name'] ?? null) || $f['name'] === '') throw new RuntimeException('Choose a picture first.');
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > SITE_IMAGE_MAX) throw new RuntimeException('The picture is too large (maximum ' . round(SITE_IMAGE_MAX / 1048576) . ' MB).');
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Upload failed. Please try again.');
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !isset(SITE_IMAGE_TYPES[$info[2]])) throw new RuntimeException('Only JPG, PNG or WEBP pictures can be uploaded.');
    if ($info[0] < 200 || $info[1] < 120) throw new RuntimeException('The picture is too small (at least 200 x 120 pixels).');
    $dir = UPLOAD_DIR . '/site'; if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = $place . '-' . bin2hex(random_bytes(6)) . '.' . SITE_IMAGE_TYPES[$info[2]]; // new name every time, so no old copy stays cached
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Could not store the picture.');
    foreach (glob("$dir/$place-*") ?: [] as $old) if (basename($old) !== $name && preg_match('/^' . preg_quote($place, '/') . '-[a-f0-9]{12}\./', basename($old))) @unlink($old);
    site_uploads(true);
}
