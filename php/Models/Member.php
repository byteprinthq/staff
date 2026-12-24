<?php

declare(strict_types=1);

namespace Staff\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * @property int $user_id
 * @property int $role_id
 * @property ?CarbonInterface $until
 * @property ?CarbonInterface $told_at
 * @property Role $role
 * @property ?User $user
 */
final class Member extends Model
{
    protected $table = 'staff_members';

    /**
     * Times are stored as seconds since 1970. The panel tells the database the time zone of the moment, so a date beyond the change to
     * summer time would come back an hour off, and a role would end too early or too late.
     */
    protected $dateFormat = 'U';

    protected $guarded = ['id'];

    protected $casts = ['until' => 'datetime', 'told_at' => 'datetime'];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
