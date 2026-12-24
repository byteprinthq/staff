<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Http\Request;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\Models\Member;

/**
 * What a role may send. Each test builds the request anew: the fields a role may set are taken over, all others get the value
 * they have now. So nothing unknown reaches the panel, and the panel's own rules still check the rest.
 */
final readonly class Check
{
    /** @var array<string, mixed> */
    private array $sent;

    public function __construct(private Request $request, private Duty $duty)
    {
        $this->sent = array_diff_key($request->all(), ['_token' => 0, '_method' => 0]);
    }

    public function run(string $check): void
    {
        throw_if($this->request->allFiles() !== [], Refused::class, 'field', 403, ['field' => (string) array_key_first($this->request->allFiles())]);
        /** @var array<string, mixed> $body */
        $body = $this->{$check}();
        // What stands behind the "?" counts as input too, so it goes.
        $this->request->query->replace([]);
        $this->request->request->replace($body);
        $this->request->json()->replace($body);
    }

    /**
     * @param  list<string>  $free  what the role may set
     * @param  array<string, mixed>  $now  everything else, as it is
     * @return array<string, mixed>
     */
    private function only(array $free, array $now = []): array
    {
        $body = $now;
        foreach ($this->sent as $field => $value) {
            if (in_array($field, $free, true)) {
                $body[$field] = $value;
            } elseif (! array_key_exists($field, $now) || ! self::same($value, $now[$field])) {
                throw new Refused('field', 403, ['field' => (string) $field]);
            }
        }

        return $body;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        $plain = fn (mixed $one): mixed => match (true) {
            is_bool($one) => $one ? '1' : '0',
            $one === null => '',
            is_scalar($one) => (string) $one,
            default => $one,
        };

        return $plain($a) === $plain($b);
    }

    /** @return array<string, mixed> */
    private function nothing(): array
    {
        return $this->only([]);
    }

    /** @return array<string, mixed> */
    private function suspension(): array
    {
        throw_unless(is_bool($this->sent['suspended'] ?? null), Refused::class, 'field', 422, ['field' => 'suspended']);

        return $this->only(['suspended']);
    }

    /** @return array<string, mixed> */
    private function build(): array
    {
        $server = $this->request->route('server');
        assert($server instanceof Server);
        $now = [
            'allocation_id' => $server->allocation_id,
            'memory' => $server->memory, 'swap' => $server->swap, 'disk' => $server->disk, 'io' => $server->io, 'cpu' => $server->cpu, 'threads' => $server->threads,
            'oom_disabled' => $server->oom_disabled,
            'database_limit' => $server->database_limit, 'allocation_limit' => $server->allocation_limit, 'backup_limit' => $server->backup_limit,
        ];

        return $this->only(['memory', 'swap', 'disk', 'io', 'cpu', 'threads', 'database_limit', 'allocation_limit', 'backup_limit'], $now);
    }

    /** @return array<string, mixed> */
    private function newServer(): array
    {
        $body = $this->only(['name', 'description', 'owner_id', 'egg_id', 'docker_image', 'environment', 'memory', 'swap', 'disk', 'io', 'cpu', 'threads', 'database_limit', 'allocation_limit', 'backup_limit', 'primary_allocation_id', 'start_on_completion']);
        $limits = $this->duty->limits;
        // A new server is on no list, so whoever has a list could not even see it.
        throw_if($limits->only && $limits->lists['servers'] !== [], Refused::class, 'list');
        $number = fn (string $field): int => is_int($body[$field] ?? null) || ctype_digit((string) (is_scalar($body[$field] ?? null) ? $body[$field] : '')) ? (int) $body[$field] : throw new Refused('field', 422, ['field' => $field]);

        $owner = User::query()->find($number('owner_id')) ?? throw new Refused('field', 422, ['field' => 'owner_id']);
        throw_if(! $limits->changes('owners', $owner->id) && $limits->lists['owners'] !== [], Refused::class, 'outside');
        // Else somebody could give themselves as much memory as they like.
        throw_if($owner->id === $this->duty->user->id, Refused::class, 'own');
        throw_if($owner->root_admin && ! $limits->admins, Refused::class, 'root');
        $egg = Egg::query()->with('variables')->find($number('egg_id')) ?? throw new Refused('field', 422, ['field' => 'egg_id']);
        throw_if($limits->only && $limits->lists['eggs'] !== [] && ! $limits->changes('eggs', $egg->id), Refused::class, 'outside');
        $allocation = Allocation::query()->whereNull('server_id')->find($number('primary_allocation_id')) ?? throw new Refused('field', 422, ['field' => 'primary_allocation_id']);
        throw_if($limits->only && $limits->lists['nodes'] !== [] && ! $limits->changes('nodes', $allocation->node_id), Refused::class, 'outside');

        // The program and its start line come from the egg. Free text here would run anything on the node.
        $image = $body['docker_image'] ?? array_values($egg->docker_images)[0] ?? '';
        throw_unless(in_array($image, $egg->docker_images, true), Refused::class, 'field', 422, ['field' => 'docker_image']);
        $values = is_array($body['environment'] ?? []) ? $body['environment'] ?? [] : throw new Refused('field', 422, ['field' => 'environment']);
        $environment = [];
        foreach ($egg->variables as $variable) {
            assert($variable instanceof EggVariable);
            $name = $variable->env_variable;
            $free = $variable->user_viewable && $variable->user_editable;
            throw_if(array_key_exists($name, $values) && ! $free, Refused::class, 'field', 403, ['field' => $name]);
            $environment[$name] = $free && array_key_exists($name, $values) ? $values[$name] : $variable->default_value;
        }
        if (($other = array_key_first(array_diff_key($values, $environment))) !== null) {
            throw new Refused('field', 403, ['field' => (string) $other]);
        }

        return ['docker_image' => $image, 'startup' => $egg->startup, 'environment' => $environment, 'skip_scripts' => false,
            ...array_diff_key($body, ['docker_image' => 0, 'environment' => 0]),
            'database_limit' => $body['database_limit'] ?? 0, 'allocation_limit' => $body['allocation_limit'] ?? 0, 'backup_limit' => $body['backup_limit'] ?? 0];
    }

    /** People a role may not touch: administrators, others with a role, and oneself (for that there is the own account). */
    public static function touches(Duty $duty, User $person): void
    {
        throw_if($person->root_admin, Refused::class, 'root');
        throw_if($person->id === $duty->user->id, Refused::class, 'self');
        throw_if(Member::query()->where('user_id', $person->id)->exists(), Refused::class, 'colleague');
    }

    /** @return array<string, mixed> */
    private function person(): array
    {
        $person = $this->request->route('user');
        assert($person instanceof User);
        self::touches($this->duty, $person);

        // Without address and password: whoever sets these takes over the account.
        $body = $this->only(['name_first', 'name_last', 'language'], [
            'email' => $person->email, 'username' => $person->username, 'name_first' => $person->name_first, 'name_last' => $person->name_last,
            'language' => $person->language, 'external_id' => $person->external_id, 'root_admin' => false,
        ]);
        unset($body['external_id'], $body['root_admin']);

        return $body;
    }

    /** @return array<string, mixed> */
    private function twoFactor(): array
    {
        $person = $this->request->route('user');
        assert($person instanceof User);
        self::touches($this->duty, $person);

        return $this->only([]);
    }

    /** @return array<string, mixed> */
    private function node(): array
    {
        $node = $this->request->route('node');
        assert($node instanceof Node);

        // Not the address: the panel sends the key of the node there.
        return $this->only(['name', 'description', 'public', 'maintenance_mode', 'memory', 'memory_overallocate', 'disk', 'disk_overallocate'], [
            'name' => $node->name, 'description' => $node->description, 'location_id' => $node->location_id, 'public' => $node->public,
            'fqdn' => $node->fqdn, 'scheme' => $node->scheme, 'behind_proxy' => $node->behind_proxy, 'maintenance_mode' => $node->maintenance_mode,
            'memory' => $node->memory, 'memory_overallocate' => $node->memory_overallocate, 'disk' => $node->disk, 'disk_overallocate' => $node->disk_overallocate,
            'upload_size' => $node->upload_size, 'daemon_listen' => $node->daemonListen, 'daemon_sftp' => $node->daemonSFTP, 'daemon_base' => $node->daemonBase,
        ]);
    }

    /** @return array<string, mixed> */
    private function newAllocations(): array
    {
        return $this->only(['ip', 'ports', 'alias']);
    }

    /** @return array<string, mixed> */
    private function allocation(): array
    {
        $this->allocationInside();

        return $this->only(['alias']);
    }

    /** @return array<string, mixed> */
    private function oldAllocation(): array
    {
        $this->allocationInside();

        return $this->only([]);
    }

    /** An address in use belongs to a server, and that one may lie outside. */
    private function allocationInside(): void
    {
        $allocation = $this->request->route('allocation');
        $server = $allocation instanceof Allocation && $allocation->server_id !== null ? Server::query()->find($allocation->server_id) : null;
        throw_if($server instanceof Server && ! $this->duty->limits->reaches($server), Refused::class, 'outside');
    }

    /** @return array<string, mixed> */
    private function egg(): array
    {
        $egg = $this->request->route('egg');
        assert($egg instanceof Egg);
        $images = [];
        foreach ($egg->docker_images as $name => $image) {
            $images[] = $name === $image ? $image : "$name|$image";
        }

        // Only what people read. Everything else in an egg is a program that runs on every server with it.
        return $this->only(['name', 'description'], array_filter([
            'name' => $egg->name, 'description' => $egg->description, 'docker_images' => implode("\n", $images), 'startup' => $egg->startup,
            'force_outgoing_ip' => $egg->force_outgoing_ip, 'features' => $egg->features ?? [], 'config_from' => $egg->config_from,
            'config_stop' => $egg->config_stop, 'config_startup' => $egg->config_startup, 'config_logs' => $egg->config_logs, 'config_files' => $egg->config_files,
        ], fn (mixed $value): bool => $value !== null));
    }

    /** @return array<string, mixed> */
    private function settings(): array
    {
        $this->only(['branding', 'misc']);
        $name = $this->sent['branding']['name'] ?? config('app.name');
        $avatars = $this->sent['misc']['user_avatars_enabled'] ?? (config('pterodactyl.client_features.avatars.enabled') ? 'true' : 'false');
        $more = [...array_diff(array_keys((array) ($this->sent['branding'] ?? [])), ['name']), ...array_diff(array_keys((array) ($this->sent['misc'] ?? [])), ['user_avatars_enabled'])];
        throw_if($more !== [], Refused::class, 'field', 403, ['field' => (string) ($more[0] ?? '')]);

        // Whether two-factor sign-in is needed stays as it is: that is a matter of safety.
        return ['branding' => ['name' => $name], 'misc' => ['required_2fa' => (int) config('pterodactyl.auth.2fa_required'), 'user_avatars_enabled' => $avatars], 'default_locale' => config('app.locale')];
    }
}
