<?php

namespace App\Filament\Pages;

use App\Models\PlayerTeam;
use App\Models\Race;
use App\Models\RaceBonus;
use App\Models\RaceLineup;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\Trade;
use App\Models\User;
use App\Services\LeagueRules;
use App\Services\RegistrationGate;
use App\Services\SettingManager;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeagueManagement extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string $view = 'filament.pages.league-management';

    protected static ?string $navigationLabel = 'Gestione Lega';

    protected static ?string $title = 'Gestione Lega';

    protected static ?int $navigationSort = 100;

    public function getStats(): array
    {
        return [
            'teams' => PlayerTeam::count(),
            'riders_assigned' => Rider::whereNotNull('player_team_id')->count(),
            'riders_free' => Rider::whereNull('player_team_id')->count(),
            'races' => Race::count(),
            'races_completed' => Race::where('status', 'completed')->count(),
            'lineups' => RaceLineup::count(),
            'results' => RaceResult::count(),
            'trades_total' => Trade::count(),
            'trades_pending' => Trade::where('status', 'pending')->count(),
            'trades_accepted' => Trade::where('status', 'accepted')->count(),
            'expiring_contracts' => Rider::whereNotNull('player_team_id')
                ->where('contract_remaining_years', '<=', 1)
                ->count(),
            'expired_contracts' => Rider::whereNotNull('player_team_id')
                ->where('contract_remaining_years', '<=', 0)
                ->count(),
        ];
    }

    public function resetTeamsBudget(): void
    {
        $initialBudget = SettingManager::get('initial_budget');
        PlayerTeam::query()->update(['balance' => $initialBudget]);

        Notification::make()
            ->title('Budget resettato')
            ->body('Tutte le squadre hanno ora ' . $initialBudget . 'M di budget.')
            ->success()
            ->send();
    }

    public function releaseAllRiders(): void
    {
        Rider::query()->update(['player_team_id' => null]);

        Notification::make()
            ->title('Corridori svincolati')
            ->body('Tutti i corridori sono stati svincolati.')
            ->success()
            ->send();
    }

    public function deleteAllTrades(): void
    {
        DB::table('rider_trade')->delete();
        Trade::query()->delete();

        Notification::make()
            ->title('Scambi eliminati')
            ->body('Tutti gli scambi sono stati eliminati.')
            ->success()
            ->send();
    }

    public function deleteAllRaceData(): void
    {
        DB::table('race_lineup_rider')->delete();
        RaceLineup::query()->delete();
        RaceResult::query()->delete();
        RaceBonus::query()->delete();
        Race::query()->update(['status' => 'upcoming', 'credits_distributed_at' => null]);

        Notification::make()
            ->title('Dati gare eliminati')
            ->body('Risultati e formazioni eliminati. Le gare sono state resettate.')
            ->success()
            ->send();
    }

    public function fullReset(): void
    {
        DB::beginTransaction();

        try {
            DB::table('rider_trade')->delete();
            Trade::query()->delete();
            DB::table('race_lineup_rider')->delete();
            RaceLineup::query()->delete();
            RaceResult::query()->delete();
            RaceBonus::query()->delete();
            Race::query()->update(['status' => 'upcoming', 'credits_distributed_at' => null]);
            Rider::query()->update(['player_team_id' => null]);

            $initialBudget = SettingManager::get('initial_budget');
            PlayerTeam::query()->update(['balance' => $initialBudget]);

            DB::commit();

            Notification::make()
                ->title('Reset completato')
                ->body('La lega è stata resettata. Puoi ricominciare!')
                ->success()
                ->send();

        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Errore')
                ->body('Errore durante il reset: ' . $e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function deleteAllTeams(): void
    {
        DB::beginTransaction();

        try {
            DB::table('rider_trade')->delete();
            Trade::query()->delete();
            DB::table('race_lineup_rider')->delete();
            RaceLineup::query()->delete();
            Rider::query()->update(['player_team_id' => null]);
            PlayerTeam::query()->delete();
            Race::query()->update(['status' => 'upcoming', 'credits_distributed_at' => null]);
            RaceResult::query()->delete();
            RaceBonus::query()->delete();

            DB::commit();

            Notification::make()
                ->title('Squadre eliminate')
                ->body('Tutte le squadre sono state eliminate.')
                ->success()
                ->send();

        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Errore')
                ->body('Errore: ' . $e->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * Decrementa di 1 anno tutti i contratti dei corridori sotto contratto.
     * Da usare a fine stagione.
     */
    public function decrementContracts(): void
    {
        $updated = Rider::whereNotNull('player_team_id')
            ->whereNotNull('contract_remaining_years')
            ->where('contract_remaining_years', '>', 0)
            ->decrement('contract_remaining_years');

        Notification::make()
            ->title('Contratti aggiornati')
            ->body("Decrementato 1 anno a {$updated} contratti.")
            ->success()
            ->send();
    }

    /**
     * Svincola automaticamente i corridori con contratto scaduto (0 anni rimanenti).
     */
    public function releaseExpiredContracts(): void
    {
        $expiredRiders = Rider::whereNotNull('player_team_id')
            ->where('contract_remaining_years', '<=', 0)
            ->get();

        $count = $expiredRiders->count();

        if ($count === 0) {
            Notification::make()
                ->title('Nessun contratto scaduto')
                ->body('Non ci sono corridori con contratto scaduto.')
                ->info()
                ->send();
            return;
        }

        foreach ($expiredRiders as $rider) {
            $rider->player_team_id = null;
            $rider->contract_years = null;
            $rider->contract_remaining_years = null;
            $rider->contract_start_date = null;
            $rider->save();
        }

        Notification::make()
            ->title('Contratti scaduti gestiti')
            ->body("{$count} corridori sono stati svincolati per contratto scaduto.")
            ->success()
            ->send();
    }

    /**
     * Applica svalutazione annuale a tutti i corridori.
     * Usa current_value se impostato, altrimenti initial_value.
     */
    public function applyDevaluation(): void
    {
        $devaluationPercentage = (int) SettingManager::get('annual_devaluation_percentage', 20);

        $riders = Rider::all();
        $count = 0;

        foreach ($riders as $rider) {
            // Usa il valore corrente o quello iniziale
            $currentValue = $rider->current_value ?? $rider->initial_value;

            if ($currentValue > 1) {
                $reduction = (int) floor($currentValue * $devaluationPercentage / 100);
                $newValue = max(1, $currentValue - $reduction); // Minimo 1M
                $rider->current_value = $newValue;
                $rider->save();
                $count++;
            }
        }

        Notification::make()
            ->title('Svalutazione applicata')
            ->body("Applicata svalutazione del {$devaluationPercentage}% a {$count} corridori.")
            ->success()
            ->send();
    }

    /**
     * Deduce gli stipendi dal budget delle squadre.
     */
    public function deductSalaries(): void
    {
        $salaryPercentage = (int) SettingManager::get('salary_percentage', 20);
        $minSalary = (int) SettingManager::get('min_salary_amount', 1);

        $teams = PlayerTeam::with('riders')->get();
        $results = [];

        foreach ($teams as $team) {
            $totalSalary = 0;

            foreach ($team->riders as $rider) {
                $salary = max($minSalary, (int) floor($rider->initial_value * $salaryPercentage / 100));
                $totalSalary += $salary;
            }

            $team->balance -= $totalSalary;
            $team->save();

            $results[] = "{$team->name}: -{$totalSalary}M";
        }

        Notification::make()
            ->title('Stipendi detratti')
            ->body("Stipendi ({$salaryPercentage}% del valore) detratti da " . count($teams) . " squadre.")
            ->success()
            ->send();
    }

    /** Codice di invito in modifica nel riquadro "Registrazione" */
    public string $inviteCode = '';

    public function mount(): void
    {
        $this->inviteCode = RegistrationGate::code() ?? '';
    }

    public function saveInviteCode(): void
    {
        $this->inviteCode = trim($this->inviteCode);

        if ($this->inviteCode !== '' && mb_strlen($this->inviteCode) < 6) {
            Notification::make()->title('Codice troppo corto')->body('Usa almeno 6 caratteri, così non si indovina facilmente.')->danger()->send();
            return;
        }

        RegistrationGate::setCode($this->inviteCode);

        Notification::make()
            ->title($this->inviteCode === '' ? 'Registrazione aperta a tutti' : 'Codice di invito salvato')
            ->body($this->inviteCode === '' ? 'Chiunque abbia il link può registrarsi.' : 'Da ora per registrarsi serve il codice. Gli account già creati non cambiano.')
            ->success()
            ->send();
    }

    public function generateInviteCode(): void
    {
        $this->inviteCode = 'CICLO-' . strtoupper(Str::random(6));
        $this->saveInviteCode();
    }

    /** Utenti attivi negli ultimi minuti, i più recenti per primi */
    public function getOnlineUsers()
    {
        return User::with('playerTeam')
            ->where('last_seen_at', '>=', now()->subMinutes(User::ONLINE_MINUTES))
            ->orderByDesc('last_seen_at')
            ->get();
    }

    public function startSeason(): void
    {
        LeagueRules::setPhase(LeagueRules::PHASE_IN_SEASON);

        Notification::make()
            ->title('Stagione ' . LeagueRules::season() . ' iniziata')
            ->body('Gli svincoli ora recuperano la percentuale di stagione in corso.')
            ->success()
            ->send();
    }

    public function setPreSeason(): void
    {
        LeagueRules::setPhase(LeagueRules::PHASE_PRE_SEASON);

        Notification::make()
            ->title('Tornato in pre-stagione')
            ->success()
            ->send();
    }

    /**
     * Esegue tutte le operazioni di fine stagione:
     * 1. Deduce stipendi
     * 2. Applica svalutazione
     * 3. Decrementa contratti
     * 4. Svincola contratti scaduti
     * 5. Reset dati gare
     * 6. Passa alla stagione successiva, in pre-stagione
     */
    public function endSeason(): void
    {
        DB::beginTransaction();

        try {
            $report = [];

            // 1. Deduce stipendi dal budget delle squadre (basati sul valore corrente)
            $salaryPercentage = (int) SettingManager::get('salary_percentage', 20);
            $minSalary = (int) SettingManager::get('min_salary_amount', 1);
            $totalSalariesDeducted = 0;

            $teams = PlayerTeam::with('riders')->get();
            foreach ($teams as $team) {
                $teamSalary = 0;
                foreach ($team->riders as $rider) {
                    $riderValue = $rider->current_value ?? $rider->initial_value;
                    $salary = max($minSalary, (int) floor($riderValue * $salaryPercentage / 100));
                    $teamSalary += $salary;
                }
                $team->balance -= $teamSalary;
                $team->save();
                $totalSalariesDeducted += $teamSalary;
            }
            $report[] = "Stipendi detratti: {$totalSalariesDeducted}M";

            // 2. Applica svalutazione ai corridori (su current_value)
            $devaluationPercentage = (int) SettingManager::get('annual_devaluation_percentage', 20);
            $ridersDevalued = 0;

            $allRiders = Rider::all();
            foreach ($allRiders as $rider) {
                $currentValue = $rider->current_value ?? $rider->initial_value;
                if ($currentValue > 1) {
                    $reduction = (int) floor($currentValue * $devaluationPercentage / 100);
                    $rider->current_value = max(1, $currentValue - $reduction);
                    $rider->save();
                    $ridersDevalued++;
                }
            }
            $report[] = "Svalutazione {$devaluationPercentage}% applicata a {$ridersDevalued} corridori";

            // 3. Decrementa tutti i contratti
            $decremented = Rider::whereNotNull('player_team_id')
                ->whereNotNull('contract_remaining_years')
                ->where('contract_remaining_years', '>', 0)
                ->decrement('contract_remaining_years');
            $report[] = "Contratti decrementati: {$decremented}";

            // 4. Svincola i corridori con contratto scaduto
            $expiredRiders = Rider::whereNotNull('player_team_id')
                ->where('contract_remaining_years', '<=', 0)
                ->get();

            $expiredCount = $expiredRiders->count();

            foreach ($expiredRiders as $rider) {
                $rider->player_team_id = null;
                $rider->contract_years = null;
                $rider->contract_remaining_years = null;
                $rider->contract_start_date = null;
                $rider->save();
            }
            $report[] = "Corridori svincolati per scadenza: {$expiredCount}";

            // 5. Reset dati gare (opzionale - manteniamo lo storico)
            DB::table('race_lineup_rider')->delete();
            RaceLineup::query()->delete();
            Race::query()->update(['status' => 'upcoming', 'credits_distributed_at' => null]);
            $report[] = "Formazioni azzerate, gare resettate";

            // 6. Nuova stagione, in pre-stagione: i conteggi per stagione ripartono da zero
            $newSeason = LeagueRules::advanceSeason();
            $report[] = "Inizia la stagione {$newSeason} (pre-stagione)";

            DB::commit();

            Notification::make()
                ->title('Fine Stagione Completata')
                ->body(implode("\n", $report))
                ->success()
                ->duration(10000)
                ->send();

        } catch (\Exception $e) {
            DB::rollBack();

            Notification::make()
                ->title('Errore')
                ->body('Errore durante fine stagione: ' . $e->getMessage())
                ->danger()
                ->send();
        }
    }
}
