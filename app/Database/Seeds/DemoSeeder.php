<?php

namespace App\Database\Seeds;

use App\Libraries\AttendanceCodeGenerator;
use App\Libraries\AttendanceStatus;
use App\Libraries\ServerTime;
use CodeIgniter\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run()
    {
        $existing = $this->db->table('users')->where('identity_number', 'ADMIN01')->get()->getRowArray();
        if ($existing !== null) {
            return;
        }

        $now     = ServerTime::now();
        $nowDb   = ServerTime::toDb($now);
        $today   = ServerTime::todayDate($now);
        $pass    = password_hash('password123', PASSWORD_BCRYPT);

        // 1. Users: 1 Admin, 2 Lecturers, 8 Students
        $this->db->table('users')->insertBatch([
            [
                'identity_number'       => 'ADMIN01',
                'password_hash'         => $pass,
                'role'                  => 'admin',
                'full_name'             => 'Bagian Akademik',
                'email'                 => 'akademik@hadira.ac.id',
                'prodi'                 => null,
                'semester_active'       => null,
                'active_semester'       => null,
                'class_name'            => null,
                'academic_advisor_name' => null,
                'reminder_enabled'      => 1,
                'is_active'             => 1,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ],
            [
                'identity_number'       => '19850101',
                'password_hash'         => $pass,
                'role'                  => 'lecturer',
                'full_name'             => 'Dr. Ahmad Fauzi, M.Kom.',
                'email'                 => 'ahmad.fauzi@hadira.ac.id',
                'prodi'                 => 'Teknologi Informasi',
                'semester_active'       => null,
                'active_semester'       => null,
                'class_name'            => null,
                'academic_advisor_name' => null,
                'reminder_enabled'      => 1,
                'is_active'             => 1,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ],
            [
                'identity_number'       => '0412088901',
                'password_hash'         => $pass,
                'role'                  => 'lecturer',
                'full_name'             => 'Dr. Hendra Wijaya, M.Kom.',
                'email'                 => 'hendra.wijaya@hadira.ac.id',
                'prodi'                 => 'Teknik Informatika',
                'semester_active'       => null,
                'active_semester'       => null,
                'class_name'            => null,
                'academic_advisor_name' => null,
                'reminder_enabled'      => 1,
                'is_active'             => 1,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ],
        ]);

        $lecturerId       = (int) $this->db->table('users')->where('identity_number', '19850101')->get()->getRow()->id;
        $hendraLecturerId = (int) $this->db->table('users')->where('identity_number', '0412088901')->get()->getRow()->id;

        $studentRows = [
            ['2201001', 'Mahasiswa Contoh', 'mahasiswa.contoh@hadira.ac.id', 'Teknologi Informasi', 5, '5 (Ganjil 2026/2027)', 'A'],
            ['2201002', 'Siti Rahmawati', 'siti.rahmawati@hadira.ac.id', 'Teknologi Informasi', 5, '5 (Ganjil 2026/2027)', 'A'],
            ['2201003', 'Budi Santoso', 'budi.santoso@hadira.ac.id', 'Teknologi Informasi', 5, '5 (Ganjil 2026/2027)', 'A'],
            ['2201004', 'Dewi Lestari', 'dewi.lestari@hadira.ac.id', 'Teknologi Informasi', 5, '5 (Ganjil 2026/2027)', 'A'],
            ['2201005', 'Rizky Pratama', 'rizky.pratama@hadira.ac.id', 'Teknologi Informasi', 5, '5 (Ganjil 2026/2027)', 'A'],
            ['220101001', 'Budi Santoso (Demo)', 'budi.demo@hadira.ac.id', 'Teknik Informatika', 4, '4 (Genap 2026/2027)', 'TI-4A'],
            ['220101002', 'Siti Rahma (Demo)', 'siti.demo@hadira.ac.id', 'Teknik Informatika', 4, '4 (Genap 2026/2027)', 'TI-4A'],
            ['220101003', 'Dimas Pratama (Demo)', 'dimas.demo@hadira.ac.id', 'Teknik Informatika', 4, '4 (Genap 2026/2027)', 'TI-4A'],
        ];

        foreach ($studentRows as [$nim, $name, $email, $prodi, $semNum, $semLabel, $cls]) {
            $this->db->table('users')->insert([
                'identity_number'       => $nim,
                'password_hash'         => $pass,
                'role'                  => 'student',
                'full_name'             => $name,
                'email'                 => $email,
                'prodi'                 => $prodi,
                'semester_active'       => $semLabel,
                'active_semester'       => $semNum,
                'class_name'            => $cls,
                'academic_advisor_name' => 'Dr. Ahmad Fauzi, M.Kom.',
                'reminder_enabled'      => 1,
                'is_active'             => 1,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ]);
        }

        $students = $this->db->table('users')->where('role', 'student')->orderBy('id', 'ASC')->get()->getResultArray();
        $mainStudentId = (int) $students[0]['id'];

        // Pre-initialize face_profiles as unregistered for students
        foreach ($students as $st) {
            $this->db->table('face_profiles')->insert([
                'user_id'    => (int) $st['id'],
                'status'     => 'unregistered',
                'is_locked'  => 0,
                'created_at' => $nowDb,
                'updated_at' => $nowDb,
            ]);
        }

        // 2. Locations (Geofence points)
        $this->db->table('locations')->insertBatch([
            [
                'code'          => 'LAB-1',
                'building_name' => 'Gedung Teknik',
                'room_name'     => 'Lab 1',
                'latitude'      => -3.2986100,
                'longitude'     => 114.5891100,
                'radius_meters' => 100,
                'is_active'     => 1,
                'created_at'    => $nowDb,
                'updated_at'    => $nowDb,
            ],
            [
                'code'          => 'R-23',
                'building_name' => 'Gedung Teknik',
                'room_name'     => 'Ruang 2.3',
                'latitude'      => -3.2987500,
                'longitude'     => 114.5892500,
                'radius_meters' => 100,
                'is_active'     => 1,
                'created_at'    => $nowDb,
                'updated_at'    => $nowDb,
            ],
            [
                'code'          => 'R-31',
                'building_name' => 'Gedung Teknik',
                'room_name'     => 'Ruang 3.1',
                'latitude'      => -3.2988200,
                'longitude'     => 114.5893200,
                'radius_meters' => 100,
                'is_active'     => 1,
                'created_at'    => $nowDb,
                'updated_at'    => $nowDb,
            ],
            [
                'code'          => 'UTAMA',
                'building_name' => 'Gedung Utama',
                'room_name'     => 'Aula Utama',
                'latitude'      => -3.2990000,
                'longitude'     => 114.5895000,
                'radius_meters' => 120,
                'is_active'     => 1,
                'created_at'    => $nowDb,
                'updated_at'    => $nowDb,
            ],
        ]);

        $locLab1 = (int) $this->db->table('locations')->where('code', 'LAB-1')->get()->getRow()->id;
        $locR23  = (int) $this->db->table('locations')->where('code', 'R-23')->get()->getRow()->id;
        $locR31  = (int) $this->db->table('locations')->where('code', 'R-31')->get()->getRow()->id;

        // 3. Courses
        $coursesData = [
            ['TI-501', 'Pemrograman Mobile', 3, 'A', 'Ganjil 2026/2027', $lecturerId, $locLab1, 75, 16],
            ['TI-502', 'Basis Data', 3, 'A', 'Ganjil 2026/2027', $lecturerId, $locR23, 75, 16],
            ['TI-503', 'Rekayasa Perangkat Lunak', 3, 'A', 'Ganjil 2026/2027', $lecturerId, $locR31, 75, 16],
            ['TI-504', 'Jaringan Komputer', 3, 'A', 'Ganjil 2026/2027', $lecturerId, $locLab1, 75, 16],
            ['TI-401', 'Pemrograman Mobile (TI-4A)', 3, 'TI-4A', 'Genap 2026/2027', $hendraLecturerId, $locLab1, 75, 16],
        ];

        foreach ($coursesData as $c) {
            $this->db->table('courses')->insert([
                'code'                   => $c[0],
                'name'                   => $c[1],
                'sks'                    => $c[2],
                'class_name'             => $c[3],
                'semester_label'         => $c[4],
                'lecturer_id'            => $c[5],
                'default_location_id'    => $c[6],
                'min_attendance_pct'     => $c[7],
                'total_planned_meetings' => $c[8],
                'created_at'             => $nowDb,
                'updated_at'             => $nowDb,
            ]);
        }

        $courseMobile = (int) $this->db->table('courses')->where('code', 'TI-501')->get()->getRow()->id;
        $courseBd     = (int) $this->db->table('courses')->where('code', 'TI-502')->get()->getRow()->id;
        $courseRpl    = (int) $this->db->table('courses')->where('code', 'TI-503')->get()->getRow()->id;
        $courseJarkom = (int) $this->db->table('courses')->where('code', 'TI-504')->get()->getRow()->id;
        $courseTi4a   = (int) $this->db->table('courses')->where('code', 'TI-401')->get()->getRow()->id;

        // 4. Enrollments for all students
        foreach ([$courseMobile, $courseBd, $courseRpl, $courseJarkom, $courseTi4a] as $courseId) {
            foreach ($students as $st) {
                $this->db->table('course_enrollments')->insert([
                    'course_id'  => $courseId,
                    'student_id' => (int) $st['id'],
                    'created_at' => $nowDb,
                ]);
            }
        }

        // 5. Weekly Schedules (Senin - Jumat)
        $todayDow = ServerTime::dayOfWeekIso($now);
        $scheduleRows = [
            [$courseMobile, 1, '08:00:00', '09:40:00', $locLab1],
            [$courseBd,     1, '10:00:00', '11:40:00', $locR23],
            [$courseRpl,    1, '13:00:00', '14:40:00', $locR31],
            [$courseJarkom, 2, '08:00:00', '09:40:00', $locLab1],
            [$courseTi4a,   2, '10:00:00', '11:40:00', $locLab1],
            [$courseBd,     3, '10:00:00', '11:40:00', $locR23],
            [$courseMobile, 4, '08:00:00', '09:40:00', $locLab1],
            [$courseRpl,    5, '13:00:00', '14:40:00', $locR31],
        ];
        // Also ensure today has schedules if seeded on weekend or another day for easy testing
        if ($todayDow >= 6) {
            $scheduleRows[] = [$courseMobile, $todayDow, '08:00:00', '09:40:00', $locLab1];
            $scheduleRows[] = [$courseBd, $todayDow, '10:00:00', '11:40:00', $locR23];
        }

        foreach ($scheduleRows as $s) {
            $this->db->table('course_schedules')->insert([
                'course_id'   => $s[0],
                'day_of_week' => $s[1],
                'start_time'  => $s[2],
                'end_time'    => $s[3],
                'location_id' => $s[4],
                'created_at'  => $nowDb,
                'updated_at'  => $nowDb,
            ]);
        }

        // 6. Sample Closed Attendance Sessions & Records covering all 4 statuses
        $yesterday = $now->subDays(1);
        $twoDaysAgo = $now->subDays(2);
        $threeDaysAgo = $now->subDays(3);

        $sessionsSeed = [
            [
                'course_id'                  => $courseMobile,
                'location_id'                => $locLab1,
                'meeting_number'             => 12,
                'session_date'               => $threeDaysAgo->format('Y-m-d'),
                'opened_at'                  => $threeDaysAgo->format('Y-m-d') . ' 08:00:00',
                'on_time_deadline_at'        => $threeDaysAgo->format('Y-m-d') . ' 08:15:00',
                'expires_at'                 => $threeDaysAgo->format('Y-m-d') . ' 08:45:00',
                'closed_at'                  => $threeDaysAgo->format('Y-m-d') . ' 08:45:00',
                'status'                     => 'closed',
                'student_status'             => AttendanceStatus::HADIR,
                'is_late'                    => 0,
            ],
            [
                'course_id'                  => $courseBd,
                'location_id'                => $locR23,
                'meeting_number'             => 11,
                'session_date'               => $twoDaysAgo->format('Y-m-d'),
                'opened_at'                  => $twoDaysAgo->format('Y-m-d') . ' 10:00:00',
                'on_time_deadline_at'        => $twoDaysAgo->format('Y-m-d') . ' 10:15:00',
                'expires_at'                 => $twoDaysAgo->format('Y-m-d') . ' 10:45:00',
                'closed_at'                  => $twoDaysAgo->format('Y-m-d') . ' 10:45:00',
                'status'                     => 'closed',
                'student_status'             => AttendanceStatus::TANPA_KETERANGAN,
                'is_late'                    => 0,
            ],
            [
                'course_id'                  => $courseJarkom,
                'location_id'                => $locLab1,
                'meeting_number'             => 10,
                'session_date'               => $yesterday->format('Y-m-d'),
                'opened_at'                  => $yesterday->format('Y-m-d') . ' 08:00:00',
                'on_time_deadline_at'        => $yesterday->format('Y-m-d') . ' 08:15:00',
                'expires_at'                 => $yesterday->format('Y-m-d') . ' 08:45:00',
                'closed_at'                  => $yesterday->format('Y-m-d') . ' 08:45:00',
                'status'                     => 'closed',
                'student_status'             => AttendanceStatus::IZIN,
                'is_late'                    => 0,
            ],
            [
                'course_id'                  => $courseRpl,
                'location_id'                => $locR31,
                'meeting_number'             => 11,
                'session_date'               => $today,
                'opened_at'                  => $today . ' 08:00:00',
                'on_time_deadline_at'        => $today . ' 08:15:00',
                'expires_at'                 => $today . ' 08:45:00',
                'closed_at'                  => $today . ' 08:45:00',
                'status'                     => 'closed',
                'student_status'             => AttendanceStatus::SAKIT,
                'is_late'                    => 0,
            ],
        ];

        $createdSessionIds = [];
        foreach ($sessionsSeed as $ss) {
            $this->db->table('attendance_sessions')->insert([
                'course_id'                  => $ss['course_id'],
                'schedule_id'                => null,
                'location_id'                => $ss['location_id'],
                'meeting_number'             => $ss['meeting_number'],
                'session_date'               => $ss['session_date'],
                'opened_by'                  => $lecturerId,
                'opened_at'                  => $ss['opened_at'],
                'duration_minutes'           => 45,
                'on_time_tolerance_minutes'  => 15,
                'on_time_deadline_at'        => $ss['on_time_deadline_at'],
                'expires_at'                 => $ss['expires_at'],
                'closed_at'                  => $ss['closed_at'],
                'status'                     => $ss['status'],
                'created_at'                 => $nowDb,
                'updated_at'                 => $nowDb,
            ]);
            $sessionId = (int) $this->db->insertID();
            $createdSessionIds[] = [$sessionId, $ss];

            $this->db->table('attendance_records')->insert([
                'attendance_code'       => AttendanceCodeGenerator::generate(),
                'session_id'            => $sessionId,
                'student_id'            => $mainStudentId,
                'status'                => $ss['student_status'],
                'is_late'               => $ss['is_late'],
                'recorded_at'           => $ss['opened_at'],
                'latitude'              => $ss['student_status'] === AttendanceStatus::HADIR ? -3.2986200 : null,
                'longitude'             => $ss['student_status'] === AttendanceStatus::HADIR ? 114.5891200 : null,
                'distance_meters'       => $ss['student_status'] === AttendanceStatus::HADIR ? 24.50 : null,
                'gps_accuracy_meters'   => $ss['student_status'] === AttendanceStatus::HADIR ? 12.00 : null,
                'face_similarity_score' => $ss['student_status'] === AttendanceStatus::HADIR ? 0.9150 : null,
                'liveness_passed'       => $ss['student_status'] === AttendanceStatus::HADIR ? 1 : 0,
                'verification_method'   => $ss['student_status'] === AttendanceStatus::HADIR
                    ? 'FACE_BIOMETRIC'
                    : (in_array($ss['student_status'], [AttendanceStatus::IZIN, AttendanceStatus::SAKIT], true)
                        ? 'LEAVE_APPROVED'
                        : 'MANUAL_LECTURER'),
                'is_manual'             => 0,
                'note'                  => null,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ]);
        }

        // 7. Sample Leave Requests (pending, approved, rejected)
        $this->db->table('leave_requests')->insertBatch([
            [
                'student_id'               => $mainStudentId,
                'session_id'               => $createdSessionIds[2][0],
                'course_id'                => $courseJarkom,
                'type'                     => 'izin',
                'reason'                   => 'Mengikuti lomba karya tulis ilmiah tingkat nasional.',
                'attachment_path'          => null,
                'attachment_original_name' => 'surat-tugas.pdf',
                'attachment_mime'          => 'application/pdf',
                'attachment_size'          => 124500,
                'status'                   => 'approved',
                'reviewed_by'              => $lecturerId,
                'reviewer_note'            => 'Disetujui, semangat lombanya.',
                'reviewed_at'              => $nowDb,
                'created_at'               => $nowDb,
                'updated_at'               => $nowDb,
            ],
            [
                'student_id'               => $mainStudentId,
                'session_id'               => $createdSessionIds[1][0],
                'course_id'                => $courseBd,
                'type'                     => 'sakit',
                'reason'                   => 'Demam dan disarankan istirahat oleh dokter.',
                'attachment_path'          => null,
                'attachment_original_name' => 'surat-dokter.pdf',
                'attachment_mime'          => 'application/pdf',
                'attachment_size'          => 98000,
                'status'                   => 'pending',
                'reviewed_by'              => null,
                'reviewer_note'            => null,
                'reviewed_at'              => null,
                'created_at'               => $nowDb,
                'updated_at'               => $nowDb,
            ],
            [
                'student_id'               => (int) $students[2]['id'],
                'session_id'               => $createdSessionIds[1][0],
                'course_id'                => $courseBd,
                'type'                     => 'izin',
                'reason'                   => 'Keperluan keluarga mendadak.',
                'attachment_path'          => null,
                'attachment_original_name' => null,
                'attachment_mime'          => null,
                'attachment_size'          => null,
                'status'                   => 'pending',
                'reviewed_by'              => null,
                'reviewer_note'            => null,
                'reviewed_at'              => null,
                'created_at'               => $nowDb,
                'updated_at'               => $nowDb,
            ],
        ]);

        // 8. Sample Notifications
        $this->db->table('notifications')->insertBatch([
            [
                'user_id'      => $mainStudentId,
                'type'         => 'attendance_recorded',
                'title'        => 'Presensi tercatat',
                'body'         => 'Pemrograman Mobile tercatat Hadir.',
                'reference_id' => $createdSessionIds[0][0],
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ],
            [
                'user_id'      => $mainStudentId,
                'type'         => 'leave_reviewed',
                'title'        => 'Surat izin disetujui',
                'body'         => 'Pengajuan izin untuk Jaringan Komputer telah disetujui dosen.',
                'reference_id' => null,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ],
            [
                'user_id'      => $mainStudentId,
                'type'         => 'room_changed',
                'title'        => 'Info ruang kuliah',
                'body'         => 'Rekayasa Perangkat Lunak menggunakan Ruang 3.1.',
                'reference_id' => $courseRpl,
                'is_read'      => 1,
                'created_at'   => $nowDb,
            ],
        ]);
    }
}
