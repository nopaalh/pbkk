<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Cookie;
use Config\Session;

final class AuthController extends BaseController
{
    public function register(): ResponseInterface
    {
        return $this->showForm('register', 'Daftar');
    }

    public function store(): ResponseInterface
    {
        if ($account = $this->accountRoute()) {
            return redirect()->route($account);
        }

        $details = $this->readFields(['name', 'email', 'phone', 'address']);
        $details = array_map('trim', $details);
        $details['email'] = strtolower($details['email']);
        $passwords = $this->readFields(['password', 'password_confirm']);

        $valid = $this->validateData($details + $passwords, [
            'name' => ['label' => 'Nama lengkap', 'rules' => 'required|max_length[100]'],
            'email' => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[100]'],
            'phone' => ['label' => 'Nomor telepon', 'rules' => 'permit_empty|max_length[20]|regex_match[/^\+?[0-9][0-9 ()-]*$/D]'],
            'address' => ['label' => 'Alamat', 'rules' => 'permit_empty|max_length[1000]'],
            'password' => ['label' => 'Kata sandi', 'rules' => 'required|min_length[8]'],
            'password_confirm' => ['label' => 'Konfirmasi kata sandi', 'rules' => 'required|matches[password]'],
        ], [
            'name' => ['required' => 'Masukkan nama lengkap.', 'max_length' => 'Nama lengkap maksimal 100 karakter.'],
            'email' => ['required' => 'Masukkan email.', 'valid_email' => 'Masukkan alamat email yang valid.', 'max_length' => 'Email maksimal 100 karakter.'],
            'phone' => ['max_length' => 'Nomor telepon maksimal 20 karakter.', 'regex_match' => 'Masukkan nomor telepon yang valid.'],
            'address' => ['max_length' => 'Alamat maksimal 1.000 karakter.'],
            'password' => ['required' => 'Masukkan kata sandi.', 'min_length' => 'Kata sandi minimal 8 karakter.'],
            'password_confirm' => ['required' => 'Ulangi kata sandi.', 'matches' => 'Konfirmasi kata sandi harus sama.'],
        ]);

        $errors = $valid ? [] : $this->validator->getErrors();
        $password = $passwords['password'];
        if (!$this->isHashable($password)) {
            $errors['password'] = 'Kata sandi terlalu panjang atau mengandung karakter yang tidak didukung.';
        }
        if ($errors !== []) {
            return $this->formError('register', $details, $errors);
        }

        $users = model(UserModel::class);
        if ($users->findByEmail($details['email']) !== null || !$users->createCustomer([
            'name' => $details['name'],
            'email' => $details['email'],
            'phone' => $details['phone'] === '' ? null : $details['phone'],
            'address' => $details['address'] === '' ? null : $details['address'],
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ])) {
            return $this->formError('register', $details, ['email' => 'Email ini sudah terdaftar.']);
        }

        return redirect()->route('login')->with('authSuccess', 'Akun berhasil dibuat. Silakan masuk.');
    }

    public function login(): ResponseInterface
    {
        return $this->showForm('login', 'Masuk');
    }

    public function authenticate(): ResponseInterface
    {
        if ($account = $this->accountRoute()) {
            return redirect()->route($account);
        }

        $throttler = service('throttler');
        $key = 'shopease-login-' . hash('sha256', $this->request->getIPAddress());
        if (!$throttler->check($key, 10, 60)) {
            return $this->showForm('login', 'Masuk', ['login' => 'Terlalu banyak percobaan. Coba lagi sebentar.'])
                ->setStatusCode(429)
                ->setHeader('Retry-After', (string) max(1, $throttler->getTokenTime()));
        }

        $fields = $this->readFields(['email', 'password']);
        $email = strtolower(trim($fields['email']));
        $password = $fields['password'];
        if (strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) && $this->isHashable($password)) {
            $user = model(UserModel::class)->findByEmail($email);
            if ($user !== null && in_array($user['role'], UserModel::ROLES, true) && password_verify($password, $user['password'])) {
                session()->regenerate(true);
                session()->set([
                    'isLoggedIn' => true,
                    'user_id' => (int) $user['id_user'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                ]);

                return redirect()->route('account-' . $user['role']);
            }
        }

        return $this->formError('login', ['email' => $email], ['login' => 'Email atau kata sandi salah.']);
    }

    public function logout(): ResponseInterface
    {
        session()->remove(['isLoggedIn', 'user_id', 'name', 'email', 'role']);
        session()->destroy();

        $cookie = config(Cookie::class);

        return redirect()->route('login')->deleteCookie(config(Session::class)->cookieName, $cookie->domain, $cookie->path);
    }

    private function readFields(array $names): array
    {
        $fields = [];
        foreach ($names as $name) {
            $value = $this->request->getPost($name);
            $fields[$name] = is_string($value) ? $value : '';
        }

        return $fields;
    }

    private function isHashable(string $password): bool
    {
        return strlen($password) <= 72 && !str_contains($password, "\0");
    }

    private function accountRoute(): ?string
    {
        $role = session()->get('role');

        return session()->get('isLoggedIn') === true && in_array($role, UserModel::ROLES, true)
            ? 'account-' . $role
            : null;
    }

    private function formError(string $route, array $fields, array $errors): ResponseInterface
    {
        $fields = array_map(static fn (string $value): string => mb_substr($value, 0, 1000), $fields);

        return redirect()->route($route)->with('authFields', $fields)->with('authErrors', $errors);
    }

    private function showForm(string $page, string $title, array $errors = []): ResponseInterface
    {
        if ($account = $this->accountRoute()) {
            return redirect()->route($account);
        }

        return $this->response->noCache()->setBody(view('auth/' . $page, [
            'page' => $page,
            'title' => $title,
            'fields' => session()->getFlashdata('authFields') ?? [],
            'errors' => $errors ?: (session()->getFlashdata('authErrors') ?? []),
            'success' => session()->getFlashdata('authSuccess'),
        ]));
    }
}
