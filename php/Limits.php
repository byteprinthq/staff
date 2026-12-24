<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/**
 * Which part of the panel a role reaches. The kinds count together: node 1 and egg 5 means servers with egg 5 on node 1.
 * A list that names something deleted reaches nothing there; it never becomes "everything".
 */
final readonly class Limits
{
    public const array KINDS = ['nodes' => 'node_id', 'eggs' => 'egg_id', 'owners' => 'owner_id', 'servers' => 'id'];

    /** @param array<string, list<int>> $lists */
    private function __construct(public bool $only, public bool $admins, public array $lists) {}

    /** @param array<string, mixed> $stored */
    public static function from(array $stored): self
    {
        $lists = [];
        foreach (array_keys(self::KINDS) as $kind) {
            $lists[$kind] = array_values(array_unique(array_map(intval(...), array_filter((array) ($stored[$kind] ?? []), is_numeric(...)))));
        }

        return new self((bool) ($stored['only'] ?? false), (bool) ($stored['admins'] ?? false), $lists);
    }

    /** @return array<string, mixed> */
    public function store(): array
    {
        return ['only' => $this->only, 'admins' => $this->admins, ...$this->lists];
    }

    /**
     * Names for the numbers in the lists. What has been deleted has no name any more.
     *
     * @param  iterable<self>  $all
     * @return array<string, object>
     */
    public static function names(iterable $all): array
    {
        $names = [];
        foreach (['nodes' => ['nodes', 'name'], 'eggs' => ['eggs', 'name'], 'owners' => ['users', 'username'], 'servers' => ['servers', 'name']] as $kind => [$table, $name]) {
            $ids = [];
            foreach ($all as $one) {
                $ids = [...$ids, ...$one->lists[$kind]];
            }
            $names[$kind] = (object) DB::table($table)->whereIn('id', array_unique($ids))->pluck($name, 'id')->all();
        }

        return $names;
    }

    /** The numbers of all servers inside. Straight from the table: the narrowed models below build on it. */
    public function servers(): Builder
    {
        $query = DB::table('servers')->select('servers.id');
        if (! $this->admins) {
            $query->whereNotIn('servers.owner_id', DB::table('users')->select('id')->where('root_admin', true));
        }
        if ($this->only) {
            $kinds = array_filter($this->lists);
            foreach ($kinds as $kind => $ids) {
                $query->whereIn('servers.'.self::KINDS[$kind], $ids);
            }
            if ($kinds === []) {
                $query->whereRaw('1 = 0');
            }
        }

        return $query;
    }

    public function reaches(Server $server): bool
    {
        return $this->servers()->where('servers.id', $server->id)->exists();
    }

    /** What a person with this role may look at: their nodes, eggs and owners, or those of their servers. */
    public function seen(string $kind): ?Builder
    {
        if (! $this->only) {
            return null;
        }
        if ($this->lists[$kind] !== []) {
            return DB::table(['nodes' => 'nodes', 'eggs' => 'eggs', 'owners' => 'users'][$kind])->select('id')->whereIn('id', $this->lists[$kind]);
        }

        return $this->servers()->select('servers.'.self::KINDS[$kind]);
    }

    public function sees(string $kind, int $id): bool
    {
        $seen = $this->seen($kind);

        return $seen === null || DB::query()->fromSub($seen, 'seen')->where($this->lists[$kind] !== [] ? 'id' : self::KINDS[$kind], $id)->exists();
    }

    /** Changing a node, an egg or a person touches more than the servers inside, so they have to be named. */
    public function changes(string $kind, int $id): bool
    {
        return ! $this->only || in_array($id, $this->lists[$kind], true);
    }
}
