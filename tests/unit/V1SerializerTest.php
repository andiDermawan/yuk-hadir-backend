<?php

use App\Libraries\AttendanceStatus;
use App\Libraries\V1Serializer;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class V1SerializerTest extends CIUnitTestCase
{
    public function testRoleMappingToFrontend(): void
    {
        $this->assertSame('mahasiswa', V1Serializer::roleToFrontend('student'));
        $this->assertSame('dosen', V1Serializer::roleToFrontend('lecturer'));
        $this->assertSame('admin', V1Serializer::roleToFrontend('admin'));
    }

    public function testStatusMappingBetweenDbAndFrontend(): void
    {
        $this->assertSame('HADIR', V1Serializer::statusToFrontend(AttendanceStatus::HADIR));
        $this->assertSame('TERLAMBAT', V1Serializer::statusToFrontend(AttendanceStatus::HADIR, true));
        $this->assertSame('IZIN', V1Serializer::statusToFrontend(AttendanceStatus::IZIN));
        $this->assertSame('SAKIT', V1Serializer::statusToFrontend(AttendanceStatus::SAKIT));
        $this->assertSame('ALPA', V1Serializer::statusToFrontend(AttendanceStatus::TANPA_KETERANGAN));
        $this->assertSame('BELUM_ABSEN', V1Serializer::statusToFrontend('belum'));

        $this->assertSame(AttendanceStatus::HADIR, V1Serializer::statusFromFrontend('HADIR'));
        $this->assertSame(AttendanceStatus::HADIR, V1Serializer::statusFromFrontend('TERLAMBAT'));
        $this->assertSame(AttendanceStatus::IZIN, V1Serializer::statusFromFrontend('IZIN'));
        $this->assertSame(AttendanceStatus::SAKIT, V1Serializer::statusFromFrontend('SAKIT'));
        $this->assertSame(AttendanceStatus::TANPA_KETERANGAN, V1Serializer::statusFromFrontend('ALPA'));
        $this->assertSame(AttendanceStatus::TANPA_KETERANGAN, V1Serializer::statusFromFrontend('TANPA_KETERANGAN'));
        $this->assertNull(V1Serializer::statusFromFrontend('UNKNOWN'));
    }

    public function testLateFlagMapsToTerlambatInRecordAndRoster(): void
    {
        $rec = V1Serializer::attendanceRecord([
            'id'                    => 10,
            'session_id'            => 4,
            'course_code'           => 'TI-501',
            'course_name'           => 'Pemrograman Mobile',
            'meeting_number'        => 13,
            'building_name'         => 'Gedung Teknik',
            'room_name'             => 'Lab 1',
            'status'                => AttendanceStatus::HADIR,
            'is_late'               => 1,
            'verification_method'   => 'FACE_BIOMETRIC',
            'recorded_at'           => '2026-12-15 08:25:00',
            'face_similarity_score' => 0.88,
            'distance_meters'       => 20.0,
        ]);
        $this->assertSame('TERLAMBAT', $rec['status']);

        $roster = V1Serializer::rosterItem(
            ['id' => 5, 'identity_number' => '2201001', 'full_name' => 'Budi', 'class_name' => 'A'],
            [
                'status'                => AttendanceStatus::HADIR,
                'is_late'               => 1,
                'verification_method'   => 'MANUAL_LECTURER',
                'is_manual'             => 1,
                'face_similarity_score' => null,
                'distance_meters'       => null,
                'note'                  => 'Terlambat',
                'recorded_at'           => '2026-12-15 08:25:00',
            ]
        );
        $this->assertSame('TERLAMBAT', $roster['status']);
    }

    public function testSimilarityScoreNormalization(): void
    {
        $this->assertSame(0.88, V1Serializer::normalizeSimilarityScore(0.88));
        $this->assertSame(0.915, V1Serializer::normalizeSimilarityScore(91.5));
        $this->assertSame(1.0, V1Serializer::normalizeSimilarityScore(150.0));
        $this->assertSame(0.0, V1Serializer::normalizeSimilarityScore(-0.5));
    }

    public function testUserSerializationCastsIdsAndDates(): void
    {
        $user = [
            'id'              => 3,
            'role'            => 'student',
            'identity_number' => '220101001',
            'full_name'       => 'Budi Santoso',
            'email'           => 'budi.demo@hadira.ac.id',
            'prodi'           => 'Teknik Informatika',
            'active_semester' => 4,
            'semester_active' => '4 (Genap 2026/2027)',
            'class_name'      => 'TI-4A',
        ];
        $device = ['device_id' => 'DEV-01'];
        $face   = [
            'status'            => 'registered',
            'is_locked'         => 1,
            'consent_agreed_at' => '2026-12-15 10:00:00',
        ];

        $out = V1Serializer::user($user, $device, $face);

        $this->assertSame('3', $out['id']);
        $this->assertSame('mahasiswa', $out['role']);
        $this->assertSame('220101001', $out['identifier']);
        $this->assertSame(4, $out['active_semester']);
        $this->assertSame('DEV-01', $out['bound_device_id']);
        $this->assertTrue($out['has_face_profile']);
        $this->assertTrue($out['face_is_locked']);
        $this->assertSame('registered', $out['face_status']);
        $this->assertSame('2026-12-15T10:00:00+08:00', $out['face_enrolled_at']);
    }

    public function testPendingReregistrationStillCountsAsRegisteredUntilAdminResets(): void
    {
        $user = [
            'id'              => 3,
            'role'            => 'student',
            'identity_number' => '220101001',
            'full_name'       => 'Budi Santoso',
            'email'           => '',
        ];

        $pending = V1Serializer::user($user, null, [
            'status'            => 'pending_reregistration',
            'is_locked'         => 1,
            'consent_agreed_at' => '2026-12-15 10:00:00',
        ]);
        $this->assertTrue($pending['has_face_profile']);
        $this->assertTrue($pending['face_is_locked']);
        $this->assertSame('pending_reregistration', $pending['face_status']);
        $this->assertSame('220101001@yukhadir.ac.id', $pending['email']);

        $unregistered = V1Serializer::user($user, null, [
            'status'    => 'unregistered',
            'is_locked' => 0,
        ]);
        $this->assertFalse($unregistered['has_face_profile']);
        $this->assertFalse($unregistered['face_is_locked']);
        $this->assertSame('unregistered', $unregistered['face_status']);

        $deleted = V1Serializer::user($user, null, [
            'status'    => 'deleted',
            'is_locked' => 0,
        ]);
        $this->assertFalse($deleted['has_face_profile']);
        $this->assertFalse($deleted['face_is_locked']);
        $this->assertSame('deleted', $deleted['face_status']);
    }

    public function testNotificationSerialization(): void
    {
        $out = V1Serializer::notification([
            'id'         => 12,
            'type'       => 'class_started',
            'title'      => 'Kelas dimulai',
            'body'       => 'Pemrograman Mobile dibuka.',
            'is_read'    => 0,
            'created_at' => '2026-12-15 08:00:00',
        ]);

        $this->assertSame('12', $out['id']);
        $this->assertSame('class_started', $out['type']);
        $this->assertSame('Kelas dimulai', $out['title']);
        $this->assertSame('Pemrograman Mobile dibuka.', $out['body']);
        $this->assertFalse($out['is_read']);
        $this->assertSame('2026-12-15T08:00:00+08:00', $out['created_at']);
    }

    public function testTodayClassParsesSemesterWithoutMatchingAcademicYear(): void
    {
        $location = [
            'id'            => 1,
            'building_name' => 'Gedung FT ULM',
            'room_name'     => 'Lab RPL',
            'latitude'      => -3.289184,
            'longitude'     => 114.594804,
            'radius_meters' => 120,
        ];
        $baseCourse = [
            'id'         => 1,
            'code'       => 'ULM-TI501',
            'name'       => 'Pemrograman Mobile',
            'class_name' => 'TI-A',
        ];

        $yearOnly = V1Serializer::todayClass(
            array_merge($baseCourse, ['semester_label' => 'Ganjil 2026/2027']),
            ['full_name' => 'Dr. Rahmad'],
            $location,
            null,
            20,
            null,
            null,
            null
        );
        $this->assertSame(5, $yearOnly['semester']);

        $withPrefix = V1Serializer::todayClass(
            array_merge($baseCourse, ['semester_label' => '4 (Genap 2026/2027)']),
            ['full_name' => 'Dr. Rahmad'],
            $location,
            null,
            20,
            null,
            null,
            null
        );
        $this->assertSame(4, $withPrefix['semester']);

        $withWord = V1Serializer::todayClass(
            array_merge($baseCourse, ['semester_label' => 'Semester 7 (Ganjil 2026/2027)']),
            ['full_name' => 'Dr. Rahmad'],
            $location,
            null,
            20,
            null,
            null,
            null
        );
        $this->assertSame(7, $withWord['semester']);
    }
}
