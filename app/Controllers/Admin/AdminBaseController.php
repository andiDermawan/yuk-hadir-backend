<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\FaceProfileModel;

abstract class AdminBaseController extends BaseController
{
    protected function adminId(): int
    {
        return (int) (session()->get('admin_user_id') ?? 0);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function renderAdmin(string $view, string $activeNav, string $title, array $data = []): string
    {
        $pendingFaceCount = (new FaceProfileModel())
            ->where('status', 'pending_reregistration')
            ->countAllResults();

        $merged = array_merge($data, [
            'pageTitle'        => $title,
            'activeNav'        => $activeNav,
            'pendingFaceCount' => $pendingFaceCount,
            'adminName'        => (string) (session()->get('admin_name') ?? 'Bagian Akademik'),
            'adminIdentity'    => (string) (session()->get('admin_identity') ?? 'ADMIN'),
        ]);

        return view($view, $merged);
    }
}
