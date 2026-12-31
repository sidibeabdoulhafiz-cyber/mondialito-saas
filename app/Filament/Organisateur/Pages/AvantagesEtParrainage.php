<?php

namespace App\Filament\Organisateur\Pages;

use App\Filament\Support\Rubrique;
use App\Filament\Support\UtiliserUnCode;
use App\Models\Avantage;
use App\Models\CodePromo;
use App\Models\OffrePartenaire;
use App\Models\Organisation;
use App\Support\Marque;
use App\Support\Organisations\Parrainage;
use App\Support\Organisations\Partenariats;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Infolists\Components\ImageEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Tout ce dont un organisateur peut profiter : promotions en cours, offres des partenaires, parrainage et avantages reçus.
 */
class AvantagesEtParrainage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = Rubrique::Reglages;

    protected static ?string $title = 'Avantages et parrainage';

    protected static ?string $slug = 'avantages';

    protected static ?int $navigationSort = 93;

    public static function canAccess(): bool
    {
        return Abonnement::canAccess();
    }

    public function getSubheading(): ?string
    {
        return 'Promotions, offres de nos partenaires et récompenses de parrainage.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->sectionPromotions(), $this->sectionPartenaires(), $this->sectionParrainage(), $this->sectionRecus()]);
    }

    protected function getHeaderActions(): array
    {
        return [UtiliserUnCode::action()];
    }

    private function sectionPromotions(): Section
    {
        $codes = CodePromo::annonces()->reject(fn (CodePromo $code): bool => Avantage::query()->where('cle', 'code:'.$code->id)->exists());

        return Section::make('Promotions en cours')->key('promotions')->description($codes->isEmpty() ? 'Aucune promotion en ce moment.' : null)
            ->columns(['default' => 1, 'lg' => 2])
            ->schema($codes->map(fn (CodePromo $code): Section => Section::make($code->titre ?: $code->type->decrire($code->valeur))->key('promotion-'.$code->id)
                ->description(ucfirst($code->type->decrire($code->valeur)).'. '.$code->conditions())
                ->footerActions([
                    Action::make('utiliser'.$code->id)->label('En profiter')->requiresConfirmation()->modalDescription($code->type->decrire($code->valeur).'. '.$code->conditions())
                        ->action(fn () => UtiliserUnCode::essayer($this, $code->code)),
                ]))->values()->all());
    }

    private function sectionPartenaires(): Section
    {
        $organisation = $this->organisation();
        $offres = OffrePartenaire::query()->enCours()->pour($organisation)
            ->withExists(['organisations as prise' => fn ($query) => $query->whereKey($organisation->id)])->get();

        return Section::make('Offres de nos partenaires')->key('partenaires')->description($offres->isEmpty() ? 'Aucune offre pour votre forfait en ce moment.' : null)
            ->columns(['default' => 1, 'lg' => 2])
            ->schema($offres->map(fn (OffrePartenaire $offre): Section => Section::make($offre->titre)->key('offre-'.$offre->id)
                ->description($offre->partenaire.($offre->fin ? ', jusqu’au '.$offre->fin->translatedFormat('j F Y') : ''))
                ->schema(array_values(array_filter([
                    $offre->logo ? ImageEntry::make('logo-'.$offre->id)->hiddenLabel()->state($offre->logo)->disk('public')->imageHeight(56)->extraImgAttributes(['alt' => $offre->partenaire]) : null,
                    $offre->description ? Text::make($offre->description) : null,
                    $offre->conditions ? Text::make('Conditions : '.$offre->conditions)->color('gray') : null,
                    $offre->prise && $offre->code ? Text::make('Votre code : '.$offre->code)->weight('bold')->copyable()->copyableState($offre->code) : null,
                    $offre->prise && ! $offre->code && ! $offre->lien ? Text::make('C’est noté : la plateforme transmet votre demande au partenaire.')->color('success') : null,
                ])))
                ->footerActions(array_values(array_filter([
                    $offre->prise ? null : Action::make('profiter'.$offre->id)->label('En profiter')->requiresConfirmation()
                        ->modalDescription('La plateforme saura que votre organisation profite de cette offre.')
                        ->action(fn () => $this->profiter($offre->id)),
                    $offre->prise && $offre->lien ? Action::make('ouvrir'.$offre->id)->label('Aller chez '.$offre->partenaire)->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url($offre->lien, shouldOpenInNewTab: true) : null,
                ]))))->all());
    }

    private function sectionParrainage(): Section
    {
        $organisation = $this->organisation();
        $nombre = $organisation->filleules()->count();
        $lien = Parrainage::lien($organisation);

        return Section::make('Parrainer un organisateur')->key('parrainage')
            ->description('Partagez votre lien ou votre code : l’organisation créée avec lui vous est rattachée. '.Parrainage::recompense().($nombre ? $nombre.' organisation(s) parrainée(s).' : 'Aucune pour l’instant.'))
            ->schema([
                Text::make('Votre code : '.$organisation->code_parrainage)->weight('bold')->copyable()->copyableState($organisation->code_parrainage),
                Text::make($lien)->copyable(),
            ])
            ->footerActions([
                Action::make('whatsapp')->label('Partager sur WhatsApp')->icon(Heroicon::OutlinedShare)
                    ->url('https://wa.me/?text='.rawurlencode('J’organise mes tournois de football avec '.Marque::nom().'. Créez votre espace avec mon lien : '.$lien), shouldOpenInNewTab: true),
            ]);
    }

    private function sectionRecus(): Section
    {
        $avantages = Avantage::query()->latest('id')->limit(20)->get();

        return Section::make('Vos avantages')->key('recus')->description($avantages->isEmpty() ? 'Rien pour l’instant. Une promotion ou un parrainage s’affichera ici.' : 'Ils s’appliquent d’eux-mêmes à votre prochaine facture ou à vos conceptions.')
            ->schema($avantages->map(fn (Avantage $avantage): Text => Text::make($avantage->libelle.' : '.$avantage->type->decrire($avantage->valeur)
                .($avantage->utilise_at ? ' (utilisé)' : ''))->color($avantage->utilise_at ? 'gray' : 'success'))->all());
    }

    private function profiter(int $offre): void
    {
        try {
            Partenariats::profiter($this->organisation(), Filament::auth()->user(), $offre);
            Notification::make()->success()->title('L’offre est à vous.')->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
        }

        $this->redirect(static::getUrl());
    }

    private function organisation(): Organisation
    {
        /** @var Organisation */
        return Filament::getTenant();
    }
}
