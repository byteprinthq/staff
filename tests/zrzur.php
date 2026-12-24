<?php

// What Zrzur Bot hears about staff roles. See tests/zstand.php for how to run it.
declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Pterodactyl\Models\User;
use Staff\EndsSoon;
use Staff\Models\Member;
use Staff\Models\Role;
use Staff\RolesController;
use Staff\TidyCommand;

require __DIR__.'/zstand.php';

$person = User::query()->where('root_admin', false)->orderByDesc('id')->firstOrFail();
$person->language = 'ar';
$admin = User::query()->where('root_admin', true)->firstOrFail();
$role = Role::query()->create(['name' => 'Helpers', 'color' => '#3366ff', 'rights' => [], 'limits' => [], 'keys' => false]);
Member::query()->where('user_id', $person->id)->delete();
$connect($person);
$heard();
$give = function (?string $until) use ($person, $role, $admin): void {
    $request = Request::create('/', 'POST', ['role' => $role->id, 'until' => $until]);
    $request->setUserResolver(fn () => $admin);
    app()->instance('request', $request);
    (new RolesController)->give($request, $person->id);
};

$give(null);
$got = $heard('ar');
$is('given: once, to the person', [['staff.role_given', $person->id]], array_map(fn ($one) => array_slice($one, 0, 2), $got));
$is('given: the words', true, isset($got[0]) && str_contains($got[0][2], 'Helpers') && $clean($got[0][2]));
$give(null);
$is('the same again: nothing', [], $heard());
$give(now()->addDays(30)->toIso8601String());
$is('another end: told', ['staff.role_given'], array_column($heard(), 0));
$request = Request::create('/', 'DELETE');
$request->setUserResolver(fn () => $admin);
(new RolesController)->take($person->id);
$is('taken: once', ['staff.role_taken'], array_column($heard(), 0));

$tidy = new TidyCommand;
$soon = function () use ($person, $role, $tidy): void {
    Member::query()->where('user_id', $person->id)->delete();
    $member = new Member(['user_id' => $person->id, 'role_id' => $role->id, 'until' => now()->addHours(10)]);
    $member->updated_at = now()->subDays(20);
    $member->created_at = now()->subDays(20);
    $member->save(['timestamps' => false]);
    $tidy->handle();
};
// Without the bot: the letter, as before.
$bot(false);
$soon();
$is('without the bot: nothing handed over', [], $heard());
$is("letters", 1, $letters(EndsSoon::class));
$bot(true);
// The person wants Zrzur and no letter.
if ($mode === 'stand') {
    ZrzurBot\Hand::$takes['role_ends'] = true;
} else {
    $connect($person, ['staff.role_ends' => ['zrzur' => true, 'mail' => false]]);
}
Notification::fake();
$soon();
$got = $heard('de');
$is('ends soon: once', ['staff.role_ends'], array_column($got, 0));
$is('ends soon: the words', true, isset($got[0]) && str_contains(str_replace('\\', '', $got[0][2]), '(UTC)') && $clean($got[0][2]));
$is("letters", 0, $letters(EndsSoon::class));
$tidy->handle();
$is('the next run: nothing', [], $heard());
// Both chosen: both, once.
if ($mode === 'stand') {
    ZrzurBot\Hand::$takes['role_ends'] = false;
} else {
    $connect($person, ['staff.role_ends' => ['zrzur' => true, 'mail' => true]]);
}
Notification::fake();
$soon();
$is('both: Zrzur', ['staff.role_ends'], array_column($heard(), 0));
$is("letters", 1, $letters(EndsSoon::class));

Member::query()->where('user_id', $person->id)->update(['until' => time() - 5]);
$tidy->handle();
$is('ended: once', ['staff.role_ended'], array_column($heard(), 0));
$tidy->handle();
$is('ended: not twice', [], $heard());
$end();
