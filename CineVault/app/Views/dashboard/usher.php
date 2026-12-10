<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-card">
    <h1>Check-In Pintu Studio</h1>
    <p>Anda ditugaskan sebagai usher pada <strong><?= esc((string) $assignedCount) ?> studio</strong> (tabel <code>studio_ushers</code>).</p>
    <div class="cv-stage">
        <p>Pemindaian QR untuk check-in diimplementasikan pada Sprint 4, khusus untuk usher yang ditugaskan pada studio tiket tersebut.</p>
    </div>
</div>
<?= $this->endSection() ?>
