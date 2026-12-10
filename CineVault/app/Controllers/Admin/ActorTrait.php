<?php

namespace App\Controllers\Admin;

use App\Models\ActivityLogModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection as DatabaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Shared actor/ownership helpers for Sprint 2 admin CRUD.
 * Ownership is always decided server-side from the session actor:
 * admin is global, a cinema_manager only touches rows they own.
 */
trait ActorTrait
{
    protected function actorId(): int
    {
        return (int) session('user_id');
    }

    protected function actorRole(): string
    {
        return (string) session('role_name');
    }

    protected function isAdminActor(): bool
    {
        return $this->actorRole() === 'admin';
    }

    protected function logActivity(string $activity, string $description): void
    {
        (new ActivityLogModel())->record(
            $this->actorId(),
            $activity,
            $description,
            $this->request->getIPAddress()
        );
    }

    /**
     * Owner for a newly created movie/studio.
     * Manager: forced to themselves, posted value ignored.
     * Admin: posted manager_id, which must be an active cinema_manager.
     * Returns null when the posted owner is not a valid manager.
     */
    protected function ownerIdForCreate(): ?int
    {
        if (! $this->isAdminActor()) {
            return $this->actorId();
        }

        return $this->validManagerId((int) ($this->request->getPost('manager_id') ?? 0));
    }

    /**
     * Owner on update. Manager: existing owner kept, posted value ignored.
     * Admin: posted manager_id must be an active cinema_manager.
     */
    protected function ownerIdForUpdate(array $existing): ?int
    {
        if (! $this->isAdminActor()) {
            return (int) $existing['manager_id'];
        }

        return $this->validManagerId((int) ($this->request->getPost('manager_id') ?? 0));
    }

    private function validManagerId(int $managerId): ?int
    {
        foreach ((new UserModel())->activeManagers() as $manager) {
            if ((int) $manager['id'] === $managerId) {
                return $managerId;
            }
        }

        return null;
    }

    /** @param array[] $managers */
    protected function managerOptions(): array
    {
        return $this->isAdminActor() ? (new UserModel())->activeManagers() : [];
    }

    protected function notFound(string $what = 'Data tidak ditemukan.'): PageNotFoundException
    {
        return PageNotFoundException::forPageNotFound($what);
    }

    /**
     * Lock one row (studios/movies) inside the current transaction.
     * FOR UPDATE is MySQL syntax; on SQLite writes are already
     * serialised, so a plain read keeps the same code path. Table names
     * are hardcoded by callers, never client input.
     */
    protected function lockRow(DatabaseConnection $db, string $table, int $id): void
    {
        $sql = $db->getPlatform() === 'MySQLi'
            ? "SELECT id FROM {$table} WHERE id = ? FOR UPDATE"
            : "SELECT id FROM {$table} WHERE id = ?";

        $db->query($sql, [$id]);
    }
}
