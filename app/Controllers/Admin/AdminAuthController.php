<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class AdminAuthController extends BaseController
{
    public function loginForm(): string|RedirectResponse
    {
        if ((int) (session()->get('admin_user_id') ?? 0) > 0) {
            return redirect()->to(site_url('admin'));
        }

        return view('admin/login', [
            'pageTitle' => 'Masuk Panel Akademik — YUKHADIR!',
        ]);
    }

    public function loginSubmit(): RedirectResponse
    {
        $identity = trim((string) $this->request->getPost('identity_number'));
        $password = (string) $this->request->getPost('password');

        if ($identity === '' || $password === '') {
            return redirect()->back()
                ->withInput()
                ->with('error', 'ID Admin dan kata sandi wajib diisi.');
        }

        $user = (new UserModel())->where('identity_number', $identity)->first();
        if (! $user || ! password_verify($password, (string) $user['password_hash'])) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'ID Admin atau kata sandi salah.');
        }

        if ($user['role'] !== 'admin') {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Akses ditolak. Halaman ini khusus untuk Bagian Akademik (Admin).');
        }

        if ((int) $user['is_active'] !== 1) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Akun admin sedang dinonaktifkan.');
        }

        $session = session();
        $session->regenerate(true);
        $session->set([
            'admin_user_id'  => (int) $user['id'],
            'admin_name'     => (string) $user['full_name'],
            'admin_identity' => (string) $user['identity_number'],
        ]);

        return redirect()->to(site_url('admin'))
            ->with('success', 'Selamat datang, ' . $user['full_name'] . '.');
    }

    public function logout(): RedirectResponse
    {
        $session = session();
        $session->remove(['admin_user_id', 'admin_name', 'admin_identity']);
        $session->regenerate(true);

        return redirect()->to(site_url('admin/login'))
            ->with('success', 'Anda telah keluar dari panel admin.');
    }
}
