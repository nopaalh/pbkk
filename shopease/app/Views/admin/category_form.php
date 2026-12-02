<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<?php
$action = $category === null ? url_to('category-store') : url_to('category-update', $category['id_category']);
$value = static function (string $key) use ($category): string {
    $fallback = (string) ($category[$key] ?? '');
    $input = old($key, $fallback, false);

    return is_string($input) ? $input : $fallback;
};
?>
<div class="container management">
    <?= view('admin/header', ['title' => $title]) ?>
    <form class="management-form" method="post" action="<?= esc($action, 'attr') ?>">
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label" for="name">Nama kategori</label>
            <input class="form-control" id="name" name="name" required maxlength="100" value="<?= esc($value('name'), 'attr') ?>">
        </div>
        <div class="mb-4">
            <label class="form-label" for="description">Deskripsi</label>
            <textarea class="form-control" id="description" name="description" rows="4" maxlength="5000"><?= esc($value('description')) ?></textarea>
        </div>
        <button class="btn store-button">Simpan kategori</button>
        <a class="btn btn-link text-dark" href="<?= esc(url_to('categories'), 'attr') ?>">Kembali</a>
    </form>
</div>

<?= $this->endSection() ?>
