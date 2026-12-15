<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'identity_number',
        'password_hash',
        'role',
        'full_name',
        'email',
        'prodi',
        'semester_active',
        'active_semester',
        'class_name',
        'academic_advisor_name',
        'reminder_enabled',
        'is_active',
        'created_at',
        'updated_at',
    ];
}
