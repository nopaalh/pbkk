<header class="management-header">
    <nav class="category-jumps" aria-label="Pengelolaan katalog">
        <a href="<?= esc(url_to('products'), 'attr') ?>">Produk</a>
        <a href="<?= esc(url_to('categories'), 'attr') ?>">Kategori</a>
    </nav>
    <h1><?= esc($title) ?></h1>
</header>
<?php if ($notice = session()->getFlashdata('catalogNotice')): ?>
    <p class="alert alert-success" role="status"><?= esc($notice) ?></p>
<?php endif ?>
<?php if ($errors = session()->getFlashdata('catalogErrors')): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= esc($error) ?></li>
            <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>
