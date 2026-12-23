<?php

namespace App\Filament\Resources\StageRaceResource\Pages;

use App\Filament\Resources\StageRaceResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditStageRace extends EditRecord
{
    protected static string $resource = StageRaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StageRaceResource::generateStagesAction(Actions\Action::class)
                ->after(fn () => $this->refreshFormData(['stages_count', 'start_date'])),
            Actions\DeleteAction::make()
                ->modalDescription('Elimina la corsa con tutte le sue tappe, formazioni, risultati e bonus.'),
        ];
    }
}
