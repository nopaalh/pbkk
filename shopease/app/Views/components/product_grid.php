<?php if ($products === []): ?>
    <p class="empty-state"><?= esc($emptyMessage) ?></p>
<?php else: ?>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
        <?php foreach ($products as $product): ?>
            <div class="col">
                <article class="product-card h-100" data-product="<?= esc($product['slug'], 'attr') ?>">
                    <?= view('components/photo', [
                        'image' => $product['demo_frame'] === null ? null : $product['filename'],
                        'frame' => $product['demo_frame'],
                        'photoUrl' => $product['id_image'] !== null && $product['demo_frame'] === null
                            ? url_to('catalog-photo', $product['id_image']) : null,
                        'description' => $product['name'],
                        'eager' => false,
                    ]) ?>
                    <div class="product-info">
                        <p class="product-category"><?= esc($categories[$product['category']]['name'] ?? 'Produk') ?></p>
                        <h3><?= esc($product['name']) ?></h3>
                        <p class="product-price">Rp<?= number_format((float) $product['price'], fmod((float) $product['price'], 1.0) === 0.0 ? 0 : 2, ',', '.') ?></p>
                        <?php if ((int) $product['stock'] === 0): ?>
                            <span class="badge text-bg-danger">Habis</span>
                        <?php endif ?>
                    </div>
                </article>
            </div>
        <?php endforeach ?>
    </div>
<?php endif ?>
