<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\GenreModel;

/**
 * Genre CRUD (FR-02). Genres are global catalog data shared by admin
 * and managers. Slugs never change after creation, so edit keeps the
 * original slug even when the name changes.
 */
class GenreController extends BaseController
{
    use ActorTrait;

    protected $helpers = ['form'];

    private GenreModel $genres;

    public function __construct()
    {
        $this->genres = new GenreModel();
    }

    public function index(): string
    {
        return view('admin/genres/index', [
            'title'  => 'Genre',
            'genres' => $this->genres->orderBy('genre_name', 'ASC')->findAll(),
        ]);
    }

    public function create(): string
    {
        return view('admin/genres/form', ['title' => 'Tambah Genre', 'genre' => null]);
    }

    public function store()
    {
        $name = trim((string) $this->request->getPost('genre_name'));
        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama genre wajib diisi.');
        }
        if ($this->genres->nameTaken($name)) {
            return redirect()->back()->withInput()->with('error', 'Nama genre tersebut sudah ada.');
        }

        try {
            $id = $this->genres->insert([
                'genre_name'  => $name,
                'slug'        => $this->genres->uniqueSlug($name),
                'description' => trim((string) $this->request->getPost('description')) ?: null,
            ], true);
        } catch (\Throwable $e) {
            if (\App\Models\UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Nama genre tersebut sudah ada.');
            }
            throw $e;
        }

        $this->logActivity('admin_genre_created', 'Created genre ' . $id);

        return redirect()->route('admin_genres')->with('success', 'Genre berhasil dibuat.');
    }

    public function edit(int $id): string
    {
        $genre = $this->genres->find($id);
        if ($genre === null) {
            throw $this->notFound('Genre tidak ditemukan.');
        }

        return view('admin/genres/form', ['title' => 'Ubah Genre', 'genre' => $genre]);
    }

    public function update(int $id)
    {
        $genre = $this->genres->find($id);
        if ($genre === null) {
            throw $this->notFound('Genre tidak ditemukan.');
        }

        $name = trim((string) $this->request->getPost('genre_name'));
        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama genre wajib diisi.');
        }
        if ($this->genres->nameTaken($name, $id)) {
            return redirect()->back()->withInput()->with('error', 'Nama genre tersebut sudah ada.');
        }

        try {
            // Slug is intentionally not updated: it stays stable while editing.
            $this->genres->update($id, [
                'genre_name'  => $name,
                'description' => trim((string) $this->request->getPost('description')) ?: null,
            ]);
        } catch (\Throwable $e) {
            if (\App\Models\UserModel::isUniqueViolation($e)) {
                return redirect()->back()->withInput()->with('error', 'Nama genre tersebut sudah ada.');
            }
            throw $e;
        }

        $this->logActivity('admin_genre_updated', 'Updated genre ' . $id);

        return redirect()->route('admin_genres')->with('success', 'Genre berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $genre = $this->genres->find($id);
        if ($genre === null) {
            throw $this->notFound('Genre tidak ditemukan.');
        }

        // Genres have no soft delete and movies keep a FK to them, so a
        // genre still referenced by any movie (even a soft-deleted one)
        // cannot be removed without breaking history.
        $used = $this->genres->db->table('movies')->where('genre_id', $id)->get()->getRowArray() !== null;
        if ($used) {
            return redirect()->route('admin_genres')
                ->with('error', 'Genre masih dipakai film, jadi tidak dapat dihapus. Pindahkan atau hapus filmnya dulu.');
        }

        $this->genres->delete($id);
        $this->logActivity('admin_genre_deleted', 'Deleted genre ' . $id);

        return redirect()->route('admin_genres')->with('success', 'Genre berhasil dihapus.');
    }
}
