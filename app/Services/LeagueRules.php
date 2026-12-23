<?php

namespace App\Services;

use App\Models\Auction;
use App\Models\PlayerTeam;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\RosterMove;
use App\Models\Trade;

/**
 * Regole di lega in un solo posto: le usano asta, svincoli, scambi e fine stagione.
 */
class LeagueRules
{
    public const PHASE_PRE_SEASON = 'pre_season';
    public const PHASE_IN_SEASON = 'in_season';

    // Stato della lega: impostazioni interne, non mostrate in "Regole del Gioco"
    private const SEASON_KEY = 'current_season';
    private const PHASE_KEY = 'season_phase';

    public static function season(): int
    {
        return max(1, (int) (SettingManager::get(self::SEASON_KEY) ?? 1));
    }

    public static function phase(): string
    {
        return SettingManager::get(self::PHASE_KEY) === self::PHASE_PRE_SEASON
            ? self::PHASE_PRE_SEASON
            : self::PHASE_IN_SEASON;
    }

    public static function isPreSeason(): bool
    {
        return self::phase() === self::PHASE_PRE_SEASON;
    }

    public static function phaseLabel(): string
    {
        return self::isPreSeason() ? 'Pre-stagione' : 'Stagione in corso';
    }

    public static function setPhase(string $phase): void
    {
        SettingManager::set(self::PHASE_KEY, $phase);
    }

    /** Chiusura della stagione: si passa alla successiva, in pre-stagione. */
    public static function advanceSeason(): int
    {
        $next = self::season() + 1;
        SettingManager::set(self::SEASON_KEY, $next);
        self::setPhase(self::PHASE_PRE_SEASON);

        return $next;
    }

    /** Un limite numerico delle impostazioni; 0 o vuoto = nessun limite. */
    public static function limit(string $key): ?int
    {
        $value = (int) (SettingManager::get($key) ?? 0);

        return $value > 0 ? $value : null;
    }

    public static function categoryLimit(RiderCategory $category): ?int
    {
        return $category->max_riders ?: null;
    }

    public static function releaseRecoveryPercentage(): int
    {
        $key = self::isPreSeason()
            ? 'release_recovery_percentage_pre_season'
            : 'release_recovery_percentage_mid_season';

        return (int) SettingManager::get($key);
    }

    /** Multa se la squadra ricompra nella stessa stagione un corridore che aveva svincolato. */
    public static function rebuyPenalty(PlayerTeam $team, Rider $rider): int
    {
        $releasedThisSeason = RosterMove::where('player_team_id', $team->id)
            ->where('rider_id', $rider->id)
            ->where('type', RosterMove::RELEASE)
            ->where('season', self::season())
            ->exists();

        return $releasedThisSeason ? (int) (SettingManager::get('rebuy_penalty_amount') ?? 0) : 0;
    }

    public static function repairSigningsThisSeason(PlayerTeam $team): int
    {
        return RosterMove::where('player_team_id', $team->id)
            ->where('type', RosterMove::PURCHASE_REPAIR)
            ->where('season', self::season())
            ->count();
    }

    public static function acceptedTradesThisSeason(PlayerTeam $team): int
    {
        return Trade::where('status', 'accepted')
            ->where('season', self::season())
            ->where(fn ($q) => $q->where('offering_team_id', $team->id)->orWhere('receiving_team_id', $team->id))
            ->count();
    }

    /**
     * Motivo per cui la squadra non può comprare il corridore in questa asta, oppure null.
     * Il budget si controlla a parte, perché dipende anche dalla multa.
     */
    public static function purchaseBlockReason(PlayerTeam $team, Rider $rider, Auction $auction): ?string
    {
        $teamSize = self::limit('team_size');
        if ($teamSize !== null && $team->riders()->count() >= $teamSize) {
            return "Hai già la rosa al completo ({$teamSize} corridori).";
        }

        $categoryLimit = self::categoryLimit($rider->category);
        if ($categoryLimit !== null
            && $team->riders()->where('rider_category_id', $rider->rider_category_id)->count() >= $categoryLimit) {
            return "Hai già raggiunto il numero massimo di corridori per la categoria {$rider->category->name} ({$categoryLimit})!";
        }

        $maxSignings = self::limit('max_new_signings_from_free_agents');
        if ($auction->type === 'repair' && $maxSignings !== null && self::repairSigningsThisSeason($team) >= $maxSignings) {
            return "Hai già raggiunto il limite di {$maxSignings} acquisti nelle aste di riparazione di questa stagione.";
        }

        return null;
    }

    /**
     * Controlli di uno scambio che dipendono dalle regole di lega (rosa e numero di scambi),
     * per una squadra che riceve $incoming corridori e ne cede $outgoing.
     */
    public static function tradeBlockReason(PlayerTeam $team, int $incoming, int $outgoing, string $who): ?string
    {
        $maxTrades = self::limit('max_trades_per_team');
        if ($maxTrades !== null && self::acceptedTradesThisSeason($team) >= $maxTrades) {
            return "{$who} ha già raggiunto il limite di {$maxTrades} scambi in questa stagione.";
        }

        $teamSize = self::limit('team_size');
        if ($teamSize !== null && $incoming > $outgoing) {
            $after = $team->riders()->count() + $incoming - $outgoing;
            if ($after > $teamSize) {
                return "{$who} supererebbe il massimo di {$teamSize} corridori in rosa (ne avrebbe {$after}).";
            }
        }

        return null;
    }
}
