<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Model;

final class UserModel extends Model
{
    public const ROLES = ['customer', 'admin', 'operator'];

    protected $table = 'users';
    protected $primaryKey = 'id_user';
    protected $returnType = 'array';
    protected $allowedFields = ['name', 'email', 'password', 'phone', 'address'];
    protected $useTimestamps = true;

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    public function createCustomer(array $data): bool
    {
        try {
            if ($this->insert($data) !== false) {
                return true;
            }
        } catch (DatabaseException $failure) {
            // The unique index also covers simultaneous registrations.
            if ($this->findByEmail($data['email']) !== null) {
                return false;
            }

            throw $failure;
        }

        if ($this->findByEmail($data['email']) !== null) {
            return false;
        }

        throw new DatabaseException('ShopEase could not store the customer account.');
    }
}
