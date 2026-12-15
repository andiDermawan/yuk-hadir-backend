<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Traits\ApiResponseTrait;

abstract class ApiBaseController extends BaseController
{
    use ApiResponseTrait;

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
}
