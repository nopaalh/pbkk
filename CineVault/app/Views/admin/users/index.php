<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Kelola Pengguna</h1>
    <p><a class="cv-btn" href="<?= route_to('admin_users.create') ?>">Tambah Pengguna</a></p>
    <div style="overflow-x:auto">
    <table class="cv-table">
        <thead><tr><th>ID</th><th>Nama</th><th>Email</th><th>Peran</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><?= esc($user['id']) ?></td>
                <td><?= esc($user['name'] ?? '') ?></td>
                <td><?= esc($user['email'] ?? '') ?></td>
                <td><span class="cv-badge"><?= esc($user['role_name'] ?? '-') ?></span></td>
                <td><?= esc($user['status'] ?? '') ?></td>
                <td style="white-space:nowrap">
                    <a class="cv-btn secondary small" href="<?= route_to('admin_users.edit', $user['id']) ?>">Ubah</a>
                    <?php if ((int) $user['id'] !== (int) session('user_id')): ?>
                    <form method="post" action="<?= route_to('admin_users.delete', $user['id']) ?>" style="display:inline" onsubmit="return confirm('Hapus pengguna ini?')">
                        <?= csrf_field() ?>
                        <button class="cv-btn danger small" type="submit">Hapus</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?= $this->endSection() ?>
