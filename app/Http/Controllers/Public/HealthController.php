<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HealthController extends Controller
{
    public function check(): JsonResponse
    {
        try {
            $startedAt = microtime(true);
            DB::select('SELECT 1');
            $latencyMs = round((microtime(true) - $startedAt) * 1000, 2);

            return response()->json([
                'ok' => true,
                'status' => 'healthy',
                'timestamp' => now()->toIso8601String(),
                'database' => [
                    'status' => 'connected',
                    'latency_ms' => $latencyMs,
                ],
            ], 200, [
                'Cache-Control' => 'no-store, private',
            ]);
        } catch (\Throwable $e) {
            Log::error('Health check database connectivity failure', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'status' => 'unhealthy',
                'timestamp' => now()->toIso8601String(),
                'database' => [
                    'status' => 'disconnected',
                ],
            ], 503, [
                'Cache-Control' => 'no-store, private',
            ]);
        }
    }
}
