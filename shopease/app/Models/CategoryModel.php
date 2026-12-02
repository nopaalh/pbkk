<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

final class CategoryModel extends Model
{
    protected $table = 'categories';
    protected $primaryKey = 'id_category';
    protected $allowedFields = ['name', 'slug', 'description'];
    protected $useTimestamps = true;

    public function catalogCategories(): array
    {
        return array_column($this->orderBy('id_category')->findAll(), null, 'slug');
    }
}
