<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Public catalog (FR-02)
$routes->get('/', 'Home::index', ['as' => 'home']);
$routes->get('/movies', 'CatalogController::movies', ['as' => 'movies']);
$routes->get('/movies/(:segment)/poster', 'CatalogController::poster/$1', ['as' => 'movie_poster']);
$routes->get('/movies/(:segment)', 'CatalogController::movie/$1', ['as' => 'movie_detail']);
$routes->get('/studios', 'CatalogController::studios', ['as' => 'public_studios']);

// FR-01 Auth (registration always creates a customer)
$routes->get('/login', 'AuthController::loginForm', ['as' => 'login']);
$routes->post('/login', 'AuthController::authenticate', ['as' => 'authenticate']);
$routes->get('/register', 'AuthController::registerForm', ['as' => 'register']);
$routes->post('/register', 'AuthController::attemptRegister', ['as' => 'register.store']);
$routes->match(['GET', 'POST'], '/logout', 'AuthController::logout', ['as' => 'logout']);
$routes->get('/forgot-password', 'AuthController::forgotForm', ['as' => 'forgot']);
$routes->post('/forgot-password', 'AuthController::requestReset', ['as' => 'forgot.request']);

// Sprint 3 seat map (FR-04): public for bookable showtimes, no customer data.
$routes->get('/showtimes/(:num)/seats', 'BookingController::seatMap/$1', ['as' => 'showtime_seats']);

// Customer reservations: login + customer role only, CSRF on POST.
$routes->post('/customer/bookings', 'BookingController::reserve', [
    'as' => 'customer_bookings.store', 'filter' => ['auth', 'role:customer'],
]);
$routes->post('/customer/bookings/(:num)/cancel', 'BookingController::cancel/$1', [
    'as' => 'customer_bookings.cancel', 'filter' => ['auth', 'role:customer'],
]);

// Sprint 4 customer payments (FR-05): create a Pending reference from
// the UI, then sandbox-confirm it. Simulation only, no gateway.
$routes->post('/customer/bookings/(:num)/payments', 'PaymentController::store/$1', [
    'as' => 'customer_payments.store', 'filter' => ['auth', 'role:customer'],
]);
$routes->post('/customer/payments/(:num)/simulate', 'PaymentController::simulate/$1', [
    'as' => 'customer_payments.simulate', 'filter' => ['auth', 'role:customer'],
]);

// Sprint 4 e-tickets (FR-06): owner-only list/detail/QR/PDF.
$routes->get('/customer/tickets', 'TicketController::index', [
    'as' => 'customer_tickets', 'filter' => ['auth', 'role:customer'],
]);
$routes->get('/customer/tickets/(:segment)/pdf', 'TicketController::pdf/$1', [
    'as' => 'customer_ticket_pdf', 'filter' => ['auth', 'role:customer'],
]);
$routes->get('/customer/tickets/(:segment)', 'TicketController::show/$1', [
    'as' => 'customer_ticket_detail', 'filter' => ['auth', 'role:customer'],
]);

// Sprint 4 signed payment webhook (FR-05): no auth filter, CSRF-exempt
// via Filters globals; authenticity is the HMAC signature itself.
$routes->post('/webhooks/payment', 'PaymentController::webhook', ['as' => 'payment_webhook']);

// Authenticated shells by role
$routes->get('/customer/dashboard', 'DashboardController::customer', [
    'as' => 'customer_dashboard', 'filter' => ['auth', 'role:customer'],
]);

// Sprint 4 contract: check-in is for assigned ushers only (role:usher).
$routes->get('/usher/checkin', 'CheckInController::index', [
    'as' => 'usher_checkin', 'filter' => ['auth', 'role:usher'],
]);
$routes->post('/usher/checkin/scan', 'CheckInController::scan', [
    'as' => 'usher_checkin_scan', 'filter' => ['auth', 'role:usher'],
]);

$routes->group('admin', ['filter' => ['auth', 'role:admin,cinema_manager']], static function ($routes) {
    $routes->get('dashboard', 'DashboardController::admin', ['as' => 'admin_dashboard']);

    // Sprint 2 catalog management (FR-02/FR-03). Ownership is enforced
    // server-side in each controller (admin: any, manager: own only).
    $routes->get('genres', 'Admin\GenreController::index', ['as' => 'admin_genres']);
    $routes->get('genres/create', 'Admin\GenreController::create', ['as' => 'admin_genres.create']);
    $routes->post('genres', 'Admin\GenreController::store', ['as' => 'admin_genres.store']);
    $routes->get('genres/(:num)/edit', 'Admin\GenreController::edit/$1', ['as' => 'admin_genres.edit']);
    $routes->post('genres/(:num)/update', 'Admin\GenreController::update/$1', ['as' => 'admin_genres.update']);
    $routes->post('genres/(:num)/delete', 'Admin\GenreController::delete/$1', ['as' => 'admin_genres.delete']);

    $routes->get('movies', 'Admin\MovieController::index', ['as' => 'admin_movies']);
    $routes->get('movies/create', 'Admin\MovieController::create', ['as' => 'admin_movies.create']);
    $routes->post('movies', 'Admin\MovieController::store', ['as' => 'admin_movies.store']);
    $routes->get('movies/(:num)/edit', 'Admin\MovieController::edit/$1', ['as' => 'admin_movies.edit']);
    $routes->post('movies/(:num)/update', 'Admin\MovieController::update/$1', ['as' => 'admin_movies.update']);
    $routes->post('movies/(:num)/delete', 'Admin\MovieController::delete/$1', ['as' => 'admin_movies.delete']);

    $routes->get('studios', 'Admin\StudioController::index', ['as' => 'admin_studios']);
    $routes->get('studios/create', 'Admin\StudioController::create', ['as' => 'admin_studios.create']);
    $routes->post('studios', 'Admin\StudioController::store', ['as' => 'admin_studios.store']);
    $routes->get('studios/(:num)/edit', 'Admin\StudioController::edit/$1', ['as' => 'admin_studios.edit']);
    $routes->post('studios/(:num)/update', 'Admin\StudioController::update/$1', ['as' => 'admin_studios.update']);
    $routes->post('studios/(:num)/delete', 'Admin\StudioController::delete/$1', ['as' => 'admin_studios.delete']);

    // Sprint 4 manual payment verification queue (admin global,
    // manager: own showtimes only, enforced in the controller).
    $routes->get('payments', 'Admin\PaymentController::index', ['as' => 'admin_payments']);
    $routes->post('payments/(:num)/verify', 'Admin\PaymentController::verify/$1', ['as' => 'admin_payments.verify']);

    // Sprint 5 analytics report (FR-08). Scope comes from the session
    // actor in ReportService; exports reject invalid ranges with 400.
    $routes->get('reports', 'Admin\ReportController::index', ['as' => 'admin_reports']);
    $routes->get('reports/export/csv', 'Admin\ReportController::exportCsv', ['as' => 'admin_reports.export_csv']);
    $routes->get('reports/export/pdf', 'Admin\ReportController::exportPdf', ['as' => 'admin_reports.export_pdf']);

    $routes->get('showtimes', 'Admin\ShowtimeController::index', ['as' => 'admin_showtimes']);
    $routes->get('showtimes/create', 'Admin\ShowtimeController::create', ['as' => 'admin_showtimes.create']);
    $routes->post('showtimes', 'Admin\ShowtimeController::store', ['as' => 'admin_showtimes.store']);
    $routes->get('showtimes/(:num)/edit', 'Admin\ShowtimeController::edit/$1', ['as' => 'admin_showtimes.edit']);
    $routes->post('showtimes/(:num)/update', 'Admin\ShowtimeController::update/$1', ['as' => 'admin_showtimes.update']);
    $routes->post('showtimes/(:num)/delete', 'Admin\ShowtimeController::delete/$1', ['as' => 'admin_showtimes.delete']);
});

// Admin manages all users (admin is global, Sprint 1 rule).
// NOTE: the group 'prefix' option is a URL prefix only; it does not add a
// namespace. Handlers must name the Admin sub-namespace explicitly, like
// Admin\StudioController above, otherwise they resolve to
// App\Controllers\UserController and 404.
$routes->group('admin', ['filter' => ['auth', 'role:admin']], static function ($routes) {
    $routes->get('users', 'Admin\UserController::index', ['as' => 'admin_users']);
    $routes->get('users/create', 'Admin\UserController::create', ['as' => 'admin_users.create']);
    $routes->post('users', 'Admin\UserController::store', ['as' => 'admin_users.store']);
    $routes->get('users/(:num)/edit', 'Admin\UserController::edit/$1', ['as' => 'admin_users.edit']);
    $routes->post('users/(:num)/update', 'Admin\UserController::update/$1', ['as' => 'admin_users.update']);
    $routes->post('users/(:num)/delete', 'Admin\UserController::delete/$1', ['as' => 'admin_users.delete']);
});
