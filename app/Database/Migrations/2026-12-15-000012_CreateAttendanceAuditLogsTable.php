<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceAuditLogsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'attendance_record_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'session_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'student_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'actor_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'previous_status' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'new_status' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'reason' => [
                'type' => 'TEXT',
            ],
            'created_at' => [
                'type' => 'DATETIME',
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['session_id', 'student_id']);
        $this->forge->addForeignKey('attendance_record_id', 'attendance_records', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('session_id', 'attendance_sessions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('actor_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('attendance_audit_logs', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('attendance_audit_logs', true);
    }
}
