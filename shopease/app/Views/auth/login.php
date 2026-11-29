<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<div class="container auth-shell">
    <section class="auth-panel" aria-labelledby="auth-title">
        <h1 id="auth-title">Masuk ke ShopEase</h1>
        <?= $this->include('auth/feedback') ?>

        <form method="post" action="<?= esc(url_to('login-submit'), 'attr') ?>" class="d-grid gap-3">
            <?= csrf_field() ?>
            <div>
                <label for="email" class="form-label">Email</label>
                <input id="email" name="email" type="email" class="form-control" autocomplete="username"
                       maxlength="100" required value="<?= esc($fields['email'] ?? '', 'attr') ?>">
            </div>
            <div>
                <label for="password" class="form-label">Kata sandi</label>
                <input id="password" name="password" type="password" class="form-control"
                       autocomplete="current-password" required>
            </div>
            <button class="btn store-button justify-content-center" type="submit">Masuk</button>
        </form>

        <p class="auth-switch">Belum punya akun? <a href="<?= esc(url_to('register'), 'attr') ?>">Daftar</a></p>
    </section>
</div>

<?= $this->endSection() ?>
