<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Api\HealthController::index');
$routes->get('docs', 'SwaggerController::index');
$routes->get('swagger', 'SwaggerController::index');
$routes->get('docs/openapi.yaml', 'SwaggerController::spec');

$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    // =========================================================================
    // API v1 (Flutter RemoteApiService Contract: /api/v1/...)
    // =========================================================================
    $routes->group('v1', static function (RouteCollection $routes): void {
        // Public health & server time
        $routes->get('health', 'HealthController::index');
        $routes->get('server-time', 'HealthController::serverTime');

        // Public auth (rate-limited against brute-force)
        $routes->post('auth/login', 'V1\AuthV1Controller::login', ['filter' => 'throttle:login,10,60']);

        // Authenticated shared endpoints
        $routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes): void {
            $routes->get('me', 'V1\AuthV1Controller::me');
            $routes->patch('me/settings', 'V1\AuthV1Controller::updateSettings');
            $routes->post('auth/logout', 'V1\AuthV1Controller::logout');
            $routes->get('notifications', 'V1\StudentV1Controller::notifications');
            $routes->patch('notifications/(:num)/read', 'V1\StudentV1Controller::readNotification/$1');
            $routes->get('leaves/(:num)/attachment', 'LeaveController::attachment/$1');
        });
        $routes->post(
            'auth/change-password',
            'V1\AuthV1Controller::changePassword',
            ['filter' => ['auth', 'throttle:sensitive,20,60']]
        );

        // Student endpoints
        $routes->group('', ['filter' => ['auth', 'role:student']], static function (RouteCollection $routes): void {
            $routes->post('face/enroll', 'V1\AuthV1Controller::enrollFace');
            $routes->post('face/reregister-request', 'V1\AuthV1Controller::requestFaceReregister');
            $routes->get('classes/today', 'V1\StudentV1Controller::todayClasses');
            $routes->get('leaves', 'V1\StudentV1Controller::leaves');
            $routes->get('attendance/history', 'V1\StudentV1Controller::history');
        });
        $routes->post(
            'sessions/(:num)/challenge',
            'V1\StudentV1Controller::requestChallenge/$1',
            ['filter' => ['auth', 'role:student', 'throttle:sensitive,30,60']]
        );
        $routes->post(
            'sessions/(:num)/attend',
            'V1\StudentV1Controller::attendSession/$1',
            ['filter' => ['auth', 'role:student', 'throttle:sensitive,30,60']]
        );
        $routes->post(
            'leaves',
            'V1\StudentV1Controller::submitLeave',
            ['filter' => ['auth', 'role:student', 'throttle:sensitive,30,60']]
        );

        // Lecturer endpoints
        $routes->group('lecturer', ['filter' => ['auth', 'role:lecturer']], static function (RouteCollection $routes): void {
            $routes->get('classes/today', 'V1\LecturerV1Controller::todayClasses');
            $routes->post('sessions/open', 'V1\LecturerV1Controller::openSession');
            $routes->post('sessions/(:num)/close', 'V1\LecturerV1Controller::closeSession/$1');
            $routes->get('sessions/(:num)/records', 'V1\LecturerV1Controller::sessionRoster/$1');
            $routes->post('sessions/(:num)/manual-attend', 'V1\LecturerV1Controller::manualAttend/$1');
            $routes->get('leaves', 'V1\LecturerV1Controller::leaves');
            $routes->patch('leaves/(:num)/review', 'V1\LecturerV1Controller::reviewLeave/$1');
        });
    });

    // =========================================================================
    // Legacy / Admin / Extended API (/api/...)
    // =========================================================================
    // Public health & server time
    $routes->get('health', 'HealthController::index');
    $routes->get('server-time', 'HealthController::serverTime');

    // CORS preflight fallback
    $routes->options('(:any)', 'HealthController::options');

    // Public auth
    $routes->post('auth/login', 'AuthController::login', ['filter' => 'throttle:login,10,60']);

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

    // Admin / Bagian Akademik API endpoints
    $routes->group('admin', ['filter' => ['auth', 'role:admin']], static function (RouteCollection $routes): void {
        $routes->get('face-requests', 'AdminController::listFaceRequests');
        $routes->get('face-audit-logs', 'AdminController::listFaceAuditLogs');
        $routes->post('face-requests/(:num)/approve', 'AdminController::approveFaceReregistration/$1');
        $routes->post('face-requests/(:num)/reject', 'AdminController::rejectFaceReregistration/$1');
        $routes->delete('users/(:num)/face', 'AdminController::deleteFaceProfile/$1');

        $routes->post('users/(:num)/reset-device', 'AdminController::resetDevice/$1');
        $routes->post('users/(:num)/reset-password', 'AdminController::resetPassword/$1');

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

// =========================================================================
// CodeIgniter Web Admin Panel (/admin/...)
// =========================================================================
$routes->group('admin', ['namespace' => 'App\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('login', 'AdminAuthController::loginForm');
    $routes->post('login', 'AdminAuthController::loginSubmit', ['filter' => ['csrf', 'throttle:login,10,60']]);

    $routes->group('', ['filter' => ['admin_web', 'csrf']], static function (RouteCollection $routes): void {
        $routes->get('/', 'DashboardController::index');
        $routes->post('logout', 'AdminAuthController::logout');

        $routes->get('face-requests', 'FaceRequestController::index');
        $routes->post('face-requests/(:num)/approve', 'FaceRequestController::approve/$1');
        $routes->post('face-requests/(:num)/reject', 'FaceRequestController::reject/$1');
        $routes->post('face-requests/(:num)/delete', 'FaceRequestController::delete/$1');

        $routes->get('users', 'UserManagementController::index');
        $routes->post('users', 'UserManagementController::create');
        $routes->post('users/(:num)/reset-device', 'UserManagementController::resetDevice/$1');
        $routes->post('users/(:num)/reset-password', 'UserManagementController::resetPassword/$1');

        $routes->get('academics', 'MasterDataController::index');
        $routes->post('locations', 'MasterDataController::createLocation');
        $routes->post('courses', 'MasterDataController::createCourse');
        $routes->post('courses/(:num)/default-location', 'MasterDataController::updateCourseLocation/$1');
        $routes->post('courses/(:num)/enroll', 'MasterDataController::enrollStudent/$1');
        $routes->post('courses/(:num)/schedule', 'MasterDataController::createSchedule/$1');
        $routes->post('schedules/(:num)/update', 'MasterDataController::updateSchedule/$1');
        $routes->post('schedules/(:num)/delete', 'MasterDataController::deleteSchedule/$1');
    });
});
