<?php

// What roles can and cannot do, through the real controllers of the panel. People, nodes and servers are made inside a transaction that is rolled back;
// the node does not exist, so nothing leaves the panel. php rules.php; needs the installed extension.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Contracts\Activity\IngestsActivityLogs;
use Pterodactyl\Jobs\RevokeSftpAccessJob;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\EndsSoon;
use Staff\Limits;
use Staff\Models\Member;
use Staff\Models\Role;
use Staff\Rights;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
require __DIR__.'/world.php';

DB::beginTransaction();
Queue::fake();
Notification::fake();
Illuminate\Support\Facades\Http::fake(['*' => Illuminate\Support\Facades\Http::response('', 204)]);
$w = new World($app, $kernel);
$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".json_encode($want, JSON_UNESCAPED_UNICODE).', got '.substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400)."\n";
    }
};
$data = fn ($answer): mixed => json_decode((string) $answer->getContent(), true);
$code = fn (string $method, string $path, array $body = [], ?User $user = null): int => $w->ask($user ?? $w->helper, $method, $path, $body)->getStatusCode();
$reason = fn (string $method, string $path, array $body = []): string => ($a = $w->ask($w->helper, $method, $path, $body))->getStatusCode().' '.($data($a)['reason'] ?? '');
$ids = fn (string $path): array => array_column(array_column($data($w->ask($w->helper, 'GET', $path))['data'] ?? [], 'attributes'), 'id');

$role = Role::query()->create(['name' => 'rules all', 'color' => 'accent', 'rights' => array_keys(Rights::ALL), 'limits' => [], 'keys' => false]);
$member = Member::query()->create(['user_id' => $w->helper->id, 'role_id' => $role->id]);
$mails = fn (User $user): array => array_merge(...array_values(Notification::sentNotifications()[User::class][$user->id] ?? []));
$limit = fn (array $limits) => $role->update(['limits' => Limits::from($limits)->store()]);
$rooted = $w->server('Of the root', $w->root, $w->node);

// ---------- Secrets ----------
$secret = ['hush-hush', 'host-secret', 'database-secret', $w->node->daemon_token_id, decrypt($w->node->daemon_token), $w->node->daemon_token, 'daemon_token', 'environment', '"password"'];
foreach (['servers', "servers/{$w->server->id}", "servers/{$w->server->id}?include=user,node,egg,allocation", 'users', "users/{$w->owner->id}", 'nodes?per_page=100', "nodes/{$w->node->id}", "nodes/{$w->node->id}/allocations", 'eggs?per_page=100', "eggs/{$w->egg->id}?include=variables", 'settings', 'extensions', 'activity?include=actor'] as $path) {
    $answer = $w->ask($w->helper, 'GET', "/api/admin/$path");
    $is("$path opens", 200, $answer->getStatusCode());
    foreach ($secret as $one) {
        $is("$path holds no $one", false, str_contains((string) $answer->getContent(), $one));
    }
}
foreach (["servers/{$w->server->id}?include=databases", "servers/{$w->server->id}?include=variables", "servers/{$w->server->id}?include=subusers", "nodes/{$w->node->id}?include=servers", 'servers?filter[image]=x', 'servers?include[]=user', 'activity?filter[ip]=1', 'users?append=x'] as $path) {
    $is("asked for too much: $path", '403 question', $reason('GET', "/api/admin/$path"));
}
$is('no password of a database', false, str_contains((string) ($a = $w->ask($w->helper, 'GET', "/api/client/servers/{$w->server->uuid}/databases?include=password"))->getContent(), 'database-secret'));
$is('but the databases', 200, $a->getStatusCode());
foreach (["nodes/{$w->node->id}/configuration", "nodes/{$w->node->id}/system-information", 'api-keys', 'database-hosts', 'extensions/staff', 'extensions/staff/settings'] as $path) {
    $is("closed: $path", 403, $code('GET', "/api/admin/$path"));
}

$say = fn (string $event, array $properties): ?string => Staff\Trail::sentence($event, $properties, false);
$is('a sentence of the panel', 'Suspended Lobby', $say('admin:server.suspend', ['name' => 'Lobby']));
$is('none when it would show more than a name', null, $say('user:account.email-changed', ['old' => 'a@example.test', 'new' => 'b@example.test']));
$is('none for something unknown', null, $say('admin:nothing.here', []));

// ---------- People ----------
$owner = "/api/admin/users/{$w->owner->id}";
foreach ([['root_admin' => true], ['email' => 'new@example.test'], ['password' => 'Long-enough-1234'], ['username' => 'other'], ['external_id' => 'x'], ['extensions' => ['a' => 1]], ['use_totp' => false]] as $body) {
    $is('a person: '.key($body), '403 field', $reason('PUT', $owner, $body));
}
$is('behind the question mark', '403 field', $reason('PUT', "$owner?root_admin=1", ['name_first' => 'New']));
$is('a name', 200, $code('PUT', $owner, ['name_first' => 'New']));
$now = User::query()->find($w->owner->id);
$is('only the name', ['New', 'Test', $w->owner->email, false], [$now->name_first, $now->name_last, $now->email, $now->root_admin]);
$other = $w->person('colleague');
Member::query()->create(['user_id' => $other->id, 'role_id' => $role->id]);
foreach ([[$w->root, 'root'], [$other, 'colleague'], [$w->helper, 'self']] as [$who, $why]) {
    $is("names of $why", "403 $why", $reason('PUT', "/api/admin/users/{$who->id}", ['name_first' => 'Bad']));
    $is("two-factor of $why", "403 $why", $reason('POST', "/api/admin/users/{$who->id}/disable-2fa"));
    $is("mail for $why", "403 $why", $reason('POST', "/api/client/extensions/staff/people/{$who->id}/password"));
}
$w->owner->forceFill(['use_totp' => true])->save();
$is('two-factor off', 204, $code('POST', "$owner/disable-2fa"));
$is('it is off', false, User::query()->find($w->owner->id)->use_totp);
$is('mail for a password', 204, $code('POST', "/api/client/extensions/staff/people/{$w->owner->id}/password"));
$is('it is on its way', 1, count($mails($w->owner)));
$is('nobody new', 403, $code('POST', '/api/admin/users', ['email' => 'a@example.test', 'username' => 'abc', 'name_first' => 'a', 'name_last' => 'b']));
$is('nobody gone', 403, $code('DELETE', $owner));

// ---------- Nodes, addresses, eggs, settings ----------
$node = "/api/admin/nodes/{$w->node->id}";
$token = $w->node->fresh()->daemon_token;
foreach ([['fqdn' => 'evil.example.test'], ['scheme' => 'https'], ['daemon_listen' => 9], ['daemon_base' => '/etc'], ['behind_proxy' => true], ['reset_secret' => true], ['location_id' => 999], ['daemon_token' => 'x']] as $body) {
    $is('a node: '.key($body), '403 field', $reason('PUT', $node, $body));
}
$is('the key behind the question mark', '403 field', $reason('PUT', "$node?reset_secret=1", ['name' => 'New name']));
$w->ask($w->helper, 'PUT', $node, ['name' => 'New name', 'memory' => 5000, 'maintenance_mode' => false]);
$now = $w->node->fresh();
$is('a node is renamed, the rest stays', ['New name', 5000, 9000, '127.0.0.1', $token, 1, '/var/lib/test'], [$now->name, $now->memory, $now->disk, $now->fqdn, $now->daemon_token, $now->daemonListen, $now->daemonBase]);
$is('new addresses', true, in_array($code('POST', "$node/allocations", ['ip' => ['10.0.0.9'], 'ports' => ['50000-50002']]), [200, 201, 204], true));
$is('three of them', 3, DB::table('allocations')->where('node_id', $w->node->id)->where('ip', '10.0.0.9')->count());
$is('an address in use stays', true, $code('DELETE', "$node/allocations/{$w->server->allocation_id}") >= 400);
$is('of another node', 404, $code('DELETE', "$node/allocations/{$w->far->allocation_id}"));
$egg = "/api/admin/eggs/{$w->egg->id}";
foreach ([['startup' => 'rm -rf /'], ['docker_images' => "a|b\n"], ['config_files' => '{"a":1}'], ['script_install' => 'x'], ['file_denylist' => []]] as $body) {
    $is('an egg: '.key($body), '403 field', $reason('PUT', $egg, $body));
}
$before = $w->egg->fresh()->getAttributes();
$is('an egg renamed', 200, $code('PUT', $egg, ['name' => 'Renamed', 'description' => 'Words']));
$after = $w->egg->fresh()->getAttributes();
$is('only its words', ['description', 'name'], collect($after)->filter(fn ($value, $key): bool => $value !== $before[$key] && $key !== 'updated_at')->keys()->sort()->values()->all());
$is('two-factor rule', '403 field', $reason('PUT', '/api/admin/settings/general', ['misc' => ['required_2fa' => 0]]));
$is('mail settings', 403, $code('PUT', '/api/admin/settings/mail', []));

// ---------- Servers ----------
$near = "/api/admin/servers/{$w->server->id}";
foreach ([['add_allocation_ids' => [$w->names['allocation']]], ['remove_allocation_ids' => []], ['allocation_id' => $w->names['allocation']], ['oom_disabled' => true], ['owner_id' => $w->helper->id]] as $body) {
    $is('limits: '.key($body), '403 field', $reason('PUT', "$near/build", $body));
}
$w->ask($w->helper, 'PUT', "$near/build", ['memory' => 777, 'database_limit' => 9]);
$now = $w->server->fresh();
$is('new limits', [777, 9, 1000, 3], [$now->memory, $now->database_limit, $now->disk, $now->backup_limit]);
$is('a new owner', 403, $code('PUT', "$near/details", ['name' => 'x', 'owner_id' => $w->helper->id]));
$is('another start line', 403, $code('PUT', "$near/startup", ['startup' => 'x']));
$is('by force', 403, $code('DELETE', "$near/force"));
$is('servers of administrators', '403 outside', $reason('GET', "/api/admin/servers/{$rooted->id}"));
$is('and their pages', 404, $code('GET', "/api/client/servers/{$rooted->uuid}"));
$new = ['name' => 'New one', 'owner_id' => $w->owner->id, 'egg_id' => $w->egg->id, 'docker_image' => 'test/two:1', 'environment' => ['WORLD' => 'moon'], 'memory' => 512, 'swap' => 0, 'disk' => 512, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 0, 'backup_limit' => 0, 'primary_allocation_id' => $w->names['allocation']];
foreach (['another program' => [['docker_image' => 'evil/miner:1'], '422 field'], 'a start line' => [['startup' => 'x'], '403 field'], 'by itself' => [['deploy' => ['locations' => []]], '403 field'], 'no scripts' => [['skip_scripts' => true], '403 field'], 'a hidden value' => [['environment' => ['SECRET' => 'x']], '403 field'],
    'an unknown value' => [['environment' => ['LD_PRELOAD' => 'x']], '403 field'], 'for an administrator' => [['owner_id' => $w->root->id], '403 root'], 'on a used address' => [['primary_allocation_id' => $w->server->allocation_id], '422 field'], 'more addresses' => [['secondary_allocations_ids' => [1]], '403 field']] as $what => [$body, $want]) {
    $is("a new server $what", $want, $reason('POST', '/api/admin/servers', $body + $new));
}
$answer = $w->ask($w->helper, 'POST', '/api/admin/servers', $new);
$is('a new server', 201, $answer->getStatusCode());
$made = Server::query()->find($data($answer)['attributes']['id'] ?? 0);
$is('as the egg says', ['test/two:1', 'run {{WORLD}}', $w->owner->id, false], [$made?->image, $made?->startup, $made?->owner_id, (bool) $made?->skip_scripts]);
$is('its answer holds no secret', false, str_contains((string) $answer->getContent(), 'hush-hush'));

// ---------- Limits ----------
$limit(['only' => true, 'nodes' => [$w->node->id]]);
$is('servers of the node', [true, false], [in_array($w->server->id, $ids('/api/admin/servers?per_page=100'), true), in_array($w->far->id, $ids('/api/admin/servers?per_page=100'), true)]);
$is('nodes', [$w->node->id], $ids('/api/admin/nodes'));
$is('people of these servers', [$w->owner->id], $ids('/api/admin/users'));
$is('eggs of these servers', [$w->egg->id], $ids('/api/admin/eggs'));
foreach ([['GET', "/api/admin/servers/{$w->far->id}"], ['POST', "/api/admin/servers/{$w->far->id}/suspension"], ['DELETE', "/api/admin/servers/{$w->far->id}"], ['GET', "/api/admin/nodes/{$w->other->id}"], ['PUT', "/api/admin/nodes/{$w->other->id}"], ['GET', "/api/admin/nodes/{$w->other->id}/allocations"], ['GET', "/api/admin/users/{$w->friend->id}"], ['PUT', $owner], ['PUT', $egg]] as [$method, $path]) {
    $is("outside: $method $path", '403 outside', $reason($method, $path));
}
$is('the page of a server outside', 404, $code('GET', "/api/client/servers/{$w->far->uuid}"));
$free = $w->address($w->other, null);
$is('a new server outside', '403 outside', $reason('POST', '/api/admin/servers', ['primary_allocation_id' => $free->id] + $new));
$is('a mail to somebody outside', '403 outside', $reason('POST', "/api/client/extensions/staff/people/{$w->friend->id}/password"));
$limit(['only' => true, 'servers' => [$w->far->id]]);
$is('a list', [$w->far->id], $ids('/api/admin/servers'));
$is('a list makes no new ones', '403 list', $reason('POST', '/api/admin/servers', $new));
$limit(['only' => true, 'nodes' => [$w->node->id], 'servers' => [$w->far->id]]);
$is('all kinds together', [], $ids('/api/admin/servers'));
$limit(['only' => true]);
$is('only, but nothing', [], $ids('/api/admin/servers'));
$limit(['only' => true, 'nodes' => [99999999]]);
$is('something deleted is not everything', [[], []], [$ids('/api/admin/servers'), $ids('/api/admin/nodes')]);
$limit(['admins' => true]);
$is('servers of administrators, when wanted', 200, $code('GET', "/api/admin/servers/{$rooted->id}"));
$limit([]);

// ---------- Console, log, time ----------
$claims = fn ($answer): array => ! isset($data($answer)['data']) ? ['permissions' => [], 'exp' => 0, 'wrong' => print($answer->getContent())] : json_decode(base64_decode(strtr(explode('.', $data($answer)['data']['token'])[1], '-_', '+/')), true);
$socket = "/api/client/servers/{$w->server->uuid}/websocket";
$is('what the console may', true, in_array('control.console', ($c = $claims($w->ask($w->helper, 'GET', $socket)))['permissions'], true));
$is('and what not', [], array_values(array_intersect($c['permissions'], ['*', 'database.view_password', 'file.sftp', 'user.create', 'schedule.create', 'admin.websocket.errors'])));
$member->update(['until' => now()->addMinutes(2)]);
$is('a key ends with the role', true, $claims($w->ask($w->helper, 'GET', $socket))['exp'] <= now()->addMinutes(2)->timestamp + 1);
$is('rights for the pages of the server', true, in_array('file.read', $data($w->ask($w->helper, 'GET', "/api/client/servers/{$w->server->uuid}"))['meta']['user_permissions'], true));
$is('a stranger: no subuser was written', 1, DB::table('subusers')->where('server_id', $w->server->id)->count());
$is('suspended', 204, $code('POST', "$near/suspension", ['suspended' => true]));
$logs = ActivityLog::query()->where('actor_id', $w->helper->id)->get();
$is('everything with the role', 0, $logs->filter(fn (ActivityLog $one): bool => $one->properties->get('staff_role') !== 'rules all')->count());
$is('suspending is written down', true, $logs->contains(fn (ActivityLog $one): bool => str_contains($one->event, 'suspend') || $one->event === 'server:staff.change'));
$is('opening a server is written down once', 1, $logs->where('event', 'server:staff.open')->count());
$command = fn (User $who): array => ['data' => [['user' => $who->uuid, 'server' => $w->server->uuid, 'event' => 'server:console.command', 'metadata' => ['command' => 'list'], 'timestamp' => now()->toRfc3339String(), 'ip' => null]]];
$app->make(IngestsActivityLogs::class)->ingest($w->node, $command($w->helper));
$is('a command from the console has the role', 'rules all', ActivityLog::query()->where('event', 'server:console.command')->latest('id')->first()?->properties->get('staff_role'));
$member->delete();
Staff\Leave::nodes($w->helper, $role->name);
$app->make(IngestsActivityLogs::class)->ingest($w->node, $command($w->helper));
$is('one that arrives after the role is gone has it too', 'rules all', ActivityLog::query()->where('event', 'server:console.command')->latest('id')->first()?->properties->get('staff_role'));
$member = Member::query()->create(['user_id' => $w->helper->id, 'role_id' => $role->id, 'until' => now()->addMinutes(2)]);
$app->make(IngestsActivityLogs::class)->ingest($w->node, $command($w->owner));
$is('one of the owner does not', null, ActivityLog::query()->where('event', 'server:console.command')->latest('id')->first()?->properties->get('staff_role'));

config(['pterodactyl.auth.2fa_required' => 1]);
$is('two-factor is asked for, with the answer of the panel', 400, $code('GET', '/api/admin/servers'));
$is('and the page says so', true, $data($w->ask($w->helper, 'GET', '/api/client/extensions/staff'))['role']['twofactor']);
config(['pterodactyl.auth.2fa_required' => 0]);

DB::table('staff_members')->where('id', $member->id)->update(['updated_at' => now()->subDays(20)->getTimestamp(), 'until' => now()->addDays(2)->getTimestamp()]);
Artisan::call('staff:tidy');
Artisan::call('staff:tidy');
$is('one notice', 1, Notification::sent($w->helper, EndsSoon::class)->count());
$member->refresh()->update(['until' => now()->subMinute()]);
$is('run out', 403, $code('GET', '/api/admin/servers'));
Artisan::call('staff:tidy');
$is('and cleared away', false, Member::query()->where('user_id', $w->helper->id)->exists());
$is('and nodes are told', true, Queue::pushed(RevokeSftpAccessJob::class, fn (RevokeSftpAccessJob $job): bool => $job->user === $w->helper->uuid && $job->target->is($w->node))->isNotEmpty());

// ---------- Handing out, only for administrators ----------
$base = '/api/admin/extensions/staff';
$fine = ['name' => 'By hand', 'color' => 'accent', 'rights' => ['servers.see'], 'keys' => false, 'limits' => ['only' => false, 'admins' => false, 'nodes' => [], 'eggs' => [], 'owners' => [], 'servers' => []]];
$is('a role', 201, $code('POST', "$base/roles", $fine, $w->root));
foreach (['the same name' => ['name' => 'By hand'], 'no name' => ['name' => ''], 'a wrong right' => ['rights' => ['root.all']], 'no right' => ['rights' => []], 'a right without its ground' => ['rights' => ['console.read']], 'a wrong color' => ['color' => 'url(x)'], 'limits without places' => ['limits' => ['only' => true] + $fine['limits']], 'a place that is not there' => ['limits' => ['only' => true, 'nodes' => [99999999]] + $fine['limits']]] as $what => $body) {
    $is("a role with $what", 422, $code('POST', "$base/roles", $body + ['name' => 'Next'] + $fine, $w->root));
}
$id = Role::query()->where('name', 'By hand')->value('id');
$is('given', 204, $code('PUT', "$base/members/{$w->helper->id}", ['role' => $id, 'until' => null], $w->root));
$is('to an administrator', 422, $code('PUT', "$base/members/{$w->root->id}", ['role' => $id, 'until' => null], $w->root));
$is('until yesterday', 422, $code('PUT', "$base/members/{$w->helper->id}", ['role' => $id, 'until' => now()->subDay()->toIso8601String()], $w->root));
$is('not by a helper', 403, $code('PUT', "$base/members/{$w->friend->id}", ['role' => $id, 'until' => null]));
$is('not with a key', 403, $w->ask(null, 'GET', $base, key: $w->key($w->root, ApiKey::TYPE_ACCOUNT))->getStatusCode());
$is('the page', 200, $code('GET', $base, [], $w->root));
$is('the list of what they did', 200, $code('GET', "$base/trail", [], $w->root));
foreach (['nodes', 'eggs', 'owners', 'servers'] as $kind) {
    $is("looking for $kind", 200, $code('GET', "$base/find?kind=$kind&q=te%25", [], $w->root));
}
$is('it works at once', 200, $code('GET', '/api/admin/servers'));
$is('taken', 204, $code('DELETE', "$base/members/{$w->helper->id}", [], $w->root));
$is('and gone at once', 403, $code('GET', '/api/admin/servers'));

// ---------- Looking as a role ----------
$look = ['staffx.look' => ['user' => $w->root->id, 'role' => $id]];
$as = fn (string $method, string $path, array $body = []) => $w->ask($w->root, $method, $path, $body, session: $look);
$is('no administrator for the panel', false, $data($as('GET', '/api/client/account'))['attributes']['admin']);
$is('the page knows', true, $data($as('GET', '/api/client/extensions/staff'))['look']);
$is('roles are out of reach', 403, $as('GET', $base)->getStatusCode());
$is('nothing changes', '403 looking', ($a = $as('PUT', '/api/client/account/email', ['email' => 'x@example.test', 'password' => 'x']))->getStatusCode().' '.($data($a)['reason'] ?? ''));
$is('no console', ['websocket.connect'], $claims($as('GET', "/api/client/servers/{$rooted->uuid}/websocket"))['permissions']);
app('auth')->user()?->forceFill(['name_last' => 'Saved'])->save();
$is('saving the person does not make them less', [true, 'Saved'], [($r = User::query()->find($w->root->id))->root_admin, $r->name_last]);
$is('stop', 204, $as('DELETE', '/api/client/extensions/staff/look')->getStatusCode());
$is('the session of somebody else', 403, $w->ask($w->owner, 'GET', '/api/admin/servers', session: $look)->getStatusCode());
Role::query()->whereKey($id)->delete();
$is('a role deleted meanwhile gives nothing', 403, $as('GET', '/api/admin/servers')->getStatusCode());

// ---------- What builds on what ----------
$is('clean', ['servers.see', 'console.read'], Rights::clean(['console.read', 'servers.see', 'servers.create', 'nonsense', 7]));
$is('backups without files', [], array_values(array_intersect(Rights::onServer(['servers.see', 'servers.backups']), ['backup.download', 'backup.restore'])));
foreach (Rights::READY as $name => $one) {
    $is("ready role $name is whole", [], array_diff($one['rights'], Rights::clean($one['rights'])));
}

DB::rollBack();
echo $wrong ? "$wrong of $asked wrong\n" : "all $asked right\n";
exit($wrong ? 1 : 0);
