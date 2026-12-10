<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1><?= esc($title) ?></h1>
    <?php $isEdit = $showtime !== null; ?>
    <form method="post" action="<?= $isEdit ? route_to('admin_showtimes.update', $showtime['id']) : route_to('admin_showtimes.store') ?>">
        <?= csrf_field() ?>
        <label class="cv-label" for="movie_id">Film</label>
        <select class="cv-input" id="movie_id" name="movie_id" required>
            <option value="">— Pilih film —</option>
            <?php foreach ($movies as $movie): ?>
                <option value="<?= esc($movie['id']) ?>" <?= ((int) (old('movie_id') ?? ($showtime['movie_id'] ?? 0)) === (int) $movie['id']) ? 'selected' : '' ?>><?= esc($movie['title']) ?> (<?= esc((string) ($movie['duration_minutes'] ?? '')) ?> mnt)</option>
            <?php endforeach; ?>
        </select>

        <label class="cv-label" for="studio_id">Studio</label>
        <select class="cv-input" id="studio_id" name="studio_id" required>
            <option value="">— Pilih studio —</option>
            <?php foreach ($studios as $studio): ?>
                <option value="<?= esc($studio['id']) ?>" <?= ((int) (old('studio_id') ?? ($showtime['studio_id'] ?? 0)) === (int) $studio['id']) ? 'selected' : '' ?>><?= esc($studio['studio_name']) ?> — <?= esc($studio['branch_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="cv-label" for="show_date">Tanggal Tayang</label>
        <input class="cv-input" id="show_date" name="show_date" type="date" required value="<?= esc(old('show_date') ?? ($showtime['show_date'] ?? '')) ?>">

        <label class="cv-label" for="start_time">Jam Mulai</label>
        <input class="cv-input" id="start_time" name="start_time" type="time" required value="<?= esc(substr((string) (old('start_time') ?? ($showtime['start_time'] ?? '')), 0, 5)) ?>">
        <p class="cv-muted">Jam selesai dihitung server dari durasi film + 15 menit jeda bersih, dan boleh melewati tengah malam.</p>

        <label class="cv-label" for="base_price">Harga Dasar (Rp)</label>
        <input class="cv-input" id="base_price" name="base_price" type="number" min="0" value="<?= esc((string) (old('base_price') ?? ($showtime['base_price'] ?? ''))) ?>">

        <label class="cv-label" for="max_seats_per_order">Maksimal Kursi per Pesanan (kosong = 6)</label>
        <input class="cv-input" id="max_seats_per_order" name="max_seats_per_order" type="number" min="1" placeholder="6" value="<?= esc((string) (old('max_seats_per_order') ?? ($showtime['max_seats_per_order'] ?? ''))) ?>">

        <label class="cv-label" for="status">Status</label>
        <select class="cv-input" id="status" name="status">
            <?php foreach ($statuses as $status): ?>
                <option value="<?= esc($status) ?>" <?= ((string) (old('status') ?? ($showtime['status'] ?? 'scheduled')) === $status) ? 'selected' : '' ?>><?= esc($status) ?></option>
            <?php endforeach; ?>
        </select>

        <p style="margin-top:18px">
            <button class="cv-btn" type="submit">Simpan</button>
            <a class="cv-btn secondary" href="<?= route_to('admin_showtimes') ?>">Batal</a>
        </p>
    </form>
</div>
<?= $this->endSection() ?>
