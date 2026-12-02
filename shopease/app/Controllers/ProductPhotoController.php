<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ProductImageModel;
use App\Models\ProductModel;
use App\Services\ProductPhotos;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

final class ProductPhotoController extends BaseController
{
    public function catalog(int $id): ResponseInterface
    {
        $image = model(ProductImageModel::class)
            ->select('product_images.*')
            ->join('products', 'products.id_product = product_images.id_product')
            ->where('products.status', ProductModel::AVAILABLE)
            ->where('product_images.is_primary', 1)
            ->where('product_images.id_image', $id)
            ->first();

        return $this->renderImage($image);
    }

    public function manage(int $id): ResponseInterface
    {
        return $this->renderImage(model(ProductImageModel::class)->find($id));
    }

    private function renderImage(?array $image): ResponseInterface
    {
        if ($image === null || $image['demo_frame'] !== null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $path = ProductPhotos::path($image['filename']);
        $contents = is_file($path) ? @file_get_contents($path) : false;
        if ($contents === false) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->noCache()
            ->setHeader('Content-Type', ProductPhotos::mime($image['filename']))
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($contents);
    }
}
