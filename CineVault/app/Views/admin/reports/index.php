<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$rp       = static fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
$pct      = static fn ($r) => number_format((float) $r * 100, 2, ',', '.') . '%';
$occWidth = min(100, max(0, (int) round((float) ($report['occupancy_ratio'] ?? 0) * 100)));
$query    = '?from=' . $report['from'] . '&to=' . $report['to'];
?>

<div class="cv-dash-header">
    <div>
        <h1>Laporan Penjualan</h1>
        <p class="cv-muted" style="margin:2px 0 0;font-size:13px">
            Periode <?= esc($report['from']) ?> s.d. <?= esc($report['to']) ?> (Asia/Jakarta, inklusif) ·
            <?= $isAdmin ? 'Lingkup: semua studio.' : 'Lingkup: jadwal milik saya.' ?>
        </p>
    </div>

    <div class="cv-dash-controls">
        <form method="get" action="<?= route_to('admin_reports') ?>" class="cv-dash-date-form">
            <label class="cv-sr-only" for="rep-from">Dari tanggal</label>
            <input type="date" id="rep-from" name="from" value="<?= esc($report['from']) ?>" required>
            <span class="cv-muted" style="font-size:12px">–</span>
            <label class="cv-sr-only" for="rep-to">Sampai tanggal</label>
            <input type="date" id="rep-to" name="to" value="<?= esc($report['to']) ?>" required>
            <button class="cv-btn secondary small" type="submit">Filter</button>
        </form>
        <a class="cv-btn secondary small" href="<?= route_to('admin_reports.export_csv') . $query ?>">Unduh CSV</a>
        <a class="cv-btn small" href="<?= route_to('admin_reports.export_pdf') . $query ?>">Unduh PDF</a>
        <a class="cv-btn ghost small" href="<?= route_to('admin_dashboard') . $query ?>">Dashboard</a>
    </div>
</div>

<div class="cv-kpi-grid">
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Pendapatan Bruto Paid</span>
        <div class="cv-kpi-num"><?= esc($rp($report['revenue'])) ?></div>
    </div>
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Kursi Sold (Basis Bayar)</span>
        <div class="cv-kpi-num"><?= esc((string) $report['tickets_sold']) ?></div>
    </div>
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Okupansi (Basis Tayang)</span>
        <div class="cv-kpi-num"><?= esc($pct($report['occupancy_ratio'])) ?></div>
        <div class="cv-progress-track"><div class="cv-progress-fill" style="width:<?= $occWidth ?>%"></div></div>
        <span class="cv-kpi-sub"><?= esc((string) $report['occupancy_sold']) ?> / <?= esc((string) $report['occupancy_capacity']) ?> kursi</span>
    </div>
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Rasio Check-In</span>
        <div class="cv-kpi-num"><?= esc($pct($report['checkin_ratio'])) ?></div>
        <span class="cv-kpi-sub"><?= esc((string) $report['tickets_used']) ?> / <?= esc((string) $report['tickets_issued']) ?> tiket</span>
    </div>
</div>

<div class="cv-card" style="padding:16px 20px;font-size:13px">
    <p class="cv-muted" style="margin:0">
        <strong>Basis tanggal 1 (pembayaran):</strong> pendapatan hanya dari pembayaran berstatus Paid
        (termasuk biaya layanan) dengan paid_at pada periode; kursi Sold dan check-in dihitung dari booking
        kelompok pembayaran Paid yang sama. Pembayaran Review/Pending tidak pernah dijumlahkan.
        <strong>Basis tanggal 2 (okupansi):</strong> semua kursi Sold pada jadwal scheduled yang belum dihapus
        dengan show_date pada periode ini (termasuk yang dibayar sebelum periode), dibagi jumlah
        capacity_snapshot seluruh jadwal itu termasuk yang kosong.
    </p>
</div>

<div class="cv-table-card">
    <h2>Pendapatan per Film</h2>
    <?php if ($report['per_film'] === []): ?>
        <p class="cv-muted" style="margin:0">Tidak ada pembayaran Paid pada periode ini.</p>
    <?php else: ?>
        <div class="cv-table-wrap">
            <table class="cv-table">
                <thead><tr><th>ID Film</th><th>Judul Film</th><th>Transaksi Paid</th><th>Pendapatan</th></tr></thead>
                <tbody>
                <?php foreach ($report['per_film'] as $film): ?>
                    <tr>
                        <td class="cv-mono">#<?= esc((string) $film['movie_id']) ?></td>
                        <td><strong><?= esc($film['title']) ?></strong></td>
                        <td><?= esc((string) $film['transactions']) ?></td>
                        <td><strong><?= esc($rp($film['revenue'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="cv-table-card">
    <h2>Transaksi Paid dalam Periode</h2>
    <?php if ($report['transactions'] === []): ?>
        <p class="cv-muted" style="margin:0">Tidak ada transaksi. Ekspor tetap dapat diunduh dan berisi total Rp 0.</p>
    <?php else: ?>
        <div class="cv-table-wrap">
            <table class="cv-table">
                <thead><tr><th>Waktu Bayar</th><th>Referensi</th><th>Kode Booking</th><th>Film</th><th>Studio</th><th>Jadwal</th><th>Metode</th><th>Kursi</th><th>Nominal</th></tr></thead>
                <tbody>
                <?php foreach ($report['transactions'] as $tx): ?>
                    <tr>
                        <td class="cv-mono" style="font-size:12px"><?= esc(substr((string) $tx['paid_at'], 0, 19)) ?></td>
                        <td class="cv-mono"><strong><?= esc($tx['payment_reference']) ?></strong></td>
                        <td class="cv-mono"><?= esc($tx['booking_code']) ?></td>
                        <td><?= esc($tx['movie_title']) ?> <span class="cv-muted">(#<?= esc((string) $tx['movie_id']) ?>)</span></td>
                        <td><?= esc($tx['studio_name']) ?></td>
                        <td class="cv-mono"><?= esc($tx['show_date']) ?> <?= esc(substr((string) $tx['start_time'], 0, 5)) ?></td>
                        <td><?= esc($tx['payment_method']) ?></td>
                        <td class="cv-mono"><?= esc((string) ($tx['seat_count'] ?? 0)) ?> (<?= esc((string) ($tx['seat_codes'] ?? '')) ?>)</td>
                        <td><strong><?= esc($rp($tx['amount'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
