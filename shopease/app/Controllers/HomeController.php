<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\CategoryModel;
use App\Models\ProductModel;

final class HomeController extends BaseController
{
    public function index(): string
    {
        return view('frontend/home', [
            'page' => 'home',
            'title' => 'Beranda',
            'categories' => model(CategoryModel::class)->catalogCategories(),
            'latest' => model(ProductModel::class)->catalogProducts(3),
        ]);
    }

    public function about(): string
    {
        return view('frontend/about', ['page' => 'about', 'title' => 'Tentang']);
    }

    public function contact(): string
    {
        return view('frontend/contact', ['page' => 'contact', 'title' => 'Kontak']);
    }
}
