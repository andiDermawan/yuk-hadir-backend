<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceSessionsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'course_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'schedule_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'location_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'meeting_number' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
            ],
            'session_date' => [
                'type' => 'DATE',
            ],
            'opened_by' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'opened_at' => [
                'type' => 'DATETIME',
            ],
            'duration_minutes' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
            ],
            'on_time_tolerance_minutes' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
            ],
            'on_time_deadline_at' => [
                'type' => 'DATETIME',
            ],
            'expires_at' => [
                'type' => 'DATETIME',
            ],
            'closed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['open', 'closed'],
                'default'    => 'open',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['course_id', 'status']);
        $this->forge->addKey(['session_date', 'status']);
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('schedule_id', 'course_schedules', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('location_id', 'locations', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('opened_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('attendance_sessions', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('attendance_sessions', true);
    }
}
