<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

final class AccountController extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->response->noCache()->setBody(view('auth/account', [
            'page' => 'account',
            'title' => 'Akun ' . ucfirst(session()->get('role')),
            'name' => session()->get('name'),
            'email' => session()->get('email'),
        ]));
    }
}
