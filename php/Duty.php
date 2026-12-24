<?php

declare(strict_types=1);

namespace Staff;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Exceptions\Http\TwoFactorAuthRequiredException;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\Models\Member;
use Staff\Models\Role;

/**
 * The role of the person behind one request, read from the database each time: what is taken away is gone with the next click.
 * It gives nothing by itself. Only a door (AdminDoor, ServerDoor) opens it, for one route and one server.
 */
final class Duty
{
    private const string KEY = 'staffx.duty';

    public readonly Limits $limits;

    /** @var list<string> */
    private array $abilities = [];

    private ?int $server = null;

    private bool $opened = false;

    private bool $reading = false;

    /** What a list of servers is searched for by somebody who may not see people, see AdminDoor. */
    public ?string $search = null;

    public int $logged = 0;

    private function __construct(public readonly User $user, public readonly Role $role, public readonly ?CarbonInterface $until, public readonly bool $look)
    {
        $this->limits = Limits::from($role->limits);
    }

    public static function of(Request $request): ?self
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return null;
        }
        $known = $request->attributes->get(self::KEY);
        if (! is_array($known) || $known[0] !== $user->id) {
            // Should our own tables fail, people keep what they have without us.
            $known = [$user->id, rescue(fn (): ?self => self::find($request, $user))];
            $request->attributes->set(self::KEY, $known);
        }

        return $known[1];
    }

    private static function find(Request $request, User $user): ?self
    {
        if (($role = Look::role($request, $user)) instanceof Role) {
            return new self($user, $role, null, true);
        }
        // Administrators need no role, and one must never make them less.
        if ($user->root_admin) {
            return null;
        }
        $member = Member::query()->with('role')->where('user_id', $user->id)->first();
        if (! $member instanceof Member || $member->until?->isPast()) {
            return null;
        }
        $token = $user->currentAccessToken();
        if ($token !== null && ! $token instanceof TransientToken && ! $member->role->keys) {
            return null;
        }

        return new self($user, $member->role, $member->until, false);
    }

    /** The role this very request runs on, once a door has let it through. */
    public static function opened(): ?self
    {
        $known = app()->bound('request') ? request()->attributes->get(self::KEY) : null;

        return is_array($known) && $known[1]?->opened ? $known[1] : null;
    }

    /** The same while a list is read, for what is searched for. */
    public static function searching(): ?string
    {
        $duty = self::opened();

        return $duty?->reading ? $duty->search : null;
    }

    /** Set while a list is read: then the models show only what is inside the limits. */
    public static function reading(): ?Limits
    {
        $duty = self::opened();

        return $duty?->reading ? $duty->limits : null;
    }

    public function has(string $right): bool
    {
        return in_array($right, Rights::clean($this->role->rights), true);
    }

    /** @param list<string> $abilities */
    public function open(array $abilities, ?Server $server = null, bool $reading = false): void
    {
        throw_if($this->waits(), TwoFactorAuthRequiredException::class);
        $this->abilities = $abilities;
        $this->server = $server?->id;
        $this->reading = $reading;
        $this->opened = true;
    }

    /** The panel's rule "administrators need two-factor sign-in" is meant for these people as well. */
    public function waits(): bool
    {
        return ! $this->look && ! $this->user->use_totp && (int) config('pterodactyl.auth.2fa_required') >= 1;
    }

    /** A server of their own, or one they were invited to. They use it as what they are there; its limits are not theirs to set. */
    public static function theirs(User $user, Server $server): bool
    {
        return $server->owner_id === $user->id || $server->subusers()->where('user_id', $user->id)->exists();
    }

    public function may(User $user, string $ability, mixed $on): bool
    {
        return $this->opened && $user->id === $this->user->id && in_array($ability, $this->abilities, true)
            && ($on instanceof Server ? $on->id === $this->server : $on === null && $this->server === null);
    }

    /** @return list<string> */
    public function abilities(): array
    {
        return $this->abilities;
    }
}
