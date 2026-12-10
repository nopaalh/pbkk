<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1><?= esc($title) ?></h1>
    <?php $isEdit = $genre !== null; ?>
    <form method="post" action="<?= $isEdit ? route_to('admin_genres.update', $genre['id']) : route_to('admin_genres.store') ?>">
        <?= csrf_field() ?>
        <label class="cv-label" for="genre_name">Nama Genre</label>
        <input class="cv-input" id="genre_name" name="genre_name" required value="<?= esc(old('genre_name') ?? ($genre['genre_name'] ?? '')) ?>">
        <?php if ($isEdit): ?>
            <p class="cv-muted">Slug tetap: <?= esc($genre['slug'] ?? '') ?></p>
        <?php endif; ?>
        <label class="cv-label" for="description">Deskripsi</label>
        <textarea class="cv-input" id="description" name="description" rows="3"><?= esc(old('description') ?? ($genre['description'] ?? '')) ?></textarea>
        <p style="margin-top:18px">
            <button class="cv-btn" type="submit">Simpan</button>
            <a class="cv-btn secondary" href="<?= route_to('admin_genres') ?>">Batal</a>
        </p>
    </form>
</div>
<?= $this->endSection() ?>
