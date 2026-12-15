<?php

namespace App\Models;

use CodeIgniter\Model;

class FaceProfileModel extends Model
{
    protected $table         = 'face_profiles';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'status',
        'consent_agreed_at',
        'model_version',
        'sample_count',
        'face_template_hash',
        'embedding_encrypted',
        'is_locked',
        'reregister_reason',
        'reregister_requested_at',
        'approved_by',
        'approved_at',
        'created_at',
        'updated_at',
    ];
}
