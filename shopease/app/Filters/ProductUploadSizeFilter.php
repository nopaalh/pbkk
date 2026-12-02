<?php

declare(strict_types=1);

namespace App\Filters;

use App\Services\ProductUploadLimits;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class ProductUploadSizeFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        if (! $request instanceof IncomingRequest
            || ! preg_match('~\Aadmin/products(?:/[0-9]{1,10})?\z~', trim($request->getPath(), '/'))
            || ! str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'multipart/form-data')) {
            return null;
        }

        $limit = ProductUploadLimits::requestBytes();
        if ($limit === 0 || (int) $request->getServer('CONTENT_LENGTH') <= $limit) {
            return null;
        }

        return service('response')->noCache()->setStatusCode(413)
            ->setContentType('text/plain', 'UTF-8')
            ->setBody('Ukuran total formulir produk melampaui batas server ' . ProductUploadLimits::label($limit)
                . '. Kembali ke formulir dan pilih lebih sedikit foto atau foto yang lebih kecil.');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
    }
}
