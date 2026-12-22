<?php

namespace App\Filament\Resources\RaceCreditRuleResource\Pages;

use App\Filament\Resources\RaceCreditRuleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRaceCreditRule extends EditRecord
{
    protected static string $resource = RaceCreditRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
