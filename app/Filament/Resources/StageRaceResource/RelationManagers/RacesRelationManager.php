<?php

namespace App\Filament\Resources\StageRaceResource\RelationManagers;

use App\Filament\Resources\RaceResource;
use App\Models\Race;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class RacesRelationManager extends RelationManager
{
    protected static string $relationship = 'races';

    protected static ?string $title = 'Tappe';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->orderByRaw('stage_number is null')->orderBy('stage_number'))
            ->columns([
                Tables\Columns\TextColumn::make('stage_number')
                    ->label('Tappa')
                    ->formatStateUsing(fn ($state) => $state)
                    ->placeholder('Finale'),
                Tables\Columns\TextColumn::make('date')
                    ->label('Data')
                    ->date('d/m/Y'),
                Tables\Columns\SelectColumn::make('type')
                    ->label('Tipo')
                    ->options(fn (Race $record) => $record->isStageRaceFinal()
                        ? ['generale' => 'Classifiche finali']
                        : ['tappa' => 'Tappa', 'cronometro' => 'Cronometro'])
                    ->disabled(fn (Race $record) => $record->isStageRaceFinal())
                    ->selectablePlaceholder(false),
                Tables\Columns\TextColumn::make('results_count')
                    ->label('Risultati')
                    ->counts('results'),
                Tables\Columns\TextColumn::make('bonuses_count')
                    ->label('Bonus')
                    ->counts('bonuses'),
                Tables\Columns\IconColumn::make('credits_distributed_at')
                    ->label('Crediti distribuiti')
                    ->boolean()
                    ->getStateUsing(fn (Race $record) => $record->credits_distributed_at !== null),
            ])
            ->paginated(false)
            ->actions([
                Tables\Actions\Action::make('results')
                    ->label('Risultati')
                    ->icon('heroicon-o-trophy')
                    ->url(fn (Race $record): string => RaceResource::getUrl('results', ['record' => $record])),
                Tables\Actions\Action::make('edit')
                    ->label('Modifica')
                    ->icon('heroicon-o-pencil-square')
                    ->url(fn (Race $record): string => RaceResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
