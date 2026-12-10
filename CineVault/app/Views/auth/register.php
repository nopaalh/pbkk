<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-auth-wrap">
    <div class="cv-card" style="padding:32px 28px">
        <div class="cv-auth-head">
            <div class="cv-brand-mark" aria-hidden="true">
                <img src="<?= base_url('favicon.svg') ?>" alt="" width="40" height="40">
            </div>
            <h1 style="margin:0 0 4px;font-size:24px">Registrasi Pelanggan</h1>
            <p class="cv-muted" style="margin:0;font-size:13.5px">Buat akun untuk memilih kursi dan menyimpan e-tiket QR.</p>
        </div>

        <form method="post" action="<?= route_to('register.store') ?>">
            <?= csrf_field() ?>
            <label class="cv-label" for="name">Nama Lengkap</label>
            <input class="cv-input" id="name" name="name" type="text" required value="<?= esc(old('name') ?? '') ?>">
            <label class="cv-label" for="email">Email</label>
            <input class="cv-input" id="email" name="email" type="email" required value="<?= esc(old('email') ?? '') ?>">
            <label class="cv-label" for="phone">Telepon (opsional)</label>
            <input class="cv-input" id="phone" name="phone" type="tel" value="<?= esc(old('phone') ?? '') ?>">
            <label class="cv-label" for="password">Kata Sandi</label>
            <input class="cv-input" id="password" name="password" type="password" required minlength="8">
            <label class="cv-label" for="password_confirm">Konfirmasi Kata Sandi</label>
            <input class="cv-input" id="password_confirm" name="password_confirm" type="password" required minlength="8">
            <div style="margin-top:20px">
                <button class="cv-btn full" type="submit">Buat Akun</button>
            </div>
        </form>

        <p class="cv-muted" style="text-align:center;font-size:13px;margin:18px 0 0">
            Sudah punya akun? <a href="<?= route_to('login') ?>">Login</a>
        </p>
    </div>
</div>
<?= $this->endSection() ?>
