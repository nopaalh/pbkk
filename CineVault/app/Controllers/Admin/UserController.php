<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ActivityLogModel;
use App\Models\UserModel;

/**
 * Admin-only user management (FR-01). Route is protected by
 * AuthFilter + RoleFilter:admin. This controller is the only place
 * (besides AuthController forcing `customer`) that may set a role,
 * and only after validating it against UserModel::ROLES.
 */
class UserController extends BaseController
{
    protected $helpers = ['form'];

    private UserModel $users;

    public function __construct()
    {
        $this->users = new UserModel();
    }

    public function index(): string
    {
        // The raw builder bypasses the model's soft-delete scope, so
        // soft-deleted users are filtered out explicitly here.
        $users = $this->users->builder('users')
            ->select('users.*, roles.role_name AS role_name')
            ->join('roles', 'roles.id = users.role_id', 'left')
            ->where('users.deleted_at', null)
            ->orderBy('users.id', 'ASC')
            ->get()->getResultArray();

        return view('admin/users/index', [
            'title' => 'Kelola Pengguna',
            'users' => $users,
            'roles' => UserModel::ROLES,
        ]);
    }

    public function create(): string
    {
        return view('admin/users/form', [
            'title' => 'Tambah Pengguna',
            'user'  => null,
            'roles' => UserModel::ROLES,
        ]);
    }

    public function store()
    {
        $roleName = trim((string) $this->request->getPost('role_name'));
        $name     = trim((string) $this->request->getPost('name'));
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        // Same validation as public registration.
        if (! in_array($roleName, UserModel::ROLES, true)) {
            return redirect()->back()->withInput()->with('error', 'Peran tidak valid.');
        }
        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama wajib diisi.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->withInput()->with('error', 'Format email tidak valid.');
        }
        if (strlen($password) < 8) {
            return redirect()->back()->withInput()->with('error', 'Kata sandi minimal 8 karakter.');
        }
        if ($this->users->emailTakenIncludingDeleted($email)) {
            return redirect()->back()->withInput()->with('error', 'Email tersebut sudah terdaftar.');
        }

        try {
            $userId = $this->users->createWithRole([
                'name'     => $name,
                'email'    => $email,
                'password' => $password,
                'phone'    => trim((string) $this->request->getPost('phone')) ?: null,
                'status'   => 'active',
            ], $roleName);
        } catch (\Throwable $e) {
            // Lost a race against the UNIQUE index: validation message, not 500.
            if (UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Email tersebut sudah terdaftar.');
            }
            throw $e;
        }

        (new ActivityLogModel())->record((int) session('user_id'), 'admin_user_created', 'Created user ' . $userId . ' as ' . $roleName, $this->request->getIPAddress());

        return redirect()->route('admin_users')->with('success', 'Pengguna berhasil dibuat.');
    }

    public function edit(int $id): string
    {
        $user = $this->users->find($id);
        if ($user === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Pengguna tidak ditemukan.');
        }
        $user['role_name'] = $this->users->roleNameFor($user);

        return view('admin/users/form', [
            'title' => 'Ubah Pengguna',
            'user'  => $user,
            'roles' => UserModel::ROLES,
        ]);
    }

    public function update(int $id)
    {
        $user = $this->users->find($id);
        if ($user === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Pengguna tidak ditemukan.');
        }

        $name     = trim((string) $this->request->getPost('name'));
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $roleName = trim((string) $this->request->getPost('role_name'));
        $status   = $this->request->getPost('status');
        $password = (string) $this->request->getPost('password');

        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama wajib diisi.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->withInput()->with('error', 'Format email tidak valid.');
        }
        // The edit form shows email as editable, so it must really change —
        // with the same uniqueness rule as registration (incl. soft-deleted).
        if ($this->users->emailTakenIncludingDeleted($email, $id)) {
            return redirect()->back()->withInput()->with('error', 'Email tersebut sudah terdaftar.');
        }
        if ($password !== '' && strlen($password) < 8) {
            return redirect()->back()->withInput()->with('error', 'Kata sandi minimal 8 karakter.');
        }
        if (! in_array($status, ['active', 'inactive'], true)) {
            return redirect()->back()->withInput()->with('error', 'Status tidak valid.');
        }

        // Self-protection: an admin must not lock themselves out.
        if ((int) session('user_id') === $id) {
            $currentRole = $this->users->roleNameFor($user);
            if ($roleName !== '' && $roleName !== $currentRole) {
                return redirect()->back()->withInput()->with('error', 'Anda tidak dapat mengubah peran akun sendiri.');
            }
            if ($status === 'inactive') {
                return redirect()->back()->withInput()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
            }
        }

        $data = [
            'name'   => $name,
            'email'  => $email,
            'phone'  => trim((string) $this->request->getPost('phone')) ?: null,
            'status' => $status,
        ];

        if ($password !== '') {
            $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        }

        try {
            $this->users->update($id, $data);
        } catch (\Throwable $e) {
            if (UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Email tersebut sudah terdaftar.');
            }
            throw $e;
        }

        if (in_array($roleName, UserModel::ROLES, true)) {
            $this->users->changeRole($id, $roleName);
        }

        (new ActivityLogModel())->record((int) session('user_id'), 'admin_user_updated', 'Updated user ' . $id, $this->request->getIPAddress());

        return redirect()->route('admin_users')->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        if ((int) session('user_id') === $id) {
            return redirect()->route('admin_users')->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        $this->users->delete($id); // soft delete (users.deleted_at)

        (new ActivityLogModel())->record((int) session('user_id'), 'admin_user_deleted', 'Deleted user ' . $id, $this->request->getIPAddress());

        return redirect()->route('admin_users')->with('success', 'Pengguna berhasil dihapus.');
    }
}
