<?php

namespace App\Models;

use CodeIgniter\Model;

class ActivityLogModel extends Model
{
    protected $table            = 'activity_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['user_id', 'activity', 'description', 'ip_address', 'created_at'];
    protected $useTimestamps    = false;
    protected $skipValidation = true;

    public function record(?int $userId, string $activity, ?string $description = null, ?string $ip = null): void
    {
        $this->insert([
            'user_id'     => $userId,
            'activity'    => $activity,
            'description' => $description,
            'ip_address'  => $ip,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

}
