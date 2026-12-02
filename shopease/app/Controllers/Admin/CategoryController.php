<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\CategoryModel;
use App\Models\ProductModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

final class CategoryController extends CatalogAdminController
{
    public function index(): string
    {
        return view('admin/categories', [
            'page' => 'management',
            'title' => 'Kategori',
            'categories' => model(CategoryModel::class)->orderBy('name')->findAll(),
        ]);
    }

    public function create(): string
    {
        return $this->form(null);
    }

    public function edit(int $id): string
    {
        return $this->form($this->category($id));
    }

    public function save(?int $id = null): RedirectResponse
    {
        if ($id !== null) {
            $this->category($id);
        }

        $name = $this->input('name');
        $description = $this->input('description');
        $route = $id === null ? 'category-create' : 'category-edit';
        $categories = model(CategoryModel::class);
        $errors = [];

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Nama kategori wajib diisi dan maksimal 100 karakter.';
        }
        if (mb_strlen($description) > 5000) {
            $errors[] = 'Deskripsi maksimal 5.000 karakter.';
        }

        $data = compact('name', 'description');
        if ($id === null) {
            $data['slug'] = $this->slug($name, 120);
            if ($categories->where('slug', $data['slug'])->first() !== null) {
                $errors[] = 'Nama kategori ini sudah menghasilkan slug yang dipakai.';
            }
        }
        if ($errors !== []) {
            return $this->failure($route, $errors, $id);
        }

        try {
            $saved = $id === null ? $categories->insert($data) !== false : $categories->update($id, $data);
        } catch (DatabaseException $exception) {
            log_message('error', 'Gagal menyimpan kategori: {exception}', ['exception' => $exception]);
            $saved = false;
        }

        return $saved
            ? $this->backTo('categories')->with('catalogNotice', 'Kategori disimpan.')
            : $this->failure($route, ['Kategori gagal disimpan. Coba lagi.'], $id);
    }

    public function delete(int $id): RedirectResponse
    {
        $this->category($id);
        $inUse = 'Kategori masih dipakai produk. Pindahkan produknya ke kategori lain terlebih dahulu.';
        if (model(ProductModel::class)->where('id_category', $id)->countAllResults() > 0) {
            return $this->failure('categories', [$inUse]);
        }

        try {
            $deleted = model(CategoryModel::class)->delete($id);
        } catch (DatabaseException $exception) {
            if (in_array((int) $exception->getCode(), [19, 1451], true)) {
                return $this->failure('categories', [$inUse]);
            }
            log_message('error', 'Gagal menghapus kategori: {exception}', ['exception' => $exception]);
            $deleted = false;
        }

        return $deleted
            ? $this->backTo('categories')->with('catalogNotice', 'Kategori dihapus.')
            : $this->failure('categories', ['Kategori gagal dihapus. Coba lagi.']);
    }

    private function category(int $id): array
    {
        return model(CategoryModel::class)->find($id) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function form(?array $category): string
    {
        return view('admin/category_form', [
            'page' => 'management',
            'title' => $category === null ? 'Tambah kategori' : 'Edit kategori',
            'category' => $category,
        ]);
    }
}
