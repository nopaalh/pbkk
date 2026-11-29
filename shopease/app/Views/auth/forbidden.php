<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<div class="container auth-shell">
    <section class="auth-panel" aria-labelledby="auth-title">
        <h1 id="auth-title">Akses ditolak</h1>
        <p>Akun kamu tidak memiliki akses ke halaman ini.</p>
        <a class="btn store-button" href="<?= esc(url_to('account-' . session()->get('role')), 'attr') ?>">Kembali ke akun</a>
    </section>
</div>

<?= $this->endSection() ?>
