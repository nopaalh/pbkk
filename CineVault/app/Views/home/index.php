<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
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

<h1 class="cv-page-title">Now Showing at CineVault</h1>

<div class="cv-filter-bar">
    <div class="cv-pill-tabs" role="navigation" aria-label="Filter genre">
        <a class="cv-pill-tab is-active" href="<?= route_to('movies') ?>">All</a>
        <?php foreach (array_slice($genres ?? [], 0, 7) as $genre): ?>
            <a class="cv-pill-tab" href="<?= route_to('movies') ?>?genre=<?= esc((string) $genre['id']) ?>"><?= esc($genre['genre_name']) ?></a>
        <?php endforeach; ?>
    </div>
    <form method="get" action="<?= route_to('movies') ?>" style="display:flex;gap:8px;align-items:center">
        <label class="cv-sr-only" for="home-rating">Filter rating usia</label>
        <select class="cv-rating-select" id="home-rating" name="rating" onchange="this.form.submit()">
            <option value="">Rating</option>
            <?php foreach (($ageRatings ?? []) as $rating): ?>
                <option value="<?= esc($rating) ?>"><?= esc($rating) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if (($nowShowing ?? []) === []): ?>
    <div class="cv-card">
        <p class="cv-muted" style="margin:0">Belum ada film yang sedang tayang saat ini.</p>
    </div>
<?php else: ?>
    <div class="cv-movie-grid">
        <?php foreach ($nowShowing as $movie): ?>
            <?php
            $mid       = (int) ($movie['id'] ?? 0);
            $showtimes = ($showtimesByMovie ?? [])[$mid] ?? [];
            $firstSt   = $showtimes[0] ?? null;
            $ctaUrl    = $firstSt !== null ? route_to('showtime_seats', $firstSt['id']) : route_to('movie_detail', $movie['slug']);
            ?>
            <article class="cv-movie-card">
                <a class="cv-poster-frame" href="<?= route_to('movie_detail', $movie['slug']) ?>" aria-label="<?= esc($movie['title']) ?>">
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
                    <span class="cv-badge"><?= esc($firstSt['studio_name'] ?? 'Now Showing') ?></span>
                    <?php if (! empty($movie['age_rating'])): ?>
                        <span class="cv-badge"><?= esc($movie['age_rating']) ?></span>
                    <?php endif; ?>
                </div>

                <h2 class="cv-movie-title">
                    <a href="<?= route_to('movie_detail', $movie['slug']) ?>"><?= esc($movie['title']) ?></a>
                </h2>
                <p class="cv-movie-meta">
                    <?= esc($movie['genre_name'] ?? '-') ?> · <?= esc($formatDuration($movie['duration_minutes'] ?? 0)) ?>
                    <?php if (! empty($movie['duration_minutes'])): ?>
                        <span class="cv-sr-only"><?= esc((string) $movie['duration_minutes']) ?> menit</span>
                    <?php endif; ?>
                </p>

                <?php if ($showtimes !== []): ?>
                    <div class="cv-time-chips">
                        <?php foreach (array_slice($showtimes, 0, 4) as $st): ?>
                            <a class="cv-time-chip" href="<?= route_to('showtime_seats', $st['id']) ?>" title="<?= esc($st['show_date'] . ' · ' . ($st['studio_name'] ?? '')) ?>">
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

<div class="cv-section-head">
    <h2>Coming Soon</h2>
    <div style="display:flex;gap:8px">
        <a class="cv-btn secondary small" href="<?= route_to('movies') ?>">Lihat Semua Film</a>
        <a class="cv-btn secondary small" href="<?= route_to('public_studios') ?>">Lihat Studio</a>
    </div>
</div>

<?php if (($comingSoon ?? []) === []): ?>
    <div class="cv-card">
        <p class="cv-muted" style="margin:0">Belum ada film yang akan datang.</p>
    </div>
<?php else: ?>
    <div class="cv-movie-grid">
        <?php foreach ($comingSoon as $movie): ?>
            <article class="cv-movie-card">
                <a class="cv-poster-frame" href="<?= route_to('movie_detail', $movie['slug']) ?>">
                    <?php if (! empty($movie['poster'])): ?>
                        <img src="<?= route_to('movie_poster', $movie['slug']) ?>" alt="Poster <?= esc($movie['title']) ?>">
                    <?php else: ?>
                        <div class="cv-poster-art">
                            <span class="cv-poster-art-kicker">Coming Soon</span>
                            <span class="cv-poster-art-title"><?= esc($movie['title']) ?></span>
                        </div>
                    <?php endif; ?>
                </a>
                <div class="cv-movie-badges">
                    <span class="cv-badge">Coming Soon</span>
                    <?php if (! empty($movie['age_rating'])): ?>
                        <span class="cv-badge"><?= esc($movie['age_rating']) ?></span>
                    <?php endif; ?>
                </div>
                <h3 class="cv-movie-title">
                    <a href="<?= route_to('movie_detail', $movie['slug']) ?>"><?= esc($movie['title']) ?></a>
                </h3>
                <p class="cv-movie-meta"><?= esc($movie['genre_name'] ?? '-') ?> · <?= esc($formatDuration($movie['duration_minutes'] ?? 0)) ?></p>
                <div class="cv-movie-card-foot">
                    <a class="cv-btn secondary full" href="<?= route_to('movie_detail', $movie['slug']) ?>">Lihat Detail</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
