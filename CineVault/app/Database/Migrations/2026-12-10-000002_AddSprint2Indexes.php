<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sprint 2: composite indexes for showtime conflict checks and the
 * public movie catalog. Indexes only; no schema shape change, so
 * upgrading a Sprint 1 database keeps all existing data.
 */
class AddSprint2Indexes extends Migration
{
    public function up(): void
    {
        $this->forge->addKey(['studio_id', 'show_date', 'start_time'], false, false, 'idx_showtimes_studio_date_start');
        $this->forge->processIndexes('showtimes');

        $this->forge->addKey(['status', 'genre_id'], false, false, 'idx_movies_status_genre');
        $this->forge->processIndexes('movies');
    }

    public function down(): void
    {
        // On MySQL the composite index is the one backing the studio_id
        // foreign key, so it cannot be dropped until a replacement
        // single-column index on studio_id exists. Add that replacement
        // first (kept after rollback; harmless next to the composite
        // when up() runs again), then drop the composite indexes.
        $hasReplacement = false;
        foreach ($this->db->getIndexData('showtimes') as $name => $index) {
            $indexName = (string) ($index->name ?? $name);
            if (str_ends_with($indexName, 'idx_showtimes_studio_id')) {
                $hasReplacement = true;
                break;
            }
        }
        if (! $hasReplacement) {
            $this->forge->addKey(['studio_id'], false, false, 'idx_showtimes_studio_id');
            $this->forge->processIndexes('showtimes');
        }

        // Index names were created verbatim (no DB prefix), so do not
        // let forge prepend the connection prefix in dropKey().
        $this->forge->dropKey('showtimes', 'idx_showtimes_studio_date_start', false);
        $this->forge->dropKey('movies', 'idx_movies_status_genre', false);
    }
}
