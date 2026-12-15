<?php

namespace App\Models;

use CodeIgniter\Model;

class CourseScheduleModel extends Model
{
    protected $table         = 'course_schedules';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'course_id',
        'day_of_week',
        'start_time',
        'end_time',
        'location_id',
        'created_at',
        'updated_at',
    ];
}
