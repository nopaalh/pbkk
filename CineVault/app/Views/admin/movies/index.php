<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Film</h1>
    <p class="cv-muted"><?= $isAdmin ? 'Admin melihat semua film.' : 'Manajer hanya melihat film miliknya sendiri.' ?></p>
    <p><a class="cv-btn" href="<?= route_to('admin_movies.create') ?>">Tambah Film</a></p>
    <?php if ($movies === []): ?>
        <p>Belum ada film untuk akun Anda.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>Judul</th><th>Genre</th><th>Rating</th><th>Durasi</th><th>Status</th><?php if ($isAdmin): ?><th>Pemilik</th><?php endif; ?><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($movies as $movie): ?>
            <tr>
                <td><?= esc($movie['title'] ?? '') ?></td>
                <td><?= esc($movie['genre_name'] ?? '-') ?></td>
                <td><?= esc($movie['age_rating'] ?? '') ?></td>
                <td><?= esc((string) ($movie['duration_minutes'] ?? '')) ?> mnt</td>
                <td><span class="cv-badge"><?= esc($movie['status'] ?? '') ?></span></td>
                <?php if ($isAdmin): ?><td><?= esc($movie['manager_name'] ?? '') ?></td><?php endif; ?>
                <td style="white-space:nowrap">
                    <a class="cv-btn secondary small" href="<?= route_to('admin_movies.edit', $movie['id']) ?>">Ubah</a>
                    <form method="post" action="<?= route_to('admin_movies.delete', $movie['id']) ?>" style="display:inline" onsubmit="return confirm('Hapus film ini?')">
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
