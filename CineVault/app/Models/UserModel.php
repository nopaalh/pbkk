<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['name', 'email', 'password', 'phone', 'status', 'reset_token', 'reset_expires_at'];
    protected $useTimestamps    = true;
    protected $useSoftDeletes = true;
    protected $deletedField  = 'deleted_at';
    protected $skipValidation = true;

    public const ROLES = ['admin', 'cinema_manager', 'usher', 'customer'];

    /** Role name for a user row (fresh lookup, never trusted from session input). */
    public function roleNameFor(array $user): ?string
    {
        if (! isset($user['role_id'])) {
            return null;
        }
        $role = $this->db->table('roles')->where('id', (int) $user['role_id'])->get()->getRowArray();

        return $role['role_name'] ?? null;
    }

    public function findByEmail(string $email): ?array
    {
        $user = $this->where('email', strtolower(trim($email)))->first();

        return $user === null ? null : $user;
    }

    /**
     * Emails stay reserved forever, including soft-deleted accounts:
     * the UNIQUE index still sees deleted rows, so duplicate checks must
     * include them or registration dies with a raw UNIQUE exception.
     */
    public function emailTakenIncludingDeleted(string $email, ?int $excludeUserId = null): bool
    {
        $builder = $this->db->table('users')
            ->where('email', strtolower(trim($email)));
        if ($excludeUserId !== null) {
            $builder->where('id !=', $excludeUserId);
        }

        return $builder->get()->getRowArray() !== null;
    }

    /** Active cinema_manager accounts (valid owners for admin-created data). */
    public function activeManagers(): array
    {
        return $this->db->table('users')
            ->select('users.id, users.name, users.email')
            ->join('roles', 'roles.id = users.role_id')
            ->where('roles.role_name', 'cinema_manager')
            ->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->orderBy('users.name', 'ASC')
            ->get()->getResultArray();
    }

    /** True when a DB exception is a UNIQUE/duplicate-key violation (race-safe check). */
    public static function isUniqueViolation(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'unique')
            || str_contains($message, 'duplicate')
            || str_contains($message, '1062');
    }

    /**
     * Server-side insert that sets role_id explicitly.
     * role_id is intentionally absent from $allowedFields so form input can
     * never escalate privileges; callers must pass a validated role name.
     */
    public function createWithRole(array $data, string $roleName): int
    {
        $role = $this->db->table('roles')->where('role_name', $roleName)->get()->getRowArray();
        if ($role === null) {
            throw new \InvalidArgumentException('Unknown role: ' . $roleName);
        }
        $data['role_id'] = (int) $role['id'];
        $data['email']   = strtolower(trim((string) ($data['email'] ?? '')));
        if (isset($data['password']) && ! str_starts_with((string) $data['password'], '$2y$')) {
            $data['password'] = password_hash((string) $data['password'], PASSWORD_DEFAULT);
        }
        $this->db->table($this->table)->insert($data);

        return (int) $this->db->insertID();
    }

    /** Change a user's role server-side (admin UserController only). */
    public function changeRole(int $userId, string $roleName): bool
    {
        $role = $this->db->table('roles')->where('role_name', $roleName)->get()->getRowArray();
        if ($role === null) {
            return false;
        }

        return $this->db->table($this->table)->where('id', $userId)
            ->update(['role_id' => (int) $role['id']]);
    }

}
