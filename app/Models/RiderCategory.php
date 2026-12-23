<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RiderCategory extends Model
{
    use HasFactory;

    // AGGIUNGI QUESTA RIGA!
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'max_riders',
    ];

    protected $casts = [
        'max_riders' => 'integer',
    ];

    public function riders(): HasMany
    {
        return $this->hasMany(Rider::class);
    }
}


