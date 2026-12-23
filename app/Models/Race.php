<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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

    // Relazioni
    public function lineups(): HasMany
    {
        return $this->hasMany(RaceLineup::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(RaceResult::class);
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
            default => $this->type,
        };
    }
}
