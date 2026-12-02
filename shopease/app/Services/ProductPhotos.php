<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProductImageModel;
use App\Models\ProductModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use DomainException;
use RuntimeException;
use Throwable;

final class ProductPhotos
{
    public const LIMIT = 8;
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const FORMATS = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'webp' => 'image/webp',
    ];

    private ProductModel $products;
    private ProductImageModel $images;

    public function __construct(private BaseConnection $db)
    {
        $this->products = new ProductModel($db);
        $this->images = new ProductImageModel($db);
    }

    public function save(?int $productId, array $product, array $uploads, ?int $version): int
    {
        if (count($uploads) > self::LIMIT) {
            throw new DomainException('Maksimal 8 foto per produk.');
        }

        $save = function () use ($productId, $product, $uploads, $version): int {
            $newFiles = [];

            return $this->transaction(function () use ($productId, $product, $uploads, $version, &$newFiles): int {
                $existing = [];
                if ($productId !== null) {
                    $current = $this->lockProduct($productId);
                    if ((int) $current['version'] !== $version) {
                        throw new ProductEditConflict();
                    }
                    $product['version'] = $version + 1;
                    $existing = $this->images->forProduct($productId);
                }

                if (count($existing) + count($uploads) > self::LIMIT) {
                    throw new DomainException('Maksimal 8 foto per produk, termasuk foto yang sudah tersimpan.');
                }
                foreach ($uploads as $file) {
                    $this->validateUpload($file);
                }

                if ($productId === null) {
                    $productId = (int) $this->products->insert($product);
                    $this->requireSaved($productId > 0);
                } else {
                    $this->requireSaved($this->products->update($productId, $product));
                }

                foreach ($uploads as $index => $file) {
                    $extension = strtolower($file->getClientExtension());
                    $filename = bin2hex(random_bytes(24)) . '.' . $extension;
                    $path = self::path($filename);
                    $newFiles[] = $path;
                    $file->move(dirname($path), $filename);
                    $this->requireSaved($file->hasMoved() && is_file($path));
                    $this->requireSaved($this->images->insert([
                        'id_product' => $productId,
                        'filename' => $filename,
                        'is_primary' => $existing === [] && $index === 0 ? 1 : null,
                    ]) !== false);
                }

                return $productId;
            }, function () use (&$newFiles): void {
                foreach ($newFiles as $path) {
                    $this->removeFile($path);
                }
            });
        };

        return $uploads === [] ? $save() : self::withStorageLock(LOCK_SH, $save);
    }

    public function setPrimary(int $productId, int $imageId): void
    {
        $this->transaction(function () use ($productId, $imageId): void {
            $this->lockProduct($productId);
            $image = $this->ownedImage($productId, $imageId);
            if ($image['is_primary'] !== null) {
                return;
            }

            $this->requireSaved($this->images->where('id_product', $productId)->where('is_primary', 1)
                ->set('is_primary', null)->update());
            $this->requireSaved($this->images->update($imageId, ['is_primary' => 1]));
        });
    }

    public function deleteImage(int $productId, int $imageId): bool
    {
        $image = $this->transaction(function () use ($productId, $imageId): array {
            $this->lockProduct($productId);
            $image = $this->ownedImage($productId, $imageId);
            $this->requireSaved($this->images->delete($imageId));

            if ($image['is_primary'] !== null) {
                $next = $this->images->where('id_product', $productId)->orderBy('id_image')->first();
                if ($next !== null) {
                    $this->requireSaved($this->images->update($next['id_image'], ['is_primary' => 1]));
                }
            }

            return $image;
        });

        return $this->removeUpload($image);
    }

    public function deleteProduct(int $productId): bool
    {
        $images = $this->transaction(function () use ($productId): array {
            $this->lockProduct($productId);
            $images = $this->images->forProduct($productId);
            $this->requireSaved($this->products->delete($productId));

            return $images;
        });

        $clean = true;
        foreach ($images as $image) {
            $clean = $this->removeUpload($image) && $clean;
        }

        return $clean;
    }

    public static function path(string $filename): string
    {
        if (! self::isUploadName($filename)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return self::directory() . $filename;
    }

    public static function isUploadName(string $filename): bool
    {
        return preg_match('/\A[a-f0-9]{48}\.(jpg|jpeg|png|webp)\z/', $filename) === 1;
    }

    public static function directory(): string
    {
        return WRITEPATH . 'uploads/products/';
    }

    public static function withStorageLock(int $mode, callable $action): mixed
    {
        $parent = realpath(WRITEPATH);
        $directory = rtrim(self::directory(), '/');
        if ($parent === false || realpath(dirname($directory)) !== $parent . '/uploads'
            || (! is_dir($directory) && ! @mkdir($directory, 0750) && ! is_dir($directory))
            || realpath($directory) !== $parent . '/uploads/products') {
            throw new RuntimeException('Direktori foto produk tidak tersedia atau tidak aman.');
        }

        $lockPath = $directory . '/.maintenance.lock';
        if (is_link($lockPath) || (file_exists($lockPath) && ! is_file($lockPath))) {
            throw new RuntimeException('Berkas pengunci foto produk tidak aman.');
        }
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Tidak dapat membuka pengunci foto produk.');
        }

        try {
            if (! flock($lock, $mode)) {
                throw new RuntimeException('Penyimpanan foto sedang dipakai. Coba lagi setelah operasi selesai.');
            }

            return $action();
        } finally {
            fclose($lock);
        }
    }

    public static function mime(string $filename): string
    {
        return self::FORMATS[pathinfo($filename, PATHINFO_EXTENSION)];
    }

    private function validateUpload(UploadedFile $file): void
    {
        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw new DomainException('Unggahan gagal. Maksimal 2 MB per foto.');
        }

        $mime = self::FORMATS[strtolower($file->getClientExtension())] ?? null;
        $image = @getimagesize($file->getTempName());
        if ($mime === null || $file->getMimeType() !== $mime || ($image['mime'] ?? null) !== $mime) {
            throw new DomainException('Gunakan file JPG, PNG, atau WebP yang valid dengan ekstensi yang sesuai.');
        }
    }

    private function lockProduct(int $productId): array
    {
        // MySQL serializes gallery changes for a product, including changes from separate sessions.
        $query = $this->db->table('products')->select('version')->where('id_product', $productId)->getCompiledSelect();
        if ($this->db->DBDriver === 'MySQLi') {
            $query .= ' FOR UPDATE';
        }

        return $this->db->query($query)->getRowArray() ?? throw PageNotFoundException::forPageNotFound();
    }

    private function ownedImage(int $productId, int $imageId): array
    {
        $image = $this->images->where('id_product', $productId)->find($imageId);
        if ($image === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $image;
    }

    private function transaction(callable $action, ?callable $afterRollback = null): mixed
    {
        $this->requireSaved($this->db->transBegin());

        try {
            $result = $action();
            $this->requireSaved($this->db->transStatus() && $this->db->transCommit());

            return $result;
        } catch (Throwable $exception) {
            // Only discard new files after the database confirms rollback.
            // A lost connection can leave the outcome of a commit unknown.
            if ($this->db->transRollback() && $afterRollback !== null) {
                $afterRollback();
            }
            $this->db->resetTransStatus();

            throw $exception;
        }
    }

    private function requireSaved(bool $saved): void
    {
        if (! $saved) {
            throw new RuntimeException('Perubahan produk gagal disimpan.');
        }
    }

    private function removeUpload(array $image): bool
    {
        return $image['demo_frame'] !== null || $this->removeFile(self::path($image['filename']));
    }

    private function removeFile(string $path): bool
    {
        if (! is_file($path) || @unlink($path) || ! is_file($path)) {
            return true;
        }

        log_message('error', 'File foto produk perlu dibersihkan: {file}', ['file' => basename($path)]);

        return false;
    }
}
