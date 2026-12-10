<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Studio</h1>
    <p class="cv-muted"><?= $isAdmin ? 'Admin melihat semua studio.' : 'Manajer hanya melihat studio miliknya (studios.manager_id = akun Anda).' ?></p>
    <p><a class="cv-btn" href="<?= route_to('admin_studios.create') ?>">Tambah Studio</a></p>
    <?php if ($studios === []): ?>
        <p>Belum ada studio untuk akun Anda.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>Studio</th><th>Cabang</th><th>Tipe</th><th>Ukuran</th><th>Status</th><?php if ($isAdmin): ?><th>Pemilik</th><?php endif; ?><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($studios as $studio): ?>
            <tr>
                <td><?= esc($studio['studio_name'] ?? '') ?></td>
                <td><?= esc($studio['branch_name'] ?? '') ?></td>
                <td><?= esc($studio['studio_type'] ?? '') ?></td>
                <td><?= esc(($studio['rows_count'] ?? '') . ' × ' . ($studio['cols_count'] ?? '')) ?></td>
                <td><span class="cv-badge"><?= esc($studio['status'] ?? '') ?></span></td>
                <?php if ($isAdmin): ?><td><?= esc($managerNames[(int) ($studio['manager_id'] ?? 0)] ?? '') ?></td><?php endif; ?>
                <td style="white-space:nowrap">
                    <a class="cv-btn secondary small" href="<?= route_to('admin_studios.edit', $studio['id']) ?>">Ubah</a>
                    <form method="post" action="<?= route_to('admin_studios.delete', $studio['id']) ?>" style="display:inline" onsubmit="return confirm('Hapus studio ini?')">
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
