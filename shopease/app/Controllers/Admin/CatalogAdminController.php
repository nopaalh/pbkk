<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

abstract class CatalogAdminController extends BaseController
{
    protected function input(string $key): string
    {
        $value = $this->request->getPost($key);

        return is_string($value) ? trim($value) : '';
    }

    protected function slug(string $name, int $length): string
    {
        helper('url');
        $slug = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', mb_url_title($name, '-', true)), 0, $length), '-');

        return $slug !== '' ? $slug : 'item-' . substr(hash('sha256', mb_strtolower($name)), 0, 16);
    }

    protected function failure(string $route, array $errors, ?int $id = null): RedirectResponse
    {
        return $this->backTo($route, $id)->withInput()->with('catalogErrors', $errors);
    }

    protected function backTo(string $route, ?int $id = null): RedirectResponse
    {
        return redirect()->route($route, $id === null ? [] : [$id]);
    }
}
