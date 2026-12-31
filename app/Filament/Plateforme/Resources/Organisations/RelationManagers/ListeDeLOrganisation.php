<?php

namespace App\Filament\Plateforme\Resources\Organisations\RelationManagers;

use App\Models\Scopes\ScopeOrganisation;
use Closure;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Données d'une organisation lues depuis la console, qui n'a pas d'organisation courante : la relation suffit à les limiter.
 */
abstract class ListeDeLOrganisation extends RelationManager
{
    protected static bool $shouldSkipAuthorization = true;

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->estSuperAdmin();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    protected function liste(Table $table, ?Closure $requete = null): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) use ($requete): void {
                $query->withoutGlobalScope(ScopeOrganisation::class);
                $requete && $requete($query);
            })
            ->defaultSort('id', 'desc')
            ->heading(null)
            ->paginated([10, 25, 50]);
    }

    /**
     * Relation chargée sans le filtre de l'organisation courante.
     */
    protected static function sansFiltre(): Closure
    {
        return fn ($query) => $query->withoutGlobalScope(ScopeOrganisation::class);
    }
}
