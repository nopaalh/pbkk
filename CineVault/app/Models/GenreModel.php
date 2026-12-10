<?php

namespace App\Models;

use CodeIgniter\Model;

class GenreModel extends Model
{
    protected $table            = 'genres';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['genre_name', 'slug', 'description'];
    protected $useTimestamps    = true;
    protected $skipValidation   = true;

    public function slugTaken(string $slug, ?int $excludeId = null): bool
    {
        $builder = $this->db->table('genres')->where('slug', $slug);
        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        return $builder->get()->getRowArray() !== null;
    }

    public function nameTaken(string $name, ?int $excludeId = null): bool
    {
        $builder = $this->db->table('genres')->where('genre_name', $name);
        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        return $builder->get()->getRowArray() !== null;
    }

    /** Unique slug for a genre name: base slug, then -2, -3, ... when taken. */
    public function uniqueSlug(string $name, ?int $excludeId = null): string
    {
        $base = url_title($name, '-', true) ?: 'genre';
        $slug = $base;
        $i    = 1;
        while ($this->slugTaken($slug, $excludeId)) {
            $i++;
            $slug = $base . '-' . $i;
        }

        return $slug;
    }
}
