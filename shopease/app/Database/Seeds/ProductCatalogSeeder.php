<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Models\CategoryModel;
use App\Models\ProductImageModel;
use App\Models\ProductModel;
use CodeIgniter\Database\Seeder;
use Config\DemoCatalog;
use RuntimeException;
use Throwable;

final class ProductCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $demo = config(DemoCatalog::class);
        $categories = new CategoryModel($this->db);
        $products = new ProductModel($this->db);
        $images = new ProductImageModel($this->db);
        if (! $this->db->transBegin()) {
            throw new RuntimeException('Tidak dapat memulai seeder katalog.');
        }

        try {
            $categoryIds = [];
            foreach ($demo->categories as $slug => $category) {
                $existing = $categories->where('slug', $slug)->first();
                $categoryIds[$slug] = $existing['id_category'] ?? $categories->insert($category + ['slug' => $slug]);
            }

            foreach ($demo->products as $product) {
                if ($products->where('slug', $product['id'])->first() !== null) {
                    continue;
                }
                $id = $products->insert([
                    'id_category' => $categoryIds[$product['category']],
                    'name' => $product['name'],
                    'slug' => $product['id'],
                    'price' => $product['price'],
                    'stock' => 10,
                    'status' => ProductModel::AVAILABLE,
                ]);
                if ($id === false || ! $products->builder()->where('id_product', $id)->update(['created_at' => $product['addedOn'] . ' 00:00:00'])
                    || ! $images->insert([
                        'id_product' => $id,
                        'filename' => $product['image'],
                        'demo_frame' => $product['frame'],
                        'is_primary' => 1,
                    ])) {
                    throw new RuntimeException('Tidak dapat menyimpan produk demo.');
                }
            }

            if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new RuntimeException('Tidak dapat menyelesaikan seeder katalog.');
            }
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }
}
