<?php

namespace App\Filament\Resources\RaceCreditRuleResource\Pages;

use App\Filament\Resources\RaceCreditRuleResource;
use Database\Seeders\RaceCreditRuleSeeder;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRaceCreditRules extends ListRecords
{
    protected static string $resource = RaceCreditRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            Actions\Action::make('restoreDefaults')
                ->label('Ripristina tabelle predefinite')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Tutte le tabelle (classica, tappa, cronometro e corse a tappe) tornano ai valori predefiniti per le posizioni standard. Le posizioni aggiunte oltre queste restano invariate.')
                ->action(function (): void {
                    (new RaceCreditRuleSeeder())->run();

                    Notification::make()->title('Tabelle crediti ripristinate')->success()->send();
                }),
        ];
    }
}
