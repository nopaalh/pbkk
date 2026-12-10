<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1 class="cv-page-title">Studios &amp; IMAX</h1>
<p class="cv-muted" style="margin:-6px 0 24px">Daftar studio aktif CineVault beserta kapasitas dan tata letak kursi.</p>

<?php if ($studios === []): ?>
    <div class="cv-card"><p class="cv-muted" style="margin:0">Belum ada studio aktif.</p></div>
<?php else: ?>
    <div class="cv-movie-grid">
        <?php foreach ($studios as $studio): ?>
            <?php $capacity = ((int) ($studio['rows_count'] ?? 0)) * ((int) ($studio['cols_count'] ?? 0)); ?>
            <article class="cv-card" style="margin-bottom:0;display:flex;flex-direction:column;gap:10px">
                <div class="cv-movie-badges">
                    <span class="cv-badge"><?= esc($studio['studio_type'] ?? 'Regular') ?></span>
                    <span class="cv-badge is-green">Active</span>
                </div>
                <h2 style="margin:0;font-size:20px"><?= esc($studio['studio_name'] ?? '') ?></h2>
                <p class="cv-muted" style="margin:0"><?= esc($studio['branch_name'] ?? '') ?></p>
                <div style="margin-top:auto;padding-top:10px;border-top:1px solid var(--cv-line);display:flex;justify-content:space-between;font-size:13px">
                    <span class="cv-muted">Layout Grid</span>
                    <strong class="cv-mono"><?= esc(($studio['rows_count'] ?? '') . ' × ' . ($studio['cols_count'] ?? '')) ?> (<?= $capacity ?> kursi)</strong>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
