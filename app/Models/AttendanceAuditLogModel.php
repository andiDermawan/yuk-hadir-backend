<?php

namespace App\Models;

use CodeIgniter\Model;

class AttendanceAuditLogModel extends Model
{
    protected $table         = 'attendance_audit_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'attendance_record_id',
        'session_id',
        'student_id',
        'actor_id',
        'previous_status',
        'new_status',
        'reason',
        'created_at',
    ];
}
