<?php

declare(strict_types=1);

namespace Staff;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Exceptions\Http\HttpForbiddenException;
use Pterodactyl\Http\Controllers\Api\Client\Servers\WebsocketController;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Nodes\NodeJwt;

/** The key for the console. The node believes what stands in it until it runs out, so it never outlives the role. */
final class Socket extends WebsocketController
{
    public function __invoke(ClientApiRequest $request, NodeJwt $jwt, Server $server): JsonResponse
    {
        $user = $request->user();
        $look = Look::on($request, $user);
        $duty = Duty::opened();
        if (! $look && ! $duty instanceof Duty) {
            return parent::__invoke($request, $jwt, $server);
        }
        throw_if($user->cannot('websocket.connect', $server) || $server->transfer !== null, HttpForbiddenException::class, "You do not have permission to connect to this server's websocket.");
        $ends = CarbonImmutable::now()->addMinutes(10);
        if ($duty?->until !== null && $duty->until->lt($ends)) {
            $ends = $duty->until->toImmutable();
        }
        $token = $jwt->issue($server->node, JwtScope::Websocket, identifiedBy: $user->id.$server->uuid, expiresAt: $ends, user: $user, claims: [
            'server_uuid' => $server->uuid,
            'permissions' => $look ? ['websocket.connect'] : array_values(array_unique([...$user->permissionsOn($server), ...$duty->abilities()])),
        ]);

        return new JsonResponse(['data' => [
            'token' => $token->toString(),
            'socket' => str_replace(['https://', 'http://'], ['wss://', 'ws://'], $server->node->getConnectionAddress()).sprintf('/api/servers/%s/ws', $server->uuid),
        ]]);
    }
}
