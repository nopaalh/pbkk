<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1><?= esc($title) ?></h1>
    <?php $isEdit = $studio !== null; ?>
    <form method="post" action="<?= $isEdit ? route_to('admin_studios.update', $studio['id']) : route_to('admin_studios.store') ?>">
        <?= csrf_field() ?>
        <label class="cv-label" for="studio_name">Nama Studio</label>
        <input class="cv-input" id="studio_name" name="studio_name" required value="<?= esc(old('studio_name') ?? ($studio['studio_name'] ?? '')) ?>">

        <label class="cv-label" for="branch_name">Cabang</label>
        <input class="cv-input" id="branch_name" name="branch_name" required value="<?= esc(old('branch_name') ?? ($studio['branch_name'] ?? '')) ?>">

        <?php if ($isAdmin): ?>
        <label class="cv-label" for="manager_id">Pemilik (Manajer)</label>
        <select class="cv-input" id="manager_id" name="manager_id" required>
            <option value="">— Pilih manajer aktif —</option>
            <?php foreach ($managers as $manager): ?>
                <option value="<?= esc($manager['id']) ?>" <?= ((int) (old('manager_id') ?? ($studio['manager_id'] ?? 0)) === (int) $manager['id']) ? 'selected' : '' ?>><?= esc($manager['name']) ?> (<?= esc($manager['email']) ?>)</option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>

        <label class="cv-label" for="studio_type">Tipe</label>
        <select class="cv-input" id="studio_type" name="studio_type">
            <?php foreach ($types as $type): ?>
                <option value="<?= esc($type) ?>" <?= ((string) (old('studio_type') ?? ($studio['studio_type'] ?? 'Regular')) === $type) ? 'selected' : '' ?>><?= esc($type) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="cv-label" for="rows_count">Jumlah Baris (1–26)</label>
        <input class="cv-input" id="rows_count" name="rows_count" type="number" min="1" max="26" required value="<?= esc((string) (old('rows_count') ?? ($studio['rows_count'] ?? ''))) ?>">

        <label class="cv-label" for="cols_count">Jumlah Kolom (1–50)</label>
        <input class="cv-input" id="cols_count" name="cols_count" type="number" min="1" max="50" required value="<?= esc((string) (old('cols_count') ?? ($studio['cols_count'] ?? ''))) ?>">

        <?php if ($isEdit): ?>
        <label class="cv-label" for="status">Status</label>
        <select class="cv-input" id="status" name="status">
            <?php foreach ($statuses as $status): ?>
                <option value="<?= esc($status) ?>" <?= ((string) (old('status') ?? ($studio['status'] ?? 'active')) === $status) ? 'selected' : '' ?>><?= esc($status) ?></option>
            <?php endforeach; ?>
        </select>
        <p class="cv-muted">Mengubah ukuran studio tidak bisa dilakukan selama masih ada jadwal aktif yang belum selesai. Kursi di luar denah baru dinonaktifkan, bukan dihapus.</p>
        <?php endif; ?>

        <p style="margin-top:18px">
            <button class="cv-btn" type="submit">Simpan</button>
            <a class="cv-btn secondary" href="<?= route_to('admin_studios') ?>">Batal</a>
        </p>
    </form>
</div>

<?php if ($isEdit && ! empty($seats)): ?>
<div class="cv-card">
    <h2>Denah Kursi</h2>
    <p class="cv-muted">Baris terakhir VIP Sweetbox (+Rp25.000), baris sebelumnya Sweetbox (+Rp15.000), sisanya Regular. Kursi yang dicoret berada di luar denah saat ini.</p>
    <div class="cv-stage-label">LAYAR</div>
    <div class="cv-seatmap">
        <?php
        $rows = [];
        foreach ($seats as $seat) {
            $rows[$seat['row_label']][] = $seat;
        }
        ksort($rows);
        ?>
        <?php foreach ($rows as $rowSeats): ?>
            <div class="cv-seat-row">
                <?php foreach ($rowSeats as $seat): ?>
                    <?php
                    $class = 'cv-seat';
                    if ((int) $seat['is_active'] !== 1) {
                        $class .= ' is-inactive';
                    } elseif ($seat['seat_tier'] === 'VIP Sweetbox') {
                        $class .= ' is-vip';
                    } elseif ($seat['seat_tier'] === 'Sweetbox') {
                        $class .= ' is-sweetbox';
                    }
                    ?>
                    <span class="<?= esc($class) ?>" title="<?= esc($seat['seat_code'] . ' · ' . $seat['seat_tier'] . ' · +Rp' . number_format((int) $seat['price_modifier'], 0, ',', '.')) ?>"><?= esc($seat['seat_code']) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
