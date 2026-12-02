<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<?php use App\Models\ProductModel; ?>
<div class="container management">
    <?= view('admin/header', ['title' => $title]) ?>
    <dl class="management-summary" aria-label="Ringkasan katalog">
        <?php foreach ($summary as $label => $total): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= $total ?></dd></div>
        <?php endforeach ?>
    </dl>
    <a class="btn store-button mb-4" href="<?= esc(url_to('product-create'), 'attr') ?>">Tambah produk</a>

    <form method="get" action="<?= esc(url_to('products'), 'attr') ?>" class="row g-3 align-items-end mb-4">
        <div class="col-12 col-md">
            <label class="form-label" for="q">Cari nama produk</label>
            <input class="form-control" type="search" id="q" name="q" maxlength="150" value="<?= esc($q, 'attr') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="category">Kategori</label>
            <select class="form-select" id="category" name="category">
                <option value="">Semua kategori</option>
                <?php foreach ($categories as $item): ?>
                    <option value="<?= (int) $item['id_category'] ?>"<?= $category === (int) $item['id_category'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="stock">Stok</label>
            <select class="form-select" id="stock" name="stock">
                <option value="">Semua stok</option>
                <option value="low"<?= $stock === 'low' ? ' selected' : '' ?>>Rendah (1–5)</option>
                <option value="empty"<?= $stock === 'empty' ? ' selected' : '' ?>>Habis (0)</option>
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-dark">Terapkan</button>
            <a class="btn btn-link text-dark" href="<?= esc(url_to('products'), 'attr') ?>">Reset</a>
        </div>
    </form>
    <?php if ($products === []): ?>
        <p class="empty-state">Tidak ada produk yang cocok.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle management-table">
                <thead><tr>
                    <th scope="col">Produk</th><th scope="col">Harga</th><th scope="col">Stok</th>
                    <th scope="col">Status</th><th scope="col">Tindakan</th>
                </tr></thead>
                <tbody>
                <?php foreach ($products as $product): ?>
                    <?php $quantity = (int) $product['stock']; ?>
                    <tr>
                        <th scope="row" class="text-break">
                            <?= esc($product['name']) ?>
                            <small class="d-block fw-normal text-body-secondary"><?= esc($product['category_name']) ?></small>
                        </th>
                        <td class="text-nowrap">Rp<?= number_format((float) $product['price'], 2, ',', '.') ?></td>
                        <td class="text-nowrap">
                            <?= $quantity ?>
                            <?php if ($quantity === 0): ?>
                                <span class="badge text-bg-danger">Habis</span>
                            <?php elseif ($quantity <= 5): ?>
                                <span class="badge text-bg-warning">Rendah</span>
                            <?php endif ?>
                        </td>
                        <td><?= esc(ProductModel::STATUSES[$product['status']]) ?></td>
                        <td>
                            <div class="d-flex gap-2">
                                <a class="btn btn-sm btn-outline-dark" href="<?= esc(url_to('product-edit', $product['id_product']), 'attr') ?>">Edit</a>
                                <form method="post" action="<?= esc(url_to('product-delete', $product['id_product']), 'attr') ?>"
                                      data-confirm="Hapus produk ini beserta fotonya?">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?php if ($pager->getPageCount() > 1): ?>
        <?= $pager->links() ?>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
