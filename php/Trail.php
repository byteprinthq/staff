<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Activity\IngestsActivityLogs;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\Models\Member;

/** What a person with a role does stands in the activity log, with the role. */
final class Trail
{
    public const string ROLE = 'staff_role';

    /** The panel writes most things down itself. We add the role to each of those entries. */
    public static function mark(ActivityLog $log): void
    {
        if (($duty = Duty::opened()) instanceof Duty) {
            $log->properties = $log->properties->put(self::ROLE, $duty->role->name);
            $duty->logged++;
        }
    }

    /** Changes the panel keeps quiet about get an entry of ours. */
    public static function after(Request $request, mixed $response, Duty $duty, string $right): mixed
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) && $duty->logged === 0 && $response->isSuccessful()) {
            $on = array_values(array_filter($request->route()?->parameters() ?? [], is_object(...)));
            $server = array_find($on, fn (object $one): bool => $one instanceof Server);
            $what = $server ?? $on[0] ?? null;
            Activity::event($server ? 'server:staff.change' : 'admin:staff.change')->subject(...$on)->withRequestMetadata()
                ->property(['right' => $right, 'name' => self::called($what) ?? ''])->log();
        }

        return $response;
    }

    /** Somebody from the team opened a server that is not theirs: once an hour for each server. */
    public static function opened(Duty $duty, Server $server): void
    {
        if (! $duty->look && Cache::add("staffx.opened.{$duty->user->id}.{$server->id}", true, 3600)) {
            Activity::event('server:staff.open')->subject($server)->withRequestMetadata()->log();
        }
    }

    /** People by their user name: the full name of a person is nobody's business here, and reads like the name of a server. */
    public static function called(?object $one): ?string
    {
        return $one instanceof User ? $one->username : $one->name ?? null;
    }

    /**
     * The sentence for one event in the language of the reader: ours when we have one, else the panel's. Helpers only get those that need nothing but a name: a command or an e-mail
     * address in the entry is not for them.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function sentence(string $event, array $properties, bool $all): ?string
    {
        $language = Words::reader();
        $name = str_replace(':', '.', $event);
        $text = trans($key = "ext-staff::did.$name", [], $language);
        if ($text === $key) {
            $text = trans($key = "activity.$name", [], $language);
        }
        $names = array_filter($all ? $properties : array_intersect_key($properties, ['name' => 0, 'count' => 0]), is_scalar(...));
        if (! is_string($text) || $text === $key || array_diff(preg_match_all('/:([a-z_]+)/', $text, $found) ? $found[1] : [], array_keys($names)) !== []) {
            return null;
        }

        // In a sentence from right to left, a name in Latin letters keeps to itself, and so does the sign after it.
        $around = $language === 'ar' ? ["\u{2068}", "\u{2069}"] : ['', ''];

        return trans($key, array_map(fn (mixed $one): string => $around[0].$one.$around[1], $names), $language);
    }

    /** Commands typed into the console reach the panel from the node. The role is added on the way. */
    public static function fromNode(IngestsActivityLogs $inner): IngestsActivityLogs
    {
        return new readonly class($inner) implements IngestsActivityLogs
        {
            public function __construct(private IngestsActivityLogs $inner) {}

            public function ingest(Node $node, array $input): void
            {
                $this->inner->ingest($node, rescue(fn (): array => Trail::name($input), $input));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function name(array $input): array
    {
        $rows = is_array($input['data'] ?? null) ? $input['data'] : [];
        $people = array_values(array_unique(array_filter(array_column($rows, 'user'), is_string(...))));
        if ($people === []) {
            return $input;
        }
        $members = Member::query()->with('role')->whereIn('user_id', User::query()->select('id')->whereIn('uuid', $people))->get()->keyBy('user_id');
        $roles = [];
        foreach (User::query()->whereIn('uuid', $people)->get(['id', 'uuid']) as $user) {
            $was = $members->get($user->id)?->role->name ?? Cache::get("staffx.was.{$user->id}");
            if (is_string($was)) {
                $roles[$user->uuid] = [$user->id, $was];
            }
        }
        foreach ($roles === [] ? [] : $rows as $at => $row) {
            [$id, $role] = is_array($row) && is_string($row['user'] ?? null) ? $roles[$row['user']] ?? [null, ''] : [null, ''];
            $server = $id ? Server::query()->with('subusers')->where('uuid', $row['server'] ?? '')->first() : null;
            // On a server that is theirs anyway they act as themselves.
            if ($server && $server->owner_id !== $id && $server->subusers->doesntContain('user_id', $id)) {
                $input['data'][$at]['metadata'] = [...(is_array($row['metadata'] ?? null) ? $row['metadata'] : []), self::ROLE => $role];
            }
        }

        return $input;
    }
}
