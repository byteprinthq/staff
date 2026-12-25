<?php

// Laravel counts "throttle:10,1" by person alone, in one counter for the whole panel and every extension. Each limit of ours needs a name of its own.
// Everything written is rolled back, and the counters live in memory. php counter.php; needs the installed extension.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
putenv('CACHE_STORE=array');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
require __DIR__.'/world.php';

DB::beginTransaction();
Notification::fake();
$w = new World($app, $kernel);
// The world lets everything through; here the real limits of Laravel count.
$app->bind(ThrottleRequests::class);
$app->bind(ThrottleRequestsWithRedis::class, ThrottleRequests::class);
Route::middleware(['api', 'client-api'])->post('/api/client/elsewhere', fn () => response()->noContent())->middleware('throttle:10,1');

$wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong): void {
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".json_encode($want).', got '.json_encode($got)."\n";
    }
};
foreach (Route::getRoutes() as $route) {
    if (str_contains($route->uri(), 'extensions/staff')) {
        foreach (array_filter($route->gatherMiddleware(), is_string(...)) as $one) {
            $is("{$route->uri()} $one has a name", false, preg_match('/^throttle:\d+(,\d+)?$/', $one) === 1);
        }
    }
}
$elsewhere = fn (): int => $w->ask($w->helper, 'POST', '/api/client/elsewhere')->getStatusCode();
$ours = fn (): int => $w->ask($w->helper, 'POST', "/api/client/extensions/staff/people/{$w->owner->id}/password")->getStatusCode();
for ($i = 1; $i <= 10; $i++) {
    $is("elsewhere, $i", 204, $elsewhere());
}
$is('elsewhere is used up', 429, $elsewhere());
// Without the right the answer is 403, and that is counted like any other.
for ($i = 1; $i <= 10; $i++) {
    $is("ours, $i", 403, $ours());
}
$is('ours has a limit too', 429, $ours());

DB::rollBack();
echo $wrong ? "$wrong wrong\n" : "all right\n";
exit($wrong ? 1 : 0);
