<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ProductModel extends Model
{
    public const AVAILABLE = 'tersedia';
    public const UNAVAILABLE = 'tidak_tersedia';
    public const STATUSES = [self::AVAILABLE => 'Tersedia', self::UNAVAILABLE => 'Tidak Tersedia'];

    protected $table = 'products';
    protected $primaryKey = 'id_product';
    protected $allowedFields = ['id_category', 'name', 'slug', 'description', 'price', 'stock', 'status', 'version'];
    protected $useTimestamps = true;

    public function catalogProducts(?int $limit = null): array
    {
        return $this->select('products.*, categories.slug AS category, product_images.id_image, product_images.filename, product_images.demo_frame')
            ->join('categories', 'categories.id_category = products.id_category')
            ->join('product_images', 'product_images.id_product = products.id_product AND product_images.is_primary = 1', 'left')
            ->where('products.status', self::AVAILABLE)
            ->orderBy('products.created_at', 'DESC')
            ->orderBy('products.name', 'ASC')
            ->orderBy('products.id_product', 'ASC')
            ->findAll($limit);
    }
}
