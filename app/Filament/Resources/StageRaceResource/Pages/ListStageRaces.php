<?php

namespace App\Filament\Resources\StageRaceResource\Pages;

use App\Filament\Resources\StageRaceResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListStageRaces extends ListRecords
{
    protected static string $resource = StageRaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
