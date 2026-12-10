<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-auth-wrap">
    <div class="cv-card" style="padding:32px 28px">
        <div class="cv-auth-head">
            <div class="cv-brand-mark" aria-hidden="true">
                <img src="<?= base_url('favicon.svg') ?>" alt="" width="40" height="40">
            </div>
            <h1 style="margin:0 0 4px;font-size:24px">Masuk ke CineVault</h1>
            <p class="cv-muted" style="margin:0;font-size:13.5px">Gunakan akun pelanggan, usher, manajer, atau admin.</p>
        </div>

        <form method="post" action="<?= route_to('authenticate') ?>">
            <?= csrf_field() ?>
            <label class="cv-label" for="email">Email</label>
            <input class="cv-input" id="email" name="email" type="email" required value="<?= esc(old('email') ?? '') ?>" placeholder="nama@cinevault.id">
            <label class="cv-label" for="password">Kata Sandi</label>
            <input class="cv-input" id="password" name="password" type="password" required placeholder="••••••••">
            <div style="margin-top:20px">
                <button class="cv-btn full" type="submit">Login</button>
            </div>
        </form>

        <p class="cv-muted" style="text-align:center;font-size:13px;margin:18px 0 0">
            Belum punya akun? <a href="<?= route_to('register') ?>">Registrasi</a> · <a href="<?= route_to('forgot') ?>">Lupa kata sandi</a>
        </p>
    </div>
</div>
<?= $this->endSection() ?>
