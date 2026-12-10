<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1 class="cv-page-title">E-Tiket Saya</h1>
<p class="cv-muted" style="margin:-6px 0 22px">Seluruh e-tiket QR yang terbit otomatis setelah pembayaran booking terkonfirmasi.</p>

<?php if (($tickets ?? []) === []): ?>
    <div class="cv-card">
        <p class="cv-muted" style="margin:0 0 14px">Belum ada e-tiket. Tiket terbit otomatis setelah pembayaran booking terkonfirmasi.</p>
        <a class="cv-btn small" href="<?= route_to('movies') ?>">Jelajahi Film</a>
    </div>
<?php else: ?>
    <div class="cv-table-card">
        <div class="cv-table-wrap">
            <table class="cv-table">
                <thead><tr><th>Kode Tiket</th><th>Film</th><th>Tayangan</th><th>Kursi</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($tickets as $ticket): ?>
                    <?php $st = (string) ($ticket['status'] ?? ''); ?>
                    <tr>
                        <td class="cv-mono"><strong><?= esc($ticket['ticket_code']) ?></strong></td>
                        <td><strong><?= esc($ticket['movie_title'] ?? '-') ?></strong></td>
                        <td>
                            <span class="cv-mono"><?= esc($ticket['show_date'] ?? '') ?> <?= esc(substr((string) ($ticket['start_time'] ?? ''), 0, 5)) ?></span>
                            <br><span class="cv-muted" style="font-size:12px"><?= esc($ticket['studio_name'] ?? '') ?></span>
                        </td>
                        <td><span class="cv-seat-chip"><?= esc($ticket['seat_code']) ?></span></td>
                        <td><span class="cv-badge <?= $st === 'Valid' ? 'is-valid' : ($st === 'Used' ? 'is-muted' : 'is-danger') ?>"><?= esc($st) ?></span></td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <a class="cv-btn small" href="<?= route_to('customer_ticket_detail', $ticket['ticket_code']) ?>">Detail &amp; QR</a>
                                <a class="cv-btn secondary small" href="<?= route_to('customer_ticket_pdf', $ticket['ticket_code']) ?>">Unduh PDF</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
