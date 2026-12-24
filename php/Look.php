<?php

declare(strict_types=1);

namespace Staff;

use Closure;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Staff\Models\Role;
use Symfony\Component\HttpFoundation\Response;

/**
 * An administrator sees the panel as a role. They stay themselves, but for this session the panel no longer takes them for an
 * administrator, and nothing can be changed until they stop.
 */
final class Look
{
    private const string KEY = 'staffx.look';

    private const string STOP = 'api/client/extensions/staff/look';

    public static function start(Request $request, Role $role): void
    {
        $request->session()->put(self::KEY, ['user' => $request->user()->id, 'role' => $role->id]);
    }

    public static function stop(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::KEY);
        }
    }

    public static function on(Request $request, User $user): bool
    {
        return $request->hasSession() && ($request->session()->get(self::KEY)['user'] ?? null) === $user->id && $request->attributes->get(self::KEY) === true;
    }

    public static function role(Request $request, User $user): ?Role
    {
        return self::on($request, $user) ? Role::query()->find($request->session()->get(self::KEY)['role'] ?? 0) : null;
    }

    /** Laravel tells it the moment it knows who is signed in, before anything of the panel asks. */
    public static function signedIn(Authenticated $event): void
    {
        $request = request();
        $user = $event->user;
        if ($event->guard !== 'web' || ! $user instanceof User || ! $user->root_admin || ! $request->hasSession()) {
            return;
        }
        if (($request->session()->get(self::KEY)['user'] ?? null) !== $user->id) {
            return;
        }
        // Only in memory. Marked as unchanged, so that saving the person never writes it down.
        $user->setRawAttributes(['root_admin' => 0] + $user->getAttributes(), true);
        $request->attributes->set(self::KEY, true);
    }

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && self::on($request, $user)) {
            $changes = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && ! $request->is(self::STOP, 'auth/logout');
            // The address for uploads is asked for with GET, and it lets files in.
            throw_if($changes || $request->is('api/client/servers/*/files/upload'), Refused::class, 'looking');
        }

        return $next($request);
    }
}
