<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\GenreModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;

/**
 * Movie CRUD (FR-02). Admin picks the owning active manager; a
 * cinema_manager's movies are forced to their own account and any
 * direct URL/ID to another manager's movie answers 404.
 * Slugs never change on edit; reusing a title gets a unique slug
 * suffix, including when the old slug is reserved by a soft-deleted row.
 * Posters are validated (extension + detected MIME/image type + 2 MB),
 * stored under a random server name in writable/uploads, and the old
 * file is only removed after the database row points at the new one.
 */
class MovieController extends BaseController
{
    use ActorTrait;

    protected $helpers = ['form'];

    private const MAX_POSTER_BYTES = 2097152; // 2 MB
    private const POSTER_MIME_BY_EXT = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];

    private MovieModel $movies;

    public function __construct()
    {
        $this->movies = new MovieModel();
    }

    public function index(): string
    {
        $builder = $this->movies
            ->select('movies.*, genres.genre_name AS genre_name, users.name AS manager_name')
            ->join('genres', 'genres.id = movies.genre_id', 'left')
            ->join('users', 'users.id = movies.manager_id', 'left')
            ->where('movies.deleted_at', null);
        if (! $this->isAdminActor()) {
            $builder->where('movies.manager_id', $this->actorId());
        }

        return view('admin/movies/index', [
            'title'   => 'Film',
            'movies'  => $builder->orderBy('movies.title', 'ASC')->findAll(),
            'isAdmin' => $this->isAdminActor(),
        ]);
    }

    public function create(): string
    {
        return view('admin/movies/form', $this->formData(null, 'Tambah Film'));
    }

    public function store()
    {
        $dataOrError = $this->validatedMovieData(null);
        if ($dataOrError instanceof \CodeIgniter\HTTP\RedirectResponse) {
            return $dataOrError;
        }
        $data = $dataOrError;

        $posterName = null;
        if (! empty($data['poster_file'])) {
            $posterName          = $this->storePoster($data['poster_file']);
            $data['poster']      = $posterName;
            unset($data['poster_file']);
        }

        try {
            $id = $this->movies->insert($data, true);
        } catch (\Throwable $e) {
            $this->deletePosterFile($posterName);
            if (UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Judul atau slug film tersebut sudah digunakan.');
            }
            throw $e;
        }

        $this->logActivity('admin_movie_created', 'Created movie ' . $id);

        return redirect()->route('admin_movies')->with('success', 'Film berhasil dibuat.');
    }

    public function edit(int $id): string
    {
        $movie = $this->findOwnedOr404($id);

        return view('admin/movies/form', $this->formData($movie, 'Ubah Film'));
    }

    public function update(int $id)
    {
        $movie         = $this->findOwnedOr404($id);
        $dataOrError   = $this->validatedMovieData($movie);
        if ($dataOrError instanceof \CodeIgniter\HTTP\RedirectResponse) {
            return $dataOrError;
        }
        $data = $dataOrError;

        $newPoster = null;
        $db        = Database::connect();
        $db->transBegin();
        try {
            // Lock the movie row (showtime saves lock studio first, then
            // this same movie row), then re-read fresh state inside the
            // lock. Only then store any new poster and update, so a
            // rejected owner transfer never touches files or the row.
            $this->lockRow($db, 'movies', $id);

            $fresh = $this->movies->find($id);
            if ($fresh === null
                || (! $this->isAdminActor() && (int) $fresh['manager_id'] !== $this->actorId())) {
                $db->transRollback();
                throw $this->notFound('Film tidak ditemukan.');
            }

            if ((int) $data['manager_id'] !== (int) $fresh['manager_id']
                && (new ShowtimeModel())->hasUnfinishedForMovie($id)) {
                $db->transRollback();

                return redirect()->back()->withInput()
                    ->with('error', 'Pemilik film tidak dapat dipindahkan selama masih ada jadwal aktif yang belum selesai untuk film ini.');
            }

            $oldPoster = (string) ($fresh['poster'] ?? '');
            if (! empty($data['poster_file'])) {
                $newPoster      = $this->storePoster($data['poster_file']);
                $data['poster'] = $newPoster;
                unset($data['poster_file']);
            }

            $this->movies->update($id, $data);
            $db->transCommit();
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable) {
                // Already rolled back above (e.g. PageNotFoundException).
            }
            // Database did not switch to the new poster, so only the unused
            // new file is removed; the old poster stays referenced.
            $this->deletePosterFile($newPoster);
            if (UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Judul atau slug film tersebut sudah digunakan.');
            }
            throw $e;
        }

        // Only now that the row points at the new poster may the old file go.
        if ($newPoster !== null && isset($oldPoster) && $oldPoster !== '' && $oldPoster !== $newPoster) {
            $this->deletePosterFile($oldPoster);
        }

        $this->logActivity('admin_movie_updated', 'Updated movie ' . $id);

        return redirect()->route('admin_movies')->with('success', 'Film berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $this->findOwnedOr404($id);

        $db = Database::connect();
        $db->transBegin();
        try {
            // Same movie row lock as showtime writes, taken before the
            // unfinished-showtime check. Soft delete keeps the row and
            // showtime history, so existing customer bookings stay
            // reachable in their history even after deletion.
            $this->lockRow($db, 'movies', $id);
            $fresh = $this->movies->find($id);
            if ($fresh === null
                || (! $this->isAdminActor() && (int) $fresh['manager_id'] !== $this->actorId())) {
                $db->transRollback();
                throw $this->notFound('Film tidak ditemukan.');
            }

            if ((new ShowtimeModel())->hasUnfinishedForMovie($id)) {
                $db->transRollback();

                return redirect()->route('admin_movies')
                    ->with('error', 'Film masih punya jadwal tayang aktif yang belum selesai, jadi tidak dapat dihapus. Batalkan atau tunggu jadwalnya selesai dulu.');
            }

            $this->movies->delete($id);
            $db->transCommit();
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable) {
                // Already rolled back above (e.g. PageNotFoundException).
            }
            throw $e;
        }

        $this->logActivity('admin_movie_deleted', 'Deleted movie ' . $id);

        return redirect()->route('admin_movies')->with('success', 'Film berhasil dihapus.');
    }

    private function formData(?array $movie, string $title): array
    {
        return [
            'title'    => $title,
            'movie'    => $movie,
            'genres'   => (new GenreModel())->orderBy('genre_name', 'ASC')->findAll(),
            'managers' => $this->managerOptions(),
            'isAdmin'  => $this->isAdminActor(),
            'statuses' => MovieModel::STATUSES,
            'ratings'  => MovieModel::AGE_RATINGS,
        ];
    }

    private function findOwnedOr404(int $id): array
    {
        $movie = $this->movies->findOwned($id, $this->actorId(), $this->actorRole());
        if ($movie === null) {
            throw $this->notFound('Film tidak ditemukan.');
        }

        return $movie;
    }

    /**
     * Validate shared create/update input. Returns the data array (with a
     * transient 'poster_file' UploadedFile when a new poster was uploaded)
     * or a redirect response carrying the validation error.
     *
     * @return array|\CodeIgniter\HTTP\RedirectResponse
     */
    private function validatedMovieData(?array $existing)
    {
        $fail = static fn (string $message) => redirect()->back()->withInput()->with('error', $message);

        $title    = trim((string) $this->request->getPost('title'));
        $genreId  = (int) ($this->request->getPost('genre_id') ?? 0);
        $duration = $this->request->getPost('duration_minutes');
        $rating   = trim((string) $this->request->getPost('age_rating'));
        $status   = trim((string) $this->request->getPost('status'));
        $release  = trim((string) $this->request->getPost('release_date'));

        if ($title === '') {
            return $fail('Judul film wajib diisi.');
        }
        if ((new GenreModel())->find($genreId) === null) {
            return $fail('Genre tidak ditemukan.');
        }
        // Duration plus the 15-minute cleaning gap must stay below 24h,
        // otherwise the stored bare end TIME cannot be told apart from
        // the start time and overnight conflict detection breaks.
        if ($duration === null || ! ctype_digit(ltrim((string) $duration, '-')) || (int) $duration < 1 || (int) $duration > 1424) {
            return $fail('Durasi film harus antara 1 dan 1424 menit (durasi ditambah jeda bersih 15 menit tidak boleh mencapai 24 jam).');
        }
        if (! in_array($rating, MovieModel::AGE_RATINGS, true)) {
            return $fail('Rating usia tidak valid.');
        }
        if (! in_array($status, MovieModel::STATUSES, true)) {
            return $fail('Status film tidak valid.');
        }
        if ($release !== '') {
            $date = \DateTimeImmutable::createFromFormat('Y-m-d', $release);
            if ($date === false || $date->format('Y-m-d') !== $release) {
                return $fail('Tanggal rilis tidak valid.');
            }
        }

        $ownerId = $existing === null
            ? $this->ownerIdForCreate()
            : $this->ownerIdForUpdate($existing);
        if ($ownerId === null) {
            return $fail('Pemilik film wajib dipilih dari manajer aktif.');
        }

        // Poster validation happens before anything is stored.
        $posterError = $this->validatePoster();
        if ($posterError !== true) {
            return $fail($posterError);
        }

        $data = [
            'manager_id'       => $ownerId,
            'genre_id'         => $genreId,
            'title'            => $title,
            // Slug stays stable on edit; on create it is made unique,
            // including against slugs reserved by soft-deleted movies.
            'synopsis'         => trim((string) $this->request->getPost('synopsis')) ?: null,
            'duration_minutes' => (int) $duration,
            'age_rating'       => $rating,
            'director'         => trim((string) $this->request->getPost('director')) ?: null,
            'release_date'     => $release !== '' ? $release : null,
            'status'           => $status,
        ];
        if ($existing === null) {
            $data['slug'] = $this->movies->uniqueSlug($title);
        }

        $file = $this->request->getFile('poster');
        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            $data['poster_file'] = $file;
        }

        return $data;
    }

    /** True when no poster was sent or the uploaded poster is acceptable. */
    private function validatePoster(): bool|string
    {
        $file = $this->request->getFile('poster');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return true;
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return 'Poster gagal diunggah.';
        }

        $tempPath = $file->getTempName();
        $size     = $tempPath !== '' && is_file($tempPath) ? (int) filesize($tempPath) : (int) $file->getSize();
        if ($size > self::MAX_POSTER_BYTES) {
            return 'Ukuran poster melebihi batas 2 MB.';
        }

        $extension = strtolower($file->getClientExtension());
        if (! isset(self::POSTER_MIME_BY_EXT[$extension])) {
            return 'Poster harus berformat jpg, jpeg, png, atau webp.';
        }

        // The real image type must exist and match the claimed extension.
        $info = $tempPath !== '' ? @getimagesize($tempPath) : false;
        if ($info === false || ($info['mime'] ?? '') !== self::POSTER_MIME_BY_EXT[$extension]) {
            return 'Berkas poster bukan gambar yang valid atau jenis gambarnya tidak cocok dengan ekstensinya.';
        }

        return true;
    }

    /** Move a validated upload into writable/uploads under a random safe name. */
    private function storePoster(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientExtension());
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $dir  = WRITEPATH . 'uploads';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $target = $dir . DIRECTORY_SEPARATOR . $name;
        $temp   = $file->getTempName();

        // Real uploads arrive as uploaded files; feature tests simulate
        // them with regular temp files, which take the rename/copy path.
        if (is_uploaded_file($temp)) {
            move_uploaded_file($temp, $target);
        } elseif (! @rename($temp, $target)) {
            copy($temp, $target);
            unlink($temp);
        }

        return $name;
    }

    private function deletePosterFile(?string $basename): void
    {
        if ($basename === null || $basename === '' || basename($basename) !== $basename) {
            return;
        }
        $path = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . $basename;
        if (is_file($path)) {
            unlink($path);
        }
    }
}
