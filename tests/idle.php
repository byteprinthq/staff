<?php

// php idle.php in a panel with Staff: while no role ends soon, the schedule starts nothing. Everything written here is rolled back.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Staff\Models\Member;
use Staff\Models\Role;
use Staff\TidyCommand;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$wrong = 0;
$is = function (string $what, bool $wanted) use (&$wrong): void { $got = TidyCommand::waits(); $wrong += (int) ($got !== $wanted); echo $got === $wanted ? 'ok    ' : 'WRONG ', $what, "\n"; };
DB::beginTransaction();
Member::query()->delete();
$is('nobody has a role', false);
$role = Role::query()->create(['name' => 'idle '.getmypid(), 'color' => 'accent', 'rights' => [], 'limits' => [], 'keys' => false])->id;
$member = Member::query()->forceCreate(['user_id' => User::query()->value('id'), 'role_id' => $role, 'until' => null]);
$is('a role without an end', false);
foreach (['far away' => [now()->addDays(20), null, false], 'near and not told' => [now()->addHours(2), null, true], 'near and told' => [now()->addHours(2), now(), false], 'over' => [now()->subMinute(), now(), true]] as $what => [$until, $told, $wanted]) {
    DB::table('staff_members')->where('id', $member->id)->update(['updated_at' => $member->fromDateTime(now()->subDays(10))]);
    $member->newQuery()->whereKey($member->id)->toBase()->update(['until' => $member->fromDateTime($until), 'told_at' => $told ? $member->fromDateTime($told) : null]);
    $is($what, $wanted);
}
DB::rollBack();
echo $wrong ? "$wrong wrong\n" : "all right\n";
exit($wrong ? 1 : 0);
