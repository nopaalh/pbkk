<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$fmt       = static fn ($n) => 'Rp' . number_format((int) $n, 0, ',', '.');
$startHHMM = substr((string) ($showtime['start_time'] ?? ''), 0, 5);
?>

<div class="cv-breadcrumb-row">
    <nav class="cv-breadcrumb" aria-label="Breadcrumb">
        <a href="<?= route_to('movies') ?>">Movies</a>
        <span>›</span>
        <a href="<?= route_to('movie_detail', $movie['slug']) ?>"><?= esc($movie['title']) ?></a>
        <span>›</span>
        <strong>Pilih Kursi</strong>
    </nav>
    <span class="cv-badge">⏱ Kursi ditahan 15 menit</span>
</div>

<form method="post" action="<?= route_to('customer_bookings.store') ?>" id="cv-reserve-form">
    <?= csrf_field() ?>
    <input type="hidden" name="showtime_id" value="<?= esc((string) $showtime['id']) ?>">

    <div class="cv-seat-layout">
        <!-- Left: Pure Black #000000 Cinema Stage -->
        <div class="cv-seat-stage">
            <div class="cv-stage-head">
                <h1 class="cv-stage-title">
                    <?= esc($studio['studio_name'] ?? 'Studio') ?>
                    <?php if (! empty($studio['studio_type'])): ?> · <?= esc($studio['studio_type']) ?><?php endif; ?>
                    — <?= esc($startHHMM) ?>
                </h1>
                <p class="cv-stage-sub">
                    <?= esc($showtime['show_date']) ?> · <?= esc($studio['branch_name'] ?? '') ?> ·
                    Harga dasar <?= $fmt($showtime['base_price']) ?> · Maks <?= esc((string) $showtime['max_seats_per_order']) ?> kursi
                </p>
            </div>

            <div class="cv-screen-wrap" aria-hidden="true">
                <svg class="cv-screen-arc" viewBox="0 0 460 44" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="cvScreenGrad" x1="0" y1="0" x2="460" y2="0" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#8e8e93" stop-opacity="0.35"/>
                            <stop offset="50%" stop-color="#ffffff" stop-opacity="0.98"/>
                            <stop offset="100%" stop-color="#8e8e93" stop-opacity="0.35"/>
                        </linearGradient>
                        <linearGradient id="cvScreenGlow" x1="230" y1="8" x2="230" y2="44" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#ffffff" stop-opacity="0.22"/>
                            <stop offset="100%" stop-color="#ffffff" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                    <path d="M24 26 Q230 2 436 26 L422 42 Q230 22 38 42 Z" fill="url(#cvScreenGlow)"/>
                    <path d="M20 26 Q230 0 440 26" stroke="url(#cvScreenGrad)" stroke-width="5" stroke-linecap="round"/>
                </svg>
                <div class="cv-screen-caption">LAYAR · SCREEN</div>
            </div>

            <div class="cv-seatmap-live" id="cv-seatmap"
                 data-max-seats="<?= esc((string) $showtime['max_seats_per_order']) ?>"
                 data-base-price="<?= esc((string) (int) $showtime['base_price']) ?>"
                 data-fee-per-seat="4000">
                <?php foreach ($rows as $rowLabel => $seatsInRow): ?>
                    <?php $aisleAfter = count($seatsInRow) >= 6 ? intdiv(count($seatsInRow), 2) : 0; ?>
                    <div class="cv-seat-row" role="row" aria-label="Baris <?= esc($rowLabel) ?>">
                        <span class="cv-seat-row-label" aria-hidden="true"><?= esc($rowLabel) ?></span>
                        <?php foreach ($seatsInRow as $idx => $seat): ?>
                            <?php if ($aisleAfter > 0 && $idx === $aisleAfter): ?>
                                <span class="cv-seat-aisle" aria-hidden="true"></span>
                            <?php endif; ?>
                            <?php $taken = ! $seat['is_available']; ?>
                            <?php $stateText = $taken ? ($seat['availability'] === 'Sold' ? 'terjual' : 'terambil') : 'tersedia'; ?>
                            <label class="cv-seat-choice tier-<?= esc(strtolower(str_replace(' ', '-', (string) $seat['seat_tier']))) ?><?= $taken ? ' is-taken' : '' ?>"
                                   title="<?= esc($seat['seat_code']) ?> · <?= esc($seat['seat_tier']) ?> · <?= $fmt($seat['unit_price_preview']) ?> · <?= $stateText ?>">
                                <input type="checkbox" name="seats[]" value="<?= esc((string) $seat['id']) ?>"
                                       data-seat-code="<?= esc($seat['seat_code']) ?>"
                                       data-seat-tier="<?= esc($seat['seat_tier']) ?>"
                                       data-unit-price="<?= esc((string) (int) $seat['unit_price_preview']) ?>"
                                       <?= $taken ? 'disabled' : '' ?>
                                       aria-label="Kursi <?= esc($seat['seat_code']) ?> <?= $stateText ?>, <?= esc($seat['seat_tier']) ?>, <?= $fmt($seat['unit_price_preview']) ?>">
                                <span class="cv-seat-code"><?= esc($seat['seat_code']) ?></span>
                                <span class="cv-seat-mark" aria-hidden="true"><?= $taken ? '×' : '' ?></span>
                                <span class="cv-sr-only"><?= $stateText ?></span>
                            </label>
                        <?php endforeach; ?>
                        <span class="cv-seat-row-label" aria-hidden="true"><?= esc($rowLabel) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <ul class="cv-seat-legend-bar" aria-label="Keterangan kursi">
                <li><span class="cv-legend-box is-available" aria-hidden="true"></span> Tersedia</li>
                <li><span class="cv-legend-box is-selected" aria-hidden="true">✓</span> Dipilih</li>
                <li><span class="cv-legend-box is-taken" aria-hidden="true">×</span> Terambil / Terjual</li>
                <li><span class="cv-legend-box is-vip" aria-hidden="true"></span> Sweetbox (+15rb) / VIP (+25rb)</li>
            </ul>
        </div>

        <!-- Right: Sticky #f5f5f7 Booking Summary Card -->
        <aside class="cv-summary-card cv-price-card" aria-live="polite">
            <div class="cv-summary-movie">
                <div class="cv-summary-thumb">
                    <?php if (! empty($movie['poster'])): ?>
                        <img src="<?= route_to('movie_poster', $movie['slug']) ?>" alt="Poster <?= esc($movie['title']) ?>">
                    <?php else: ?>
                        <div class="cv-poster-art" style="padding:8px">
                            <span class="cv-poster-art-title" style="font-size:10px"><?= esc($movie['title']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div>
                    <h2><?= esc($movie['title']) ?></h2>
                    <div style="margin-bottom:4px">
                        <span class="cv-badge"><?= esc($studio['studio_name'] ?? 'Studio') ?></span>
                    </div>
                    <div class="cv-muted" style="font-size:12.5px">
                        <?= esc($showtime['show_date']) ?> · <?= esc($startHHMM) ?>
                        <?php if (! empty($studio['studio_type'])): ?> · <?= esc($studio['studio_type']) ?><?php endif; ?>
                    </div>
                </div>
            </div>

            <div style="font-size:12.5px;font-weight:600;color:var(--cv-muted)">Kursi Dipilih</div>
            <div class="cv-seat-chips" id="cv-selected-codes">belum ada</div>

            <table class="cv-table cv-price-table">
                <tbody>
                    <tr><td id="cv-seat-count-label">Subtotal kursi</td><td id="cv-subtotal">Rp0</td></tr>
                    <tr><td>Biaya layanan (Rp4.000 × kursi)</td><td id="cv-fee">Rp0</td></tr>
                    <tr><td>Diskon</td><td>Rp0</td></tr>
                    <tr class="cv-price-total-row"><th>Total</th><th id="cv-total">Rp0</th></tr>
                </tbody>
            </table>

            <p class="cv-muted" id="cv-price-warning" role="alert" style="font-size:12.5px;margin:12px 0"></p>

            <?php if ($role === 'customer'): ?>
                <button class="cv-btn full" type="submit" id="cv-reserve-submit" disabled>Reservasi Kursi</button>
                <p class="cv-muted" style="font-size:12px;margin:10px 0 0">Reservasi menahan kursi 15 menit. Harga akhir selalu dihitung ulang di server.</p>
            <?php elseif ($role === ''): ?>
                <a class="cv-btn full" href="<?= route_to('login') ?>">Login untuk Reservasi</a>
                <p class="cv-muted" style="font-size:12px;margin:10px 0 0">Anda dapat mencoba memilih kursi, namun reservasi memerlukan akun pelanggan.</p>
            <?php else: ?>
                <p class="cv-muted" style="font-size:12.5px;margin:0">Akun dengan peran ini hanya dapat melihat peta kursi (reservasi khusus pelanggan).</p>
            <?php endif; ?>
        </aside>
    </div>
</form>
<?= $this->endSection() ?>
