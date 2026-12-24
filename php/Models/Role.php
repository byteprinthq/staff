<?php

declare(strict_types=1);

namespace Staff\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $color
 * @property list<string> $rights
 * @property array<string, mixed> $limits
 * @property bool $keys
 */
final class Role extends Model
{
    protected $table = 'staff_roles';

    protected $guarded = ['id'];

    protected $casts = ['rights' => 'array', 'limits' => 'array', 'keys' => 'boolean'];

    /** @return HasMany<Member, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}
