<?php

namespace App\Controllers\Api;

use App\Libraries\ServerTime;
use CodeIgniter\HTTP\ResponseInterface;

class HealthController extends ApiBaseController
{
    public function index(): ResponseInterface
    {
        $now = ServerTime::now();

        return $this->ok([
            'status'          => 'healthy',
            'app'             => 'YUKHADIR! Backend API',
            'timezone'        => ServerTime::TIMEZONE,
            'unix_timestamp'  => $now->getTimestamp(),
            'today_date'      => ServerTime::todayDate($now),
            'day_of_week'     => ServerTime::dayOfWeekIso($now),
            'day_name'        => ServerTime::indonesianDayName(ServerTime::dayOfWeekIso($now)),
        ], 'Service is running');
    }

    public function serverTime(): ResponseInterface
    {
        $now = ServerTime::now();

        return $this->ok([
            'timezone'       => ServerTime::TIMEZONE,
            'unix_timestamp' => $now->getTimestamp(),
            'date'           => ServerTime::todayDate($now),
            'time'           => $now->format('H:i:s'),
            'day_of_week'    => ServerTime::dayOfWeekIso($now),
            'day_name'       => ServerTime::indonesianDayName(ServerTime::dayOfWeekIso($now)),
        ], 'Server time retrieved');
    }

    public function options(): ResponseInterface
    {
        return $this->response->setStatusCode(204);
    }
}
