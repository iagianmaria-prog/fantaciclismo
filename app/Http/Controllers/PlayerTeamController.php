<?php

namespace App\Http\Controllers;

use App\Models\PlayerTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\Rider;
use App\Services\SettingManager;
use App\Models\Trade;
use App\Models\Auction;
use App\Models\Race;
use App\Models\RaceBonus;
use App\Models\RaceLineup;
use App\Models\RaceResult;
use App\Models\RiderCategory;
use App\Models\RosterMove;
use App\Services\LeagueRules;
use Exception;

class PlayerTeamController extends Controller
{
    /**
     * Mostra la pagina per creare una nuova squadra.
     */
    public function create()
    {
        return view('player-team.create');
    }

    /**
     * Salva la nuova squadra nel database.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:player_teams'],
        ]);

        $initialBudget = SettingManager::get('initial_budget');

        PlayerTeam::create([
            'user_id' => Auth::id(),
            'name' => $request->name,
            'balance' => $initialBudget,
        ]);

        return redirect()->route('dashboard');
    }

    /**
     * Mostra la pagina dell'asta con i corridori disponibili.
     */
    public function showAuction()
    {
        $riders = Rider::whereNull('player_team_id')->with('category')->get();
        $activeAuction = Auction::active();

        // Determina durata contratto in base al tipo di asta
        $contractDuration = 0;
        if ($activeAuction) {
            if ($activeAuction->type === 'repair') {
                $contractDuration = (int) SettingManager::get('contract_duration_repair', 1);
            } else {
                $contractDuration = (int) SettingManager::get('contract_duration_initial', 2);
            }
        }

        // Riepilogo delle regole per la squadra: rosa, posti per categoria, acquisti in riparazione
        $team = Auth::user()->playerTeam;
        $limits = null;
        if ($team) {
            $countsByCategory = $team->riders()->selectRaw('rider_category_id, count(*) as total')
                ->groupBy('rider_category_id')->pluck('total', 'rider_category_id');
            $maxSignings = LeagueRules::limit('max_new_signings_from_free_agents');

            $limits = [
                'roster' => $countsByCategory->sum(),
                'team_size' => LeagueRules::limit('team_size'),
                'categories' => RiderCategory::orderBy('name')->get()->map(fn ($category) => [
                    'name' => $category->name,
                    'count' => (int) ($countsByCategory[$category->id] ?? 0),
                    'max' => LeagueRules::categoryLimit($category),
                ]),
                'repair_left' => $activeAuction?->type === 'repair' && $maxSignings !== null
                    ? max(0, $maxSignings - LeagueRules::repairSigningsThisSeason($team))
                    : null,
            ];
        }

        return view('auction.show', [
            'riders' => $riders,
            'activeAuction' => $activeAuction,
            'contractDuration' => $contractDuration,
            'limits' => $limits,
        ]);
    }

    /**
     * Logica per acquistare un corridore.
     */
    public function buyRider(Rider $rider)
    {
        $authTeam = Auth::user()->playerTeam;
        if (!$authTeam) {
            return redirect()->route('player-team.create')->with('error', 'Devi prima creare una squadra.');
        }

        $activeAuction = Auction::active();
        if (!$activeAuction) {
            return back()->with('error', 'Nessuna asta aperta: puoi acquistare corridori solo durante un\'asta.');
        }

        DB::beginTransaction();
        try {
            // Lock pessimistico: impedisce a due richieste parallele di acquistare lo stesso corridore
            $rider = Rider::lockForUpdate()->findOrFail($rider->id);
            $team = PlayerTeam::lockForUpdate()->findOrFail($authTeam->id);

            if ($rider->player_team_id !== null) {
                DB::rollBack();
                return back()->with('error', 'Questo corridore è già stato acquistato!');
            }

            if ($reason = LeagueRules::purchaseBlockReason($team, $rider, $activeAuction)) {
                DB::rollBack();
                return back()->with('error', $reason);
            }

            // Usa il valore corrente (se impostato) o il valore base, più l'eventuale multa per riacquisto
            $purchasePrice = $rider->current_value ?? $rider->initial_value;
            $penalty = LeagueRules::rebuyPenalty($team, $rider);
            $totalCost = $purchasePrice + $penalty;

            if ($team->balance < $totalCost) {
                DB::rollBack();
                $penaltyNote = $penalty ? " (prezzo {$purchasePrice}M + multa riacquisto {$penalty}M)" : '';
                return back()->with('error', "Budget non sufficiente! Costo: {$totalCost}M{$penaltyNote}, Budget: {$team->balance}M");
            }

            $team->balance -= $totalCost;
            $team->save();

            $auctionType = $activeAuction->type;

            if ($auctionType === 'repair') {
                $contractYears = (int) SettingManager::get('contract_duration_repair', 1);
            } else {
                $contractYears = (int) SettingManager::get('contract_duration_initial', 2);
            }

            $rider->player_team_id = $team->id;
            $rider->purchase_price = $purchasePrice;
            $rider->contract_years = $contractYears;
            $rider->contract_remaining_years = $contractYears;
            $rider->contract_start_date = now();
            $rider->save();

            RosterMove::create([
                'player_team_id' => $team->id,
                'rider_id' => $rider->id,
                'type' => $auctionType === 'repair' ? RosterMove::PURCHASE_REPAIR : RosterMove::PURCHASE_INITIAL,
                'season' => LeagueRules::season(),
                'amount' => $totalCost,
            ]);

            DB::commit();

            $auctionLabel = $auctionType === 'repair' ? 'Asta Riparazione' : 'Asta Iniziale';
            $penaltyNote = $penalty ? " Multa per riacquisto: {$penalty}M." : '';
            return back()->with('status', "Corridore {$rider->name} acquistato con successo! ({$auctionLabel} - Contratto di {$contractYears} anni){$penaltyNote}");
        } catch (Exception $e) {
            DB::rollBack();
            return back()->with('error', "Si è verificato un errore imprevisto durante l'acquisto. Riprova.");
        }
    }

    /**
     * Logica per svincolare un corridore.
     */
    public function releaseRider(Rider $rider)
    {
        $authTeam = Auth::user()->playerTeam;
        if (!$authTeam) {
            return redirect()->route('player-team.create')->with('error', 'Devi prima creare una squadra.');
        }

        DB::beginTransaction();
        try {
            // Lock pessimistico: impedisce il doppio svincolo (e doppio recupero crediti)
            $rider = Rider::lockForUpdate()->findOrFail($rider->id);
            $team = PlayerTeam::lockForUpdate()->findOrFail($authTeam->id);

            if ($rider->player_team_id !== $team->id) {
                DB::rollBack();
                return back()->with('error', 'Non puoi svincolare un corridore che non ti appartiene.');
            }

            $recoveryPercentage = LeagueRules::releaseRecoveryPercentage();
            $recoveredValue = (int) floor(($rider->initial_value * $recoveryPercentage) / 100);

            $team->balance += $recoveredValue;
            $team->save();
            $rider->player_team_id = null;
            $rider->save();

            RosterMove::create([
                'player_team_id' => $team->id,
                'rider_id' => $rider->id,
                'type' => RosterMove::RELEASE,
                'season' => LeagueRules::season(),
                'amount' => $recoveredValue,
            ]);

            DB::commit();
            return back()->with('status', "Corridore {$rider->name} svincolato! Hai recuperato {$recoveredValue} fantamilioni.");
        } catch (Exception $e) {
            DB::rollBack();
            return back()->with('error', "Si è verificato un errore durante lo svincolo.");
        }
    }

    /**
     * Mostra la pagina del mercato scambi.
     */
    public function showMarket()
    {
        $myTeam = Auth::user()->playerTeam;
        if (!$myTeam) {
            return redirect()->route('player-team.create')->with('error', 'Devi prima creare una squadra per accedere al mercato.');
        }
        
        $myTeamId = $myTeam->id;

        $receivedTrades = Trade::where('receiving_team_id', $myTeamId)
                               ->where('status', 'pending')
                               ->with(['offeringTeam', 'offeredRiders', 'requestedRiders'])
                               ->get();

        $proposedTrades = Trade::where('offering_team_id', $myTeamId)
                               ->where('status', 'pending')
                               ->with(['receivingTeam', 'offeredRiders', 'requestedRiders'])
                               ->get();
        
        $otherTeams = PlayerTeam::where('id', '!=', $myTeamId)->get();

        return view('market.index', [
            'myTeam' => $myTeam,
            'receivedTrades' => $receivedTrades,
            'proposedTrades' => $proposedTrades,
            'otherTeams' => $otherTeams,
        ]);
    }

    /**
     * Accetta una proposta di scambio.
     */
    public function acceptTrade(Trade $trade)
    {
        $authTeam = Auth::user()->playerTeam;
        if (!$authTeam) {
            return redirect()->route('player-team.create')->with('error', 'Devi prima creare una squadra.');
        }

        if ($trade->receiving_team_id !== $authTeam->id) {
            return back()->with('error', 'Non puoi accettare uno scambio non indirizzato a te.');
        }

        DB::beginTransaction();
        try {
            // Lock pessimistico su trade e squadre: impedisce doppia accettazione
            // e modifiche concorrenti ai budget
            $trade = Trade::lockForUpdate()->findOrFail($trade->id);
            $receivingTeam = PlayerTeam::lockForUpdate()->findOrFail($trade->receiving_team_id);
            $offeringTeam = PlayerTeam::lockForUpdate()->findOrFail($trade->offering_team_id);

            if ($trade->status !== 'pending') {
                DB::rollBack();
                return back()->with('error', 'Questo scambio non è più disponibile.');
            }

            // Lock sui corridori coinvolti: impedisce che vengano venduti/scambiati
            // mentre questo scambio viene accettato
            $offeredRiders = $trade->riders()->wherePivot('direction', 'offering')->lockForUpdate()->get();
            foreach ($offeredRiders as $rider) {
                if ($rider->player_team_id !== $trade->offering_team_id) {
                    DB::rollBack();
                    return back()->with('error', "Il corridore {$rider->name} non è più disponibile per lo scambio.");
                }
            }

            $requestedRiders = $trade->riders()->wherePivot('direction', 'receiving')->lockForUpdate()->get();
            foreach ($requestedRiders as $rider) {
                if ($rider->player_team_id !== $trade->receiving_team_id) {
                    DB::rollBack();
                    return back()->with('error', "Il corridore {$rider->name} non è più nel tuo roster.");
                }
            }

            // Regole di lega: numero di scambi per stagione e dimensione massima della rosa
            $reason = LeagueRules::tradeBlockReason($receivingTeam, $offeredRiders->count(), $requestedRiders->count(), 'La tua squadra')
                ?? LeagueRules::tradeBlockReason($offeringTeam, $requestedRiders->count(), $offeredRiders->count(), 'La squadra proponente');
            if ($reason) {
                DB::rollBack();
                return back()->with('error', $reason);
            }

            // Validazione limiti categoria per SQUADRA CHE ACCETTA (receiving)
            // Calcola il bilancio netto per ogni categoria
            $categoryChangesReceiving = [];
            foreach ($offeredRiders as $rider) {
                $catId = $rider->rider_category_id;
                $categoryChangesReceiving[$catId] = ($categoryChangesReceiving[$catId] ?? 0) + 1;
            }
            foreach ($requestedRiders as $rider) {
                $catId = $rider->rider_category_id;
                $categoryChangesReceiving[$catId] = ($categoryChangesReceiving[$catId] ?? 0) - 1;
            }

            foreach ($categoryChangesReceiving as $categoryId => $netChange) {
                if ($netChange > 0) {
                    $rider = $offeredRiders->firstWhere('rider_category_id', $categoryId);
                    $maxForCategory = LeagueRules::categoryLimit($rider->category);

                    if ($maxForCategory !== null) {
                        $currentCount = $receivingTeam->riders()
                            ->where('rider_category_id', $categoryId)
                            ->count();

                        if (($currentCount + $netChange) > $maxForCategory) {
                            DB::rollBack();
                            return back()->with('error', "Accettando supereresti il limite massimo ({$maxForCategory}) per la categoria {$rider->category->name}! Avresti " . ($currentCount + $netChange) . " corridori.");
                        }
                    }
                }
            }

            // Validazione limiti categoria per SQUADRA CHE PROPONE (offering)
            $categoryChangesOffering = [];
            foreach ($requestedRiders as $rider) {
                $catId = $rider->rider_category_id;
                $categoryChangesOffering[$catId] = ($categoryChangesOffering[$catId] ?? 0) + 1;
            }
            foreach ($offeredRiders as $rider) {
                $catId = $rider->rider_category_id;
                $categoryChangesOffering[$catId] = ($categoryChangesOffering[$catId] ?? 0) - 1;
            }

            foreach ($categoryChangesOffering as $categoryId => $netChange) {
                if ($netChange > 0) {
                    $rider = $requestedRiders->firstWhere('rider_category_id', $categoryId);
                    $maxForCategory = LeagueRules::categoryLimit($rider->category);

                    if ($maxForCategory !== null) {
                        $currentCount = $offeringTeam->riders()
                            ->where('rider_category_id', $categoryId)
                            ->count();

                        if (($currentCount + $netChange) > $maxForCategory) {
                            DB::rollBack();
                            return back()->with('error', "Lo scambio farebbe superare alla squadra proponente il limite massimo ({$maxForCategory}) per la categoria {$rider->category->name}!");
                        }
                    }
                }
            }

            foreach ($offeredRiders as $rider) {
                $rider->player_team_id = $trade->receiving_team_id;
                $rider->save();
            }

            foreach ($requestedRiders as $rider) {
                $rider->player_team_id = $trade->offering_team_id;
                $rider->save();
            }

            if ($trade->money_adjustment != 0) {
                // money_adjustment > 0: chi propone RICEVE, chi accetta PAGA
                // money_adjustment < 0: chi propone PAGA, chi accetta RICEVE

                if ($trade->money_adjustment > 0) {
                    // Chi accetta deve pagare - verifico che abbia budget sufficiente
                    if ($receivingTeam->balance < $trade->money_adjustment) {
                        throw new Exception('Budget insufficiente per completare lo scambio. Devi pagare ' . $trade->money_adjustment . 'M ma hai solo ' . $receivingTeam->balance . 'M.');
                    }
                } else {
                    // Chi propone deve pagare - verifico che abbia budget sufficiente
                    $amountToPay = abs($trade->money_adjustment);
                    if ($offeringTeam->balance < $amountToPay) {
                        throw new Exception('La squadra proponente non ha più budget sufficiente per completare lo scambio.');
                    }
                }

                $offeringTeam->balance += $trade->money_adjustment;
                $receivingTeam->balance -= $trade->money_adjustment;

                $offeringTeam->save();
                $receivingTeam->save();
            }

            $trade->status = 'accepted';
            $trade->season = LeagueRules::season();
            $trade->save();

            DB::commit();
            return back()->with('status', 'Scambio accettato con successo!');
            
        } catch (Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Errore durante l\'accettazione dello scambio: ' . $e->getMessage());
        }
    }

    /**
     * Rifiuta una proposta di scambio.
     */
    public function rejectTrade(Request $request, Trade $trade)
    {
        try {
            $receivingTeam = Auth::user()->playerTeam;

            if ($trade->receiving_team_id !== $receivingTeam->id) {
                return back()->with('error', 'Non puoi rifiutare uno scambio non indirizzato a te.');
            }

            if ($trade->status !== 'pending') {
                return back()->with('error', 'Questo scambio è già stato processato.');
            }

            $trade->status = 'rejected';
            $trade->rejection_reason = $request->input('rejection_reason');
            $trade->save();

            return back()->with('status', 'Scambio rifiutato.');

        } catch (Exception $e) {
            return back()->with('error', 'Errore durante il rifiuto: ' . $e->getMessage());
        }
    }

    /**
     * Cancella una proposta di scambio inviata.
     */
    public function cancelTrade(Trade $trade)
    {
        try {
            $offeringTeam = Auth::user()->playerTeam;

            if ($trade->offering_team_id !== $offeringTeam->id) {
                return back()->with('error', 'Non puoi cancellare uno scambio che non hai proposto.');
            }

            if ($trade->status !== 'pending') {
                return back()->with('error', 'Questo scambio non può più essere cancellato.');
            }

            $trade->status = 'cancelled';
            $trade->save();

            return back()->with('status', 'Proposta di scambio cancellata.');
            
        } catch (Exception $e) {
            return back()->with('error', 'Errore durante la cancellazione: ' . $e->getMessage());
        }
    }

    /**
     * Mostra lo storico di tutti gli scambi della squadra
     */
    public function showHistory()
    {
        $myTeam = Auth::user()->playerTeam;
        
        $trades = Trade::where(function($query) use ($myTeam) {
                $query->where('offering_team_id', $myTeam->id)
                      ->orWhere('receiving_team_id', $myTeam->id);
            })
            ->where('status', '!=', 'pending')
            ->with(['offeringTeam', 'receivingTeam'])
            ->orderBy('updated_at', 'desc')
            ->get();

        return view('market.history', [
            'trades' => $trades,
            'myTeam' => $myTeam,
        ]);
    }

    /**
     * Mostra le statistiche complete della squadra
     */
    public function showStatistics()
    {
        $myTeam = Auth::user()->playerTeam;
        
        $riders = $myTeam->riders()->with('category')->get();
        $totalRiders = $riders->count();
        $totalValue = $riders->sum('initial_value');
        $averageValue = $totalRiders > 0 ? round($totalValue / $totalRiders, 2) : 0;
        
        $ridersByCategory = $riders->groupBy('category.name')->map(function($group) {
            return [
                'count' => $group->count(),
                'total_value' => $group->sum('initial_value'),
            ];
        });
        
        $allTrades = Trade::where(function($query) use ($myTeam) {
                $query->where('offering_team_id', $myTeam->id)
                      ->orWhere('receiving_team_id', $myTeam->id);
            })
            ->get();
        
        $tradesAccepted = $allTrades->where('status', 'accepted')->count();
        $tradesRejected = $allTrades->where('status', 'rejected')->count();
        $tradesCancelled = $allTrades->where('status', 'cancelled')->count();
        $tradesPending = $allTrades->where('status', 'pending')->count();
        
        $creditsReceived = Trade::where('offering_team_id', $myTeam->id)
            ->where('status', 'accepted')
            ->sum('money_adjustment');
        
        $creditsPaid = Trade::where('receiving_team_id', $myTeam->id)
            ->where('status', 'accepted')
            ->sum('money_adjustment');
        
        $creditsBalance = $creditsReceived - $creditsPaid;
        
        $initialBudget = SettingManager::get('initial_budget');
        $currentBudget = $myTeam->balance;
        $totalSpent = $initialBudget - $currentBudget + $creditsBalance;
        
        $allTeams = PlayerTeam::with('riders')->get()->map(function($team) {
            return [
                'id' => $team->id,
                'name' => $team->name,
                'total_value' => $team->riders->sum('initial_value'),
                'riders_count' => $team->riders->count(),
                'balance' => $team->balance,
            ];
        })->sortByDesc('total_value')->values();
        
        $myPosition = $allTeams->search(function($team) use ($myTeam) {
            return $team['id'] === $myTeam->id;
        }) + 1;
        
        return view('statistics.index', [
            'myTeam' => $myTeam,
            'totalRiders' => $totalRiders,
            'totalValue' => $totalValue,
            'averageValue' => $averageValue,
            'ridersByCategory' => $ridersByCategory,
            'tradesAccepted' => $tradesAccepted,
            'tradesRejected' => $tradesRejected,
            'tradesCancelled' => $tradesCancelled,
            'tradesPending' => $tradesPending,
            'creditsReceived' => $creditsReceived,
            'creditsPaid' => $creditsPaid,
            'creditsBalance' => $creditsBalance,
            'initialBudget' => $initialBudget,
            'currentBudget' => $currentBudget,
            'totalSpent' => $totalSpent,
            'allTeams' => $allTeams,
            'myPosition' => $myPosition,
        ]);
    }

    /**
     * Mostra la classifica generale delle squadre
     */
    public function showLeaderboard()
    {
        $myTeam = Auth::user()->playerTeam;

        // Tutte le formazioni delle gare completate, raggruppate per squadra
        $lineups = RaceLineup::with('race')
            ->whereHas('race', fn ($q) => $q->where('status', 'completed'))
            ->get()
            ->groupBy('player_team_id');

        // Crediti per formazione calcolati con un'unica query aggregata
        $creditsByLineup = DB::table('race_lineup_rider')
            ->join('race_lineups', 'race_lineups.id', '=', 'race_lineup_rider.race_lineup_id')
            ->join('race_results', function ($join) {
                $join->on('race_results.race_id', '=', 'race_lineups.race_id')
                     ->on('race_results.rider_id', '=', 'race_lineup_rider.rider_id');
            })
            ->groupBy('race_lineup_rider.race_lineup_id')
            ->select('race_lineup_rider.race_lineup_id', DB::raw('SUM(race_results.credits_earned) as credits'))
            ->pluck('credits', 'race_lineup_id');

        // Bonus classifica delle corse a tappe, con la stessa aggregazione
        $bonusesByLineup = DB::table('race_lineup_rider')
            ->join('race_lineups', 'race_lineups.id', '=', 'race_lineup_rider.race_lineup_id')
            ->join('race_bonuses', function ($join) {
                $join->on('race_bonuses.race_id', '=', 'race_lineups.race_id')
                     ->on('race_bonuses.rider_id', '=', 'race_lineup_rider.rider_id');
            })
            ->groupBy('race_lineup_rider.race_lineup_id')
            ->select('race_lineup_rider.race_lineup_id', DB::raw('SUM(race_bonuses.credits) as credits'))
            ->pluck('credits', 'race_lineup_id');

        $teams = PlayerTeam::with('user')->withCount('riders')->get()
            ->map(function ($team) use ($lineups, $creditsByLineup, $bonusesByLineup) {
                $teamLineups = $lineups->get($team->id, collect());

                $raceDetails = [];
                $totalCredits = 0;
                foreach ($teamLineups as $lineup) {
                    $raceCredits = (int) ($creditsByLineup[$lineup->id] ?? 0)
                        + (int) ($bonusesByLineup[$lineup->id] ?? 0);
                    $totalCredits += $raceCredits;

                    $raceDetails[] = [
                        'race' => $lineup->race,
                        'credits' => $raceCredits,
                    ];
                }

                return [
                    'team' => $team,
                    'total_credits' => $totalCredits,
                    'races_participated' => $teamLineups->count(),
                    'race_details' => $raceDetails,
                    'riders_count' => $team->riders_count,
                ];
            })
            ->sortByDesc('total_credits')
            ->values();

        // Trova la posizione della mia squadra
        $myPosition = $teams->search(function ($item) use ($myTeam) {
            return $item['team']->id === $myTeam->id;
        }) + 1;

        // Statistiche globali
        $completedRaces = Race::where('status', 'completed')->count();
        $totalCreditsDistributed = RaceResult::sum('credits_earned');

        return view('leaderboard.index', [
            'teams' => $teams,
            'myTeam' => $myTeam,
            'myPosition' => $myPosition,
            'completedRaces' => $completedRaces,
            'totalCreditsDistributed' => $totalCreditsDistributed,
        ]);
    }

    /**
     * Mostra lo storico crediti di una squadra
     */
    public function showTeamHistory(PlayerTeam $team)
    {
        $myTeam = Auth::user()->playerTeam;

        // Recupera tutte le partecipazioni alle gare
        $raceHistory = RaceLineup::where('player_team_id', $team->id)
            ->with(['race', 'riders'])
            ->get()
            ->filter(function ($lineup) {
                return $lineup->race && $lineup->race->status === 'completed';
            })
            ->map(function ($lineup) {
                $credits = $lineup->calculateCreditsEarned();

                // Dettaglio corridori con risultati
                $riderResults = [];
                foreach ($lineup->riders as $rider) {
                    $result = RaceResult::where('race_id', $lineup->race_id)
                        ->where('rider_id', $rider->id)
                        ->first();

                    if ($result) {
                        $riderResults[] = [
                            'rider' => $rider,
                            'position' => $result->position,
                            'label' => null,
                            'credits' => $result->credits_earned,
                        ];
                    }
                }

                // Bonus classifica (corse a tappe): leader dopo la tappa o podio finale
                $bonuses = RaceBonus::where('race_id', $lineup->race_id)
                    ->whereIn('rider_id', $lineup->riders->pluck('id'))
                    ->get();
                foreach ($bonuses as $bonus) {
                    $riderResults[] = [
                        'rider' => $lineup->riders->firstWhere('id', $bonus->rider_id),
                        'position' => null,
                        'label' => $bonus->classification_label . ($bonus->position > 1 ? " ({$bonus->position}°)" : ''),
                        'credits' => $bonus->credits,
                    ];
                }

                // Prima i piazzamenti in ordine, poi i bonus
                usort($riderResults, fn($a, $b) => ($a['position'] ?? PHP_INT_MAX) <=> ($b['position'] ?? PHP_INT_MAX));

                return [
                    'race' => $lineup->race,
                    'total_credits' => $credits,
                    'rider_results' => $riderResults,
                ];
            })
            ->sortByDesc(fn($item) => $item['race']->date)
            ->values();

        $totalCredits = $raceHistory->sum('total_credits');

        return view('leaderboard.team-history', [
            'team' => $team,
            'raceHistory' => $raceHistory,
            'totalCredits' => $totalCredits,
            'myTeam' => $myTeam,
        ]);
    }
}