<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Pterodactyl\Models\User;

final class EndsSoon extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $role, private readonly string $until) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $language = Words::of($user);
        $names = ['name' => $user->name_first, 'role' => $this->role, 'panel' => config()->string('app.name'), 'date' => Carbon::parse($this->until)->utc()->locale($language)->isoFormat('LLL').' (UTC)'];

        return (new MailMessage)->subject(Words::say('mail.subject', $names, $language))->greeting(Words::say('mail.hello', $names, $language))
            ->line(Words::say('mail.ends', $names, $language))->line(Words::say('mail.after', $names, $language))->salutation($names['panel']);
    }
}
