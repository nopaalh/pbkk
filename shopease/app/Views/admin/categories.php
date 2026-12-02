<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<div class="container management">
    <?= view('admin/header', ['title' => $title]) ?>
    <a class="btn store-button mb-4" href="<?= esc(url_to('category-create'), 'attr') ?>">Tambah kategori</a>

    <?php if ($categories === []): ?>
        <p class="empty-state">Belum ada kategori. Tambahkan kategori sebelum membuat produk.</p>
    <?php else: ?>
        <ul class="management-list list-unstyled">
            <?php foreach ($categories as $category): ?>
                <li class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="text-break">
                        <h2 class="h5 mb-1"><?= esc($category['name']) ?></h2>
                        <p class="mb-0 text-body-secondary"><?= esc($category['description'] ?? '') ?></p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-sm btn-outline-dark" href="<?= esc(url_to('category-edit', $category['id_category']), 'attr') ?>">Edit</a>
                        <form method="post" action="<?= esc(url_to('category-delete', $category['id_category']), 'attr') ?>"
                              data-confirm="Hapus kategori ini?">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
