<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Restricts a route to the given role names, e.g. filter `role:admin`.
 * Must run after AuthFilter, which populates the session role from the DB.
 * Sprint 1 contract note: the usher check-in action (Sprint 4) is for
 * assigned ushers only (studio_ushers), not admin/manager.
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $allowed  = array_map('trim', (array) ($arguments ?? []));
        $roleName = (string) (session('role_name') ?? '');

        if ($allowed !== [] && ! in_array($roleName, $allowed, true)) {
            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN)
                ->setBody(view('errors/forbidden', ['allowedRoles' => $allowed]));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response;
    }
}
