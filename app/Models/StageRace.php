<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class StageRace extends Model
{
    /** Tipo di gara delle classifiche finali, e chiave della sua tabella crediti */
    public const FINAL_TYPE = 'generale';

    /** Nome delle classifiche nei link di ProCyclingStats */
    public const PCS_CLASSIFICATIONS = [
        'generale' => 'gc',
        'punti' => 'points',
        'scalatori' => 'kom',
        'giovani' => 'youth',
    ];

    protected $fillable = [
        'name',
        'pcs_slug',
        'stages_count',
        'start_date',
        'lineup_size',
        'lineup_deadline',
        'importance',
    ];

    protected $casts = [
        'start_date' => 'date',
        'lineup_deadline' => 'datetime',
        'importance' => 'float',
    ];

    protected static function booted(): void
    {
        // Le tappe ereditano importanza, corridori schierabili e scadenza della corsa
        static::saved(function (StageRace $stageRace) {
            $stageRace->races()->update([
                'importance' => $stageRace->importance,
                'lineup_size' => $stageRace->lineup_size,
                'lineup_deadline' => $stageRace->lineup_deadline,
            ]);
        });
    }

    public function races(): HasMany
    {
        return $this->hasMany(Race::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Race::class)->whereNotNull('stage_number')->orderBy('stage_number');
    }

    public function finalRace(): HasOne
    {
        return $this->hasOne(Race::class)->whereNull('stage_number');
    }

    public function hasGeneratedStages(): bool
    {
        return $this->races()->exists();
    }

    /**
     * Crea le tappe (una al giorno dalla data di partenza, tipo Tappa) e le classifiche finali.
     * Non fa nulla se sono già state generate.
     */
    public function generateStages(): int
    {
        if ($this->hasGeneratedStages()) {
            return 0;
        }

        DB::transaction(function () {
            $common = [
                'lineup_size' => $this->lineup_size,
                'lineup_deadline' => $this->lineup_deadline,
                'importance' => $this->importance,
                'status' => 'in_progress',
            ];

            for ($n = 1; $n <= $this->stages_count; $n++) {
                $this->races()->create($common + [
                    'name' => "{$this->name} - Tappa {$n}",
                    'date' => $this->start_date->copy()->addDays($n - 1),
                    'type' => 'tappa',
                    'stage_number' => $n,
                ]);
            }

            $this->races()->create($common + [
                'name' => "{$this->name} - Classifiche finali",
                'date' => $this->start_date->copy()->addDays($this->stages_count - 1),
                'type' => self::FINAL_TYPE,
                'stage_number' => null,
            ]);
        });

        return $this->stages_count + 1;
    }

    public function isLineupOpen(): bool
    {
        return now()->lt($this->lineup_deadline);
    }

    /**
     * Formazione della squadra: è la stessa in tutte le tappe, si legge dalla prima gara.
     */
    public function getLineupForTeam(PlayerTeam $team): ?RaceLineup
    {
        return RaceLineup::whereIn('race_id', $this->races()->select('id'))
            ->where('player_team_id', $team->id)
            ->with('riders.category')
            ->orderBy('race_id')
            ->first();
    }

    /**
     * Scrive la formazione in tutte le tappe e nelle classifiche finali.
     *
     * @param  array<int, int>  $riderIds
     */
    public function saveLineup(PlayerTeam $team, array $riderIds): void
    {
        DB::transaction(function () use ($team, $riderIds) {
            foreach ($this->races as $race) {
                $lineup = RaceLineup::firstOrCreate([
                    'race_id' => $race->id,
                    'player_team_id' => $team->id,
                ]);
                $lineup->riders()->sync($riderIds);
            }
        });
    }

    /**
     * Link ProCyclingStats: una tappa (o la classifica dopo quella tappa) oppure una classifica finale.
     */
    public function pcsUrl(?int $stageNumber, ?string $classification = null): ?string
    {
        if (!$this->pcs_slug) {
            return null;
        }

        $base = 'https://www.procyclingstats.com/race/' . trim($this->pcs_slug, '/');
        $pcsClassification = $classification ? self::PCS_CLASSIFICATIONS[$classification] : null;

        if ($stageNumber === null) {
            return $base . '/' . ($pcsClassification ?? 'gc');
        }

        return $base . "/stage-{$stageNumber}" . ($pcsClassification ? "-{$pcsClassification}" : '');
    }
}
