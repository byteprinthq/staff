<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as Plain;
use Symfony\Component\HttpFoundation\Response;

/** Leaves of an answer only what is named here. A new field of the panel or of an extension stays out until somebody has looked at it. */
final class Cut
{
    private const array SHOW = [
        'server' => ['id', 'uuid', 'identifier', 'name', 'description', 'status', 'suspended', 'limits', 'feature_limits', 'user', 'node', 'allocation', 'egg', 'created_at', 'updated_at'],
        'user' => ['id', 'uuid', 'username', 'email', 'first_name', 'last_name', 'language', 'root_admin', '2fa', 'servers_count', 'created_at'],
        'node' => ['id', 'uuid', 'name', 'description', 'public', 'maintenance_mode', 'fqdn', 'memory', 'memory_overallocate', 'disk', 'disk_overallocate', 'allocated_resources', 'servers_count', 'created_at'],
        'allocation' => ['id', 'ip', 'alias', 'port', 'server_id', 'server_name', 'assigned'],
        'egg' => ['id', 'uuid', 'name', 'description', 'author', 'docker_images', 'startup', 'created_at'],
        'extension' => ['id', 'name', 'version', 'author', 'description', 'enabled'],
        'activity' => ['id', 'event', 'is_api', 'description', 'timestamp'],
    ];

    private const array WITH = [
        'user' => ['id', 'username', 'root_admin'],
        'actor' => ['id', 'username'],
        'node' => ['id', 'name'],
        'egg' => ['id', 'name'],
        'allocation' => ['id', 'ip', 'alias', 'port'],
        'variables' => ['name', 'description', 'env_variable', 'default_value', 'user_editable', 'rules'],
    ];

    public static function answer(Response $response, ?string $show): Response
    {
        if (! $response->isSuccessful() || $response->getStatusCode() === 204) {
            return $response;
        }
        // Nothing agreed on, so nothing leaves.
        if ($show === null || ! $response instanceof JsonResponse) {
            return new Plain('', 204);
        }
        $data = $response->getData(true);
        $response->setData(match (true) {
            ! is_array($data) => [],
            $show === 'settings' => ['general' => array_intersect_key((array) ($data['general'] ?? []), array_flip(['app:name', 'app:locale', 'pterodactyl:client_features:avatars:enabled']))],
            array_is_list($data['data'] ?? null ?: []) && array_key_exists('data', $data) => [
                'object' => 'list',
                'data' => array_map(fn (mixed $one): array => self::one((array) $one, $show), $data['data']),
                'meta' => ['pagination' => array_intersect_key((array) ($data['meta']['pagination'] ?? []), array_flip(['total', 'count', 'per_page', 'current_page', 'total_pages']))],
            ],
            default => self::one($data, $show),
        });

        return $response;
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function one(array $one, string $show): array
    {
        $all = is_array($one['attributes'] ?? null) ? $one['attributes'] : $one;
        $kept = array_intersect_key($all, array_flip(self::SHOW[$show]));
        if ($show === 'activity') {
            $kept['description'] ??= Trail::sentence((string) ($all['event'] ?? ''), (array) ($all['properties'] ?? []), false);
            $kept['role'] = is_string($all['properties'][Trail::ROLE] ?? null) ? $all['properties'][Trail::ROLE] : null;
        }
        foreach ((array) ($all['relationships'] ?? []) as $name => $with) {
            if (isset(self::WITH[$name]) && is_array($with)) {
                $kept['relationships'][$name] = isset($with['data'])
                    ? array_values(array_map(fn (array $entry): array => self::with($name, $entry), array_filter($with['data'], fn (mixed $entry): bool => is_array($entry) && ($name !== 'variables' || ($entry['attributes']['user_viewable'] ?? false)))))
                    : self::with($name, $with);
            }
        }

        return ['object' => $show, 'attributes' => $kept];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private static function with(string $name, array $entry): array
    {
        return array_intersect_key((array) ($entry['attributes'] ?? []), array_flip(self::WITH[$name]));
    }
}
