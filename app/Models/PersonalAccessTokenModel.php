<?php

namespace App\Models;

use CodeIgniter\Model;

class PersonalAccessTokenModel extends Model
{
    protected $table         = 'personal_access_tokens';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'token_jti',
        'device_id',
        'last_used_at',
        'expires_at',
        'revoked_at',
        'created_at',
    ];
}
