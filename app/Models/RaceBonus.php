<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaceBonus extends Model
{
    public const CLASSIFICATIONS = [
        'generale' => 'Classifica generale',
        'punti' => 'Classifica a punti',
        'scalatori' => 'Classifica scalatori',
        'giovani' => 'Classifica giovani (Next Gen)',
    ];

    protected $fillable = [
        'race_id',
        'rider_id',
        'classification',
        'position',
        'credits',
    ];

    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function getClassificationLabelAttribute(): string
    {
        return self::CLASSIFICATIONS[$this->classification] ?? $this->classification;
    }
}
