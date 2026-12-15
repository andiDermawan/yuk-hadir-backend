<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Api\HealthController::index');

$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    // Public health & server time
    $routes->get('health', 'HealthController::index');
    $routes->get('server-time', 'HealthController::serverTime');

    // CORS preflight fallback
    $routes->options('(:any)', 'HealthController::options');

    // Public auth
    $routes->post('auth/login', 'AuthController::login');

    // Authenticated shared endpoints
    $routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes): void {
        $routes->post('auth/logout', 'AuthController::logout');
        $routes->post('auth/change-password', 'AuthController::changePassword');
        $routes->get('me', 'AuthController::me');
        $routes->patch('me/settings', 'AuthController::updateSettings');

        $routes->get('notifications', 'StudentController::notifications');
        $routes->patch('notifications/(:num)/read', 'StudentController::readNotification/$1');
        $routes->get('leaves/(:num)/attachment', 'LeaveController::attachment/$1');
    });

    // Student endpoints
    $routes->group('', ['filter' => ['auth', 'role:student']], static function (RouteCollection $routes): void {
        // On-device face recognition metadata & optional encrypted template backup
        $routes->get('face/status', 'FaceController::status');
        $routes->post('face/register', 'FaceController::register');
        $routes->get('face/template', 'FaceController::template');
        $routes->post('face/reregister-request', 'FaceController::requestReregister');

        // Dashboard, schedules, courses, history
        $routes->get('student/dashboard', 'StudentController::dashboard');
        $routes->get('student/schedules', 'StudentController::schedules');
        $routes->get('student/courses/(:num)', 'StudentController::courseDetail/$1');
        $routes->get('student/attendances', 'StudentController::attendances');
        $routes->get('student/attendances/(:num)', 'StudentController::attendanceDetail/$1');

        // Attendance flow (geofence + ephemeral challenge + lightweight submit)
        $routes->post('sessions/(:num)/preflight', 'AttendanceController::preflight/$1');
        $routes->post('sessions/(:num)/verify-failed', 'AttendanceController::verifyFailed/$1');
        $routes->post('sessions/(:num)/submit', 'AttendanceController::submit/$1');

        // Student leave requests
        $routes->get('student/leaves', 'LeaveController::index');
        $routes->get('student/leaves/eligible-sessions', 'LeaveController::eligibleSessions');
        $routes->post('student/leaves', 'LeaveController::store');
    });

    // Lecturer + Admin shared location list
    $routes->get('locations', 'LecturerController::locations', ['filter' => ['auth', 'role:lecturer,admin']]);

    // Lecturer endpoints
    $routes->group('lecturer', ['filter' => ['auth', 'role:lecturer']], static function (RouteCollection $routes): void {
        $routes->get('classes/today', 'LecturerController::classesToday');
        $routes->post('sessions', 'LecturerController::openSession');
        $routes->get('sessions/(:num)/monitor', 'LecturerController::monitor/$1');
        $routes->post('sessions/(:num)/manual-attendance', 'LecturerController::manualAttendance/$1');
        $routes->post('sessions/(:num)/close', 'LecturerController::closeSession/$1');
        $routes->get('leaves', 'LecturerController::leaves');
        $routes->get('leaves/(:num)', 'LecturerController::leaveDetail/$1');
        $routes->post('leaves/(:num)/review', 'LecturerController::reviewLeave/$1');
    });

    // Admin / Bagian Akademik endpoints
    $routes->group('admin', ['filter' => ['auth', 'role:admin']], static function (RouteCollection $routes): void {
        $routes->post('users/(:num)/reset-device', 'AdminController::resetDevice/$1');
        $routes->post('users/(:num)/reset-password', 'AdminController::resetPassword/$1');
        $routes->post('face-requests/(:num)/approve', 'AdminController::approveFaceReregistration/$1');
        $routes->delete('users/(:num)/face', 'AdminController::deleteFaceProfile/$1');

        $routes->get('users', 'AdminController::listUsers');
        $routes->post('users', 'AdminController::createUser');
        $routes->get('locations', 'AdminController::listLocations');
        $routes->post('locations', 'AdminController::createLocation');
        $routes->get('courses', 'AdminController::listCourses');
        $routes->post('courses', 'AdminController::createCourse');
        $routes->post('courses/(:num)/enrollments', 'AdminController::enrollStudent/$1');
        $routes->post('courses/(:num)/schedules', 'AdminController::createSchedule/$1');
    });
});
