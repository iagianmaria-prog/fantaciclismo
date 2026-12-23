<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RiderCategoryResource\Pages;
use App\Filament\Resources\RiderCategoryResource\RelationManagers;
use App\Models\RiderCategory;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class RiderCategoryResource extends Resource
{
    protected static ?string $model = RiderCategory::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
{
    return $form
        ->schema([
        // 1. Aggiungiamo un campo di testo per il "nome"
        Forms\Components\TextInput::make('name')
            // 2. Lo rendiamo obbligatorio
            ->required()
            // 3. Ci assicuriamo che ogni nome sia unico
            ->unique(ignoreRecord: true)
            // 4. Impostiamo una lunghezza massima
            ->maxLength(255),

        Forms\Components\TextInput::make('max_riders')
            ->label('Massimo in rosa')
            ->helperText('Quanti corridori di questa categoria può avere al massimo una squadra. Vuoto = nessun limite.')
            ->numeric()
            ->minValue(1),
    ]);
}


public static function table(Table $table): Table
{
    return $table
        ->columns([
            // QUESTA È LA RIGA CHE MOSTRA IL NOME!
            Tables\Columns\TextColumn::make('name')
                ->searchable()
                ->sortable(),
            Tables\Columns\TextColumn::make('max_riders')
                ->label('Massimo in rosa')
                ->placeholder('Nessun limite')
                ->sortable(),
            Tables\Columns\TextColumn::make('riders_count')
                ->label('Corridori')
                ->counts('riders'),

            // Questa è opzionale, ma utile
            Tables\Columns\TextColumn::make('created_at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
        ->filters([
            // Nessun filtro per ora
        ])
        ->actions([
            // QUESTE RIGHE MOSTRANO I PULSANTI "MODIFICA" E "CANCELLA"
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make()
                ->before(function (Tables\Actions\DeleteAction $action, RiderCategory $record) {
                    $ridersCount = \App\Models\Rider::where('rider_category_id', $record->id)->count();
                    if ($ridersCount > 0) {
                        \Filament\Notifications\Notification::make()
                            ->title('Impossibile eliminare')
                            ->body("Questa categoria ha {$ridersCount} corridori associati. Rimuovi o sposta i corridori prima di eliminare la categoria.")
                            ->danger()
                            ->send();
                        $action->cancel();
                    }
                }),
        ])
        ->bulkActions([
            Tables\Actions\BulkActionGroup::make([
                Tables\Actions\DeleteBulkAction::make(),
            ]),
        ]);
}



    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRiderCategories::route('/'),
            'create' => Pages\CreateRiderCategory::route('/create'),
            'edit' => Pages\EditRiderCategory::route('/{record}/edit'),
        ];
    }
}
