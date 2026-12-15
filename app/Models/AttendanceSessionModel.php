<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceSessionModel extends Model
{
    protected $table         = 'attendance_sessions';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'course_id',
        'schedule_id',
        'location_id',
        'meeting_number',
        'session_date',
        'opened_by',
        'opened_at',
        'duration_minutes',
        'on_time_tolerance_minutes',
        'on_time_deadline_at',
        'expires_at',
        'closed_at',
        'status',
        'created_at',
        'updated_at',
    ];
}
