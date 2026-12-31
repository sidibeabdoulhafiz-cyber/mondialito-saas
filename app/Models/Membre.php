<?php

namespace App\Models;

use App\Enums\RoleOrganisation;
use App\Support\Organisations\Roles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Appartenance d'un compte à une organisation, avec son rôle.
 */
class Membre extends Pivot
{
    protected $table = 'membres';

    public $incrementing = true;

    protected static function booted(): void
    {
        static::saved(fn () => app(Roles::class)->oublier());
        static::deleted(fn () => app(Roles::class)->oublier());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => RoleOrganisation::class,
        ];
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
