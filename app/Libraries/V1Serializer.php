<?php

namespace App\Libraries;

/**
 * Serializes backend DB rows into the exact JSON contract expected by
 * Flutter's RemoteApiService & ApiJsonMapper.
 */
class V1Serializer
{
    public static function roleToFrontend(string $dbRole): string
    {
        return match (strtolower($dbRole)) {
            'lecturer', 'dosen' => 'dosen',
            'student', 'mahasiswa' => 'mahasiswa',
            default => strtolower($dbRole),
        };
    }

    public static function statusToFrontend(string $dbStatus, bool $isLate = false): string
    {
        return match (strtolower($dbStatus)) {
            AttendanceStatus::HADIR            => $isLate ? 'TERLAMBAT' : 'HADIR',
            AttendanceStatus::IZIN             => 'IZIN',
            AttendanceStatus::SAKIT            => 'SAKIT',
            AttendanceStatus::TANPA_KETERANGAN => 'ALPA',
            default                            => 'BELUM_ABSEN',
        };
    }

    public static function statusFromFrontend(string $apiStatus): ?string
    {
        return match (strtoupper(trim($apiStatus))) {
            'HADIR', 'TERLAMBAT'             => AttendanceStatus::HADIR,
            'IZIN'                           => AttendanceStatus::IZIN,
            'SAKIT'                          => AttendanceStatus::SAKIT,
            'ALPA', 'TANPA_KETERANGAN'       => AttendanceStatus::TANPA_KETERANGAN,
            default                          => null,
        };
    }

    public static function normalizeSimilarityScore(float $raw): float
    {
        $normalized = $raw > 1.0 ? ($raw / 100.0) : $raw;
        $clamped    = max(0.0, min(1.0, $normalized));

        return round($clamped, 4);
    }

    public static function iso(?string $dbDatetime): ?string
    {
        if ($dbDatetime === null || trim($dbDatetime) === '') {
            return null;
        }

        return ServerTime::toIso(ServerTime::parseDb($dbDatetime));
    }

    public static function parseSemesterInt(array $user): ?int
    {
        if (isset($user['active_semester']) && $user['active_semester'] !== null) {
            return (int) $user['active_semester'];
        }

        $label = (string) ($user['semester_active'] ?? '');
        if (preg_match('/(\d+)/', $label, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * @param array<string, mixed>      $user
     * @param array<string, mixed>|null $activeDevice
     * @param array<string, mixed>|null $faceProfile
     * @return array<string, mixed>
     */
    public static function user(array $user, ?array $activeDevice, ?array $faceProfile): array
    {
        $hasFace = $faceProfile !== null && in_array($faceProfile['status'], ['registered', 'pending_reregistration'], true);
        $email   = trim((string) ($user['email'] ?? ''));
        if ($email === '') {
            $email = strtolower((string) $user['identity_number']) . '@yukhadir.ac.id';
        }

        return [
            'id'               => (string) $user['id'],
            'role'             => self::roleToFrontend((string) $user['role']),
            'identifier'       => (string) $user['identity_number'],
            'full_name'        => (string) $user['full_name'],
            'email'            => $email,
            'study_program'    => (string) ($user['prodi'] ?? 'Teknik Informatika'),
            'active_semester'  => self::parseSemesterInt($user),
            'class_group'      => $user['class_name'] ?? null,
            'bound_device_id'  => $activeDevice['device_id'] ?? null,
            'has_face_profile' => $hasFace,
            'face_is_locked'   => $faceProfile ? (bool) $faceProfile['is_locked'] : false,
            'face_status'      => $faceProfile['status'] ?? 'unregistered',
            'face_enrolled_at' => $hasFace ? self::iso($faceProfile['consent_agreed_at'] ?? null) : null,
        ];
    }

    /**
     * @param array<string, mixed> $loc
     * @return array<string, mixed>
     */
    public static function location(array $loc): array
    {
        return [
            'id'            => (string) $loc['id'],
            'name'          => trim($loc['building_name'] . ' · ' . $loc['room_name']),
            'latitude'      => (float) $loc['latitude'],
            'longitude'     => (float) $loc['longitude'],
            'radius_meters' => (float) $loc['radius_meters'],
        ];
    }

    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $location
     * @return array<string, mixed>
     */
    public static function session(array $session, array $location): array
    {
        return [
            'id'            => (string) $session['id'],
            'class_id'      => (string) $session['course_id'],
            'status'        => strtoupper((string) $session['status']),
            'location'      => self::location($location),
            'opened_at'     => self::iso($session['opened_at'] ?? null),
            'late_after_at' => self::iso($session['on_time_deadline_at'] ?? null),
            'closes_at'     => self::iso($session['expires_at'] ?? null),
        ];
    }

    /**
     * @param array<string, mixed>      $course
     * @param array<string, mixed>|null $lecturer
     * @param array<string, mixed>      $location
     * @param array<string, mixed>|null $schedule
     * @param array<string, mixed>|null $session
     * @param array<string, mixed>|null $sessionLocation
     * @param array<string, mixed>|null $myRecord
     * @return array<string, mixed>
     */
    public static function todayClass(
        array $course,
        ?array $lecturer,
        array $location,
        ?array $schedule,
        int $enrolledCount,
        ?array $session,
        ?array $sessionLocation,
        ?array $myRecord
    ): array {
        $scheduleLabel = $schedule
            ? substr((string) $schedule['start_time'], 0, 5) . ' - ' . substr((string) $schedule['end_time'], 0, 5)
            : 'Fleksibel';

        $semester = 5;
        $semLabel = (string) ($course['semester_label'] ?? '');
        if (preg_match('/(?:semester\s*)?(?<![\/\d])([1-9]|1[0-4])(?![\/\d])/i', $semLabel, $m)) {
            $semester = (int) $m[1];
        }

        return [
            'class_id'               => (string) $course['id'],
            'course_code'            => (string) $course['code'],
            'course_name'            => (string) $course['name'],
            'class_group'            => (string) $course['class_name'],
            'semester'               => $semester,
            'lecturer_name'          => (string) ($lecturer['full_name'] ?? '-'),
            'schedule_time_label'    => $scheduleLabel,
            'location'               => self::location($location),
            'enrolled_student_count' => $enrolledCount,
            'session'                => ($session !== null && $sessionLocation !== null)
                ? self::session($session, $sessionLocation)
                : null,
            'my_attendance_status'   => $myRecord !== null
                ? self::statusToFrontend((string) $myRecord['status'], (int) ($myRecord['is_late'] ?? 0) === 1)
                : 'BELUM_ABSEN',
            'my_recorded_at'         => $myRecord !== null
                ? self::iso((string) $myRecord['recorded_at'])
                : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function attendanceRecord(array $row): array
    {
        $method = (string) ($row['verification_method'] ?? '');
        if ($method === '') {
            $method = (int) ($row['is_manual'] ?? 0) === 1 ? 'MANUAL_LECTURER' : 'FACE_BIOMETRIC';
        }

        $score = $row['face_similarity_score'] !== null
            ? self::normalizeSimilarityScore((float) $row['face_similarity_score'])
            : null;

        return [
            'id'               => (string) $row['id'],
            'session_id'       => (string) $row['session_id'],
            'course_code'      => (string) $row['course_code'],
            'course_name'      => (string) $row['course_name'],
            'meeting_label'    => 'Pertemuan ' . (int) $row['meeting_number'],
            'location_name'    => trim($row['building_name'] . ' · ' . $row['room_name']),
            'status'           => self::statusToFrontend((string) $row['status'], (int) ($row['is_late'] ?? 0) === 1),
            'method'           => $method,
            'recorded_at'      => (string) self::iso((string) $row['recorded_at']),
            'similarity_score' => $score,
            'distance_meters'  => $row['distance_meters'] !== null ? (float) $row['distance_meters'] : null,
            'note'             => $row['note'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed>      $student
     * @param array<string, mixed>|null $record
     * @return array<string, mixed>
     */
    public static function rosterItem(array $student, ?array $record): array
    {
        $method = null;
        if ($record !== null) {
            $method = (string) ($record['verification_method'] ?? '');
            if ($method === '') {
                $method = (int) ($record['is_manual'] ?? 0) === 1 ? 'MANUAL_LECTURER' : 'FACE_BIOMETRIC';
            }
        }

        $score = ($record !== null && $record['face_similarity_score'] !== null)
            ? self::normalizeSimilarityScore((float) $record['face_similarity_score'])
            : null;

        return [
            'student_id'       => (string) $student['id'],
            'nim'              => (string) $student['identity_number'],
            'full_name'        => (string) $student['full_name'],
            'class_group'      => (string) ($student['class_name'] ?? '-'),
            'status'           => $record !== null
                ? self::statusToFrontend((string) $record['status'], (int) ($record['is_late'] ?? 0) === 1)
                : 'BELUM_ABSEN',
            'method'           => $method,
            'similarity_score' => $score,
            'distance_meters'  => ($record !== null && $record['distance_meters'] !== null) ? (float) $record['distance_meters'] : null,
            'note'             => $record['note'] ?? null,
            'recorded_at'      => $record !== null ? self::iso((string) $record['recorded_at']) : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function leaveRequest(array $row): array
    {
        return [
            'id'                    => (string) $row['id'],
            'session_id'            => (string) $row['session_id'],
            'course_code'           => (string) $row['course_code'],
            'course_name'           => (string) $row['course_name'],
            'student_id'            => (string) $row['student_id'],
            'student_name'          => (string) $row['student_name'],
            'student_nim'           => (string) $row['student_nim'],
            'leave_type'            => strtoupper((string) $row['type']),
            'reason'                => (string) $row['reason'],
            'attachment_file_name'  => (string) ($row['attachment_original_name'] ?: '-'),
            'attachment_mime_type'  => (string) ($row['attachment_mime'] ?: 'application/octet-stream'),
            'attachment_size_bytes' => (int) ($row['attachment_size'] ?? 0),
            'status'                => strtoupper((string) $row['status']),
            'created_at'            => (string) self::iso((string) $row['created_at']),
            'review_note'           => $row['reviewer_note'] ?? null,
            'reviewed_by_name'      => $row['reviewed_by_name'] ?? null,
            'reviewed_at'           => self::iso($row['reviewed_at'] ?? null),
            'attachment_url'        => ! empty($row['attachment_path'])
                ? base_url('api/v1/leaves/' . $row['id'] . '/attachment')
                : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function notification(array $row): array
    {
        return [
            'id'         => (string) $row['id'],
            'type'       => (string) ($row['type'] ?? 'info'),
            'title'      => (string) ($row['title'] ?? 'Notifikasi'),
            'body'       => (string) ($row['body'] ?? ''),
            'is_read'    => (bool) ($row['is_read'] ?? 0),
            'created_at' => (string) self::iso((string) $row['created_at']),
        ];
    }
}
