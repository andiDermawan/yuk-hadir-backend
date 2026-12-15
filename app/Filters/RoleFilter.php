<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use App\Libraries\ServerTime;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Role-based authorization filter for API route groups.
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $role    = AuthContext::role();
        $allowed = is_array($arguments) ? $arguments : [];

        if ($role === null || ! in_array($role, $allowed, true)) {
            $now = ServerTime::now();

            return Services::response()
                ->setStatusCode(403)
                ->setJSON([
                    'success'             => false,
                    'code'                => 'FORBIDDEN',
                    'message'             => 'Anda tidak memiliki hak akses untuk fitur ini.',
                    'server_time'         => ServerTime::toIso($now),
                    'server_time_display' => ServerTime::toDisplayWita($now),
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
