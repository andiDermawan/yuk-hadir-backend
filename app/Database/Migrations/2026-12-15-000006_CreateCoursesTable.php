<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCoursesTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'sks' => [
                'type'       => 'TINYINT',
                'unsigned'   => true,
                'default'    => 3,
            ],
            'class_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'semester_label' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
                'null'       => true,
            ],
            'lecturer_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'default_location_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'min_attendance_pct' => [
                'type'       => 'TINYINT',
                'unsigned'   => true,
                'default'    => 75,
            ],
            'total_planned_meetings' => [
                'type'       => 'TINYINT',
                'unsigned'   => true,
                'default'    => 16,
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
        $this->forge->addUniqueKey(['code', 'class_name']);
        $this->forge->addKey('lecturer_id');
        $this->forge->addForeignKey('lecturer_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('default_location_id', 'locations', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('courses', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('courses', true);
    }
}
