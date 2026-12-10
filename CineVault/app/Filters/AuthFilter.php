<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Requires a logged-in session. The user (and role) is re-read from the
 * database on every request, so role changes apply immediately and a
 * deleted/inactive account loses access on the next request.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $userId  = (int) ($session->get('user_id') ?? 0);

        if ($userId <= 0) {
            return redirect()->route('login')->with('error', 'Silakan login terlebih dahulu.');
        }

        $user = (new UserModel())->find($userId);
        if ($user === null || ($user['status'] ?? '') !== 'active') {
            $session->destroy();

            return redirect()->route('login')->with('error', 'Sesi tidak valid. Silakan login ulang.');
        }

        $roleName = (new UserModel())->roleNameFor($user);

        // Keep the session in sync with the authoritative DB values.
        $session->set('user_id', (int) $user['id']);
        $session->set('user_name', $user['name']);
        $session->set('role_name', $roleName);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response;
    }
}
