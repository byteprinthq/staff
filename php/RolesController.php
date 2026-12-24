<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\Models\Member;
use Staff\Models\Role;

/** Roles and who has them. The address lies in the administration and is on no map, so only administrators get here. */
final class RolesController
{
    public function index(): JsonResponse
    {
        $roles = Role::query()->orderBy('name')->get();
        $limits = $roles->mapWithKeys(fn (Role $role): array => [$role->id => Limits::from($role->limits)]);

        return new JsonResponse([
            'rights' => Rights::ALL,
            'ready' => Rights::READY,
            'colors' => Rights::COLORS,
            'twofactor' => (int) config('pterodactyl.auth.2fa_required'),
            'roles' => $roles->map(fn (Role $role): array => [
                'id' => $role->id, 'name' => $role->name, 'color' => $role->color, 'rights' => Rights::clean($role->rights),
                'limits' => $limits[$role->id]->store(), 'keys' => $role->keys, 'servers' => $limits[$role->id]->servers()->count(),
            ])->all(),
            'members' => Member::query()->with('user')->get()->filter(fn (Member $one): bool => $one->user !== null)->sortBy('user.username')->map(fn (Member $one): array => [
                'id' => $one->user_id, 'role' => $one->role_id, 'username' => $one->user->username, 'email' => $one->user->email,
                'twofactor' => (bool) $one->user->use_totp, 'root' => (bool) $one->user->root_admin, 'until' => $one->until?->toIso8601String(), 'since' => $one->created_at?->toIso8601String(),
            ])->values()->all(),
            'names' => (object) Limits::names($limits),
            // What "everywhere" means right now: without and with the servers of administrators.
            'everywhere' => [Limits::from([])->servers()->count(), Limits::from(['admins' => true])->servers()->count()],
            'heavy' => Rights::HEAVY,
        ]);
    }

    public function save(Request $request, ?int $role = null): JsonResponse
    {
        $one = $role === null ? new Role : Role::query()->findOrFail($role);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('staff_roles', 'name')->ignore($one->id)],
            'color' => ['required', Rule::in(Rights::COLORS)],
            'rights' => ['required', 'array', 'list', 'min:1'],
            'rights.*' => ['string', 'distinct', Rule::in(array_keys(Rights::ALL))],
            'keys' => ['required', 'boolean'],
            'limits' => ['required', 'array:only,admins,nodes,eggs,owners,servers'],
            'limits.only' => ['required', 'boolean'],
            'limits.admins' => ['required', 'boolean'],
            ...array_merge(...array_map(fn (string $kind, string $table): array => [
                "limits.$kind" => ['present', 'array', 'list', 'max:500'],
                "limits.$kind.*" => ['integer', 'distinct', Rule::exists($table, 'id')],
            ], ['nodes', 'eggs', 'owners', 'servers'], ['nodes', 'eggs', 'users', 'servers'])),
        ]);
        // A right without the one it builds on would silently do nothing.
        throw_if(count(Rights::clean($data['rights'])) !== count($data['rights']), Refused::class, 'needs', 422);
        $limits = Limits::from($data['limits']);
        throw_if($limits->only && array_filter($limits->lists) === [], Refused::class, 'empty', 422);
        $before = $one->exists ? $one->rights : [];
        $one->fill(['name' => $data['name'], 'color' => $data['color'], 'rights' => Rights::clean($data['rights']), 'limits' => $limits->store(), 'keys' => $data['keys']])->save();
        if ($role !== null) {
            Leave::all($one);
        }
        $this->log($role === null ? 'role-new' : 'role-change', ['role' => $one->name], ['added' => array_values(array_diff($one->rights, $before)), 'removed' => array_values(array_diff($before, $one->rights))]);

        return new JsonResponse(['id' => $one->id], $role === null ? 201 : 200);
    }

    public function delete(int $role): Response
    {
        $one = Role::query()->findOrFail($role);
        // First gone, then the consoles close: nobody gets a new key in between.
        $people = $one->members()->with('user')->get();
        $one->delete();
        $people->each(function (Member $member) use ($one): void {
            Leave::nodes($member->user, $one->name);
            Notices::taken($member->user, $one->name);
        });
        $this->log('role-delete', ['role' => $one->name]);

        return new Response('', 204);
    }

    public function give(Request $request, int $person): Response
    {
        $user = User::query()->findOrFail($person);
        $data = $request->validate(['role' => ['required', 'integer', Rule::exists('staff_roles', 'id')], 'until' => ['present', 'nullable', 'date', 'after:now']]);
        // An administrator has every right already.
        throw_if($user->root_admin, Refused::class, 'admin', 422);
        $member = Member::query()->firstOrNew(['user_id' => $user->id]);
        $was = $member->exists ? [$member->role_id, $member->until?->getTimestamp()] : null;
        $member->fill(['role_id' => $data['role'], 'until' => $data['until'] === null ? null : Carbon::parse($data['until']), 'told_at' => null, 'updated_at' => now()])->save();
        Leave::nodes($user, $member->load('role')->role->name);
        // Giving the same role with the same end again is no news.
        if ($was !== [$member->role_id, $member->until?->getTimestamp()]) {
            Notices::given($user, $member);
        }
        $this->log('give', ['name' => $user->username, 'role' => $member->role->name], ['until' => $member->until?->toIso8601String()], $user);

        return new Response('', 204);
    }

    public function take(int $person): Response
    {
        $member = Member::query()->with(['role', 'user'])->where('user_id', $person)->firstOrFail();
        $member->delete();
        Leave::nodes($member->user, $member->role->name);
        Notices::taken($member->user, $member->role->name);
        $this->log('take', ['name' => $member->user->username ?? '?', 'role' => $member->role->name], [], $member->user);

        return new Response('', 204);
    }

    public function look(Request $request, int $role): Response
    {
        $one = Role::query()->findOrFail($role);
        Look::start($request, $one);
        $this->log('look', ['role' => $one->name]);

        return new Response('', 204);
    }

    public function find(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['nodes', 'eggs', 'owners', 'servers'])], 'q' => ['present', 'nullable', 'string', 'max:100']]);
        [$query, $name] = match ($data['kind']) {
            'nodes' => [Node::query(), 'name'], 'eggs' => [Egg::query(), 'name'], 'owners' => [User::query(), 'username'], 'servers' => [Server::query(), 'name'],
        };
        $text = '%'.addcslashes((string) $data['q'], '%_\\').'%';
        $query->where(fn ($some) => $data['kind'] === 'owners' ? $some->where('username', 'like', $text)->orWhere('email', 'like', $text) : $some->where($name, 'like', $text));

        return new JsonResponse(['found' => $query->orderBy($name)->limit(20)->get()->map(fn ($one): array => [
            'id' => $one->id, 'name' => $one->{$name}, 'more' => $data['kind'] === 'owners' ? $one->email : null, 'root' => $data['kind'] === 'owners' && $one->root_admin,
        ])->all()]);
    }

    /** What people with a role did, newest first. */
    public function trail(Request $request): JsonResponse
    {
        $page = ActivityLog::query()->with(['actor', 'subjects.subject'])->whereNotNull('properties->'.Trail::ROLE)
            ->when($request->integer('person') > 0, fn ($query) => $query->where('actor_id', $request->integer('person')))
            ->orderByDesc('timestamp')->orderByDesc('id')->simplePaginate(30);

        return new JsonResponse(['more' => $page->hasMorePages(), 'entries' => array_map(function (ActivityLog $one): array {
            $text = Trail::sentence($one->event, $one->properties->all(), true) ?? $one->description;
            $names = array_unique(array_filter($one->subjects->map(fn ($subject): ?string => Trail::called($subject->subject))->all()));

            return [
                'id' => $one->id, 'event' => $one->event, 'text' => $text, 'right' => $one->properties->get('right'), 'role' => $one->properties->get(Trail::ROLE),
                'who' => $one->actor->username ?? null, 'gone' => $one->actor_id !== null && $one->actor === null, 'at' => $one->timestamp->toIso8601String(),
                'on' => array_values(array_filter($names, fn (string $name): bool => ! str_contains((string) $text, $name))),
            ];
        }, $page->items())]);
    }

    /**
     * @param  array<string, string>  $names
     * @param  array<string, mixed>  $more
     */
    private function log(string $what, array $names, array $more = [], ?User $on = null): void
    {
        Activity::event("admin:staff.$what")->subject($on)->withRequestMetadata()->property([...$names, ...$more])->log();
    }
}
