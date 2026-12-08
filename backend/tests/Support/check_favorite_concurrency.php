<?php

// Standalone real-MySQL API check. Run via tests/check-favorite-concurrency.py.
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function verify(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}
verify($app->environment('testing') && !$app->configurationIsCached()
    && config('database.default') === 'mysql'
    && config('database.connections.mysql.database') === 'uts_t8_concurrency_test'
    && config('database.connections.mysql.host') === '127.0.0.1', 'isolated MySQL testing guard');

if (($argv[1] ?? '') === 'worker') {
    [$mode, $fixturePath, $productId, $signalPath, $resultPath] = array_slice($argv, 1);
    $fixture = json_decode(file_get_contents($fixturePath), true, flags: JSON_THROW_ON_ERROR);
    // Signal immediately BEFORE attempting the real user lock in the controller.
    DB::connection()->beforeExecuting(function (string $sql) use ($signalPath) {
        if (str_contains($sql, 'from `users`') && str_contains($sql, 'for update')) {
            touch($signalPath);
        }
    });
    $request = Request::create('/api/products/'.$productId.'/favorite', 'POST', server: [
        'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$fixture['token'],
    ]);
    $kernel = $app->make(Kernel::class);
    $response = $kernel->handle($request);
    file_put_contents($resultPath, json_encode([
        'status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true),
    ], JSON_THROW_ON_ERROR));
    $kernel->terminate($request, $response);
    exit(0);
}

verify(!Schema::hasTable('users'), 'fresh isolated database');
verify(Artisan::call('migrate', ['--force' => true]) === 0, 'migrations up');
echo 'MySQL '.DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION)."; two independent PHP HTTP-kernel processes\n";
$user = User::factory()->create();
$products = Product::factory()->count(4)->create();
$productSnapshot = Product::orderBy('id')->get()->map->getAttributes()->all();
$dir = sys_get_temp_dir().'/favorites-concurrency-'.bin2hex(random_bytes(6));
mkdir($dir, 0700);
$fixturePath = $dir.'/fixture.json';
file_put_contents($fixturePath, json_encode(['token' => $user->createToken('concurrency-test')->plainTextToken], JSON_THROW_ON_ERROR));
chmod($fixturePath, 0600);
try {
    for ($round = 1; $round <= 3; $round++) {
        $user->favoriteProducts()->detach();
        $user->favoriteProducts()->attach($products->take(2)->modelKeys());
        $workers = [];
        DB::beginTransaction();
        try {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            foreach ([$products[2], $products[3]] as $index => $product) {
                $signal = "$dir/$round-$index.ready";
                $result = "$dir/$round-$index.result";
                $process = proc_open([PHP_BINARY, __FILE__, 'worker', $fixturePath, (string) $product->id, $signal, $result], [
                    0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w'],
                ], $pipes);
                if (!is_resource($process)) {
                    throw new RuntimeException('Cannot launch concurrent worker');
                }
                $workers[] = ['process' => $process, 'signal' => $signal, 'result' => $result];
            }
            $deadline = microtime(true) + 15;
            do {
                clearstatcache();
                $ready = count(array_filter($workers, fn ($worker) => file_exists($worker['signal']))) === 2;
                if (!$ready) {
                    usleep(10000);
                }
            } while (!$ready && microtime(true) < $deadline);
            verify($ready, "round $round: both POST requests reached user lock before release");
            // Neither request can finish while the parent owns the user lock.
            usleep(100000);
            verify(!file_exists($workers[0]['result']) && !file_exists($workers[1]['result']), "round $round: requests blocked by real row lock");
            DB::commit();
            $deadline = microtime(true) + 15;
            do {
                clearstatcache();
                $finished = count(array_filter($workers, fn ($worker) => file_exists($worker['result']))) === 2;
                if (!$finished) {
                    usleep(10000);
                }
            } while (!$finished && microtime(true) < $deadline);
            verify($finished, "round $round: requests finished after release");
            $responses = array_map(fn ($worker) => json_decode(file_get_contents($worker['result']), true, flags: JSON_THROW_ON_ERROR), $workers);
            $statuses = array_column($responses, 'status');
            sort($statuses);
            verify($statuses === [201, 422], "round $round: one HTTP 201, one HTTP 422");
            $loser = array_values(array_filter($responses, fn ($response) => $response['status'] === 422))[0];
            verify($loser['body']['status'] === 'error' && $loser['body']['code'] === 'favorite_limit_reached', "round $round: limit error contract");
            $ids = $user->favoriteProducts()->orderBy('product_favorites.id')->pluck('products.id')->all();
            verify(count($ids) === 3 && array_slice($ids, 0, 2) === $products->take(2)->modelKeys(), "round $round: exactly three, original two preserved");
            $winner = array_values(array_filter($responses, fn ($response) => $response['status'] === 201))[0];
            verify($ids[2] === $winner['body']['data']['product_id'], "round $round: only winning product persisted");
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if (proc_get_status($worker['process'])['running']) {
                    proc_terminate($worker['process']);
                }
                proc_close($worker['process']);
            }
        }
    }
    verify($productSnapshot === Product::orderBy('id')->get()->map->getAttributes()->all(), 'all product data unchanged');
    echo "ALL CONCURRENCY CHECKS PASSED (3 rounds)\n";
} finally {
    foreach (glob($dir.'/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
