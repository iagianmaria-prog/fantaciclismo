<?php

namespace App\Filament\Resources\RaceCreditRuleResource\Pages;

use App\Filament\Resources\RaceCreditRuleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRaceCreditRule extends CreateRecord
{
    protected static string $resource = RaceCreditRuleResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
