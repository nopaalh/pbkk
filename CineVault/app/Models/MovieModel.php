<?php

namespace App\Models;

use CodeIgniter\Model;

class MovieModel extends Model
{
    protected $table            = 'movies';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['manager_id', 'genre_id', 'title', 'slug', 'synopsis', 'duration_minutes', 'age_rating', 'director', 'poster', 'release_date', 'status'];
    protected $useTimestamps    = true;
    protected $useSoftDeletes   = true;
    protected $deletedField     = 'deleted_at';
    protected $skipValidation   = true;

    public const STATUSES     = ['coming_soon', 'now_showing', 'archived'];
    public const AGE_RATINGS  = ['SU', '13+', '17+', '21+'];
    /** Statuses shown in the public catalog. Archived movies never appear. */
    public const PUBLIC_STATUSES = ['now_showing', 'coming_soon'];

    /**
     * Public catalog list. Archived and soft-deleted movies are excluded.
     * $filters keys: q (title/director search), genre_id, age_rating, status.
     */
    public function catalogList(array $filters = []): array
    {
        $builder = $this->select('movies.*, genres.genre_name AS genre_name')
            ->join('genres', 'genres.id = movies.genre_id', 'left')
            ->whereIn('movies.status', self::PUBLIC_STATUSES)
            ->where('movies.deleted_at', null);

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, self::PUBLIC_STATUSES, true)) {
            $builder->where('movies.status', $status);
        }
        if (! empty($filters['genre_id'])) {
            $builder->where('movies.genre_id', (int) $filters['genre_id']);
        }
        if (in_array((string) ($filters['age_rating'] ?? ''), self::AGE_RATINGS, true)) {
            $builder->where('movies.age_rating', (string) $filters['age_rating']);
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $builder->groupStart()
                ->like('movies.title', $q)
                ->orLike('movies.director', $q)
                ->groupEnd();
        }

        return $builder->orderBy('movies.title', 'ASC')->findAll();
    }

    /** One published movie by slug for the public detail page (or null). */
    public function findPublishedBySlug(string $slug): ?array
    {
        $row = $this->select('movies.*, genres.genre_name AS genre_name')
            ->join('genres', 'genres.id = movies.genre_id', 'left')
            ->where('movies.slug', $slug)
            ->whereIn('movies.status', self::PUBLIC_STATUSES)
            ->where('movies.deleted_at', null)
            ->first();

        return $row === null ? null : $row;
    }

    /**
     * Slugs stay reserved forever, including rows that were soft-deleted:
     * the UNIQUE index still sees them, so checks must include them.
     */
    public function slugTakenIncludingDeleted(string $slug, ?int $excludeId = null): bool
    {
        $builder = $this->db->table('movies')->where('slug', $slug);
        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        return $builder->get()->getRowArray() !== null;
    }

    /** Unique slug for a title: base slug, then -2, -3, ... when taken. */
    public function uniqueSlug(string $title, ?int $excludeId = null): string
    {
        $base = url_title($title, '-', true) ?: 'film';
        $slug = $base;
        $i    = 1;
        while ($this->slugTakenIncludingDeleted($slug, $excludeId)) {
            $i++;
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    /** Movie owned by this actor (admin: any). manager scope is server-side. */
    public function findOwned(int $id, int $userId, string $roleName): ?array
    {
        $builder = $this->where('id', $id);
        if ($roleName === 'cinema_manager') {
            $builder->where('manager_id', $userId);
        }

        return $builder->first();
    }
}
