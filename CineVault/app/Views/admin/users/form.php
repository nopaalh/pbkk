<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1><?= esc($title) ?></h1>
    <?php $isEdit = $user !== null; ?>
    <form method="post" action="<?= $isEdit ? route_to('admin_users.update', $user['id']) : route_to('admin_users.store') ?>">
        <?= csrf_field() ?>
        <label class="cv-label" for="name">Nama</label>
        <input class="cv-input" id="name" name="name" required value="<?= esc(old('name') ?? ($user['name'] ?? '')) ?>">
        <label class="cv-label" for="email">Email</label>
        <input class="cv-input" id="email" name="email" type="email" required value="<?= esc(old('email') ?? ($user['email'] ?? '')) ?>">
        <label class="cv-label" for="phone">Telepon</label>
        <input class="cv-input" id="phone" name="phone" value="<?= esc(old('phone') ?? ($user['phone'] ?? '')) ?>">
        <label class="cv-label" for="password"><?= $isEdit ? 'Kata Sandi Baru (kosongkan bila tetap)' : 'Kata Sandi' ?></label>
        <input class="cv-input" id="password" name="password" type="password" <?= $isEdit ? '' : 'required' ?>>
        <label class="cv-label" for="role_name">Peran</label>
        <select class="cv-input" id="role_name" name="role_name">
            <?php foreach ($roles as $r): ?>
                <option value="<?= esc($r) ?>" <?= (($user['role_name'] ?? '') === $r) ? 'selected' : '' ?>><?= esc($r) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($isEdit): ?>
        <label class="cv-label" for="status">Status</label>
        <select class="cv-input" id="status" name="status">
            <option value="active" <?= (($user['status'] ?? '') === 'active') ? 'selected' : '' ?>>active</option>
            <option value="inactive" <?= (($user['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>inactive</option>
        </select>
        <?php endif; ?>
        <p style="margin-top:18px">
            <button class="cv-btn" type="submit">Simpan</button>
            <a class="cv-btn secondary" href="<?= route_to('admin_users') ?>">Batal</a>
        </p>
    </form>
</div>
<?= $this->endSection() ?>
