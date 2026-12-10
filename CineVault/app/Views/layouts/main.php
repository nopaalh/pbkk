<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title ?? 'CineVault') ?> · CineVault</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('favicon.svg') ?>">
    <link rel="alternate icon" href="<?= base_url('favicon.ico') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= base_url('assets/css/cinevault.css') ?>" rel="stylesheet">
    <script src="<?= base_url('assets/js/cinevault.js') ?>" defer></script>
</head>
<body>
<?php
$role        = (string) (session('role_name') ?? '');
$userName    = (string) (session('user_name') ?? '');
$currentPath = trim((string) uri_string(), '/');
if (str_starts_with($currentPath, 'index.php/')) {
    $currentPath = substr($currentPath, 10);
} elseif ($currentPath === 'index.php') {
    $currentPath = '';
}
$statusQuery = (string) (service('request')->getGet('status') ?? '');
$searchQuery = (string) (service('request')->getGet('q') ?? '');

$isActive = static function (string $prefix, bool $exact = false) use ($currentPath): string {
    if ($exact) {
        return $currentPath === $prefix ? ' class="is-active"' : '';
    }
    return ($currentPath === $prefix || str_starts_with($currentPath, $prefix . '/')) ? ' class="is-active"' : '';
};

$roleLabel = match ($role) {
    'admin'          => 'Super Admin',
    'cinema_manager' => 'Cinema Manager',
    'usher'          => 'Studio Usher',
    'customer'       => 'Customer',
    default          => '',
};

$initial = $userName !== '' ? strtoupper(substr($userName, 0, 1)) : 'C';

$ico = static function (string $name): string {
    return '<img class="cv-nav-icon" src="' . esc(base_url('assets/icons/' . $name . '.png')) . '" alt="" width="22" height="22">';
};
?>
<div class="cv-shell">
    <aside class="cv-sidebar" aria-label="Navigasi utama">
        <a class="cv-brand-link" href="<?= site_url('/') ?>">
            <span class="cv-brand-mark" aria-hidden="true">
                <img src="<?= base_url('favicon.svg') ?>" alt="" width="28" height="28">
            </span>
            <span class="cv-brand-text">
                <span class="cv-brand-name">CineVault</span>
                <?php if ($roleLabel !== ''): ?>
                    <span class="cv-brand-sub"><?= esc($roleLabel) ?></span>
                <?php endif; ?>
            </span>
        </a>

        <form class="cv-side-search" method="get" action="<?= route_to('movies') ?>" role="search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>
            </svg>
            <input type="search" name="q" value="<?= esc($searchQuery) ?>" placeholder="Cari film, sutradara..." aria-label="Cari film">
            <span class="cv-kbd" aria-hidden="true">/</span>
        </form>

        <nav class="cv-nav">
            <div class="cv-nav-group">Browse</div>
            <a href="<?= site_url('/') ?>"<?= $isActive('', true) ?>>
                <?= $ico('now-showing') ?>Now Showing
            </a>
            <a href="<?= route_to('movies') ?>?status=coming_soon"<?= ($currentPath === 'movies' && $statusQuery === 'coming_soon') ? ' class="is-active"' : '' ?>>
                <?= $ico('coming-soon') ?>Coming Soon
            </a>
            <a href="<?= route_to('movies') ?>"<?= ($currentPath === 'movies' && $statusQuery !== 'coming_soon') ? ' class="is-active"' : '' ?>>
                <?= $ico('catalog') ?>Katalog Film
            </a>
            <a href="<?= route_to('public_studios') ?>"<?= $isActive('studios') ?>>
                <?= $ico('studios') ?>Studios &amp; IMAX
            </a>

            <?php if ($role === 'admin' || $role === 'cinema_manager'): ?>
                <div class="cv-nav-group"><?= $role === 'admin' ? 'Admin Panel' : 'Manager Panel' ?></div>
                <a href="<?= route_to('admin_dashboard') ?>"<?= $isActive('admin/dashboard') ?>>
                    <?= $ico('dashboard') ?><?= $role === 'admin' ? 'Dashboard Admin' : 'Dashboard Analitik' ?>
                </a>
                <a href="<?= route_to('admin_movies') ?>"<?= $isActive('admin/movies') ?>>
                    <?= $ico('catalog') ?><?= $role === 'admin' ? 'Film' : 'Film Saya' ?>
                </a>
                <a href="<?= route_to('admin_genres') ?>"<?= $isActive('admin/genres') ?>>
                    <?= $ico('genres') ?>Genre
                </a>
                <a href="<?= route_to('admin_studios') ?>"<?= $isActive('admin/studios') ?>>
                    <?= $ico('studios') ?><?= $role === 'admin' ? 'Studio' : 'Studio Saya' ?>
                </a>
                <a href="<?= route_to('admin_showtimes') ?>"<?= $isActive('admin/showtimes') ?>>
                    <?= $ico('showtimes') ?><?= $role === 'admin' ? 'Jadwal Tayang' : 'Jadwal Tayang Saya' ?>
                </a>
                <a href="<?= route_to('admin_payments') ?>"<?= $isActive('admin/payments') ?>>
                    <?= $ico('payments') ?>Verifikasi Pembayaran
                </a>
                <a href="<?= route_to('admin_reports') ?>"<?= $isActive('admin/reports') ?>>
                    <?= $ico('reports') ?><?= $role === 'admin' ? 'Laporan Penjualan' : 'Laporan Saya' ?>
                </a>
                <?php if ($role === 'admin'): ?>
                    <a href="<?= route_to('admin_users') ?>"<?= $isActive('admin/users') ?>>
                        <?= $ico('users') ?>Kelola Pengguna
                    </a>
                <?php endif; ?>
            <?php elseif ($role === 'usher'): ?>
                <div class="cv-nav-group">Usher Station</div>
                <a href="<?= route_to('usher_checkin') ?>"<?= $isActive('usher/checkin') ?>>
                    <?= $ico('checkin') ?>Check-In Studio
                </a>
            <?php elseif ($role === 'customer'): ?>
                <div class="cv-nav-group">My Account</div>
                <a href="<?= route_to('customer_dashboard') ?>"<?= $isActive('customer/dashboard') ?>>
                    <?= $ico('dashboard') ?>Dashboard Saya
                </a>
                <a href="<?= route_to('customer_tickets') ?>"<?= $isActive('customer/tickets') ?>>
                    <?= $ico('tickets') ?>E-Tiket Saya
                </a>
            <?php endif; ?>
        </nav>

        <div class="cv-side-spacer"></div>

        <?php if ($role === '' || $role === 'customer'): ?>
            <div class="cv-seg-switch" aria-label="Filter status film">
                <a href="<?= route_to('movies') ?>?status=now_showing" class="<?= $statusQuery !== 'coming_soon' ? 'is-active' : '' ?>">Now Showing</a>
                <a href="<?= route_to('movies') ?>?status=coming_soon" class="<?= $statusQuery === 'coming_soon' ? 'is-active' : '' ?>">Coming Soon</a>
            </div>
        <?php endif; ?>

        <?php if ($role !== ''): ?>
            <div class="cv-side-profile">
                <span class="cv-avatar" aria-hidden="true"><?= esc($initial) ?></span>
                <div class="cv-profile-meta">
                    <div class="cv-profile-name"><?= esc($userName) ?></div>
                    <div class="cv-profile-role"><?= esc($role) ?></div>
                </div>
            </div>
            <form method="post" action="<?= route_to('logout') ?>">
                <?= csrf_field() ?>
                <button class="cv-btn secondary small full" type="submit">Logout</button>
            </form>
        <?php else: ?>
            <a class="cv-btn full" href="<?= route_to('login') ?>">Login</a>
        <?php endif; ?>
    </aside>

    <div class="cv-main">
        <header class="cv-topbar">
            <div class="cv-topbar-left">
                <button class="cv-burger" type="button" aria-label="Buka menu" onclick="document.body.classList.toggle('cv-nav-open')">☰</button>
                <div class="cv-title"><?= esc($title ?? 'CineVault') ?></div>
            </div>
            <div class="cv-topbar-right">
                <nav class="cv-top-links" aria-label="Tautan cepat">
                    <a href="<?= route_to('movies') ?>">Movies</a>
                    <a href="<?= route_to('public_studios') ?>">Studios</a>
                    <a href="<?= route_to('movies') ?>?status=now_showing">Showtimes</a>
                </nav>
                <?php if ($role === ''): ?>
                    <a class="cv-btn small" href="<?= route_to('login') ?>">Sign In</a>
                <?php elseif ($role === 'customer'): ?>
                    <a class="cv-btn small" href="<?= route_to('customer_tickets') ?>">E-Tiket Saya</a>
                <?php elseif ($role === 'usher'): ?>
                    <a class="cv-btn small" href="<?= route_to('usher_checkin') ?>">Check-In</a>
                <?php else: ?>
                    <a class="cv-btn small" href="<?= route_to('admin_dashboard') ?>">Dashboard</a>
                <?php endif; ?>
            </div>
        </header>

        <main class="cv-content">
            <?php if (session('success')): ?>
                <div class="cv-alert success"><?= esc(session('success')) ?></div>
            <?php endif; ?>
            <?php if (session('error')): ?>
                <div class="cv-alert error"><?= esc(session('error')) ?></div>
            <?php endif; ?>

            <?= $this->renderSection('content') ?>
        </main>

        <footer class="cv-footer">
            <span><strong>CineVault</strong> · Online Cinema Ticket Booking &amp; Management System</span>
            <span>CodeIgniter 4 · Interactive Seat Map · ISO/IEC 18004 QR E-Ticket</span>
        </footer>
    </div>
</div>
</body>
</html>
