<?php

namespace App\Models;

use CodeIgniter\Model;

class UserDeviceModel extends Model
{
    protected $table         = 'user_devices';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'device_id',
        'device_name',
        'is_active',
        'bound_at',
        'revoked_at',
        'revoked_by',
        'created_at',
        'updated_at',
    ];
}
