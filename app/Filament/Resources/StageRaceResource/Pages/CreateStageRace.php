<?php

namespace App\Filament\Resources\StageRaceResource\Pages;

use App\Filament\Resources\StageRaceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStageRace extends CreateRecord
{
    protected static string $resource = StageRaceResource::class;

    // Dopo la creazione si resta nella pagina di modifica, dove c'è "Genera tappe"
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
