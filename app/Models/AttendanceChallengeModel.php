<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceChallengeModel extends Model
{
    protected $table         = 'attendance_challenges';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'token',
        'session_id',
        'student_id',
        'device_id',
        'liveness_actions',
        'attempts_used',
        'max_attempts',
        'expires_at',
        'used_at',
        'created_at',
    ];
}
