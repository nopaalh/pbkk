<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'HomeController::index', ['as' => 'home']);
$routes->get('katalog', 'CatalogController::index', ['as' => 'catalog']);
$routes->get('about', 'HomeController::about', ['as' => 'about']);
$routes->get('contact', 'HomeController::contact', ['as' => 'contact']);

$routes->get('register', 'AuthController::register', ['as' => 'register']);
$routes->post('register', 'AuthController::store', ['as' => 'register-submit']);
$routes->get('login', 'AuthController::login', ['as' => 'login']);
$routes->post('login', 'AuthController::authenticate', ['as' => 'login-submit']);
$routes->post('logout', 'AuthController::logout', ['as' => 'logout']);

$routes->get('customer', 'AccountController::index', ['as' => 'account-customer', 'filter' => 'auth:customer']);
$routes->get('admin', 'AccountController::index', ['as' => 'account-admin', 'filter' => 'auth:admin']);
$routes->get('operator', 'AccountController::index', ['as' => 'account-operator', 'filter' => 'auth:operator']);

$routes->addPlaceholder('catalogId', '[0-9]{1,10}');
$routes->get('katalog/foto/(:catalogId)', 'ProductPhotoController::catalog/$1', ['as' => 'catalog-photo']);

$routes->group('admin', ['filter' => 'auth:admin,operator'], static function (RouteCollection $routes): void {
    $routes->get('categories', 'Admin\CategoryController::index', ['as' => 'categories']);
    $routes->get('categories/new', 'Admin\CategoryController::create', ['as' => 'category-create']);
    $routes->post('categories', 'Admin\CategoryController::save', ['as' => 'category-store']);
    $routes->get('categories/(:catalogId)/edit', 'Admin\CategoryController::edit/$1', ['as' => 'category-edit']);
    $routes->post('categories/(:catalogId)', 'Admin\CategoryController::save/$1', ['as' => 'category-update']);
    $routes->post('categories/(:catalogId)/delete', 'Admin\CategoryController::delete/$1', ['as' => 'category-delete']);

    $routes->get('products', 'Admin\ProductController::index', ['as' => 'products']);
    $routes->get('products/new', 'Admin\ProductController::create', ['as' => 'product-create']);
    $routes->post('products', 'Admin\ProductController::save', ['as' => 'product-store']);
    $routes->get('products/(:catalogId)/edit', 'Admin\ProductController::edit/$1', ['as' => 'product-edit']);
    $routes->post('products/(:catalogId)', 'Admin\ProductController::save/$1', ['as' => 'product-update']);
    $routes->post('products/(:catalogId)/delete', 'Admin\ProductController::delete/$1', ['as' => 'product-delete']);
    $routes->get('products/photos/(:catalogId)', 'ProductPhotoController::manage/$1', ['as' => 'manage-photo']);
    $routes->post('products/(:catalogId)/photos/(:catalogId)/primary', 'Admin\ProductController::makePrimary/$1/$2', ['as' => 'photo-primary']);
    $routes->post('products/(:catalogId)/photos/(:catalogId)/delete', 'Admin\ProductController::deleteImage/$1/$2', ['as' => 'photo-delete']);
});
