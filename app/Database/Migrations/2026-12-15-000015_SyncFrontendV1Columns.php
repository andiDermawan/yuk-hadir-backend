<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class SyncFrontendV1Columns extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'email' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
                'after'      => 'full_name',
            ],
            'active_semester' => [
                'type'     => 'TINYINT',
                'unsigned' => true,
                'null'     => true,
                'after'    => 'semester_active',
            ],
        ]);

        $this->forge->addColumn('face_profiles', [
            'sample_count' => [
                'type'     => 'TINYINT',
                'unsigned' => true,
                'default'  => 3,
                'after'    => 'model_version',
            ],
        ]);

        $this->forge->addColumn('attendance_records', [
            'verification_method' => [
                'type'       => 'ENUM',
                'constraint' => ['FACE_BIOMETRIC', 'MANUAL_LECTURER', 'LEAVE_APPROVED'],
                'default'    => 'FACE_BIOMETRIC',
                'after'      => 'liveness_passed',
            ],
        ]);

        $this->forge->modifyColumn('attendance_records', [
            'face_similarity_score' => [
                'type'       => 'DECIMAL',
                'constraint' => '7,4',
                'null'       => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->modifyColumn('attendance_records', [
            'face_similarity_score' => [
                'type'       => 'DECIMAL',
                'constraint' => '5,2',
                'null'       => true,
            ],
        ]);

        $this->forge->dropColumn('attendance_records', 'verification_method');
        $this->forge->dropColumn('face_profiles', 'sample_count');
        $this->forge->dropColumn('users', ['email', 'active_semester']);
    }
}
