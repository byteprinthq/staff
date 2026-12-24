<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Support\Carbon;
use Pterodactyl\Models\User;
use Staff\Models\Member;

/** What a person, and the rules of the administrator, hear about a role. Without Zrzur Bot nothing here does anything. */
final class Notices
{
    public static function given(User $user, Member $member): void
    {
        Zrzur::person($user, 'role_given', ['role' => $member->role->name, 'panel' => self::panel(), 'until' => self::until($member, Words::of($user))], self::page());
        Zrzur::event('team_given', null, ['name' => $user->username, 'role' => $member->role->name, 'until' => self::until($member, Words::known(app()->getLocale()))]);
    }

    public static function taken(?User $user, string $role): void
    {
        if ($user instanceof User) {
            Zrzur::person($user, 'role_taken', ['role' => $role, 'panel' => self::panel()]);
            Zrzur::event('team_taken', null, ['name' => $user->username, 'role' => $role]);
        }
    }

    /** True: the person hears it from Zrzur Bot (or wants to hear nothing), so no letter is written. */
    public static function ends(Member $member): bool
    {
        Zrzur::event('team_ends', null, ['name' => $member->user->username ?? '?', 'role' => $member->role->name, 'date' => self::date($member, 'en')]);

        return $member->user instanceof User && Zrzur::person($member->user, 'role_ends',
            ['role' => $member->role->name, 'panel' => self::panel(), 'date' => self::date($member, Words::of($member->user))], self::page());
    }

    public static function ended(Member $member): void
    {
        if ($member->user instanceof User) {
            Zrzur::person($member->user, 'role_ended', ['role' => $member->role->name, 'panel' => self::panel()]);
            Zrzur::event('team_ended', null, ['name' => $member->user->username, 'role' => $member->role->name]);
        }
    }

    private static function until(Member $member, string $language): string
    {
        return $member->until === null ? (string) trans('ext-staff::zrzur.until_never', [], $language)
            : (string) trans('ext-staff::zrzur.until_date', ['date' => self::date($member, $language)], $language);
    }

    /** As in the letter: in UTC, and said so. */
    private static function date(Member $member, string $language): string
    {
        return Carbon::parse($member->until)->utc()->locale($language)->isoFormat('LLL').' (UTC)';
    }

    private static function panel(): string
    {
        return config()->string('app.name');
    }

    private static function page(): string
    {
        return url('/account/staff');
    }
}
