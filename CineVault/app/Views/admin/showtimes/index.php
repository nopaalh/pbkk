<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Jadwal Tayang</h1>
    <p class="cv-muted">Jam selesai dihitung otomatis: durasi film + 15 menit jeda bersih. Film dan studio harus berada di bawah pemilik yang sama.</p>
    <p><a class="cv-btn" href="<?= route_to('admin_showtimes.create') ?>">Tambah Jadwal</a></p>
    <?php if ($showtimes === []): ?>
        <p>Belum ada jadwal untuk akun Anda.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>Film</th><th>Studio</th><th>Tanggal</th><th>Mulai – Selesai</th><th>Harga Dasar</th><th>Maks Kursi</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($showtimes as $showtime): ?>
            <tr>
                <td><?= esc($showtime['movie_title'] ?? '') ?></td>
                <td><?= esc($showtime['studio_name'] ?? '') ?></td>
                <td><?= esc($showtime['show_date'] ?? '') ?></td>
                <td><?= esc(substr((string) ($showtime['start_time'] ?? ''), 0, 5)) ?> – <?= esc(substr((string) ($showtime['end_time'] ?? ''), 0, 5)) ?></td>
                <td>Rp<?= number_format((int) ($showtime['base_price'] ?? 0), 0, ',', '.') ?></td>
                <td><?= esc((string) ($showtime['max_seats_per_order'] ?? '')) ?></td>
                <td><span class="cv-badge"><?= esc($showtime['status'] ?? '') ?></span></td>
                <td style="white-space:nowrap">
                    <a class="cv-btn secondary small" href="<?= route_to('admin_showtimes.edit', $showtime['id']) ?>">Ubah</a>
                    <form method="post" action="<?= route_to('admin_showtimes.delete', $showtime['id']) ?>" style="display:inline" onsubmit="return confirm('Hapus jadwal ini?')">
                        <?= csrf_field() ?>
                        <button class="cv-btn danger small" type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
