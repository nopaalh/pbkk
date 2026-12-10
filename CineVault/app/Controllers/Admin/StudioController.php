<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Models\StudioSeatModel;
use App\Models\UserModel;
use Config\Database;

/**
 * Studio CRUD (FR-02) with automatic seat generation. Admin picks the
 * owning active manager; a cinema_manager always owns their own new
 * studios and gets a 404 for any other manager's studio ID.
 *
 * Create saves the studio and its seats in one transaction. Editing
 * dimensions keeps existing seat IDs/codes: seats still in the layout
 * are reactivated, seats outside it are deactivated (never deleted),
 * and dimension changes are refused while unfinished scheduled
 * showtimes exist for the studio.
 */
class StudioController extends BaseController
{
    use ActorTrait;

    protected $helpers = ['form'];

    private StudioModel $studios;

    public function __construct()
    {
        $this->studios = new StudioModel();
    }

    public function index(): string
    {
        $studios = $this->studios->forActor($this->actorId(), $this->actorRole());

        $managerNames = [];
        foreach ((new UserModel())->builder('users')->get()->getResultArray() as $user) {
            $managerNames[(int) $user['id']] = (string) $user['name'];
        }

        return view('admin/studios/index', [
            'title'        => 'Studio',
            'studios'      => $studios,
            'isAdmin'      => $this->isAdminActor(),
            'managerNames' => $managerNames,
        ]);
    }

    public function create(): string
    {
        return view('admin/studios/form', $this->formData(null, 'Tambah Studio'));
    }

    public function store()
    {
        $dataOrError = $this->validatedStudioData(null);
        if ($dataOrError instanceof \CodeIgniter\HTTP\RedirectResponse) {
            return $dataOrError;
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $id = (int) $this->studios->insert($dataOrError, true);
            (new StudioSeatModel())->syncLayout($id, (int) $dataOrError['rows_count'], (int) $dataOrError['cols_count']);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $this->logActivity('admin_studio_created', 'Created studio ' . $id);

        return redirect()->route('admin_studios')->with('success', 'Studio dan kursinya berhasil dibuat.');
    }

    public function edit(int $id): string
    {
        $studio = $this->findOwnedOr404($id);

        return view('admin/studios/form', $this->formData($studio, 'Ubah Studio') + [
            'seats' => (new StudioSeatModel())->seatsForStudio($id),
        ]);
    }

    public function update(int $id)
    {
        // Fast pre-check for a friendly 404; the authoritative ownership
        // and state checks are repeated under the row lock below.
        $studio = $this->findOwnedOr404($id);

        $dataOrError = $this->validatedStudioData($studio);
        if ($dataOrError instanceof \CodeIgniter\HTTP\RedirectResponse) {
            return $dataOrError;
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            // Same studio row lock as showtime writes, taken BEFORE any
            // guard reads. A showtime save that holds the lock first is
            // therefore always seen by the unfinished-showtime check
            // below; a resize that wins the lock first legitimately
            // completes before a later showtime save re-reads the layout.
            $this->lockRow($db, 'studios', $id);

            $fresh = $this->studios->find($id);
            if ($fresh === null
                || (! $this->isAdminActor() && (int) $fresh['manager_id'] !== $this->actorId())) {
                $db->transRollback();
                throw $this->notFound('Studio tidak ditemukan.');
            }

            $dimensionsChanged = (int) $dataOrError['rows_count'] !== (int) $fresh['rows_count']
                || (int) $dataOrError['cols_count'] !== (int) $fresh['cols_count'];
            $ownerChanged = (int) $dataOrError['manager_id'] !== (int) $fresh['manager_id'];

            if (($dimensionsChanged || $ownerChanged)
                && (new ShowtimeModel())->hasUnfinishedForStudio($id)) {
                $db->transRollback();
                if ($ownerChanged) {
                    return redirect()->back()->withInput()
                        ->with('error', 'Pemilik studio tidak dapat dipindahkan selama masih ada jadwal aktif yang belum selesai untuk studio ini.');
                }

                return redirect()->back()->withInput()
                    ->with('error', 'Ukuran studio tidak dapat diubah selama masih ada jadwal aktif yang belum selesai untuk studio ini.');
            }

            $this->studios->update($id, $dataOrError);
            (new StudioSeatModel())->syncLayout($id, (int) $dataOrError['rows_count'], (int) $dataOrError['cols_count']);
            $db->transCommit();
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable) {
                // Already rolled back above (e.g. PageNotFoundException).
            }
            throw $e;
        }

        $this->logActivity('admin_studio_updated', 'Updated studio ' . $id);

        return redirect()->route('admin_studios')->with('success', 'Studio berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $this->findOwnedOr404($id);

        $db = Database::connect();
        $db->transBegin();
        try {
            // Same studio row lock as showtime writes, taken before the
            // unfinished-showtime check, so a schedule save that wins
            // the lock first is always seen below.
            $this->lockRow($db, 'studios', $id);
            $fresh = $this->studios->find($id);
            if ($fresh === null
                || (! $this->isAdminActor() && (int) $fresh['manager_id'] !== $this->actorId())) {
                $db->transRollback();
                throw $this->notFound('Studio tidak ditemukan.');
            }

            if ((new ShowtimeModel())->hasUnfinishedForStudio($id)) {
                $db->transRollback();

                return redirect()->route('admin_studios')
                    ->with('error', 'Studio masih punya jadwal aktif yang belum selesai, jadi tidak dapat dihapus. Batalkan atau tunggu jadwalnya selesai dulu.');
            }

            $hasHistory = $this->studios->db->table('showtimes')
                ->where('studio_id', $id)
                ->where('deleted_at', null)
                ->get()->getRowArray() !== null;

            if ($hasHistory) {
                // Keep the row and its showtime history; archive instead of
                // deleting, so past schedules stay attributable to the studio.
                // Archiving never hides existing customer bookings.
                $this->studios->update($id, ['status' => 'inactive']);
                $db->transCommit();
                $this->logActivity('admin_studio_archived', 'Archived studio ' . $id . ' (has showtime history)');

                return redirect()->route('admin_studios')
                    ->with('success', 'Studio diarsipkan (dinonaktifkan) karena masih punya riwayat jadwal.');
            }

            $this->studios->delete($id); // seats cascade with the studio row
            $db->transCommit();
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable) {
                // Already rolled back above (e.g. PageNotFoundException).
            }
            throw $e;
        }

        $this->logActivity('admin_studio_deleted', 'Deleted studio ' . $id);

        return redirect()->route('admin_studios')->with('success', 'Studio berhasil dihapus.');
    }

    private function formData(?array $studio, string $title): array
    {
        return [
            'title'    => $title,
            'studio'   => $studio,
            'managers' => $this->managerOptions(),
            'isAdmin'  => $this->isAdminActor(),
            'types'    => StudioModel::TYPES,
            'statuses' => StudioModel::STATUSES,
        ];
    }

    private function findOwnedOr404(int $id): array
    {
        $studio = $this->studios->findOwned($id, $this->actorId(), $this->actorRole());
        if ($studio === null) {
            throw $this->notFound('Studio tidak ditemukan.');
        }

        return $studio;
    }

    /**
     * @return array|\CodeIgniter\HTTP\RedirectResponse
     */
    private function validatedStudioData(?array $existing)
    {
        $fail = static fn (string $message) => redirect()->back()->withInput()->with('error', $message);

        $name   = trim((string) $this->request->getPost('studio_name'));
        $branch = trim((string) $this->request->getPost('branch_name'));
        $type   = trim((string) $this->request->getPost('studio_type'));
        $rows   = $this->request->getPost('rows_count');
        $cols   = $this->request->getPost('cols_count');
        $status = trim((string) $this->request->getPost('status'));

        if ($name === '') {
            return $fail('Nama studio wajib diisi.');
        }
        if ($branch === '') {
            return $fail('Nama cabang wajib diisi.');
        }
        if (! in_array($type, StudioModel::TYPES, true)) {
            return $fail('Tipe studio tidak valid.');
        }
        if ($rows === null || ! ctype_digit((string) $rows) || (int) $rows < 1 || (int) $rows > 26) {
            return $fail('Jumlah baris harus antara 1 dan 26.');
        }
        if ($cols === null || ! ctype_digit((string) $cols) || (int) $cols < 1 || (int) $cols > 50) {
            return $fail('Jumlah kolom harus antara 1 dan 50.');
        }
        if ($existing !== null && ! in_array($status, StudioModel::STATUSES, true)) {
            return $fail('Status studio tidak valid.');
        }

        $ownerId = $existing === null
            ? $this->ownerIdForCreate()
            : $this->ownerIdForUpdate($existing);
        if ($ownerId === null) {
            return $fail('Pemilik studio wajib dipilih dari manajer aktif.');
        }

        return [
            'studio_name' => $name,
            'branch_name' => $branch,
            'studio_type' => $type,
            'rows_count'  => (int) $rows,
            'cols_count'  => (int) $cols,
            'manager_id'  => $ownerId,
            'status'      => $existing === null ? 'active' : $status,
        ];
    }
}
