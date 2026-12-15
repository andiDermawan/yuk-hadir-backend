<?php

use App\Filters\ThrottleFilter;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * @internal
 */
final class ThrottleFilterTest extends CIUnitTestCase
{
    public function testAllowsWithinCapacityAndBlocksOnceExceeded(): void
    {
        $filter  = new ThrottleFilter();
        $request = Services::incomingrequest();
        $bucket  = 'unit_test_' . bin2hex(random_bytes(4));

        $first  = $filter->before($request, [$bucket, 2, 60]);
        $second = $filter->before($request, [$bucket, 2, 60]);
        $third  = $filter->before($request, [$bucket, 2, 60]);

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertInstanceOf(ResponseInterface::class, $third);
        $this->assertSame(429, $third->getStatusCode());

        $body = json_decode((string) $third->getBody(), true);
        $this->assertIsArray($body);
        $this->assertFalse($body['success']);
        $this->assertSame('RATE_LIMIT_EXCEEDED', $body['code']);
    }
}
