<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Pterodactyl\Contracts\Activity\IngestsActivityLogs;
use Pterodactyl\Events\Extensions\ExtensionDisabled;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Http\Controllers\Api\Client\Servers\WebsocketController;
use Pterodactyl\Http\Middleware\Api\Admin\AuthenticateAdmin;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Staff\Models\Member;

final class StaffProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if (method_exists($loader, 'addPath')) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerCommands([TidyCommand::class]);
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->command('staff:tidy')->everyMinute()->when(TidyCommand::waits(...))->withoutOverlapping(5));
        $this->wrapAction(IngestsActivityLogs::class, Trail::fromNode(...));

        // The panel makes its middleware and controllers through the container, so our stricter ones can stand in their place.
        $this->app->bind(AuthenticateAdmin::class, AdminDoor::class);
        $this->app->bind(AuthenticateServerAccess::class, ServerDoor::class);
        $this->app->bind(WebsocketController::class, Socket::class);
        $router = $this->app->make(Router::class);
        foreach (['api', 'web'] as $group) {
            $router->pushMiddlewareToGroup($group, Look::class);
        }

        Event::listen(Authenticated::class, Look::signedIn(...));
        Gate::before(fn (User $user, string $ability, array $on): ?true => Duty::opened()?->may($user, $ability, $on[0] ?? null) ? true : null);
        ActivityLog::creating(Trail::mark(...));
        $this->narrow();
        $this->leave();
    }

    /** Who loses something here must not keep it in an open console. */
    private function leave(): void
    {
        Server::updated(function (Server $server): void {
            if ($server->wasChanged(['owner_id', 'node_id', 'egg_id'])) {
                rescue(fn () => Leave::moved($server, $server->wasChanged('node_id') ? (int) $server->getPrevious()['node_id'] : null));
            }
        });
        User::updated(function (User $user): void {
            if ($user->wasChanged('root_admin') && $user->root_admin) {
                rescue(fn () => Server::query()->where('owner_id', $user->id)->get()->each(fn (Server $server) => Leave::moved($server)));
            }
        });
        User::deleted(fn (User $user) => rescue(fn () => Member::query()->where('user_id', $user->id)->delete()));
        Event::listen(function (ExtensionDisabled $event): void {
            if ($event->manifest->id === $this->id()) {
                rescue(fn () => Leave::close(Leave::everybody()));
            }
        });
        Event::listen(function (ExtensionRemoving $event): void {
            if ($event->manifest->id === $this->id()) {
                $people = rescue(Leave::everybody(...));
                // Nothing stays on the panel, and nobody has a role again when it is installed anew.
                rescue(fn () => $this->app->make('migrator')->reset([$this->extensionPath('database', 'migrations')]));
                rescue(fn () => $people === null ?: Leave::close($people));
            }
        });
    }

    /** While a list is read for a role, these models know only what is inside its limits. Counts and what hangs on them included. */
    private function narrow(): void
    {
        Server::addGlobalScope('staffx', function (Builder $query): void {
            if (($limits = Duty::reading()) instanceof Limits) {
                $query->whereIn('servers.id', $limits->servers());
            }
            if (($text = Duty::searching()) !== null) {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $query->where(fn (Builder $some) => $some->where('servers.name', 'like', $like)->orWhere('servers.uuid', 'like', $like)->orWhere('servers.description', 'like', $like));
            }
        });
        foreach ([Node::class => ['nodes', 'nodes'], Egg::class => ['eggs', 'eggs'], User::class => ['owners', 'users']] as $model => [$kind, $table]) {
            $model::addGlobalScope('staffx', function (Builder $query) use ($kind, $table): void {
                if (($seen = Duty::reading()?->seen($kind)) !== null) {
                    $query->whereIn("$table.id", $seen);
                }
            });
        }
        ActivityLog::addGlobalScope('staffx', function (Builder $query): void {
            $limits = Duty::reading();
            if ($limits?->only) {
                $query->whereIn('activity_logs.id', DB::table('activity_log_subjects')->select('activity_log_id')
                    ->where('subject_type', array_search(Server::class, Relation::morphMap(), true) ?: Server::class)->whereIn('subject_id', $limits->servers()));
            }
        });
    }
}
