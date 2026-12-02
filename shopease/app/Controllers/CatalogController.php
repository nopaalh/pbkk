<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\CategoryModel;
use App\Models\ProductModel;

final class CatalogController extends BaseController
{
    public function index(): string
    {
        $productsByCategory = [];

        foreach (model(ProductModel::class)->catalogProducts() as $product) {
            $productsByCategory[$product['category']][] = $product;
        }

        return view('frontend/catalog', [
            'page' => 'catalog',
            'title' => 'Katalog',
            'categories' => model(CategoryModel::class)->catalogCategories(),
            'productsByCategory' => $productsByCategory,
        ]);
    }
}
