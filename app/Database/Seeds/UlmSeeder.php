<?php

namespace App\Database\Seeds;

use App\Libraries\AttendanceCodeGenerator;
use App\Libraries\AttendanceStatus;
use App\Libraries\ServerTime;
use CodeIgniter\Database\Seeder;

/**
 * Idempotent realistic dataset for Universitas Lambung Mangkurat (ULM)
 * covering Banjarmasin (Kayutangi) and Banjarbaru campuses.
 */
class UlmSeeder extends Seeder
{
    private string $nowDb = '';
    private string $passwordHash = '';

    public function run()
    {
        $now                = ServerTime::now();
        $this->nowDb        = ServerTime::toDb($now);
        $rawDemoPassword    = (string) env('SEED_DEMO_PASSWORD', 'password123');
        $this->passwordHash = password_hash($rawDemoPassword, PASSWORD_BCRYPT);

        // 1. Admin (never overwrite existing ADMIN01 created by admin:bootstrap)
        $adminId = $this->ensureUser([
            'identity_number'  => 'ADMIN01',
            'role'             => 'admin',
            'full_name'        => 'Bagian Akademik ULM',
            'email'            => 'akademik@ulm.ac.id',
            'reminder_enabled' => 1,
        ]);

        // 2. 4 ULM Lecturers (18-digit NIP format)
        $lecturers = [
            'rahmad' => $this->ensureUser([
                'identity_number'  => '198405122010121001',
                'role'             => 'lecturer',
                'full_name'        => 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.',
                'email'            => 'rahmad.hidayat@ulm.ac.id',
                'prodi'            => 'S1 Teknologi Informasi (FT ULM)',
                'reminder_enabled' => 1,
            ]),
            'nurul' => $this->ensureUser([
                'identity_number'  => '198709212014042002',
                'role'             => 'lecturer',
                'full_name'        => 'Ir. Nurul Hikmah, S.T., M.T.',
                'email'            => 'nurul.hikmah@ulm.ac.id',
                'prodi'            => 'S1 Teknologi Informasi (FT ULM)',
                'reminder_enabled' => 1,
            ]),
            'faisal' => $this->ensureUser([
                'identity_number'  => '198203152008121003',
                'role'             => 'lecturer',
                'full_name'        => 'Dr. Muhammad Faisal, S.Si., M.Cs.',
                'email'            => 'm.faisal@ulm.ac.id',
                'prodi'            => 'S1 Ilmu Komputer (FMIPA ULM)',
                'reminder_enabled' => 1,
            ]),
            'rina' => $this->ensureUser([
                'identity_number'  => '198911042015042001',
                'role'             => 'lecturer',
                'full_name'        => 'Rina Wahyuni, S.Pd., M.Pd.',
                'email'            => 'rina.wahyuni@ulm.ac.id',
                'prodi'            => 'S1 Pendidikan Ilmu Komputer (FKIP ULM)',
                'reminder_enabled' => 1,
            ]),
        ];

        // 3. 12 ULM Students across 3 IT/CS programs
        $studentSpecs = [
            // S1 Teknologi Informasi - FT ULM (Kampus Banjarmasin)
            ['2310817110001', 'Ahmad Rifqi Maulana', '2310817110001@mhs.ulm.ac.id', 'S1 Teknologi Informasi (FT ULM)', 'TI-A', 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.', 'unregistered'],
            ['2310817220002', 'Siti Aisyah Azzahra', '2310817220002@mhs.ulm.ac.id', 'S1 Teknologi Informasi (FT ULM)', 'TI-A', 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.', 'unregistered'],
            ['2310817310003', 'Muhammad Naufal Pratama', '2310817310003@mhs.ulm.ac.id', 'S1 Teknologi Informasi (FT ULM)', 'TI-A', 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.', 'pending_reregistration'],
            ['2310817120004', 'Norhaliza Putri', '2310817120004@mhs.ulm.ac.id', 'S1 Teknologi Informasi (FT ULM)', 'TI-A', 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.', 'unregistered'],
            ['2310817210005', 'Rizky Ramadhan', '2310817210005@mhs.ulm.ac.id', 'S1 Teknologi Informasi (FT ULM)', 'TI-A', 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.', 'unregistered'],
            ['2310817320006', 'Aulia Rahmah', '2310817320006@mhs.ulm.ac.id', 'S1 Teknologi Informasi (FT ULM)', 'TI-A', 'Dr. H. Rahmad Hidayat, S.Kom., M.Kom.', 'unregistered'],
            // S1 Ilmu Komputer - FMIPA ULM (Kampus Banjarbaru)
            ['2311016110001', 'Dimas Surya Wijaya', '2311016110001@mhs.ulm.ac.id', 'S1 Ilmu Komputer (FMIPA ULM)', 'ILKOM-A', 'Dr. Muhammad Faisal, S.Si., M.Cs.', 'unregistered'],
            ['2311016220002', 'Nadia Khairunnisa', '2311016220002@mhs.ulm.ac.id', 'S1 Ilmu Komputer (FMIPA ULM)', 'ILKOM-A', 'Dr. Muhammad Faisal, S.Si., M.Cs.', 'unregistered'],
            ['2311016310003', 'Fajar Al-Farisi', '2311016310003@mhs.ulm.ac.id', 'S1 Ilmu Komputer (FMIPA ULM)', 'ILKOM-A', 'Dr. Muhammad Faisal, S.Si., M.Cs.', 'unregistered'],
            // S1 Pendidikan Ilmu Komputer - FKIP ULM (Kampus Banjarmasin)
            ['2310131110001', 'Hendra Saputra', '2310131110001@mhs.ulm.ac.id', 'S1 Pendidikan Ilmu Komputer (FKIP ULM)', 'PILKOM-A', 'Rina Wahyuni, S.Pd., M.Pd.', 'unregistered'],
            ['2310131220002', 'Putri Wulandari', '2310131220002@mhs.ulm.ac.id', 'S1 Pendidikan Ilmu Komputer (FKIP ULM)', 'PILKOM-A', 'Rina Wahyuni, S.Pd., M.Pd.', 'unregistered'],
            ['2310131310003', 'Bayu Kurniawan', '2310131310003@mhs.ulm.ac.id', 'S1 Pendidikan Ilmu Komputer (FKIP ULM)', 'PILKOM-A', 'Rina Wahyuni, S.Pd., M.Pd.', 'unregistered'],
        ];

        $studentsByClass = ['TI-A' => [], 'ILKOM-A' => [], 'PILKOM-A' => []];
        foreach ($studentSpecs as [$nim, $name, $email, $prodi, $className, $advisor, $faceStatus]) {
            $studentId = $this->ensureUser([
                'identity_number'       => $nim,
                'role'                  => 'student',
                'full_name'             => $name,
                'email'                 => $email,
                'prodi'                 => $prodi,
                'semester_active'       => '5 (Ganjil 2026/2027)',
                'active_semester'       => 5,
                'class_name'            => $className,
                'academic_advisor_name' => $advisor,
                'reminder_enabled'      => 1,
            ]);
            $studentsByClass[$className][$nim] = $studentId;
            $this->ensureFaceProfile($studentId, $faceStatus);
        }

        // 4. 6 Real ULM Campus Locations (Banjarmasin Kayutangi & Banjarbaru A. Yani KM 36)
        $locations = [
            'FT-BJM-LABRPL'   => $this->ensureLocation('FT-BJM-LABRPL', 'Gedung Fakultas Teknik ULM (Banjarmasin)', 'Lab Rekayasa Perangkat Lunak', -3.2891840, 114.5948040, 120),
            'FT-BJM-LABJAR'   => $this->ensureLocation('FT-BJM-LABJAR', 'Gedung Fakultas Teknik ULM (Banjarmasin)', 'Lab Jaringan & Keamanan Komputer', -3.2893100, 114.5949200, 120),
            'FT-BJM-R204'     => $this->ensureLocation('FT-BJM-R204', 'Gedung Kuliah FT ULM (Banjarmasin)', 'Ruang Kuliah TI 204', -3.2890500, 114.5946800, 120),
            'FKIP-BJM-LABKOM' => $this->ensureLocation('FKIP-BJM-LABKOM', 'Gedung FKIP ULM (Kayutangi Banjarmasin)', 'Lab Pendidikan Ilmu Komputer', -3.2982500, 114.5854500, 120),
            'FMIPA-BJB-LABIK' => $this->ensureLocation('FMIPA-BJB-LABIK', 'Gedung FMIPA ULM (Banjarbaru)', 'Lab Ilmu Komputer', -3.4470000, 114.8440000, 150),
            'FT-BJB-AULA'     => $this->ensureLocation('FT-BJB-AULA', 'Gedung Fakultas Teknik ULM (Banjarbaru)', 'Ruang Kuliah Bersama FT', -3.4448000, 114.8405000, 150),
        ];

        // 5. 8 ULM Courses
        $courseSpecs = [
            ['ULM-TI501', 'Pemrograman Mobile', 3, 'TI-A', 'Ganjil 2026/2027', $lecturers['rahmad'], $locations['FT-BJM-LABRPL']],
            ['ULM-TI502', 'Manajemen Basis Data', 3, 'TI-A', 'Ganjil 2026/2027', $lecturers['rahmad'], $locations['FT-BJM-R204']],
            ['ULM-TI503', 'Jaringan Komputer & Keamanan Jaringan', 3, 'TI-A', 'Ganjil 2026/2027', $lecturers['nurul'], $locations['FT-BJM-LABJAR']],
            ['ULM-TI504', 'Rekayasa Perangkat Lunak Lahan Basah', 3, 'TI-A', 'Ganjil 2026/2027', $lecturers['nurul'], $locations['FT-BJM-LABRPL']],
            ['ULM-IK501', 'Kecerdasan Artifisial', 3, 'ILKOM-A', 'Ganjil 2026/2027', $lecturers['faisal'], $locations['FMIPA-BJB-LABIK']],
            ['ULM-IK502', 'Pengolahan Citra Digital', 3, 'ILKOM-A', 'Ganjil 2026/2027', $lecturers['faisal'], $locations['FMIPA-BJB-LABIK']],
            ['ULM-PK501', 'Pengembangan Media Pembelajaran Digital', 3, 'PILKOM-A', 'Ganjil 2026/2027', $lecturers['rina'], $locations['FKIP-BJM-LABKOM']],
            ['ULM-PK502', 'Algoritma dan Struktur Data Lanjut', 3, 'PILKOM-A', 'Ganjil 2026/2027', $lecturers['rina'], $locations['FKIP-BJM-LABKOM']],
        ];

        $courses = [];
        foreach ($courseSpecs as [$code, $name, $sks, $className, $semester, $lecturerId, $locationId]) {
            $courses[$code] = $this->ensureCourse($code, $name, $sks, $className, $semester, $lecturerId, $locationId);
        }

        // 6. Enrollments matched by student program/class
        foreach ($courses as $code => $courseId) {
            $targetClass = match (true) {
                str_starts_with($code, 'ULM-TI') => 'TI-A',
                str_starts_with($code, 'ULM-IK') => 'ILKOM-A',
                default                          => 'PILKOM-A',
            };
            foreach ($studentsByClass[$targetClass] as $studentId) {
                $this->ensureEnrollment($courseId, $studentId);
            }
        }

        // 7. Weekly Schedules (Senin - Jumat + weekend fallback for demo convenience)
        $schedules = [
            [$courses['ULM-TI501'], 1, '08:00:00', '09:40:00', $locations['FT-BJM-LABRPL']],
            [$courses['ULM-TI502'], 1, '10:00:00', '11:40:00', $locations['FT-BJM-R204']],
            [$courses['ULM-TI503'], 2, '08:00:00', '09:40:00', $locations['FT-BJM-LABJAR']],
            [$courses['ULM-TI504'], 3, '13:00:00', '14:40:00', $locations['FT-BJM-LABRPL']],
            [$courses['ULM-TI501'], 4, '08:00:00', '09:40:00', $locations['FT-BJM-LABRPL']],
            [$courses['ULM-TI502'], 5, '09:30:00', '11:10:00', $locations['FT-BJM-R204']],
            [$courses['ULM-IK501'], 1, '08:00:00', '09:40:00', $locations['FMIPA-BJB-LABIK']],
            [$courses['ULM-IK502'], 3, '10:00:00', '11:40:00', $locations['FMIPA-BJB-LABIK']],
            [$courses['ULM-PK501'], 2, '10:00:00', '11:40:00', $locations['FKIP-BJM-LABKOM']],
            [$courses['ULM-PK502'], 4, '13:00:00', '14:40:00', $locations['FKIP-BJM-LABKOM']],
        ];

        $todayDow = ServerTime::dayOfWeekIso($now);
        if ($todayDow >= 6) {
            $schedules[] = [$courses['ULM-TI501'], $todayDow, '08:00:00', '09:40:00', $locations['FT-BJM-LABRPL']];
            $schedules[] = [$courses['ULM-IK501'], $todayDow, '10:00:00', '11:40:00', $locations['FMIPA-BJB-LABIK']];
            $schedules[] = [$courses['ULM-PK501'], $todayDow, '13:00:00', '14:40:00', $locations['FKIP-BJM-LABKOM']];
        }

        foreach ($schedules as [$courseId, $dow, $startTime, $endTime, $locationId]) {
            $this->ensureSchedule($courseId, $dow, $startTime, $endTime, $locationId);
        }

        // 8. Closed Sample Attendance Sessions & Records covering Hadir, Terlambat, Izin, Sakit, Tanpa Keterangan
        $mainStudentId   = $studentsByClass['TI-A']['2310817110001'];
        $secondStudentId = $studentsByClass['TI-A']['2310817220002'];
        $thirdStudentId  = $studentsByClass['TI-A']['2310817120004'];

        $d3 = $now->subDays(3)->format('Y-m-d');
        $d2 = $now->subDays(2)->format('Y-m-d');
        $d1 = $now->subDays(1)->format('Y-m-d');
        $d0 = $now->format('Y-m-d');

        $sessionMobile = $this->ensureClosedSession(
            $courses['ULM-TI501'],
            $locations['FT-BJM-LABRPL'],
            12,
            $d3,
            $lecturers['rahmad'],
            '08:00:00',
            '08:15:00',
            '08:45:00'
        );
        $this->ensureAttendanceRecord($sessionMobile, $mainStudentId, AttendanceStatus::HADIR, 0, $d3 . ' 08:04:00', -3.2891900, 114.5948100, 14.20, 0.9240, 'FACE_BIOMETRIC');
        $this->ensureAttendanceRecord($sessionMobile, $secondStudentId, AttendanceStatus::HADIR, 1, $d3 . ' 08:21:00', -3.2892100, 114.5948300, 19.80, 0.8910, 'FACE_BIOMETRIC');

        $sessionBd = $this->ensureClosedSession(
            $courses['ULM-TI502'],
            $locations['FT-BJM-R204'],
            11,
            $d2,
            $lecturers['rahmad'],
            '10:00:00',
            '10:15:00',
            '10:45:00'
        );
        $this->ensureAttendanceRecord($sessionBd, $mainStudentId, AttendanceStatus::TANPA_KETERANGAN, 0, $d2 . ' 10:45:00', null, null, null, null, 'MANUAL_LECTURER');
        $this->ensureAttendanceRecord($sessionBd, $thirdStudentId, AttendanceStatus::HADIR, 0, $d2 . ' 10:03:00', -3.2890600, 114.5946900, 11.40, 0.9120, 'FACE_BIOMETRIC');

        $sessionJarkom = $this->ensureClosedSession(
            $courses['ULM-TI503'],
            $locations['FT-BJM-LABJAR'],
            10,
            $d1,
            $lecturers['nurul'],
            '08:00:00',
            '08:15:00',
            '08:45:00'
        );
        $this->ensureAttendanceRecord($sessionJarkom, $mainStudentId, AttendanceStatus::IZIN, 0, $d1 . ' 08:00:00', null, null, null, null, 'LEAVE_APPROVED');

        $sessionRpl = $this->ensureClosedSession(
            $courses['ULM-TI504'],
            $locations['FT-BJM-LABRPL'],
            11,
            $d0,
            $lecturers['nurul'],
            '08:00:00',
            '08:15:00',
            '08:45:00'
        );
        $this->ensureAttendanceRecord($sessionRpl, $mainStudentId, AttendanceStatus::SAKIT, 0, $d0 . ' 08:00:00', null, null, null, null, 'LEAVE_APPROVED');

        // 9. Sample Leave Requests (idempotent check by student_id + session_id + course_id)
        $this->ensureLeaveRequest([
            'student_id'               => $mainStudentId,
            'session_id'               => $sessionJarkom,
            'course_id'                => $courses['ULM-TI503'],
            'type'                     => 'izin',
            'reason'                   => 'Mewakili Fakultas Teknik ULM pada lomba GEMASTIK tingkat nasional.',
            'attachment_path'          => null,
            'attachment_original_name' => 'surat-tugas-dekan-ft-ulm.pdf',
            'attachment_mime'          => 'application/pdf',
            'attachment_size'          => 138400,
            'status'                   => 'approved',
            'reviewed_by'              => $lecturers['nurul'],
            'reviewer_note'            => 'Disetujui, sukses membawa nama baik ULM.',
            'reviewed_at'              => $this->nowDb,
        ]);

        $this->ensureLeaveRequest([
            'student_id'               => $secondStudentId,
            'session_id'               => $sessionBd,
            'course_id'                => $courses['ULM-TI502'],
            'type'                     => 'sakit',
            'reason'                   => 'Demam tinggi, melampirkan surat keterangan klinik.',
            'attachment_path'          => null,
            'attachment_original_name' => 'surat-dokter-klinik-ulm.pdf',
            'attachment_mime'          => 'application/pdf',
            'attachment_size'          => 96500,
            'status'                   => 'pending',
            'reviewed_by'              => null,
            'reviewer_note'            => null,
            'reviewed_at'              => null,
        ]);

        // 10. Sample Notifications (idempotent check by user_id + type + title)
        $this->ensureNotification($mainStudentId, 'attendance_recorded', 'Presensi tercatat', 'Pemrograman Mobile (FT ULM Banjarmasin) tercatat Hadir.', $sessionMobile, 0);
        $this->ensureNotification($mainStudentId, 'leave_reviewed', 'Surat izin disetujui', 'Pengajuan izin Jaringan Komputer & Keamanan Jaringan telah disetujui dosen.', $sessionJarkom, 0);
        $this->ensureNotification($adminId, 'face_reset_requested', 'Permintaan reset wajah baru', 'Mahasiswa Muhammad Naufal Pratama (2310817310003) mengajukan pendaftaran ulang wajah.', $studentsByClass['TI-A']['2310817310003'], 0);
    }

    /**
     * @param array<string, mixed> $attrs
     */
    private function ensureUser(array $attrs): int
    {
        $existing = $this->db->table('users')
            ->where('identity_number', $attrs['identity_number'])
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $this->db->table('users')->insert([
            'identity_number'       => $attrs['identity_number'],
            'password_hash'         => $this->passwordHash,
            'role'                  => $attrs['role'],
            'full_name'             => $attrs['full_name'],
            'email'                 => $attrs['email'] ?? null,
            'prodi'                 => $attrs['prodi'] ?? null,
            'semester_active'       => $attrs['semester_active'] ?? null,
            'active_semester'       => $attrs['active_semester'] ?? null,
            'class_name'            => $attrs['class_name'] ?? null,
            'academic_advisor_name' => $attrs['academic_advisor_name'] ?? null,
            'reminder_enabled'      => $attrs['reminder_enabled'] ?? 1,
            'is_active'             => 1,
            'created_at'            => $this->nowDb,
            'updated_at'            => $this->nowDb,
        ]);

        return (int) $this->db->insertID();
    }

    private function ensureFaceProfile(int $userId, string $status): void
    {
        $existing = $this->db->table('face_profiles')
            ->where('user_id', $userId)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $isPending = $status === 'pending_reregistration';

        $this->db->table('face_profiles')->insert([
            'user_id'                 => $userId,
            'status'                  => $status,
            'model_version'           => $isPending ? 'mobilefacenet_v1' : null,
            'is_locked'               => $isPending ? 1 : 0,
            'reregister_reason'       => $isPending ? 'Ganti HP baru dan pembaruan foto wajah.' : null,
            'reregister_requested_at' => $isPending ? $this->nowDb : null,
            'created_at'              => $this->nowDb,
            'updated_at'              => $this->nowDb,
        ]);

        if ($isPending) {
            $this->db->table('face_audit_logs')->insert([
                'user_id'         => $userId,
                'actor_id'        => $userId,
                'action'          => 'requested',
                'previous_status' => 'registered',
                'new_status'      => 'pending_reregistration',
                'reason'          => 'Ganti HP baru dan pembaruan foto wajah.',
                'note'            => null,
                'created_at'      => $this->nowDb,
            ]);
        }
    }

    private function ensureLocation(
        string $code,
        string $buildingName,
        string $roomName,
        float $lat,
        float $lng,
        int $radiusMeters
    ): int {
        $existing = $this->db->table('locations')->where('code', $code)->get()->getRowArray();
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $this->db->table('locations')->insert([
            'code'          => $code,
            'building_name' => $buildingName,
            'room_name'     => $roomName,
            'latitude'      => $lat,
            'longitude'     => $lng,
            'radius_meters' => $radiusMeters,
            'is_active'     => 1,
            'created_at'    => $this->nowDb,
            'updated_at'    => $this->nowDb,
        ]);

        return (int) $this->db->insertID();
    }

    private function ensureCourse(
        string $code,
        string $name,
        int $sks,
        string $className,
        string $semesterLabel,
        int $lecturerId,
        int $locationId
    ): int {
        $existing = $this->db->table('courses')
            ->where('code', $code)
            ->where('class_name', $className)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $this->db->table('courses')->insert([
            'code'                   => $code,
            'name'                   => $name,
            'sks'                    => $sks,
            'class_name'             => $className,
            'semester_label'         => $semesterLabel,
            'lecturer_id'            => $lecturerId,
            'default_location_id'    => $locationId,
            'min_attendance_pct'     => 75,
            'total_planned_meetings' => 16,
            'created_at'             => $this->nowDb,
            'updated_at'             => $this->nowDb,
        ]);

        return (int) $this->db->insertID();
    }

    private function ensureEnrollment(int $courseId, int $studentId): void
    {
        $existing = $this->db->table('course_enrollments')
            ->where('course_id', $courseId)
            ->where('student_id', $studentId)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $this->db->table('course_enrollments')->insert([
            'course_id'  => $courseId,
            'student_id' => $studentId,
            'created_at' => $this->nowDb,
        ]);
    }

    private function ensureSchedule(int $courseId, int $dow, string $startTime, string $endTime, int $locationId): void
    {
        $existing = $this->db->table('course_schedules')
            ->where('course_id', $courseId)
            ->where('day_of_week', $dow)
            ->where('start_time', $startTime)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $this->db->table('course_schedules')->insert([
            'course_id'   => $courseId,
            'day_of_week' => $dow,
            'start_time'  => $startTime,
            'end_time'    => $endTime,
            'location_id' => $locationId,
            'created_at'  => $this->nowDb,
            'updated_at'  => $this->nowDb,
        ]);
    }

    private function ensureClosedSession(
        int $courseId,
        int $locationId,
        int $meetingNumber,
        string $sessionDate,
        int $openedBy,
        string $openTime,
        string $deadlineTime,
        string $closeTime
    ): int {
        $existing = $this->db->table('attendance_sessions')
            ->where('course_id', $courseId)
            ->where('meeting_number', $meetingNumber)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $this->db->table('attendance_sessions')->insert([
            'course_id'                  => $courseId,
            'schedule_id'                => null,
            'location_id'                => $locationId,
            'meeting_number'             => $meetingNumber,
            'session_date'               => $sessionDate,
            'opened_by'                  => $openedBy,
            'opened_at'                  => $sessionDate . ' ' . $openTime,
            'duration_minutes'           => 45,
            'on_time_tolerance_minutes'  => 15,
            'on_time_deadline_at'        => $sessionDate . ' ' . $deadlineTime,
            'expires_at'                 => $sessionDate . ' ' . $closeTime,
            'closed_at'                  => $sessionDate . ' ' . $closeTime,
            'status'                     => 'closed',
            'created_at'                 => $this->nowDb,
            'updated_at'                 => $this->nowDb,
        ]);

        return (int) $this->db->insertID();
    }

    private function ensureAttendanceRecord(
        int $sessionId,
        int $studentId,
        string $status,
        int $isLate,
        string $recordedAt,
        ?float $lat,
        ?float $lng,
        ?float $distanceMeters,
        ?float $similarity,
        string $method
    ): void {
        $existing = $this->db->table('attendance_records')
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $this->db->table('attendance_records')->insert([
            'attendance_code'       => AttendanceCodeGenerator::generate(),
            'session_id'            => $sessionId,
            'student_id'            => $studentId,
            'status'                => $status,
            'is_late'               => $isLate,
            'recorded_at'           => $recordedAt,
            'latitude'              => $lat,
            'longitude'             => $lng,
            'distance_meters'       => $distanceMeters,
            'gps_accuracy_meters'   => $lat !== null ? 10.00 : null,
            'face_similarity_score' => $similarity,
            'liveness_passed'       => $method === 'FACE_BIOMETRIC' ? 1 : 0,
            'verification_method'   => $method,
            'is_manual'             => 0,
            'note'                  => null,
            'created_at'            => $this->nowDb,
            'updated_at'            => $this->nowDb,
        ]);
    }

    /**
     * @param array<string, mixed> $attrs
     */
    private function ensureLeaveRequest(array $attrs): void
    {
        $existing = $this->db->table('leave_requests')
            ->where('student_id', $attrs['student_id'])
            ->where('session_id', $attrs['session_id'])
            ->where('course_id', $attrs['course_id'])
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $this->db->table('leave_requests')->insert(array_merge($attrs, [
            'created_at' => $this->nowDb,
            'updated_at' => $this->nowDb,
        ]));
    }

    private function ensureNotification(
        int $userId,
        string $type,
        string $title,
        string $body,
        ?int $referenceId,
        int $isRead
    ): void {
        $existing = $this->db->table('notifications')
            ->where('user_id', $userId)
            ->where('type', $type)
            ->where('title', $title)
            ->get()
            ->getRowArray();

        if ($existing !== null) {
            return;
        }

        $this->db->table('notifications')->insert([
            'user_id'      => $userId,
            'type'         => $type,
            'title'        => $title,
            'body'         => $body,
            'reference_id' => $referenceId,
            'is_read'      => $isRead,
            'created_at'   => $this->nowDb,
        ]);
    }
}
