<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;

class Race extends Model
{
    protected $fillable = [
        'name',
        'date',
        'type',
        'lineup_size',
        'lineup_deadline',
        'status',
        'description',
        'credits_distributed_at',
        'importance',
        'stage_race_id',
        'stage_number',
    ];

    protected $casts = [
        'date' => 'date',
        'lineup_deadline' => 'datetime',
        'credits_distributed_at' => 'datetime',
        'importance' => 'float',
    ];

    public const IMPORTANCE_MIN = 0.5;

    public const IMPORTANCE_MAX = 3;

    public const IMPORTANCE_PRESETS = [
        '1.5' => 'Monumento (×1,5)',
        '1' => 'Classica WorldTour (×1)',
        '0.5' => 'Gara minore (×0,5)',
    ];

    /**
     * Crediti per una posizione: tabella del tipo di gara × coefficiente di importanza.
     */
    public function creditsForPosition(int $position): int
    {
        $base = RaceResult::calculateCredits($this->type, $position);

        return (int) round($base * ($this->importance ?? 1));
    }

    /**
     * Crediti di un bonus classifica. Dopo una tappa conta solo il leader (tabelle "leader_*"),
     * nelle classifiche finali i primi tre (tabelle "finale_*"). Moltiplicati per l'importanza.
     */
    public function bonusCreditsFor(string $classification, int $position): int
    {
        $table = ($this->isStageRaceFinal() ? 'finale_' : 'leader_') . $classification;
        $base = RaceResult::calculateCredits($table, $position);

        return (int) round($base * ($this->importance ?? 1));
    }

    /**
     * Classifiche premiate con bonus e quante posizioni contano per ciascuna.
     * La generale finale non è un bonus: è il risultato principale della gara.
     *
     * @return array<string, int>
     */
    public function bonusClassifications(): array
    {
        if (!$this->stage_race_id) {
            return [];
        }

        if ($this->isStageRaceFinal()) {
            return ['punti' => 3, 'scalatori' => 3, 'giovani' => 3];
        }

        return ['generale' => 1, 'punti' => 1, 'scalatori' => 1, 'giovani' => 1];
    }

    public function isStage(): bool
    {
        return $this->stage_race_id !== null && $this->stage_number !== null;
    }

    public function isStageRaceFinal(): bool
    {
        return $this->stage_race_id !== null && $this->stage_number === null;
    }

    /** Link ProCyclingStats dei risultati principali (tappa o generale finale) */
    public function pcsResultsUrl(): ?string
    {
        return $this->stageRace?->pcsUrl($this->stage_number);
    }

    // Relazioni
    public function lineups(): HasMany
    {
        return $this->hasMany(RaceLineup::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(RaceResult::class);
    }

    public function bonuses(): HasMany
    {
        return $this->hasMany(RaceBonus::class);
    }

    public function stageRace(): BelongsTo
    {
        return $this->belongsTo(StageRace::class);
    }

    // Scopes
    public function scopeUpcoming($query)
    {
        return $query->where('status', 'upcoming');
    }

    public function scopeLineupOpen($query)
    {
        return $query->where('status', 'lineup_open');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    // Helpers
    public function isLineupOpen(): bool
    {
        if ($this->status !== 'lineup_open') {
            return false;
        }

        if ($this->isDeadlineExpired()) {
            return false;
        }

        return true;
    }

    public function isDeadlineExpired(): bool
    {
        return $this->lineup_deadline && Carbon::now()->gt($this->lineup_deadline);
    }

    public function canSubmitLineup(): bool
    {
        // Nelle corse a tappe la formazione si schiera una volta sola, sulla corsa
        if ($this->stage_race_id) {
            return false;
        }

        return $this->isLineupOpen();
    }

    public function hasResults(): bool
    {
        return $this->results()->exists();
    }

    public function getLineupForTeam(PlayerTeam $team): ?RaceLineup
    {
        return $this->lineups()->where('player_team_id', $team->id)->first();
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'upcoming' => 'In arrivo',
            'lineup_open' => 'Formazioni aperte',
            'in_progress' => 'In corso',
            'completed' => 'Completata',
            default => $this->status,
        };
    }

    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'classica' => 'Classica',
            'tappa' => 'Tappa',
            'cronometro' => 'Cronometro',
            StageRace::FINAL_TYPE => 'Classifiche finali',
            default => $this->type,
        };
    }
}
