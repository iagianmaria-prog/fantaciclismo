<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RaceCreditRuleResource\Pages;
use App\Models\RaceCreditRule;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class RaceCreditRuleResource extends Resource
{
    protected static ?string $model = RaceCreditRule::class;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationLabel = 'Regole crediti';

    protected static ?string $modelLabel = 'Regola crediti';

    protected static ?string $pluralModelLabel = 'Regole crediti';

    public const RACE_TYPES = [
        'classica' => 'Classica',
        'tappa' => 'Tappa',
        'cronometro' => 'Cronometro',
        'generale' => 'Corsa a tappe: classifica generale finale',
        'finale_punti' => 'Corsa a tappe: classifica a punti finale',
        'finale_scalatori' => 'Corsa a tappe: classifica scalatori finale',
        'finale_giovani' => 'Corsa a tappe: classifica giovani finale',
        'leader_generale' => 'Corsa a tappe: leader generale dopo la tappa',
        'leader_punti' => 'Corsa a tappe: leader a punti dopo la tappa',
        'leader_scalatori' => 'Corsa a tappe: leader scalatori dopo la tappa',
        'leader_giovani' => 'Corsa a tappe: leader giovani dopo la tappa',
    ];

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('race_type')
                    ->label('Tipo gara')
                    ->options(self::RACE_TYPES)
                    ->required()
                    ->live(),

                Forms\Components\TextInput::make('position')
                    ->label('Posizione')
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('race_type', $get('race_type')),
                    )
                    ->validationMessages([
                        'unique' => 'Esiste già una regola per questa posizione e questo tipo di gara.',
                    ]),

                Forms\Components\TextInput::make('credits')
                    ->label('Crediti base')
                    ->helperText('Prima di essere assegnati vengono moltiplicati per l\'importanza della gara.')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('race_type')
                    ->label('Tipo gara')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::RACE_TYPES[$state] ?? $state)
                    ->sortable(),

                Tables\Columns\TextColumn::make('position')
                    ->label('Posizione')
                    ->formatStateUsing(fn ($state): string => "{$state}°")
                    ->sortable(),

                Tables\Columns\TextColumn::make('credits')
                    ->label('Crediti base')
                    ->suffix('M')
                    ->sortable(),
            ])
            ->defaultSort(fn ($query) => $query->orderBy('race_type')->orderBy('position'))
            ->defaultGroup('race_type')
            ->groups([
                Tables\Grouping\Group::make('race_type')
                    ->label('Tipo gara')
                    ->getTitleFromRecordUsing(fn (RaceCreditRule $record): string => self::RACE_TYPES[$record->race_type] ?? $record->race_type),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('race_type')
                    ->label('Tipo gara')
                    ->options(self::RACE_TYPES),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(100)
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRaceCreditRules::route('/'),
            'create' => Pages\CreateRaceCreditRule::route('/create'),
            'edit' => Pages\EditRaceCreditRule::route('/{record}/edit'),
        ];
    }
}
