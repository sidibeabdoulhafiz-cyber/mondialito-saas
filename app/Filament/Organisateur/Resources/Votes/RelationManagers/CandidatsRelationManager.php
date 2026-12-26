<?php

namespace App\Filament\Organisateur\Resources\Votes\RelationManagers;

use App\Filament\Support\ChampImage;
use App\Models\VoteCandidat;
use App\Models\VoteParticipation;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Candidats d'un vote et leurs résultats (repris de Mondialito Sports).
 */
class CandidatsRelationManager extends RelationManager
{
    protected static bool $isLazy = false;

    protected static string $relationship = 'candidats';

    protected static ?string $title = 'Candidats et résultats';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->required()->maxLength(120),
            TextInput::make('precision')->label('Précision')->maxLength(120)->placeholder('Équipe, poste…'),
            ChampImage::carre('photo', 'votes')->label('Photo'),
        ]);
    }

    public function table(Table $table): Table
    {
        $totaux = $this->getOwnerRecord()->totaux();
        $somme = max(1, array_sum($totaux));

        return $table
            ->reorderable('ordre')->defaultSort('ordre')
            ->columns([
                ImageColumn::make('photo')->label('')->disk('public')->circular()->imageSize(40),
                TextColumn::make('nom')->weight('bold')->description(fn (VoteCandidat $record): ?string => $record->precision),
                TextColumn::make('voix')->label('Voix')->state(fn (VoteCandidat $record): int => $totaux[$record->id] ?? 0)->alignCenter(),
                TextColumn::make('part')->label('Part')->state(fn (VoteCandidat $record): string => round(100 * ($totaux[$record->id] ?? 0) / $somme).' %')->alignCenter(),
            ])
            ->headerActions([
                CreateAction::make()->label('Ajouter un candidat')
                    ->mutateDataUsing(fn (array $data): array => $data + ['ordre' => (int) $this->getOwnerRecord()->candidats()->max('ordre') + 1]),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton()->visible(fn (VoteCandidat $record): bool => ! VoteParticipation::query()->where('vote_candidat_id', $record->id)->exists()),
            ])
            ->paginated(false)
            ->emptyStateHeading('Aucun candidat')->emptyStateDescription('Ajoutez au moins deux candidats avant de publier.');
    }
}
