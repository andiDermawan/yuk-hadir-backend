<?php

namespace App\Controllers\Api;

use App\Libraries\FaceResetService;
use App\Libraries\ServerTime;
use App\Models\FaceProfileModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Lightweight face registration & template backup endpoints.
 * Actual image capture, ML Kit detection, and TFLite matching happen on-device.
 */
class FaceController extends ApiBaseController
{
    public function status(): ResponseInterface
    {
        $profile = (new FaceProfileModel())
            ->where('user_id', $this->currentUserId())
            ->first();

        return $this->ok([
            'status'                  => $profile['status'] ?? 'unregistered',
            'is_registered'           => $profile !== null && in_array($profile['status'], ['registered', 'pending_reregistration'], true),
            'is_locked'               => $profile ? (bool) $profile['is_locked'] : false,
            'model_version'           => $profile['model_version'] ?? null,
            'has_encrypted_backup'    => ! empty($profile['embedding_encrypted']),
            'consent_agreed_at'       => $profile['consent_agreed_at'] ?? null,
            'reregister_requested_at' => $profile['reregister_requested_at'] ?? null,
        ], 'Status data wajah');
    }

    public function register(): ResponseInterface
    {
        $input   = $this->getInput();
        $consent = filter_var($input['consent_agreed'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! $consent) {
            return $this->failResponse(
                'Persetujuan penyimpanan data wajah wajib dicentang.',
                422,
                'CONSENT_REQUIRED'
            );
        }

        $modelVersion     = trim((string) ($input['model_version'] ?? 'tflite-facenet-v1'));
        $faceTemplateHash = trim((string) ($input['face_template_hash'] ?? ''));
        $embeddingVector  = $input['embedding_vector'] ?? null;

        if ($embeddingVector !== null && ! is_array($embeddingVector)) {
            return $this->failResponse('embedding_vector harus berupa array angka.', 422, 'VALIDATION_ERROR');
        }

        $encryptedEmbedding = null;
        if (is_array($embeddingVector) && $embeddingVector !== []) {
            try {
                $encrypter          = Services::encrypter();
                $encryptedEmbedding = base64_encode($encrypter->encrypt((string) json_encode($embeddingVector)));
            } catch (Throwable $e) {
                return $this->failResponse(
                    'Konfigurasi enkripsi server belum siap.',
                    500,
                    'ENCRYPTION_ERROR'
                );
            }

            if ($faceTemplateHash === '') {
                $faceTemplateHash = hash('sha256', (string) json_encode($embeddingVector));
            }
        }

        $userId       = $this->currentUserId();
        $faceModel    = new FaceProfileModel();
        $existing     = $faceModel->where('user_id', $userId)->first();
        $nowDb        = ServerTime::toDb();

        if ($existing && (int) $existing['is_locked'] === 1) {
            return $this->failResponse(
                'Data wajah sudah terkunci. Ajukan daftar ulang ke bagian akademik jika ingin mengganti.',
                409,
                'FACE_ALREADY_LOCKED'
            );
        }

        $data = [
            'user_id'                 => $userId,
            'status'                  => 'registered',
            'consent_agreed_at'       => $nowDb,
            'model_version'           => $modelVersion,
            'face_template_hash'      => $faceTemplateHash !== '' ? $faceTemplateHash : null,
            'embedding_encrypted'     => $encryptedEmbedding,
            'is_locked'               => 1,
            'reregister_reason'       => null,
            'reregister_requested_at' => null,
            'updated_at'              => $nowDb,
        ];

        if ($existing) {
            $faceModel->update((int) $existing['id'], $data);
        } else {
            $data['created_at'] = $nowDb;
            $faceModel->insert($data);
        }

        return $this->ok([
            'status'               => 'registered',
            'is_locked'            => true,
            'model_version'        => $modelVersion,
            'has_encrypted_backup' => $encryptedEmbedding !== null,
            'consent_agreed_at'    => $nowDb,
        ], 'Wajah berhasil didaftarkan');
    }

    public function template(): ResponseInterface
    {
        $profile = (new FaceProfileModel())
            ->where('user_id', $this->currentUserId())
            ->first();

        if (! $profile || $profile['status'] !== 'registered') {
            return $this->failResponse('Data wajah belum terdaftar.', 404, 'FACE_NOT_REGISTERED');
        }

        $embedding = null;
        if (! empty($profile['embedding_encrypted'])) {
            try {
                $encrypter = Services::encrypter();
                $raw       = $encrypter->decrypt(base64_decode((string) $profile['embedding_encrypted'], true));
                $decoded   = json_decode((string) $raw, true);
                if (is_array($decoded)) {
                    $embedding = $decoded;
                }
            } catch (Throwable $e) {
                return $this->failResponse('Gagal mendekripsi template wajah.', 500, 'DECRYPTION_ERROR');
            }
        }

        return $this->ok([
            'model_version'      => $profile['model_version'],
            'face_template_hash' => $profile['face_template_hash'],
            'embedding_vector'   => $embedding,
        ], 'Template wajah berhasil diambil');
    }

    public function requestReregister(): ResponseInterface
    {
        $input  = $this->getInput();
        $reason = trim((string) ($input['reason'] ?? 'Permintaan daftar ulang wajah dari aplikasi.'));

        $userId    = $this->currentUserId();
        $faceModel = new FaceProfileModel();
        $existing  = $faceModel->where('user_id', $userId)->first();
        $nowDb     = ServerTime::toDb();

        if (! $existing || $existing['status'] === 'unregistered' || $existing['status'] === 'deleted') {
            return $this->failResponse('Wajah belum terdaftar, silakan langsung daftar.', 400, 'FACE_NOT_REGISTERED');
        }

        if ($existing['status'] === 'pending_reregistration') {
            return $this->failResponse(
                'Permintaan daftar ulang wajah Anda masih menunggu persetujuan bagian akademik.',
                409,
                'ALREADY_PENDING'
            );
        }

        $previousStatus = (string) $existing['status'];
        $faceModel->update((int) $existing['id'], [
            'status'                  => 'pending_reregistration',
            'reregister_reason'       => $reason,
            'reregister_requested_at' => $nowDb,
            'updated_at'              => $nowDb,
        ]);

        FaceResetService::recordRequest($userId, $previousStatus, $reason);

        return $this->ok([
            'status'                  => 'pending_reregistration',
            'reregister_reason'       => $reason,
            'reregister_requested_at' => $nowDb,
        ], 'Permintaan daftar ulang wajah dikirim ke bagian akademik');
    }
}
