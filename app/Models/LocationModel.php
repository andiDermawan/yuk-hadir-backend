<?php

namespace App\Models;

use CodeIgniter\Model;

class LocationModel extends Model
{
    protected $table         = 'locations';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'code',
        'building_name',
        'room_name',
        'latitude',
        'longitude',
        'radius_meters',
        'is_active',
        'created_at',
        'updated_at',
    ];
}
