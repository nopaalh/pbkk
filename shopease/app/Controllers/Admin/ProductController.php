<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\CategoryModel;
use App\Models\ProductImageModel;
use App\Models\ProductModel;
use App\Services\ProductEditConflict;
use App\Services\ProductPhotos;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use DomainException;
use Throwable;

final class ProductController extends CatalogAdminController
{
    public function index(): string
    {
        $q = $this->request->getGet('q');
        $q = is_string($q) ? mb_substr(trim($q), 0, 150) : '';
        $category = $this->positiveId($this->request->getGet('category'));
        $stock = $this->request->getGet('stock');
        $stock = in_array($stock, ['low', 'empty'], true) ? $stock : '';

        $products = model(ProductModel::class);
        $categories = model(CategoryModel::class)->orderBy('name')->findAll();
        $available = $products->where('status', ProductModel::AVAILABLE)->countAllResults();
        $unavailable = $products->where('status', ProductModel::UNAVAILABLE)->countAllResults();
        $products->select('products.*, categories.name AS category_name')
            ->join('categories', 'categories.id_category = products.id_category');
        if ($q !== '') {
            $products->like('products.name', $q);
        }
        if ($category !== null) {
            $products->where('products.id_category', $category);
        }
        if ($stock === 'low') {
            $products->where('products.stock >=', 1)->where('products.stock <=', 5);
        } elseif ($stock === 'empty') {
            $products->where('products.stock', 0);
        }

        $rows = $products->orderBy('products.name')->orderBy('products.id_product')->paginate(10);
        $products->pager->only(['q', 'category', 'stock']);

        return view('admin/products', [
            'page' => 'management',
            'title' => 'Produk',
            'products' => $rows,
            'pager' => $products->pager,
            'categories' => $categories,
            'q' => $q,
            'category' => $category,
            'stock' => $stock,
            'summary' => [
                'Produk' => $available + $unavailable, 'Kategori' => count($categories),
                'Tersedia' => $available, 'Tidak Tersedia' => $unavailable,
            ],
        ]);
    }

    public function create(): string
    {
        return $this->form(null);
    }

    public function edit(int $id): string
    {
        return $this->form($this->product($id));
    }

    public function save(?int $id = null): RedirectResponse
    {
        $existing = $id === null ? null : $this->product($id);
        $route = $id === null ? 'product-create' : 'product-edit';
        $version = $this->positiveId($this->input('version'));
        if ($id !== null && $version === null) {
            return $this->editConflict($id);
        }

        $name = $this->input('name');
        $slug = $existing !== null && $existing['name'] === $name ? $existing['slug'] : $this->slug($name, 180);
        $description = $this->input('description');
        $categoryId = $this->positiveId($this->input('id_category'));
        $price = $this->input('price');
        $stock = $this->input('stock');
        $status = $this->input('status');
        $errors = [];

        if ($name === '' || mb_strlen($name) > 150) {
            $errors[] = 'Nama produk wajib diisi dan maksimal 150 karakter.';
        }
        if ($categoryId === null || model(CategoryModel::class)->find($categoryId) === null) {
            $errors[] = 'Pilih kategori yang tersedia.';
        }
        if (! preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', $price)) {
            $errors[] = 'Harga harus bernilai 0–9.999.999.999,99 dengan maksimal dua angka desimal.';
        }
        if (! preg_match('/\A\d{1,10}\z/', $stock) || (int) $stock > 4294967295) {
            $errors[] = 'Stok harus bilangan bulat antara 0 dan 4.294.967.295.';
        }
        if (! isset(ProductModel::STATUSES[$status])) {
            $errors[] = 'Pilih status produk yang sah.';
        }
        if (mb_strlen($description) > 5000) {
            $errors[] = 'Deskripsi maksimal 5.000 karakter.';
        }

        $duplicate = model(ProductModel::class)->where('slug', $slug)->first();
        if ($duplicate !== null && (int) $duplicate['id_product'] !== $id) {
            $errors[] = 'Nama produk ini sudah menghasilkan slug yang dipakai.';
        }
        if ($errors !== []) {
            if ($existing !== null && (int) $existing['version'] !== $version) {
                return $this->editConflict($id);
            }

            return $this->failure($route, $errors, $id);
        }

        try {
            $uploads = $this->uploads();
            $savedId = $this->photos()->save($id, [
                'id_category' => $categoryId, 'name' => $name, 'slug' => $slug,
                'description' => $description, 'price' => $price, 'stock' => (int) $stock, 'status' => $status,
            ], $uploads, $version);
        } catch (ProductEditConflict) {
            return $this->editConflict($id);
        } catch (DomainException $exception) {
            return $this->failure($route, [$exception->getMessage()], $id);
        } catch (PageNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            log_message('error', 'Gagal menyimpan produk: {exception}', ['exception' => $exception]);

            return $this->failure($route, ['Produk dan foto gagal disimpan. Coba lagi.'], $id);
        }

        return $this->backTo('product-edit', $savedId)->with('catalogNotice', 'Produk disimpan.');
    }

    public function delete(int $id): RedirectResponse
    {
        return $this->galleryAction('products', null, fn (): bool => $this->photos()->deleteProduct($id), 'Produk dihapus.');
    }

    public function makePrimary(int $id, int $imageId): RedirectResponse
    {
        return $this->galleryAction('product-edit', $id, function () use ($id, $imageId): bool {
            $this->photos()->setPrimary($id, $imageId);

            return true;
        }, 'Foto utama diperbarui.');
    }

    public function deleteImage(int $id, int $imageId): RedirectResponse
    {
        return $this->galleryAction('product-edit', $id, fn (): bool => $this->photos()->deleteImage($id, $imageId), 'Foto dihapus.');
    }

    private function galleryAction(string $route, ?int $id, callable $action, string $notice): RedirectResponse
    {
        try {
            $clean = $action();
        } catch (PageNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            log_message('error', 'Gagal mengubah galeri produk: {exception}', ['exception' => $exception]);

            return $this->failure($route, ['Perubahan gagal disimpan. Coba lagi.'], $id);
        }

        return $this->backTo($route, $id)->with('catalogNotice', $clean
            ? $notice
            : $notice . ' File di penyimpanan perlu dibersihkan oleh pengelola server.');
    }

    private function editConflict(int $id): RedirectResponse
    {
        return $this->backTo('product-edit', $id)
            ->with('catalogConflict', true)
            ->with('catalogErrors', ['Produk sudah diubah sejak formulir dibuka. Tinjau data terbaru di bawah, lalu masukkan kembali perubahan dan pilih ulang foto jika perlu.']);
    }

    private function form(?array $product): string
    {
        return view('admin/product_form', [
            'page' => 'management',
            'title' => $product === null ? 'Tambah produk' : 'Edit produk',
            'product' => $product,
            'categories' => model(CategoryModel::class)->orderBy('name')->findAll(),
            'images' => $product === null ? [] : model(ProductImageModel::class)->forProduct((int) $product['id_product']),
        ]);
    }

    private function product(int $id): array
    {
        return model(ProductModel::class)->find($id) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function uploads(): array
    {
        $files = $this->request->getFiles()['photos'] ?? [];
        if (! is_array($files)) {
            throw new DomainException('Pilih foto melalui formulir unggahan.');
        }

        $uploads = [];
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                throw new DomainException('Daftar foto tidak valid.');
            }
            if ($file->getError() !== UPLOAD_ERR_NO_FILE) {
                $uploads[] = $file;
            }
        }

        return $uploads;
    }

    private function photos(): ProductPhotos
    {
        return new ProductPhotos(db_connect());
    }

    private function positiveId(mixed $id): ?int
    {
        return is_string($id) && preg_match('/\A[1-9]\d{0,9}\z/', $id) && (int) $id <= 4294967295
            ? (int) $id : null;
    }
}
