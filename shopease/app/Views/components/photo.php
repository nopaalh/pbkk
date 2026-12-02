<?php
$directory = 'assets/images/';
$placeholder = base_url($directory . 'placeholder.svg');
$file = $image ?? '';
$demoPhoto = $file !== '' && is_file(FCPATH . $directory . $file);
$photoClass = $demoPhoto ? 'photo--framed photo--' . (string) $frame : '';
$src = $demoPhoto ? base_url($directory . $file) : ($photoUrl ?? $placeholder);
$hasPhoto = $src !== $placeholder;
?>
<div class="photo <?= esc($hasPhoto ? $photoClass : 'photo--missing', 'attr') ?>">
    <img
        src="<?= esc($src, 'attr') ?>"
        alt="<?= esc($hasPhoto ? ($description ?? '') : 'Gambar belum tersedia', 'attr') ?>"
        data-fallback="<?= esc($placeholder, 'attr') ?>"
        <?= isset($eager) && $eager ? 'fetchpriority="high"' : 'loading="lazy"' ?>
    >
</div>
