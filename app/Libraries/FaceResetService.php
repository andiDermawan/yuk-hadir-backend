<?php

namespace App\Libraries;

use App\Models\FaceAuditLogModel;
use App\Models\FaceProfileModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use DomainException;
use Throwable;

/**
 * Shared transactional service for face re-registration requests, approvals,
 * rejections, biometric deletions, notifications, and permanent audit logging.
 */
class FaceResetService
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function listFaceRequests(?string $status = 'pending_reregistration', string $search = ''): array
    {
        $db      = db_connect();
        $builder = $db->table('face_profiles fp')
            ->select(
                'fp.*, u.identity_number, u.full_name, u.prodi, u.class_name, u.email, '
                . 'approver.full_name AS approved_by_name, ud.device_id AS bound_device_id'
            )
            ->join('users u', 'u.id = fp.user_id')
            ->join('users approver', 'approver.id = fp.approved_by', 'left')
            ->join('user_devices ud', 'ud.user_id = fp.user_id AND ud.is_active = 1', 'left')
            ->where('u.role', 'student');

        if ($status !== null && $status !== '' && $status !== 'all') {
            $builder->where('fp.status', $status);
        }

        $q = trim($search);
        if ($q !== '') {
            $builder->groupStart()
                ->like('u.identity_number', $q)
                ->orLike('u.full_name', $q)
                ->groupEnd();
        }

        $builder
            ->orderBy("FIELD(fp.status, 'pending_reregistration', 'registered', 'unregistered', 'deleted')", '', false)
            ->orderBy('fp.reregister_requested_at', 'DESC')
            ->orderBy('fp.updated_at', 'DESC');

        $rows = $builder->get()->getResultArray();

        return array_map(static fn (array $r): array => [
            'user_id'                 => (int) $r['user_id'],
            'identity_number'         => (string) $r['identity_number'],
            'full_name'               => (string) $r['full_name'],
            'prodi'                   => $r['prodi'],
            'class_name'              => $r['class_name'],
            'bound_device_id'         => $r['bound_device_id'],
            'status'                  => (string) $r['status'],
            'is_locked'               => (bool) $r['is_locked'],
            'model_version'           => $r['model_version'],
            'sample_count'            => (int) ($r['sample_count'] ?? 0),
            'reregister_reason'       => $r['reregister_reason'],
            'reregister_requested_at' => $r['reregister_requested_at'],
            'approved_by_name'        => $r['approved_by_name'],
            'approved_at'             => $r['approved_at'],
            'consent_agreed_at'       => $r['consent_agreed_at'],
            'updated_at'              => $r['updated_at'],
        ], $rows);
    }

    public static function recordRequest(int $studentId, string $previousStatus, string $reason): void
    {
        $nowDb = ServerTime::toDb();

        (new FaceAuditLogModel())->insert([
            'user_id'         => $studentId,
            'actor_id'        => $studentId,
            'action'          => 'requested',
            'previous_status' => $previousStatus,
            'new_status'      => 'pending_reregistration',
            'reason'          => $reason,
            'note'            => null,
            'created_at'      => $nowDb,
        ]);

        $student = (new UserModel())->find($studentId);
        $admins  = (new UserModel())
            ->where('role', 'admin')
            ->where('is_active', 1)
            ->findAll();

        $notifRows = [];
        foreach ($admins as $admin) {
            $notifRows[] = [
                'user_id'      => (int) $admin['id'],
                'type'         => 'face_reregister_requested',
                'title'        => 'Permintaan reset wajah baru',
                'body'         => sprintf(
                    '%s (%s) mengajukan daftar ulang wajah: %s',
                    $student['full_name'] ?? 'Mahasiswa',
                    $student['identity_number'] ?? '-',
                    $reason
                ),
                'reference_id' => $studentId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ];
        }

        if ($notifRows !== []) {
            (new NotificationModel())->insertBatch($notifRows);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function approve(int $targetUserId, int $adminId, ?string $note = null): array
    {
        $db        = db_connect();
        $faceModel = new FaceProfileModel();
        $nowDb     = ServerTime::toDb();
        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;

        $db->transBegin();
        try {
            $profile = $faceModel->where('user_id', $targetUserId)->first();
            if (! $profile) {
                $db->transRollback();
                throw new DomainException('FACE_PROFILE_NOT_FOUND');
            }

            $previousStatus = (string) $profile['status'];
            $previousReason = $profile['reregister_reason'] ?? null;

            $faceModel->update((int) $profile['id'], [
                'status'                  => 'unregistered',
                'is_locked'               => 0,
                'embedding_encrypted'     => null,
                'face_template_hash'      => null,
                'model_version'           => null,
                'reregister_reason'       => null,
                'reregister_requested_at' => null,
                'approved_by'             => $adminId,
                'approved_at'             => $nowDb,
                'updated_at'              => $nowDb,
            ]);

            (new FaceAuditLogModel())->insert([
                'user_id'         => $targetUserId,
                'actor_id'        => $adminId,
                'action'          => 'approved',
                'previous_status' => $previousStatus,
                'new_status'      => 'unregistered',
                'reason'          => $previousReason,
                'note'            => $cleanNote,
                'created_at'      => $nowDb,
            ]);

            (new NotificationModel())->insert([
                'user_id'      => $targetUserId,
                'type'         => 'face_reset_approved',
                'title'        => 'Reset wajah disetujui',
                'body'         => 'Permintaan daftar ulang wajah disetujui bagian akademik. Silakan buka aplikasi dan pindai ulang wajah Anda.',
                'reference_id' => $targetUserId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return [
            'user_id'     => $targetUserId,
            'status'      => 'unregistered',
            'is_locked'   => false,
            'approved_at' => $nowDb,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reject(int $targetUserId, int $adminId, string $note): array
    {
        $db        = db_connect();
        $faceModel = new FaceProfileModel();
        $nowDb     = ServerTime::toDb();
        $cleanNote = trim($note);

        $db->transBegin();
        try {
            $profile = $faceModel->where('user_id', $targetUserId)->first();
            if (! $profile) {
                $db->transRollback();
                throw new DomainException('FACE_PROFILE_NOT_FOUND');
            }

            if ($profile['status'] !== 'pending_reregistration') {
                $db->transRollback();
                throw new DomainException('NOT_PENDING');
            }

            $previousReason = $profile['reregister_reason'] ?? null;

            $faceModel->update((int) $profile['id'], [
                'status'                  => 'registered',
                'is_locked'               => 1,
                'reregister_reason'       => null,
                'reregister_requested_at' => null,
                'approved_by'             => $adminId,
                'approved_at'             => $nowDb,
                'updated_at'              => $nowDb,
            ]);

            (new FaceAuditLogModel())->insert([
                'user_id'         => $targetUserId,
                'actor_id'        => $adminId,
                'action'          => 'rejected',
                'previous_status' => 'pending_reregistration',
                'new_status'      => 'registered',
                'reason'          => $previousReason,
                'note'            => $cleanNote,
                'created_at'      => $nowDb,
            ]);

            (new NotificationModel())->insert([
                'user_id'      => $targetUserId,
                'type'         => 'face_reset_rejected',
                'title'        => 'Reset wajah ditolak',
                'body'         => 'Permintaan daftar ulang wajah ditolak: ' . $cleanNote,
                'reference_id' => $targetUserId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return [
            'user_id'     => $targetUserId,
            'status'      => 'registered',
            'is_locked'   => true,
            'note'        => $cleanNote,
            'approved_at' => $nowDb,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function deleteBiometric(int $targetUserId, int $adminId, ?string $note = null): array
    {
        $db        = db_connect();
        $faceModel = new FaceProfileModel();
        $nowDb     = ServerTime::toDb();
        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;

        $db->transBegin();
        try {
            $profile = $faceModel->where('user_id', $targetUserId)->first();
            if (! $profile) {
                $db->transRollback();
                throw new DomainException('FACE_PROFILE_NOT_FOUND');
            }

            $previousStatus = (string) $profile['status'];
            $previousReason = $profile['reregister_reason'] ?? null;

            $faceModel->update((int) $profile['id'], [
                'status'                  => 'deleted',
                'is_locked'               => 0,
                'face_template_hash'      => null,
                'embedding_encrypted'     => null,
                'model_version'           => null,
                'reregister_reason'       => null,
                'reregister_requested_at' => null,
                'approved_by'             => $adminId,
                'approved_at'             => $nowDb,
                'updated_at'              => $nowDb,
            ]);

            (new FaceAuditLogModel())->insert([
                'user_id'         => $targetUserId,
                'actor_id'        => $adminId,
                'action'          => 'deleted',
                'previous_status' => $previousStatus,
                'new_status'      => 'deleted',
                'reason'          => $previousReason,
                'note'            => $cleanNote,
                'created_at'      => $nowDb,
            ]);

            (new NotificationModel())->insert([
                'user_id'      => $targetUserId,
                'type'         => 'face_deleted',
                'title'        => 'Data wajah dihapus',
                'body'         => 'Data biometrik wajah Anda telah dihapus oleh bagian akademik.',
                'reference_id' => $targetUserId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return [
            'user_id' => $targetUserId,
            'status'  => 'deleted',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function recentLogs(int $limit = 50): array
    {
        $rows = db_connect()->table('face_audit_logs fal')
            ->select(
                'fal.*, stu.identity_number AS student_nim, stu.full_name AS student_name, '
                . 'act.identity_number AS actor_identity, act.full_name AS actor_name'
            )
            ->join('users stu', 'stu.id = fal.user_id')
            ->join('users act', 'act.id = fal.actor_id')
            ->orderBy('fal.created_at', 'DESC')
            ->orderBy('fal.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        return array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'user_id'         => (int) $r['user_id'],
            'student_nim'     => (string) $r['student_nim'],
            'student_name'    => (string) $r['student_name'],
            'actor_id'        => (int) $r['actor_id'],
            'actor_identity'  => (string) $r['actor_identity'],
            'actor_name'      => (string) $r['actor_name'],
            'action'          => (string) $r['action'],
            'previous_status' => $r['previous_status'],
            'new_status'      => (string) $r['new_status'],
            'reason'          => $r['reason'],
            'note'            => $r['note'],
            'created_at'      => (string) $r['created_at'],
        ], $rows);
    }
}
