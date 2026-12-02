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
        <?php if (in_array(session()->get('role'), ['admin', 'operator'], true)): ?>
            <a class="btn btn-outline-dark" href="<?= esc(url_to('products'), 'attr') ?>">Kelola produk</a>
            <a class="btn btn-outline-dark" href="<?= esc(url_to('categories'), 'attr') ?>">Kelola kategori</a>
        <?php endif ?>
        <a class="btn store-button" href="<?= esc(url_to('catalog'), 'attr') ?>">Lihat katalog</a>
    </section>
</div>

<?= $this->endSection() ?>
