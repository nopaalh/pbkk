<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $session = session();
        $id = $session->get('user_id');
        if ($session->get('isLoggedIn') !== true || !is_int($id) || $id < 1) {
            return redirect()->route('login');
        }

        $user = model(UserModel::class)->select('id_user, name, email, role')->find($id);
        if ($user === null || !in_array($user['role'], UserModel::ROLES, true)) {
            $session->destroy();

            return redirect()->route('login');
        }

        $session->set(['name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']]);
        if ($arguments !== null && !in_array($user['role'], $arguments, true)) {
            return service('response')->noCache()->setStatusCode(403)->setBody(view('auth/forbidden', [
                'page' => 'account',
                'title' => 'Akses ditolak',
            ]));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
    }
}
