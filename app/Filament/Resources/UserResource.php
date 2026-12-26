<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Models\User;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->required(),
                Forms\Components\TextInput::make('email')
                    ->email()
                    ->required(),
                Forms\Components\DateTimePicker::make('email_verified_at'),
                Forms\Components\TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->required(fn (string $operation) => $operation === 'create')
                    // Vuota in modifica = la password attuale non cambia
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit'
                        ? 'Lascia vuoto per non cambiarla. Le password non sono leggibili: puoi solo impostarne una nuova.'
                        : null),
            ]);
    }

    public static function formatLastSeen(?Carbon $lastSeen): string
    {
        if (!$lastSeen) {
            return 'Mai entrato';
        }

        return $lastSeen->gt(now()->subMinutes(User::ONLINE_MINUTES))
            ? 'Collegato ora'
            : $lastSeen->locale('it')->diffForHumans();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('playerTeam.name')
                    ->label('Squadra')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('last_seen_at')
                    ->label('Ultima attività')
                    ->state(fn (User $record) => self::formatLastSeen($record->last_seen_at))
                    ->tooltip(fn (User $record) => $record->last_seen_at?->timezone('Europe/Rome')->format('d/m/Y H:i'))
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Collegato ora' => 'success',
                        'Mai entrato' => 'gray',
                        default => 'info',
                    })
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('last_seen_at', $direction)),
                Tables\Columns\TextColumn::make('email_verified_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('resetPassword')
                    ->label('Reimposta password')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record) => "Viene creata una password provvisoria per {$record->name}: quella attuale smette di funzionare. La vedrai una sola volta, da comunicare al giocatore.")
                    ->action(function (User $record): void {
                        $password = Str::password(10, symbols: false);
                        $record->update(['password' => $password]);

                        Notification::make()
                            ->title("Nuova password per {$record->name}")
                            ->body("Password provvisoria: {$password}\nComunicala al giocatore: potrà cambiarla dal suo Profilo. Non verrà mostrata di nuovo.")
                            ->success()
                            ->persistent()
                            ->send();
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
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
