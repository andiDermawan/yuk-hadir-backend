<?php

namespace App\Models;

use CodeIgniter\Model;

class LeaveRequestModel extends Model
{
    protected $table         = 'leave_requests';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'student_id',
        'session_id',
        'course_id',
        'type',
        'reason',
        'attachment_path',
        'attachment_original_name',
        'attachment_mime',
        'attachment_size',
        'status',
        'reviewed_by',
        'reviewer_note',
        'reviewed_at',
        'created_at',
        'updated_at',
    ];
}
