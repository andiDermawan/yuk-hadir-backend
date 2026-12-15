<?php

use App\Libraries\GeofenceService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class GeofenceServiceTest extends CIUnitTestCase
{
    public function testZeroDistanceForSameCoordinates(): void
    {
        $distance = GeofenceService::distanceMeters(-3.29861, 114.58911, -3.29861, 114.58911);

        $this->assertSame(0.0, $distance);
    }

    public function testWithinRadiusTrueAndFalse(): void
    {
        $centerLat = -3.29861;
        $centerLng = 114.58911;

        // ~15m away
        $inside = GeofenceService::isWithinRadius(-3.29870, 114.58920, $centerLat, $centerLng, 100);
        $this->assertTrue($inside['inside']);
        $this->assertLessThan(100.0, $inside['distance_meters']);

        // ~450m away
        $outside = GeofenceService::isWithinRadius(-3.30250, 114.58911, $centerLat, $centerLng, 100);
        $this->assertFalse($outside['inside']);
        $this->assertGreaterThan(400.0, $outside['distance_meters']);
    }
}
