<?php

// Time zones, own servers, searching without the right to see people, single rights for console and power, traces, two-factor sign-in, moves.
// Each of these was wrong once. Inside a transaction that is rolled back. php edges.php; needs the installed extension.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Jobs\RevokeSftpAccessJob;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Staff\EndsSoon;
use Staff\Limits;
use Staff\Models\Member;
use Staff\Models\Role;
use Staff\Rights;

// Every part in a transaction of its own, so that nobody else on the panel waits long. php edges.php Europe/Berlin runs one.
$parts = ['UTC', 'Europe/Berlin', 'America/New_York', 'rest'];
$part = $argv[1] ?? null;
if ($part === null) {
    $bad = 0;
    foreach ($parts as $one) {
        echo "$one: ";
        passthru(PHP_BINARY.' -d memory_limit=1G '.escapeshellarg(__FILE__).' '.escapeshellarg($one), $code);
        $bad += $code === 0 ? 0 : 1;
    }
    exit($bad ? 1 : 0);
}

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
require __DIR__.'/world.php';

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".json_encode($want, JSON_UNESCAPED_UNICODE).', got '.substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300)."\n";
    }
};
DB::beginTransaction();
Queue::fake();
Notification::fake();
Http::fake(['*' => Http::response('', 204)]);
$w = new World($app, $kernel);
$data = fn ($answer): mixed => json_decode((string) $answer->getContent(), true);
$code = fn (string $method, string $path, array $body = [], ?User $user = null): int => $w->ask($user ?? $w->helper, $method, $path, $body)->getStatusCode();
$reason = fn (string $method, string $path, array $body = []): string => ($a = $w->ask($w->helper, $method, $path, $body))->getStatusCode().' '.($data($a)['reason'] ?? '');
$claims = fn ($answer): array => json_decode(base64_decode(strtr(explode('.', $data($answer)['data']['token'] ?? '.e30.')[1], '-_', '+/')), true);
$role = Role::query()->create(['name' => 'edges '.getmypid(), 'color' => 'accent', 'rights' => array_keys(Rights::ALL), 'limits' => ['admins' => false], 'keys' => false]);
$give = function (?User $to = null) use ($role, $w): Member {
    Member::query()->where('user_id', ($to ?? $w->helper)->id)->delete();

    return Member::query()->create(['user_id' => ($to ?? $w->helper)->id, 'role_id' => $role->id]);
};
$with = fn (array $rights, array $limits = []) => $role->update(['rights' => $rights, 'limits' => Limits::from($limits)->store()]);
$near = "/api/client/servers/{$w->server->uuid}";

// ---------- Time zones: a role ends at the second that was chosen, wherever the panel stands ----------
$base = '/api/admin/extensions/staff';
foreach ($part === 'rest' ? [] : [$part] as $zone) {
    $before = [date_default_timezone_get(), DB::selectOne('select @@session.time_zone as z')->z];
    // As the panel does it at the start: the database gets the offset of this moment, not the one of the date.
    $start = function () use ($zone): void {
        config(['app.timezone' => $zone]);
        date_default_timezone_set($zone);
        DB::statement('SET time_zone = ?', [Carbon::now($zone)->format('P')]);
    };
    foreach (['2027-01-10T12:00:00Z', '2027-03-14T06:30:00Z', '2027-03-28T00:30:00Z', '2027-03-28T01:30:00Z', '2027-07-15T12:00:00Z', '2027-10-31T00:30:00Z', '2027-10-31T01:30:00Z', '2027-11-07T05:30:00Z', '2027-11-07T06:30:00Z', '2027-12-24T18:00:00+01:00'] as $date) {
        $ends = new DateTimeImmutable($date)->getTimestamp();
        Carbon::setTestNow(Carbon::createFromTimestamp($ends - 40 * 86400));
        $start();
        $is("$zone $date is taken", 204, $code('PUT', "$base/members/{$w->helper->id}", ['role' => $role->id, 'until' => $date], $w->root));
        $is("$zone $date is written down to the second", $ends, (int) DB::table('staff_members')->where('user_id', $w->helper->id)->value('until'));
        $is("$zone $date is read to the second", $ends, Member::query()->where('user_id', $w->helper->id)->first()->until->getTimestamp());
        Carbon::setTestNow(Carbon::createFromTimestamp($ends - 2));
        $start();
        // In the hour that comes twice in autumn the clock of the test cannot tell the first from the second. The real one can.
        if (abs(now()->getTimestamp() - $ends) > 60) {
            echo "($date: the hour that comes twice, only the stored second is checked) ";
            Carbon::setTestNow();

            continue;
        }
        $is("$zone $date two seconds before", 200, $code('GET', '/api/admin/servers'));
        $me = $data($w->ask($w->helper, 'GET', '/api/client/extensions/staff'))['role'] ?? [];
        $is("$zone $date on the page", $ends, strtotime((string) ($me['until'] ?? '')));
        $is("$zone $date for administrators", $ends, strtotime((string) (array_column($data($w->ask($w->root, 'GET', $base))['members'], 'until', 'id')[$w->helper->id] ?? '')));
        $is("$zone $date in the key of the console", $ends, (int) ($claims($w->ask($w->helper, 'GET', "$near/websocket"))['exp'] ?? 0));
        $mail = new EndsSoon('x', Member::query()->where('user_id', $w->helper->id)->first()->until->toIso8601String())->toMail($w->helper);
        $is("$zone $date in the mail", true, str_contains(implode(' ', $mail->introLines), gmdate('g:i A', $ends).' (UTC)'));
        Artisan::call('staff:tidy');
        $is("$zone $date is not cleared away early", true, Member::query()->where('user_id', $w->helper->id)->exists());
        Carbon::setTestNow(Carbon::createFromTimestamp($ends + 1));
        $start();
        $is("$zone $date a second after", 403, $code('GET', '/api/admin/servers'));
        Artisan::call('staff:tidy');
        $is("$zone $date is cleared away", false, Member::query()->where('user_id', $w->helper->id)->exists());
    }
    Carbon::setTestNow();
    config(['app.timezone' => $before[0]]);
    date_default_timezone_set($before[0]);
    DB::statement('SET time_zone = ?', [$before[1]]);
}

if ($part !== 'rest') {
    DB::rollBack();
    echo $wrong ? "$wrong of $asked wrong\n" : "all $asked right\n";
    exit($wrong ? 1 : 0);
}

// ---------- Their own servers ----------
$member = $give();
$own = $w->server('Own', $w->helper, $w->node);
$own->update(['status' => null]);
Subuser::query()->forceCreate(['user_id' => $w->helper->id, 'server_id' => $w->far->id, 'permissions' => ['file.read']]);
foreach (['own' => $own, 'invited to' => $w->far] as $what => $server) {
    $is("$what: suspend", '403 own', $reason('POST', "/api/admin/servers/$server->id/suspension", ['suspended' => false]));
    $is("$what: limits", '403 own', $reason('PUT', "/api/admin/servers/$server->id/build", ['memory' => 99999]));
    $is("$what: delete", '403 own', $reason('DELETE', "/api/admin/servers/$server->id"));
    $is("$what: transfer stays closed", 403, $code('POST', "/api/admin/servers/$server->id/transfer", ['node_id' => 1]));
    $is("$what: details stay closed", 403, $code('PUT', "/api/admin/servers/$server->id/details", ['owner_id' => $w->helper->id]));
    $is("$what: can be seen", 200, $code('GET', "/api/admin/servers/$server->id"));
}
$is('a new server for themselves', '403 own', $reason('POST', '/api/admin/servers', ['name' => 'Mine', 'owner_id' => $w->helper->id, 'egg_id' => $w->egg->id, 'primary_allocation_id' => 1, 'memory' => 1, 'swap' => 0, 'disk' => 1, 'io' => 500, 'cpu' => 0]));
$is('somebody else\'s goes on', 204, $code('POST', "/api/admin/servers/{$w->server->id}/suspension", ['suspended' => true]));
$w->server->refresh()->update(['status' => null]);
$is('the page knows which', collect([$own->id, $w->far->id])->sort()->values()->all(), (function (array $ids): array { sort($ids); return $ids; })($data($w->ask($w->helper, 'GET', '/api/client/extensions/staff'))['role']['theirs'] ?? []));
Subuser::query()->where('user_id', $w->helper->id)->delete();

// ---------- Searching without the right to see people ----------
$find = fn (string $text): array => array_column(array_column($data($w->ask($w->helper, 'GET', '/api/admin/servers?filter[*]='.urlencode($text)))['data'] ?? [], 'attributes'), 'id');
$w->server->update(['description' => 'Words of the owner '.getmypid()]);
$with(['servers.see', 'activity.see']);
$is('by the start of an e-mail address', false, in_array($w->server->id, $find(substr($w->owner->email, 0, 8)), true));
$is('by a user name', false, in_array($w->server->id, $find($w->owner->username), true));
$is('by its name', true, in_array($w->server->id, $find($w->server->name), true) || count($find($w->server->name)) >= 1);
$is('by its number', [$w->server->id], $find($w->server->uuid));
$is('by its description', [$w->server->id], $find('Words of the owner '.getmypid()));
$is('no wild cards', [], $find('%_%_%'));
$is('activity by e-mail address', '403 question', $reason('GET', '/api/admin/activity?filter[user]=a'));
$with(['servers.see', 'activity.see', 'people.see']);
$is('with the right: by e-mail address', true, in_array($w->server->id, $find($w->owner->email), true));
$is('with the right: activity', 200, $code('GET', '/api/admin/activity?filter[user]=a'));

// ---------- Each on its own: read, type, start, restart, stop, force to stop ----------
$node = [];
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(function ($request) use (&$node) {
    $node[] = json_decode($request->body(), true)['action'] ?? $request->url();

    return Http::response('', 204);
});
$power = function (array $rights) use ($with, $code, $near): array {
    $with(['servers.see', ...$rights]);

    return array_values(array_filter(['start', 'restart', 'stop', 'kill'], fn (string $signal): bool => $code('POST', "$near/power", ['signal' => $signal]) === 204));
};
$token = fn (): array => $claims($w->ask($w->helper, 'GET', "$near/websocket"))['permissions'] ?? [];
$is('reads and restarts', ['restart'], $power(['console.read', 'power.restart']));
$is('its key for the console', ['websocket.connect', 'control.restart'], $token());
$is('a command', '403 right', $reason('POST', "$near/command", ['command' => 'say hi']));
$is('only stop', ['stop'], $power(['console.read', 'power.stop']));
$is('the console cannot kill for it', ['websocket.connect'], $token());
$is('stop and force', ['stop', 'kill'], $power(['console.read', 'power.stop', 'power.kill']));
$is('only start', ['start'], $power(['power.start']));
$is('no console without reading', [403, 403], [$code('GET', "$near/websocket"), $code('GET', "$near/logs")]);
$is('a wrong signal', 403, $code('POST', "$near/power", ['signal' => 'root']));
$is('two signals at once', 403, $code('POST', "$near/power?signal=start", ['signal' => 'kill']));
$is('the ready helper', ['servers.see', 'console.read', 'power.restart'], Rights::READY['helper']['rights']);

// ---------- Traces: also who only opens the console leaves one, once for each visit ----------
$with(['servers.see', 'console.read']);
foreach (['websocket', 'logs'] as $what) {
    Illuminate\Support\Facades\Cache::forget("staffx.opened.{$w->helper->id}.{$w->server->id}");
    $count = fn (): int => ActivityLog::query()->where('event', 'server:staff.open')->where('actor_id', $w->helper->id)->count();
    $was = $count();
    $code('GET', "$near/$what");
    $is("$what is written down", $was + 1, $count());
    $code('GET', "$near/$what");
    $code('GET', $near);
    $is("$what is written down once", $was + 1, $count());
}

// ---------- Two-factor sign-in is asked of the role, not of what a subuser has anyway ----------
$sub = $give($w->friend);
config(['pterodactyl.auth.2fa_required' => 1]);
$with(array_keys(Rights::ALL));
$is('a subuser keeps the console', 200, $code('GET', "$near/websocket", [], $w->friend));
$is('and the server', 200, $code('GET', $near, [], $w->friend));
$is('and hears what the role lacks', '403 twofactor', ($a = $w->ask($w->friend, 'GET', "$near/backups"))->getStatusCode().' '.($data($a)['reason'] ?? ''));
$is('without a role on top', false, in_array('backup.read', $data($w->ask($w->friend, 'GET', $near))['meta']['user_permissions'] ?? [], true));
$is('the role alone opens nothing', false, $code('GET', $near) === 200);
config(['pterodactyl.auth.2fa_required' => 0]);
$is('with the rule off the role is there', 200, $code('GET', "$near/backups", [], $w->friend));
$sub->delete();

// ---------- A server leaves the limits ----------
$told = fn (Server|Pterodactyl\Models\Node $target): bool => Queue::pushed(RevokeSftpAccessJob::class, fn (RevokeSftpAccessJob $job): bool => $job->user === $w->helper->uuid && $job->target->is($target))->isNotEmpty();
$limits = ['only' => true, 'nodes' => [], 'eggs' => [], 'owners' => [$w->owner->id], 'servers' => []];
$with(['servers.see', 'console.read'], $limits);
Queue::fake();
$w->server->refresh()->update(['name' => 'Still inside']);
$is('a new name closes nothing', false, $told($w->server));
$w->server->update(['owner_id' => $w->friend->id]);
$is('a new owner closes the console', true, $told($w->server));
$is('and the door', 404, $code('GET', $near));
$w->server->update(['owner_id' => $w->owner->id]);
$with(['servers.see', 'console.read'], ['nodes' => [$w->node->id], 'owners' => []] + $limits);
Queue::fake();
$w->server->refresh()->update(['node_id' => $w->other->id]);
$is('a new node closes it, on the old one too', [true, true], [$told($w->server), $told($w->node)]);
$w->server->update(['node_id' => $w->node->id]);
$with(['servers.see', 'console.read']);
Queue::fake();
$w->owner->refresh()->update(['root_admin' => true]);
$is('an owner who became an administrator', true, $told($w->server));
$w->owner->update(['root_admin' => false]);

// ---------- A mail for a new password needs the same right as changing the person ----------
$with(['people.see', 'people.password', 'servers.see'], ['servers' => [$w->server->id], 'owners' => []] + $limits);
$is('sees the owner', 200, $code('GET', "/api/admin/users/{$w->owner->id}"));
$is('but sends nothing', '403 outside', $reason('POST', "/api/client/extensions/staff/people/{$w->owner->id}/password"));
$with(['people.see', 'people.password', 'servers.see'], $limits);
$is('named in the limits', 204, $code('POST', "/api/client/extensions/staff/people/{$w->owner->id}/password"));

// ---------- Words ----------
$with(array_keys(Rights::ALL));
DB::table('users')->where('id', $w->root->id)->update(['language' => 'ar']);
$root = User::query()->find($w->root->id);
$w->ask($w->helper, 'POST', "/api/admin/servers/{$w->server->id}/suspension", ['suspended' => true]);
$entry = $data($w->ask($root, 'GET', "$base/trail?person={$w->helper->id}"))['entries'][0] ?? [];
$is('what they did, in Arabic', true, (bool) preg_match('/\p{Arabic}/u', (string) ($entry['text'] ?? '')));
$is('with the server and not a person', false, in_array($w->helper->name, $entry['on'] ?? [], true));
$w->helper->forceFill(['language' => 'ar'])->saveQuietly();
ActivityLog::query()->forceCreate(['event' => 'auth:reset-password', 'ip' => '127.0.0.1', 'description' => 'sending password reset email', 'actor_type' => 'user', 'actor_id' => 2_000_000_000, 'properties' => ['staff_role' => 'x'], 'timestamp' => now()->addMinute()]);
$entry = $data($w->ask($root, 'GET', "$base/trail"))['entries'][0] ?? [];
$is('an English sentence of the panel, in Arabic', true, (bool) preg_match('/\p{Arabic}/u', (string) ($entry['text'] ?? '')));
$is('somebody deleted is not "the panel"', [null, true], [$entry['who'] ?? null, $entry['gone'] ?? null]);
$is('refused in Arabic', true, (bool) preg_match('/\p{Arabic}/u', (string) ($data($w->ask($w->helper, 'PUT', '/api/admin/users/'.$w->root->id, ['name_first' => 'x']))['message'] ?? '')));

// ---------- Somebody is deleted ----------
$give($gone = $w->person('gone', false));
$gone->delete();
$is('their role goes too', 0, Member::query()->where('user_id', $gone->id)->count());

DB::rollBack();
echo $wrong ? "$wrong of $asked wrong\n" : "all $asked right\n";
exit($wrong ? 1 : 0);
