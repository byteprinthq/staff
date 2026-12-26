<?php

// Every admin and client route of the panel, straight from its router, asked as nobody, as each ready role, with every right, as a role
// that is only looked at, and with API keys. What has to happen stands in allowed.txt. Instead of the controllers something of ours
// answers "open", so nothing is really done. People, a node and a server are made for the test and never written down for good.
// php routes.php; needs the installed extension. Parts of it: php routes.php viewer helper support technician all look gone people
// Half of a role: php routes.php viewer first, then php routes.php viewer second.
// It says every ten seconds where it is.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Contracts\CallableDispatcher;
use Illuminate\Routing\Contracts\ControllerDispatcher;
use Illuminate\Routing\ResolvesRouteDependencies;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Staff\Models\Member;
use Staff\Models\Role;
use Staff\Rights;

ini_set('memory_limit', '1G');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
require __DIR__.'/world.php';

/** Lets the panel check everything it checks before a controller runs, its own rights of the request included, and stops there. */
final class Open implements CallableDispatcher, ControllerDispatcher
{
    use ResolvesRouteDependencies;

    public function __construct(protected Illuminate\Container\Container $container) {}

    public function dispatch(Route $route, $controller, $method = null)
    {
        if ($method !== null) {
            $this->resolveClassMethodDependencies($route->parametersWithoutNulls(), $controller, $method);
        }

        return new Response('open', 200, ['X-Test' => 'open']);
    }

    public function getMiddleware($controller, $method)
    {
        return method_exists($controller, 'getMiddleware') ? collect($controller->getMiddleware())->pluck('middleware')->all() : [];
    }
}
$app->bind(ControllerDispatcher::class, Open::class);
$app->bind(CallableDispatcher::class, Open::class);

// Thousands of requests take minutes. An open transaction would hold up everybody who changes a table meanwhile, so the world is
// thrown away and made anew every few seconds.
$world = null;
$roles = [];
$keys = [];
$born = 0.0;
$wear = function (?string $role, bool $always = false) use ($app, $kernel, &$world, &$roles, &$keys, &$born): void {
    if ($world !== null && ! $always && microtime(true) - $born < 5) {
        return;
    }
    if ($world !== null) {
        DB::rollBack();
    }
    Queue::fake();
    // On a panel that others use at the same time the database sometimes asks to try again.
    retry(5, function () use ($app, $kernel, $role, &$world, &$roles, &$keys): void {
        DB::beginTransaction();
        try {
            $world = new World($app, $kernel);
            foreach (['viewer', 'helper', 'support', 'technician', 'all'] as $name) {
                $roles[$name] = Role::query()->create(['name' => "routes $name ".getmypid(), 'color' => 'accent', 'rights' => $name === 'all' ? array_keys(Rights::ALL) : Rights::READY[$name]['rights'], 'limits' => [], 'keys' => false]);
            }
            $keys = ['account' => $world->key($world->helper, ApiKey::TYPE_ACCOUNT), 'application' => $world->key($world->helper, ApiKey::TYPE_APPLICATION)];
            if ($role !== null) {
                Member::query()->create(['user_id' => $world->helper->id, 'role_id' => $roles[$role]->id]);
            }
        } catch (Throwable $problem) {
            DB::rollBack();
            throw $problem;
        }
    }, 500);
    $born = microtime(true);
};
$wrong = $asked = 0;
$last = microtime(true);
$began = $last;
$at = function (string $what, int $done, int $of) use (&$last, &$asked, $began): void {
    if (microtime(true) - $last >= 10) {
        $last = microtime(true);
        printf("  %4ds  %s: %d of %d routes, %d questions so far\n", $last - $began, $what, $done, $of, $asked);
    }
};
$say = function (string $text) use (&$wrong): void {
    if (++$wrong <= 60) {
        echo "WRONG $text\n";
    }
};

$allowed = [];
foreach (file(__DIR__.'/allowed.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if ($line[0] !== '#') {
        [$method, $uri, $who] = explode(' ', $line);
        $allowed["$method $uri"] = $who;
    }
}
$routes = [];
foreach ($app['router']->getRoutes() as $route) {
    foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
        if (preg_match('#^/?api/(admin|client)(/|$)#', $route->uri())) {
            $routes["$method ".trim($route->uri(), '/')] = $route;
        }
    }
}
foreach (array_diff_key($allowed, $routes) as $key => $_) {
    $say("allowed.txt names a route the panel does not have: $key");
}
$admin = count(array_filter(array_keys($routes), fn (string $key): bool => str_contains($key, ' api/admin')));
echo count($routes)." routes of the panel and its extensions, $admin of them in the administration\n";

/** open: the panel would now do it. closed: refused, or "no such thing". */
$state = fn (Symfony\Component\HttpFoundation\Response $answer): string => match (true) {
    $answer->headers->get('X-Test') === 'open', $answer->getStatusCode() === 422, $answer->getStatusCode() === 204 => 'open',
    in_array($answer->getStatusCode(), [401, 403, 404, 409], true) => 'closed',
    default => (string) $answer->getStatusCode(),
};
$inAdmin = fn (string $key): bool => str_contains($key, ' api/admin/') || str_ends_with($key, ' api/admin');
$onServer = fn (string $key): bool => str_contains($key, '{server}');

$ask = function (string $key, ?User $user, array $more = []) use (&$world): Symfony\Component\HttpFoundation\Response {
    [$method, $uri] = explode(' ', $key);

    return $world->ask($user, $method, '/'.$world->fill($uri), $more['body'] ?? (str_ends_with($uri, '/power') ? ['signal' => 'start'] : []), $more['key'] ?? null, $more['session'] ?? []);
};

// "first" and "second" beside the name of a role: every other route, so that no run takes too long. Both together are the whole.
$half = array_values(array_intersect(['first', 'second'], $argv));
$parts = array_values(array_diff(array_slice($argv, 1), $half)) ?: ['viewer', 'helper', 'support', 'technician', 'all', 'look', 'gone', 'people'];
foreach (array_diff($parts, ['viewer', 'helper', 'support', 'technician', 'all', 'look', 'gone', 'people']) as $unknown) {
    exit("There is no part \"$unknown\".\n");
}
$letters = ['viewer' => 'v', 'helper' => 'h', 'support' => 's', 'technician' => 't', 'all' => '*'];
foreach (array_intersect_key($letters, array_flip($parts)) as $name => $letter) {
    $wear($name, true);
    $count = 0;
    foreach (array_keys($routes) as $number => $key) {
        $at($name, $number, count($routes));
        if (count($half) === 1 && $number % 2 !== ($half[0] === 'first' ? 0 : 1)) {
            continue;
        }
        if (! $inAdmin($key) && ! $onServer($key)) {
            continue; // the own account: a role changes nothing there, see below
        }
        $wear($name);
        $may = isset($allowed[$key]) && ($name === 'all' || str_contains($allowed[$key], $letter));
        $got = $state($ask($key, $world->helper));
        $asked++;
        $count += $may ? 1 : 0;
        if ($got !== ($may ? 'open' : 'closed')) {
            $say("$name: $key is $got, wanted ".($may ? 'open' : 'closed'));
        }
        // Looked at by an administrator: the same to read, nothing to change.
        $reads = str_starts_with($key, 'GET ') && ! str_ends_with($key, '/files/upload');
        $got = $state($ask($key, $world->root, ['session' => ['staffx.look' => ['user' => $world->root->id, 'role' => $roles[$name]->id]]]));
        $asked++;
        if ($got !== ($may && $reads ? 'open' : 'closed')) {
            $say("looking as $name: $key is $got, wanted ".($may && $reads ? 'open' : 'closed'));
        }
        // Keys only when the role says so, keys of the application API never.
        foreach ([[false, $keys['account'], false], [true, $keys['account'], $may], [true, $keys['application'], false]] as [$open, $key_, $want]) {
            if ($roles[$name]->keys !== $open) {
                $roles[$name]->update(['keys' => $open]);
            }
            $got = $state($ask($key, null, ['key' => $key_]));
            $asked++;
            if ($got !== ($want ? 'open' : 'closed')) {
                $say("$name with a key (".($open ? 'allowed' : 'not allowed')."): $key is $got, wanted ".($want ? 'open' : 'closed'));
            }
        }
        $roles[$name]->update(['keys' => false]);
    }
    echo "$name", $half ? " (".implode(" and ", $half).")" : "", ": $count routes open\n";
}

// Looking as a role, nothing at all may change: every route that does not only read, of the whole panel and all extensions, the own account included.
if (in_array('look', $parts, true)) {
    $wear(null, true);
    $changing = [];
    foreach ($app['router']->getRoutes() as $route) {
        foreach (array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) as $method) {
            $changing["$method ".trim($route->uri(), '/')] = true;
        }
    }
    foreach (['GET api/client/servers/{server}/files/upload' => true] + $changing as $key => $_) {
        $at('look', count($changing), count($changing));
        $wear(null);
        $answer = $ask($key, $world->root, ['session' => ['staffx.look' => ['user' => $world->root->id, 'role' => $roles['all']->id]]]);
        $asked++;
        $may = in_array($key, ['DELETE api/client/extensions/staff/look', 'POST auth/logout'], true);
        // An address that is open without signing in knows nobody, so it cannot know who looks either.
        if ($answer->headers->get('X-Test') === 'open' && ! $may && $ask($key, null)->headers->get('X-Test') === 'open') {
            echo "look: $key needs no sign-in\n";

            continue;
        }
        if (($answer->headers->get('X-Test') === 'open') !== $may) {
            $say("looking: $key ".($may ? 'does not work' : 'goes through'));
        }
        if (! $may && preg_match('#^\w+ api/(admin|client)/#', $key) && ! in_array($answer->getStatusCode(), [401, 403, 404, 405], true)) {
            $say("looking: $key answers {$answer->getStatusCode()}");
        }
    }
    echo 'look: '.count($changing)." routes that change something, all refused but \"stop\" and \"sign out\"\n";
}

// A role that ran out, and one that is taken away, give nothing with the very next request.
foreach (in_array('gone', $parts, true) ? ['ran out' => ['until' => now()->subSecond()->getTimestamp()], 'taken away' => null] : [] as $what => $change) {
    foreach (array_keys($allowed) as $number => $key) {
        $at($what, $number, count($allowed));
        $wear('all', $number === 0);
        $change === null ? Member::query()->where('user_id', $world->helper->id)->delete() : Member::query()->where('user_id', $world->helper->id)->update($change);
        $asked++;
        if (($got = $state($ask($key, $world->helper))) !== 'closed') {
            $say("$what: $key is $got");
        }
    }
}

// Everybody else must notice nothing of this extension: the same answer with our doors and with those of the panel.
$people = ['administrator' => 'root', 'owner' => 'owner', 'subuser' => 'friend', 'stranger' => 'helper', 'guest' => null];
$answers = [];
foreach (in_array('people', $parts, true) ? ['ours', 'the panel'] : [] as $doors) {
    if ($doors === 'the panel') {
        $app->bind(Pterodactyl\Http\Middleware\Api\Admin\AuthenticateAdmin::class);
        $app->bind(Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess::class);
    }
    foreach ($people as $who => $user) {
        foreach (array_keys($routes) as $number => $key) {
            $at("$who, $doors", $number, count($routes));
            $wear(null, $number === 0);
            $asked++;
            $answers[$who][$key][$doors] = $ask($key, $user === null ? null : $world->$user)->getStatusCode();
        }
    }
}
foreach ($answers as $who => $all) {
    foreach ($all as $key => $one) {
        if ($one['ours'] !== $one['the panel']) {
            $say("$who: $key answers {$one['ours']}, without this extension {$one['the panel']}");
        }
    }
    echo "$who: ".count(array_filter($all, fn (array $one): bool => $one['ours'] < 400 || $one['ours'] === 422))." routes open, as without this extension\n";
}
foreach ($answers === [] ? [] : array_keys($routes) as $key) {
    $asked++;
    if ($inAdmin($key) && ($answers['stranger'][$key]['ours'] ?? 403) < 400) {
        $say("nobody: $key is open");
    }
}

DB::rollBack();
echo $wrong ? "$wrong of $asked wrong\n" : "all $asked questions answered as they should be\n";
exit($wrong ? 1 : 0);
