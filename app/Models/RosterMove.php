<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RosterMove extends Model
{
    public const PURCHASE_INITIAL = 'purchase_initial';
    public const PURCHASE_REPAIR = 'purchase_repair';
    public const RELEASE = 'release';

    protected $fillable = [
        'player_team_id',
        'rider_id',
        'type',
        'season',
        'amount',
    ];

    public function playerTeam(): BelongsTo
    {
        return $this->belongsTo(PlayerTeam::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }
}
