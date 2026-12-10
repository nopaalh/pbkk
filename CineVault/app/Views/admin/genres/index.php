<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Genre</h1>
    <p class="cv-muted">Genre adalah katalog global untuk semua film.</p>
    <p><a class="cv-btn" href="<?= route_to('admin_genres.create') ?>">Tambah Genre</a></p>
    <?php if ($genres === []): ?>
        <p>Belum ada genre.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>Genre</th><th>Slug</th><th>Deskripsi</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($genres as $genre): ?>
            <tr>
                <td><?= esc($genre['genre_name'] ?? '') ?></td>
                <td><?= esc($genre['slug'] ?? '') ?></td>
                <td><?= esc($genre['description'] ?? '') ?></td>
                <td style="white-space:nowrap">
                    <a class="cv-btn secondary small" href="<?= route_to('admin_genres.edit', $genre['id']) ?>">Ubah</a>
                    <form method="post" action="<?= route_to('admin_genres.delete', $genre['id']) ?>" style="display:inline" onsubmit="return confirm('Hapus genre ini?')">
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
