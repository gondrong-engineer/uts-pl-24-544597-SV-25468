<?php

namespace App\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $components = [
            'database' => $this->check('database', function (): void {
                DB::select('SELECT 1');
            }),
            'cache' => $this->check('cache', function (): void {
                $driver = config('cache.stores.'.config('cache.default').'.driver');
                if (in_array($driver, ['array', 'null'], true)) {
                    throw new RuntimeException('A persistent cache store is required.');
                }

                $cache = Cache::store();
                $key = 'health:'.Str::uuid();
                $value = Str::random(16);

                try {
                    if (! $cache->put($key, $value, 10) || $cache->get($key) !== $value) {
                        throw new RuntimeException('Cache probe failed.');
                    }
                } finally {
                    // Unique key and short TTL avoid touching application cache entries.
                    if (! $cache->forget($key)) {
                        throw new RuntimeException('Cache probe cleanup failed.');
                    }
                }
            }),
        ];

        $healthy = $components['database']['status'] === 'healthy'
            && $components['cache']['status'] === 'healthy';

        return response()->json([
            'status' => $healthy ? 'healthy' : 'unhealthy',
            'components' => $components,
        ], $healthy ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    private function check(string $component, Closure $probe): array
    {
        try {
            $probe();

            return ['status' => 'healthy'];
        } catch (Throwable) {
            $reason = $component.'_unavailable';
            Log::error('health_dependency_failed', [
                'event' => 'health_dependency_failed',
                'actor' => 'system',
                'action' => 'check_health',
                'reason' => $reason,
                'component' => $component,
            ]);

            return ['status' => 'unhealthy', 'reason' => $reason];
        }
    }
}
