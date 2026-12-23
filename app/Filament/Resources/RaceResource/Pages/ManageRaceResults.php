<?php

namespace App\Filament\Resources\RaceResource\Pages;

use App\Filament\Resources\RaceResource;
use App\Models\Race;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\RaceCreditRule;
use App\Models\RaceBonus;
use App\Models\RaceLineup;
use App\Services\ProCyclingStatsImporter;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Pages\Page;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Notifications\Notification;
use Filament\Actions;
use Illuminate\Support\Facades\DB;
use Livewire\WithFileUploads;
use RuntimeException;

class ManageRaceResults extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;
    use WithFileUploads;

    protected static string $resource = RaceResource::class;

    protected static string $view = 'filament.resources.race-resource.pages.manage-race-results';

    public $csvFile;

    public string $pcsUrl = '';

    public string $pcsText = '';

    /** @var array<int, array{position: int, name: string, rider_id: ?int, rider_name: ?string, credits: int}> */
    public array $preview = [];

    /** Testo incollato per ogni classifica bonus (corse a tappe) */
    public array $bonusTexts = [];

    /** @var array<int, array{classification: string, position: int, name: string, rider_id: ?int, rider_name: ?string, credits: int}> */
    public array $bonusPreview = [];

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->pcsUrl = $this->record->pcsResultsUrl() ?? '';
    }

    public function getTitle(): string
    {
        return "Risultati: {$this->record->name}";
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(RaceResult::query()->where('race_id', $this->record->id))
            ->columns([
                Tables\Columns\TextColumn::make('position')
                    ->label('Pos.')
                    ->sortable(),
                Tables\Columns\TextColumn::make('rider.name')
                    ->label('Corridore')
                    ->searchable(),
                Tables\Columns\TextColumn::make('rider.category.name')
                    ->label('Categoria'),
                Tables\Columns\TextColumn::make('credits_earned')
                    ->label('Crediti')
                    ->suffix('M'),
            ])
            ->defaultSort('position')
            ->actions([
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ])
            ->headerActions([
                Tables\Actions\Action::make('addResult')
                    ->label('Aggiungi Risultato')
                    ->form([
                        Forms\Components\Select::make('rider_id')
                            ->label('Corridore')
                            ->options(Rider::pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        Forms\Components\TextInput::make('position')
                            ->label('Posizione')
                            ->numeric()
                            ->required()
                            ->minValue(1),
                        Forms\Components\TextInput::make('credits_earned')
                            ->label('Crediti')
                            ->numeric()
                            ->required()
                            ->default(0),
                    ])
                    ->action(function (array $data): void {
                        RaceResult::updateOrCreate(
                            [
                                'race_id' => $this->record->id,
                                'rider_id' => $data['rider_id'],
                            ],
                            [
                                'position' => $data['position'],
                                'credits_earned' => $data['credits_earned'],
                            ]
                        );

                        Notification::make()
                            ->title('Risultato aggiunto')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public function importCsv(): void
    {
        $this->validate([
            'csvFile' => 'required|file',
        ]);

        try {
            $path = $this->csvFile->getRealPath();

            if (!$path || !file_exists($path)) {
                Notification::make()
                    ->title('Errore')
                    ->body('Impossibile leggere il file caricato.')
                    ->danger()
                    ->send();
                return;
            }

            $content = file_get_contents($path);

            // Rileva il delimitatore (virgola o punto e virgola)
            $delimiter = (substr_count($content, ';') > substr_count($content, ',')) ? ';' : ',';

            $handle = fopen($path, 'r');
            if (!$handle) {
                Notification::make()
                    ->title('Errore')
                    ->body('Impossibile aprire il file.')
                    ->danger()
                    ->send();
                return;
            }

            // Salta l'header
            fgetcsv($handle, 0, $delimiter);

            $imported = 0;
            $errors = [];

            DB::beginTransaction();

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                // Formato atteso: nome_corridore, posizione, crediti
                if (count($row) < 3) continue;

                // Salta righe vuote
                if (empty(trim($row[0]))) continue;

                $riderName = trim($row[0]);
                $position = (int) trim($row[1]);
                $credits = (int) trim($row[2]);

                // Cerca corridore per nome esatto o parziale
                $rider = Rider::where('name', $riderName)->first();
                if (!$rider) {
                    $rider = Rider::where('name', 'like', "%{$riderName}%")->first();
                }

                if (!$rider) {
                    $errors[] = "Corridore non trovato: {$riderName}";
                    continue;
                }

                RaceResult::updateOrCreate(
                    [
                        'race_id' => $this->record->id,
                        'rider_id' => $rider->id,
                    ],
                    [
                        'position' => $position,
                        'credits_earned' => $credits,
                    ]
                );

                $imported++;
            }

            fclose($handle);

            DB::commit();

            $message = "Importati {$imported} risultati.";
            if (!empty($errors)) {
                $message .= " Errori: " . implode(', ', array_slice($errors, 0, 5));
            }

            Notification::make()
                ->title('Import completato')
                ->body($message)
                ->success()
                ->send();

            $this->csvFile = null;

        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Errore import')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function loadFromUrl(ProCyclingStatsImporter $importer): void
    {
        $this->validate(['pcsUrl' => 'required|url']);

        try {
            $this->buildPreview($importer, $importer->parseHtml($importer->fetch($this->pcsUrl)));
        } catch (RuntimeException $e) {
            Notification::make()->title('Import non riuscito')->body($e->getMessage())->danger()->send();
        }
    }

    public function loadFromText(ProCyclingStatsImporter $importer): void
    {
        $this->validate(['pcsText' => 'required|string']);

        $this->buildPreview($importer, $importer->parseText($this->pcsText));
    }

    private function buildPreview(ProCyclingStatsImporter $importer, array $rows): void
    {
        if (empty($rows)) {
            $this->preview = [];
            Notification::make()
                ->title('Nessun risultato trovato')
                ->body('Controlla che sia la pagina risultati di una gara conclusa.')
                ->warning()
                ->send();
            return;
        }

        $this->preview = array_map(fn (array $row) => $row + [
            'credits' => $this->record->creditsForPosition($row['position']),
        ], $importer->matchRiders($rows));
    }

    public function confirmImport(): void
    {
        $matched = array_filter($this->preview, fn ($row) => $row['rider_id'] !== null);

        if (empty($matched)) {
            Notification::make()->title('Nessun corridore della lega da importare')->warning()->send();
            return;
        }

        DB::transaction(function () use ($matched) {
            foreach ($matched as $row) {
                RaceResult::updateOrCreate(
                    ['race_id' => $this->record->id, 'rider_id' => $row['rider_id']],
                    ['position' => $row['position'], 'credits_earned' => $row['credits']]
                );
            }
        });

        $skipped = count($this->preview) - count($matched);

        Notification::make()
            ->title('Import completato')
            ->body(count($matched) . " risultati importati. {$skipped} corridori non presenti nella lega sono stati ignorati.")
            ->success()
            ->send();

        $this->cancelPreview();
    }

    public function cancelPreview(): void
    {
        $this->preview = [];
        $this->pcsUrl = $this->record->pcsResultsUrl() ?? '';
        $this->pcsText = '';
    }

    /**
     * Bonus classifica: legge da ProCyclingStats ogni classifica premiata
     * (leader dopo la tappa, oppure podio nelle classifiche finali).
     */
    public function loadBonusesFromPcs(ProCyclingStatsImporter $importer): void
    {
        $stageRace = $this->record->stageRace;
        if (!$stageRace?->pcs_slug) {
            Notification::make()
                ->title('Manca il percorso ProCyclingStats')
                ->body('Impostalo nella corsa a tappe, oppure usa "Incolla testo".')
                ->warning()
                ->send();
            return;
        }

        $rowsByClassification = [];
        $failed = [];

        foreach ($this->record->bonusClassifications() as $classification => $limit) {
            $url = $stageRace->pcsUrl($this->record->stage_number, $classification);

            try {
                $rowsByClassification[$classification] = $importer->parseHtml($importer->fetch($url));
            } catch (RuntimeException $e) {
                $failed[] = RaceBonus::CLASSIFICATIONS[$classification] . ': ' . $e->getMessage();
            }
        }

        $this->buildBonusPreview($importer, $rowsByClassification);

        if ($failed) {
            Notification::make()
                ->title('Alcune classifiche non sono state lette')
                ->body(implode("\n", $failed) . "\nPer queste usa \"Incolla testo\".")
                ->warning()
                ->persistent()
                ->send();
        }
    }

    public function loadBonusesFromText(ProCyclingStatsImporter $importer): void
    {
        $rowsByClassification = [];

        foreach (array_keys($this->record->bonusClassifications()) as $classification) {
            $text = trim($this->bonusTexts[$classification] ?? '');
            if ($text !== '') {
                $rowsByClassification[$classification] = $importer->parseText($text);
            }
        }

        $this->buildBonusPreview($importer, $rowsByClassification);
    }

    /**
     * @param  array<string, array<int, array{position: int, name: string}>>  $rowsByClassification
     */
    private function buildBonusPreview(ProCyclingStatsImporter $importer, array $rowsByClassification): void
    {
        $limits = $this->record->bonusClassifications();
        $preview = [];

        foreach ($rowsByClassification as $classification => $rows) {
            $top = array_values(array_filter($rows, fn ($row) => $row['position'] <= $limits[$classification]));

            foreach ($importer->matchRiders($top) as $row) {
                $preview[] = $row + [
                    'classification' => $classification,
                    'credits' => $this->record->bonusCreditsFor($classification, $row['position']),
                ];
            }
        }

        $this->bonusPreview = $preview;

        if (empty($preview)) {
            Notification::make()
                ->title('Nessuna classifica trovata')
                ->body('Controlla i link o il testo incollato.')
                ->warning()
                ->send();
        }
    }

    public function confirmBonuses(): void
    {
        $classifications = array_unique(array_column($this->bonusPreview, 'classification'));
        $matched = array_filter($this->bonusPreview, fn ($row) => $row['rider_id'] !== null);

        // Sostituisce i bonus delle classifiche presenti nell'anteprima, anche se nessun corridore è della lega
        DB::transaction(function () use ($classifications, $matched) {
            $this->record->bonuses()->whereIn('classification', $classifications)->delete();

            foreach ($matched as $row) {
                $this->record->bonuses()->create([
                    'rider_id' => $row['rider_id'],
                    'classification' => $row['classification'],
                    'position' => $row['position'],
                    'credits' => $row['credits'],
                ]);
            }
        });

        Notification::make()
            ->title('Classifiche salvate')
            ->body(count($matched) . ' bonus assegnati a corridori della lega.')
            ->success()
            ->send();

        $this->cancelBonuses();
    }

    public function cancelBonuses(): void
    {
        $this->bonusPreview = [];
        $this->bonusTexts = [];
    }

    public function distributeCredits(): void
    {
        if (!$this->record->results()->exists()) {
            Notification::make()
                ->title('Nessun risultato')
                ->body('Inserisci prima i risultati della gara.')
                ->warning()
                ->send();
            return;
        }

        DB::beginTransaction();

        try {
            // Il lock impedisce che due clic ravvicinati distribuiscano i crediti due volte
            $race = Race::lockForUpdate()->findOrFail($this->record->id);

            if ($race->credits_distributed_at !== null) {
                DB::rollBack();
                $this->record->refresh();

                Notification::make()
                    ->title('Crediti già distribuiti')
                    ->body('I crediti di questa gara sono stati distribuiti il ' . $race->credits_distributed_at->format('d/m/Y H:i') . '.')
                    ->warning()
                    ->send();
                return;
            }

            $lineups = $race->lineups()->with(['playerTeam', 'riders'])->get();
            $creditsDistributed = 0;

            foreach ($lineups as $lineup) {
                $teamCredits = $lineup->calculateCreditsEarned();

                if ($teamCredits > 0) {
                    $lineup->playerTeam->addCredits($teamCredits);
                    $creditsDistributed += $teamCredits;
                }
            }

            $race->status = 'completed';
            $race->credits_distributed_at = now();
            $race->save();

            DB::commit();

            $this->record->refresh();

            Notification::make()
                ->title('Crediti distribuiti')
                ->body("Distribuiti {$creditsDistributed}M a " . count($lineups) . " squadre.")
                ->success()
                ->send();

        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Errore distribuzione')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('distributeCredits')
                ->label(fn () => $this->record->credits_distributed_at ? 'Crediti già distribuiti' : 'Distribuisci Crediti')
                ->disabled(fn () => $this->record->credits_distributed_at !== null)
                ->icon('heroicon-o-currency-euro')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Distribuisci Crediti')
                ->modalDescription('Questa azione calcolerà i crediti guadagnati da ogni squadra in base alla formazione schierata e li aggiungerà al loro budget. La gara verrà segnata come completata.')
                ->action(fn () => $this->distributeCredits()),
        ];
    }
}
