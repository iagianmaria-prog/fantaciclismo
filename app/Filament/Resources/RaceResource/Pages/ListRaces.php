<?php

namespace App\Filament\Resources\RaceResource\Pages;

use App\Filament\Resources\RaceResource;
use App\Services\RaceCalendarImporter;
use Filament\Actions;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRaces extends ListRecords
{
    protected static string $resource = RaceResource::class;

    /** Righe lette dal CSV del calendario, in attesa di conferma */
    public array $calendarPreview = [];

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            Actions\Action::make('importRaces')
                ->label('Importa gare da CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalDescription('Colonne: Nome;Data;Tipo;Importanza;Corridori;Scadenza. Obbligatorie solo Nome, Data e Tipo. Prima di creare le gare vedrai un\'anteprima.')
                ->modalSubmitActionLabel('Carica anteprima')
                ->form([
                    FileUpload::make('csv_file')
                        ->label('File CSV del calendario')
                        ->required()
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])
                        ->storeFiles(false),
                ])
                ->action(function (array $data, RaceCalendarImporter $importer, Actions\Action $action): void {
                    $file = is_array($data['csv_file']) ? reset($data['csv_file']) : $data['csv_file'];
                    $result = $importer->parse(file_get_contents($file->getRealPath()));

                    if ($result['error']) {
                        Notification::make()->title('File non valido')->body($result['error'])->danger()->send();
                        $action->halt();
                    }

                    $this->calendarPreview = $result['rows'];
                    $this->replaceMountedAction('confirmImportRaces');
                }),
        ];
    }

    public function confirmImportRacesAction(): Actions\Action
    {
        return Actions\Action::make('confirmImportRaces')
            ->modalHeading('Anteprima calendario')
            ->modalWidth('5xl')
            ->modalContent(fn () => view('filament.resources.race-resource.pages.calendar-import-preview', [
                'rows' => $this->calendarPreview,
            ]))
            ->modalSubmitActionLabel(fn () => 'Crea ' . $this->importableCount() . ' gare')
            ->modalSubmitAction(fn (Actions\StaticAction $action) => $action->disabled($this->importableCount() === 0))
            ->action(function (RaceCalendarImporter $importer): void {
                $created = $importer->create($this->calendarPreview);
                $this->calendarPreview = [];

                Notification::make()
                    ->title('Calendario importato')
                    ->body("{$created} gare create con stato \"In arrivo\". Apri le formazioni quando vuoi, anche più gare insieme dall'elenco.")
                    ->success()
                    ->send();
            });
    }

    private function importableCount(): int
    {
        return count(array_filter($this->calendarPreview, fn ($row) => empty($row['errors']) && !$row['skipped']));
    }
}
