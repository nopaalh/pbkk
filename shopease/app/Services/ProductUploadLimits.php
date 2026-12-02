<?php

declare(strict_types=1);

namespace App\Services;

final class ProductUploadLimits
{
    public static function requestBytes(): int
    {
        return max(0, ini_parse_quantity((string) ini_get('post_max_size')));
    }

    public static function photoBytes(): int
    {
        $uploadBytes = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $limits = [ProductPhotos::MAX_BYTES, $uploadBytes, self::requestBytes()];

        return min(array_filter($limits, static fn (int $limit): bool => $limit > 0));
    }

    public static function photosPerRequest(): int
    {
        return ini_get('file_uploads') ? min(ProductPhotos::LIMIT, (int) ini_get('max_file_uploads')) : 0;
    }

    public static function label(int $bytes): string
    {
        foreach (['GiB' => 1073741824, 'MiB' => 1048576, 'KiB' => 1024] as $unit => $size) {
            if ($bytes >= $size && $bytes % $size === 0) {
                return ($bytes / $size) . ' ' . $unit;
            }
        }

        return $bytes . ' byte';
    }
}
