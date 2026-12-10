<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$status      = (string) ($ticket['status'] ?? '');
$statusClass = $status === 'Valid' ? 'is-valid' : ($status === 'Used' ? 'is-muted' : 'is-danger');
?>

<div class="cv-breadcrumb-row">
    <nav class="cv-breadcrumb" aria-label="Breadcrumb">
        <a href="<?= route_to('customer_tickets') ?>">E-Tiket Saya</a>
        <span>›</span>
        <strong><?= esc($ticket['ticket_code']) ?></strong>
    </nav>
</div>

<div class="cv-ticket-layout">
    <!-- Pure Black #000000 Digital E-Ticket Boarding Pass -->
    <div class="cv-ticket-pass cv-ticket-qr-card">
        <div style="font-size:13px;font-weight:600;color:#a1a1a6;margin-bottom:4px">CineVault E-Ticket</div>
        <div class="cv-qr-box"><?= $qrSvg ?></div>
        <div style="margin:6px 0 12px">
            <span class="cv-badge <?= $statusClass ?>"><?= esc($status) ?></span>
        </div>
        <div style="font-size:22px;font-weight:700;letter-spacing:-0.02em;color:#ffffff">
            <?= esc($ticket['seat_code']) ?> · <?= esc($ticket['studio_name'] ?? 'Studio') ?>
        </div>
        <div style="font-size:14px;color:#d6d6da;margin-top:4px"><?= esc($ticket['movie_title'] ?? '-') ?></div>
        <div style="font-size:12.5px;color:#8e8e93;margin-top:4px">
            <?= esc($ticket['show_date'] ?? '') ?> · <?= esc(substr((string) ($ticket['start_time'] ?? ''), 0, 5)) ?>
        </div>
        <div class="cv-mono" style="font-size:11.5px;color:#8e8e93;margin-top:14px;padding-top:14px;border-top:1px solid #2c2c2e">
            <?= esc($ticket['ticket_code']) ?>
        </div>
        <div style="margin-top:16px">
            <a class="cv-btn full" href="<?= route_to('customer_ticket_pdf', $ticket['ticket_code']) ?>">Unduh PDF</a>
        </div>
    </div>

    <!-- Clean Ticket Details Card -->
    <div class="cv-table-card" style="margin-bottom:0">
        <h2>Detail E-Tiket</h2>
        <p class="cv-muted" style="margin:-6px 0 16px;font-size:13.5px">
            Tunjukkan QR Code di samping kepada usher di pintu studio. Kode tiket dan token juga dapat diinput manual bila kamera tidak tersedia.
        </p>
        <table class="cv-table">
            <tbody>
                <tr><th>Film</th><td><strong><?= esc($ticket['movie_title'] ?? '-') ?></strong></td></tr>
                <tr><th>Jadwal</th><td class="cv-mono"><?= esc($ticket['show_date'] ?? '') ?> · <?= esc(substr((string) ($ticket['start_time'] ?? ''), 0, 5)) ?> – <?= esc(substr((string) ($ticket['end_time'] ?? ''), 0, 5)) ?></td></tr>
                <tr><th>Studio</th><td><?= esc($ticket['studio_name'] ?? '') ?> · <?= esc($ticket['branch_name'] ?? '') ?></td></tr>
                <tr><th>Kursi</th><td><span class="cv-seat-chip"><?= esc($ticket['seat_code']) ?></span></td></tr>
                <tr><th>Booking</th><td class="cv-mono"><?= esc($ticket['booking_code'] ?? '-') ?></td></tr>
                <tr><th>Atas Nama</th><td><?= esc($ticket['attendee_name'] ?? '') ?> (<?= esc($ticket['attendee_email'] ?? '') ?>)</td></tr>
                <tr><th>Kode Tiket</th><td><code><?= esc($ticket['ticket_code']) ?></code></td></tr>
                <tr><th>Token QR</th><td class="cv-wrap"><code style="word-break:break-all"><?= esc($ticket['qr_token']) ?></code></td></tr>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
