<?php

namespace Tests\Feature;

use Illuminate\Cache\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    private string $cachePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cachePath = storage_path('framework/cache/health-tests-'.Str::uuid());
        config([
            'cache.default' => 'file',
            'cache.stores.file.path' => $this->cachePath,
        ]);
        Log::spy();
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->cachePath);
        parent::tearDown();
    }

    public function test_public_health_checks_real_sqlite_and_file_cache_and_removes_probe(): void
    {
        $this->getJson('/health')->assertOk()->assertExactJson([
            'status' => 'healthy',
            'components' => [
                'database' => ['status' => 'healthy'],
                'cache' => ['status' => 'healthy'],
            ],
        ])->assertHeader('Cache-Control', 'no-store, private');

        $files = new Filesystem;
        $this->assertTrue($files->isDirectory($this->cachePath));
        $this->assertCount(0, $files->allFiles($this->cachePath));
        Log::shouldNotHaveReceived('error');
    }

    public static function dependencyFailures(): array
    {
        return [
            'database fails, cache still checked' => [false, true],
            'cache fails, database stays healthy' => [true, false],
            'both failures reported' => [false, false],
        ];
    }

    #[DataProvider('dependencyFailures')]
    public function test_dependency_failures_return_503_without_leaking_exception(bool $databaseHealthy, bool $cacheHealthy): void
    {
        $db = DB::shouldReceive('select')->once()->with('SELECT 1');
        if ($databaseHealthy) {
            $db->andReturn([(object) ['1' => 1]]);
        } else {
            $db->andThrow(new RuntimeException('PRIVATE_DB_PASSWORD SQL host=private-host'));
        }
        $this->mockCache($cacheHealthy ? '' : 'exception');

        $components = [];
        foreach (['database' => $databaseHealthy, 'cache' => $cacheHealthy] as $component => $healthy) {
            $components[$component] = $healthy
                ? ['status' => 'healthy']
                : ['status' => 'unhealthy', 'reason' => $component.'_unavailable'];
            if (! $healthy) {
                Log::shouldReceive('error')->once()->with('health_dependency_failed', $this->failureContext($component));
            }
        }

        $this->getJson('/health')->assertStatus(503)->assertExactJson([
            'status' => 'unhealthy',
            'components' => $components,
        ]);
    }

    public static function cacheFailures(): array
    {
        return [['write'], ['mismatch'], ['cleanup']];
    }

    #[DataProvider('cacheFailures')]
    public function test_cache_false_write_mismatch_or_failed_cleanup_is_unhealthy(string $failure): void
    {
        $this->mockCache($failure);
        $this->getJson('/health')->assertStatus(503)
            ->assertJsonPath('components.database.status', 'healthy')
            ->assertJsonPath('components.cache.reason', 'cache_unavailable');

        Log::shouldHaveReceived('error')->once()->with('health_dependency_failed', $this->failureContext('cache'));
    }

    public static function nonPersistentStores(): array
    {
        return [['array'], ['null']];
    }

    #[DataProvider('nonPersistentStores')]
    public function test_non_persistent_cache_cannot_report_runtime_healthy(string $driver): void
    {
        config(['cache.default' => 'probe', 'cache.stores.probe.driver' => $driver]);
        Cache::shouldReceive('store')->never();

        $this->getJson('/health')->assertStatus(503)
            ->assertJsonPath('components.database.status', 'healthy')
            ->assertJsonPath('components.cache.reason', 'cache_unavailable');
    }

    private function failureContext(string $component): array
    {
        return [
            'event' => 'health_dependency_failed',
            'actor' => 'system',
            'action' => 'check_health',
            'reason' => $component.'_unavailable',
            'component' => $component,
        ];
    }

    private function mockCache(string $failure): void
    {
        $cache = Mockery::mock(Repository::class);
        Cache::shouldReceive('store')->once()->andReturn($cache);
        $probeKey = null;
        $probeValue = null;
        $cache->shouldReceive('put')->once()->withArgs(function ($key, $value, $ttl) use (&$probeKey, &$probeValue) {
            $probeKey = $key;
            $probeValue = $value;

            return str_starts_with($key, 'health:') && strlen($key) > 20
                && is_string($value) && $ttl === 10;
        })->andReturn($failure !== 'write');

        if ($failure === 'write') {
            $cache->shouldNotReceive('get');
        } else {
            $get = $cache->shouldReceive('get')->once()->withArgs(function ($key) use (&$probeKey) {
                return $key === $probeKey;
            });
            if ($failure === 'exception') {
                $get->andThrow(new RuntimeException('PRIVATE_CACHE_TOKEN and PRIVATE_EMAIL'));
            } else {
                $get->andReturnUsing(function () use (&$probeValue, $failure) {
                    return $failure === 'mismatch' ? 'wrong-value' : $probeValue;
                });
            }
        }

        $cache->shouldReceive('forget')->once()->withArgs(function ($key) use (&$probeKey) {
            return $key === $probeKey;
        })->andReturn($failure !== 'cleanup');
    }
}
