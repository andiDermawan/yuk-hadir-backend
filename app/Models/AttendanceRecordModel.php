<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceRecordModel extends Model
{
    protected $table         = 'attendance_records';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'attendance_code',
        'session_id',
        'student_id',
        'status',
        'is_late',
        'recorded_at',
        'latitude',
        'longitude',
        'distance_meters',
        'gps_accuracy_meters',
        'face_similarity_score',
        'liveness_passed',
        'verification_method',
        'is_manual',
        'note',
        'created_at',
        'updated_at',
    ];
}
