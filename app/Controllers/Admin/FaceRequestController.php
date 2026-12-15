<?php

namespace App\Controllers\Admin;

use App\Libraries\FaceResetService;
use CodeIgniter\HTTP\RedirectResponse;
use DomainException;

class FaceRequestController extends AdminBaseController
{
    public function index(): string
    {
        $status = trim((string) ($this->request->getGet('status') ?? 'pending_reregistration'));
        $search = trim((string) ($this->request->getGet('q') ?? ''));

        $allowed = ['pending_reregistration', 'all', 'registered', 'unregistered', 'deleted'];
        if (! in_array($status, $allowed, true)) {
            $status = 'pending_reregistration';
        }

        return $this->renderAdmin('admin/face_requests', 'face_requests', 'Reset & Biometrik Wajah', [
            'statusFilter' => $status,
            'search'       => $search,
            'requests'     => FaceResetService::listFaceRequests($status, $search),
            'auditLogs'    => FaceResetService::recentLogs(30),
        ]);
    }

    public function approve(int $userId): RedirectResponse
    {
        $note = trim((string) $this->request->getPost('note'));

        try {
            FaceResetService::approve($userId, $this->adminId(), $note !== '' ? $note : null);
        } catch (DomainException $e) {
            return redirect()->back()->with('error', 'Profil wajah tidak ditemukan.');
        }

        return redirect()->back()->with('success', 'Reset wajah disetujui. Mahasiswa kini dapat memindai wajah ulang.');
    }

    public function reject(int $userId): RedirectResponse
    {
        $note = trim((string) $this->request->getPost('note'));
        if (strlen($note) < 3) {
            return redirect()->back()->with('error', 'Catatan penolakan wajib diisi (minimal 3 karakter).');
        }

        try {
            FaceResetService::reject($userId, $this->adminId(), $note);
        } catch (DomainException $e) {
            $msg = $e->getMessage() === 'NOT_PENDING'
                ? 'Mahasiswa tersebut tidak sedang mengajukan daftar ulang wajah.'
                : 'Profil wajah tidak ditemukan.';

            return redirect()->back()->with('error', $msg);
        }

        return redirect()->back()->with('success', 'Permintaan reset wajah ditolak dan mahasiswa telah diberi notifikasi.');
    }

    public function delete(int $userId): RedirectResponse
    {
        $note = trim((string) $this->request->getPost('note'));

        try {
            FaceResetService::deleteBiometric($userId, $this->adminId(), $note !== '' ? $note : null);
        } catch (DomainException $e) {
            return redirect()->back()->with('error', 'Profil wajah tidak ditemukan.');
        }

        return redirect()->back()->with('success', 'Data biometrik wajah mahasiswa berhasil dihapus.');
    }
}
