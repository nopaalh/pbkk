<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-auth-wrap">
    <div class="cv-card" style="padding:32px 28px">
        <div class="cv-auth-head">
            <h1 style="margin:0 0 6px;font-size:24px">Lupa Kata Sandi</h1>
            <p class="cv-muted" style="margin:0;font-size:13.5px">Masukkan email akun Anda. Sistem akan membuat token reset yang berlaku 1 jam.</p>
        </div>

        <form method="post" action="<?= route_to('forgot.request') ?>">
            <?= csrf_field() ?>
            <label class="cv-label" for="email">Email</label>
            <input class="cv-input" id="email" name="email" type="email" required>
            <div style="margin-top:20px">
                <button class="cv-btn full" type="submit">Buat Token Reset</button>
            </div>
        </form>

        <p class="cv-muted" style="text-align:center;font-size:13px;margin:18px 0 0">
            <a href="<?= route_to('login') ?>">‹ Kembali ke Login</a>
        </p>
    </div>
</div>
<?= $this->endSection() ?>
