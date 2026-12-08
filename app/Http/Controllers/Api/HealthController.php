<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            $dbConnected = true;
            $driver = DB::connection()->getDriverName();
        } catch (\Throwable) {
            $dbConnected = false;
            $driver = config('database.default');
        }

        return response()->json([
            'status' => $dbConnected ? 'ok' : 'error',
            'service' => 'laravel-api',
            'database' => $dbConnected ? 'connected' : 'disconnected',
            'driver' => $driver,
        ], $dbConnected ? 200 : 503);
    }
}
