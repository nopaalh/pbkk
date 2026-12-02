<?= $this->extend('layouts/store') ?>
<?= $this->section('content') ?>

<?php
use App\Models\ProductModel;
use App\Services\ProductPhotos;
use App\Services\ProductUploadLimits;

$id = $product['id_product'] ?? null;
$action = $id === null ? url_to('product-store') : url_to('product-update', $id);
$remaining = min(ProductPhotos::LIMIT - count($images), ProductUploadLimits::photosPerRequest());
$photoBytes = ProductUploadLimits::photoBytes();
$requestBytes = ProductUploadLimits::requestBytes();
$refresh = session()->getFlashdata('catalogConflict');
$value = static function (string $key, string $default = '') use ($product, $refresh): string {
    $fallback = (string) ($product[$key] ?? $default);
    $input = $refresh ? $fallback : old($key, $fallback, false);

    return is_string($input) ? $input : $fallback;
};
?>
<div class="container management">
    <?= view('admin/header', ['title' => $title]) ?>
    <?php if ($categories === []): ?>
        <p class="empty-state">Tambahkan kategori sebelum membuat produk.</p>
        <a class="btn store-button" href="<?= esc(url_to('category-create'), 'attr') ?>">Tambah kategori</a>
    <?php else: ?>
        <form class="management-form" method="post" enctype="multipart/form-data" action="<?= esc($action, 'attr') ?>">
            <?= csrf_field() ?>
            <?php if ($id !== null): ?>
                <input type="hidden" name="version" value="<?= esc($value('version'), 'attr') ?>">
            <?php endif ?>
            <div class="row g-3">
                <div class="col-12 col-sm-7">
                    <label class="form-label" for="name">Nama produk</label>
                    <input class="form-control" id="name" name="name" required maxlength="150" value="<?= esc($value('name'), 'attr') ?>">
                </div>
                <div class="col-12 col-sm-5">
                    <label class="form-label" for="id_category">Kategori</label>
                    <select class="form-select" id="id_category" name="id_category" required>
                        <option value="">Pilih kategori</option>
                        <?php foreach ($categories as $item): ?>
                            <option value="<?= (int) $item['id_category'] ?>"<?= $value('id_category') === (string) $item['id_category'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Deskripsi</label>
                    <textarea class="form-control" id="description" name="description" rows="3" maxlength="5000"><?= esc($value('description')) ?></textarea>
                </div>
                <div class="col-6 col-sm-4">
                    <label class="form-label" for="price">Harga (Rp)</label>
                    <input class="form-control" id="price" name="price" type="number" required min="0" max="9999999999.99" step="0.01" value="<?= esc($value('price', '0'), 'attr') ?>">
                </div>
                <div class="col-6 col-sm-4">
                    <label class="form-label" for="stock">Stok</label>
                    <input class="form-control" id="stock" name="stock" type="number" required min="0" max="4294967295" step="1" value="<?= esc($value('stock', '0'), 'attr') ?>">
                </div>
                <div class="col-12 col-sm-4">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status" required>
                        <?php foreach (ProductModel::STATUSES as $status => $label): ?>
                            <option value="<?= esc($status, 'attr') ?>"<?= $value('status', ProductModel::AVAILABLE) === $status ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <?php if ($remaining > 0): ?>
                    <div class="col-12">
                        <label class="form-label" for="photos">Tambahkan foto</label>
                        <input class="form-control" id="photos" name="photos[]" type="file" multiple
                               accept=".jpg,.jpeg,.png,.webp" data-photo-limit="<?= $remaining ?>"
                               data-photo-bytes="<?= $photoBytes ?>" data-request-bytes="<?= $requestBytes ?>"
                               aria-describedby="photo-help">
                        <div id="photo-help" class="form-text">
                            JPG, PNG, atau WebP. Maksimal <?= esc(ProductUploadLimits::label($photoBytes)) ?> per foto dan <?= $remaining ?> foto tambahan.
                            <?php if ($requestBytes > 0): ?>
                                Batas total formulir, termasuk foto, <?= esc(ProductUploadLimits::label($requestBytes)) ?>.
                                Unggah bertahap jika perlu.
                            <?php endif ?>
                        </div>
                        <ul class="management-gallery list-unstyled mt-3 mb-0" id="photo-preview" aria-label="Pratinjau unggahan" hidden></ul>
                    </div>
                <?php endif ?>
            </div>
            <div class="mt-4">
                <button class="btn store-button">Simpan produk</button>
                <a class="btn btn-link text-dark" href="<?= esc(url_to('products'), 'attr') ?>">Kembali</a>
            </div>
        </form>

        <?php if ($id !== null): ?>
            <section class="mt-5" aria-labelledby="gallery-title">
                <h2 class="h3" id="gallery-title">Galeri foto</h2>
                <?php if ($images === []): ?>
                    <p class="empty-state">Belum ada foto. Katalog menampilkan gambar pengganti.</p>
                <?php else: ?>
                    <ul class="management-gallery list-unstyled">
                        <?php foreach ($images as $index => $image): ?>
                            <li class="management-photo">
                                <?= view('components/photo', [
                                    'image' => $image['demo_frame'] === null ? null : $image['filename'],
                                    'frame' => $image['demo_frame'],
                                    'photoUrl' => $image['demo_frame'] === null ? url_to('manage-photo', $image['id_image']) : null,
                                    'description' => 'Foto ' . ($index + 1) . ' ' . $product['name'],
                                    'eager' => false,
                                ]) ?>
                                <div class="d-flex flex-wrap align-items-center gap-2 p-2">
                                    <?php if ($image['is_primary'] !== null): ?>
                                        <span class="badge text-bg-success">Foto utama</span>
                                    <?php else: ?>
                                        <form method="post" action="<?= esc(url_to('photo-primary', $id, $image['id_image']), 'attr') ?>">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-dark">Jadikan utama</button>
                                        </form>
                                    <?php endif ?>
                                    <form method="post" action="<?= esc(url_to('photo-delete', $id, $image['id_image']), 'attr') ?>"
                                          data-confirm="Hapus foto ini?">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-danger">Hapus foto</button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach ?>
                    </ul>
                <?php endif ?>
            </section>
        <?php endif ?>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
