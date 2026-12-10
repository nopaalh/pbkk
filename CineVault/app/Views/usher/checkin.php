<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-dash-header">
    <div>
        <h1>Check-In Pintu Studio</h1>
        <p class="cv-muted" style="margin:2px 0 0;font-size:13.5px">
            Pindai QR E-Ticket penonton atau masukkan kode tiket secara manual.
        </p>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php if (($studios ?? []) === []): ?>
            <span class="cv-badge is-danger">Belum ada studio ditugaskan</span>
        <?php else: ?>
            <?php foreach ($studios as $studio): ?>
                <span class="cv-badge is-blue"><?= esc((string) $studio['studio_name']) ?></span>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="cv-checkin-grid">
    <!-- Left: Dark Camera Scanner Stage -->
    <div class="cv-dark-card">
        <div style="display:flex;justify-content:space-between;align-items:center">
            <h2 style="font-size:18px">Pindai QR Kamera</h2>
            <span class="cv-badge is-valid">Live Scanner</span>
        </div>
        <div id="cv-qr-reader" class="cv-qr-reader" aria-label="Area pemindai kamera"></div>
        <div style="padding:18px;border:1px dashed #3a3a3c;border-radius:16px;text-align:center">
            <p class="cv-muted" id="cv-qr-reader-note" role="status" style="margin:0;font-size:13px">
                Kamera akan diminta izinnya oleh browser. Jika kamera tidak tersedia atau izin ditolak, gunakan input manual di samping.
            </p>
        </div>
    </div>

    <!-- Right: Manual Check-In Form -->
    <div class="cv-card" style="margin-bottom:0">
        <h2>Validasi Manual</h2>
        <p class="cv-muted" style="margin:-4px 0 14px;font-size:13px">
            Hanya tiket dari studio penugasan Anda yang dapat divalidasi di sini.
        </p>
        <form method="post" action="<?= route_to('usher_checkin_scan') ?>" id="cv-checkin-form">
            <?= csrf_field() ?>
            <label class="cv-label" for="cv-checkin-code">Kode tiket atau token QR</label>
            <input class="cv-input cv-mono" id="cv-checkin-code" name="code" type="text" autocomplete="off" required
                   placeholder="TCK-… atau token 64 karakter">
            <div style="margin-top:16px">
                <button class="cv-btn full" type="submit">Validasi &amp; Check-In</button>
            </div>
        </form>
        <p class="cv-muted" style="font-size:12.5px;margin:14px 0 0">
            Scan ulang tiket terpakai otomatis ditolak (<code>ALREADY_USED</code>); tiket studio lain ditolak (<code>FORBIDDEN_STUDIO</code>).
        </p>
    </div>
</div>

<script src="<?= base_url('assets/js/html5-qrcode.min.js') ?>"></script>
<script>
(function () {
    var note = document.getElementById('cv-qr-reader-note');
    if (!window.Html5Qrcode || !document.getElementById('cv-qr-reader')) {
        if (note) { note.textContent = 'Pemindai kamera tidak tersedia di browser ini. Silakan input manual di samping.'; }
        return;
    }
    var input = document.getElementById('cv-checkin-code');
    var form = document.getElementById('cv-checkin-form');
    var scanner = new Html5Qrcode('cv-qr-reader');
    scanner.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: 250 },
        function (decodedText) {
            if (input) { input.value = decodedText; }
            scanner.stop().catch(function () {}).finally(function () {
                if (form) { form.submit(); }
            });
        },
        function () { /* frame kosong: abaikan */ }
    ).catch(function () {
        if (note) { note.textContent = 'Kamera tidak tersedia atau izin ditolak. Silakan input manual di samping.'; }
    });
})();
</script>
<?= $this->endSection() ?>
