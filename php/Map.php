<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * The routes of the panel a role can open. A route that is not in here is closed to everybody with a role: new routes of the
 * panel, and all routes of other extensions.
 */
final class Map
{
    /**
     * right: what the role needs. can: the panel's own names of what the request may do. show: what is left of the answer (Cut).
     * filter and with: what may be asked for. people: filters that look into names and e-mail addresses, so they need that right too. check: the test of what is sent (Check).
     */
    public const array ADMIN = [
        'GET api/admin/servers' => ['right' => 'servers.see', 'can' => ['admin:servers.read'], 'show' => 'server', 'people' => ['*'], 'filter' => ['*', 'name', 'uuid', 'uuidShort', 'node_id', 'owner_id'], 'with' => ['user', 'node', 'egg', 'allocation']],
        'GET api/admin/servers/{server}' => ['right' => 'servers.see', 'can' => ['admin:servers.read'], 'show' => 'server', 'with' => ['user', 'node', 'egg', 'allocation']],
        'POST api/admin/servers' => ['right' => 'servers.create', 'can' => ['admin:servers.create'], 'show' => 'server', 'check' => 'newServer'],
        'PUT api/admin/servers/{server}/build' => ['right' => 'servers.limits', 'can' => ['admin:servers.update'], 'show' => 'server', 'check' => 'build'],
        'POST api/admin/servers/{server}/suspension' => ['right' => 'servers.suspend', 'can' => ['admin:servers.update'], 'check' => 'suspension'],
        'DELETE api/admin/servers/{server}' => ['right' => 'servers.delete', 'can' => ['admin:servers.delete'], 'check' => 'nothing'],

        'GET api/admin/users' => ['right' => 'people.see', 'can' => ['admin:users.read'], 'show' => 'user', 'filter' => ['search', 'username', 'email', 'uuid']],
        'GET api/admin/users/{user}' => ['right' => 'people.see', 'can' => ['admin:users.read'], 'show' => 'user'],
        'PUT api/admin/users/{user}' => ['right' => 'people.change', 'can' => ['admin:users.update'], 'show' => 'user', 'check' => 'person'],
        'POST api/admin/users/{user}/disable-2fa' => ['right' => 'people.twofactor', 'can' => ['admin:users.update'], 'check' => 'twoFactor'],

        'GET api/admin/nodes' => ['right' => 'nodes.see', 'can' => ['admin:nodes.read'], 'show' => 'node', 'filter' => ['name', 'uuid']],
        'GET api/admin/nodes/{node}' => ['right' => 'nodes.see', 'can' => ['admin:nodes.read'], 'show' => 'node'],
        'PUT api/admin/nodes/{node}' => ['right' => 'nodes.change', 'can' => ['admin:nodes.update'], 'show' => 'node', 'check' => 'node'],

        'GET api/admin/nodes/{node}/allocations' => ['right' => 'allocations.see', 'can' => ['admin:allocations.read'], 'show' => 'allocation', 'filter' => ['ip', 'port', 'ip_alias', 'server_id']],
        'GET api/admin/nodes/{node}/allocations/available' => ['right' => 'allocations.see', 'can' => ['admin:allocations.read'], 'show' => 'allocation', 'filter' => ['ip', 'port', 'ip_alias']],
        'POST api/admin/nodes/{node}/allocations' => ['right' => 'allocations.change', 'can' => ['admin:allocations.create'], 'check' => 'newAllocations'],
        'PUT api/admin/nodes/{node}/allocations/{allocation}' => ['right' => 'allocations.change', 'can' => ['admin:allocations.update'], 'show' => 'allocation', 'check' => 'allocation'],
        'DELETE api/admin/nodes/{node}/allocations/{allocation}' => ['right' => 'allocations.change', 'can' => ['admin:allocations.delete'], 'check' => 'oldAllocation'],

        'GET api/admin/eggs' => ['right' => 'eggs.see', 'can' => ['admin:eggs.read'], 'show' => 'egg', 'filter' => ['name']],
        'GET api/admin/eggs/{egg}' => ['right' => 'eggs.see', 'can' => ['admin:eggs.read'], 'show' => 'egg', 'with' => ['variables']],
        'PUT api/admin/eggs/{egg}' => ['right' => 'eggs.change', 'can' => ['admin:eggs.update'], 'show' => 'egg', 'check' => 'egg'],

        'GET api/admin/settings' => ['right' => 'settings.see', 'can' => ['admin:settings.read'], 'show' => 'settings'],
        'PUT api/admin/settings/general' => ['right' => 'settings.change', 'can' => ['admin:settings.update'], 'check' => 'settings'],
        'GET api/admin/extensions' => ['right' => 'extensions.see', 'can' => ['admin:extensions.read'], 'show' => 'extension'],
        'GET api/admin/activity' => ['right' => 'activity.see', 'can' => ['admin:activity.read'], 'show' => 'activity', 'people' => ['user'], 'filter' => ['event', 'user'], 'with' => ['actor']],
    ];

    /** Below /api/client/servers/{server}. The panel then asks for its own ability as well, see Rights::onServer(). */
    public const array SERVER = [
        'GET ' => 'servers.see',
        'GET /resources' => 'servers.see',
        'GET /websocket' => 'console.read',
        'GET /logs' => 'console.read',
        'POST /command' => 'console.write',
        'GET /activity' => 'activity.see',
        'GET /activity/filters' => 'activity.see',
        'GET /databases' => 'databases.see',
        'POST /databases' => 'databases.change',
        'POST /databases/{database}/rotate-password' => 'databases.change',
        'DELETE /databases/{database}' => 'databases.change',
        'GET /files/list' => 'servers.files',
        'GET /files/contents' => 'servers.files',
        'GET /files/download' => 'servers.files',
        'PUT /files/rename' => 'servers.files',
        'POST /files/copy' => 'servers.files',
        'POST /files/write' => 'servers.files',
        'POST /files/compress' => 'servers.files',
        'POST /files/decompress' => 'servers.files',
        'POST /files/delete' => 'servers.files',
        'POST /files/create-folder' => 'servers.files',
        'POST /files/chmod' => 'servers.files',
        'POST /files/pull' => 'servers.files',
        'GET /files/upload' => 'servers.files',
        'GET /network/allocations' => 'allocations.see',
        'POST /network/allocations' => 'allocations.change',
        'POST /network/allocations/{allocation}' => 'allocations.change',
        'POST /network/allocations/{allocation}/primary' => 'allocations.change',
        'DELETE /network/allocations/{allocation}' => 'allocations.change',
        'GET /backups' => 'servers.backups',
        'POST /backups' => 'servers.backups',
        'GET /backups/{backup}' => 'servers.backups',
        'GET /backups/{backup}/download' => 'servers.backups',
        'POST /backups/{backup}/lock' => 'servers.backups',
        'POST /backups/{backup}/restore' => 'servers.backups',
        'DELETE /backups/{backup}' => 'servers.backups',
        'GET /startup' => 'servers.startup',
        'PUT /startup/variable' => 'servers.startup',
        'POST /settings/reinstall' => 'servers.reinstall',
    ];

    private const string SERVERS = 'api/client/servers/{server}';

    /** @return array<string, mixed>|null */
    public static function admin(Request $request): ?array
    {
        return self::ADMIN[self::method($request).' '.self::uri($request)] ?? null;
    }

    public static function server(Request $request): ?string
    {
        $uri = self::uri($request);
        if ($uri === self::SERVERS.'/power') {
            return $request->isMethod('POST') && is_string($signal = $request->input('signal')) ? Rights::SIGNALS[$signal] ?? null : null;
        }

        return str_starts_with($uri, self::SERVERS) ? self::SERVER[self::method($request).' '.substr($uri, strlen(self::SERVERS))] ?? null : null;
    }

    private static function method(Request $request): string
    {
        return $request->isMethod('HEAD') ? 'GET' : $request->method();
    }

    /** Laravel keeps "{node:id}" as "{node}" and writes the binding down elsewhere. */
    private static function uri(Request $request): string
    {
        $route = $request->route();

        return $route instanceof Route ? trim($route->uri(), '/') : '';
    }
}
