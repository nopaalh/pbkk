<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$activeGenre  = (int) ($filters['genre_id'] ?? 0);
$activeStatus = (string) ($filters['status'] ?? '');
$activeRating = (string) ($filters['age_rating'] ?? '');
$activeQ      = (string) ($filters['q'] ?? '');

$formatDuration = static function ($mins): string {
    $m = (int) $mins;
    if ($m <= 0) {
        return '-';
    }
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $h > 0 ? ($h . 'h ' . $r . 'm') : ($m . ' menit');
};
?>

<h1 class="cv-page-title">
    <?= $activeStatus === 'coming_soon' ? 'Coming Soon' : ($activeStatus === 'now_showing' ? 'Now Showing at CineVault' : 'Katalog Film') ?>
</h1>

<div class="cv-filter-bar">
    <div class="cv-pill-tabs" role="navigation" aria-label="Filter genre">
        <a class="cv-pill-tab <?= $activeGenre === 0 ? 'is-active' : '' ?>" href="<?= route_to('movies') . ($activeStatus !== '' ? '?status=' . urlencode($activeStatus) : '') ?>">All</a>
        <?php foreach ($genres as $genre): ?>
            <?php $gid = (int) $genre['id']; ?>
            <a class="cv-pill-tab <?= $activeGenre === $gid ? 'is-active' : '' ?>"
               href="<?= route_to('movies') ?>?genre=<?= $gid ?><?= $activeStatus !== '' ? '&status=' . urlencode($activeStatus) : '' ?>">
                <?= esc($genre['genre_name']) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?= route_to('movies') ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <?php if ($activeGenre > 0): ?><input type="hidden" name="genre" value="<?= $activeGenre ?>"><?php endif; ?>
        <input class="cv-input" style="width:190px;padding:7px 12px;font-size:13px" type="search" name="q" placeholder="Cari judul / sutradara" value="<?= esc($activeQ) ?>">
        <select class="cv-rating-select" name="rating" aria-label="Filter rating usia">
            <option value="">Rating</option>
            <?php foreach ($ageRatings as $rating): ?>
                <option value="<?= esc($rating) ?>" <?= $activeRating === $rating ? 'selected' : '' ?>><?= esc($rating) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="cv-rating-select" name="status" aria-label="Filter status">
            <option value="">Semua Status</option>
            <option value="now_showing" <?= $activeStatus === 'now_showing' ? 'selected' : '' ?>>Now Showing</option>
            <option value="coming_soon" <?= $activeStatus === 'coming_soon' ? 'selected' : '' ?>>Coming Soon</option>
        </select>
        <button class="cv-btn small" type="submit">Tampilkan</button>
    </form>
</div>

<?php if ($movies === []): ?>
    <div class="cv-card">
        <p class="cv-muted" style="margin:0">Belum ada film yang cocok dengan kata kunci dan filter di atas.</p>
    </div>
<?php else: ?>
    <div class="cv-movie-grid">
        <?php foreach ($movies as $movie): ?>
            <?php
            $mid       = (int) ($movie['id'] ?? 0);
            $showtimes = ($showtimesByMovie ?? [])[$mid] ?? [];
            $firstSt   = $showtimes[0] ?? null;
            $ctaUrl    = $firstSt !== null ? route_to('showtime_seats', $firstSt['id']) : route_to('movie_detail', $movie['slug']);
            ?>
            <article class="cv-movie-card">
                <a class="cv-poster-frame" href="<?= route_to('movie_detail', $movie['slug']) ?>">
                    <?php if (! empty($movie['poster'])): ?>
                        <img src="<?= route_to('movie_poster', $movie['slug']) ?>" alt="Poster <?= esc($movie['title']) ?>">
                    <?php else: ?>
                        <div class="cv-poster-art">
                            <span class="cv-poster-art-kicker"><?= esc($movie['genre_name'] ?? 'CineVault') ?></span>
                            <span class="cv-poster-art-title"><?= esc($movie['title']) ?></span>
                        </div>
                    <?php endif; ?>
                </a>

                <div class="cv-movie-badges">
                    <span class="cv-badge"><?= esc($movie['status'] === 'now_showing' ? 'Now Showing' : 'Coming Soon') ?></span>
                    <?php if (! empty($movie['age_rating'])): ?>
                        <span class="cv-badge"><?= esc($movie['age_rating']) ?></span>
                    <?php endif; ?>
                </div>

                <h2 class="cv-movie-title">
                    <a href="<?= route_to('movie_detail', $movie['slug']) ?>"><?= esc($movie['title']) ?></a>
                </h2>
                <p class="cv-movie-meta">
                    <?= esc($movie['genre_name'] ?? '-') ?> · <?= esc($formatDuration($movie['duration_minutes'] ?? 0)) ?>
                    <?php if (! empty($movie['director'])): ?> · <?= esc($movie['director']) ?><?php endif; ?>
                </p>

                <?php if ($showtimes !== []): ?>
                    <div class="cv-time-chips">
                        <?php foreach (array_slice($showtimes, 0, 4) as $st): ?>
                            <a class="cv-time-chip" href="<?= route_to('showtime_seats', $st['id']) ?>">
                                <?= esc(substr((string) ($st['start_time'] ?? ''), 0, 5)) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="cv-movie-card-foot">
                    <a class="cv-btn full" href="<?= $ctaUrl ?>"><?= $firstSt !== null ? 'Book Seats' : 'Lihat Detail' ?></a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
