<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Sprint 1 demo data: 4 roles, 4 demo accounts (PRD §4.2), 2 genres,
 * 1 studio owned by the demo manager, and the demo usher assignment.
 * Idempotent: existing rows (matched by their unique keys) are reused.
 */
class CineVaultSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $roleIds = [];
        foreach ([
            ['admin', 'Global administrator'],
            ['cinema_manager', 'Manages own studios, movies, showtimes and reports'],
            ['usher', 'Studio door usher, assigned per studio'],
            ['customer', 'Books, pays and holds e-tickets'],
        ] as [$roleName, $description]) {
            $role = $this->db->table('roles')->where('role_name', $roleName)->get()->getRowArray();
            if ($role === null) {
                $this->db->table('roles')->insert([
                    'role_name'   => $roleName,
                    'description' => $description,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
                $roleIds[$roleName] = (int) $this->db->insertID();
            } else {
                $roleIds[$roleName] = (int) $role['id'];
            }
        }

        $userIds = [];
        foreach ([
            ['admin', 'Demo Admin', 'admin@cinevault.id', 'Admin123!'],
            ['cinema_manager', 'Demo Manager', 'manager@cinevault.id', 'Manager123!'],
            ['usher', 'Demo Usher', 'usher@cinevault.id', 'Usher123!'],
            ['customer', 'Demo Customer', 'customer@cinevault.id', 'Customer123!'],
        ] as [$roleName, $name, $email, $password]) {
            $user = $this->db->table('users')->where('email', $email)->get()->getRowArray();
            if ($user === null) {
                $this->db->table('users')->insert([
                    'role_id'    => $roleIds[$roleName],
                    'name'       => $name,
                    'email'      => $email,
                    'password'   => password_hash($password, PASSWORD_DEFAULT),
                    'status'     => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $userIds[$email] = (int) $this->db->insertID();
            } else {
                $userIds[$email] = (int) $user['id'];
            }
        }

        foreach ([
            ['genre_name' => 'Drama', 'slug' => 'drama', 'description' => 'Demo genre'],
            ['genre_name' => 'Action', 'slug' => 'action', 'description' => 'Demo genre'],
        ] as $genre) {
            $exists = $this->db->table('genres')->where('slug', $genre['slug'])->get()->getRowArray();
            if ($exists === null) {
                $this->db->table('genres')->insert($genre + ['created_at' => $now, 'updated_at' => $now]);
            }
        }

        $studio = $this->db->table('studios')->where('studio_name', 'Studio 1')->get()->getRowArray();
        if ($studio === null) {
            $this->db->table('studios')->insert([
                'studio_name' => 'Studio 1',
                'branch_name' => 'CineVault Central',
                'studio_type' => 'Regular',
                'rows_count'  => 6,
                'cols_count'  => 8,
                'manager_id'  => $userIds['manager@cinevault.id'],
                'status'      => 'active',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $studioId = (int) $this->db->insertID();
        } else {
            $studioId = (int) $studio['id'];
        }

        // Idempotent seat layout for the demo studio: fills missing seats
        // for the studio's current dimensions and never duplicates or
        // renumbers existing seat rows on re-seed (default 6x8 = 48 seats).
        $studioRow = $this->db->table('studios')->where('id', $studioId)->get()->getRowArray();
        (new \App\Models\StudioSeatModel())->syncLayout(
            $studioId,
            (int) ($studioRow['rows_count'] ?? 6),
            (int) ($studioRow['cols_count'] ?? 8)
        );

        $assignment = $this->db->table('studio_ushers')
            ->where('studio_id', $studioId)
            ->where('usher_id', $userIds['usher@cinevault.id'])
            ->get()->getRowArray();
        if ($assignment === null) {
            $this->db->table('studio_ushers')->insert([
                'studio_id'   => $studioId,
                'usher_id'    => $userIds['usher@cinevault.id'],
                'assigned_at' => $now,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }
}
