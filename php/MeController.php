<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;
use Staff\Models\Member;

/** For everybody who is signed in: which role do I have? */
final class MeController
{
    public function show(Request $request): JsonResponse
    {
        $duty = Duty::of($request);
        $look = Look::on($request, $request->user());

        return new JsonResponse([
            'look' => $look,
            'role' => $duty instanceof Duty ? [
                'name' => $duty->role->name,
                'color' => $duty->role->color,
                'rights' => Rights::clean($duty->role->rights),
                'limited' => $duty->limits->only,
                'admins' => $duty->limits->admins,
                'keys' => $duty->role->keys,
                'servers' => $duty->limits->servers()->count(),
                'places' => (object) Limits::names([$duty->limits]),
                // Whom a role with limits may change: only people named in it. See Limits::changes().
                'people' => $duty->limits->only ? $duty->limits->lists['owners'] : null,
                // Servers of their own and those they were invited to. Nobody sets the limits of these for themselves.
                'theirs' => $look ? [] : DB::table('servers')->where('owner_id', $duty->user->id)->pluck('id')->merge(DB::table('subusers')->where('user_id', $duty->user->id)->pluck('server_id'))->unique()->values()->all(),
                'listed' => $duty->limits->lists['servers'] !== [],
                'until' => $duty->until?->toIso8601String(),
                'soon' => $duty->until !== null && $duty->until->lt(now()->addDays(3)),
                // Nothing opens before two-factor sign-in is on, when the panel wants it from administrators.
                'twofactor' => $duty->waits(),
            ] : null,
        ]);
    }

    public function words(string $language): JsonResponse
    {
        return new JsonResponse(['words' => Words::ui($language)]);
    }

    public function stop(Request $request): Response
    {
        Look::stop($request);

        return new Response('', 204);
    }

    /** Who of these cannot be changed by a role: administrators, colleagues, oneself. */
    public function colleagues(Request $request): JsonResponse
    {
        $duty = Duty::of($request);
        throw_unless($duty?->has('people.see'), Refused::class, 'right');

        return new JsonResponse(['ids' => [...Member::query()->pluck('user_id')->all(), $duty->user->id]]);
    }

    public function password(Request $request, int $person): Response
    {
        $duty = Duty::of($request);
        throw_unless($duty?->has('people.password'), Refused::class, 'right');
        $user = User::query()->find($person);
        throw_unless($user instanceof User && $duty->limits->changes('owners', $user->id), Refused::class, 'outside');
        Check::touches($duty, $user);
        $duty->open([]);
        // The mail goes to the address on file. The one who asks for it never sees the link.
        $sent = Password::broker()->sendResetLink(['email' => $user->email]);
        throw_if($sent === Password::RESET_THROTTLED, Refused::class, 'wait', 429);
        throw_if($sent !== Password::RESET_LINK_SENT, Refused::class, 'mail', 502);
        Activity::event('admin:staff.password')->subject($user)->withRequestMetadata()->property('name', $user->username)->log();

        return new Response('', 204);
    }
}
