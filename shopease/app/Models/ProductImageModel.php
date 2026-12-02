<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class ProductImageModel extends Model
{
    protected $table = 'product_images';
    protected $primaryKey = 'id_image';
    protected $allowedFields = ['id_product', 'filename', 'demo_frame', 'is_primary'];
    protected $useTimestamps = true;

    public function forProduct(int $productId): array
    {
        return $this->where('id_product', $productId)->orderBy('id_image')->findAll();
    }
}
