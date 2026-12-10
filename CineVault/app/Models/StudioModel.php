<?php

namespace App\Models;

use CodeIgniter\Model;

class StudioModel extends Model
{
    protected $table            = 'studios';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['studio_name', 'branch_name', 'studio_type', 'rows_count', 'cols_count', 'manager_id', 'status'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    /**
     * Studio list scoped to the actor (Sprint 1 rule):
     * admin sees every studio; cinema_manager only studios they own
     * (studios.manager_id = their user id). Other roles see none.
     */
    public function forActor(int $userId, string $roleName): array
    {
        if ($roleName === 'admin') {
            return $this->orderBy('id', 'ASC')->findAll();
        }
        if ($roleName === 'cinema_manager') {
            return $this->where('manager_id', $userId)->orderBy('id', 'ASC')->findAll();
        }

        return [];
    }

    public function ownsStudio(int $studioId, int $managerId): bool
    {
        return $this->where('id', $studioId)->where('manager_id', $managerId)->first() !== null;
    }

    public const TYPES = ['Regular', 'Dolby Atmos', 'IMAX', 'Premiere'];
    public const STATUSES = ['active', 'inactive'];

    /** One studio the actor may manage (admin: any), or null. */
    public function findOwned(int $id, int $userId, string $roleName): ?array
    {
        $builder = $this->where('id', $id);
        if ($roleName === 'cinema_manager') {
            $builder->where('manager_id', $userId);
        }

        return $builder->first();
    }

    /** Active studios for the public page. */
    public function activeStudios(): array
    {
        return $this->where('status', 'active')->orderBy('studio_name', 'ASC')->findAll();
    }
}
