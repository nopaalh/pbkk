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
