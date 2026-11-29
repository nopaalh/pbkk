<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<div class="container auth-shell">
    <section class="auth-panel" aria-labelledby="auth-title">
        <h1 id="auth-title"><?= esc($title) ?></h1>
        <dl class="auth-details">
            <dt>Nama lengkap</dt>
            <dd><?= esc($name) ?></dd>
            <dt>Email</dt>
            <dd><?= esc($email) ?></dd>
        </dl>
        <a class="btn store-button" href="<?= esc(url_to('catalog'), 'attr') ?>">Lihat katalog</a>
    </section>
</div>

<?= $this->endSection() ?>
