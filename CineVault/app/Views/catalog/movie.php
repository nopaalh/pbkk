<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-breadcrumb-row">
    <nav class="cv-breadcrumb" aria-label="Breadcrumb">
        <a href="<?= route_to('movies') ?>">Movies</a>
        <span>›</span>
        <strong><?= esc($movie['title']) ?></strong>
    </nav>
</div>

<div class="cv-card">
    <div class="cv-detail-hero">
        <div class="cv-poster-tall">
            <?php if (! empty($movie['poster'])): ?>
                <img src="<?= route_to('movie_poster', $movie['slug']) ?>" alt="Poster <?= esc($movie['title']) ?>">
            <?php else: ?>
                <div class="cv-poster-art" style="padding:24px">
                    <span class="cv-poster-art-kicker"><?= esc($movie['genre_name'] ?? 'CineVault') ?></span>
                    <span class="cv-poster-art-title" style="font-size:22px"><?= esc($movie['title']) ?></span>
                </div>
            <?php endif; ?>
        </div>
        <div>
            <div class="cv-movie-badges" style="margin-bottom:12px">
                <span class="cv-badge"><?= esc($movie['status'] === 'now_showing' ? 'Now Showing' : 'Coming Soon') ?></span>
                <?php if (! empty($movie['age_rating'])): ?><span class="cv-badge"><?= esc($movie['age_rating']) ?></span><?php endif; ?>
                <?php if (! empty($movie['genre_name'])): ?><span class="cv-badge is-blue"><?= esc($movie['genre_name']) ?></span><?php endif; ?>
            </div>
            <h1 style="margin:0 0 10px;font-size:32px"><?= esc($movie['title']) ?></h1>
            <p class="cv-muted" style="margin:0 0 18px">
                Durasi <?= esc((string) ($movie['duration_minutes'] ?? '')) ?> menit
                <?php if (! empty($movie['director'])): ?> · Sutradara <?= esc($movie['director']) ?><?php endif; ?>
                <?php if (! empty($movie['release_date'])): ?> · Rilis <?= esc($movie['release_date']) ?><?php endif; ?>
            </p>
            <?php if (! empty($movie['synopsis'])): ?>
                <p style="margin:0;max-width:65ch;line-height:1.65"><?= nl2br(esc($movie['synopsis'])) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="cv-table-card">
    <h2>Jadwal Tayang Berikutnya</h2>
    <?php if ($showtimes === []): ?>
        <p class="cv-muted" style="margin:0">Belum ada jadwal aktif yang akan datang untuk film ini.</p>
    <?php else: ?>
        <div class="cv-table-wrap">
            <table class="cv-table">
                <thead>
                    <tr><th>Tanggal</th><th>Jam Tayang</th><th>Studio</th><th>Cabang</th><th>Harga Dasar</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($showtimes as $showtime): ?>
                    <tr>
                        <td class="cv-mono"><?= esc($showtime['show_date'] ?? '') ?></td>
                        <td class="cv-mono"><strong><?= esc(substr((string) ($showtime['start_time'] ?? ''), 0, 5)) ?></strong> – <?= esc(substr((string) ($showtime['end_time'] ?? ''), 0, 5)) ?></td>
                        <td><strong><?= esc($showtime['studio_name'] ?? '') ?></strong></td>
                        <td class="cv-muted"><?= esc($showtime['branch_name'] ?? '') ?></td>
                        <td>Rp<?= number_format((int) ($showtime['base_price'] ?? 0), 0, ',', '.') ?></td>
                        <td style="text-align:right">
                            <a class="cv-btn small" href="<?= route_to('showtime_seats', $showtime['id']) ?>">Pilih Kursi</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
