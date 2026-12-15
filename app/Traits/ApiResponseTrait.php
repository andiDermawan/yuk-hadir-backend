<?php

namespace App\Traits;

use App\Libraries\ServerTime;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Standardized JSON API response envelope with mandatory server time metadata.
 */
trait ApiResponseTrait
{
    /**
     * @param mixed $data
     */
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200): ResponseInterface
    {
        $now = ServerTime::now();

        return $this->response->setStatusCode($status)->setJSON([
            'success'             => true,
            'message'             => $message,
            'server_time'         => ServerTime::toIso($now),
            'server_time_display' => ServerTime::toDisplayWita($now),
            'data'                => $data,
        ]);
    }

    /**
     * @param mixed $data
     */
    protected function created(mixed $data = null, string $message = 'Created'): ResponseInterface
    {
        return $this->ok($data, $message, 201);
    }

    /**
     * @param mixed $errors
     */
    protected function failResponse(
        string $message,
        int $status = 400,
        string $code = 'BAD_REQUEST',
        mixed $errors = null
    ): ResponseInterface {
        $now     = ServerTime::now();
        $payload = [
            'success'             => false,
            'code'                => $code,
            'message'             => $message,
            'server_time'         => ServerTime::toIso($now),
            'server_time_display' => ServerTime::toDisplayWita($now),
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return $this->response->setStatusCode($status)->setJSON($payload);
    }

    /**
     * Safely extract input from JSON body and/or form POST data.
     *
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
}
