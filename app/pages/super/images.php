<?php
/* Website pictures: upload a photo for any place on the public site, or go back to the demo picture. */
$places = site_places();
if (is_post()) {
    $place = post('place');
    try {
        if (!isset($places[$place])) throw new RuntimeException('Unknown picture place.');
        if (post('action') === 'remove') { if (site_picture_remove($place)) { audit('site_picture_removed', $place); flash($places[$place][1] . ': your photo was removed. The demo picture is shown again.'); } }
        else { site_picture_upload($place, 'picture'); audit('site_picture_uploaded', $place); flash($places[$place][1] . ': new picture saved. It is on the website now.'); }
    } catch (RuntimeException $x) { flash($x->getMessage(), 'err'); }
    redirect('super/images#' . (isset($places[$place]) ? $place : ''));
}
$mine = site_uploads();
$groups = []; foreach ($places as $k => $x) $groups[$x[0]][$k] = $x;
dash_header('Website images', '<a class="btn btn-sm" href="/" target="_blank">View website</a>');
?>
<div class="stats"><?= kpi('Picture places', count($places)) ?><?= kpi('Your photos', count(array_intersect_key($mine, $places)), '', 'green') ?><?= kpi('Demo pictures', count($places) - count(array_intersect_key($mine, $places)), '', 'saffron') ?></div>
<div class="card"><p class="muted" style="margin:0">Choose a picture and press <b>Upload</b>. JPG, PNG or WEBP, up to <?= round(SITE_IMAGE_MAX / 1048576) ?> MB. Wide pictures look best; the edges are trimmed to fit the space. Use only photos you have permission to publish &mdash; for photos of children, get the written consent of their parents.</p></div>
<?php foreach ($groups as $group => $list): ?>
<div class="card"><h3><?= e($group) ?></h3><div class="pic-grid">
<?php foreach ($list as $k => [, $name, $where, , $size]): $own = isset($mine[$k]); ?>
  <div class="pic-card" id="<?= e($k) ?>">
    <div class="pic-view"><img src="<?= e(site_picture($k)) ?>" alt="<?= e($name) ?>" loading="lazy"></div>
    <div class="pic-body"><div class="pic-top"><b><?= e($name) ?></b><?= $own ? badge('Your photo', 'green') : badge('Demo', 'amber') ?></div>
      <small>Shown on: <?= e($where) ?><br>Best size: <?= e($size) ?> pixels</small>
      <form method="post" enctype="multipart/form-data" action="/super/images"><?= csrf_field() ?><input type="hidden" name="place" value="<?= e($k) ?>">
        <input type="file" name="picture" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required aria-label="Picture for <?= e($name) ?>"><button class="btn btn-sm btn-primary">Upload</button></form>
      <?php if ($own): ?><form method="post" action="/super/images"><?= csrf_field() ?><input type="hidden" name="place" value="<?= e($k) ?>"><button class="btn btn-sm btn-danger" name="action" value="remove"<?= confirm_attr('Remove your photo and show the demo picture?') ?>>Remove my photo</button></form><?php endif; ?></div></div>
<?php endforeach; ?></div></div>
<?php endforeach; dash_footer(); ?>
