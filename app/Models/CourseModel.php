<?php

namespace App\Models;

use CodeIgniter\Model;

class CourseModel extends Model
{
    protected $table         = 'courses';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'code',
        'name',
        'sks',
        'class_name',
        'semester_label',
        'lecturer_id',
        'default_location_id',
        'min_attendance_pct',
        'total_planned_meetings',
        'created_at',
        'updated_at',
    ];
}
