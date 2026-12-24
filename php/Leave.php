<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Jobs\RevokeSftpAccessJob;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\Models\Member;
use Staff\Models\Role;

/**
 * Taking a role away. Pages and API keys ask the database each time and stop by themselves; the nodes have to be told, because
 * an open console goes on with the key it has. They close it, and a browser that still may simply gets a new key.
 */
final class Leave
{
    public static function nodes(?User $user, string $role): void
    {
        if ($user instanceof User) {
            // Nodes hand in their log about once a minute, so what was typed just before still gets the role.
            Cache::put("staffx.was.{$user->id}", $role, 600);
            Node::query()->lazyById(100)->each(fn (Node $node) => RevokeSftpAccessJob::dispatch($user->uuid, $node)->afterCommit());
        }
    }

    public static function all(Role $role): void
    {
        $role->members()->with('user')->lazyById(100)->each(fn (Member $one) => self::nodes($one->user, $role->name));
    }

    /**
     * A server has a new owner, node or egg, or its owner became an administrator. Whoever reached it through a role and does not any more
     * may still sit in its console.
     */
    public static function moved(Server $server, ?int $before = null): void
    {
        foreach (Member::query()->with(['role', 'user'])->get() as $one) {
            $limits = Limits::from($one->role->limits);
            if (! $one->user instanceof User || (! $limits->only && $limits->admins) || $limits->reaches($server)) {
                continue;
            }
            RevokeSftpAccessJob::dispatch($one->user->uuid, $server)->afterCommit();
            if ($before !== null && ($node = Node::query()->find($before)) instanceof Node) {
                RevokeSftpAccessJob::dispatch($one->user->uuid, $node)->afterCommit();
            }
        }
    }

    /** @return Collection<int, Member> */
    public static function everybody(): Collection
    {
        return Member::query()->with(['role', 'user'])->get();
    }

    /** @param Collection<int, Member> $people */
    public static function close(Collection $people): void
    {
        $people->each(fn (Member $one) => rescue(fn () => self::nodes($one->user, $one->role->name)));
    }
}
