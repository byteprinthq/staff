<?php

declare(strict_types=1);

namespace Staff;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Symfony\Component\HttpFoundation\Response;

/** Stands where the panel asks "is this person part of the server?". Owners and subusers keep what they have, a role comes on top. */
final class ServerDoor extends AuthenticateServerAccess
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        $server = $request->route()?->parameter('server');
        if (! $user instanceof User || ! $server instanceof Server || $user->root_admin || $server->owner_id === $user->id) {
            return parent::handle($request, $next);
        }
        $duty = Duty::of($request);
        if (! $duty instanceof Duty || ! $duty->has('servers.see') || ! $duty->limits->reaches($server)) {
            return parent::handle($request, $next);
        }
        $part = $server->subusers->contains('user_id', $user->id);
        $right = Map::server($request);
        if ($right === null || ! $duty->has($right)) {
            // Somebody who sees the server hears that a right is missing, not that there is no such server.
            throw_unless($part, Refused::class, 'right');

            return parent::handle($request, $next);
        }
        if ($part && $duty->waits()) {
            // They keep what they were invited for. Only the role waits for two-factor sign-in, and that is what they hear when it is missing.
            $response = parent::handle($request, $next);

            return $response instanceof Response && $response->getStatusCode() === 403 ? new Refused('twofactor')->render() : $response;
        }
        $abilities = Rights::onServer(Rights::clean($duty->role->rights));
        if ($right === 'power.stop') {
            $abilities[] = 'control.stop'; // for this one request, whose signal has been looked at
        }
        $duty->open($abilities, $server);

        // The panel lets subusers in and then checks the state of the server. A nameless one, never saved, stands in for that moment.
        $people = $server->subusers;
        if (! $part) {
            $server->setRelation('subusers', $people->concat([new Subuser()->forceFill(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => []])]));
        }
        try {
            $response = parent::handle($request, function (Request $request) use ($server, $people, $next): mixed {
                $server->setRelation('subusers', $people);

                return $next($request);
            });
        } finally {
            $server->setRelation('subusers', $people);
        }

        if ($request->routeIs('api:client:server.view') && $response instanceof JsonResponse && $response->isSuccessful()) {
            $data = $response->getData(true);
            $data['meta']['user_permissions'] = array_values(array_unique([...($data['meta']['user_permissions'] ?? []), ...$duty->abilities()]));
            $response->setData($data);
        }
        if ($request->routeIs('api:client:server.view') || $right === 'console.read') {
            Trail::opened($duty, $server);
        }

        return Trail::after($request, $response, $duty, $right);
    }
}
