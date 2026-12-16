<?php

namespace App\Filters;

use App\Libraries\ServerTime;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * IP-based API rate-limiting filter using CodeIgniter's Throttler service.
 * Arguments: [bucket, capacity, seconds], e.g. throttle:login,10,60
 */
class ThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $bucket   = isset($arguments[0]) && $arguments[0] !== '' ? (string) $arguments[0] : 'api';
        $capacity = isset($arguments[1]) && is_numeric($arguments[1]) ? max(1, (int) $arguments[1]) : 60;
        $seconds  = isset($arguments[2]) && is_numeric($arguments[2]) ? max(1, (int) $arguments[2]) : 60;

        $ip       = method_exists($request, 'getIPAddress') ? $request->getIPAddress() : 'unknown';
        $cacheKey = 'rate_' . md5($bucket . '|' . $ip);

        $throttler = Services::throttler();
        if ($throttler->check($cacheKey, $capacity, $seconds) === false) {
            $retryAfter = max(1, $throttler->getTokenTime());
            $path       = ltrim((string) (method_exists($request, 'getUri') ? $request->getUri()->getPath() : ''), '/');
            $accept     = method_exists($request, 'getHeaderLine') ? $request->getHeaderLine('Accept') : '';

            if (str_starts_with($path, 'admin/') && ! str_contains(strtolower($accept), 'application/json')) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', sprintf('Terlalu banyak percobaan. Coba lagi dalam %d detik.', $retryAfter));
            }

            $now = ServerTime::now();

            return Services::response()
                ->setStatusCode(429)
                ->setHeader('Retry-After', (string) $retryAfter)
                ->setJSON([
                    'success'             => false,
                    'code'                => 'RATE_LIMIT_EXCEEDED',
                    'message'             => 'Terlalu banyak permintaan. Coba lagi beberapa saat.',
                    'retry_after_seconds' => $retryAfter,
                    'server_time'         => ServerTime::toIso($now),
                    'server_time_display' => ServerTime::toDisplayWita($now),
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
