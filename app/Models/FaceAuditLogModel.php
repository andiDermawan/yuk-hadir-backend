<?php

namespace App\Models;

use CodeIgniter\Model;

class FaceAuditLogModel extends Model
{
    protected $table         = 'face_audit_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'actor_id',
        'action',
        'previous_status',
        'new_status',
        'reason',
        'note',
        'created_at',
    ];
}
