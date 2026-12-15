<?php

namespace App\Controllers\Admin;

use App\Libraries\FaceResetService;
use App\Models\CourseModel;
use App\Models\FaceProfileModel;
use App\Models\LocationModel;
use App\Models\UserDeviceModel;
use App\Models\UserModel;

class DashboardController extends AdminBaseController
{
    public function index(): string
    {
        $userModel   = new UserModel();
        $pendingList = FaceResetService::listFaceRequests('pending_reregistration');

        $stats = [
            'pending_face_requests' => (new FaceProfileModel())->where('status', 'pending_reregistration')->countAllResults(),
            'students_count'        => $userModel->where('role', 'student')->countAllResults(),
            'lecturers_count'       => $userModel->where('role', 'lecturer')->countAllResults(),
            'active_devices_count'  => (new UserDeviceModel())->where('is_active', 1)->countAllResults(),
            'courses_count'         => (new CourseModel())->countAllResults(),
            'locations_count'       => (new LocationModel())->where('is_active', 1)->countAllResults(),
        ];

        return $this->renderAdmin('admin/dashboard', 'dashboard', 'Dashboard Akademik', [
            'stats'          => $stats,
            'pendingPreview' => array_slice($pendingList, 0, 5),
            'recentLogs'     => FaceResetService::recentLogs(10),
        ]);
    }
}
