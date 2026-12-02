<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\ProductImageModel;
use App\Services\ProductPhotos;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DirectoryIterator;
use Throwable;

final class CleanProductPhotos extends BaseCommand
{
    private const MIN_AGE_SECONDS = 24 * 60 * 60;

    protected $group = 'ShopEase';
    protected $name = 'products:clean-photos';
    protected $description = 'Meninjau atau menghapus foto produk lama yang tidak dirujuk.';
    protected $usage = 'products:clean-photos [--apply]';
    protected $options = ['--apply' => 'Hapus kandidat. Tanpa opsi ini hanya menampilkan pratinjau.'];

    public function run(array $params): int
    {
        $apply = ($params['apply'] ?? CLI::getOption('apply')) === true;

        try {
            return ProductPhotos::withStorageLock(LOCK_EX | LOCK_NB, function () use ($apply): int {
                $images = model(ProductImageModel::class);
                $cutoff = time() - self::MIN_AGE_SECONDS;
                $count = 0;
                $failed = false;

                foreach (new DirectoryIterator(ProductPhotos::directory()) as $entry) {
                    $filename = $entry->getFilename();
                    if (! ProductPhotos::isUploadName($filename)) {
                        continue;
                    }

                    $path = ProductPhotos::path($filename);
                    $candidate = $this->oldFile($path, $cutoff);
                    if ($candidate === null || $this->isReferenced($images, $filename)) {
                        continue;
                    }

                    if ($apply) {
                        $current = $this->oldFile($path, $cutoff);
                        if ($current !== $candidate || $this->isReferenced($images, $filename)) {
                            continue;
                        }
                        if (! @unlink($path)) {
                            CLI::error('Gagal menghapus ' . $filename);
                            $failed = true;
                            continue;
                        }
                    }

                    CLI::write(($apply ? 'Dihapus: ' : 'Kandidat: ') . $filename);
                    $count++;
                }

                CLI::write(($apply ? 'Foto dihapus: ' : 'Kandidat, tanpa penghapusan: ') . $count);

                return $failed ? EXIT_ERROR : EXIT_SUCCESS;
            });
        } catch (Throwable $exception) {
            CLI::error('Pembersihan foto dihentikan. ' . $exception->getMessage());

            return EXIT_ERROR;
        }
    }

    private function oldFile(string $path, int $cutoff): ?array
    {
        clearstatcache(true, $path);
        $info = @lstat($path);
        if ($info === false || ($info['mode'] & 0170000) !== 0100000 || $info['nlink'] !== 1 || $info['mtime'] > $cutoff) {
            return null;
        }

        return [$info['dev'], $info['ino'], $info['mtime']];
    }

    private function isReferenced(ProductImageModel $images, string $filename): bool
    {
        // Use a throwing query so a database failure cannot look like an empty result.
        return $images->builder()->where('filename', $filename)->get(1)->getRowArray() !== null;
    }
}
