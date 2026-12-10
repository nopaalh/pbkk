<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1><?= esc($title) ?></h1>
    <?php $isEdit = $movie !== null; ?>
    <form method="post" enctype="multipart/form-data" action="<?= $isEdit ? route_to('admin_movies.update', $movie['id']) : route_to('admin_movies.store') ?>">
        <?= csrf_field() ?>
        <label class="cv-label" for="title">Judul</label>
        <input class="cv-input" id="title" name="title" required value="<?= esc(old('title') ?? ($movie['title'] ?? '')) ?>">
        <?php if ($isEdit): ?>
            <p class="cv-muted">Slug tetap: <?= esc($movie['slug'] ?? '') ?></p>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <label class="cv-label" for="manager_id">Pemilik (Manajer)</label>
        <select class="cv-input" id="manager_id" name="manager_id" required>
            <option value="">— Pilih manajer aktif —</option>
            <?php foreach ($managers as $manager): ?>
                <option value="<?= esc($manager['id']) ?>" <?= ((int) (old('manager_id') ?? ($movie['manager_id'] ?? 0)) === (int) $manager['id']) ? 'selected' : '' ?>><?= esc($manager['name']) ?> (<?= esc($manager['email']) ?>)</option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>

        <label class="cv-label" for="genre_id">Genre</label>
        <select class="cv-input" id="genre_id" name="genre_id" required>
            <option value="">— Pilih genre —</option>
            <?php foreach ($genres as $genre): ?>
                <option value="<?= esc($genre['id']) ?>" <?= ((int) (old('genre_id') ?? ($movie['genre_id'] ?? 0)) === (int) $genre['id']) ? 'selected' : '' ?>><?= esc($genre['genre_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="cv-label" for="synopsis">Sinopsis</label>
        <textarea class="cv-input" id="synopsis" name="synopsis" rows="4"><?= esc(old('synopsis') ?? ($movie['synopsis'] ?? '')) ?></textarea>

        <label class="cv-label" for="duration_minutes">Durasi (menit)</label>
        <input class="cv-input" id="duration_minutes" name="duration_minutes" type="number" min="1" required value="<?= esc((string) (old('duration_minutes') ?? ($movie['duration_minutes'] ?? ''))) ?>">

        <label class="cv-label" for="age_rating">Rating Usia</label>
        <select class="cv-input" id="age_rating" name="age_rating">
            <?php foreach ($ratings as $rating): ?>
                <option value="<?= esc($rating) ?>" <?= ((string) (old('age_rating') ?? ($movie['age_rating'] ?? '')) === $rating) ? 'selected' : '' ?>><?= esc($rating) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="cv-label" for="director">Sutradara</label>
        <input class="cv-input" id="director" name="director" value="<?= esc(old('director') ?? ($movie['director'] ?? '')) ?>">

        <label class="cv-label" for="release_date">Tanggal Rilis</label>
        <input class="cv-input" id="release_date" name="release_date" type="date" value="<?= esc(old('release_date') ?? ($movie['release_date'] ?? '')) ?>">

        <label class="cv-label" for="status">Status</label>
        <select class="cv-input" id="status" name="status">
            <?php foreach ($statuses as $status): ?>
                <option value="<?= esc($status) ?>" <?= ((string) (old('status') ?? ($movie['status'] ?? 'coming_soon')) === $status) ? 'selected' : '' ?>><?= esc($status) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="cv-label" for="poster">Poster (jpg/jpeg/png/webp, maks 2 MB<?= $isEdit ? ', kosongkan bila tetap' : '' ?>)</label>
        <input class="cv-input" id="poster" name="poster" type="file" accept=".jpg,.jpeg,.png,.webp">
        <?php if ($isEdit && ! empty($movie['poster'])): ?>
            <p><img class="cv-poster" src="<?= route_to('movie_poster', $movie['slug']) ?>" alt="Poster saat ini"></p>
        <?php endif; ?>

        <p style="margin-top:18px">
            <button class="cv-btn" type="submit">Simpan</button>
            <a class="cv-btn secondary" href="<?= route_to('admin_movies') ?>">Batal</a>
        </p>
    </form>
</div>
<?= $this->endSection() ?>
