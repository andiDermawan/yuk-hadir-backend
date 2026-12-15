<?php

namespace App\Libraries;

/**
 * Haversine distance and geofence radius validator.
 */
class GeofenceService
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round(self::EARTH_RADIUS_METERS * $c, 2);
    }

    /**
     * @return array{inside: bool, distance_meters: float, radius_meters: int}
     */
    public static function isWithinRadius(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2,
        int $radiusMeters
    ): array {
        $distance = self::distanceMeters($lat1, $lng1, $lat2, $lng2);

        return [
            'inside'          => $distance <= $radiusMeters,
            'distance_meters' => $distance,
            'radius_meters'   => $radiusMeters,
        ];
    }
}
