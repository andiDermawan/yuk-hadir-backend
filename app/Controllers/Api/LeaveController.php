<?php

namespace App\Controllers\Api;

use App\Libraries\AuthContext;
use App\Libraries\ServerTime;
use App\Models\AttendanceSessionModel;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\LeaveRequestModel;
use App\Models\NotificationModel;
use CodeIgniter\HTTP\ResponseInterface;

class LeaveController extends ApiBaseController
{
    private const ALLOWED_TYPES      = ['izin', 'sakit'];
    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];
    private const ALLOWED_MIMES      = ['application/pdf', 'image/jpeg', 'image/png'];
    private const MAX_FILE_BYTES     = 5242880; // 5 MB

    public function index(): ResponseInterface
    {
        $studentId = $this->currentUserId();
        $db        = db_connect();
        $rows      = $db->table('leave_requests lr')
            ->select('lr.*, c.code AS course_code, c.name AS course_name, c.class_name, s.meeting_number, s.session_date')
            ->join('courses c', 'c.id = lr.course_id')
            ->join('attendance_sessions s', 's.id = lr.session_id')
            ->where('lr.student_id', $studentId)
            ->orderBy('lr.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $items = array_map(static fn (array $r): array => [
            'id'                       => (int) $r['id'],
            'session_id'               => (int) $r['session_id'],
            'course_id'                => (int) $r['course_id'],
            'course_code'              => $r['course_code'],
            'course_name'              => $r['course_name'],
            'class_name'               => $r['class_name'],
            'meeting_number'           => (int) $r['meeting_number'],
            'session_date'             => $r['session_date'],
            'type'                     => $r['type'],
            'reason'                   => $r['reason'],
            'status'                   => $r['status'],
            'reviewer_note'            => $r['reviewer_note'],
            'reviewed_at'              => $r['reviewed_at'],
            'has_attachment'           => ! empty($r['attachment_path']),
            'attachment_original_name' => $r['attachment_original_name'],
            'attachment_url'           => ! empty($r['attachment_path']) ? base_url('api/leaves/' . $r['id'] . '/attachment') : null,
            'created_at'               => $r['created_at'],
        ], $rows);

        return $this->ok(['leaves' => $items], 'Daftar pengajuan surat berhasil diambil');
    }

    public function eligibleSessions(): ResponseInterface
    {
        $studentId   = $this->currentUserId();
        $enrollments = (new CourseEnrollmentModel())->where('student_id', $studentId)->findAll();
        $courseIds   = array_map(static fn (array $e): int => (int) $e['course_id'], $enrollments);

        if ($courseIds === []) {
            return $this->ok(['sessions' => []], 'Daftar sesi kuliah');
        }

        $db   = db_connect();
        $rows = $db->table('attendance_sessions s')
            ->select('s.id, s.course_id, s.meeting_number, s.session_date, s.status, c.code AS course_code, c.name AS course_name, c.class_name')
            ->join('courses c', 'c.id = s.course_id')
            ->whereIn('s.course_id', $courseIds)
            ->orderBy('s.session_date', 'DESC')
            ->orderBy('s.id', 'DESC')
            ->limit(30)
            ->get()
            ->getResultArray();

        $sessions = array_map(static fn (array $s): array => [
            'session_id'     => (int) $s['id'],
            'course_id'      => (int) $s['course_id'],
            'course_code'    => $s['course_code'],
            'course_name'    => $s['course_name'],
            'class_name'     => $s['class_name'],
            'meeting_number' => (int) $s['meeting_number'],
            'session_date'   => $s['session_date'],
            'status'         => $s['status'],
            'label'          => sprintf('%s · Pertemuan %d (%s)', $s['course_name'], $s['meeting_number'], $s['session_date']),
        ], $rows);

        return $this->ok(['sessions' => $sessions], 'Daftar sesi kuliah berhasil diambil');
    }

    public function store(): ResponseInterface
    {
        $studentId = $this->currentUserId();
        $input     = $this->getInput();

        $sessionId = (int) ($input['session_id'] ?? 0);
        $type      = strtolower(trim((string) ($input['type'] ?? '')));
        $reason    = trim((string) ($input['reason'] ?? ''));

        if ($sessionId <= 0 || ! in_array($type, self::ALLOWED_TYPES, true) || $reason === '') {
            return $this->failResponse(
                'Sesi kuliah, jenis (izin/sakit), dan alasan wajib diisi.',
                422,
                'VALIDATION_ERROR'
            );
        }

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->failResponse('Sesi kuliah tidak ditemukan.', 404, 'SESSION_NOT_FOUND');
        }

        $courseId = (int) $session['course_id'];
        $enrolled = (new CourseEnrollmentModel())
            ->where('course_id', $courseId)
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->failResponse('Anda tidak terdaftar pada mata kuliah ini.', 403, 'NOT_ENROLLED');
        }

        $leaveModel = new LeaveRequestModel();
        $duplicate  = $leaveModel
            ->where('student_id', $studentId)
            ->where('session_id', $sessionId)
            ->whereIn('status', ['pending', 'approved'])
            ->first();

        if ($duplicate) {
            return $this->failResponse('Pengajuan surat untuk sesi ini sudah ada.', 409, 'DUPLICATE_LEAVE_REQUEST');
        }

        $attachmentPath = null;
        $origName       = null;
        $mimeType       = null;
        $fileSize       = null;

        $file = $this->request->getFile('attachment');
        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $file->isValid()) {
                return $this->failResponse('File lampiran gagal diunggah.', 422, 'INVALID_UPLOAD');
            }

            $ext  = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
            $mime = $file->getMimeType();
            $size = (int) $file->getSize();

            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true) || ! in_array($mime, self::ALLOWED_MIMES, true)) {
                return $this->failResponse(
                    'Format lampiran harus PDF, JPG, atau PNG.',
                    422,
                    'INVALID_FILE_TYPE'
                );
            }

            if ($size > self::MAX_FILE_BYTES) {
                return $this->failResponse('Ukuran lampiran maksimal 5 MB.', 422, 'FILE_TOO_LARGE');
            }

            $uploadDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'leaves';
            if (! is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $newName = $file->getRandomName();
            $file->move($uploadDir, $newName);

            $attachmentPath = 'uploads/leaves/' . $newName;
            $origName       = $file->getClientName();
            $mimeType       = $mime;
            $fileSize       = $size;
        }

        $nowDb   = ServerTime::toDb();
        $leaveId = $leaveModel->insert([
            'student_id'               => $studentId,
            'session_id'               => $sessionId,
            'course_id'                => $courseId,
            'type'                     => $type,
            'reason'                   => $reason,
            'attachment_path'          => $attachmentPath,
            'attachment_original_name' => $origName,
            'attachment_mime'          => $mimeType,
            'attachment_size'          => $fileSize,
            'status'                   => 'pending',
            'created_at'               => $nowDb,
            'updated_at'               => $nowDb,
        ]);

        $course  = (new CourseModel())->find($courseId);
        $student = $this->currentUser();
        if ($course) {
            (new NotificationModel())->insert([
                'user_id'      => (int) $course['lecturer_id'],
                'type'         => 'leave_submitted',
                'title'        => 'Pengajuan surat baru',
                'body'         => sprintf('%s mengajukan surat %s untuk %s.', $student['full_name'] ?? 'Mahasiswa', $type, $course['name']),
                'reference_id' => $leaveId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);
        }

        return $this->created([
            'id'                       => (int) $leaveId,
            'session_id'               => $sessionId,
            'course_id'                => $courseId,
            'type'                     => $type,
            'reason'                   => $reason,
            'status'                   => 'pending',
            'attachment_original_name' => $origName,
            'created_at'               => $nowDb,
        ], 'Pengajuan surat berhasil dikirim');
    }

    public function attachment(int $leaveId): ResponseInterface
    {
        $leave = (new LeaveRequestModel())->find($leaveId);
        if (! $leave || empty($leave['attachment_path'])) {
            return $this->failResponse('Lampiran surat tidak ditemukan.', 404, 'ATTACHMENT_NOT_FOUND');
        }

        $userId = AuthContext::userId() ?? 0;
        $role   = AuthContext::role();
        $course = (new CourseModel())->find((int) $leave['course_id']);

        $isOwner    = $role === 'student' && (int) $leave['student_id'] === $userId;
        $isLecturer = $role === 'lecturer' && $course && (int) $course['lecturer_id'] === $userId;
        $isAdmin    = $role === 'admin';

        if (! $isOwner && ! $isLecturer && ! $isAdmin) {
            return $this->failResponse('Anda tidak berhak mengakses lampiran ini.', 403, 'FORBIDDEN');
        }

        $fullPath = WRITEPATH . ltrim((string) $leave['attachment_path'], '/');
        if (! is_file($fullPath)) {
            return $this->failResponse('File lampiran tidak tersedia di penyimpanan.', 404, 'FILE_MISSING');
        }

        $filename = $leave['attachment_original_name'] ?: basename($fullPath);

        return $this->response
            ->download($fullPath, null)
            ->setFileName($filename);
    }
}
