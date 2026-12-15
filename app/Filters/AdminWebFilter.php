<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Protects web admin panel routes using CodeIgniter session state.
 */
class AdminWebFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $userId  = (int) ($session->get('admin_user_id') ?? 0);

        if ($userId <= 0) {
            return redirect()->to(site_url('admin/login'));
        }

        $user = (new UserModel())->find($userId);
        if (! $user || $user['role'] !== 'admin' || (int) $user['is_active'] !== 1) {
            $session->remove(['admin_user_id', 'admin_name', 'admin_identity']);

            return redirect()->to(site_url('admin/login'))
                ->with('error', 'Sesi admin tidak valid atau akun telah dinonaktifkan.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
