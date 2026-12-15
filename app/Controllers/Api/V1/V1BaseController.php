<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Libraries\ServerTime;
use App\Libraries\V1Serializer;
use App\Models\LocationModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

abstract class V1BaseController extends BaseController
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
     * @return array<string, mixed>
     */
    protected function getInput(): array
    {
        $json = [];
        $raw  = $this->request->getBody();

        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }

        $post = $this->request->getPost();
        if (! is_array($post)) {
            $post = [];
        }

        return array_merge($post, $json);
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentUser(): array
    {
        return AuthContext::user() ?? [];
    }

    protected function currentUserId(): int
    {
        return AuthContext::userId() ?? 0;
    }

    protected function currentDeviceId(): ?string
    {
        return AuthContext::deviceId();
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
