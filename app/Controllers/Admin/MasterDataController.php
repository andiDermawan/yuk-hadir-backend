<?php

namespace App\Controllers\Admin;

use App\Libraries\ServerTime;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\CourseScheduleModel;
use App\Models\LocationModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class MasterDataController extends AdminBaseController
{
    public function index(): string
    {
        $db        = db_connect();
        $locations = (new LocationModel())->orderBy('id', 'ASC')->findAll();

        $courses = $db->table('courses c')
            ->select('c.*, u.full_name AS lecturer_name, l.building_name, l.room_name')
            ->join('users u', 'u.id = c.lecturer_id')
            ->join('locations l', 'l.id = c.default_location_id', 'left')
            ->orderBy('c.id', 'ASC')
            ->get()
            ->getResultArray();

        $enrollCountRows = $db->table('course_enrollments')
            ->select('course_id, COUNT(*) AS cnt')
            ->groupBy('course_id')
            ->get()
            ->getResultArray();

        $enrollCountsByCourse = [];
        foreach ($enrollCountRows as $row) {
            $enrollCountsByCourse[(int) $row['course_id']] = (int) $row['cnt'];
        }
        foreach ($courses as &$courseRow) {
            $courseRow['enrolled_count'] = $enrollCountsByCourse[(int) $courseRow['id']] ?? 0;
        }
        unset($courseRow);

        $schedules = $db->table('course_schedules cs')
            ->select('cs.*, c.code AS course_code, c.name AS course_name, c.class_name, l.building_name, l.room_name')
            ->join('courses c', 'c.id = cs.course_id')
            ->join('locations l', 'l.id = cs.location_id')
            ->orderBy('cs.day_of_week', 'ASC')
            ->orderBy('cs.start_time', 'ASC')
            ->get()
            ->getResultArray();

        $lecturers = (new UserModel())->where('role', 'lecturer')->where('is_active', 1)->orderBy('full_name', 'ASC')->findAll();
        $students  = (new UserModel())->where('role', 'student')->where('is_active', 1)->orderBy('identity_number', 'ASC')->findAll();

        return $this->renderAdmin('admin/academics', 'academics', 'Data Akademik & Lokasi Kampus', [
            'locations' => $locations,
            'courses'   => $courses,
            'schedules' => $schedules,
            'lecturers' => $lecturers,
            'students'  => $students,
        ]);
    }

    public function createLocation(): RedirectResponse
    {
        $code     = strtoupper(trim((string) $this->request->getPost('code')));
        $building = trim((string) $this->request->getPost('building_name'));
        $room     = trim((string) $this->request->getPost('room_name'));
        $lat      = $this->request->getPost('latitude');
        $lng      = $this->request->getPost('longitude');
        $radius   = (int) ($this->request->getPost('radius_meters') ?? 100);

        if ($code === '' || $building === '' || $room === '' || ! is_numeric($lat) || ! is_numeric($lng) || $radius <= 0) {
            return redirect()->back()->with('error', 'Kode, gedung, ruangan, koordinat GPS, dan radius (> 0) wajib diisi.');
        }

        $model = new LocationModel();
        if ($model->where('code', $code)->first()) {
            return redirect()->back()->with('error', 'Kode lokasi ' . $code . ' sudah ada.');
        }

        $nowDb = ServerTime::toDb();
        $model->insert([
            'code'          => $code,
            'building_name' => $building,
            'room_name'     => $room,
            'latitude'      => (float) $lat,
            'longitude'     => (float) $lng,
            'radius_meters' => $radius,
            'is_active'     => 1,
            'created_at'    => $nowDb,
            'updated_at'    => $nowDb,
        ]);

        return redirect()->back()->with('success', 'Lokasi kampus ' . $building . ' · ' . $room . ' berhasil ditambahkan.');
    }

    public function createCourse(): RedirectResponse
    {
        $code       = strtoupper(trim((string) $this->request->getPost('code')));
        $name       = trim((string) $this->request->getPost('name'));
        $sks        = max(1, (int) ($this->request->getPost('sks') ?? 3));
        $className  = trim((string) ($this->request->getPost('class_name') ?? 'A'));
        $semester   = trim((string) ($this->request->getPost('semester_label') ?? 'Ganjil 2026/2027'));
        $lecturerId = (int) $this->request->getPost('lecturer_id');
        $locationId = (int) $this->request->getPost('default_location_id');

        if ($code === '' || $name === '' || $lecturerId <= 0) {
            return redirect()->back()->with('error', 'Kode, nama mata kuliah, dan dosen pengampu wajib diisi.');
        }

        $lecturer = (new UserModel())->where('id', $lecturerId)->where('role', 'lecturer')->first();
        if (! $lecturer) {
            return redirect()->back()->with('error', 'Dosen pengampu tidak ditemukan.');
        }

        $model = new CourseModel();
        if ($model->where('code', $code)->where('class_name', $className)->first()) {
            return redirect()->back()->with('error', 'Mata kuliah ' . $code . ' kelas ' . $className . ' sudah ada.');
        }

        $nowDb = ServerTime::toDb();
        $model->insert([
            'code'                   => $code,
            'name'                   => $name,
            'sks'                    => $sks,
            'class_name'             => $className,
            'semester_label'         => $semester !== '' ? $semester : null,
            'lecturer_id'            => $lecturerId,
            'default_location_id'    => $locationId > 0 ? $locationId : null,
            'min_attendance_pct'     => 75,
            'total_planned_meetings' => 16,
            'created_at'             => $nowDb,
            'updated_at'             => $nowDb,
        ]);

        return redirect()->back()->with('success', 'Mata kuliah ' . $name . ' (' . $className . ') berhasil dibuat.');
    }

    public function enrollStudent(int $courseId): RedirectResponse
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return redirect()->back()->with('error', 'Mata kuliah tidak ditemukan.');
        }

        $studentId = (int) $this->request->getPost('student_id');
        $student   = (new UserModel())->where('id', $studentId)->where('role', 'student')->first();
        if (! $student) {
            return redirect()->back()->with('error', 'Mahasiswa tidak ditemukan.');
        }

        $enrModel = new CourseEnrollmentModel();
        if ($enrModel->where('course_id', $courseId)->where('student_id', $studentId)->first()) {
            return redirect()->back()->with('error', $student['full_name'] . ' sudah terdaftar pada mata kuliah ini.');
        }

        $enrModel->insert([
            'course_id'  => $courseId,
            'student_id' => $studentId,
            'created_at' => ServerTime::toDb(),
        ]);

        return redirect()->back()->with('success', $student['full_name'] . ' berhasil didaftarkan ke ' . $course['name'] . '.');
    }

    public function createSchedule(int $courseId): RedirectResponse
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return redirect()->back()->with('error', 'Mata kuliah tidak ditemukan.');
        }

        $dow        = (int) $this->request->getPost('day_of_week');
        $startTime  = trim((string) $this->request->getPost('start_time'));
        $endTime    = trim((string) $this->request->getPost('end_time'));
        $locationId = (int) $this->request->getPost('location_id');

        if ($dow < 1 || $dow > 7 || $startTime === '' || $endTime === '' || $locationId <= 0) {
            return redirect()->back()->with('error', 'Hari, jam mulai/selesai, dan lokasi ruangan wajib diisi.');
        }

        if (! (new LocationModel())->find($locationId)) {
            return redirect()->back()->with('error', 'Lokasi ruangan tidak ditemukan.');
        }

        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }
        if (strlen($endTime) === 5) {
            $endTime .= ':00';
        }

        $nowDb = ServerTime::toDb();
        (new CourseScheduleModel())->insert([
            'course_id'   => $courseId,
            'day_of_week' => $dow,
            'start_time'  => $startTime,
            'end_time'    => $endTime,
            'location_id' => $locationId,
            'created_at'  => $nowDb,
            'updated_at'  => $nowDb,
        ]);

        if ((string) $this->request->getPost('set_as_default') === '1') {
            (new CourseModel())->update($courseId, [
                'default_location_id' => $locationId,
                'updated_at'          => $nowDb,
            ]);
        }

        return redirect()->back()->with('success', 'Jadwal kuliah untuk ' . $course['name'] . ' berhasil ditambahkan.');
    }

    public function updateCourseLocation(int $courseId): RedirectResponse
    {
        $courseModel = new CourseModel();
        $course      = $courseModel->find($courseId);
        if (! $course) {
            return redirect()->back()->with('error', 'Mata kuliah tidak ditemukan.');
        }

        $locationId = (int) $this->request->getPost('default_location_id');
        $location   = $locationId > 0 ? (new LocationModel())->find($locationId) : null;
        if (! $location) {
            return redirect()->back()->with('error', 'Lokasi default tidak valid.');
        }

        $courseModel->update($courseId, [
            'default_location_id' => $locationId,
            'updated_at'          => ServerTime::toDb(),
        ]);

        return redirect()->back()->with('success', 'Lokasi default ' . $course['name'] . ' diubah ke ' . $location['building_name'] . ' · ' . $location['room_name'] . '.');
    }

    public function updateSchedule(int $scheduleId): RedirectResponse
    {
        $scheduleModel = new CourseScheduleModel();
        $schedule      = $scheduleModel->find($scheduleId);
        if (! $schedule) {
            return redirect()->back()->with('error', 'Jadwal kuliah tidak ditemukan.');
        }

        $dow        = (int) $this->request->getPost('day_of_week');
        $startTime  = trim((string) $this->request->getPost('start_time'));
        $endTime    = trim((string) $this->request->getPost('end_time'));
        $locationId = (int) $this->request->getPost('location_id');

        if ($dow < 1 || $dow > 7 || $startTime === '' || $endTime === '' || $locationId <= 0) {
            return redirect()->back()->with('error', 'Hari, jam mulai/selesai, dan lokasi ruangan wajib diisi.');
        }

        $location = (new LocationModel())->find($locationId);
        if (! $location) {
            return redirect()->back()->with('error', 'Lokasi ruangan tidak ditemukan.');
        }

        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }
        if (strlen($endTime) === 5) {
            $endTime .= ':00';
        }

        $scheduleModel->update($scheduleId, [
            'day_of_week' => $dow,
            'start_time'  => $startTime,
            'end_time'    => $endTime,
            'location_id' => $locationId,
            'updated_at'  => ServerTime::toDb(),
        ]);

        return redirect()->back()->with('success', 'Jadwal kuliah berhasil diperbarui ke ' . $location['building_name'] . ' · ' . $location['room_name'] . '.');
    }

    public function deleteSchedule(int $scheduleId): RedirectResponse
    {
        $scheduleModel = new CourseScheduleModel();
        $schedule      = $scheduleModel->find($scheduleId);
        if (! $schedule) {
            return redirect()->back()->with('error', 'Jadwal kuliah tidak ditemukan.');
        }

        $scheduleModel->delete($scheduleId);

        return redirect()->back()->with('success', 'Jadwal kuliah berhasil dihapus.');
    }
}
