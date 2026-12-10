<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$rp       = static fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
$pct      = static fn ($r) => number_format((float) $r * 100, 2, ',', '.') . '%';
$occWidth = min(100, max(0, (int) round((float) ($report['occupancy_ratio'] ?? 0) * 100)));
$query    = '?from=' . $report['from'] . '&to=' . $report['to'];
$latestTx = ($report['recent_transactions'] ?? [])[0] ?? null;
?>

<div class="cv-dash-header">
    <div>
        <h1>Dashboard Analitik</h1>
        <p class="cv-muted" style="margin:2px 0 0;font-size:13px">
            Periode <?= esc($report['from']) ?> s.d. <?= esc($report['to']) ?> (Asia/Jakarta) ·
            <?= $isAdmin ? 'Semua studio' : 'Jadwal milik saya' ?>
        </p>
    </div>

    <div class="cv-dash-controls">
        <form method="get" action="<?= route_to('admin_dashboard') ?>" class="cv-dash-date-form">
            <label class="cv-sr-only" for="dash-from">Dari tanggal</label>
            <input type="date" id="dash-from" name="from" value="<?= esc($report['from']) ?>" required>
            <span class="cv-muted" style="font-size:12px">–</span>
            <label class="cv-sr-only" for="dash-to">Sampai tanggal</label>
            <input type="date" id="dash-to" name="to" value="<?= esc($report['to']) ?>" required>
            <button class="cv-btn secondary small" type="submit">Terapkan</button>
        </form>
        <a class="cv-btn secondary small" href="<?= route_to('admin_reports.export_csv') . $query ?>">Export CSV</a>
        <a class="cv-btn small" href="<?= route_to('admin_reports.export_pdf') . $query ?>">Export PDF</a>
    </div>
</div>

<!-- 4 KPI Bento Cards -->
<div class="cv-kpi-grid">
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Total Revenue (Paid)</span>
        <div class="cv-kpi-num"><?= esc($rp($report['revenue'])) ?></div>
        <span class="cv-kpi-sub">Pendapatan bruto termasuk biaya layanan</span>
    </div>
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Tickets Sold</span>
        <div class="cv-kpi-num"><?= esc((string) $report['tickets_sold']) ?></div>
        <span class="cv-kpi-sub">Kursi berstatus Sold pada periode</span>
    </div>
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Studio Occupancy</span>
        <div class="cv-kpi-num"><?= esc($pct($report['occupancy_ratio'])) ?></div>
        <div class="cv-progress-track" aria-hidden="true">
            <div class="cv-progress-fill" style="width:<?= $occWidth ?>%"></div>
        </div>
        <span class="cv-kpi-sub"><?= esc((string) $report['occupancy_sold']) ?> / <?= esc((string) $report['occupancy_capacity']) ?> kursi</span>
    </div>
    <div class="cv-kpi-card">
        <span class="cv-kpi-label">Checked-In</span>
        <div class="cv-kpi-num"><?= esc($pct($report['checkin_ratio'])) ?></div>
        <span class="cv-kpi-sub"><?= esc((string) $report['tickets_used']) ?> / <?= esc((string) $report['tickets_issued']) ?> tiket tervalidasi</span>
    </div>
</div>

<!-- Middle Bento Row: Chart Left + Pure Black Status/Pass Right -->
<div class="cv-bento-row">
    <div class="cv-card" style="margin-bottom:0">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <h2 style="margin:0">Pendapatan per Film</h2>
            <span class="cv-badge is-blue">Paid Revenue</span>
        </div>
        <?php if ($report['per_film'] === []): ?>
            <div style="height:240px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;border:1px dashed var(--cv-line);border-radius:18px;background:#ffffff;padding:20px">
                <p style="margin:0 0 6px;font-weight:600">Belum ada pembayaran Paid pada periode ini</p>
                <p class="cv-muted" style="margin:0;font-size:13px">Grafik penjualan per film akan muncul otomatis setelah transaksi selesai dibayar.</p>
            </div>
        <?php else: ?>
            <div class="cv-chart-box"><canvas id="cv-film-chart" aria-label="Grafik batang pendapatan per film"></canvas></div>
        <?php endif; ?>
    </div>

    <div class="cv-dark-card">
        <div style="display:flex;justify-content:space-between;align-items:center">
            <span style="font-size:13px;font-weight:600;color:#a1a1a6">CineVault Live Scope</span>
            <span class="cv-badge is-valid">HMAC Verified</span>
        </div>

        <div style="text-align:center;padding:8px 0">
            <?php if ($latestTx !== null): ?>
                <div style="font-size:12px;color:#8e8e93;margin-bottom:4px">Transaksi Paid Terbaru</div>
                <div class="cv-mono" style="font-size:16px;font-weight:700;color:#ffffff;margin-bottom:4px"><?= esc($latestTx['payment_reference']) ?></div>
                <div style="font-size:14px;font-weight:600;color:#f5f5f7"><?= esc($latestTx['movie_title']) ?></div>
                <div style="font-size:12.5px;color:#a1a1a6;margin-top:4px">
                    Kursi <?= esc((string) ($latestTx['seat_codes'] ?? '-')) ?> · <?= esc($rp($latestTx['amount'])) ?>
                </div>
            <?php else: ?>
                <div style="font-size:38px;font-weight:700;letter-spacing:-0.03em;color:#ffffff;line-height:1.1"><?= esc((string) $studioCount) ?></div>
                <div style="font-size:13px;color:#a1a1a6;margin-top:4px">Studio Aktif dalam Lingkup Anda</div>
                <div style="font-size:12px;color:#636366;margin-top:8px">E-Ticket QR ISO/IEC 18004 &amp; Webhook HMAC-SHA256 aktif</div>
            <?php endif; ?>
        </div>

        <div style="display:flex;flex-direction:column;gap:8px">
            <a class="cv-btn small full" href="<?= route_to('admin_reports') . $query ?>">Buka Laporan Lengkap</a>
            <a class="cv-btn secondary small full" style="background:#1c1c1e;color:#f5f5f7" href="<?= route_to('admin_payments') ?>">Antrean Verifikasi Pembayaran</a>
        </div>
    </div>
</div>

<!-- Bottom White Bordered Recent Transactions Table -->
<div class="cv-table-card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
        <h2 style="margin:0">Transaksi Pembayaran Terbaru</h2>
        <a href="<?= route_to('admin_reports') . $query ?>" style="font-size:13px;font-weight:600">Lihat Semua ›</a>
    </div>

    <?php if ($report['recent_transactions'] === []): ?>
        <p class="cv-muted" style="margin:0">Tidak ada transaksi Paid pada periode ini.</p>
    <?php else: ?>
        <div class="cv-table-wrap">
            <table class="cv-table">
                <thead>
                    <tr><th>Waktu Bayar</th><th>Referensi</th><th>Film</th><th>Metode</th><th>Kursi</th><th>Nominal</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($report['recent_transactions'] as $tx): ?>
                    <tr>
                        <td class="cv-mono" style="font-size:12.5px"><?= esc(substr((string) $tx['paid_at'], 0, 19)) ?></td>
                        <td class="cv-mono"><strong><?= esc($tx['payment_reference']) ?></strong></td>
                        <td><?= esc($tx['movie_title']) ?> <span class="cv-muted">(Film #<?= esc((string) $tx['movie_id']) ?>)</span></td>
                        <td><?= esc($tx['payment_method']) ?></td>
                        <td class="cv-mono"><?= esc((string) ($tx['seat_count'] ?? 0)) ?> (<?= esc((string) ($tx['seat_codes'] ?? '')) ?>)</td>
                        <td><strong><?= esc($rp($tx['amount'])) ?></strong></td>
                        <td><span class="cv-badge is-paid">Paid</span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <details class="cv-footnote-details">
        <summary>Catatan basis tanggal perhitungan (Studio: <?= esc((string) $studioCount) ?>)</summary>
        <p style="margin:8px 0 0">
            Pendapatan, kursi terjual, rasio check-in, dan transaksi terbaru mengikuti <strong>tanggal bayar</strong> (Pembayaran Paid pada periode ini);
            okupansi mengikuti <strong>tanggal tayang</strong> (semua kursi Sold pada jadwal dalam periode ini dibagi kapasitas snapshot seluruh jadwal tersebut).
            Angka yang sama dipakai di halaman <a href="<?= route_to('admin_reports') ?>">Laporan</a> dan ekspor CSV/PDF.
        </p>
    </details>
</div>

<?php if ($report['per_film'] !== []): ?>
<script src="<?= base_url('assets/js/chart.umd.min.js') ?>"></script>
<script>
(function () {
    var films = <?= json_encode($report['per_film'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var ctx = document.getElementById('cv-film-chart');
    if (!ctx || typeof Chart === 'undefined') { return; }
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: films.map(function (f) { return f.title; }),
            datasets: [{
                label: 'Pendapatan Paid (Rp)',
                data: films.map(function (f) { return f.revenue; }),
                backgroundColor: '#0071e3',
                hoverBackgroundColor: '#0077ed',
                borderRadius: 8,
                maxBarThickness: 44
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: function (items) {
                            var f = films[items[0].dataIndex];
                            return f.title + ' (Film #' + f.movie_id + ')';
                        },
                        label: function (item) {
                            return 'Rp ' + item.parsed.y.toLocaleString('id-ID');
                        }
                    }
                }
            },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.06)' } }
            }
        }
    });
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
