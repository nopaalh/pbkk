<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<div class="container auth-shell">
    <section class="auth-panel auth-panel-wide" aria-labelledby="auth-title">
        <h1 id="auth-title">Buat akun ShopEase</h1>
        <?= $this->include('auth/feedback') ?>

        <form method="post" action="<?= esc(url_to('register-submit'), 'attr') ?>" class="row g-3">
            <?= csrf_field() ?>
            <div class="col-12">
                <label for="name" class="form-label">Nama lengkap</label>
                <input id="name" name="name" class="form-control" autocomplete="name" maxlength="100" required
                       value="<?= esc($fields['name'] ?? '', 'attr') ?>">
            </div>
            <div class="col-sm-6">
                <label for="email" class="form-label">Email</label>
                <input id="email" name="email" type="email" class="form-control" autocomplete="email" maxlength="100" required
                       value="<?= esc($fields['email'] ?? '', 'attr') ?>">
            </div>
            <div class="col-sm-6">
                <label for="phone" class="form-label">Nomor telepon <span class="auth-optional">(opsional)</span></label>
                <input id="phone" name="phone" type="tel" class="form-control" autocomplete="tel" maxlength="20"
                       value="<?= esc($fields['phone'] ?? '', 'attr') ?>">
            </div>
            <div class="col-12">
                <label for="address" class="form-label">Alamat <span class="auth-optional">(opsional)</span></label>
                <textarea id="address" name="address" class="form-control" autocomplete="street-address"
                          rows="2" maxlength="1000"><?= esc($fields['address'] ?? '') ?></textarea>
            </div>
            <div class="col-sm-6">
                <label for="password" class="form-label">Kata sandi</label>
                <input id="password" name="password" type="password" class="form-control" autocomplete="new-password"
                       aria-describedby="password-help" minlength="8" maxlength="72" required>
                <p id="password-help" class="form-text mb-0">Minimal 8 karakter.</p>
            </div>
            <div class="col-sm-6">
                <label for="password_confirm" class="form-label">Konfirmasi kata sandi</label>
                <input id="password_confirm" name="password_confirm" type="password" class="form-control"
                       autocomplete="new-password" minlength="8" maxlength="72" required>
            </div>
            <div class="col-12">
                <button class="btn store-button w-100 justify-content-center" type="submit">Daftar</button>
            </div>
        </form>

        <p class="auth-switch">Sudah punya akun? <a href="<?= esc(url_to('login'), 'attr') ?>">Masuk</a></p>
    </section>
</div>

<?= $this->endSection() ?>
