<?php

namespace App\Controllers;

use App\Models\ActivityLogModel;
use App\Models\UserModel;

/**
 * FR-01: registration, login, logout, forgot-password token request.
 * Registration always creates a `customer`; any role/role_id sent by the
 * client is ignored, and role_id is never in UserModel::$allowedFields.
 */
class AuthController extends BaseController
{
    private UserModel $users;

    protected $helpers = ['form'];

    public function __construct()
    {
        $this->users = new UserModel();
    }

    public function loginForm(): string
    {
        return view('auth/login', ['title' => 'Login']);
    }

    public function authenticate()
    {
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        // Throttle every login attempt per IP (CI4 Throttler service)
        // BEFORE any credential lookup or password_verify, so rotating
        // emails cannot bypass the limit and an exhausted allowance
        // rejects even correct credentials until the window recovers.
        $ip        = (string) $this->request->getIPAddress();
        $throttler = service('throttler');
        if (! $throttler->check('login-' . $ip, 10, MINUTE)) {
            $wait = (int) ceil($throttler->getTokenTime());

            return redirect()->back()->withInput()
                ->with('error', "Terlalu banyak percobaan login. Coba lagi dalam {$wait} detik.");
        }

        $user = $this->users->findByEmail($email);

        if ($user === null || ($user['status'] ?? '') !== 'active'
            || ! password_verify($password, (string) $user['password'])) {
            return redirect()->back()->withInput()
                ->with('error', 'Email atau kata sandi tidak valid.');
        }

        $roleName = $this->users->roleNameFor($user);

        $session = session();
        $session->regenerate(true);
        $session->set('user_id', (int) $user['id']);
        $session->set('user_name', $user['name']);
        $session->set('role_name', $roleName);

        (new ActivityLogModel())->record((int) $user['id'], 'login', 'User logged in', $this->request->getIPAddress());

        return redirect()->to($this->homeForRole($roleName))->with('success', 'Login berhasil. Selamat datang kembali.');
    }

    public function registerForm(): string
    {
        return view('auth/register', ['title' => 'Registrasi']);
    }

    public function attemptRegister()
    {
        $name     = trim((string) $this->request->getPost('name'));
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $phone    = trim((string) $this->request->getPost('phone'));
        $password = (string) $this->request->getPost('password');
        $confirm  = (string) $this->request->getPost('password_confirm');

        $errors = [];
        if ($name === '') {
            $errors[] = 'Nama wajib diisi.';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        } elseif ($this->users->emailTakenIncludingDeleted($email)) {
            // Includes soft-deleted accounts: their emails stay reserved.
            $errors[] = 'Email tersebut sudah terdaftar.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Kata sandi minimal 8 karakter.';
        } elseif ($password !== $confirm) {
            $errors[] = 'Konfirmasi kata sandi tidak cocok.';
        }

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('error', implode(' ', $errors));
        }

        // Role is forced server-side; client-sent role/role_id is ignored.
        try {
            $userId = $this->users->createWithRole([
                'name'     => $name,
                'email'    => $email,
                'password' => $password,
                'phone'    => $phone !== '' ? $phone : null,
                'status'   => 'active',
            ], 'customer');
        } catch (\Throwable $e) {
            // Lost a race against the UNIQUE index: validation message, not 500.
            if (UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Email tersebut sudah terdaftar.');
            }
            throw $e;
        }

        (new ActivityLogModel())->record($userId, 'register', 'Customer registered', $this->request->getIPAddress());

        return redirect()->route('login')->with('success', 'Registrasi berhasil. Silakan login.');
    }

    public function logout()
    {
        $userId = (int) (session('user_id') ?? 0);
        if ($userId > 0) {
            (new ActivityLogModel())->record($userId, 'logout', 'User logged out', $this->request->getIPAddress());
        }
        session()->destroy();

        return redirect()->route('login')->with('success', 'Anda telah logout.');
    }

    public function forgotForm(): string
    {
        return view('auth/forgot', ['title' => 'Lupa Kata Sandi']);
    }

    /** Generate a reset token (FR-01). The token itself is never echoed. */
    public function requestReset()
    {
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $user  = $email !== '' ? $this->users->findByEmail($email) : null;

        if ($user !== null && ($user['status'] ?? '') === 'active') {
            // Only the digest is stored; the raw token would be compared
            // via hash_equals(hash('sha256', $rawToken), $stored) at reset
            // time (full reset flow is outside Sprint 1 scope).
            $token = bin2hex(random_bytes(32));
            $this->users->update((int) $user['id'], [
                'reset_token'      => hash('sha256', $token),
                'reset_expires_at' => date('Y-m-d H:i:s', strtotime('+1 hour')),
            ]);
            (new ActivityLogModel())->record((int) $user['id'], 'forgot_password_requested', 'Reset token generated', $this->request->getIPAddress());
        }

        // Same message either way so accounts cannot be enumerated.
        return redirect()->route('forgot')->with('success', 'Jika email terdaftar, token reset telah dibuat dan berlaku 1 jam. Periksa email Anda.');
    }

    private function homeForRole(?string $roleName): string
    {
        return match ($roleName) {
            'admin'          => route_to('admin_dashboard'),
            'cinema_manager' => route_to('admin_studios'),
            'usher'          => route_to('usher_checkin'),
            default          => route_to('customer_dashboard'),
        };
    }
}
