<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Console\Command;
use Pterodactyl\Facades\Activity;
use Staff\Models\Member;

final class TidyCommand extends Command
{
    protected $signature = 'staff:tidy';

    protected $description = 'Takes away roles whose time is over and tells people shortly before.';

    public function handle(): int
    {
        // A role that ran out gives nothing from that second on. This clears it away, closes open consoles and writes it down.
        foreach (Member::query()->with(['role', 'user'])->where('until', '<=', now()->getTimestamp())->lazyById(50) as $member) {
            rescue(function () use ($member): void {
                $member->delete();
                Leave::nodes($member->user, $member->role->name);
                Notices::ended($member);
                Activity::event('admin:staff.end')->anonymous()->subject($member->user)->property(['name' => $member->user->username ?? '?', 'role' => $member->role->name, Trail::ROLE => $member->role->name])->log();
            });
        }
        foreach (Member::query()->with(['role', 'user'])->whereNotNull('until')->whereNull('told_at')->where('until', '<=', now()->addDays(3)->getTimestamp())->lazyById(50) as $member) {
            if (self::soon($member)) {
                rescue(function () use ($member): void {
                    $member->update(['told_at' => now()]);
                    if (! Notices::ends($member)) {
                        $member->user?->notify(new EndsSoon($member->role->name, $member->until->toIso8601String()));
                    }
                });
            }
        }

        return self::SUCCESS;
    }

    /** Asked every minute, inside the schedule: only when somebody's time is over or near is the command started. */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => Member::query()->whereNotNull('until')->where('until', '<=', now()->addDays(3)->getTimestamp())->get()
            ->contains(fn (Member $member): bool => $member->until->lessThanOrEqualTo(now()) || ($member->told_at === null && self::soon($member))), false, false);
    }

    /** Three days before, and for a short time when a quarter of it is left. */
    public static function soon(Member $member): bool
    {
        if ($member->until === null) {
            return false;
        }
        $whole = max(0, $member->updated_at->diffInSeconds($member->until));

        return now()->diffInSeconds($member->until) <= min(3 * 86400, $whole / 4);
    }
}
