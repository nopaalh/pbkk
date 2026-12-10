<?php

namespace App\Models;

use CodeIgniter\Model;

class StudioUsherModel extends Model
{
    protected $table            = 'studio_ushers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['studio_id', 'usher_id', 'assigned_at'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    /** Sprint 4 contract: check-in is only for ushers assigned to the studio. */
    public function isUsherAssigned(int $usherId, int $studioId): bool
    {
        return $this->where('usher_id', $usherId)->where('studio_id', $studioId)->first() !== null;
    }

    /** @return list<int> */
    public function studioIdsForUsher(int $usherId): array
    {
        $rows = $this->where('usher_id', $usherId)->findAll();

        return array_map(static fn (array $row): int => (int) $row['studio_id'], $rows);
    }

}
