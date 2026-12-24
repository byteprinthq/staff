<?php

declare(strict_types=1);

namespace Staff;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Middleware\Api\Admin\AuthenticateAdmin;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Symfony\Component\HttpFoundation\Response;

/** Stands where the panel asks "is this an administrator?". For everybody without a fitting role the panel's own answer counts. */
final class AdminDoor extends AuthenticateAdmin
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        if (! $user instanceof User || $user->root_admin) {
            return parent::handle($request, $next);
        }
        $duty = Duty::of($request);
        $way = Map::admin($request);
        if (! $duty instanceof Duty || $way === null || ! $duty->has($way['right'])) {
            return parent::handle($request, $next);
        }
        $token = $user->currentAccessToken();
        if ($token instanceof HasAbilities && ! $token instanceof TransientToken && $token->key_type === ApiKey::TYPE_APPLICATION) {
            return parent::handle($request, $next);
        }
        $reads = in_array($request->method(), ['GET', 'HEAD'], true);
        $this->inside($request, $duty, $reads);
        $duty->open($way['can'], reading: $reads);
        $reads ? $this->asked($request, $duty, $way) : new Check($request, $duty)->run($way['check']);

        $response = $next($request);

        return $response instanceof Response ? Trail::after($request, Cut::answer($response, $way['show'] ?? null), $duty, $way['right']) : $response;
    }

    /** Everything the address names has to be inside the limits. */
    private function inside(Request $request, Duty $duty, bool $reads): void
    {
        $limits = $duty->limits;
        foreach ($request->route()?->parameters() ?? [] as $one) {
            $fine = match (true) {
                $one instanceof Server => $limits->reaches($one),
                $one instanceof Node => $reads ? $limits->sees('nodes', $one->id) : $limits->changes('nodes', $one->id),
                $one instanceof Egg => $reads ? $limits->sees('eggs', $one->id) : $limits->changes('eggs', $one->id),
                $one instanceof User => $reads ? $limits->sees('owners', $one->id) : $limits->changes('owners', $one->id),
                // Something of a node: the node itself stands in the address too.
                $one instanceof Model => $request->route()->parameter('node') instanceof Node,
                default => false,
            };
            throw_unless($fine, Refused::class, 'outside');
            throw_if(! $reads && $one instanceof Server && Duty::theirs($duty->user, $one), Refused::class, 'own');
        }
    }

    /** @param array<string, mixed> $way */
    private function asked(Request $request, Duty $duty, array $way): void
    {
        $query = $request->query->all();
        $filter = $query['filter'] ?? [];
        $with = $query['include'] ?? '';
        $fine = array_diff(array_keys($query), ['page', 'per_page', 'sort', 'filter', 'include']) === []
            && is_array($filter) && array_diff(array_map(strval(...), array_keys($filter)), $way['filter'] ?? []) === []
            && is_string($with) && array_diff(array_filter(explode(',', $with)), $way['with'] ?? []) === []
            // The panel reads what is sent with GET as well.
            && $request->json()->all() === [] && $request->request->all() === [];
        throw_unless($fine, Refused::class, 'question');
        if ($duty->has('people.see') || array_intersect_key($filter, array_flip($way['people'] ?? [])) === []) {
            return;
        }
        // The panel's search also looks at e-mail addresses, and whoever may not see them could find them out letter by letter. Ours does not.
        throw_unless(is_string($filter['*'] ?? null), Refused::class, 'question');
        $duty->search = $filter['*'];
        $request->query->set('filter', array_diff_key($filter, ['*' => 0]));
    }
}
