<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StageRaceResource\Pages;
use App\Filament\Resources\StageRaceResource\RelationManagers\RacesRelationManager;
use App\Models\Race;
use App\Models\StageRace;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class StageRaceResource extends Resource
{
    protected static ?string $model = StageRace::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationLabel = 'Corse a tappe';

    protected static ?string $modelLabel = 'Corsa a tappe';

    protected static ?string $pluralModelLabel = 'Corse a tappe';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nome')
                    ->placeholder('Tour de France 2027')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('pcs_slug')
                    ->label('Percorso su ProCyclingStats')
                    ->placeholder('tour-de-france/2027')
                    ->helperText('La parte del link dopo "procyclingstats.com/race/". Serve a proporre in automatico i link di tappe e classifiche.')
                    ->regex('/^[a-z0-9-]+\/\d{4}$/')
                    ->validationMessages(['regex' => 'Formato atteso: nome-corsa/anno, es. tour-de-france/2027'])
                    ->maxLength(255),

                Forms\Components\TextInput::make('stages_count')
                    ->label('Numero di tappe')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(30)
                    ->required()
                    ->disabled(fn (?StageRace $record) => $record?->hasGeneratedStages())
                    ->helperText(fn (?StageRace $record) => $record?->hasGeneratedStages() ? 'Le tappe sono già state generate.' : null),

                Forms\Components\DatePicker::make('start_date')
                    ->label('Data della prima tappa')
                    ->required()
                    ->disabled(fn (?StageRace $record) => $record?->hasGeneratedStages()),

                Forms\Components\TextInput::make('lineup_size')
                    ->label('Corridori schierabili')
                    ->numeric()
                    ->minValue(1)
                    ->default(9)
                    ->required(),

                Forms\Components\DateTimePicker::make('lineup_deadline')
                    ->label('Scadenza formazione')
                    ->helperText('Prima della partenza della tappa 1. Dopo questa data la formazione resta bloccata per tutta la corsa.')
                    ->required(),

                Forms\Components\TextInput::make('importance')
                    ->label('Importanza (moltiplicatore crediti)')
                    ->numeric()
                    ->prefix('×')
                    ->step(0.1)
                    ->minValue(Race::IMPORTANCE_MIN)
                    ->maxValue(Race::IMPORTANCE_MAX)
                    ->default(1)
                    ->helperText('Vale per tutte le tappe, i bonus e le classifiche finali. Da 0,5 a 3.')
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('start_date')
                    ->label('Partenza')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('stages_count')
                    ->label('Tappe'),
                Tables\Columns\TextColumn::make('lineup_deadline')
                    ->label('Scadenza formazione')
                    ->dateTime('d/m/Y H:i'),
                Tables\Columns\TextColumn::make('importance')
                    ->label('Importanza')
                    ->formatStateUsing(fn ($state): string => '×' . rtrim(rtrim(number_format((float) $state, 2, ',', ''), '0'), ',')),
                Tables\Columns\IconColumn::make('races_count')
                    ->label('Tappe generate')
                    ->counts('races')
                    ->boolean(),
            ])
            ->defaultSort('start_date', 'desc')
            ->actions([
                self::generateStagesAction(Tables\Actions\Action::class),
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * Azione "Genera tappe", usata sia nella tabella sia nella pagina di modifica.
     *
     * @param  class-string<Tables\Actions\Action|\Filament\Actions\Action>  $actionClass
     */
    public static function generateStagesAction(string $actionClass)
    {
        return $actionClass::make('generateStages')
            ->label('Genera tappe')
            ->icon('heroicon-o-queue-list')
            ->color('success')
            ->visible(fn (StageRace $record) => !$record->hasGeneratedStages())
            ->requiresConfirmation()
            ->modalDescription(fn (StageRace $record) => "Crea {$record->stages_count} tappe, una al giorno dal {$record->start_date->format('d/m/Y')}, più le classifiche finali. Le cronometro e le date dopo i giorni di riposo si sistemano poi nell'elenco tappe.")
            ->action(function (StageRace $record): void {
                $created = $record->generateStages();

                Notification::make()
                    ->title('Tappe generate')
                    ->body("{$created} gare create: {$record->stages_count} tappe e le classifiche finali.")
                    ->success()
                    ->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            RacesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStageRaces::route('/'),
            'create' => Pages\CreateStageRace::route('/create'),
            'edit' => Pages\EditStageRace::route('/{record}/edit'),
        ];
    }
}
