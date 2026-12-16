<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\ApiBaseController;
use App\Libraries\ServerTime;
use App\Libraries\V1Serializer;
use App\Models\LocationModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

abstract class V1BaseController extends ApiBaseController
{
    /**
     * @param array<string, mixed> $payload
     */
    protected function v1Ok(array $payload, int $status = 200): ResponseInterface
    {
        $payload['server_time'] = ServerTime::toIso();

        return $this->response->setStatusCode($status)->setJSON($payload);
    }

    protected function v1Error(string $code, string $message, int $status = 400): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON([
            'code'        => $code,
            'message'     => $message,
            'server_time' => ServerTime::toIso(),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findLeaveRequestRow(int $leaveId): ?array
    {
        return db_connect()->table('leave_requests lr')
            ->select('lr.*, stu.full_name AS student_name, stu.identity_number AS student_nim, rev.full_name AS reviewed_by_name, c.code AS course_code, c.name AS course_name')
            ->join('users stu', 'stu.id = lr.student_id')
            ->join('users rev', 'rev.id = lr.reviewed_by', 'left')
            ->join('courses c', 'c.id = lr.course_id')
            ->where('lr.id', $leaveId)
            ->get()
            ->getRowArray() ?: null;
    }

    /**
     * @return list<float>|null
     */
    protected function decryptEmbedding(?string $encrypted): ?array
    {
        if ($encrypted === null || trim($encrypted) === '') {
            return null;
        }

        try {
            $encrypter = Services::encrypter();
            $raw       = $encrypter->decrypt(base64_decode($encrypted, true));
            $decoded   = json_decode((string) $raw, true);
            if (! is_array($decoded)) {
                return null;
            }

            return array_map(static fn ($v): float => (float) $v, $decoded);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function activeCampusLocations(): array
    {
        $rows = (new LocationModel())
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->findAll();

        return array_map(
            static fn (array $loc): array => V1Serializer::location($loc),
            $rows
        );
    }
}
