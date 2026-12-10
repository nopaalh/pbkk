<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Verifikasi Pembayaran</h1>
    <p class="cv-muted">Pembayaran Pending yang dibuat pelanggan dari UI. Verifikasi manual memakai jalur finalisasi yang sama dengan simulasi dan webhook: jumlah harus sama dengan total booking, booking harus masih Pending hidup, dan tiket terbit atomik.</p>
</div>

<div class="cv-card">
    <h2>Menunggu Verifikasi</h2>
    <?php if (($pending ?? []) === []): ?>
        <p class="cv-muted">Tidak ada pembayaran Pending.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>Referensi</th><th>Booking</th><th>Pelanggan</th><th>Film · Jadwal</th><th>Metode</th><th>Jumlah</th><th>Dibuat</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($pending as $payment): ?>
            <tr>
                <td><strong><?= esc($payment['payment_reference']) ?></strong></td>
                <td><?= esc($payment['booking_code'] ?? '-') ?></td>
                <td><?= esc($payment['customer_name'] ?? '-') ?></td>
                <td><?= esc($payment['movie_title'] ?? '-') ?><br><span class="cv-muted"><?= esc($payment['show_date'] ?? '') ?> <?= esc(substr((string) ($payment['start_time'] ?? ''), 0, 5)) ?> · <?= esc($payment['studio_name'] ?? '') ?></span></td>
                <td><?= esc($payment['payment_method']) ?></td>
                <td>Rp<?= number_format((int) $payment['amount'], 0, ',', '.') ?></td>
                <td><?= esc($payment['created_at'] ?? '') ?></td>
                <td>
                    <form method="post" action="<?= route_to('admin_payments.verify', $payment['id']) ?>">
                        <?= csrf_field() ?>
                        <button class="cv-btn small" type="submit">Verifikasi Manual</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<div class="cv-card">
    <h2>Perlu Ditinjau</h2>
    <p class="cv-muted">Pembayaran terkonfirmasi yang datang setelah booking kedaluwarsa/dibatalkan atau sudah terbayar lewat pembayaran lain. Status ini bukan pendapatan dan tidak menerbitkan tiket.</p>
    <?php if (($review ?? []) === []): ?>
        <p class="cv-muted">Tidak ada pembayaran yang perlu ditinjau.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>Referensi</th><th>Booking</th><th>Pelanggan</th><th>Metode</th><th>Jumlah</th><th>Diterima (Review)</th></tr></thead>
        <tbody>
        <?php foreach ($review as $payment): ?>
            <tr>
                <td><strong><?= esc($payment['payment_reference']) ?></strong></td>
                <td><?= esc($payment['booking_code'] ?? '-') ?></td>
                <td><?= esc($payment['customer_name'] ?? '-') ?></td>
                <td><?= esc($payment['payment_method']) ?></td>
                <td>Rp<?= number_format((int) $payment['amount'], 0, ',', '.') ?></td>
                <td><?= esc($payment['paid_at'] ?? $payment['created_at'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
