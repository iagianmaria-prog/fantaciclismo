# CODICE SORGENTE — FANTACICLISMO

Raccolta completa del codice applicativo sviluppato per il progetto Fantaciclismo
(Laravel 12 + Filament 3 + Livewire 3).

Esclude il codice standard generato da Laravel/Breeze (autenticazione, profilo,
componenti UI di base) e le dipendenze (vendor, node_modules).

Repository: https://github.com/iagianmaria-prog/fantaciclismo

---


# 1. Modelli (app/Models)

## `app/Models/Rider.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rider extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'rider_category_id',
        'initial_value',
        'current_value',
        'purchase_price',
        'player_team_id',
        'real_team',
        'contract_years',
        'contract_remaining_years',
        'contract_start_date',
    ];

    protected $casts = [
        'contract_start_date' => 'date',
    ];

    /**
     * Ritorna il valore effettivo del corridore.
     * Se current_value è impostato, usa quello, altrimenti initial_value.
     */
    public function getEffectiveValueAttribute(): int
    {
        return $this->current_value ?? $this->initial_value;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RiderCategory::class, 'rider_category_id');
    }

    public function playerTeam(): BelongsTo
    {
        return $this->belongsTo(PlayerTeam::class);
    }

    /**
     * Gli scambi in cui questo corridore è coinvolto.
     */
    public function trades(): BelongsToMany
    {
        return $this->belongsToMany(Trade::class, 'rider_trade');
    }
}

```

## `app/Models/RiderCategory.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
    ];
}



```

## `app/Models/PlayerTeam.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlayerTeam extends Model
{
    use HasFactory;
    protected $fillable = ['user_id', 'name', 'balance'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function riders(): HasMany
    {
        return $this->hasMany(Rider::class);
    }

    public function proposedTrades(): HasMany
    {
        return $this->hasMany(Trade::class, 'offering_team_id');
    }

    public function receivedTrades(): HasMany
    {
        return $this->hasMany(Trade::class, 'receiving_team_id');
    }

    public function raceLineups(): HasMany
    {
        return $this->hasMany(RaceLineup::class);
    }

    // Calcola i crediti totali guadagnati dalle gare
    public function getTotalRaceCredits(): int
    {
        $totalCredits = 0;

        foreach ($this->raceLineups as $lineup) {
            $totalCredits += $lineup->calculateCreditsEarned();
        }

        return $totalCredits;
    }

    // Aggiungi crediti al budget
    public function addCredits(int $amount): void
    {
        $this->balance += $amount;
        $this->save();
    }
}

```

## `app/Models/User.php`

```php
<?php

namespace App\Models;

// Questi 'use' sono fondamentali
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\HasOne;

// La classe DEVE implementare FilamentUser
class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * La relazione con la squadra del giocatore.
     */
    public function playerTeam(): HasOne
    {
        return $this->hasOne(PlayerTeam::class);
    }

    /**
     * Questo metodo controlla l'accesso al pannello admin.
     * È l'unica cosa che Filament usa per decidere se farti entrare.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // L'email dell'admin è configurabile via ADMIN_EMAIL nel file .env
        return $this->email === config('app.admin_email');
    }
}

```

## `app/Models/Auction.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Auction extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'starts_at',
        'ends_at',
        'status',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /**
     * Allinea gli stati delle aste in base a data/ora correnti:
     * apre le aste programmate il cui inizio è passato e
     * chiude le aste aperte la cui fine è passata.
     */
    public static function syncStatuses(): void
    {
        $now = now();

        static::where('status', 'scheduled')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->update(['status' => 'open']);

        static::where('status', '!=', 'closed')
            ->where('ends_at', '<=', $now)
            ->update(['status' => 'closed']);
    }

    /**
     * Ritorna l'asta attualmente aperta (dopo aver allineato gli stati).
     */
    public static function active(): ?self
    {
        static::syncStatuses();

        return static::where('status', 'open')->first();
    }
}

```

## `app/Models/Trade.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Trade extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'offering_team_id',
        'receiving_team_id',
        'money_adjustment',
        'status',
        'rejection_reason',
        'parent_trade_id'
    ];

    public function offeringTeam(): BelongsTo
    {
        return $this->belongsTo(PlayerTeam::class, 'offering_team_id');
    }

    public function receivingTeam(): BelongsTo
    {
        return $this->belongsTo(PlayerTeam::class, 'receiving_team_id');
    }

    public function riders(): BelongsToMany
    {
        return $this->belongsToMany(Rider::class, 'rider_trade')->withPivot('direction')->withTimestamps();
    }

    public function offeredRiders()
    {
        return $this->riders()->wherePivot('direction', 'offering');
    }

    public function requestedRiders()
    {
        return $this->riders()->wherePivot('direction', 'receiving');
    }

    // Relazione con lo scambio originale (se questo è un counter-offer)
    public function parentTrade(): BelongsTo
    {
        return $this->belongsTo(Trade::class, 'parent_trade_id');
    }

    // Controfferte ricevute per questo scambio
    public function counterOffers()
    {
        return $this->hasMany(Trade::class, 'parent_trade_id');
    }

    // Verifica se questo trade è un counter-offer
    public function isCounterOffer(): bool
    {
        return $this->parent_trade_id !== null;
    }
}
```

## `app/Models/Race.php`

```php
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
    ];

    protected $casts = [
        'date' => 'date',
        'lineup_deadline' => 'datetime',
    ];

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

```

## `app/Models/RaceLineup.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RaceLineup extends Model
{
    protected $fillable = [
        'race_id',
        'player_team_id',
    ];

    // Relazioni
    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    public function playerTeam(): BelongsTo
    {
        return $this->belongsTo(PlayerTeam::class);
    }

    public function riders(): BelongsToMany
    {
        return $this->belongsToMany(Rider::class, 'race_lineup_rider')
                    ->withTimestamps();
    }

    // Helpers
    public function getRidersCount(): int
    {
        return $this->riders()->count();
    }

    public function isComplete(): bool
    {
        return $this->getRidersCount() >= $this->race->lineup_size;
    }

    public function canAddRider(): bool
    {
        return $this->getRidersCount() < $this->race->lineup_size;
    }

    public function hasRider(Rider $rider): bool
    {
        return $this->riders()->where('rider_id', $rider->id)->exists();
    }

    // Calcola crediti totali guadagnati dalla formazione (una sola query aggregata)
    public function calculateCreditsEarned(): int
    {
        return (int) RaceResult::where('race_id', $this->race_id)
            ->whereIn('rider_id', $this->riders()->select('riders.id'))
            ->sum('credits_earned');
    }
}

```

## `app/Models/RaceResult.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaceResult extends Model
{
    protected $fillable = [
        'race_id',
        'rider_id',
        'position',
        'credits_earned',
    ];

    // Relazioni
    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    // Calcola automaticamente i crediti in base alla posizione e tipo gara
    public static function calculateCredits(string $raceType, int $position): int
    {
        $rule = RaceCreditRule::where('race_type', $raceType)
                              ->where('position', $position)
                              ->first();

        return $rule ? $rule->credits : 0;
    }
}

```

## `app/Models/RaceCreditRule.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaceCreditRule extends Model
{
    protected $fillable = [
        'race_type',
        'position',
        'credits',
    ];

    // Ottieni tutti i crediti per un tipo di gara
    public static function getCreditsForType(string $raceType): array
    {
        return self::where('race_type', $raceType)
                   ->orderBy('position')
                   ->pluck('credits', 'position')
                   ->toArray();
    }
}

```

## `app/Models/Setting.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use HasFactory;

    /**
     *  Questo è FONDAMENTALE.
     *  Dice a Laravel quali campi possono essere "riempiti" in massa.
     *  Senza questo, l'operazione di modifica fallisce per sicurezza.
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     *  Questo metodo viene eseguito automaticamente ogni volta che un'impostazione
     *  viene salvata o aggiornata. Lo usiamo per pulire la cache.
     */
    protected static function booted(): void
    {
        static::saved(function (Setting $setting) {
            // Pulisce la cache per questa specifica impostazione,
            // forzando l'applicazione a rileggerla dal database la prossima volta.
            Cache::forget('setting.' . $setting->key);
        });
    }
}

```


# 2. Controller (app/Http/Controllers)

## `app/Http/Controllers/PlayerTeamController.php`

```php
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
use App\Models\RaceLineup;
use App\Models\RaceResult;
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

        return view('auction.show', [
            'riders' => $riders,
            'activeAuction' => $activeAuction,
            'contractDuration' => $contractDuration,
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

        DB::beginTransaction();
        try {
            // Lock pessimistico: impedisce a due richieste parallele di acquistare lo stesso corridore
            $rider = Rider::lockForUpdate()->findOrFail($rider->id);
            $team = PlayerTeam::lockForUpdate()->findOrFail($authTeam->id);

            if ($rider->player_team_id !== null) {
                DB::rollBack();
                return back()->with('error', 'Questo corridore è già stato acquistato!');
            }

            // Usa il valore corrente (se impostato) o il valore base
            $purchasePrice = $rider->current_value ?? $rider->initial_value;

            if ($team->balance < $purchasePrice) {
                DB::rollBack();
                return back()->with('error', "Budget non sufficiente! Costo: {$purchasePrice}M, Budget: {$team->balance}M");
            }

            $categoryKey = 'max_' . strtolower($rider->category->name);
            $maxForCategory = SettingManager::get($categoryKey);

            if ($maxForCategory !== null) {
                $currentCountForCategory = $team->riders()->where('rider_category_id', $rider->rider_category_id)->count();
                if ($currentCountForCategory >= $maxForCategory) {
                    DB::rollBack();
                    return back()->with('error', "Hai già raggiunto il numero massimo di corridori per la categoria {$rider->category->name}!");
                }
            }

            $team->balance -= $purchasePrice;
            $team->save();

            // Determina tipo di asta attiva e durata contratto
            $activeAuction = Auction::active();
            $auctionType = $activeAuction ? $activeAuction->type : 'initial';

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

            DB::commit();

            $auctionLabel = $auctionType === 'repair' ? 'Asta Riparazione' : 'Asta Iniziale';
            return back()->with('status', "Corridore {$rider->name} acquistato con successo! ({$auctionLabel} - Contratto di {$contractYears} anni)");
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

            $recoveryPercentage = SettingManager::get('release_recovery_percentage_mid_season');
            $recoveredValue = floor(($rider->initial_value * $recoveryPercentage) / 100);

            $team->balance += $recoveredValue;
            $team->save();
            $rider->player_team_id = null;
            $rider->save();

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
                    $categoryKey = 'max_' . strtolower($rider->category->name);
                    $maxForCategory = SettingManager::get($categoryKey);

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
                    $categoryKey = 'max_' . strtolower($rider->category->name);
                    $maxForCategory = SettingManager::get($categoryKey);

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

        $teams = PlayerTeam::with('user')->withCount('riders')->get()
            ->map(function ($team) use ($lineups, $creditsByLineup) {
                $teamLineups = $lineups->get($team->id, collect());

                $raceDetails = [];
                $totalCredits = 0;
                foreach ($teamLineups as $lineup) {
                    $raceCredits = (int) ($creditsByLineup[$lineup->id] ?? 0);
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
                            'credits' => $result->credits_earned,
                        ];
                    }
                }

                // Ordina per posizione
                usort($riderResults, fn($a, $b) => $a['position'] - $b['position']);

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
```

## `app/Http/Controllers/RaceController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Models\Race;
use App\Models\RaceLineup;
use App\Models\RaceResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RaceController extends Controller
{
    // Lista tutte le gare
    public function index()
    {
        $team = Auth::user()->playerTeam;

        $upcomingRaces = Race::where('status', 'lineup_open')
                             ->orWhere('status', 'upcoming')
                             ->orderBy('date')
                             ->get();

        $completedRaces = Race::where('status', 'completed')
                              ->orderBy('date', 'desc')
                              ->take(10)
                              ->get();

        return view('races.index', [
            'upcomingRaces' => $upcomingRaces,
            'completedRaces' => $completedRaces,
            'team' => $team,
        ]);
    }

    // Mostra dettaglio gara
    public function show(Race $race)
    {
        $team = Auth::user()->playerTeam;
        $lineup = $race->getLineupForTeam($team);

        $results = $race->results()
                        ->with('rider.category')
                        ->orderBy('position')
                        ->get();

        // Calcola crediti guadagnati dalla squadra
        $teamCredits = 0;
        if ($lineup && $race->hasResults()) {
            $teamCredits = $lineup->calculateCreditsEarned();
        }

        return view('races.show', [
            'race' => $race,
            'team' => $team,
            'lineup' => $lineup,
            'results' => $results,
            'teamCredits' => $teamCredits,
        ]);
    }

    // Form per schierare la formazione
    public function lineup(Race $race)
    {
        $team = Auth::user()->playerTeam;

        if (!$race->canSubmitLineup()) {
            return redirect()->route('races.show', $race)
                           ->with('error', 'Le formazioni per questa gara sono chiuse.');
        }

        $lineup = $race->getLineupForTeam($team);
        $selectedRiderIds = $lineup ? $lineup->riders->pluck('id')->toArray() : [];

        $availableRiders = $team->riders()->with('category')->get();

        return view('races.lineup', [
            'race' => $race,
            'team' => $team,
            'availableRiders' => $availableRiders,
            'selectedRiderIds' => $selectedRiderIds,
            'maxRiders' => $race->lineup_size,
        ]);
    }

    // Salva la formazione
    public function saveLineup(Request $request, Race $race)
    {
        $team = Auth::user()->playerTeam;

        if (!$race->canSubmitLineup()) {
            return redirect()->route('races.show', $race)
                           ->with('error', 'Le formazioni per questa gara sono chiuse.');
        }

        $request->validate([
            'riders' => 'required|array|min:1|max:' . $race->lineup_size,
            'riders.*' => 'exists:riders,id',
        ]);

        // Verifica che i corridori appartengano alla squadra
        $riderIds = $request->riders;
        $validRiders = $team->riders()->whereIn('id', $riderIds)->count();

        if ($validRiders !== count($riderIds)) {
            return back()->with('error', 'Alcuni corridori selezionati non appartengono alla tua squadra.');
        }

        DB::transaction(function () use ($race, $team, $riderIds) {
            // Trova o crea la formazione
            $lineup = RaceLineup::firstOrCreate([
                'race_id' => $race->id,
                'player_team_id' => $team->id,
            ]);

            // Sincronizza i corridori
            $lineup->riders()->sync($riderIds);
        });

        return redirect()->route('races.show', $race)
                        ->with('status', 'Formazione salvata con successo!');
    }

    // Classifica gara
    public function standings(Race $race)
    {
        if (!$race->hasResults()) {
            return redirect()->route('races.show', $race)
                           ->with('error', 'I risultati di questa gara non sono ancora disponibili.');
        }

        // Calcola i crediti per ogni squadra
        $teamStandings = [];

        $lineups = $race->lineups()->with(['playerTeam', 'riders'])->get();

        foreach ($lineups as $lineup) {
            $credits = $lineup->calculateCreditsEarned();
            $teamStandings[] = [
                'team' => $lineup->playerTeam,
                'credits' => $credits,
                'riders_count' => $lineup->riders->count(),
            ];
        }

        // Ordina per crediti
        usort($teamStandings, fn($a, $b) => $b['credits'] - $a['credits']);

        return view('races.standings', [
            'race' => $race,
            'teamStandings' => $teamStandings,
        ]);
    }
}

```


# 3. Componenti Livewire

## `app/Livewire/CreateTradeForm.php`

```php
<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\PlayerTeam;
use App\Models\Trade;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CreateTradeForm extends Component
{
    public Collection $otherTeams;
    public ?int $selectedTeamId = null;
    public ?Collection $myRoster = null;
    public ?Collection $selectedTeamRoster = null;

    public array $offeredRiderIds = [];
    public array $requestedRiderIds = [];
    public ?int $moneyOffer = null;    // Crediti che TU OFFRI (paghi)
    public ?int $moneyRequest = null;  // Crediti che TU CHIEDI (ricevi)

    public function mount()
    {
        $myTeamId = Auth::user()->playerTeam->id;
        $this->otherTeams = PlayerTeam::where('id', '!=', $myTeamId)->get();
        $this->myRoster = Auth::user()->playerTeam()->with('riders.category')->first()->riders;
    }

    public function updatedSelectedTeamId($teamId)
    {
        if ($teamId) {
            $this->selectedTeamRoster = PlayerTeam::with('riders.category')->find($teamId)->riders;
        } else {
            $this->selectedTeamRoster = null;
        }
        $this->reset(['offeredRiderIds', 'requestedRiderIds']);
    }

    public function submitTrade()
    {
        // Calcola money_adjustment dai due campi separati
        // moneyOffer (tu paghi) -> valore negativo
        // moneyRequest (tu ricevi) -> valore positivo
        $moneyOffer = $this->moneyOffer ?? 0;
        $moneyRequest = $this->moneyRequest ?? 0;

        // I crediti non possono essere negativi (un valore negativo invertirebbe chi paga)
        if ($moneyOffer < 0 || $moneyRequest < 0) {
            session()->flash('error', 'I crediti non possono essere negativi.');
            return;
        }

        // Non puoi compilare entrambi
        if ($moneyOffer > 0 && $moneyRequest > 0) {
            session()->flash('error', 'Non puoi sia offrire che chiedere crediti. Compila solo uno dei due campi.');
            return;
        }

        // Calcola il valore da salvare
        $moneyAdjustment = $moneyRequest - $moneyOffer;

        // Validazione: deve esserci ALMENO una delle tre cose
        if (empty($this->offeredRiderIds) &&
            empty($this->requestedRiderIds) &&
            $moneyAdjustment == 0) {
            session()->flash('error', 'Devi selezionare almeno un corridore da offrire/richiedere oppure specificare crediti.');
            return;
        }

        if (!$this->selectedTeamId) {
            session()->flash('error', 'Devi selezionare una squadra.');
            return;
        }

        $myTeam = Auth::user()->playerTeam;

        // Validazione: i corridori offerti devono appartenere alla mia squadra
        if (!empty($this->offeredRiderIds)) {
            $myRiderIds = $myTeam->riders()->pluck('id')->all();
            if (array_diff($this->offeredRiderIds, $myRiderIds)) {
                session()->flash('error', 'Puoi offrire solo corridori della tua squadra.');
                return;
            }
        }

        // Validazione: i corridori richiesti devono appartenere alla squadra selezionata
        if (!empty($this->requestedRiderIds)) {
            $theirRiderIds = PlayerTeam::find($this->selectedTeamId)->riders()->pluck('id')->all();
            if (array_diff($this->requestedRiderIds, $theirRiderIds)) {
                session()->flash('error', 'Puoi richiedere solo corridori della squadra selezionata.');
                return;
            }
        }

        // Validazione: verifica che l'utente abbia abbastanza budget se deve pagare
        if ($moneyOffer > 0) {
            if ($myTeam->balance < $moneyOffer) {
                session()->flash('error', "Non hai abbastanza budget! Il tuo saldo è {$myTeam->balance}M, ma vuoi offrire {$moneyOffer}M.");
                return;
            }
        }

        DB::transaction(function () use ($moneyAdjustment) {
            $trade = Trade::create([
                'offering_team_id' => Auth::user()->playerTeam->id,
                'receiving_team_id' => $this->selectedTeamId,
                'money_adjustment' => $moneyAdjustment,
                'status' => 'pending',
            ]);

            foreach ($this->offeredRiderIds as $riderId) {
                $trade->riders()->attach($riderId, ['direction' => 'offering']);
            }

            foreach ($this->requestedRiderIds as $riderId) {
                $trade->riders()->attach($riderId, ['direction' => 'receiving']);
            }
        });

        session()->flash('status', 'Proposta di scambio inviata con successo!');

        // Reset del form
        $this->reset(['offeredRiderIds', 'requestedRiderIds', 'moneyOffer', 'moneyRequest']);
        $this->selectedTeamId = null;
        $this->selectedTeamRoster = null;

        $this->dispatch('trade-proposed');
    }

    public function render()
    {
        return view('livewire.create-trade-form', [
            'myTeamRoster' => $this->myRoster,
            'selectedTeamRoster' => $this->selectedTeamRoster,
        ]);
    }
}
```


# 4. Servizi e Middleware

## `app/Services/SettingManager.php`

```php
<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SettingManager
{
    /**
     * Array delle chiavi speciali con i loro valori di default e descrizioni.
     * Questo è il "cervello" delle nostre regole di gioco.
     */
    public static array $specialKeys = [
        // Rosa e Contratti
        'team_size' => ['default' => 45, 'description' => 'Numero totale di ciclisti per squadra'],
        'contract_duration_initial' => ['default' => 2, 'description' => 'Durata contratto per acquisti asta iniziale (anni)'],
        'contract_duration_repair' => ['default' => 1.5, 'description' => 'Durata contratto per acquisti aste di riparazione (anni)'],
        'max_gc' => ['default' => 8, 'description' => 'Numero massimo corridori GC'],
        'max_puncher' => ['default' => 8, 'description' => 'Numero massimo corridori Puncher'],
        'max_pave' => ['default' => 5, 'description' => 'Numero massimo corridori Pavé'],
        'max_velocisti' => ['default' => 7, 'description' => 'Numero massimo corridori Velocisti'],
        'max_cronomen' => ['default' => 3, 'description' => 'Numero massimo corridori Cronomen'],
        'max_gregari' => ['default' => 6, 'description' => 'Numero massimo corridori Gregari'],
        'max_next_gen' => ['default' => 8, 'description' => 'Numero massimo corridori Next Gen'],

        // Aste e Budget
        'initial_budget' => ['default' => 700, 'description' => 'Budget iniziale per il primo anno (milioni)'],
        
        // Multe
        'rebuy_penalty_amount' => ['default' => 25, 'description' => 'Multa per riacquisto di un ciclista appena svincolato (milioni)'],

        // Svincoli
        'release_recovery_percentage_pre_season' => ['default' => 100, 'description' => '% di recupero per svincoli prima della stagione'],
        'release_recovery_percentage_mid_season' => ['default' => 50, 'description' => '% di recupero per svincoli durante la stagione'],

        // Scambi e Prestiti
        'max_trades_per_team' => ['default' => 5, 'description' => 'Numero massimo di scambi tra squadre'],
        'max_new_signings_from_free_agents' => ['default' => 5, 'description' => 'Numero massimo di acquisti da svincolati'],

        // Pagamenti Post-datati
        'max_postponed_payment_amount' => ['default' => 100, 'description' => 'Massimale di milioni postdatabili a fine stagione'],

        // Cartellino e Svalutazione
        'annual_devaluation_percentage' => ['default' => 20, 'description' => '% di svalutazione annuale del cartellino'],

        // Stipendi
        'salary_percentage' => ['default' => 20, 'description' => '% del valore d\'acquisto per calcolare lo stipendio'],
        'min_salary_amount' => ['default' => 1, 'description' => 'Stipendio minimo garantito (milioni)'],
        'forced_release_recovery_percentage' => ['default' => 50, 'description' => '% di recupero per svincolo forzato per mancato pagamento stipendi'],

        // Conferme di Fine Stagione
        'confirmations_gc' => ['default' => 5, 'description' => 'Numero conferme per GC'],
        'confirmations_puncher' => ['default' => 5, 'description' => 'Numero conferme per Puncher'],
        'confirmations_pave' => ['default' => 3, 'description' => 'Numero conferme per Pavé'],
        'confirmations_velocisti' => ['default' => 4, 'description' => 'Numero conferme per Velocisti'],
        'confirmations_crono' => ['default' => 2, 'description' => 'Numero conferme per Cronomen'],
        'confirmations_next' => ['default' => 5, 'description' => 'Numero conferme per Next Gen'],
        'confirmations_gregario' => ['default' => 4, 'description' => 'Numero conferme per Gregari'],
        'confirmations_free_choice' => ['default' => 5, 'description' => 'Numero conferme jolly a scelta'],
    ];

    /**
     * Assicura che tutte le chiavi speciali esistano nel database.
     */
    public static function ensureSpecialKeysExist(): void
    {
        foreach (self::$specialKeys as $key => $details) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value' => $details['default']]
            );
        }
    }

    /**
     * Recupera un valore dal database.
     */
    public static function get(string $key)
    {
        return Cache::rememberForever('setting.'.$key, function () use ($key) {
            $setting = Setting::where('key', $key)->first();
            return $setting ? $setting->value : (self::$specialKeys[$key]['default'] ?? null);
        });
    }
}

```

## `app/Http/Middleware/EnsureUserHasTeam.php`

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasTeam
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Prendiamo l'utente loggato
        $user = Auth::user();

        // Se l'utente non è loggato, non dovrebbe nemmeno essere qui, ma per sicurezza lo reindirizziamo.
        if (!$user) {
            return redirect()->route('login');
        }

        // === MODIFICA FONDAMENTALE ===
        // Controlliamo se la relazione 'playerTeam' NON esiste.
        // Questo è il modo più sicuro e inequivocabile per fare questo controllo.
        if (!$user->playerTeam()->exists()) {
            // Se NON ha una squadra, lo mandiamo a crearla.
            return redirect()->route('player-team.create');
        }
        
        // Se il controllo passa, significa che l'utente ha una squadra. Può procedere.
        return $next($request);
    }
}

```

## `app/Http/Middleware/EnsureSettingsExist.php`

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\SettingManager; // Importiamo il nostro manager

class EnsureSettingsExist
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Eseguiamo il nostro controllo qui.
        // In questo punto del codice, il database è sicuramente disponibile.
        SettingManager::ensureSpecialKeysExist();

        // Dopo il controllo, lascia che la richiesta prosegua normalmente.
        return $next($request);
    }
}

```


# 5. Pannello Admin — Pagine Filament

## `app/Filament/Pages/LeagueManagement.php`

```php
<?php

namespace App\Filament\Pages;

use App\Models\PlayerTeam;
use App\Models\Race;
use App\Models\RaceLineup;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\Trade;
use App\Services\SettingManager;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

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
        Race::query()->update(['status' => 'upcoming']);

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
            Race::query()->update(['status' => 'upcoming']);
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
            Race::query()->update(['status' => 'upcoming']);
            RaceResult::query()->delete();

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

    /**
     * Esegue tutte le operazioni di fine stagione:
     * 1. Deduce stipendi
     * 2. Applica svalutazione
     * 3. Decrementa contratti
     * 4. Svincola contratti scaduti
     * 5. Reset dati gare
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
            Race::query()->update(['status' => 'upcoming']);
            $report[] = "Formazioni azzerate, gare resettate";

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

```

## `app/Providers/Filament/AdminPanelProvider.php`

```php
<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// === AGGIUNGI QUESTO IMPORT ===
use App\Http\Middleware\EnsureSettingsExist;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                
                // === AGGIUNGI IL NOSTRO MIDDLEWARE QUI ===
                EnsureSettingsExist::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    // === RIMUOVI COMPLETAMENTE IL METODO boot() ===
    // public function boot(): void { ... }
}

```


# 6. Pannello Admin — Risorse Filament

## `app/Filament/Resources/AuctionResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuctionResource\Pages;
use App\Models\Auction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;

class AuctionResource extends Resource
{
    protected static ?string $model = Auction::class;
    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->required()->maxLength(255)->columnSpanFull(),
                Select::make('type')
                    ->options(['initial' => 'Asta Iniziale', 'repair' => 'Asta di Riparazione'])
                    ->required(),
                Select::make('status')
                    ->options(['scheduled' => 'Programmata', 'open' => 'Aperta', 'closed' => 'Chiusa'])
                    ->required(),
                DateTimePicker::make('starts_at')->required(),
                DateTimePicker::make('ends_at')->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('type')->sortable(),
                BadgeColumn::make('status')->color(fn (string $state): string => match ($state) {
                    'scheduled' => 'gray',
                    'open' => 'success',
                    'closed' => 'danger',
                }),
                TextColumn::make('starts_at')->dateTime()->sortable(),
                TextColumn::make('ends_at')->dateTime()->sortable(),
            ])
            ->filters([])
            ->actions([Tables\Actions\EditAction::make()])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array { return []; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuctions::route('/'),
            'create' => Pages\CreateAuction::route('/create'),
            'edit' => Pages\EditAuction::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/AuctionResource/Pages/CreateAuction.php`

```php
<?php

namespace App\Filament\Resources\AuctionResource\Pages;

use App\Filament\Resources\AuctionResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateAuction extends CreateRecord
{
    protected static string $resource = AuctionResource::class;
}

```

## `app/Filament/Resources/AuctionResource/Pages/EditAuction.php`

```php
<?php

namespace App\Filament\Resources\AuctionResource\Pages;

use App\Filament\Resources\AuctionResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAuction extends EditRecord
{
    protected static string $resource = AuctionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/AuctionResource/Pages/ListAuctions.php`

```php
<?php

namespace App\Filament\Resources\AuctionResource\Pages;

use App\Filament\Resources\AuctionResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAuctions extends ListRecords
{
    protected static string $resource = AuctionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/PlayerTeamResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PlayerTeamResource\Pages;
use App\Models\PlayerTeam;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PlayerTeamResource extends Resource
{
    protected static ?string $model = PlayerTeam::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Squadre';

    protected static ?string $modelLabel = 'Squadra';

    protected static ?string $pluralModelLabel = 'Squadre';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nome Squadra')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\Select::make('user_id')
                    ->relationship('user', 'name')
                    ->label('Utente Proprietario')
                    ->required()
                    ->searchable()
                    ->preload(),
                Forms\Components\TextInput::make('balance')
                    ->label('Budget (M)')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->suffix('M'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nome Squadra')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Utente')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.email')
                    ->label('Email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('balance')
                    ->label('Budget')
                    ->suffix('M')
                    ->sortable(),
                Tables\Columns\TextColumn::make('riders_count')
                    ->counts('riders')
                    ->label('Corridori'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Creata il')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Tables\Actions\DeleteAction $action, PlayerTeam $record) {
                        // Svincola i corridori prima di eliminare la squadra,
                        // altrimenti resterebbero legati a una squadra inesistente
                        $record->riders()->update(['player_team_id' => null]);
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlayerTeams::route('/'),
            'create' => Pages\CreatePlayerTeam::route('/create'),
            'edit' => Pages\EditPlayerTeam::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/PlayerTeamResource/Pages/CreatePlayerTeam.php`

```php
<?php

namespace App\Filament\Resources\PlayerTeamResource\Pages;

use App\Filament\Resources\PlayerTeamResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePlayerTeam extends CreateRecord
{
    protected static string $resource = PlayerTeamResource::class;
}

```

## `app/Filament/Resources/PlayerTeamResource/Pages/EditPlayerTeam.php`

```php
<?php

namespace App\Filament\Resources\PlayerTeamResource\Pages;

use App\Filament\Resources\PlayerTeamResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPlayerTeam extends EditRecord
{
    protected static string $resource = PlayerTeamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->before(function (Actions\DeleteAction $action, $record) {
                    $record->riders()->update(['player_team_id' => null]);
                }),
        ];
    }
}

```

## `app/Filament/Resources/PlayerTeamResource/Pages/ListPlayerTeams.php`

```php
<?php

namespace App\Filament\Resources\PlayerTeamResource\Pages;

use App\Filament\Resources\PlayerTeamResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPlayerTeams extends ListRecords
{
    protected static string $resource = PlayerTeamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/RaceResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RaceResource\Pages;
use App\Models\Race;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class RaceResource extends Resource
{
    protected static ?string $model = Race::class;

    protected static ?string $navigationIcon = 'heroicon-o-flag';

    protected static ?string $navigationLabel = 'Gare';

    protected static ?string $modelLabel = 'Gara';

    protected static ?string $pluralModelLabel = 'Gare';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nome Gara')
                    ->required()
                    ->maxLength(255),

                Forms\Components\DatePicker::make('date')
                    ->label('Data')
                    ->required(),

                Forms\Components\Select::make('type')
                    ->label('Tipo')
                    ->options([
                        'classica' => 'Classica',
                        'tappa' => 'Tappa',
                        'cronometro' => 'Cronometro',
                    ])
                    ->required(),

                Forms\Components\TextInput::make('lineup_size')
                    ->label('Corridori schierabili')
                    ->numeric()
                    ->default(9)
                    ->required(),

                Forms\Components\DateTimePicker::make('lineup_deadline')
                    ->label('Deadline formazione'),

                Forms\Components\Select::make('status')
                    ->label('Stato')
                    ->options([
                        'upcoming' => 'In arrivo',
                        'lineup_open' => 'Formazioni aperte',
                        'in_progress' => 'In corso',
                        'completed' => 'Completata',
                    ])
                    ->default('upcoming')
                    ->required(),

                Forms\Components\Textarea::make('description')
                    ->label('Descrizione')
                    ->rows(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('date')
                    ->label('Data')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match($state) {
                        'classica' => 'Classica',
                        'tappa' => 'Tappa',
                        'cronometro' => 'Cronometro',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('lineup_size')
                    ->label('Corridori'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Stato')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'upcoming' => 'warning',
                        'lineup_open' => 'success',
                        'in_progress' => 'info',
                        'completed' => 'gray',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match($state) {
                        'upcoming' => 'In arrivo',
                        'lineup_open' => 'Formazioni aperte',
                        'in_progress' => 'In corso',
                        'completed' => 'Completata',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('lineups_count')
                    ->label('Formazioni')
                    ->counts('lineups'),
            ])
            ->defaultSort('date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'upcoming' => 'In arrivo',
                        'lineup_open' => 'Formazioni aperte',
                        'in_progress' => 'In corso',
                        'completed' => 'Completata',
                    ]),
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'classica' => 'Classica',
                        'tappa' => 'Tappa',
                        'cronometro' => 'Cronometro',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('results')
                    ->label('Risultati')
                    ->icon('heroicon-o-trophy')
                    ->url(fn (Race $record): string => RaceResource::getUrl('results', ['record' => $record])),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRaces::route('/'),
            'create' => Pages\CreateRace::route('/create'),
            'edit' => Pages\EditRace::route('/{record}/edit'),
            'results' => Pages\ManageRaceResults::route('/{record}/results'),
        ];
    }
}

```

## `app/Filament/Resources/RaceResource/Pages/CreateRace.php`

```php
<?php

namespace App\Filament\Resources\RaceResource\Pages;

use App\Filament\Resources\RaceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRace extends CreateRecord
{
    protected static string $resource = RaceResource::class;
}

```

## `app/Filament/Resources/RaceResource/Pages/EditRace.php`

```php
<?php

namespace App\Filament\Resources\RaceResource\Pages;

use App\Filament\Resources\RaceResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRace extends EditRecord
{
    protected static string $resource = RaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/RaceResource/Pages/ListRaces.php`

```php
<?php

namespace App\Filament\Resources\RaceResource\Pages;

use App\Filament\Resources\RaceResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListRaces extends ListRecords
{
    protected static string $resource = RaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/RaceResource/Pages/ManageRaceResults.php`

```php
<?php

namespace App\Filament\Resources\RaceResource\Pages;

use App\Filament\Resources\RaceResource;
use App\Models\Race;
use App\Models\RaceResult;
use App\Models\Rider;
use App\Models\RaceCreditRule;
use App\Models\RaceLineup;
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

class ManageRaceResults extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;
    use WithFileUploads;

    protected static string $resource = RaceResource::class;

    protected static string $view = 'filament.resources.race-resource.pages.manage-race-results';

    public $csvFile;

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);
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
            $lineups = $this->record->lineups()->with(['playerTeam', 'riders'])->get();
            $creditsDistributed = 0;

            foreach ($lineups as $lineup) {
                $teamCredits = $lineup->calculateCreditsEarned();

                if ($teamCredits > 0) {
                    $lineup->playerTeam->addCredits($teamCredits);
                    $creditsDistributed += $teamCredits;
                }
            }

            // Imposta la gara come completata
            $this->record->status = 'completed';
            $this->record->save();

            DB::commit();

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
                ->label('Distribuisci Crediti')
                ->icon('heroicon-o-currency-euro')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Distribuisci Crediti')
                ->modalDescription('Questa azione calcolerà i crediti guadagnati da ogni squadra in base alla formazione schierata e li aggiungerà al loro budget. La gara verrà segnata come completata.')
                ->action(fn () => $this->distributeCredits()),
        ];
    }
}

```

## `app/Filament/Resources/RiderCategoryResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RiderCategoryResource\Pages;
use App\Filament\Resources\RiderCategoryResource\RelationManagers;
use App\Models\RiderCategory;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class RiderCategoryResource extends Resource
{
    protected static ?string $model = RiderCategory::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
{
    return $form
        ->schema([
        // 1. Aggiungiamo un campo di testo per il "nome"
        Forms\Components\TextInput::make('name')
            // 2. Lo rendiamo obbligatorio
            ->required()
            // 3. Ci assicuriamo che ogni nome sia unico
            ->unique(ignoreRecord: true)
            // 4. Impostiamo una lunghezza massima
            ->maxLength(255),
    ]);
}


public static function table(Table $table): Table
{
    return $table
        ->columns([
            // QUESTA È LA RIGA CHE MOSTRA IL NOME!
            Tables\Columns\TextColumn::make('name')
                ->searchable()
                ->sortable(),

            // Questa è opzionale, ma utile
            Tables\Columns\TextColumn::make('created_at')
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
        ->filters([
            // Nessun filtro per ora
        ])
        ->actions([
            // QUESTE RIGHE MOSTRANO I PULSANTI "MODIFICA" E "CANCELLA"
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make()
                ->before(function (Tables\Actions\DeleteAction $action, RiderCategory $record) {
                    $ridersCount = \App\Models\Rider::where('rider_category_id', $record->id)->count();
                    if ($ridersCount > 0) {
                        \Filament\Notifications\Notification::make()
                            ->title('Impossibile eliminare')
                            ->body("Questa categoria ha {$ridersCount} corridori associati. Rimuovi o sposta i corridori prima di eliminare la categoria.")
                            ->danger()
                            ->send();
                        $action->cancel();
                    }
                }),
        ])
        ->bulkActions([
            Tables\Actions\BulkActionGroup::make([
                Tables\Actions\DeleteBulkAction::make(),
            ]),
        ]);
}



    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRiderCategories::route('/'),
            'create' => Pages\CreateRiderCategory::route('/create'),
            'edit' => Pages\EditRiderCategory::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/RiderCategoryResource/Pages/CreateRiderCategory.php`

```php
<?php

namespace App\Filament\Resources\RiderCategoryResource\Pages;

use App\Filament\Resources\RiderCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateRiderCategory extends CreateRecord
{
    protected static string $resource = RiderCategoryResource::class;
}

```

## `app/Filament/Resources/RiderCategoryResource/Pages/EditRiderCategory.php`

```php
<?php

namespace App\Filament\Resources\RiderCategoryResource\Pages;

use App\Filament\Resources\RiderCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRiderCategory extends EditRecord
{
    protected static string $resource = RiderCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/RiderCategoryResource/Pages/ListRiderCategories.php`

```php
<?php

namespace App\Filament\Resources\RiderCategoryResource\Pages;

use App\Filament\Resources\RiderCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListRiderCategories extends ListRecords
{
    protected static string $resource = RiderCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/RiderResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RiderResource\Pages;
use App\Models\Rider;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class RiderResource extends Resource
{
    protected static ?string $model = Rider::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informazioni Base')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('real_team')
                            ->label('Team Reale')
                            ->maxLength(255),
                        Forms\Components\Select::make('rider_category_id')
                            ->label('Categoria')
                            ->relationship('category', 'name')
                            ->required(),
                    ])->columns(3),

                Forms\Components\Section::make('Valori')
                    ->schema([
                        Forms\Components\TextInput::make('initial_value')
                            ->label('Valore Base (originale)')
                            ->required()
                            ->numeric()
                            ->suffix('M')
                            ->default(0)
                            ->helperText('Valore di partenza del corridore'),
                        Forms\Components\TextInput::make('current_value')
                            ->label('Valore Corrente')
                            ->numeric()
                            ->suffix('M')
                            ->helperText('Valore attuale modificabile. Se vuoto, usa il valore base.')
                            ->placeholder(fn ($record) => $record?->initial_value ?? 'Stesso del base'),
                        Forms\Components\TextInput::make('purchase_price')
                            ->label('Prezzo Acquisto')
                            ->numeric()
                            ->suffix('M')
                            ->helperText('Prezzo pagato dalla squadra all\'asta')
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn ($record) => $record?->player_team_id !== null),
                    ])->columns(3),

                Forms\Components\Section::make('Contratto')
                    ->schema([
                        Forms\Components\TextInput::make('contract_years')
                            ->label('Durata Contratto (anni)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(10)
                            ->default(2),
                        Forms\Components\TextInput::make('contract_remaining_years')
                            ->label('Anni Rimanenti')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(10)
                            ->default(2),
                        Forms\Components\DatePicker::make('contract_start_date')
                            ->label('Data Inizio Contratto')
                            ->default(now()),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nome')
                    ->searchable(),
                Tables\Columns\TextColumn::make('real_team')
                    ->label('Team Reale')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('category.name')
                    ->label('Categoria')
                    ->sortable(),
                Tables\Columns\TextColumn::make('initial_value')
                    ->label('V.Base')
                    ->suffix('M')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('current_value')
                    ->label('Valore')
                    ->suffix('M')
                    ->sortable()
                    ->default(fn ($record) => $record->initial_value)
                    ->formatStateUsing(fn ($state, $record) => $state ?? $record->initial_value)
                    ->color(fn ($state, $record) =>
                        $state && $state != $record->initial_value
                            ? ($state > $record->initial_value ? 'success' : 'danger')
                            : null
                    ),
                Tables\Columns\TextColumn::make('contract_years')
                    ->label('Contratto')
                    ->suffix(' anni')
                    ->sortable()
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('contract_remaining_years')
                    ->label('Rimanenti')
                    ->suffix(' anni')
                    ->sortable()
                    ->placeholder('-')
                    ->color(fn ($state) => $state <= 1 ? 'danger' : ($state <= 2 ? 'warning' : 'success')),
                Tables\Columns\TextColumn::make('playerTeam.name')
                    ->label('Squadra Fantasy')
                    ->sortable()
                    ->searchable()
                    ->placeholder('Svincolato'),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRiders::route('/'),
            'create' => Pages\CreateRider::route('/create'),
            'edit' => Pages\EditRider::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/RiderResource/Pages/CreateRider.php`

```php
<?php

namespace App\Filament\Resources\RiderResource\Pages;

use App\Filament\Resources\RiderResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateRider extends CreateRecord
{
    protected static string $resource = RiderResource::class;
}

```

## `app/Filament/Resources/RiderResource/Pages/EditRider.php`

```php
<?php

namespace App\Filament\Resources\RiderResource\Pages;

use App\Filament\Resources\RiderResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRider extends EditRecord
{
    protected static string $resource = RiderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/RiderResource/Pages/ListRiders.php`

```php
<?php

namespace App\Filament\Resources\RiderResource\Pages;

use App\Filament\Resources\RiderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Forms\Components\FileUpload;
use App\Models\RiderCategory;
use App\Models\Rider;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;
use Exception;
use Livewire\WithFileUploads;

class ListRiders extends ListRecords
{
    use WithFileUploads;

    protected static string $resource = RiderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            Actions\Action::make('importRiders')
                ->label('Importa Corridori da CSV')
                ->color('primary')
                ->icon('heroicon-o-arrow-up-tray')
                ->form([
                    FileUpload::make('csv_file')
                        ->label('File CSV dei Corridori')
                        ->required()
                        ->acceptedFileTypes(['text/csv', 'text/plain'])
                        // QUESTA È LA MODIFICA CHIAVE
                        ->storeFiles(false),
                ])
                ->action(function (array $data) {
                    // ORA $data['csv_file'] CONTERRÀ UN OGGETTO TEMPORANEO
                    // DI CUI POSSIAMO LEGGERE IL PERCORSO REALE.

                    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file */
                    $file = $data['csv_file'];

                    // Usiamo getRealPath() che ora dovrebbe funzionare.
                    $filePath = $file->getRealPath();

                    if (($handle = fopen($filePath, 'r')) === FALSE) {
                        Notification::make()->title('Errore')->body('Impossibile aprire il file CSV.')->danger()->send();
                        return;
                    }

                    DB::beginTransaction();
                    try {
                        $header = fgetcsv($handle, 1000, ';');
                        $importedCount = 0;
                        $rowNumber = 1;

                        while (($row = fgetcsv($handle, 1000, ';')) !== FALSE) {
                            $rowNumber++;
                            if (count($header) !== count($row)) {
                                throw new Exception("Il numero di colonne alla riga {$rowNumber} non corrisponde all'intestazione.");
                            }
                            $rowData = array_combine($header, $row);

                            $fullName = trim($rowData['Cognome'] . ' ' . $rowData['Nome']);
                            $category = RiderCategory::firstOrCreate(['name' => trim($rowData['Categoria'])]);

                            // Prepara dati corridore
                            $riderData = [
                                'name' => $fullName,
                                'real_team' => trim($rowData['Team_Ufficiale'] ?? ''),
                                'rider_category_id' => $category->id,
                                'initial_value' => (int)trim($rowData['Prezzo']),
                            ];

                            // Aggiungi campi contratto se presenti nel CSV
                            if (isset($rowData['Contratto_Anni']) && $rowData['Contratto_Anni'] !== '') {
                                $riderData['contract_years'] = (int)trim($rowData['Contratto_Anni']);
                                $riderData['contract_remaining_years'] = (int)trim($rowData['Contratto_Anni']);
                            }
                            if (isset($rowData['Contratto_Rimanenti']) && $rowData['Contratto_Rimanenti'] !== '') {
                                $riderData['contract_remaining_years'] = (int)trim($rowData['Contratto_Rimanenti']);
                            }

                            Rider::create($riderData);

                            $importedCount++;
                        }

                        fclose($handle);
                        DB::commit();

                        Notification::make()
                            ->title('Importazione Completata')
                            ->body("{$importedCount} corridori sono stati importati con successo.")
                            ->success()
                            ->send();

                    } catch (Exception $e) {
                        DB::rollBack();
                        $errorMessage = "Errore durante l'importazione alla riga {$rowNumber}: " . $e->getMessage();
                        Notification::make()
                            ->title('Errore di Importazione')
                            ->body($errorMessage)
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}

```

## `app/Filament/Resources/SettingResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SettingResource\Pages;
use App\Models\Setting;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Services\SettingManager;

class SettingResource extends Resource
{
    protected static ?string $model = Setting::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $navigationLabel = 'Regole del Gioco';
    protected static ?string $modelLabel = 'Regola';
    protected static ?string $pluralModelLabel = 'Regole del Gioco';
    protected static ?string $navigationGroup = 'Amministrazione';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('key')
                    ->label('Regola')
                    ->disabled()
                    ->columnSpanFull(),
                Forms\Components\Textarea::make('value')
                    ->label('Valore')
                    ->required()
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Setting::whereIn('key', array_keys(SettingManager::$specialKeys)))
            ->columns([
                Tables\Columns\TextColumn::make('key')
                    ->label('Regola')
                    ->searchable(),
                Tables\Columns\TextColumn::make('description')
                    ->label('Descrizione')
                    ->getStateUsing(fn (Setting $record): string => SettingManager::$specialKeys[$record->key]['description'] ?? 'N/A')
                    ->wrap(),
                Tables\Columns\TextColumn::make('value')
                    ->label('Valore Attuale')
                    ->searchable(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('Modifica')
                    ->icon('heroicon-o-pencil-square'),
            ]);
    }

    /**
     * QUESTA È LA SEZIONE CORRETTA
     * Dobbiamo definire sia la pagina principale (index) che quella di modifica (edit).
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSettings::route('/'),
            // La riga 'edit' è fondamentale per far funzionare il pulsante "Modifica".
            'edit' => Pages\EditSetting::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/SettingResource/Pages/CreateSetting.php`

```php
<?php

namespace App\Filament\Resources\SettingResource\Pages;

use App\Filament\Resources\SettingResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateSetting extends CreateRecord
{
    protected static string $resource = SettingResource::class;
}

```

## `app/Filament/Resources/SettingResource/Pages/EditSetting.php`

```php
<?php

namespace App\Filament\Resources\SettingResource\Pages;

use App\Filament\Resources\SettingResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetting extends EditRecord
{
    protected static string $resource = SettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/SettingResource/Pages/ListSettings.php`

```php
<?php

namespace App\Filament\Resources\SettingResource\Pages;

use App\Filament\Resources\SettingResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListSettings extends ListRecords
{
    protected static string $resource = SettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/TradeResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TradeResource\Pages;
use App\Models\Trade;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class TradeResource extends Resource
{
    protected static ?string $model = Trade::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationLabel = 'Scambi';

    protected static ?string $modelLabel = 'Scambio';

    protected static ?string $pluralModelLabel = 'Scambi';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('offering_team_id')
                    ->relationship('offeringTeam', 'name')
                    ->label('Squadra Proponente')
                    ->disabled(),
                Forms\Components\Select::make('receiving_team_id')
                    ->relationship('receivingTeam', 'name')
                    ->label('Squadra Destinataria')
                    ->disabled(),
                Forms\Components\TextInput::make('money_adjustment')
                    ->label('Compenso')
                    ->numeric()
                    ->disabled(),
                Forms\Components\Select::make('status')
                    ->options([
                        'pending' => 'In attesa',
                        'accepted' => 'Accettato',
                        'rejected' => 'Rifiutato',
                        'cancelled' => 'Annullato',
                    ])
                    ->label('Stato'),
                Forms\Components\Textarea::make('rejection_reason')
                    ->label('Motivo Rifiuto')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                Tables\Columns\TextColumn::make('offeringTeam.name')
                    ->label('Da')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('receivingTeam.name')
                    ->label('A')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('offeredRiders.name')
                    ->label('Corridori Offerti')
                    ->listWithLineBreaks()
                    ->bulleted(),
                Tables\Columns\TextColumn::make('requestedRiders.name')
                    ->label('Corridori Richiesti')
                    ->listWithLineBreaks()
                    ->bulleted(),
                Tables\Columns\TextColumn::make('money_adjustment')
                    ->label('Compenso')
                    ->suffix('M')
                    ->sortable(),
                Tables\Columns\BadgeColumn::make('status')
                    ->label('Stato')
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'accepted',
                        'danger' => 'rejected',
                        'gray' => 'cancelled',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'In attesa',
                        'accepted' => 'Accettato',
                        'rejected' => 'Rifiutato',
                        'cancelled' => 'Annullato',
                        default => $state,
                    }),
                Tables\Columns\TextColumn::make('rejection_reason')
                    ->label('Motivo Rifiuto')
                    ->limit(50)
                    ->tooltip(function ($record) {
                        return $record->rejection_reason;
                    })
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Data Proposta')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Ultimo Aggiornamento')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => 'In attesa',
                        'accepted' => 'Accettato',
                        'rejected' => 'Rifiutato',
                        'cancelled' => 'Annullato',
                    ])
                    ->label('Stato'),
                Tables\Filters\SelectFilter::make('offering_team_id')
                    ->relationship('offeringTeam', 'name')
                    ->label('Squadra Proponente'),
                Tables\Filters\SelectFilter::make('receiving_team_id')
                    ->relationship('receivingTeam', 'name')
                    ->label('Squadra Destinataria'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTrades::route('/'),
            'view' => Pages\ViewTrade::route('/{record}'),
            'edit' => Pages\EditTrade::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/TradeResource/Pages/EditTrade.php`

```php
<?php

namespace App\Filament\Resources\TradeResource\Pages;

use App\Filament\Resources\TradeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTrade extends EditRecord
{
    protected static string $resource = TradeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/TradeResource/Pages/ListTrades.php`

```php
<?php

namespace App\Filament\Resources\TradeResource\Pages;

use App\Filament\Resources\TradeResource;
use Filament\Resources\Pages\ListRecords;

class ListTrades extends ListRecords
{
    protected static string $resource = TradeResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}

```

## `app/Filament/Resources/TradeResource/Pages/ViewTrade.php`

```php
<?php

namespace App\Filament\Resources\TradeResource\Pages;

use App\Filament\Resources\TradeResource;
use Filament\Resources\Pages\ViewRecord;

class ViewTrade extends ViewRecord
{
    protected static string $resource = TradeResource::class;
}

```

## `app/Filament/Resources/UserResource.php`

```php
<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->required(),
                Forms\Components\TextInput::make('email')
                    ->email()
                    ->required(),
                Forms\Components\DateTimePicker::make('email_verified_at'),
                Forms\Components\TextInput::make('password')
                    ->password()
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('email_verified_at')
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}

```

## `app/Filament/Resources/UserResource/Pages/CreateUser.php`

```php
<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}

```

## `app/Filament/Resources/UserResource/Pages/EditUser.php`

```php
<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

```

## `app/Filament/Resources/UserResource/Pages/ListUsers.php`

```php
<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

```


# 7. Rotte

## `routes/web.php`

```php
<?php
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PlayerTeamController;
use App\Http\Controllers\RaceController;
use Illuminate\Support\Facades\Auth;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    $team = Auth::user()->playerTeam()->with('riders.category')->first();
    return view('dashboard', ['team' => $team]);
})->middleware(['auth', 'verified', 'has.team'])->name('dashboard');


Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Rotte per la creazione della squadra
    Route::get('/create-team', [PlayerTeamController::class, 'create'])->name('player-team.create');
    Route::post('/create-team', [PlayerTeamController::class, 'store'])->name('player-team.store');

    // Rotte per l'asta
    Route::get('/auction', [PlayerTeamController::class, 'showAuction'])->name('auction.show');
    Route::post('/auction/buy/{rider}', [PlayerTeamController::class, 'buyRider'])->name('auction.buy');

    // Rotta per lo svincolo
    Route::post('/roster/release/{rider}', [PlayerTeamController::class, 'releaseRider'])->name('roster.release');

    // Rotta per il mercato
    Route::get('/market', [PlayerTeamController::class, 'showMarket'])->name('market.show')->middleware('has.team');
    
    // Rotte per gestione scambi
    Route::post('/market/accept/{trade}', [PlayerTeamController::class, 'acceptTrade'])
        ->name('market.accept')
        ->middleware('has.team');
        
    Route::post('/market/reject/{trade}', [PlayerTeamController::class, 'rejectTrade'])
        ->name('market.reject')
        ->middleware('has.team');
        
Route::post('/market/cancel/{trade}', [PlayerTeamController::class, 'cancelTrade'])
        ->name('market.cancel')
        ->middleware('has.team');
    
// Rotta per storico scambi
    Route::get('/market/history', [PlayerTeamController::class, 'showHistory'])
        ->name('market.history')
        ->middleware('has.team');
    
    // Rotta per statistiche squadra
    Route::get('/statistics', [PlayerTeamController::class, 'showStatistics'])
        ->name('statistics.show')
        ->middleware('has.team');

    // Rotte per le gare
    Route::middleware('has.team')->group(function () {
        Route::get('/races', [RaceController::class, 'index'])->name('races.index');
        Route::get('/races/{race}', [RaceController::class, 'show'])->name('races.show');
        Route::get('/races/{race}/lineup', [RaceController::class, 'lineup'])->name('races.lineup');
        Route::post('/races/{race}/lineup', [RaceController::class, 'saveLineup'])->name('races.lineup.save');
        Route::get('/races/{race}/standings', [RaceController::class, 'standings'])->name('races.standings');
    });

    // Rotte per la classifica generale
    Route::middleware('has.team')->group(function () {
        Route::get('/leaderboard', [PlayerTeamController::class, 'showLeaderboard'])->name('leaderboard.index');
        Route::get('/leaderboard/team/{team}', [PlayerTeamController::class, 'showTeamHistory'])->name('leaderboard.team');
    });

});

require __DIR__.'/auth.php';
```


# 8. Migrations (database/migrations)

## `database/migrations/2026_01_18_171820_create_rider_categories_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Questo metodo viene eseguito quando lanci `php artisan migrate`.
     * Definisce la struttura della nostra tabella.
     */
    public function up(): void
    {
        Schema::create('rider_categories', function (Blueprint $table) {
            $table->id(); // Colonna ID auto-incrementante
            $table->string('name')->unique(); // Colonna per il nome della categoria (es. 'GC', 'Velocista')
            
            // QUESTA È LA RIGA CHE ABBIAMO AGGIUNTO
            // Crea una colonna di tipo stringa per la descrizione.
            // ->nullable() la rende opzionale, quindi non darà errore se non la forniamo.
            $table->string('description')->nullable(); 
            
            $table->timestamps(); // Colonne 'created_at' e 'updated_at'
        });
    }

    /**
     * Reverse the migrations.
     *
     * Questo metodo viene eseguito quando lanci `php artisan migrate:rollback`.
     * Dice a Laravel come cancellare la tabella.
     */
    public function down(): void
    {
        Schema::dropIfExists('rider_categories');
    }
};

```

## `database/migrations/2026_01_18_171833_create_riders_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Tollerante a un deploy precedente interrotto: se la tabella esiste
        // già (creata prima che il vincolo verso player_teams fallisse su
        // MySQL), non va ricreata.
        if (Schema::hasTable('riders')) {
            return;
        }

        Schema::create('riders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            
            // QUESTA È LA RIGA CORRETTA
            $table->string('team_name')->nullable(); // Nome della squadra reale del corridore (opzionale)
            
            $table->integer('initial_value'); // Valore in fantamilioni

            $table->foreignId('rider_category_id')->constrained('rider_categories');
            
            // Il vincolo verso player_teams viene aggiunto nella migration
            // create_player_teams_table: quella tabella non esiste ancora qui
            // e MySQL rifiuta foreign key verso tabelle inesistenti.
            $table->foreignId('player_team_id')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('riders');
    }
};

```

## `database/migrations/2026_01_18_171844_create_teams_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    // In ..._create_teams_table.php

public function up(): void
{
    Schema::create('teams', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->constrained('users');
        $table->string('name')->unique();
        $table->unsignedInteger('budget')->default(0); // Budget in fantamilioni
        $table->timestamps();
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};

```

## `database/migrations/2026_01_18_171855_create_rosters_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    // In ..._create_rosters_table.php

public function up(): void
{
    Schema::create('rosters', function (Blueprint $table) {
        $table->id();
        $table->foreignId('team_id')->constrained('teams');
        $table->foreignId('rider_id')->constrained('riders');
        $table->unsignedInteger('purchase_value'); // Valore a cui è stato comprato
        $table->unsignedTinyInteger('contract_years_left')->default(3); // Per Fase 2
        $table->timestamps();

        // Impedisce di aggiungere lo stesso corridore due volte alla stessa squadra
        $table->unique(['team_id', 'rider_id']);
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rosters');
    }
};

```

## `database/migrations/2026_01_18_171910_create_races_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    // In ..._create_races_table.php

public function up(): void
{
    Schema::create('races', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->date('date');
        $table->string('type'); // Es. "Corsa di un giorno", "Corsa a tappe"
        $table->timestamps();
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('races');
    }
};

```

## `database/migrations/2026_01_18_171922_create_race_lineups_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('race_lineups', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('race_lineups');
    }
};

```

## `database/migrations/2026_01_18_171933_create_race_results_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('race_results', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('race_results');
    }
};

```

## `database/migrations/2026_01_19_190307_create_auctions_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    // In ..._create_auctions_table.php

public function up(): void
{
    Schema::create('auctions', function (Blueprint $table) {
        $table->id();
        $table->string('name'); // Es. "Asta Iniziale 2026"
        $table->string('type'); // "initial" o "repair"
        $table->dateTime('starts_at'); // Data e ora di inizio
        $table->dateTime('ends_at');   // Data e ora di fine
        $table->string('status')->default('scheduled'); // scheduled, open, closed
        $table->timestamps();
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('auctions');
    }
};

```

## `database/migrations/2026_01_19_203520_create_player_teams_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
  // In ..._create_player_teams_table.php

public function up(): void
{
    Schema::create('player_teams', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->constrained()->onDelete('cascade');
        $table->string('name')->unique();
        $table->integer('balance'); // Saldo in fantamilioni
        $table->timestamps();
    });

    // Aggiunge il vincolo rimandato dalla migration create_riders_table
    // (riders viene creata prima di player_teams)
    Schema::table('riders', function (Blueprint $table) {
        $table->foreign('player_team_id')->references('id')->on('player_teams');
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->dropForeign(['player_team_id']);
        });

        Schema::dropIfExists('player_teams');
    }
};

```

## `database/migrations/2026_01_20_111842_create_settings_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Il nome della classe corrisponde al nome del file
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Questo metodo crea la tabella 'settings' nel database.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); // Colonna ID
            
            // Colonna 'key' per il nome dell'impostazione (es. 'initial_budget').
            // ->unique() assicura che non ci siano due impostazioni con lo stesso nome.
            $table->string('key')->unique(); 
            
            // Colonna 'value' per il valore dell'impostazione.
            // ->nullable() permette che un'impostazione possa non avere un valore.
            $table->text('value')->nullable(); 
            
            $table->timestamps(); // Colonne 'created_at' e 'updated_at'
        });
    }

    /**
     * Reverse the migrations.
     *
     * Questo metodo cancella la tabella se eseguiamo un rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};

```

## `database/migrations/2026_01_20_135453_create_trades_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offering_team_id')->constrained('player_teams');
            $table->foreignId('receiving_team_id')->constrained('player_teams');
            $table->integer('money_adjustment')->default(0);
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};

```

## `database/migrations/2026_01_20_135542_create_rider_trade_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rider_trade', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_id')->constrained('trades')->onDelete('cascade');
            $table->foreignId('rider_id')->constrained('riders')->onDelete('cascade');
            $table->string('direction');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_trade');
    }
};

```

## `database/migrations/2026_01_26_192547_add_parent_trade_id_to_trades_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            //
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            //
        });
    }
};

```

## `database/migrations/2026_02_06_220000_update_races_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('races', function (Blueprint $table) {
            $table->integer('lineup_size')->default(9); // Numero corridori schierabili
            $table->dateTime('lineup_deadline')->nullable(); // Deadline per schierare la formazione
            $table->enum('status', ['upcoming', 'lineup_open', 'in_progress', 'completed'])->default('upcoming');
            $table->text('description')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('races', function (Blueprint $table) {
            $table->dropColumn(['lineup_size', 'lineup_deadline', 'status', 'description']);
        });
    }
};

```

## `database/migrations/2026_02_06_220001_update_race_lineups_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_lineups', function (Blueprint $table) {
            $table->foreignId('race_id')->constrained()->onDelete('cascade');
            $table->foreignId('player_team_id')->constrained()->onDelete('cascade');

            // Una squadra può avere una sola formazione per gara
            $table->unique(['race_id', 'player_team_id']);
        });

        // Tabella pivot per i corridori nella formazione
        Schema::create('race_lineup_rider', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_lineup_id')->constrained()->onDelete('cascade');
            $table->foreignId('rider_id')->constrained()->onDelete('cascade');
            $table->timestamps();

            // Un corridore può essere schierato una sola volta per formazione
            $table->unique(['race_lineup_id', 'rider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_lineup_rider');

        Schema::table('race_lineups', function (Blueprint $table) {
            $table->dropForeign(['race_id']);
            $table->dropForeign(['player_team_id']);
            $table->dropUnique(['race_id', 'player_team_id']);
            $table->dropColumn(['race_id', 'player_team_id']);
        });
    }
};

```

## `database/migrations/2026_02_06_220002_update_race_results_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_results', function (Blueprint $table) {
            $table->foreignId('race_id')->constrained()->onDelete('cascade');
            $table->foreignId('rider_id')->constrained()->onDelete('cascade');
            $table->integer('position'); // Posizione in classifica (1, 2, 3, ...)
            $table->integer('credits_earned')->default(0); // Crediti guadagnati

            // Un corridore può avere un solo risultato per gara
            $table->unique(['race_id', 'rider_id']);
        });
    }

    public function down(): void
    {
        Schema::table('race_results', function (Blueprint $table) {
            $table->dropForeign(['race_id']);
            $table->dropForeign(['rider_id']);
            $table->dropUnique(['race_id', 'rider_id']);
            $table->dropColumn(['race_id', 'rider_id', 'position', 'credits_earned']);
        });
    }
};

```

## `database/migrations/2026_02_06_220003_create_race_credit_rules_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabella per definire i crediti per ogni posizione
        Schema::create('race_credit_rules', function (Blueprint $table) {
            $table->id();
            $table->string('race_type'); // classica, tappa, cronometro, etc.
            $table->integer('position'); // 1, 2, 3, ...
            $table->integer('credits'); // Crediti assegnati
            $table->timestamps();

            $table->unique(['race_type', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_credit_rules');
    }
};

```

## `database/migrations/2026_03_30_181823_add_rejection_reason_to_trades_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trades', function (Blueprint $table) {
            $table->dropColumn('rejection_reason');
        });
    }
};

```

## `database/migrations/2026_03_30_184238_add_contract_fields_to_riders_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->integer('contract_years')->nullable()->after('initial_value');
            $table->integer('contract_remaining_years')->nullable()->after('contract_years');
            $table->date('contract_start_date')->nullable()->after('contract_remaining_years');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->dropColumn(['contract_years', 'contract_remaining_years', 'contract_start_date']);
        });
    }
};

```

## `database/migrations/2026_03_31_113610_add_current_value_to_riders_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            // Valore corrente (può essere modificato manualmente)
            $table->integer('current_value')->nullable()->after('initial_value');
            // Prezzo di acquisto effettivo (pagato dalla squadra)
            $table->integer('purchase_price')->nullable()->after('current_value');
        });

        // Inizializza current_value con initial_value per i corridori esistenti
        DB::statement('UPDATE riders SET current_value = initial_value WHERE current_value IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->dropColumn(['current_value', 'purchase_price']);
        });
    }
};

```

## `database/migrations/2026_03_31_120000_rename_team_name_to_real_team.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            // Rinomina team_name in real_team per consistenza con il modello
            $table->renameColumn('team_name', 'real_team');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            $table->renameColumn('real_team', 'team_name');
        });
    }
};

```


# 9. Seeders (database/seeders)

## `database/seeders/DatabaseSeeder.php`

```php
<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Questo è il seeder "principale" che orchestra tutti gli altri.
     * L'ordine in cui vengono chiamati i seeder può essere importante.
     */
    public function run(): void
    {
        // Usiamo un singolo array per chiamare tutti i seeder necessari.
        $this->call([
            // 1. Crea le categorie di corridori (GC, Velocista, etc.)
            RiderCategorySeeder::class,

            // 2. Crea l'utente amministratore di default
            AdminUserSeeder::class,

            // 3. (NUOVO) Crea le impostazioni di gioco di default (initial_budget, etc.)
            SettingSeeder::class,
        ]);
    }
}

```

## `database/seeders/RiderCategorySeeder.php`

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RiderCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            ['name' => 'GC', 'description' => 'Corridori per la classifica generale'],
            ['name' => 'Velocista', 'description' => 'Corridori per gli sprint'],
            ['name' => 'Scalatore', 'description' => 'Corridori per le tappe di montagna'],
            ['name' => 'Passista', 'description' => 'Corridori per le tappe pianeggianti e cronometro'],
            ['name' => 'Altro', 'description' => 'Corridori con altre specialità'],
        ];

        // Inserisce le categorie solo se non esistono già (firstOrCreate):
        // TRUNCATE fallirebbe su MySQL/Postgres quando la tabella è
        // referenziata dai corridori, e cancellerebbe dati in produzione.
        foreach ($categories as $category) {
            DB::table('rider_categories')->updateOrInsert(
                ['name' => $category['name']],
                $category
            );
        }
    }
}

```

## `database/seeders/AdminUserSeeder.php`

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash; // Importante per la password
use App\Models\User; // Importa il modello User

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Email e password configurabili via ADMIN_EMAIL / ADMIN_PASSWORD nel .env
        $email = config('app.admin_email');
        $password = config('app.admin_password');

        // Controlla se l'utente admin esiste già per evitare duplicati
        if (!User::where('email', $email)->exists()) {

            User::create([
                'name' => 'Admin',
                'email' => $email,
                'password' => Hash::make($password),
            ]);

        }
    }
}


```

## `database/seeders/SettingSeeder.php`

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Services\SettingManager; // Importiamo il nostro gestore di impostazioni

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Questo metodo viene eseguito da `db:seed` e si assicura
     * che tutte le impostazioni di gioco di base esistano nel database.
     */
    public function run(): void
    {
        // Chiamiamo il metodo statico che abbiamo creato in precedenza.
        // Questo metodo controlla ogni chiave nell'array 'specialKeys'
        // e la crea nel database se non esiste già.
        // È un modo pulito e centralizzato per gestire le impostazioni di default.
        SettingManager::ensureSpecialKeysExist();
    }
}

```

## `database/seeders/RaceCreditRuleSeeder.php`

```php
<?php

namespace Database\Seeders;

use App\Models\RaceCreditRule;
use Illuminate\Database\Seeder;

class RaceCreditRuleSeeder extends Seeder
{
    public function run(): void
    {
        // Crediti per classiche
        $classicaCredits = [
            1 => 100,
            2 => 80,
            3 => 70,
            4 => 60,
            5 => 55,
            6 => 50,
            7 => 45,
            8 => 40,
            9 => 35,
            10 => 30,
            11 => 25,
            12 => 22,
            13 => 20,
            14 => 18,
            15 => 16,
            16 => 14,
            17 => 12,
            18 => 10,
            19 => 8,
            20 => 6,
        ];

        foreach ($classicaCredits as $position => $credits) {
            RaceCreditRule::updateOrCreate(
                ['race_type' => 'classica', 'position' => $position],
                ['credits' => $credits]
            );
        }

        // Crediti per tappe (leggermente inferiori)
        $tappaCredits = [
            1 => 50,
            2 => 40,
            3 => 35,
            4 => 30,
            5 => 27,
            6 => 25,
            7 => 22,
            8 => 20,
            9 => 17,
            10 => 15,
            11 => 12,
            12 => 10,
            13 => 9,
            14 => 8,
            15 => 7,
            16 => 6,
            17 => 5,
            18 => 4,
            19 => 3,
            20 => 2,
        ];

        foreach ($tappaCredits as $position => $credits) {
            RaceCreditRule::updateOrCreate(
                ['race_type' => 'tappa', 'position' => $position],
                ['credits' => $credits]
            );
        }

        // Crediti per cronometro
        $cronoCredits = [
            1 => 40,
            2 => 32,
            3 => 28,
            4 => 24,
            5 => 22,
            6 => 20,
            7 => 18,
            8 => 16,
            9 => 14,
            10 => 12,
        ];

        foreach ($cronoCredits as $position => $credits) {
            RaceCreditRule::updateOrCreate(
                ['race_type' => 'cronometro', 'position' => $position],
                ['credits' => $credits]
            );
        }
    }
}

```


# 10. Test automatici (tests/Feature)

## `tests/Feature/BuyRiderTest.php`

```php
<?php

namespace Tests\Feature;

use App\Models\Auction;
use App\Models\PlayerTeam;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuyRiderTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private PlayerTeam $team;
    private RiderCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->team = PlayerTeam::create([
            'user_id' => $this->user->id,
            'name' => 'Test Team',
            'balance' => 100,
        ]);
        $this->category = RiderCategory::create(['name' => 'GC']);
    }

    private function makeFreeRider(int $value = 50): Rider
    {
        return Rider::create([
            'name' => 'Test Rider ' . uniqid(),
            'rider_category_id' => $this->category->id,
            'initial_value' => $value,
        ]);
    }

    public function test_player_can_buy_a_free_rider(): void
    {
        $rider = $this->makeFreeRider(50);

        $response = $this->actingAs($this->user)
            ->post(route('auction.buy', $rider));

        $response->assertSessionHas('status');
        $this->assertEquals($this->team->id, $rider->fresh()->player_team_id);
        $this->assertEquals(50, $this->team->fresh()->balance);
        $this->assertEquals(50, $rider->fresh()->purchase_price);
        $this->assertNotNull($rider->fresh()->contract_years);
    }

    public function test_purchase_uses_current_value_when_set(): void
    {
        $rider = $this->makeFreeRider(50);
        $rider->update(['current_value' => 80]);

        $this->actingAs($this->user)->post(route('auction.buy', $rider));

        $this->assertEquals(80, $rider->fresh()->purchase_price);
        $this->assertEquals(20, $this->team->fresh()->balance);
    }

    public function test_cannot_buy_rider_already_owned(): void
    {
        $otherTeam = PlayerTeam::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Other Team',
            'balance' => 100,
        ]);
        $rider = $this->makeFreeRider(50);
        $rider->update(['player_team_id' => $otherTeam->id]);

        $response = $this->actingAs($this->user)
            ->post(route('auction.buy', $rider));

        $response->assertSessionHas('error');
        $this->assertEquals($otherTeam->id, $rider->fresh()->player_team_id);
        $this->assertEquals(100, $this->team->fresh()->balance);
    }

    public function test_cannot_buy_rider_with_insufficient_budget(): void
    {
        $rider = $this->makeFreeRider(150);

        $response = $this->actingAs($this->user)
            ->post(route('auction.buy', $rider));

        $response->assertSessionHas('error');
        $this->assertNull($rider->fresh()->player_team_id);
        $this->assertEquals(100, $this->team->fresh()->balance);
    }

    public function test_cannot_exceed_category_limit(): void
    {
        // Il default di max_gc è 8: riempie la rosa fino al limite
        for ($i = 0; $i < 8; $i++) {
            Rider::create([
                'name' => "Owned Rider {$i}",
                'rider_category_id' => $this->category->id,
                'initial_value' => 1,
                'player_team_id' => $this->team->id,
            ]);
        }

        $rider = $this->makeFreeRider(10);

        $response = $this->actingAs($this->user)
            ->post(route('auction.buy', $rider));

        $response->assertSessionHas('error');
        $this->assertNull($rider->fresh()->player_team_id);
    }

    public function test_repair_auction_assigns_repair_contract_duration(): void
    {
        Auction::create([
            'name' => 'Asta Riparazione',
            'type' => 'repair',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'status' => 'open',
        ]);

        $rider = $this->makeFreeRider(50);

        $this->actingAs($this->user)->post(route('auction.buy', $rider));

        // Default contract_duration_repair = 1.5 → cast (int) = 1
        $this->assertEquals(1, $rider->fresh()->contract_years);
    }

    public function test_user_without_team_is_redirected(): void
    {
        $userWithoutTeam = User::factory()->create();
        $rider = $this->makeFreeRider(50);

        $response = $this->actingAs($userWithoutTeam)
            ->post(route('auction.buy', $rider));

        $response->assertRedirect(route('player-team.create'));
        $this->assertNull($rider->fresh()->player_team_id);
    }
}

```

## `tests/Feature/TradeTest.php`

```php
<?php

namespace Tests\Feature;

use App\Livewire\CreateTradeForm;
use App\Models\PlayerTeam;
use App\Models\Rider;
use App\Models\RiderCategory;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TradeTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;
    private User $userB;
    private PlayerTeam $teamA;
    private PlayerTeam $teamB;
    private RiderCategory $category;
    private Rider $riderA;
    private Rider $riderB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create();
        $this->userB = User::factory()->create();

        $this->teamA = PlayerTeam::create([
            'user_id' => $this->userA->id,
            'name' => 'Team A',
            'balance' => 100,
        ]);
        $this->teamB = PlayerTeam::create([
            'user_id' => $this->userB->id,
            'name' => 'Team B',
            'balance' => 100,
        ]);

        $this->category = RiderCategory::create(['name' => 'GC']);

        $this->riderA = Rider::create([
            'name' => 'Rider of A',
            'rider_category_id' => $this->category->id,
            'initial_value' => 30,
            'player_team_id' => $this->teamA->id,
        ]);
        $this->riderB = Rider::create([
            'name' => 'Rider of B',
            'rider_category_id' => $this->category->id,
            'initial_value' => 40,
            'player_team_id' => $this->teamB->id,
        ]);
    }

    /**
     * Crea uno scambio pendente: A offre riderA, chiede riderB.
     */
    private function makePendingTrade(int $moneyAdjustment = 0): Trade
    {
        $trade = Trade::create([
            'offering_team_id' => $this->teamA->id,
            'receiving_team_id' => $this->teamB->id,
            'money_adjustment' => $moneyAdjustment,
            'status' => 'pending',
        ]);
        $trade->riders()->attach($this->riderA->id, ['direction' => 'offering']);
        $trade->riders()->attach($this->riderB->id, ['direction' => 'receiving']);

        return $trade;
    }

    public function test_accepting_trade_swaps_riders(): void
    {
        $trade = $this->makePendingTrade();

        $response = $this->actingAs($this->userB)
            ->post(route('market.accept', $trade));

        $response->assertSessionHas('status');
        $this->assertEquals('accepted', $trade->fresh()->status);
        $this->assertEquals($this->teamB->id, $this->riderA->fresh()->player_team_id);
        $this->assertEquals($this->teamA->id, $this->riderB->fresh()->player_team_id);
    }

    public function test_accepting_trade_transfers_credits(): void
    {
        // money_adjustment > 0: chi accetta (B) paga, chi propone (A) riceve
        $trade = $this->makePendingTrade(20);

        $this->actingAs($this->userB)->post(route('market.accept', $trade));

        $this->assertEquals(120, $this->teamA->fresh()->balance);
        $this->assertEquals(80, $this->teamB->fresh()->balance);
    }

    public function test_cannot_accept_trade_addressed_to_another_team(): void
    {
        $trade = $this->makePendingTrade();

        $response = $this->actingAs($this->userA)
            ->post(route('market.accept', $trade));

        $response->assertSessionHas('error');
        $this->assertEquals('pending', $trade->fresh()->status);
    }

    public function test_cannot_accept_trade_twice(): void
    {
        $trade = $this->makePendingTrade(20);

        $this->actingAs($this->userB)->post(route('market.accept', $trade));
        $response = $this->actingAs($this->userB)->post(route('market.accept', $trade));

        $response->assertSessionHas('error');
        // I saldi devono riflettere UN solo trasferimento
        $this->assertEquals(120, $this->teamA->fresh()->balance);
        $this->assertEquals(80, $this->teamB->fresh()->balance);
    }

    public function test_cannot_accept_trade_when_offered_rider_was_sold(): void
    {
        $trade = $this->makePendingTrade();

        // Il corridore offerto non appartiene più alla squadra proponente
        $this->riderA->update(['player_team_id' => null]);

        $response = $this->actingAs($this->userB)
            ->post(route('market.accept', $trade));

        $response->assertSessionHas('error');
        $this->assertEquals('pending', $trade->fresh()->status);
        $this->assertEquals($this->teamB->id, $this->riderB->fresh()->player_team_id);
    }

    public function test_trade_form_rejects_negative_credits(): void
    {
        Livewire::actingAs($this->userA)
            ->test(CreateTradeForm::class)
            ->set('selectedTeamId', $this->teamB->id)
            ->set('requestedRiderIds', [$this->riderB->id])
            ->set('moneyRequest', -50)
            ->call('submitTrade');

        $this->assertEquals(0, Trade::count());
    }

    public function test_trade_form_rejects_riders_not_owned_by_proposer(): void
    {
        Livewire::actingAs($this->userA)
            ->test(CreateTradeForm::class)
            ->set('selectedTeamId', $this->teamB->id)
            // Prova a offrire il corridore di B come se fosse suo
            ->set('offeredRiderIds', [$this->riderB->id])
            ->call('submitTrade');

        $this->assertEquals(0, Trade::count());
    }

    public function test_trade_form_creates_pending_trade(): void
    {
        Livewire::actingAs($this->userA)
            ->test(CreateTradeForm::class)
            ->set('selectedTeamId', $this->teamB->id)
            ->set('offeredRiderIds', [$this->riderA->id])
            ->set('requestedRiderIds', [$this->riderB->id])
            ->call('submitTrade');

        $this->assertEquals(1, Trade::count());
        $trade = Trade::first();
        $this->assertEquals('pending', $trade->status);
        $this->assertEquals($this->teamA->id, $trade->offering_team_id);
        $this->assertEquals($this->teamB->id, $trade->receiving_team_id);
    }
}

```

## `tests/Feature/AuctionStatusTest.php`

```php
<?php

namespace Tests\Feature;

use App\Models\Auction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuctionStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_auction_opens_automatically_when_start_time_passes(): void
    {
        $auction = Auction::create([
            'name' => 'Asta Test',
            'type' => 'initial',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'status' => 'scheduled',
        ]);

        $active = Auction::active();

        $this->assertNotNull($active);
        $this->assertEquals($auction->id, $active->id);
        $this->assertEquals('open', $auction->fresh()->status);
    }

    public function test_open_auction_closes_automatically_when_end_time_passes(): void
    {
        $auction = Auction::create([
            'name' => 'Asta Scaduta',
            'type' => 'initial',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subMinute(),
            'status' => 'open',
        ]);

        $active = Auction::active();

        $this->assertNull($active);
        $this->assertEquals('closed', $auction->fresh()->status);
    }

    public function test_future_auction_stays_scheduled(): void
    {
        $auction = Auction::create([
            'name' => 'Asta Futura',
            'type' => 'repair',
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(3),
            'status' => 'scheduled',
        ]);

        $active = Auction::active();

        $this->assertNull($active);
        $this->assertEquals('scheduled', $auction->fresh()->status);
    }
}

```


# 11. Viste (resources/views)

## `resources/views/dashboard.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Dashboard: {{ $team->name }}
            </h2>
            <div class="text-lg font-bold">
                Budget: {{ $team->balance }}
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">

                    {{-- Sezione per mostrare messaggi di successo o errore --}}
                    @if (session('status'))
                        <div class="mb-4 p-4 text-sm text-green-700 bg-green-100 rounded-lg" role="alert">
                            {{ session('status') }}
                        </div>
                    @endif
                    @if (session('error'))
                        <div class="mb-4 p-4 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                            {{ session('error') }}
                        </div>
                    @endif

                    <h3 class="text-lg font-medium">La Mia Rosa</h3>
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Categoria</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valore</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contratto</th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rimanenti</th>
                                    <th scope="col" class="relative px-6 py-3">
                                        <span class="sr-only">Azione</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse ($team->riders as $rider)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">{{ $rider->name }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $rider->category->name ?? 'N/A' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            @php
                                                $effectiveValue = $rider->current_value ?? $rider->initial_value;
                                            @endphp
                                            <span class="text-gray-700 font-medium">{{ $effectiveValue }}M</span>
                                            @if($rider->purchase_price && $rider->purchase_price != $effectiveValue)
                                                <span class="text-xs text-gray-400 ml-1">(pagato: {{ $rider->purchase_price }}M)</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            @if($rider->contract_years)
                                                {{ $rider->contract_years }} anni
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            @if($rider->contract_remaining_years !== null)
                                                <span class="px-2 py-1 rounded-full text-xs font-semibold
                                                    @if($rider->contract_remaining_years <= 1) bg-red-100 text-red-800
                                                    @elseif($rider->contract_remaining_years <= 2) bg-yellow-100 text-yellow-800
                                                    @else bg-green-100 text-green-800
                                                    @endif">
                                                    {{ $rider->contract_remaining_years }} anni
                                                </span>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <form method="POST" action="{{ route('roster.release', $rider) }}" onsubmit="return confirm('Sei sicuro di voler svincolare {{ addslashes($rider->name) }}?');">
                                                @csrf
                                                <x-danger-button>Svincola</x-danger-button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">
                                            Non hai ancora acquistato nessun corridore. Vai all'asta!
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

```

## `resources/views/welcome.blade.php`

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        <!-- Styles / Scripts -->
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                /*! tailwindcss v4.0.7 | MIT License | https://tailwindcss.com */@layer theme{:root,:host{--font-sans:'Instrument Sans',ui-sans-serif,system-ui,sans-serif,"Apple Color Emoji","Segoe UI Emoji","Segoe UI Symbol","Noto Color Emoji";--font-serif:ui-serif,Georgia,Cambria,"Times New Roman",Times,serif;--font-mono:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,"Liberation Mono","Courier New",monospace;--color-red-50:oklch(.971 .013 17.38);--color-red-100:oklch(.936 .032 17.717);--color-red-200:oklch(.885 .062 18.334);--color-red-300:oklch(.808 .114 19.571);--color-red-400:oklch(.704 .191 22.216);--color-red-500:oklch(.637 .237 25.331);--color-red-600:oklch(.577 .245 27.325);--color-red-700:oklch(.505 .213 27.518);--color-red-800:oklch(.444 .177 26.899);--color-red-900:oklch(.396 .141 25.723);--color-red-950:oklch(.258 .092 26.042);--color-orange-50:oklch(.98 .016 73.684);--color-orange-100:oklch(.954 .038 75.164);--color-orange-200:oklch(.901 .076 70.697);--color-orange-300:oklch(.837 .128 66.29);--color-orange-400:oklch(.75 .183 55.934);--color-orange-500:oklch(.705 .213 47.604);--color-orange-600:oklch(.646 .222 41.116);--color-orange-700:oklch(.553 .195 38.402);--color-orange-800:oklch(.47 .157 37.304);--color-orange-900:oklch(.408 .123 38.172);--color-orange-950:oklch(.266 .079 36.259);--color-amber-50:oklch(.987 .022 95.277);--color-amber-100:oklch(.962 .059 95.617);--color-amber-200:oklch(.924 .12 95.746);--color-amber-300:oklch(.879 .169 91.605);--color-amber-400:oklch(.828 .189 84.429);--color-amber-500:oklch(.769 .188 70.08);--color-amber-600:oklch(.666 .179 58.318);--color-amber-700:oklch(.555 .163 48.998);--color-amber-800:oklch(.473 .137 46.201);--color-amber-900:oklch(.414 .112 45.904);--color-amber-950:oklch(.279 .077 45.635);--color-yellow-50:oklch(.987 .026 102.212);--color-yellow-100:oklch(.973 .071 103.193);--color-yellow-200:oklch(.945 .129 101.54);--color-yellow-300:oklch(.905 .182 98.111);--color-yellow-400:oklch(.852 .199 91.936);--color-yellow-500:oklch(.795 .184 86.047);--color-yellow-600:oklch(.681 .162 75.834);--color-yellow-700:oklch(.554 .135 66.442);--color-yellow-800:oklch(.476 .114 61.907);--color-yellow-900:oklch(.421 .095 57.708);--color-yellow-950:oklch(.286 .066 53.813);--color-lime-50:oklch(.986 .031 120.757);--color-lime-100:oklch(.967 .067 122.328);--color-lime-200:oklch(.938 .127 124.321);--color-lime-300:oklch(.897 .196 126.665);--color-lime-400:oklch(.841 .238 128.85);--color-lime-500:oklch(.768 .233 130.85);--color-lime-600:oklch(.648 .2 131.684);--color-lime-700:oklch(.532 .157 131.589);--color-lime-800:oklch(.453 .124 130.933);--color-lime-900:oklch(.405 .101 131.063);--color-lime-950:oklch(.274 .072 132.109);--color-green-50:oklch(.982 .018 155.826);--color-green-100:oklch(.962 .044 156.743);--color-green-200:oklch(.925 .084 155.995);--color-green-300:oklch(.871 .15 154.449);--color-green-400:oklch(.792 .209 151.711);--color-green-500:oklch(.723 .219 149.579);--color-green-600:oklch(.627 .194 149.214);--color-green-700:oklch(.527 .154 150.069);--color-green-800:oklch(.448 .119 151.328);--color-green-900:oklch(.393 .095 152.535);--color-green-950:oklch(.266 .065 152.934);--color-emerald-50:oklch(.979 .021 166.113);--color-emerald-100:oklch(.95 .052 163.051);--color-emerald-200:oklch(.905 .093 164.15);--color-emerald-300:oklch(.845 .143 164.978);--color-emerald-400:oklch(.765 .177 163.223);--color-emerald-500:oklch(.696 .17 162.48);--color-emerald-600:oklch(.596 .145 163.225);--color-emerald-700:oklch(.508 .118 165.612);--color-emerald-800:oklch(.432 .095 166.913);--color-emerald-900:oklch(.378 .077 168.94);--color-emerald-950:oklch(.262 .051 172.552);--color-teal-50:oklch(.984 .014 180.72);--color-teal-100:oklch(.953 .051 180.801);--color-teal-200:oklch(.91 .096 180.426);--color-teal-300:oklch(.855 .138 181.071);--color-teal-400:oklch(.777 .152 181.912);--color-teal-500:oklch(.704 .14 182.503);--color-teal-600:oklch(.6 .118 184.704);--color-teal-700:oklch(.511 .096 186.391);--color-teal-800:oklch(.437 .078 188.216);--color-teal-900:oklch(.386 .063 188.416);--color-teal-950:oklch(.277 .046 192.524);--color-cyan-50:oklch(.984 .019 200.873);--color-cyan-100:oklch(.956 .045 203.388);--color-cyan-200:oklch(.917 .08 205.041);--color-cyan-300:oklch(.865 .127 207.078);--color-cyan-400:oklch(.789 .154 211.53);--color-cyan-500:oklch(.715 .143 215.221);--color-cyan-600:oklch(.609 .126 221.723);--color-cyan-700:oklch(.52 .105 223.128);--color-cyan-800:oklch(.45 .085 224.283);--color-cyan-900:oklch(.398 .07 227.392);--color-cyan-950:oklch(.302 .056 229.695);--color-sky-50:oklch(.977 .013 236.62);--color-sky-100:oklch(.951 .026 236.824);--color-sky-200:oklch(.901 .058 230.902);--color-sky-300:oklch(.828 .111 230.318);--color-sky-400:oklch(.746 .16 232.661);--color-sky-500:oklch(.685 .169 237.323);--color-sky-600:oklch(.588 .158 241.966);--color-sky-700:oklch(.5 .134 242.749);--color-sky-800:oklch(.443 .11 240.79);--color-sky-900:oklch(.391 .09 240.876);--color-sky-950:oklch(.293 .066 243.157);--color-blue-50:oklch(.97 .014 254.604);--color-blue-100:oklch(.932 .032 255.585);--color-blue-200:oklch(.882 .059 254.128);--color-blue-300:oklch(.809 .105 251.813);--color-blue-400:oklch(.707 .165 254.624);--color-blue-500:oklch(.623 .214 259.815);--color-blue-600:oklch(.546 .245 262.881);--color-blue-700:oklch(.488 .243 264.376);--color-blue-800:oklch(.424 .199 265.638);--color-blue-900:oklch(.379 .146 265.522);--color-blue-950:oklch(.282 .091 267.935);--color-indigo-50:oklch(.962 .018 272.314);--color-indigo-100:oklch(.93 .034 272.788);--color-indigo-200:oklch(.87 .065 274.039);--color-indigo-300:oklch(.785 .115 274.713);--color-indigo-400:oklch(.673 .182 276.935);--color-indigo-500:oklch(.585 .233 277.117);--color-indigo-600:oklch(.511 .262 276.966);--color-indigo-700:oklch(.457 .24 277.023);--color-indigo-800:oklch(.398 .195 277.366);--color-indigo-900:oklch(.359 .144 278.697);--color-indigo-950:oklch(.257 .09 281.288);--color-violet-50:oklch(.969 .016 293.756);--color-violet-100:oklch(.943 .029 294.588);--color-violet-200:oklch(.894 .057 293.283);--color-violet-300:oklch(.811 .111 293.571);--color-violet-400:oklch(.702 .183 293.541);--color-violet-500:oklch(.606 .25 292.717);--color-violet-600:oklch(.541 .281 293.009);--color-violet-700:oklch(.491 .27 292.581);--color-violet-800:oklch(.432 .232 292.759);--color-violet-900:oklch(.38 .189 293.745);--color-violet-950:oklch(.283 .141 291.089);--color-purple-50:oklch(.977 .014 308.299);--color-purple-100:oklch(.946 .033 307.174);--color-purple-200:oklch(.902 .063 306.703);--color-purple-300:oklch(.827 .119 306.383);--color-purple-400:oklch(.714 .203 305.504);--color-purple-500:oklch(.627 .265 303.9);--color-purple-600:oklch(.558 .288 302.321);--color-purple-700:oklch(.496 .265 301.924);--color-purple-800:oklch(.438 .218 303.724);--color-purple-900:oklch(.381 .176 304.987);--color-purple-950:oklch(.291 .149 302.717);--color-fuchsia-50:oklch(.977 .017 320.058);--color-fuchsia-100:oklch(.952 .037 318.852);--color-fuchsia-200:oklch(.903 .076 319.62);--color-fuchsia-300:oklch(.833 .145 321.434);--color-fuchsia-400:oklch(.74 .238 322.16);--color-fuchsia-500:oklch(.667 .295 322.15);--color-fuchsia-600:oklch(.591 .293 322.896);--color-fuchsia-700:oklch(.518 .253 323.949);--color-fuchsia-800:oklch(.452 .211 324.591);--color-fuchsia-900:oklch(.401 .17 325.612);--color-fuchsia-950:oklch(.293 .136 325.661);--color-pink-50:oklch(.971 .014 343.198);--color-pink-100:oklch(.948 .028 342.258);--color-pink-200:oklch(.899 .061 343.231);--color-pink-300:oklch(.823 .12 346.018);--color-pink-400:oklch(.718 .202 349.761);--color-pink-500:oklch(.656 .241 354.308);--color-pink-600:oklch(.592 .249 .584);--color-pink-700:oklch(.525 .223 3.958);--color-pink-800:oklch(.459 .187 3.815);--color-pink-900:oklch(.408 .153 2.432);--color-pink-950:oklch(.284 .109 3.907);--color-rose-50:oklch(.969 .015 12.422);--color-rose-100:oklch(.941 .03 12.58);--color-rose-200:oklch(.892 .058 10.001);--color-rose-300:oklch(.81 .117 11.638);--color-rose-400:oklch(.712 .194 13.428);--color-rose-500:oklch(.645 .246 16.439);--color-rose-600:oklch(.586 .253 17.585);--color-rose-700:oklch(.514 .222 16.935);--color-rose-800:oklch(.455 .188 13.697);--color-rose-900:oklch(.41 .159 10.272);--color-rose-950:oklch(.271 .105 12.094);--color-slate-50:oklch(.984 .003 247.858);--color-slate-100:oklch(.968 .007 247.896);--color-slate-200:oklch(.929 .013 255.508);--color-slate-300:oklch(.869 .022 252.894);--color-slate-400:oklch(.704 .04 256.788);--color-slate-500:oklch(.554 .046 257.417);--color-slate-600:oklch(.446 .043 257.281);--color-slate-700:oklch(.372 .044 257.287);--color-slate-800:oklch(.279 .041 260.031);--color-slate-900:oklch(.208 .042 265.755);--color-slate-950:oklch(.129 .042 264.695);--color-gray-50:oklch(.985 .002 247.839);--color-gray-100:oklch(.967 .003 264.542);--color-gray-200:oklch(.928 .006 264.531);--color-gray-300:oklch(.872 .01 258.338);--color-gray-400:oklch(.707 .022 261.325);--color-gray-500:oklch(.551 .027 264.364);--color-gray-600:oklch(.446 .03 256.802);--color-gray-700:oklch(.373 .034 259.733);--color-gray-800:oklch(.278 .033 256.848);--color-gray-900:oklch(.21 .034 264.665);--color-gray-950:oklch(.13 .028 261.692);--color-zinc-50:oklch(.985 0 0);--color-zinc-100:oklch(.967 .001 286.375);--color-zinc-200:oklch(.92 .004 286.32);--color-zinc-300:oklch(.871 .006 286.286);--color-zinc-400:oklch(.705 .015 286.067);--color-zinc-500:oklch(.552 .016 285.938);--color-zinc-600:oklch(.442 .017 285.786);--color-zinc-700:oklch(.37 .013 285.805);--color-zinc-800:oklch(.274 .006 286.033);--color-zinc-900:oklch(.21 .006 285.885);--color-zinc-950:oklch(.141 .005 285.823);--color-neutral-50:oklch(.985 0 0);--color-neutral-100:oklch(.97 0 0);--color-neutral-200:oklch(.922 0 0);--color-neutral-300:oklch(.87 0 0);--color-neutral-400:oklch(.708 0 0);--color-neutral-500:oklch(.556 0 0);--color-neutral-600:oklch(.439 0 0);--color-neutral-700:oklch(.371 0 0);--color-neutral-800:oklch(.269 0 0);--color-neutral-900:oklch(.205 0 0);--color-neutral-950:oklch(.145 0 0);--color-stone-50:oklch(.985 .001 106.423);--color-stone-100:oklch(.97 .001 106.424);--color-stone-200:oklch(.923 .003 48.717);--color-stone-300:oklch(.869 .005 56.366);--color-stone-400:oklch(.709 .01 56.259);--color-stone-500:oklch(.553 .013 58.071);--color-stone-600:oklch(.444 .011 73.639);--color-stone-700:oklch(.374 .01 67.558);--color-stone-800:oklch(.268 .007 34.298);--color-stone-900:oklch(.216 .006 56.043);--color-stone-950:oklch(.147 .004 49.25);--color-black:#000;--color-white:#fff;--spacing:.25rem;--breakpoint-sm:40rem;--breakpoint-md:48rem;--breakpoint-lg:64rem;--breakpoint-xl:80rem;--breakpoint-2xl:96rem;--container-3xs:16rem;--container-2xs:18rem;--container-xs:20rem;--container-sm:24rem;--container-md:28rem;--container-lg:32rem;--container-xl:36rem;--container-2xl:42rem;--container-3xl:48rem;--container-4xl:56rem;--container-5xl:64rem;--container-6xl:72rem;--container-7xl:80rem;--text-xs:.75rem;--text-xs--line-height:calc(1/.75);--text-sm:.875rem;--text-sm--line-height:calc(1.25/.875);--text-base:1rem;--text-base--line-height: 1.5 ;--text-lg:1.125rem;--text-lg--line-height:calc(1.75/1.125);--text-xl:1.25rem;--text-xl--line-height:calc(1.75/1.25);--text-2xl:1.5rem;--text-2xl--line-height:calc(2/1.5);--text-3xl:1.875rem;--text-3xl--line-height: 1.2 ;--text-4xl:2.25rem;--text-4xl--line-height:calc(2.5/2.25);--text-5xl:3rem;--text-5xl--line-height:1;--text-6xl:3.75rem;--text-6xl--line-height:1;--text-7xl:4.5rem;--text-7xl--line-height:1;--text-8xl:6rem;--text-8xl--line-height:1;--text-9xl:8rem;--text-9xl--line-height:1;--font-weight-thin:100;--font-weight-extralight:200;--font-weight-light:300;--font-weight-normal:400;--font-weight-medium:500;--font-weight-semibold:600;--font-weight-bold:700;--font-weight-extrabold:800;--font-weight-black:900;--tracking-tighter:-.05em;--tracking-tight:-.025em;--tracking-normal:0em;--tracking-wide:.025em;--tracking-wider:.05em;--tracking-widest:.1em;--leading-tight:1.25;--leading-snug:1.375;--leading-normal:1.5;--leading-relaxed:1.625;--leading-loose:2;--radius-xs:.125rem;--radius-sm:.25rem;--radius-md:.375rem;--radius-lg:.5rem;--radius-xl:.75rem;--radius-2xl:1rem;--radius-3xl:1.5rem;--radius-4xl:2rem;--shadow-2xs:0 1px #0000000d;--shadow-xs:0 1px 2px 0 #0000000d;--shadow-sm:0 1px 3px 0 #0000001a,0 1px 2px -1px #0000001a;--shadow-md:0 4px 6px -1px #0000001a,0 2px 4px -2px #0000001a;--shadow-lg:0 10px 15px -3px #0000001a,0 4px 6px -4px #0000001a;--shadow-xl:0 20px 25px -5px #0000001a,0 8px 10px -6px #0000001a;--shadow-2xl:0 25px 50px -12px #00000040;--inset-shadow-2xs:inset 0 1px #0000000d;--inset-shadow-xs:inset 0 1px 1px #0000000d;--inset-shadow-sm:inset 0 2px 4px #0000000d;--drop-shadow-xs:0 1px 1px #0000000d;--drop-shadow-sm:0 1px 2px #00000026;--drop-shadow-md:0 3px 3px #0000001f;--drop-shadow-lg:0 4px 4px #00000026;--drop-shadow-xl:0 9px 7px #0000001a;--drop-shadow-2xl:0 25px 25px #00000026;--ease-in:cubic-bezier(.4,0,1,1);--ease-out:cubic-bezier(0,0,.2,1);--ease-in-out:cubic-bezier(.4,0,.2,1);--animate-spin:spin 1s linear infinite;--animate-ping:ping 1s cubic-bezier(0,0,.2,1)infinite;--animate-pulse:pulse 2s cubic-bezier(.4,0,.6,1)infinite;--animate-bounce:bounce 1s infinite;--blur-xs:4px;--blur-sm:8px;--blur-md:12px;--blur-lg:16px;--blur-xl:24px;--blur-2xl:40px;--blur-3xl:64px;--perspective-dramatic:100px;--perspective-near:300px;--perspective-normal:500px;--perspective-midrange:800px;--perspective-distant:1200px;--aspect-video:16/9;--default-transition-duration:.15s;--default-transition-timing-function:cubic-bezier(.4,0,.2,1);--default-font-family:var(--font-sans);--default-font-feature-settings:var(--font-sans--font-feature-settings);--default-font-variation-settings:var(--font-sans--font-variation-settings);--default-mono-font-family:var(--font-mono);--default-mono-font-feature-settings:var(--font-mono--font-feature-settings);--default-mono-font-variation-settings:var(--font-mono--font-variation-settings)}}@layer base{*,:after,:before,::backdrop{box-sizing:border-box;border:0 solid;margin:0;padding:0}::file-selector-button{box-sizing:border-box;border:0 solid;margin:0;padding:0}html,:host{-webkit-text-size-adjust:100%;-moz-tab-size:4;tab-size:4;line-height:1.5;font-family:var(--default-font-family,ui-sans-serif,system-ui,sans-serif,"Apple Color Emoji","Segoe UI Emoji","Segoe UI Symbol","Noto Color Emoji");font-feature-settings:var(--default-font-feature-settings,normal);font-variation-settings:var(--default-font-variation-settings,normal);-webkit-tap-highlight-color:transparent}body{line-height:inherit}hr{height:0;color:inherit;border-top-width:1px}abbr:where([title]){-webkit-text-decoration:underline dotted;text-decoration:underline dotted}h1,h2,h3,h4,h5,h6{font-size:inherit;font-weight:inherit}a{color:inherit;-webkit-text-decoration:inherit;text-decoration:inherit}b,strong{font-weight:bolder}code,kbd,samp,pre{font-family:var(--default-mono-font-family,ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,"Liberation Mono","Courier New",monospace);font-feature-settings:var(--default-mono-font-feature-settings,normal);font-variation-settings:var(--default-mono-font-variation-settings,normal);font-size:1em}small{font-size:80%}sub,sup{vertical-align:baseline;font-size:75%;line-height:0;position:relative}sub{bottom:-.25em}sup{top:-.5em}table{text-indent:0;border-color:inherit;border-collapse:collapse}:-moz-focusring{outline:auto}progress{vertical-align:baseline}summary{display:list-item}ol,ul,menu{list-style:none}img,svg,video,canvas,audio,iframe,embed,object{vertical-align:middle;display:block}img,video{max-width:100%;height:auto}button,input,select,optgroup,textarea{font:inherit;font-feature-settings:inherit;font-variation-settings:inherit;letter-spacing:inherit;color:inherit;opacity:1;background-color:#0000;border-radius:0}::file-selector-button{font:inherit;font-feature-settings:inherit;font-variation-settings:inherit;letter-spacing:inherit;color:inherit;opacity:1;background-color:#0000;border-radius:0}:where(select:is([multiple],[size])) optgroup{font-weight:bolder}:where(select:is([multiple],[size])) optgroup option{padding-inline-start:20px}::file-selector-button{margin-inline-end:4px}::placeholder{opacity:1;color:color-mix(in oklab,currentColor 50%,transparent)}textarea{resize:vertical}::-webkit-search-decoration{-webkit-appearance:none}::-webkit-date-and-time-value{min-height:1lh;text-align:inherit}::-webkit-datetime-edit{display:inline-flex}::-webkit-datetime-edit-fields-wrapper{padding:0}::-webkit-datetime-edit{padding-block:0}::-webkit-datetime-edit-year-field{padding-block:0}::-webkit-datetime-edit-month-field{padding-block:0}::-webkit-datetime-edit-day-field{padding-block:0}::-webkit-datetime-edit-hour-field{padding-block:0}::-webkit-datetime-edit-minute-field{padding-block:0}::-webkit-datetime-edit-second-field{padding-block:0}::-webkit-datetime-edit-millisecond-field{padding-block:0}::-webkit-datetime-edit-meridiem-field{padding-block:0}:-moz-ui-invalid{box-shadow:none}button,input:where([type=button],[type=reset],[type=submit]){-webkit-appearance:button;-moz-appearance:button;appearance:button}::file-selector-button{-webkit-appearance:button;-moz-appearance:button;appearance:button}::-webkit-inner-spin-button{height:auto}::-webkit-outer-spin-button{height:auto}[hidden]:where(:not([hidden=until-found])){display:none!important}}@layer components;@layer utilities{.absolute{position:absolute}.relative{position:relative}.static{position:static}.inset-0{inset:calc(var(--spacing)*0)}.-mt-\[4\.9rem\]{margin-top:-4.9rem}.-mb-px{margin-bottom:-1px}.mb-1{margin-bottom:calc(var(--spacing)*1)}.mb-2{margin-bottom:calc(var(--spacing)*2)}.mb-4{margin-bottom:calc(var(--spacing)*4)}.mb-6{margin-bottom:calc(var(--spacing)*6)}.-ml-8{margin-left:calc(var(--spacing)*-8)}.flex{display:flex}.hidden{display:none}.inline-block{display:inline-block}.inline-flex{display:inline-flex}.table{display:table}.aspect-\[335\/376\]{aspect-ratio:335/376}.h-1{height:calc(var(--spacing)*1)}.h-1\.5{height:calc(var(--spacing)*1.5)}.h-2{height:calc(var(--spacing)*2)}.h-2\.5{height:calc(var(--spacing)*2.5)}.h-3{height:calc(var(--spacing)*3)}.h-3\.5{height:calc(var(--spacing)*3.5)}.h-14{height:calc(var(--spacing)*14)}.h-14\.5{height:calc(var(--spacing)*14.5)}.min-h-screen{min-height:100vh}.w-1{width:calc(var(--spacing)*1)}.w-1\.5{width:calc(var(--spacing)*1.5)}.w-2{width:calc(var(--spacing)*2)}.w-2\.5{width:calc(var(--spacing)*2.5)}.w-3{width:calc(var(--spacing)*3)}.w-3\.5{width:calc(var(--spacing)*3.5)}.w-\[448px\]{width:448px}.w-full{width:100%}.max-w-\[335px\]{max-width:335px}.max-w-none{max-width:none}.flex-1{flex:1}.shrink-0{flex-shrink:0}.translate-y-0{--tw-translate-y:calc(var(--spacing)*0);translate:var(--tw-translate-x)var(--tw-translate-y)}.transform{transform:var(--tw-rotate-x)var(--tw-rotate-y)var(--tw-rotate-z)var(--tw-skew-x)var(--tw-skew-y)}.flex-col{flex-direction:column}.flex-col-reverse{flex-direction:column-reverse}.items-center{align-items:center}.justify-center{justify-content:center}.justify-end{justify-content:flex-end}.gap-3{gap:calc(var(--spacing)*3)}.gap-4{gap:calc(var(--spacing)*4)}:where(.space-x-1>:not(:last-child)){--tw-space-x-reverse:0;margin-inline-start:calc(calc(var(--spacing)*1)*var(--tw-space-x-reverse));margin-inline-end:calc(calc(var(--spacing)*1)*calc(1 - var(--tw-space-x-reverse)))}.overflow-hidden{overflow:hidden}.rounded-full{border-radius:3.40282e38px}.rounded-sm{border-radius:var(--radius-sm)}.rounded-t-lg{border-top-left-radius:var(--radius-lg);border-top-right-radius:var(--radius-lg)}.rounded-br-lg{border-bottom-right-radius:var(--radius-lg)}.rounded-bl-lg{border-bottom-left-radius:var(--radius-lg)}.border{border-style:var(--tw-border-style);border-width:1px}.border-\[\#19140035\]{border-color:#19140035}.border-\[\#e3e3e0\]{border-color:#e3e3e0}.border-black{border-color:var(--color-black)}.border-transparent{border-color:#0000}.bg-\[\#1b1b18\]{background-color:#1b1b18}.bg-\[\#FDFDFC\]{background-color:#fdfdfc}.bg-\[\#dbdbd7\]{background-color:#dbdbd7}.bg-\[\#fff2f2\]{background-color:#fff2f2}.bg-white{background-color:var(--color-white)}.p-6{padding:calc(var(--spacing)*6)}.px-5{padding-inline:calc(var(--spacing)*5)}.py-1{padding-block:calc(var(--spacing)*1)}.py-1\.5{padding-block:calc(var(--spacing)*1.5)}.py-2{padding-block:calc(var(--spacing)*2)}.pb-12{padding-bottom:calc(var(--spacing)*12)}.text-sm{font-size:var(--text-sm);line-height:var(--tw-leading,var(--text-sm--line-height))}.text-\[13px\]{font-size:13px}.leading-\[20px\]{--tw-leading:20px;line-height:20px}.leading-normal{--tw-leading:var(--leading-normal);line-height:var(--leading-normal)}.font-medium{--tw-font-weight:var(--font-weight-medium);font-weight:var(--font-weight-medium)}.text-\[\#1b1b18\]{color:#1b1b18}.text-\[\#706f6c\]{color:#706f6c}.text-\[\#F53003\],.text-\[\#f53003\]{color:#f53003}.text-white{color:var(--color-white)}.underline{text-decoration-line:underline}.underline-offset-4{text-underline-offset:4px}.opacity-100{opacity:1}.shadow-\[0px_0px_1px_0px_rgba\(0\,0\,0\,0\.03\)\,0px_1px_2px_0px_rgba\(0\,0\,0\,0\.06\)\]{--tw-shadow:0px 0px 1px 0px var(--tw-shadow-color,#00000008),0px 1px 2px 0px var(--tw-shadow-color,#0000000f);box-shadow:var(--tw-inset-shadow),var(--tw-inset-ring-shadow),var(--tw-ring-offset-shadow),var(--tw-ring-shadow),var(--tw-shadow)}.shadow-\[inset_0px_0px_0px_1px_rgba\(26\,26\,0\,0\.16\)\]{--tw-shadow:inset 0px 0px 0px 1px var(--tw-shadow-color,#1a1a0029);box-shadow:var(--tw-inset-shadow),var(--tw-inset-ring-shadow),var(--tw-ring-offset-shadow),var(--tw-ring-shadow),var(--tw-shadow)}.\!filter{filter:var(--tw-blur,)var(--tw-brightness,)var(--tw-contrast,)var(--tw-grayscale,)var(--tw-hue-rotate,)var(--tw-invert,)var(--tw-saturate,)var(--tw-sepia,)var(--tw-drop-shadow,)!important}.filter{filter:var(--tw-blur,)var(--tw-brightness,)var(--tw-contrast,)var(--tw-grayscale,)var(--tw-hue-rotate,)var(--tw-invert,)var(--tw-saturate,)var(--tw-sepia,)var(--tw-drop-shadow,)}.transition-all{transition-property:all;transition-timing-function:var(--tw-ease,var(--default-transition-timing-function));transition-duration:var(--tw-duration,var(--default-transition-duration))}.transition-opacity{transition-property:opacity;transition-timing-function:var(--tw-ease,var(--default-transition-timing-function));transition-duration:var(--tw-duration,var(--default-transition-duration))}.delay-300{transition-delay:.3s}.duration-750{--tw-duration:.75s;transition-duration:.75s}.not-has-\[nav\]\:hidden:not(:has(:is(nav))){display:none}.before\:absolute:before{content:var(--tw-content);position:absolute}.before\:top-0:before{content:var(--tw-content);top:calc(var(--spacing)*0)}.before\:top-1\/2:before{content:var(--tw-content);top:50%}.before\:bottom-0:before{content:var(--tw-content);bottom:calc(var(--spacing)*0)}.before\:bottom-1\/2:before{content:var(--tw-content);bottom:50%}.before\:left-\[0\.4rem\]:before{content:var(--tw-content);left:.4rem}.before\:border-l:before{content:var(--tw-content);border-left-style:var(--tw-border-style);border-left-width:1px}.before\:border-\[\#e3e3e0\]:before{content:var(--tw-content);border-color:#e3e3e0}@media (hover:hover){.hover\:border-\[\#1915014a\]:hover{border-color:#1915014a}.hover\:border-\[\#19140035\]:hover{border-color:#19140035}.hover\:border-black:hover{border-color:var(--color-black)}.hover\:bg-black:hover{background-color:var(--color-black)}}@media (width>=64rem){.lg\:-mt-\[6\.6rem\]{margin-top:-6.6rem}.lg\:mb-0{margin-bottom:calc(var(--spacing)*0)}.lg\:mb-6{margin-bottom:calc(var(--spacing)*6)}.lg\:-ml-px{margin-left:-1px}.lg\:ml-0{margin-left:calc(var(--spacing)*0)}.lg\:block{display:block}.lg\:aspect-auto{aspect-ratio:auto}.lg\:w-\[438px\]{width:438px}.lg\:max-w-4xl{max-width:var(--container-4xl)}.lg\:grow{flex-grow:1}.lg\:flex-row{flex-direction:row}.lg\:justify-center{justify-content:center}.lg\:rounded-t-none{border-top-left-radius:0;border-top-right-radius:0}.lg\:rounded-tl-lg{border-top-left-radius:var(--radius-lg)}.lg\:rounded-r-lg{border-top-right-radius:var(--radius-lg);border-bottom-right-radius:var(--radius-lg)}.lg\:rounded-br-none{border-bottom-right-radius:0}.lg\:p-8{padding:calc(var(--spacing)*8)}.lg\:p-20{padding:calc(var(--spacing)*20)}}@media (prefers-color-scheme:dark){.dark\:block{display:block}.dark\:hidden{display:none}.dark\:border-\[\#3E3E3A\]{border-color:#3e3e3a}.dark\:border-\[\#eeeeec\]{border-color:#eeeeec}.dark\:bg-\[\#0a0a0a\]{background-color:#0a0a0a}.dark\:bg-\[\#1D0002\]{background-color:#1d0002}.dark\:bg-\[\#3E3E3A\]{background-color:#3e3e3a}.dark\:bg-\[\#161615\]{background-color:#161615}.dark\:bg-\[\#eeeeec\]{background-color:#eeeeec}.dark\:text-\[\#1C1C1A\]{color:#1c1c1a}.dark\:text-\[\#A1A09A\]{color:#a1a09a}.dark\:text-\[\#EDEDEC\]{color:#ededec}.dark\:text-\[\#F61500\]{color:#f61500}.dark\:text-\[\#FF4433\]{color:#f43}.dark\:shadow-\[inset_0px_0px_0px_1px_\#fffaed2d\]{--tw-shadow:inset 0px 0px 0px 1px var(--tw-shadow-color,#fffaed2d);box-shadow:var(--tw-inset-shadow),var(--tw-inset-ring-shadow),var(--tw-ring-offset-shadow),var(--tw-ring-shadow),var(--tw-shadow)}.dark\:before\:border-\[\#3E3E3A\]:before{content:var(--tw-content);border-color:#3e3e3a}@media (hover:hover){.dark\:hover\:border-\[\#3E3E3A\]:hover{border-color:#3e3e3a}.dark\:hover\:border-\[\#62605b\]:hover{border-color:#62605b}.dark\:hover\:border-white:hover{border-color:var(--color-white)}.dark\:hover\:bg-white:hover{background-color:var(--color-white)}}}@starting-style{.starting\:translate-y-4{--tw-translate-y:calc(var(--spacing)*4);translate:var(--tw-translate-x)var(--tw-translate-y)}}@starting-style{.starting\:translate-y-6{--tw-translate-y:calc(var(--spacing)*6);translate:var(--tw-translate-x)var(--tw-translate-y)}}@starting-style{.starting\:opacity-0{opacity:0}}}@keyframes spin{to{transform:rotate(360deg)}}@keyframes ping{75%,to{opacity:0;transform:scale(2)}}@keyframes pulse{50%{opacity:.5}}@keyframes bounce{0%,to{animation-timing-function:cubic-bezier(.8,0,1,1);transform:translateY(-25%)}50%{animation-timing-function:cubic-bezier(0,0,.2,1);transform:none}}@property --tw-translate-x{syntax:"*";inherits:false;initial-value:0}@property --tw-translate-y{syntax:"*";inherits:false;initial-value:0}@property --tw-translate-z{syntax:"*";inherits:false;initial-value:0}@property --tw-rotate-x{syntax:"*";inherits:false;initial-value:rotateX(0)}@property --tw-rotate-y{syntax:"*";inherits:false;initial-value:rotateY(0)}@property --tw-rotate-z{syntax:"*";inherits:false;initial-value:rotateZ(0)}@property --tw-skew-x{syntax:"*";inherits:false;initial-value:skewX(0)}@property --tw-skew-y{syntax:"*";inherits:false;initial-value:skewY(0)}@property --tw-space-x-reverse{syntax:"*";inherits:false;initial-value:0}@property --tw-border-style{syntax:"*";inherits:false;initial-value:solid}@property --tw-leading{syntax:"*";inherits:false}@property --tw-font-weight{syntax:"*";inherits:false}@property --tw-shadow{syntax:"*";inherits:false;initial-value:0 0 #0000}@property --tw-shadow-color{syntax:"*";inherits:false}@property --tw-inset-shadow{syntax:"*";inherits:false;initial-value:0 0 #0000}@property --tw-inset-shadow-color{syntax:"*";inherits:false}@property --tw-ring-color{syntax:"*";inherits:false}@property --tw-ring-shadow{syntax:"*";inherits:false;initial-value:0 0 #0000}@property --tw-inset-ring-color{syntax:"*";inherits:false}@property --tw-inset-ring-shadow{syntax:"*";inherits:false;initial-value:0 0 #0000}@property --tw-ring-inset{syntax:"*";inherits:false}@property --tw-ring-offset-width{syntax:"<length>";inherits:false;initial-value:0}@property --tw-ring-offset-color{syntax:"*";inherits:false;initial-value:#fff}@property --tw-ring-offset-shadow{syntax:"*";inherits:false;initial-value:0 0 #0000}@property --tw-blur{syntax:"*";inherits:false}@property --tw-brightness{syntax:"*";inherits:false}@property --tw-contrast{syntax:"*";inherits:false}@property --tw-grayscale{syntax:"*";inherits:false}@property --tw-hue-rotate{syntax:"*";inherits:false}@property --tw-invert{syntax:"*";inherits:false}@property --tw-opacity{syntax:"*";inherits:false}@property --tw-saturate{syntax:"*";inherits:false}@property --tw-sepia{syntax:"*";inherits:false}@property --tw-drop-shadow{syntax:"*";inherits:false}@property --tw-duration{syntax:"*";inherits:false}@property --tw-content{syntax:"*";inherits:false;initial-value:""}
            </style>
        @endif
    </head>
    <body class="bg-[#FDFDFC] dark:bg-[#0a0a0a] text-[#1b1b18] flex p-6 lg:p-8 items-center lg:justify-center min-h-screen flex-col">
        <header class="w-full lg:max-w-4xl max-w-[335px] text-sm mb-6 not-has-[nav]:hidden">
            @if (Route::has('login'))
                <nav class="flex items-center justify-end gap-4">
                    @auth
                        <a
                            href="{{ url('/dashboard') }}"
                            class="inline-block px-5 py-1.5 dark:text-[#EDEDEC] border-[#19140035] hover:border-[#1915014a] border text-[#1b1b18] dark:border-[#3E3E3A] dark:hover:border-[#62605b] rounded-sm text-sm leading-normal"
                        >
                            Dashboard
                        </a>
                    @else
                        <a
                            href="{{ route('login') }}"
                            class="inline-block px-5 py-1.5 dark:text-[#EDEDEC] text-[#1b1b18] border border-transparent hover:border-[#19140035] dark:hover:border-[#3E3E3A] rounded-sm text-sm leading-normal"
                        >
                            Log in
                        </a>

                        @if (Route::has('register'))
                            <a
                                href="{{ route('register') }}"
                                class="inline-block px-5 py-1.5 dark:text-[#EDEDEC] border-[#19140035] hover:border-[#1915014a] border text-[#1b1b18] dark:border-[#3E3E3A] dark:hover:border-[#62605b] rounded-sm text-sm leading-normal">
                                Register
                            </a>
                        @endif
                    @endauth
                </nav>
            @endif
        </header>
        <div class="flex items-center justify-center w-full transition-opacity opacity-100 duration-750 lg:grow starting:opacity-0">
            <main class="flex max-w-[335px] w-full flex-col-reverse lg:max-w-4xl lg:flex-row">
                <div class="text-[13px] leading-[20px] flex-1 p-6 pb-12 lg:p-20 bg-white dark:bg-[#161615] dark:text-[#EDEDEC] shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d] rounded-bl-lg rounded-br-lg lg:rounded-tl-lg lg:rounded-br-none">
                    <h1 class="mb-1 font-medium">Let's get started</h1>
                    <p class="mb-2 text-[#706f6c] dark:text-[#A1A09A]">Laravel has an incredibly rich ecosystem. <br>We suggest starting with the following.</p>
                    <ul class="flex flex-col mb-4 lg:mb-6">
                        <li class="flex items-center gap-4 py-2 relative before:border-l before:border-[#e3e3e0] dark:before:border-[#3E3E3A] before:top-1/2 before:bottom-0 before:left-[0.4rem] before:absolute">
                            <span class="relative py-1 bg-white dark:bg-[#161615]">
                                <span class="flex items-center justify-center rounded-full bg-[#FDFDFC] dark:bg-[#161615] shadow-[0px_0px_1px_0px_rgba(0,0,0,0.03),0px_1px_2px_0px_rgba(0,0,0,0.06)] w-3.5 h-3.5 border dark:border-[#3E3E3A] border-[#e3e3e0]">
                                    <span class="rounded-full bg-[#dbdbd7] dark:bg-[#3E3E3A] w-1.5 h-1.5"></span>
                                </span>
                            </span>
                            <span>
                                Read the
                                <a href="https://laravel.com/docs" target="_blank" class="inline-flex items-center space-x-1 font-medium underline underline-offset-4 text-[#f53003] dark:text-[#FF4433] ml-1">
                                    <span>Documentation</span>
                                    <svg
                                        width="10"
                                        height="11"
                                        viewBox="0 0 10 11"
                                        fill="none"
                                        xmlns="http://www.w3.org/2000/svg"
                                        class="w-2.5 h-2.5"
                                    >
                                        <path
                                            d="M7.70833 6.95834V2.79167H3.54167M2.5 8L7.5 3.00001"
                                            stroke="currentColor"
                                            stroke-linecap="square"
                                        />
                                    </svg>
                                </a>
                            </span>
                        </li>
                        <li class="flex items-center gap-4 py-2 relative before:border-l before:border-[#e3e3e0] dark:before:border-[#3E3E3A] before:bottom-1/2 before:top-0 before:left-[0.4rem] before:absolute">
                            <span class="relative py-1 bg-white dark:bg-[#161615]">
                                <span class="flex items-center justify-center rounded-full bg-[#FDFDFC] dark:bg-[#161615] shadow-[0px_0px_1px_0px_rgba(0,0,0,0.03),0px_1px_2px_0px_rgba(0,0,0,0.06)] w-3.5 h-3.5 border dark:border-[#3E3E3A] border-[#e3e3e0]">
                                    <span class="rounded-full bg-[#dbdbd7] dark:bg-[#3E3E3A] w-1.5 h-1.5"></span>
                                </span>
                            </span>
                            <span>
                                Watch video tutorials at
                                <a href="https://laracasts.com" target="_blank" class="inline-flex items-center space-x-1 font-medium underline underline-offset-4 text-[#f53003] dark:text-[#FF4433] ml-1">
                                    <span>Laracasts</span>
                                    <svg
                                        width="10"
                                        height="11"
                                        viewBox="0 0 10 11"
                                        fill="none"
                                        xmlns="http://www.w3.org/2000/svg"
                                        class="w-2.5 h-2.5"
                                    >
                                        <path
                                            d="M7.70833 6.95834V2.79167H3.54167M2.5 8L7.5 3.00001"
                                            stroke="currentColor"
                                            stroke-linecap="square"
                                        />
                                    </svg>
                                </a>
                            </span>
                        </li>
                    </ul>
                    <ul class="flex gap-3 text-sm leading-normal">
                        <li>
                            <a href="https://cloud.laravel.com" target="_blank" class="inline-block dark:bg-[#eeeeec] dark:border-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white dark:hover:border-white hover:bg-black hover:border-black px-5 py-1.5 bg-[#1b1b18] rounded-sm border border-black text-white text-sm leading-normal">
                                Deploy now
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="bg-[#fff2f2] dark:bg-[#1D0002] relative lg:-ml-px -mb-px lg:mb-0 rounded-t-lg lg:rounded-t-none lg:rounded-r-lg aspect-[335/376] lg:aspect-auto w-full lg:w-[438px] shrink-0 overflow-hidden">
                    {{-- Laravel Logo --}}
                    <svg class="w-full text-[#F53003] dark:text-[#F61500] transition-all translate-y-0 opacity-100 max-w-none duration-750 starting:opacity-0 starting:translate-y-6" viewBox="0 0 438 104" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M17.2036 -3H0V102.197H49.5189V86.7187H17.2036V-3Z" fill="currentColor" />
                        <path d="M110.256 41.6337C108.061 38.1275 104.945 35.3731 100.905 33.3681C96.8667 31.3647 92.8016 30.3618 88.7131 30.3618C83.4247 30.3618 78.5885 31.3389 74.201 33.2923C69.8111 35.2456 66.0474 37.928 62.9059 41.3333C59.7643 44.7401 57.3198 48.6726 55.5754 53.1293C53.8287 57.589 52.9572 62.274 52.9572 67.1813C52.9572 72.1925 53.8287 76.8995 55.5754 81.3069C57.3191 85.7173 59.7636 89.6241 62.9059 93.0293C66.0474 96.4361 69.8119 99.1155 74.201 101.069C78.5885 103.022 83.4247 103.999 88.7131 103.999C92.8016 103.999 96.8667 102.997 100.905 100.994C104.945 98.9911 108.061 96.2359 110.256 92.7282V102.195H126.563V32.1642H110.256V41.6337ZM108.76 75.7472C107.762 78.4531 106.366 80.8078 104.572 82.8112C102.776 84.8161 100.606 86.4183 98.0637 87.6206C95.5202 88.823 92.7004 89.4238 89.6103 89.4238C86.5178 89.4238 83.7252 88.823 81.2324 87.6206C78.7388 86.4183 76.5949 84.8161 74.7998 82.8112C73.004 80.8078 71.6319 78.4531 70.6856 75.7472C69.7356 73.0421 69.2644 70.1868 69.2644 67.1821C69.2644 64.1758 69.7356 61.3205 70.6856 58.6154C71.6319 55.9102 73.004 53.5571 74.7998 51.5522C76.5949 49.5495 78.738 47.9451 81.2324 46.7427C83.7252 45.5404 86.5178 44.9396 89.6103 44.9396C92.7012 44.9396 95.5202 45.5404 98.0637 46.7427C100.606 47.9451 102.776 49.5487 104.572 51.5522C106.367 53.5571 107.762 55.9102 108.76 58.6154C109.756 61.3205 110.256 64.1758 110.256 67.1821C110.256 70.1868 109.756 73.0421 108.76 75.7472Z" fill="currentColor" />
                        <path d="M242.805 41.6337C240.611 38.1275 237.494 35.3731 233.455 33.3681C229.416 31.3647 225.351 30.3618 221.262 30.3618C215.974 30.3618 211.138 31.3389 206.75 33.2923C202.36 35.2456 198.597 37.928 195.455 41.3333C192.314 44.7401 189.869 48.6726 188.125 53.1293C186.378 57.589 185.507 62.274 185.507 67.1813C185.507 72.1925 186.378 76.8995 188.125 81.3069C189.868 85.7173 192.313 89.6241 195.455 93.0293C198.597 96.4361 202.361 99.1155 206.75 101.069C211.138 103.022 215.974 103.999 221.262 103.999C225.351 103.999 229.416 102.997 233.455 100.994C237.494 98.9911 240.611 96.2359 242.805 92.7282V102.195H259.112V32.1642H242.805V41.6337ZM241.31 75.7472C240.312 78.4531 238.916 80.8078 237.122 82.8112C235.326 84.8161 233.156 86.4183 230.614 87.6206C228.07 88.823 225.251 89.4238 222.16 89.4238C219.068 89.4238 216.275 88.823 213.782 87.6206C211.289 86.4183 209.145 84.8161 207.35 82.8112C205.554 80.8078 204.182 78.4531 203.236 75.7472C202.286 73.0421 201.814 70.1868 201.814 67.1821C201.814 64.1758 202.286 61.3205 203.236 58.6154C204.182 55.9102 205.554 53.5571 207.35 51.5522C209.145 49.5495 211.288 47.9451 213.782 46.7427C216.275 45.5404 219.068 44.9396 222.16 44.9396C225.251 44.9396 228.07 45.5404 230.614 46.7427C233.156 47.9451 235.326 49.5487 237.122 51.5522C238.917 53.5571 240.312 55.9102 241.31 58.6154C242.306 61.3205 242.806 64.1758 242.806 67.1821C242.805 70.1868 242.305 73.0421 241.31 75.7472Z" fill="currentColor" />
                        <path d="M438 -3H421.694V102.197H438V-3Z" fill="currentColor" />
                        <path d="M139.43 102.197H155.735V48.2834H183.712V32.1665H139.43V102.197Z" fill="currentColor" />
                        <path d="M324.49 32.1665L303.995 85.794L283.498 32.1665H266.983L293.748 102.197H314.242L341.006 32.1665H324.49Z" fill="currentColor" />
                        <path d="M376.571 30.3656C356.603 30.3656 340.797 46.8497 340.797 67.1828C340.797 89.6597 356.094 104 378.661 104C391.29 104 399.354 99.1488 409.206 88.5848L398.189 80.0226C398.183 80.031 389.874 90.9895 377.468 90.9895C363.048 90.9895 356.977 79.3111 356.977 73.269H411.075C413.917 50.1328 398.775 30.3656 376.571 30.3656ZM357.02 61.0967C357.145 59.7487 359.023 43.3761 376.442 43.3761C393.861 43.3761 395.978 59.7464 396.099 61.0967H357.02Z" fill="currentColor" />
                    </svg>

                    {{-- Light Mode 12 SVG --}}
                    <svg class="w-[448px] max-w-none relative -mt-[4.9rem] -ml-8 lg:ml-0 lg:-mt-[6.6rem] dark:hidden" viewBox="0 0 440 376" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M188.263 355.73L188.595 355.73C195.441 348.845 205.766 339.761 219.569 328.477C232.93 317.193 242.978 308.205 249.714 301.511C256.34 294.626 260.867 287.358 263.296 279.708C265.725 272.058 264.565 264.121 259.816 255.896C254.516 246.716 247.062 239.352 237.454 233.805C227.957 228.067 217.908 225.198 207.307 225.198C196.927 225.197 190.136 227.97 186.934 233.516C183.621 238.872 184.726 246.331 190.247 255.894L125.647 255.891C116.371 239.825 112.395 225.481 113.72 212.858C115.265 200.235 121.559 190.481 132.602 183.596C143.754 176.52 158.607 172.982 177.159 172.983C196.594 172.984 215.863 176.523 234.968 183.6C253.961 190.486 271.299 200.241 286.98 212.864C302.661 225.488 315.14 239.833 324.416 255.899C333.03 270.817 336.841 283.918 335.847 295.203C335.075 306.487 331.376 316.336 324.75 324.751C318.346 333.167 308.408 343.494 294.936 355.734L377.094 355.737L405.917 405.656L217.087 405.649L188.263 355.73Z" fill="black" />
                            <path d="M9.11884 226.339L-13.7396 226.338L-42.7286 176.132L43.0733 176.135L175.595 405.649L112.651 405.647L9.11884 226.339Z" fill="black" />
                            <path d="M188.263 355.73L188.595 355.73C195.441 348.845 205.766 339.761 219.569 328.477C232.93 317.193 242.978 308.205 249.714 301.511C256.34 294.626 260.867 287.358 263.296 279.708C265.725 272.058 264.565 264.121 259.816 255.896C254.516 246.716 247.062 239.352 237.454 233.805C227.957 228.067 217.908 225.198 207.307 225.198C196.927 225.197 190.136 227.97 186.934 233.516C183.621 238.872 184.726 246.331 190.247 255.894L125.647 255.891C116.371 239.825 112.395 225.481 113.72 212.858C115.265 200.235 121.559 190.481 132.602 183.596C143.754 176.52 158.607 172.982 177.159 172.983C196.594 172.984 215.863 176.523 234.968 183.6C253.961 190.486 271.299 200.241 286.98 212.864C302.661 225.488 315.14 239.833 324.416 255.899C333.03 270.817 336.841 283.918 335.847 295.203C335.075 306.487 331.376 316.336 324.75 324.751C318.346 333.167 308.408 343.494 294.936 355.734L377.094 355.737L405.917 405.656L217.087 405.649L188.263 355.73Z" stroke="#1B1B18" stroke-width="1" />
                            <path d="M9.11884 226.339L-13.7396 226.338L-42.7286 176.132L43.0733 176.135L175.595 405.649L112.651 405.647L9.11884 226.339Z" stroke="#1B1B18" stroke-width="1" />
                            <path d="M204.592 327.449L204.923 327.449C211.769 320.564 222.094 311.479 235.897 300.196C249.258 288.912 259.306 279.923 266.042 273.23C272.668 266.345 277.195 259.077 279.624 251.427C282.053 243.777 280.893 235.839 276.145 227.615C270.844 218.435 263.39 211.071 253.782 205.524C244.285 199.786 234.236 196.917 223.635 196.916C213.255 196.916 206.464 199.689 203.262 205.235C199.949 210.59 201.054 218.049 206.575 227.612L141.975 227.61C132.699 211.544 128.723 197.2 130.048 184.577C131.593 171.954 137.887 162.2 148.93 155.315C160.083 148.239 174.935 144.701 193.487 144.702C212.922 144.703 232.192 148.242 251.296 155.319C270.289 162.205 287.627 171.96 303.308 184.583C318.989 197.207 331.468 211.552 340.745 227.618C349.358 242.536 353.169 255.637 352.175 266.921C351.403 278.205 347.704 288.055 341.078 296.47C334.674 304.885 324.736 315.213 311.264 327.453L393.422 327.456L422.246 377.375L233.415 377.368L204.592 327.449Z" fill="#F8B803" />
                            <path d="M25.447 198.058L2.58852 198.057L-26.4005 147.851L59.4015 147.854L191.923 377.368L128.979 377.365L25.447 198.058Z" fill="#F8B803" />
                            <path d="M204.592 327.449L204.923 327.449C211.769 320.564 222.094 311.479 235.897 300.196C249.258 288.912 259.306 279.923 266.042 273.23C272.668 266.345 277.195 259.077 279.624 251.427C282.053 243.777 280.893 235.839 276.145 227.615C270.844 218.435 263.39 211.071 253.782 205.524C244.285 199.786 234.236 196.917 223.635 196.916C213.255 196.916 206.464 199.689 203.262 205.235C199.949 210.59 201.054 218.049 206.575 227.612L141.975 227.61C132.699 211.544 128.723 197.2 130.048 184.577C131.593 171.954 137.887 162.2 148.93 155.315C160.083 148.239 174.935 144.701 193.487 144.702C212.922 144.703 232.192 148.242 251.296 155.319C270.289 162.205 287.627 171.96 303.308 184.583C318.989 197.207 331.468 211.552 340.745 227.618C349.358 242.536 353.169 255.637 352.175 266.921C351.403 278.205 347.704 288.055 341.078 296.47C334.674 304.885 324.736 315.213 311.264 327.453L393.422 327.456L422.246 377.375L233.415 377.368L204.592 327.449Z" stroke="#1B1B18" stroke-width="1" />
                            <path d="M25.447 198.058L2.58852 198.057L-26.4005 147.851L59.4015 147.854L191.923 377.368L128.979 377.365L25.447 198.058Z" stroke="#1B1B18" stroke-width="1" />
                        </g>
                        <g style="mix-blend-mode: hard-light" class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M217.342 305.363L217.673 305.363C224.519 298.478 234.844 289.393 248.647 278.11C262.008 266.826 272.056 257.837 278.792 251.144C285.418 244.259 289.945 236.991 292.374 229.341C294.803 221.691 293.643 213.753 288.895 205.529C283.594 196.349 276.14 188.985 266.532 183.438C257.035 177.7 246.986 174.831 236.385 174.83C226.005 174.83 219.214 177.603 216.012 183.149C212.699 188.504 213.804 195.963 219.325 205.527L154.725 205.524C145.449 189.458 141.473 175.114 142.798 162.491C144.343 149.868 150.637 140.114 161.68 133.229C172.833 126.153 187.685 122.615 206.237 122.616C225.672 122.617 244.942 126.156 264.046 133.233C283.039 140.119 300.377 149.874 316.058 162.497C331.739 175.121 344.218 189.466 353.495 205.532C362.108 220.45 365.919 233.551 364.925 244.835C364.153 256.12 360.454 265.969 353.828 274.384C347.424 282.799 337.486 293.127 324.014 305.367L406.172 305.37L434.996 355.289L246.165 355.282L217.342 305.363Z" fill="#F0ACB8" />
                            <path d="M38.197 175.972L15.3385 175.971L-13.6505 125.765L72.1515 125.768L204.673 355.282L141.729 355.279L38.197 175.972Z" fill="#F0ACB8" />
                            <path d="M217.342 305.363L217.673 305.363C224.519 298.478 234.844 289.393 248.647 278.11C262.008 266.826 272.056 257.837 278.792 251.144C285.418 244.259 289.945 236.991 292.374 229.341C294.803 221.691 293.643 213.753 288.895 205.529C283.594 196.349 276.14 188.985 266.532 183.438C257.035 177.7 246.986 174.831 236.385 174.83C226.005 174.83 219.214 177.603 216.012 183.149C212.699 188.504 213.804 195.963 219.325 205.527L154.725 205.524C145.449 189.458 141.473 175.114 142.798 162.491C144.343 149.868 150.637 140.114 161.68 133.229C172.833 126.153 187.685 122.615 206.237 122.616C225.672 122.617 244.942 126.156 264.046 133.233C283.039 140.119 300.377 149.874 316.058 162.497C331.739 175.121 344.218 189.466 353.495 205.532C362.108 220.45 365.919 233.551 364.925 244.835C364.153 256.12 360.454 265.969 353.828 274.384C347.424 282.799 337.486 293.127 324.014 305.367L406.172 305.37L434.996 355.289L246.165 355.282L217.342 305.363Z" stroke="#1B1B18" stroke-width="1" />
                            <path d="M38.197 175.972L15.3385 175.971L-13.6505 125.765L72.1515 125.768L204.673 355.282L141.729 355.279L38.197 175.972Z" stroke="#1B1B18" stroke-width="1" />
                        </g>
                        <g style="mix-blend-mode: plus-darker" class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M230.951 281.792L231.282 281.793C238.128 274.907 248.453 265.823 262.256 254.539C275.617 243.256 285.666 234.267 292.402 227.573C299.027 220.688 303.554 213.421 305.983 205.771C308.412 198.12 307.253 190.183 302.504 181.959C297.203 172.778 289.749 165.415 280.142 159.868C270.645 154.13 260.596 151.26 249.995 151.26C239.615 151.26 232.823 154.033 229.621 159.579C226.309 164.934 227.413 172.393 232.935 181.956L168.335 181.954C159.058 165.888 155.082 151.543 156.407 138.92C157.953 126.298 164.247 116.544 175.289 109.659C186.442 102.583 201.294 99.045 219.846 99.0457C239.281 99.0464 258.551 102.585 277.655 109.663C296.649 116.549 313.986 126.303 329.667 138.927C345.349 151.551 357.827 165.895 367.104 181.961C375.718 196.88 379.528 209.981 378.535 221.265C377.762 232.549 374.063 242.399 367.438 250.814C361.033 259.229 351.095 269.557 337.624 281.796L419.782 281.8L448.605 331.719L259.774 331.712L230.951 281.792Z" fill="#F3BEC7" />
                            <path d="M51.8063 152.402L28.9479 152.401L-0.0411453 102.195L85.7608 102.198L218.282 331.711L155.339 331.709L51.8063 152.402Z" fill="#F3BEC7" />
                            <path d="M230.951 281.792L231.282 281.793C238.128 274.907 248.453 265.823 262.256 254.539C275.617 243.256 285.666 234.267 292.402 227.573C299.027 220.688 303.554 213.421 305.983 205.771C308.412 198.12 307.253 190.183 302.504 181.959C297.203 172.778 289.749 165.415 280.142 159.868C270.645 154.13 260.596 151.26 249.995 151.26C239.615 151.26 232.823 154.033 229.621 159.579C226.309 164.934 227.413 172.393 232.935 181.956L168.335 181.954C159.058 165.888 155.082 151.543 156.407 138.92C157.953 126.298 164.247 116.544 175.289 109.659C186.442 102.583 201.294 99.045 219.846 99.0457C239.281 99.0464 258.551 102.585 277.655 109.663C296.649 116.549 313.986 126.303 329.667 138.927C345.349 151.551 357.827 165.895 367.104 181.961C375.718 196.88 379.528 209.981 378.535 221.265C377.762 232.549 374.063 242.399 367.438 250.814C361.033 259.229 351.095 269.557 337.624 281.796L419.782 281.8L448.605 331.719L259.774 331.712L230.951 281.792Z" stroke="#1B1B18" stroke-width="1" />
                            <path d="M51.8063 152.402L28.9479 152.401L-0.0411453 102.195L85.7608 102.198L218.282 331.711L155.339 331.709L51.8063 152.402Z" stroke="#1B1B18" stroke-width="1" />
                        </g>
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M188.467 355.363L188.798 355.363C195.644 348.478 205.969 339.393 219.772 328.11C233.133 316.826 243.181 307.837 249.917 301.144C253.696 297.217 256.792 293.166 259.205 288.991C261.024 285.845 262.455 282.628 263.499 279.341C265.928 271.691 264.768 263.753 260.02 255.529C254.719 246.349 247.265 238.985 237.657 233.438C228.16 227.7 218.111 224.831 207.51 224.83C197.13 224.83 190.339 227.603 187.137 233.149C183.824 238.504 184.929 245.963 190.45 255.527L125.851 255.524C116.574 239.458 112.598 225.114 113.923 212.491C114.615 206.836 116.261 201.756 118.859 197.253C122.061 191.704 126.709 187.03 132.805 183.229C143.958 176.153 158.81 172.615 177.362 172.616C196.797 172.617 216.067 176.156 235.171 183.233C254.164 190.119 271.502 199.874 287.183 212.497C302.864 225.121 315.343 239.466 324.62 255.532C333.233 270.45 337.044 283.551 336.05 294.835C335.46 303.459 333.16 311.245 329.151 318.194C327.915 320.337 326.515 322.4 324.953 324.384C318.549 332.799 308.611 343.127 295.139 355.367L377.297 355.37L406.121 405.289L217.29 405.282L188.467 355.363Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M9.32197 225.972L-13.5365 225.971L-42.5255 175.765L43.2765 175.768L175.798 405.282L112.854 405.279L9.32197 225.972Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M345.247 111.915C329.566 99.2919 312.229 89.5371 293.235 82.6512L235.167 183.228C254.161 190.114 271.498 199.869 287.179 212.492L345.247 111.915Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M382.686 154.964C373.41 138.898 360.931 124.553 345.25 111.93L287.182 212.506C302.863 225.13 315.342 239.475 324.618 255.541L382.686 154.964Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M293.243 82.6472C274.139 75.57 254.869 72.031 235.434 72.0303L177.366 172.607C196.801 172.608 216.071 176.147 235.175 183.224L293.243 82.6472Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M394.118 194.257C395.112 182.973 391.301 169.872 382.688 154.953L324.619 255.53C333.233 270.448 337.044 283.55 336.05 294.834L394.118 194.257Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M235.432 72.0311C216.88 72.0304 202.027 75.5681 190.875 82.6442L132.806 183.221C143.959 176.145 158.812 172.607 177.363 172.608L235.432 72.0311Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M265.59 124.25C276.191 124.251 286.24 127.12 295.737 132.858L237.669 233.435C228.172 227.697 218.123 224.828 207.522 224.827L265.59 124.25Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M295.719 132.859C305.326 138.406 312.78 145.77 318.081 154.95L260.013 255.527C254.712 246.347 247.258 238.983 237.651 233.436L295.719 132.859Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M387.218 217.608C391.227 210.66 393.527 202.874 394.117 194.25L336.049 294.827C335.459 303.451 333.159 311.237 329.15 318.185L387.218 217.608Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M245.211 132.577C248.413 127.03 255.204 124.257 265.584 124.258L207.516 224.835C197.136 224.834 190.345 227.607 187.143 233.154L245.211 132.577Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M318.094 154.945C322.842 163.17 324.002 171.107 321.573 178.757L263.505 279.334C265.934 271.684 264.774 263.746 260.026 255.522L318.094 154.945Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M176.925 96.6737C180.127 91.1249 184.776 86.4503 190.871 82.6499L132.803 183.227C126.708 187.027 122.059 191.702 118.857 197.25L176.925 96.6737Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M387.226 217.606C385.989 219.749 384.59 221.813 383.028 223.797L324.96 324.373C326.522 322.39 327.921 320.326 329.157 318.183L387.226 217.606Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M317.269 188.408C319.087 185.262 320.519 182.045 321.562 178.758L263.494 279.335C262.451 282.622 261.019 285.839 259.201 288.985L317.269 188.408Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M245.208 132.573C241.895 137.928 243 145.387 248.522 154.95L190.454 255.527C184.932 245.964 183.827 238.505 187.14 233.15L245.208 132.573Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M176.93 96.6719C174.331 101.175 172.686 106.255 171.993 111.91L113.925 212.487C114.618 206.831 116.263 201.752 118.862 197.249L176.93 96.6719Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M317.266 188.413C314.853 192.589 311.757 196.64 307.978 200.566L249.91 301.143C253.689 297.216 256.785 293.166 259.198 288.99L317.266 188.413Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M464.198 304.708L435.375 254.789L377.307 355.366L406.13 405.285L464.198 304.708Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M353.209 254.787C366.68 242.548 376.618 232.22 383.023 223.805L324.955 324.382C318.55 332.797 308.612 343.124 295.141 355.364L353.209 254.787Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M435.37 254.787L353.212 254.784L295.144 355.361L377.302 355.364L435.37 254.787Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M183.921 154.947L248.521 154.95L190.453 255.527L125.853 255.524L183.921 154.947Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M171.992 111.914C170.668 124.537 174.643 138.881 183.92 154.947L125.852 255.524C116.575 239.458 112.599 225.114 113.924 212.491L171.992 111.914Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M307.987 200.562C301.251 207.256 291.203 216.244 277.842 227.528L219.774 328.105C233.135 316.821 243.183 307.832 249.919 301.139L307.987 200.562Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M15.5469 75.1797L44.5359 125.386L-13.5321 225.963L-42.5212 175.756L15.5469 75.1797Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M277.836 227.536C264.033 238.82 253.708 247.904 246.862 254.789L188.794 355.366C195.64 348.481 205.965 339.397 219.768 328.113L277.836 227.536Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M275.358 304.706L464.189 304.713L406.12 405.29L217.29 405.283L275.358 304.706Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M44.5279 125.39L67.3864 125.39L9.31834 225.967L-13.5401 225.966L44.5279 125.39Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M101.341 75.1911L233.863 304.705L175.795 405.282L43.2733 175.768L101.341 75.1911ZM15.5431 75.19L-42.525 175.767L43.277 175.77L101.345 75.1932L15.5431 75.19Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M246.866 254.784L246.534 254.784L188.466 355.361L188.798 355.361L246.866 254.784Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M246.539 254.781L275.362 304.701L217.294 405.277L188.471 355.358L246.539 254.781Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M67.3906 125.391L170.923 304.698L112.855 405.275L9.32257 225.967L67.3906 125.391Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                            <path d="M170.921 304.699L233.865 304.701L175.797 405.278L112.853 405.276L170.921 304.699Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="bevel" />
                        </g>
                        <g style="mix-blend-mode: hard-light" class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M246.544 254.79L246.875 254.79C253.722 247.905 264.046 238.82 277.849 227.537C291.21 216.253 301.259 207.264 307.995 200.57C314.62 193.685 319.147 186.418 321.577 178.768C324.006 171.117 322.846 163.18 318.097 154.956C312.796 145.775 305.342 138.412 295.735 132.865C286.238 127.127 276.189 124.258 265.588 124.257C255.208 124.257 248.416 127.03 245.214 132.576C241.902 137.931 243.006 145.39 248.528 154.953L183.928 154.951C174.652 138.885 170.676 124.541 172 111.918C173.546 99.2946 179.84 89.5408 190.882 82.6559C202.035 75.5798 216.887 72.0421 235.439 72.0428C254.874 72.0435 274.144 75.5825 293.248 82.6598C312.242 89.5457 329.579 99.3005 345.261 111.924C360.942 124.548 373.421 138.892 382.697 154.958C391.311 169.877 395.121 182.978 394.128 194.262C393.355 205.546 389.656 215.396 383.031 223.811C376.627 232.226 366.688 242.554 353.217 254.794L435.375 254.797L464.198 304.716L275.367 304.709L246.544 254.79Z" fill="#F0ACB8" />
                            <path d="M246.544 254.79L246.875 254.79C253.722 247.905 264.046 238.82 277.849 227.537C291.21 216.253 301.259 207.264 307.995 200.57C314.62 193.685 319.147 186.418 321.577 178.768C324.006 171.117 322.846 163.18 318.097 154.956C312.796 145.775 305.342 138.412 295.735 132.865C286.238 127.127 276.189 124.258 265.588 124.257C255.208 124.257 248.416 127.03 245.214 132.576C241.902 137.931 243.006 145.39 248.528 154.953L183.928 154.951C174.652 138.885 170.676 124.541 172 111.918C173.546 99.2946 179.84 89.5408 190.882 82.6559C202.035 75.5798 216.887 72.0421 235.439 72.0428C254.874 72.0435 274.144 75.5825 293.248 82.6598C312.242 89.5457 329.579 99.3005 345.261 111.924C360.942 124.548 373.421 138.892 382.697 154.958C391.311 169.877 395.121 182.978 394.128 194.262C393.355 205.546 389.656 215.396 383.031 223.811C376.627 232.226 366.688 242.554 353.217 254.794L435.375 254.797L464.198 304.716L275.367 304.709L246.544 254.79Z" stroke="#1B1B18" stroke-width="1" stroke-linejoin="round" />
                        </g>
                        <g style="mix-blend-mode: hard-light" class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M67.41 125.402L44.5515 125.401L15.5625 75.1953L101.364 75.1985L233.886 304.712L170.942 304.71L67.41 125.402Z" fill="#F0ACB8" />
                            <path d="M67.41 125.402L44.5515 125.401L15.5625 75.1953L101.364 75.1985L233.886 304.712L170.942 304.71L67.41 125.402Z" stroke="#1B1B18" stroke-width="1" />
                        </g>
                    </svg>

                    {{-- Dark Mode 12 SVG --}}
                    <svg class="w-[448px] max-w-none relative -mt-[4.9rem] -ml-8 lg:ml-0 lg:-mt-[6.6rem] hidden dark:block" viewBox="0 0 440 376" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M188.263 355.73L188.595 355.73C195.441 348.845 205.766 339.761 219.569 328.477C232.93 317.193 242.978 308.205 249.714 301.511C256.34 294.626 260.867 287.358 263.296 279.708C265.725 272.058 264.565 264.121 259.816 255.896C254.516 246.716 247.062 239.352 237.454 233.805C227.957 228.067 217.908 225.198 207.307 225.198C196.927 225.197 190.136 227.97 186.934 233.516C183.621 238.872 184.726 246.331 190.247 255.894L125.647 255.891C116.371 239.825 112.395 225.481 113.72 212.858C115.265 200.235 121.559 190.481 132.602 183.596C143.754 176.52 158.607 172.982 177.159 172.983C196.594 172.984 215.863 176.523 234.968 183.6C253.961 190.486 271.299 200.241 286.98 212.864C302.661 225.488 315.14 239.833 324.416 255.899C333.03 270.817 336.841 283.918 335.847 295.203C335.075 306.487 331.376 316.336 324.75 324.751C318.346 333.167 308.408 343.494 294.936 355.734L377.094 355.737L405.917 405.656L217.087 405.649L188.263 355.73Z" fill="black"/>
                            <path d="M9.11884 226.339L-13.7396 226.338L-42.7286 176.132L43.0733 176.135L175.595 405.649L112.651 405.647L9.11884 226.339Z" fill="black"/>
                            <path d="M188.263 355.73L188.595 355.73C195.441 348.845 205.766 339.761 219.569 328.477C232.93 317.193 242.978 308.205 249.714 301.511C256.34 294.626 260.867 287.358 263.296 279.708C265.725 272.058 264.565 264.121 259.816 255.896C254.516 246.716 247.062 239.352 237.454 233.805C227.957 228.067 217.908 225.198 207.307 225.198C196.927 225.197 190.136 227.97 186.934 233.516C183.621 238.872 184.726 246.331 190.247 255.894L125.647 255.891C116.371 239.825 112.395 225.481 113.72 212.858C115.265 200.235 121.559 190.481 132.602 183.596C143.754 176.52 158.607 172.982 177.159 172.983C196.594 172.984 215.863 176.523 234.968 183.6C253.961 190.486 271.299 200.241 286.98 212.864C302.661 225.488 315.14 239.833 324.416 255.899C333.03 270.817 336.841 283.918 335.847 295.203C335.075 306.487 331.376 316.336 324.75 324.751C318.346 333.167 308.408 343.494 294.936 355.734L377.094 355.737L405.917 405.656L217.087 405.649L188.263 355.73Z" stroke="#FF750F" stroke-width="1"/>
                            <path d="M9.11884 226.339L-13.7396 226.338L-42.7286 176.132L43.0733 176.135L175.595 405.649L112.651 405.647L9.11884 226.339Z" stroke="#FF750F" stroke-width="1"/>
                            <path d="M204.592 327.449L204.923 327.449C211.769 320.564 222.094 311.479 235.897 300.196C249.258 288.912 259.306 279.923 266.042 273.23C272.668 266.345 277.195 259.077 279.624 251.427C282.053 243.777 280.893 235.839 276.145 227.615C270.844 218.435 263.39 211.071 253.782 205.524C244.285 199.786 234.236 196.917 223.635 196.916C213.255 196.916 206.464 199.689 203.262 205.235C199.949 210.59 201.054 218.049 206.575 227.612L141.975 227.61C132.699 211.544 128.723 197.2 130.048 184.577C131.593 171.954 137.887 162.2 148.93 155.315C160.083 148.239 174.935 144.701 193.487 144.702C212.922 144.703 232.192 148.242 251.296 155.319C270.289 162.205 287.627 171.96 303.308 184.583C318.989 197.207 331.468 211.552 340.745 227.618C349.358 242.536 353.169 255.637 352.175 266.921C351.403 278.205 347.704 288.055 341.078 296.47C334.674 304.885 324.736 315.213 311.264 327.453L393.422 327.456L422.246 377.375L233.415 377.368L204.592 327.449Z" fill="#391800"/>
                            <path d="M25.447 198.058L2.58852 198.057L-26.4005 147.851L59.4015 147.854L191.923 377.368L128.979 377.365L25.447 198.058Z" fill="#391800"/>
                            <path d="M204.592 327.449L204.923 327.449C211.769 320.564 222.094 311.479 235.897 300.196C249.258 288.912 259.306 279.923 266.042 273.23C272.668 266.345 277.195 259.077 279.624 251.427C282.053 243.777 280.893 235.839 276.145 227.615C270.844 218.435 263.39 211.071 253.782 205.524C244.285 199.786 234.236 196.917 223.635 196.916C213.255 196.916 206.464 199.689 203.262 205.235C199.949 210.59 201.054 218.049 206.575 227.612L141.975 227.61C132.699 211.544 128.723 197.2 130.048 184.577C131.593 171.954 137.887 162.2 148.93 155.315C160.083 148.239 174.935 144.701 193.487 144.702C212.922 144.703 232.192 148.242 251.296 155.319C270.289 162.205 287.627 171.96 303.308 184.583C318.989 197.207 331.468 211.552 340.745 227.618C349.358 242.536 353.169 255.637 352.175 266.921C351.403 278.205 347.704 288.055 341.078 296.47C334.674 304.885 324.736 315.213 311.264 327.453L393.422 327.456L422.246 377.375L233.415 377.368L204.592 327.449Z" stroke="#FF750F" stroke-width="1"/>
                            <path d="M25.447 198.058L2.58852 198.057L-26.4005 147.851L59.4015 147.854L191.923 377.368L128.979 377.365L25.447 198.058Z" stroke="#FF750F" stroke-width="1"/>
                        </g>
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4" style="mix-blend-mode:hard-light">
                            <path d="M217.342 305.363L217.673 305.363C224.519 298.478 234.844 289.393 248.647 278.11C262.008 266.826 272.056 257.837 278.792 251.144C285.418 244.259 289.945 236.991 292.374 229.341C294.803 221.691 293.643 213.753 288.895 205.529C283.594 196.349 276.14 188.985 266.532 183.438C257.035 177.7 246.986 174.831 236.385 174.83C226.005 174.83 219.214 177.603 216.012 183.149C212.699 188.504 213.804 195.963 219.325 205.527L154.725 205.524C145.449 189.458 141.473 175.114 142.798 162.491C144.343 149.868 150.637 140.114 161.68 133.229C172.833 126.153 187.685 122.615 206.237 122.616C225.672 122.617 244.942 126.156 264.046 133.233C283.039 140.119 300.377 149.874 316.058 162.497C331.739 175.121 344.218 189.466 353.495 205.532C362.108 220.45 365.919 233.551 364.925 244.835C364.153 256.12 360.454 265.969 353.828 274.384C347.424 282.799 337.486 293.127 324.014 305.367L406.172 305.37L434.996 355.289L246.165 355.282L217.342 305.363Z" fill="#733000"/>
                            <path d="M38.197 175.972L15.3385 175.971L-13.6505 125.765L72.1515 125.768L204.673 355.282L141.729 355.279L38.197 175.972Z" fill="#733000"/>
                            <path d="M217.342 305.363L217.673 305.363C224.519 298.478 234.844 289.393 248.647 278.11C262.008 266.826 272.056 257.837 278.792 251.144C285.418 244.259 289.945 236.991 292.374 229.341C294.803 221.691 293.643 213.753 288.895 205.529C283.594 196.349 276.14 188.985 266.532 183.438C257.035 177.7 246.986 174.831 236.385 174.83C226.005 174.83 219.214 177.603 216.012 183.149C212.699 188.504 213.804 195.963 219.325 205.527L154.725 205.524C145.449 189.458 141.473 175.114 142.798 162.491C144.343 149.868 150.637 140.114 161.68 133.229C172.833 126.153 187.685 122.615 206.237 122.616C225.672 122.617 244.942 126.156 264.046 133.233C283.039 140.119 300.377 149.874 316.058 162.497C331.739 175.121 344.218 189.466 353.495 205.532C362.108 220.45 365.919 233.551 364.925 244.835C364.153 256.12 360.454 265.969 353.828 274.384C347.424 282.799 337.486 293.127 324.014 305.367L406.172 305.37L434.996 355.289L246.165 355.282L217.342 305.363Z" stroke="#FF750F" stroke-width="1"/>
                            <path d="M38.197 175.972L15.3385 175.971L-13.6505 125.765L72.1515 125.768L204.673 355.282L141.729 355.279L38.197 175.972Z" stroke="#FF750F" stroke-width="1"/>
                        </g>
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M217.342 305.363L217.673 305.363C224.519 298.478 234.844 289.393 248.647 278.11C262.008 266.826 272.056 257.837 278.792 251.144C285.418 244.259 289.945 236.991 292.374 229.341C294.803 221.691 293.643 213.753 288.895 205.529C283.594 196.349 276.14 188.985 266.532 183.438C257.035 177.7 246.986 174.831 236.385 174.83C226.005 174.83 219.214 177.603 216.012 183.149C212.699 188.504 213.804 195.963 219.325 205.527L154.726 205.524C145.449 189.458 141.473 175.114 142.798 162.491C144.343 149.868 150.637 140.114 161.68 133.229C172.833 126.153 187.685 122.615 206.237 122.616C225.672 122.617 244.942 126.156 264.046 133.233C283.039 140.119 300.377 149.874 316.058 162.497C331.739 175.121 344.218 189.466 353.495 205.532C362.108 220.45 365.919 233.551 364.925 244.835C364.153 256.12 360.454 265.969 353.828 274.384C347.424 282.799 337.486 293.127 324.014 305.367L406.172 305.37L434.996 355.289L246.165 355.282L217.342 305.363Z" stroke="#FF750F" stroke-width="1"/>
                            <path d="M38.197 175.972L15.3385 175.971L-13.6505 125.765L72.1515 125.768L204.673 355.282L141.729 355.279L38.197 175.972Z" stroke="#FF750F" stroke-width="1"/>
                        </g>
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4">
                            <path d="M188.467 355.363L188.798 355.363C195.644 348.478 205.969 339.393 219.772 328.11C233.133 316.826 243.181 307.837 249.917 301.144C253.696 297.217 256.792 293.166 259.205 288.991C261.024 285.845 262.455 282.628 263.499 279.341C265.928 271.691 264.768 263.753 260.02 255.529C254.719 246.349 247.265 238.985 237.657 233.438C228.16 227.7 218.111 224.831 207.51 224.83C197.13 224.83 190.339 227.603 187.137 233.149C183.824 238.504 184.929 245.963 190.45 255.527L125.851 255.524C116.574 239.458 112.598 225.114 113.923 212.491C114.615 206.836 116.261 201.756 118.859 197.253C122.061 191.704 126.709 187.03 132.805 183.229C143.958 176.153 158.81 172.615 177.362 172.616C196.797 172.617 216.067 176.156 235.171 183.233C254.164 190.119 271.502 199.874 287.183 212.497C302.864 225.121 315.343 239.466 324.62 255.532C333.233 270.45 337.044 283.551 336.05 294.835C335.46 303.459 333.16 311.245 329.151 318.194C327.915 320.337 326.515 322.4 324.953 324.384C318.549 332.799 308.611 343.127 295.139 355.367L377.297 355.37L406.121 405.289L217.29 405.282L188.467 355.363Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M9.32197 225.972L-13.5365 225.971L-42.5255 175.765L43.2765 175.768L175.798 405.282L112.854 405.279L9.32197 225.972Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M345.247 111.915C329.566 99.2919 312.229 89.5371 293.235 82.6512L235.167 183.228C254.161 190.114 271.498 199.869 287.179 212.492L345.247 111.915Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M382.686 154.964C373.41 138.898 360.931 124.553 345.25 111.93L287.182 212.506C302.863 225.13 315.342 239.475 324.618 255.541L382.686 154.964Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M293.243 82.6472C274.139 75.57 254.869 72.031 235.434 72.0303L177.366 172.607C196.801 172.608 216.071 176.147 235.175 183.224L293.243 82.6472Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M394.118 194.257C395.112 182.973 391.301 169.872 382.688 154.953L324.619 255.53C333.233 270.448 337.044 283.55 336.05 294.834L394.118 194.257Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M235.432 72.0311C216.88 72.0304 202.027 75.5681 190.875 82.6442L132.806 183.221C143.959 176.145 158.812 172.607 177.363 172.608L235.432 72.0311Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M265.59 124.25C276.191 124.251 286.24 127.12 295.737 132.858L237.669 233.435C228.172 227.697 218.123 224.828 207.522 224.827L265.59 124.25Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M295.719 132.859C305.326 138.406 312.78 145.77 318.081 154.95L260.013 255.527C254.712 246.347 247.258 238.983 237.651 233.436L295.719 132.859Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M387.218 217.608C391.227 210.66 393.527 202.874 394.117 194.25L336.049 294.827C335.459 303.451 333.159 311.237 329.15 318.185L387.218 217.608Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M245.211 132.577C248.413 127.03 255.204 124.257 265.584 124.258L207.516 224.835C197.136 224.834 190.345 227.607 187.143 233.154L245.211 132.577Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M318.094 154.945C322.842 163.17 324.002 171.107 321.573 178.757L263.505 279.334C265.934 271.684 264.774 263.746 260.026 255.522L318.094 154.945Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M176.925 96.6737C180.127 91.1249 184.776 86.4503 190.871 82.6499L132.803 183.227C126.708 187.027 122.059 191.702 118.857 197.25L176.925 96.6737Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M387.226 217.606C385.989 219.749 384.59 221.813 383.028 223.797L324.96 324.373C326.522 322.39 327.921 320.326 329.157 318.183L387.226 217.606Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M317.269 188.408C319.087 185.262 320.519 182.045 321.562 178.758L263.494 279.335C262.451 282.622 261.019 285.839 259.201 288.985L317.269 188.408Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M245.208 132.573C241.895 137.928 243 145.387 248.522 154.95L190.454 255.527C184.932 245.964 183.827 238.505 187.14 233.15L245.208 132.573Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M176.93 96.6719C174.331 101.175 172.686 106.255 171.993 111.91L113.925 212.487C114.618 206.831 116.263 201.752 118.862 197.249L176.93 96.6719Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M317.266 188.413C314.853 192.589 311.757 196.64 307.978 200.566L249.91 301.143C253.689 297.216 256.785 293.166 259.198 288.99L317.266 188.413Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M464.198 304.708L435.375 254.789L377.307 355.366L406.13 405.285L464.198 304.708Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M353.209 254.787C366.68 242.548 376.618 232.22 383.023 223.805L324.955 324.382C318.55 332.797 308.612 343.124 295.141 355.364L353.209 254.787Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M435.37 254.787L353.212 254.784L295.144 355.361L377.302 355.364L435.37 254.787Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M183.921 154.947L248.521 154.95L190.453 255.527L125.853 255.524L183.921 154.947Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M171.992 111.914C170.668 124.537 174.643 138.881 183.92 154.947L125.852 255.524C116.575 239.458 112.599 225.114 113.924 212.491L171.992 111.914Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M307.987 200.562C301.251 207.256 291.203 216.244 277.842 227.528L219.774 328.105C233.135 316.821 243.183 307.832 249.919 301.139L307.987 200.562Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M15.5469 75.1797L44.5359 125.386L-13.5321 225.963L-42.5212 175.756L15.5469 75.1797Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M277.836 227.536C264.033 238.82 253.708 247.904 246.862 254.789L188.794 355.366C195.64 348.481 205.965 339.397 219.768 328.113L277.836 227.536Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M275.358 304.706L464.189 304.713L406.12 405.29L217.29 405.283L275.358 304.706Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M44.5279 125.39L67.3864 125.39L9.31834 225.967L-13.5401 225.966L44.5279 125.39Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M101.341 75.1911L233.863 304.705L175.795 405.282L43.2733 175.768L101.341 75.1911ZM15.5431 75.19L-42.525 175.767L43.277 175.77L101.345 75.1932L15.5431 75.19Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M246.866 254.784L246.534 254.784L188.466 355.361L188.798 355.361L246.866 254.784Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M246.539 254.781L275.362 304.701L217.294 405.277L188.471 355.358L246.539 254.781Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M67.3906 125.391L170.923 304.698L112.855 405.275L9.32257 225.967L67.3906 125.391Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                            <path d="M170.921 304.699L233.865 304.701L175.797 405.278L112.853 405.276L170.921 304.699Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="bevel"/>
                        </g>
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4" style="mix-blend-mode:hard-light">
                            <path d="M246.544 254.79L246.875 254.79C253.722 247.905 264.046 238.82 277.849 227.537C291.21 216.253 301.259 207.264 307.995 200.57C314.62 193.685 319.147 186.418 321.577 178.768C324.006 171.117 322.846 163.18 318.097 154.956C312.796 145.775 305.342 138.412 295.735 132.865C286.238 127.127 276.189 124.258 265.588 124.257C255.208 124.257 248.416 127.03 245.214 132.576C241.902 137.931 243.006 145.39 248.528 154.953L183.928 154.951C174.652 138.885 170.676 124.541 172 111.918C173.546 99.2946 179.84 89.5408 190.882 82.6559C202.035 75.5798 216.887 72.0421 235.439 72.0428C254.874 72.0435 274.144 75.5825 293.248 82.6598C312.242 89.5457 329.579 99.3005 345.261 111.924C360.942 124.548 373.421 138.892 382.697 154.958C391.311 169.877 395.121 182.978 394.128 194.262C393.355 205.546 389.656 215.396 383.031 223.811C376.627 232.226 366.688 242.554 353.217 254.794L435.375 254.797L464.198 304.716L275.367 304.709L246.544 254.79Z" fill="#4B0600"/>
                            <path d="M246.544 254.79L246.875 254.79C253.722 247.905 264.046 238.82 277.849 227.537C291.21 216.253 301.259 207.264 307.995 200.57C314.62 193.685 319.147 186.418 321.577 178.768C324.006 171.117 322.846 163.18 318.097 154.956C312.796 145.775 305.342 138.412 295.735 132.865C286.238 127.127 276.189 124.258 265.588 124.257C255.208 124.257 248.416 127.03 245.214 132.576C241.902 137.931 243.006 145.39 248.528 154.953L183.928 154.951C174.652 138.885 170.676 124.541 172 111.918C173.546 99.2946 179.84 89.5408 190.882 82.6559C202.035 75.5798 216.887 72.0421 235.439 72.0428C254.874 72.0435 274.144 75.5825 293.248 82.6598C312.242 89.5457 329.579 99.3005 345.261 111.924C360.942 124.548 373.421 138.892 382.697 154.958C391.311 169.877 395.121 182.978 394.128 194.262C393.355 205.546 389.656 215.396 383.031 223.811C376.627 232.226 366.688 242.554 353.217 254.794L435.375 254.797L464.198 304.716L275.367 304.709L246.544 254.79Z" stroke="#FF750F" stroke-width="1" stroke-linejoin="round"/>
                        </g>
                        <g class="transition-all delay-300 translate-y-0 opacity-100 duration-750 starting:opacity-0 starting:translate-y-4" style="mix-blend-mode:hard-light">
                            <path d="M67.41 125.402L44.5515 125.401L15.5625 75.1953L101.364 75.1985L233.886 304.712L170.942 304.71L67.41 125.402Z" fill="#4B0600"/>
                            <path d="M67.41 125.402L44.5515 125.401L15.5625 75.1953L101.364 75.1985L233.886 304.712L170.942 304.71L67.41 125.402Z" stroke="#FF750F" stroke-width="1"/>
                        </g>
                    </svg>
                    <div class="absolute inset-0 rounded-t-lg lg:rounded-t-none lg:rounded-r-lg shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d]"></div>
                </div>
            </main>
        </div>

        @if (Route::has('login'))
            <div class="h-14.5 hidden lg:block"></div>
        @endif
    </body>
</html>

```

## `resources/views/player-team/create.blade.php`

```blade
<x-guest-layout>
    <form method="POST" action="{{ route('player-team.store') }}">
        @csrf

        <!-- Team Name -->
        <div>
            <x-input-label for="name" :value="__('Dai un nome alla tua squadra')" />
            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Crea Squadra') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>

```

## `resources/views/auction/show.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Asta Pubblica
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            {{-- Info Asta Attiva --}}
            @if(isset($activeAuction) && $activeAuction)
                <div class="mb-6 p-4 rounded-lg {{ $activeAuction->type === 'repair' ? 'bg-orange-100 border border-orange-300' : 'bg-blue-100 border border-blue-300' }}">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-lg {{ $activeAuction->type === 'repair' ? 'text-orange-800' : 'text-blue-800' }}">
                                {{ $activeAuction->type === 'repair' ? '🔧 Asta di Riparazione' : '🏁 Asta Iniziale' }}
                            </h3>
                            <p class="text-sm {{ $activeAuction->type === 'repair' ? 'text-orange-700' : 'text-blue-700' }}">
                                {{ $activeAuction->name }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm {{ $activeAuction->type === 'repair' ? 'text-orange-700' : 'text-blue-700' }}">
                                Durata contratto: <strong>{{ $contractDuration }} {{ $contractDuration == 1 ? 'anno' : 'anni' }}</strong>
                            </p>
                            @if($activeAuction->ends_at)
                                <p class="text-xs {{ $activeAuction->type === 'repair' ? 'text-orange-600' : 'text-blue-600' }}">
                                    Termina: {{ \Carbon\Carbon::parse($activeAuction->ends_at)->format('d/m/Y H:i') }}
                                </p>
                            @endif
                        </div>
                    </div>
                </div>
            @else
                <div class="mb-6 p-4 rounded-lg bg-gray-100 border border-gray-300">
                    <p class="text-gray-600 text-center">
                        ⚠️ Nessuna asta attiva al momento. Contatta l'amministratore.
                    </p>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-medium">Corridori Svincolati</h3>

                    {{-- Sezione per mostrare messaggi di successo o errore --}}
                    @if (session('status'))
                        <div class="mt-4 p-4 text-sm text-green-700 bg-green-100 rounded-lg" role="alert">
                            {{ session('status') }}
                        </div>
                    @endif
                    @if (session('error'))
                        <div class="mt-4 p-4 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                            {{ session('error') }}
                        </div>
                    @endif

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Nome
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Categoria
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Valore
                                    </th>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Contratto
                                    </th>
                                    <th scope="col" class="relative px-6 py-3">
                                        <span class="sr-only">Azione</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse ($riders as $rider)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            {{ $rider->name }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            {{ $rider->category->name ?? 'N/A' }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            @php
                                                $effectiveValue = $rider->current_value ?? $rider->initial_value;
                                                $hasCustomValue = $rider->current_value && $rider->current_value != $rider->initial_value;
                                            @endphp
                                            <span class="{{ $hasCustomValue ? 'font-bold text-blue-600' : 'text-gray-500' }}">
                                                {{ $effectiveValue }}M
                                            </span>
                                            @if($hasCustomValue)
                                                <span class="text-xs text-gray-400 line-through ml-1">{{ $rider->initial_value }}M</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            @if($rider->contract_years)
                                                {{ $rider->contract_years }} anni
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <form method="POST" action="{{ route('auction.buy', $rider) }}">
                                                @csrf
                                                <x-primary-button>Acquista</x-primary-button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">
                                            Nessun corridore svincolato disponibile.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </x-app-layout>

```

## `resources/views/market/index.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
    <div class="flex justify-between items-center">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Mercato Scambi
        </h2>
        <a href="{{ route('market.history') }}" 
           class="text-sm font-medium text-indigo-600 hover:text-indigo-800 flex items-center gap-2">
            📜 Vedi Storico Scambi →
        </a>
    </div>
</x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Sezione per mostrare messaggi di successo e errore --}}
            @if (session('status'))
                <div class="p-4 text-sm text-green-700 bg-green-100 rounded-lg" role="alert">
                    {{ session('status') }}
                </div>
            @endif
            @if (session('error'))
                <div class="p-4 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Sezione Offerte Ricevute --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Offerte Ricevute</h3>
                <div class="mt-4 space-y-4">
                    @forelse($receivedTrades as $trade)
                        <div class="border border-gray-200 rounded-lg p-6 bg-gray-50">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <p class="text-sm text-gray-600">Proposta da:</p>
                                    <p class="text-lg font-semibold text-gray-900">{{ $trade->offeringTeam->name }}</p>
                                </div>
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                    In Attesa
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-4">
                                {{-- Corridori offerti dalla squadra proponente --}}
                                <div>
                                    <h4 class="text-sm font-medium text-gray-700 mb-2">Ti offrono:</h4>
                                    <div class="bg-white rounded-md p-3 border border-gray-200">
                                        @php
                                            $offeredRiders = $trade->riders()->wherePivot('direction', 'offering')->get();
                                        @endphp
                                        @forelse($offeredRiders as $rider)
                                            <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-b-0">
                                                <span class="text-sm text-gray-900">{{ $rider->name }}</span>
                                                <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                            </div>
                                        @empty
                                            <p class="text-sm text-gray-500 italic">Nessun corridore</p>
                                        @endforelse
                                    </div>
                                </div>

                                {{-- Corridori richiesti (dal tuo roster) --}}
                                <div>
                                    <h4 class="text-sm font-medium text-gray-700 mb-2">Ti chiedono:</h4>
                                    <div class="bg-white rounded-md p-3 border border-gray-200">
                                        @php
                                            $requestedRiders = $trade->riders()->wherePivot('direction', 'receiving')->get();
                                        @endphp
                                        @forelse($requestedRiders as $rider)
                                            <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-b-0">
                                                <span class="text-sm text-gray-900">{{ $rider->name }}</span>
                                                <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                            </div>
                                        @empty
                                            <p class="text-sm text-gray-500 italic">Nessun corridore</p>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            {{-- Money adjustment --}}
                            @if($trade->money_adjustment != 0)
                                <div class="mb-4 p-3 bg-blue-50 rounded-md">
                                    <p class="text-sm font-medium text-blue-900">
                                        💰 Aggiustamento monetario:
                                        @if($trade->money_adjustment > 0)
                                            <span class="text-red-600">Tu paghi {{ $trade->money_adjustment }}M</span>
                                        @else
                                            <span class="text-green-600">Tu ricevi {{ abs($trade->money_adjustment) }}M</span>
                                        @endif
                                    </p>
                                </div>
                            @endif

                            {{-- Bottoni Azione --}}
<div class="space-y-3">
    <div class="grid grid-cols-2 gap-3">
        <form method="POST" action="{{ route('market.accept', $trade) }}">
            @csrf
            <button type="submit"
                    class="w-full px-4 py-2 bg-green-600 text-white text-sm font-semibold rounded-lg hover:bg-green-700 transition duration-150">
                Accetta
            </button>
        </form>

        <button type="button"
                onclick="document.getElementById('reject-form-{{ $trade->id }}').classList.toggle('hidden')"
                class="w-full px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition duration-150">
            Rifiuta
        </button>
    </div>

    {{-- Form rifiuto con motivo --}}
    <form id="reject-form-{{ $trade->id }}" method="POST" action="{{ route('market.reject', $trade) }}" class="hidden">
        @csrf
        <div class="bg-red-50 border border-red-200 rounded-lg p-3 space-y-3">
            <label for="rejection_reason_{{ $trade->id }}" class="block text-sm font-medium text-red-700">
                Motivo del rifiuto (opzionale):
            </label>
            <textarea
                id="rejection_reason_{{ $trade->id }}"
                name="rejection_reason"
                rows="2"
                class="w-full rounded-md border-red-300 shadow-sm focus:border-red-500 focus:ring-red-500 text-sm"
                placeholder="Es: Non mi interessa questo scambio, preferisco tenere il mio corridore..."
            ></textarea>
            <button type="submit"
                    class="w-full px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition duration-150">
                Conferma Rifiuto
            </button>
        </div>
    </form>
</div>
                        </div>
                    @empty
                        <div class="text-center py-8">
                            <p class="text-gray-500">📭 Nessuna offerta di scambio ricevuta al momento.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Sezione Offerte Inviate --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Offerte Inviate</h3>
                <div class="mt-4 space-y-4">
                    @forelse($proposedTrades as $trade)
                        <div class="border border-gray-200 rounded-lg p-6 bg-gray-50">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <p class="text-sm text-gray-600">Proposta a:</p>
                                    <p class="text-lg font-semibold text-gray-900">{{ $trade->receivingTeam->name }}</p>
                                </div>
                                @php
                                    $statusConfig = [
                                        'pending' => ['text' => 'In Attesa', 'color' => 'yellow'],
                                        'accepted' => ['text' => 'Accettata ✅', 'color' => 'green'],
                                        'rejected' => ['text' => 'Rifiutata ❌', 'color' => 'red'],
                                        'cancelled' => ['text' => 'Cancellata', 'color' => 'gray'],
                                    ];
                                    $config = $statusConfig[$trade->status] ?? ['text' => $trade->status, 'color' => 'gray'];
                                @endphp
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-{{ $config['color'] }}-100 text-{{ $config['color'] }}-800">
                                    {{ $config['text'] }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-4">
                                {{-- Corridori che hai offerto --}}
                                <div>
                                    <h4 class="text-sm font-medium text-gray-700 mb-2">Hai offerto:</h4>
                                    <div class="bg-white rounded-md p-3 border border-gray-200">
                                        @php
                                            $offeredRiders = $trade->riders()->wherePivot('direction', 'offering')->get();
                                        @endphp
                                        @forelse($offeredRiders as $rider)
                                            <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-b-0">
                                                <span class="text-sm text-gray-900">{{ $rider->name }}</span>
                                                <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                            </div>
                                        @empty
                                            <p class="text-sm text-gray-500 italic">Nessun corridore</p>
                                        @endforelse
                                    </div>
                                </div>

                                {{-- Corridori che hai richiesto --}}
                                <div>
                                    <h4 class="text-sm font-medium text-gray-700 mb-2">Hai richiesto:</h4>
                                    <div class="bg-white rounded-md p-3 border border-gray-200">
                                        @php
                                            $requestedRiders = $trade->riders()->wherePivot('direction', 'receiving')->get();
                                        @endphp
                                        @forelse($requestedRiders as $rider)
                                            <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-b-0">
                                                <span class="text-sm text-gray-900">{{ $rider->name }}</span>
                                                <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                            </div>
                                        @empty
                                            <p class="text-sm text-gray-500 italic">Nessun corridore</p>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            {{-- Money adjustment --}}
                            @if($trade->money_adjustment != 0)
                                <div class="mb-4 p-3 bg-blue-50 rounded-md">
                                    <p class="text-sm font-medium text-blue-900">
                                        💰 Aggiustamento monetario:
                                        @if($trade->money_adjustment > 0)
                                            <span class="text-green-600">Tu ricevi {{ $trade->money_adjustment }}M</span>
                                        @else
                                            <span class="text-red-600">Tu paghi {{ abs($trade->money_adjustment) }}M</span>
                                        @endif
                                    </p>
                                </div>
                            @endif

                            {{-- Bottone Cancella (solo se pending) --}}
                            @if($trade->status === 'pending')
                                <form method="POST" action="{{ route('market.cancel', $trade) }}">
                                    @csrf
                                    <button type="submit" 
                                            onclick="return confirm('Sei sicuro di voler cancellare questa proposta?')"
                                            class="w-full px-4 py-2 bg-gray-600 text-white text-sm font-semibold rounded-lg hover:bg-gray-700 transition duration-150">
                                        🗑️ Cancella Proposta
                                    </button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="text-center py-8">
                            <p class="text-gray-500">📤 Non hai inviato nessuna offerta di scambio.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Sezione Nuova Offerta --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Crea una Nuova Offerta</h3>
                
                {{-- Carichiamo il nostro componente Livewire interattivo --}}
                @livewire('create-trade-form')

            </div>

        </div>
    </div>
</x-app-layout>
```

## `resources/views/market/history.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                📜 Storico Scambi
            </h2>
            <a href="{{ route('market.show') }}" class="text-sm text-indigo-600 hover:text-indigo-800">
                ← Torna al Mercato
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-6">
                    Tutti gli Scambi Completati, Rifiutati e Cancellati
                </h3>

                @forelse($trades as $trade)
                    <div class="border border-gray-200 rounded-lg p-6 mb-4 bg-gray-50">
                        
                        {{-- Header con squadre e status --}}
                        <div class="flex justify-between items-start mb-4">
                            <div class="flex items-center gap-4">
                                <div class="text-center">
                                    <p class="text-xs text-gray-500">Proponente</p>
                                    <p class="font-semibold text-gray-900">
                                        {{ $trade->offeringTeam->name }}
                                        @if($trade->offeringTeam->id === $myTeam->id)
                                            <span class="text-xs text-indigo-600">(Tu)</span>
                                        @endif
                                    </p>
                                </div>
                                
                                <div class="text-2xl text-gray-400">⇄</div>
                                
                                <div class="text-center">
                                    <p class="text-xs text-gray-500">Destinatario</p>
                                    <p class="font-semibold text-gray-900">
                                        {{ $trade->receivingTeam->name }}
                                        @if($trade->receivingTeam->id === $myTeam->id)
                                            <span class="text-xs text-indigo-600">(Tu)</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                            
                            {{-- Badge Status --}}
                            @php
                                $statusConfig = [
                                    'accepted' => ['text' => 'Accettata', 'icon' => '✅', 'color' => 'green'],
                                    'rejected' => ['text' => 'Rifiutata', 'icon' => '❌', 'color' => 'red'],
                                    'cancelled' => ['text' => 'Cancellata', 'icon' => '🗑️', 'color' => 'gray'],
                                ];
                                $config = $statusConfig[$trade->status] ?? ['text' => $trade->status, 'icon' => '❓', 'color' => 'gray'];
                            @endphp
                            
                            <div class="text-right">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-{{ $config['color'] }}-100 text-{{ $config['color'] }}-800">
                                    {{ $config['icon'] }} {{ $config['text'] }}
                                </span>
                                <p class="text-xs text-gray-500 mt-1">
                                    {{ $trade->updated_at->format('d/m/Y H:i') }}
                                </p>
                            </div>
                        </div>

                        {{-- Dettagli Scambio --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            
                            {{-- Corridori offerti --}}
                            <div>
                                <h4 class="text-sm font-medium text-gray-700 mb-2">
                                    {{ $trade->offeringTeam->name }} ha ceduto:
                                </h4>
                                <div class="bg-white rounded-md p-3 border border-gray-200">
                                    @php
                                        $offeredRiders = $trade->riders()->wherePivot('direction', 'offering')->get();
                                    @endphp
                                    @forelse($offeredRiders as $rider)
                                        <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-b-0">
                                            <span class="text-sm text-gray-900">{{ $rider->name }}</span>
                                            <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                        </div>
                                    @empty
                                        <p class="text-sm text-gray-500 italic">Nessun corridore</p>
                                    @endforelse
                                </div>
                            </div>

                            {{-- Corridori ricevuti --}}
                            <div>
                                <h4 class="text-sm font-medium text-gray-700 mb-2">
                                    {{ $trade->receivingTeam->name }} ha ceduto:
                                </h4>
                                <div class="bg-white rounded-md p-3 border border-gray-200">
                                    @php
                                        $requestedRiders = $trade->riders()->wherePivot('direction', 'receiving')->get();
                                    @endphp
                                    @forelse($requestedRiders as $rider)
                                        <div class="flex justify-between items-center py-2 border-b border-gray-100 last:border-b-0">
                                            <span class="text-sm text-gray-900">{{ $rider->name }}</span>
                                            <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                        </div>
                                    @empty
                                        <p class="text-sm text-gray-500 italic">Nessun corridore</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        {{-- Money Adjustment --}}
                        @if($trade->money_adjustment != 0)
                            <div class="mt-4 p-3 bg-blue-50 rounded-md border border-blue-200">
                                <p class="text-sm font-medium text-blue-900">
                                    💰 Movimento monetario:
                                    @if($trade->money_adjustment > 0)
                                        <strong>{{ $trade->offeringTeam->name }}</strong> ha dato
                                        <span class="text-green-600 font-semibold">{{ $trade->money_adjustment }}M</span>
                                        a <strong>{{ $trade->receivingTeam->name }}</strong>
                                    @else
                                        <strong>{{ $trade->receivingTeam->name }}</strong> ha dato
                                        <span class="text-green-600 font-semibold">{{ abs($trade->money_adjustment) }}M</span>
                                        a <strong>{{ $trade->offeringTeam->name }}</strong>
                                    @endif
                                </p>
                            </div>
                        @endif

                        {{-- Motivo Rifiuto --}}
                        @if($trade->status === 'rejected' && $trade->rejection_reason)
                            <div class="mt-4 p-3 bg-red-50 rounded-md border border-red-200">
                                <p class="text-sm font-medium text-red-700 mb-1">📝 Motivo del rifiuto:</p>
                                <p class="text-sm text-red-900">{{ $trade->rejection_reason }}</p>
                            </div>
                        @endif

                    </div>
                @empty
                    <div class="text-center py-12">
                        <p class="text-gray-500 text-lg">📭 Nessuno scambio nello storico</p>
                        <p class="text-gray-400 text-sm mt-2">Gli scambi completati, rifiutati o cancellati appariranno qui</p>
                    </div>
                @endforelse
            </div>

        </div>
    </div>
</x-app-layout>
```

## `resources/views/livewire/create-trade-form.blade.php`

```blade
<div>
    <form wire:submit.prevent="submitTrade">
        <div class="space-y-4">
            
            <div>
                <label for="team" class="block text-sm font-medium text-gray-700">Seleziona una squadra con cui scambiare:</label>
                <select id="team" wire:model.live="selectedTeamId" class="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm rounded-md">
                    <option value="">Scegli una squadra...</option>
                    @foreach($otherTeams as $team)
                        <option value="{{ $team->id }}">{{ $team->name }}</option>
                    @endforeach
                </select>
            </div>

            @if($selectedTeamId && $selectedTeamRoster)
                <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                    
                    <div>
                        <h4 class="text-lg font-medium text-gray-900">Il Tuo Roster</h4>
                        <p class="text-sm text-gray-500">Seleziona i corridori che vuoi offrire.</p>
                        <div class="mt-4 space-y-2 border border-gray-200 rounded-md p-4 max-h-96 overflow-y-auto">
                            @forelse($myTeamRoster as $rider)
                                <label class="flex items-center space-x-3">
                                    <input type="checkbox" wire:model="offeredRiderIds" value="{{ $rider->id }}" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                                    <span>{{ $rider->name }} <span class="text-xs text-gray-500">({{ $rider->category->name }})</span></span>
                                </label>
                            @empty
                                <p class="text-sm text-gray-500">Non hai corridori nel roster.</p>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <h4 class="text-lg font-medium text-gray-900">Roster di {{ $otherTeams->find($selectedTeamId)->name }}</h4>
                        <p class="text-sm text-gray-500">Seleziona i corridori che vuoi richiedere.</p>
                        <div class="mt-4 space-y-2 border border-gray-200 rounded-md p-4 max-h-96 overflow-y-auto">
                            @forelse($selectedTeamRoster as $rider)
                                <label class="flex items-center space-x-3">
                                    <input type="checkbox" wire:model="requestedRiderIds" value="{{ $rider->id }}" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                                    <span>{{ $rider->name }} <span class="text-xs text-gray-500">({{ $rider->category->name }})</span></span>
                                </label>
                            @empty
                                <p class="text-sm text-gray-500">Questa squadra non ha corridori nel roster.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

              {{-- Campo Money Adjustment --}}
                <div class="mt-6">
                    <label class="block text-sm font-medium text-gray-700 mb-3">
                        Crediti da aggiungere allo scambio (opzionale)
                    </label>

                    <div class="grid grid-cols-2 gap-4">
                        {{-- Offri crediti --}}
                        <div class="p-4 border-2 border-red-200 rounded-lg bg-red-50">
                            <label for="money_offer" class="block text-sm font-semibold text-red-700 mb-2">
                                Tu OFFRI crediti
                            </label>
                            <div class="relative">
                                <input type="number"
                                       id="money_offer"
                                       wire:model.live="moneyOffer"
                                       placeholder="0"
                                       min="0"
                                       class="block w-full pl-3 pr-12 py-2 border-red-300 rounded-md focus:ring-red-500 focus:border-red-500 sm:text-sm">
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <span class="text-red-500 sm:text-sm">M</span>
                                </div>
                            </div>
                            <p class="mt-1 text-xs text-red-600">Crediti che DAI tu all'altra squadra</p>
                        </div>

                        {{-- Chiedi crediti --}}
                        <div class="p-4 border-2 border-green-200 rounded-lg bg-green-50">
                            <label for="money_request" class="block text-sm font-semibold text-green-700 mb-2">
                                Tu CHIEDI crediti
                            </label>
                            <div class="relative">
                                <input type="number"
                                       id="money_request"
                                       wire:model.live="moneyRequest"
                                       placeholder="0"
                                       min="0"
                                       class="block w-full pl-3 pr-12 py-2 border-green-300 rounded-md focus:ring-green-500 focus:border-green-500 sm:text-sm">
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                    <span class="text-green-500 sm:text-sm">M</span>
                                </div>
                            </div>
                            <p class="mt-1 text-xs text-green-600">Crediti che RICEVI dall'altra squadra</p>
                        </div>
                    </div>

                    <p class="mt-3 text-xs text-gray-500 text-center">
                        Compila solo uno dei due campi, oppure lascia entrambi vuoti per uno scambio senza crediti.
                    </p>
                </div>

                {{-- Bottone Invia --}}
                <div class="mt-6">
                    <button type="submit" 
                            class="w-full px-6 py-3 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition duration-150">
                        📤 Invia Proposta di Scambio
                    </button>
                </div>
            @endif

        </div>
    </form>
</div>

```

## `resources/views/races/index.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Gare
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="p-4 text-sm text-green-700 bg-green-100 rounded-lg">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('error'))
                <div class="p-4 text-sm text-red-700 bg-red-100 rounded-lg">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Gare con formazioni aperte --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Gare in programma</h3>

                @forelse($upcomingRaces as $race)
                    <div class="border border-gray-200 rounded-lg p-4 mb-4 {{ $race->isLineupOpen() ? 'bg-green-50 border-green-300' : 'bg-gray-50' }}">
                        <div class="flex justify-between items-start">
                            <div>
                                <h4 class="text-lg font-semibold text-gray-900">{{ $race->name }}</h4>
                                <p class="text-sm text-gray-600">
                                    {{ $race->date->format('d/m/Y') }} - {{ $race->type_label }}
                                </p>
                                <p class="text-xs text-gray-500 mt-1">
                                    Corridori schierabili: {{ $race->lineup_size }}
                                </p>
                                @if($race->lineup_deadline)
                                    <p class="text-xs text-gray-500">
                                        Deadline formazione: {{ $race->lineup_deadline->format('d/m/Y H:i') }}
                                    </p>
                                @endif
                            </div>
                            <div class="text-right">
                                @if($race->status === 'lineup_open' && $race->isDeadlineExpired())
                                    <span class="px-3 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                                        Deadline scaduta
                                    </span>
                                @else
                                    <span class="px-3 py-1 text-xs font-semibold rounded-full
                                        {{ $race->status === 'lineup_open' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">
                                        {{ $race->status_label }}
                                    </span>
                                @endif

                                @php
                                    $myLineup = $race->getLineupForTeam($team);
                                @endphp

                                @if($myLineup)
                                    <p class="text-xs text-green-600 mt-2">
                                        Formazione: {{ $myLineup->getRidersCount() }}/{{ $race->lineup_size }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        <div class="mt-4 flex gap-2 items-center">
                            <a href="{{ route('races.show', $race) }}"
                               class="px-4 py-2 bg-gray-600 text-white text-sm rounded-lg hover:bg-gray-700">
                                Dettagli
                            </a>
                            @if($race->isLineupOpen())
                                <a href="{{ route('races.lineup', $race) }}"
                                   class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700">
                                    {{ $myLineup ? 'Modifica Formazione' : 'Schiera Formazione' }}
                                </a>
                            @elseif($race->status === 'lineup_open' && $race->isDeadlineExpired())
                                <span class="text-xs text-red-600">Deadline scaduta - contatta l'admin</span>
                            @elseif($race->status === 'upcoming')
                                <span class="text-xs text-gray-500">Formazioni non ancora aperte</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-gray-500 text-center py-8">Nessuna gara in programma.</p>
                @endforelse
            </div>

            {{-- Gare completate --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Gare completate</h3>

                @forelse($completedRaces as $race)
                    <div class="border border-gray-200 rounded-lg p-4 mb-4 bg-gray-50">
                        <div class="flex justify-between items-start">
                            <div>
                                <h4 class="text-lg font-semibold text-gray-900">{{ $race->name }}</h4>
                                <p class="text-sm text-gray-600">
                                    {{ $race->date->format('d/m/Y') }} - {{ $race->type_label }}
                                </p>
                            </div>
                            <span class="px-3 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">
                                Completata
                            </span>
                        </div>

                        <div class="mt-4 flex gap-2">
                            <a href="{{ route('races.show', $race) }}"
                               class="px-4 py-2 bg-gray-600 text-white text-sm rounded-lg hover:bg-gray-700">
                                Risultati
                            </a>
                            <a href="{{ route('races.standings', $race) }}"
                               class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700">
                                Classifica
                            </a>
                        </div>
                    </div>
                @empty
                    <p class="text-gray-500 text-center py-8">Nessuna gara completata.</p>
                @endforelse
            </div>

        </div>
    </div>
</x-app-layout>

```

## `resources/views/races/show.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $race->name }}
            </h2>
            <a href="{{ route('races.index') }}" class="text-sm text-indigo-600 hover:text-indigo-800">
                ← Torna alle Gare
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="p-4 text-sm text-green-700 bg-green-100 rounded-lg">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('error'))
                <div class="p-4 text-sm text-red-700 bg-red-100 rounded-lg">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Info Gara --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4">Informazioni Gara</h3>
                        <dl class="space-y-2">
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Data:</dt>
                                <dd class="text-sm font-medium">{{ $race->date->format('d/m/Y') }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Tipo:</dt>
                                <dd class="text-sm font-medium">{{ $race->type_label }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Corridori schierabili:</dt>
                                <dd class="text-sm font-medium">{{ $race->lineup_size }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Stato:</dt>
                                <dd>
                                    @if($race->status === 'lineup_open' && $race->isDeadlineExpired())
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                                            Deadline scaduta
                                        </span>
                                    @else
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full
                                            {{ $race->status === 'completed' ? 'bg-gray-100 text-gray-800' : '' }}
                                            {{ $race->status === 'lineup_open' ? 'bg-green-100 text-green-800' : '' }}
                                            {{ $race->status === 'upcoming' ? 'bg-yellow-100 text-yellow-800' : '' }}
                                            {{ $race->status === 'in_progress' ? 'bg-blue-100 text-blue-800' : '' }}">
                                            {{ $race->status_label }}
                                        </span>
                                    @endif
                                </dd>
                            </div>
                            @if($race->lineup_deadline)
                                <div class="flex justify-between">
                                    <dt class="text-sm text-gray-600">Deadline formazione:</dt>
                                    <dd class="text-sm font-medium {{ $race->isDeadlineExpired() ? 'text-red-600' : '' }}">
                                        {{ $race->lineup_deadline->format('d/m/Y H:i') }}
                                        @if($race->isDeadlineExpired())
                                            <span class="text-xs">(scaduta)</span>
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        </dl>

                        @if($race->description)
                            <p class="mt-4 text-sm text-gray-600">{{ $race->description }}</p>
                        @endif
                    </div>

                    {{-- La tua formazione --}}
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4">La tua Formazione</h3>

                        @if($lineup)
                            <div class="bg-gray-50 rounded-lg p-4">
                                <p class="text-sm text-gray-600 mb-2">
                                    Corridori schierati: {{ $lineup->getRidersCount() }}/{{ $race->lineup_size }}
                                </p>
                                <ul class="space-y-2">
                                    @foreach($lineup->riders as $rider)
                                        <li class="flex justify-between items-center py-1 border-b border-gray-200 last:border-0">
                                            <span class="text-sm">{{ $rider->name }}</span>
                                            <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                        </li>
                                    @endforeach
                                </ul>

                                @if($race->hasResults())
                                    <div class="mt-4 p-3 bg-green-100 rounded-lg">
                                        <p class="text-sm font-semibold text-green-800">
                                            Crediti guadagnati: {{ $teamCredits }}M
                                        </p>
                                    </div>
                                @endif
                            </div>

                            @if($race->isLineupOpen())
                                <a href="{{ route('races.lineup', $race) }}"
                                   class="mt-4 block w-full px-4 py-2 bg-indigo-600 text-white text-center text-sm rounded-lg hover:bg-indigo-700">
                                    Modifica Formazione
                                </a>
                            @endif
                        @else
                            <div class="bg-yellow-50 rounded-lg p-4 text-center">
                                <p class="text-sm text-yellow-800">Non hai ancora schierato una formazione.</p>

                                @if($race->isLineupOpen())
                                    <a href="{{ route('races.lineup', $race) }}"
                                       class="mt-4 inline-block px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700">
                                        Schiera Formazione
                                    </a>
                                @elseif($race->status === 'lineup_open' && $race->isDeadlineExpired())
                                    <p class="text-xs text-red-600 mt-2">
                                        La deadline per le formazioni e' scaduta ({{ $race->lineup_deadline->format('d/m/Y H:i') }}).
                                        Contatta l'admin per estendere la deadline.
                                    </p>
                                @elseif($race->status === 'upcoming')
                                    <p class="text-xs text-gray-500 mt-2">
                                        Le formazioni non sono ancora aperte. Attendi che l'admin apra le formazioni.
                                    </p>
                                @elseif($race->status === 'completed' || $race->status === 'in_progress')
                                    <p class="text-xs text-gray-500 mt-2">
                                        Le formazioni per questa gara sono chiuse.
                                    </p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Risultati Gara --}}
            @if($race->hasResults())
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-medium text-gray-900">Risultati</h3>
                        <a href="{{ route('races.standings', $race) }}"
                           class="text-sm text-indigo-600 hover:text-indigo-800">
                            Vedi Classifica Squadre →
                        </a>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pos.</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Corridore</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Categoria</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Crediti</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @foreach($results as $result)
                                    @php
                                        $isInMyLineup = $lineup && $lineup->hasRider($result->rider);
                                    @endphp
                                    <tr class="{{ $isInMyLineup ? 'bg-green-50' : '' }}">
                                        <td class="px-4 py-3 text-sm font-medium">
                                            @if($result->position <= 3)
                                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full
                                                    {{ $result->position === 1 ? 'bg-yellow-400' : '' }}
                                                    {{ $result->position === 2 ? 'bg-gray-300' : '' }}
                                                    {{ $result->position === 3 ? 'bg-amber-600' : '' }}
                                                    text-white text-xs font-bold">
                                                    {{ $result->position }}
                                                </span>
                                            @else
                                                {{ $result->position }}
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-sm">
                                            {{ $result->rider->name }}
                                            @if($isInMyLineup)
                                                <span class="ml-2 text-xs text-green-600">(tuo)</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-500">{{ $result->rider->category->name }}</td>
                                        <td class="px-4 py-3 text-sm text-right font-medium text-green-600">
                                            +{{ $result->credits_earned }}M
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>

```

## `resources/views/races/lineup.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Formazione - {{ $race->name }}
            </h2>
            <a href="{{ route('races.show', $race) }}" class="text-sm text-indigo-600 hover:text-indigo-800">
                ← Torna alla Gara
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="p-4 text-sm text-green-700 bg-green-100 rounded-lg">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('error'))
                <div class="p-4 text-sm text-red-700 bg-red-100 rounded-lg">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 text-sm text-red-700 bg-red-100 rounded-lg">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <div class="mb-6">
                    <h3 class="text-lg font-medium text-gray-900">{{ $race->name }}</h3>
                    <p class="text-sm text-gray-600">{{ $race->date->format('d/m/Y') }} - {{ $race->type_label }}</p>
                    @if($race->lineup_deadline)
                        <p class="text-sm text-red-600 mt-1">
                            Deadline: {{ $race->lineup_deadline->format('d/m/Y H:i') }}
                        </p>
                    @endif
                </div>

                <form method="POST" action="{{ route('races.lineup.save', $race) }}" id="lineupForm">
                    @csrf

                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-blue-800">
                            Seleziona <strong>da 1 a {{ $maxRiders }} corridori</strong> dal tuo roster.
                            <span id="selectedCount" class="font-bold">{{ count($selectedRiderIds) }}</span>/{{ $maxRiders }} selezionati.
                        </p>
                        <p class="text-xs text-blue-600 mt-1">
                            Puoi schierare una formazione incompleta (minimo 1 corridore).
                        </p>
                    </div>

                    <div class="space-y-2 max-h-96 overflow-y-auto border border-gray-200 rounded-lg p-4">
                        @forelse($availableRiders as $rider)
                            <label class="flex items-center justify-between p-3 rounded-lg hover:bg-gray-50 cursor-pointer border border-transparent has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                                <div class="flex items-center">
                                    <input type="checkbox"
                                           name="riders[]"
                                           value="{{ $rider->id }}"
                                           {{ in_array($rider->id, $selectedRiderIds) ? 'checked' : '' }}
                                           class="rider-checkbox rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="ml-3 text-sm font-medium text-gray-900">{{ $rider->name }}</span>
                                </div>
                                <span class="text-xs text-gray-500 bg-gray-100 px-2 py-1 rounded">{{ $rider->category->name }}</span>
                            </label>
                        @empty
                            <p class="text-sm text-gray-500 text-center py-4">Non hai corridori nel roster.</p>
                        @endforelse
                    </div>

                    <div class="mt-6">
                        <button type="submit"
                                class="w-full px-6 py-3 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition duration-150">
                            Salva Formazione
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const maxRiders = {{ $maxRiders }};
            const checkboxes = document.querySelectorAll('.rider-checkbox');
            const countDisplay = document.getElementById('selectedCount');

            function updateCount() {
                const checked = document.querySelectorAll('.rider-checkbox:checked').length;
                countDisplay.textContent = checked;

                // Disabilita i non selezionati se si raggiunge il max
                checkboxes.forEach(cb => {
                    if (!cb.checked && checked >= maxRiders) {
                        cb.disabled = true;
                        cb.closest('label').classList.add('opacity-50');
                    } else {
                        cb.disabled = false;
                        cb.closest('label').classList.remove('opacity-50');
                    }
                });
            }

            checkboxes.forEach(cb => {
                cb.addEventListener('change', updateCount);
            });

            updateCount();
        });
    </script>
</x-app-layout>

```

## `resources/views/races/standings.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Classifica - {{ $race->name }}
            </h2>
            <a href="{{ route('races.show', $race) }}" class="text-sm text-indigo-600 hover:text-indigo-800">
                ← Torna alla Gara
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Classifica Squadre</h3>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pos.</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Squadra</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Corridori</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Crediti</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse($teamStandings as $index => $standing)
                                @php
                                    $position = $index + 1;
                                    $isMyTeam = $standing['team']->id === auth()->user()->playerTeam->id;
                                @endphp
                                <tr class="{{ $isMyTeam ? 'bg-indigo-50' : '' }}">
                                    <td class="px-4 py-4 text-sm font-medium">
                                        @if($position <= 3)
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-full
                                                {{ $position === 1 ? 'bg-yellow-400' : '' }}
                                                {{ $position === 2 ? 'bg-gray-300' : '' }}
                                                {{ $position === 3 ? 'bg-amber-600' : '' }}
                                                text-white text-sm font-bold">
                                                {{ $position }}
                                            </span>
                                        @else
                                            <span class="ml-2">{{ $position }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            {{ $standing['team']->name }}
                                            @if($isMyTeam)
                                                <span class="ml-2 text-xs text-indigo-600">(tu)</span>
                                            @endif
                                        </div>
                                        <div class="text-xs text-gray-500">{{ $standing['team']->user->name }}</div>
                                    </td>
                                    <td class="px-4 py-4 text-sm text-center text-gray-500">
                                        {{ $standing['riders_count'] }}
                                    </td>
                                    <td class="px-4 py-4 text-sm text-right font-bold text-green-600">
                                        +{{ $standing['credits'] }}M
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-8 text-center text-gray-500">
                                        Nessuna squadra ha partecipato a questa gara.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>

```

## `resources/views/leaderboard/index.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Classifica Generale
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Statistiche Globali --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm text-gray-600">La Tua Posizione</div>
                    <div class="text-3xl font-bold text-indigo-600">
                        @if($myPosition <= 3)
                            @if($myPosition == 1) @endif
                            @if($myPosition == 2) @endif
                            @if($myPosition == 3) @endif
                        @endif
                        {{ $myPosition }}°
                    </div>
                </div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm text-gray-600">Gare Completate</div>
                    <div class="text-3xl font-bold text-gray-900">{{ $completedRaces }}</div>
                </div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm text-gray-600">Crediti Totali Distribuiti</div>
                    <div class="text-3xl font-bold text-green-600">{{ number_format($totalCreditsDistributed) }} M</div>
                </div>
            </div>

            {{-- Classifica --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Classifica Squadre</h3>

                    @if($teams->isEmpty())
                        <p class="text-gray-500 text-center py-8">Nessuna squadra in classifica. Le gare non sono ancora state completate.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Pos.</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Squadra</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Manager</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Gare</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Corridori</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Crediti</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Dettagli</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($teams as $index => $item)
                                        @php
                                            $position = $index + 1;
                                            $isMyTeam = $item['team']->id === $myTeam->id;
                                        @endphp
                                        <tr class="{{ $isMyTeam ? 'bg-indigo-50' : '' }} hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center">
                                                    @if($position == 1)
                                                        <span class="text-2xl mr-2">🥇</span>
                                                    @elseif($position == 2)
                                                        <span class="text-2xl mr-2">🥈</span>
                                                    @elseif($position == 3)
                                                        <span class="text-2xl mr-2">🥉</span>
                                                    @else
                                                        <span class="text-lg font-bold text-gray-400 mr-2">{{ $position }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm font-medium text-gray-900">
                                                    {{ $item['team']->name }}
                                                    @if($isMyTeam)
                                                        <span class="ml-2 px-2 py-1 text-xs bg-indigo-100 text-indigo-800 rounded-full">Tu</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-500">{{ $item['team']->user->name }}</div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <div class="text-sm text-gray-900">{{ $item['races_participated'] }}</div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <div class="text-sm text-gray-900">{{ $item['riders_count'] }}</div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                                <div class="text-sm font-bold {{ $item['total_credits'] > 0 ? 'text-green-600' : 'text-gray-500' }}">
                                                    {{ number_format($item['total_credits']) }} M
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <a href="{{ route('leaderboard.team', $item['team']) }}"
                                                   class="text-indigo-600 hover:text-indigo-900 text-sm font-medium">
                                                    Vedi Storico
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</x-app-layout>

```

## `resources/views/leaderboard/team-history.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Storico Crediti - {{ $team->name }}
            </h2>
            <a href="{{ route('leaderboard.index') }}" class="text-sm text-indigo-600 hover:text-indigo-800">
                ← Torna alla Classifica
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Riepilogo --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm text-gray-600">Squadra</div>
                    <div class="text-xl font-bold text-gray-900">{{ $team->name }}</div>
                    <div class="text-sm text-gray-500">Manager: {{ $team->user->name }}</div>
                </div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm text-gray-600">Gare Partecipate</div>
                    <div class="text-3xl font-bold text-gray-900">{{ $raceHistory->count() }}</div>
                </div>
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm text-gray-600">Crediti Totali</div>
                    <div class="text-3xl font-bold text-green-600">{{ number_format($totalCredits) }} M</div>
                </div>
            </div>

            {{-- Storico Gare --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Storico Gare</h3>

                    @if($raceHistory->isEmpty())
                        <p class="text-gray-500 text-center py-8">Questa squadra non ha ancora partecipato a gare completate.</p>
                    @else
                        <div class="space-y-4">
                            @foreach($raceHistory as $item)
                                <div class="border border-gray-200 rounded-lg p-4 hover:bg-gray-50">
                                    <div class="flex justify-between items-start mb-3">
                                        <div>
                                            <h4 class="text-lg font-semibold text-gray-900">{{ $item['race']->name }}</h4>
                                            <p class="text-sm text-gray-500">
                                                {{ $item['race']->date->format('d/m/Y') }} - {{ $item['race']->type_label ?? $item['race']->type }}
                                            </p>
                                        </div>
                                        <div class="text-right">
                                            <div class="text-lg font-bold text-green-600">+{{ $item['total_credits'] }} M</div>
                                        </div>
                                    </div>

                                    @if(count($item['rider_results']) > 0)
                                        <div class="mt-3 border-t border-gray-100 pt-3">
                                            <p class="text-xs text-gray-500 mb-2">Corridori a punti:</p>
                                            <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                                                @foreach($item['rider_results'] as $riderResult)
                                                    <div class="flex justify-between items-center bg-gray-50 rounded px-2 py-1">
                                                        <span class="text-sm text-gray-700">
                                                            <span class="font-medium">{{ $riderResult['position'] }}°</span>
                                                            {{ $riderResult['rider']->name }}
                                                        </span>
                                                        <span class="text-sm font-medium text-green-600">+{{ $riderResult['credits'] }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @else
                                        <p class="text-sm text-gray-500 italic mt-2">Nessun corridore a punti in questa gara.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</x-app-layout>

```

## `resources/views/statistics/index.blade.php`

```blade
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            📊 Statistiche - {{ $myTeam->name }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- SEZIONE 1: OVERVIEW GENERALE --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">📈 Panoramica Generale</h3>
                
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    {{-- Card Valore Rosa --}}
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-lg p-4 border border-blue-200">
                        <p class="text-sm text-blue-600 font-medium">Valore Totale Rosa</p>
                        <p class="text-3xl font-bold text-blue-900 mt-2">{{ number_format($totalValue, 0, ',', '.') }}M</p>
                    </div>
                    
                    {{-- Card Budget --}}
                    <div class="bg-gradient-to-br from-green-50 to-green-100 rounded-lg p-4 border border-green-200">
                        <p class="text-sm text-green-600 font-medium">Budget Disponibile</p>
                        <p class="text-3xl font-bold text-green-900 mt-2">{{ number_format($currentBudget, 0, ',', '.') }}M</p>
                    </div>
                    
                    {{-- Card Corridori --}}
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 rounded-lg p-4 border border-purple-200">
                        <p class="text-sm text-purple-600 font-medium">Corridori in Rosa</p>
                        <p class="text-3xl font-bold text-purple-900 mt-2">{{ $totalRiders }}</p>
                    </div>
                    
                    {{-- Card Media Valore --}}
                    <div class="bg-gradient-to-br from-orange-50 to-orange-100 rounded-lg p-4 border border-orange-200">
                        <p class="text-sm text-orange-600 font-medium">Valore Medio</p>
                        <p class="text-3xl font-bold text-orange-900 mt-2">{{ number_format($averageValue, 1, ',', '.') }}M</p>
                    </div>
                </div>
            </div>

            {{-- SEZIONE 2: CORRIDORI PER CATEGORIA --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">🚴 Distribuzione per Categoria</h3>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @forelse($ridersByCategory as $categoryName => $data)
                        <div class="border border-gray-200 rounded-lg p-4 bg-gray-50">
                            <div class="flex justify-between items-center mb-2">
                                <h4 class="font-semibold text-gray-900">{{ $categoryName }}</h4>
                                <span class="px-2 py-1 text-xs font-semibold bg-indigo-100 text-indigo-800 rounded-full">
                                    {{ $data['count'] }} corridori
                                </span>
                            </div>
                            <p class="text-sm text-gray-600">
                                Valore totale: <strong>{{ number_format($data['total_value'], 0, ',', '.') }}M</strong>
                            </p>
                            <p class="text-xs text-gray-500 mt-1">
                                Media: {{ number_format($data['total_value'] / $data['count'], 1, ',', '.') }}M
                            </p>
                        </div>
                    @empty
                        <p class="text-gray-500 col-span-3 text-center">Nessun corridore in rosa</p>
                    @endforelse
                </div>
            </div>

            {{-- SEZIONE 3: STATISTICHE SCAMBI --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">🔄 Statistiche Scambi</h3>
                
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                    <div class="text-center p-4 bg-green-50 rounded-lg border border-green-200">
                        <p class="text-3xl font-bold text-green-600">{{ $tradesAccepted }}</p>
                        <p class="text-sm text-gray-600 mt-1">✅ Accettati</p>
                    </div>
                    
                    <div class="text-center p-4 bg-red-50 rounded-lg border border-red-200">
                        <p class="text-3xl font-bold text-red-600">{{ $tradesRejected }}</p>
                        <p class="text-sm text-gray-600 mt-1">❌ Rifiutati</p>
                    </div>
                    
                    <div class="text-center p-4 bg-gray-50 rounded-lg border border-gray-200">
                        <p class="text-3xl font-bold text-gray-600">{{ $tradesCancelled }}</p>
                        <p class="text-sm text-gray-600 mt-1">🗑️ Cancellati</p>
                    </div>
                    
                    <div class="text-center p-4 bg-yellow-50 rounded-lg border border-yellow-200">
                        <p class="text-3xl font-bold text-yellow-600">{{ $tradesPending }}</p>
                        <p class="text-sm text-gray-600 mt-1">⏳ In Attesa</p>
                    </div>
                </div>

                {{-- Bilancio Crediti Scambi --}}
                <div class="bg-blue-50 rounded-lg p-4 border border-blue-200">
                    <h4 class="font-semibold text-blue-900 mb-3">💰 Bilancio Crediti negli Scambi</h4>
                    
                    <div class="grid grid-cols-3 gap-4 text-center">
                        <div>
                            <p class="text-sm text-gray-600">Crediti Ricevuti</p>
                            <p class="text-2xl font-bold text-green-600">+{{ number_format($creditsReceived, 0, ',', '.') }}M</p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-600">Crediti Pagati</p>
                            <p class="text-2xl font-bold text-red-600">-{{ number_format($creditsPaid, 0, ',', '.') }}M</p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-600">Bilancio Netto</p>
                            <p class="text-2xl font-bold {{ $creditsBalance >= 0 ? 'text-green-600' : 'text-red-600' }}">
                                {{ $creditsBalance >= 0 ? '+' : '' }}{{ number_format($creditsBalance, 0, ',', '.') }}M
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- SEZIONE 4: STATISTICHE FINANZIARIE --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">💵 Situazione Finanziaria</h3>
                
                <div class="space-y-4">
                    <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                        <span class="text-gray-700">Budget Iniziale</span>
                        <span class="font-semibold text-gray-900">{{ number_format($initialBudget, 0, ',', '.') }}M</span>
                    </div>
                    
                    <div class="flex justify-between items-center p-3 bg-red-50 rounded-lg">
                        <span class="text-gray-700">Spesa Totale (al netto scambi)</span>
                        <span class="font-semibold text-red-600">-{{ number_format($totalSpent, 0, ',', '.') }}M</span>
                    </div>
                    
                    <div class="flex justify-between items-center p-3 bg-green-50 rounded-lg border-2 border-green-300">
                        <span class="text-gray-700 font-semibold">Budget Attuale</span>
                        <span class="font-bold text-green-600 text-xl">{{ number_format($currentBudget, 0, ',', '.') }}M</span>
                    </div>
                </div>
            </div>

            {{-- SEZIONE 5: CLASSIFICA SQUADRE --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">🏆 Classifica per Valore Rosa</h3>
                
                <div class="mb-4 p-4 bg-indigo-50 rounded-lg border border-indigo-200 text-center">
                    <p class="text-sm text-indigo-600">La tua posizione</p>
                    <p class="text-4xl font-bold text-indigo-900">{{ $myPosition }}° / {{ $allTeams->count() }}</p>
                </div>
                
                <div class="space-y-2">
                    @foreach($allTeams as $index => $team)
                        <div class="flex items-center justify-between p-3 rounded-lg {{ $team['id'] === $myTeam->id ? 'bg-indigo-100 border-2 border-indigo-400' : 'bg-gray-50' }}">
                            <div class="flex items-center gap-3">
                                <span class="text-lg font-bold {{ $index < 3 ? 'text-yellow-600' : 'text-gray-500' }}">
                                    #{{ $index + 1 }}
                                </span>
                                <div>
                                    <p class="font-semibold text-gray-900">
                                        {{ $team['name'] }}
                                        @if($team['id'] === $myTeam->id)
                                            <span class="text-xs text-indigo-600">(Tu)</span>
                                        @endif
                                    </p>
                                    <p class="text-xs text-gray-500">{{ $team['riders_count'] }} corridori</p>
                                </div>
                            </div>
                            
                            <div class="text-right">
                                <p class="font-bold text-gray-900">{{ number_format($team['total_value'], 0, ',', '.') }}M</p>
                                <p class="text-xs text-gray-500">Budget: {{ number_format($team['balance'], 0, ',', '.') }}M</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- LINK RAPIDI --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">🔗 Link Rapidi</h3>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <a href="{{ route('dashboard') }}" class="block p-4 bg-blue-50 rounded-lg border border-blue-200 hover:bg-blue-100 transition">
                        <p class="font-semibold text-blue-900">📋 Dashboard</p>
                        <p class="text-sm text-gray-600 mt-1">Visualizza il tuo roster</p>
                    </a>
                    
                    <a href="{{ route('market.show') }}" class="block p-4 bg-green-50 rounded-lg border border-green-200 hover:bg-green-100 transition">
                        <p class="font-semibold text-green-900">💼 Mercato</p>
                        <p class="text-sm text-gray-600 mt-1">Proponi e gestisci scambi</p>
                    </a>
                    
                    <a href="{{ route('market.history') }}" class="block p-4 bg-purple-50 rounded-lg border border-purple-200 hover:bg-purple-100 transition">
                        <p class="font-semibold text-purple-900">📜 Storico</p>
                        <p class="text-sm text-gray-600 mt-1">Vedi tutti gli scambi</p>
                    </a>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
```

## `resources/views/layouts/navigation.blade.php`

```blade
<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('auction.show')" :active="request()->routeIs('auction.show')">
                        {{ __('Asta') }}
                    </x-nav-link>
                    <x-nav-link :href="route('market.show')" :active="request()->routeIs('market.show')">
                        {{ __('Mercato') }}
                    </x-nav-link>
                    <x-nav-link :href="route('races.index')" :active="request()->routeIs('races.*')">
                        {{ __('Gare') }}
                    </x-nav-link>
                    <x-nav-link :href="route('leaderboard.index')" :active="request()->routeIs('leaderboard.*')">
                        {{ __('Classifica') }}
                    </x-nav-link>
<x-nav-link :href="route('statistics.show')" :active="request()->routeIs('statistics.show')">
    {{ __('Statistiche') }}
</x-nav-link>
                    <x-nav-link :href="route('market.history')" :active="request()->routeIs('market.history')">
    📜 {{ __('Storico Scambi') }}
</x-nav-link>

                    {{-- ===== INIZIO NUOVO PULSANTE LOGOUT ===== --}}
                    <!-- Logout Form as a Nav Link -->
                    <form method="POST" action="{{ route('logout') }}" class="hidden sm:flex sm:items-center sm:ms-6">
                        @csrf
                        <a href="{{ route('logout') }}"
                           onclick="event.preventDefault(); this.closest('form').submit();"
                           class="inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:outline-none focus:text-gray-700 focus:border-gray-300 transition duration-150 ease-in-out">
                            {{ __('Log Out') }}
                        </a>
                    </form>
                    {{-- ===== FINE NUOVO PULSANTE LOGOUT ===== --}}

                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden sm:flex sm:items-center sm:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit' )">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            {{-- Ho nascosto il vecchio link di logout dal dropdown --}}
                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();" class="hidden">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('auction.show')" :active="request()->routeIs('auction.show')">
                {{ __('Asta') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('market.show')" :active="request()->routeIs('market.show')">
                {{ __('Mercato') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('races.index')" :active="request()->routeIs('races.*')">
                {{ __('Gare') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('leaderboard.index')" :active="request()->routeIs('leaderboard.*')">
                {{ __('Classifica') }}
            </x-responsive-nav-link>
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>

```

## `resources/views/filament/pages/league-management.blade.php`

```blade
<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Statistiche Lega --}}
        <x-filament::section>
            <x-slot name="heading">
                Statistiche Lega
            </x-slot>

            @php $stats = $this->getStats(); @endphp

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-primary-600">{{ $stats['teams'] }}</div>
                    <div class="text-sm text-gray-500">Squadre</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-success-600">{{ $stats['riders_assigned'] }}</div>
                    <div class="text-sm text-gray-500">Corridori Assegnati</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-warning-600">{{ $stats['riders_free'] }}</div>
                    <div class="text-sm text-gray-500">Corridori Liberi</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-info-600">{{ $stats['races'] }}</div>
                    <div class="text-sm text-gray-500">Gare Totali</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-success-600">{{ $stats['races_completed'] }}</div>
                    <div class="text-sm text-gray-500">Gare Completate</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-primary-600">{{ $stats['lineups'] }}</div>
                    <div class="text-sm text-gray-500">Formazioni Schierate</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-primary-600">{{ $stats['results'] }}</div>
                    <div class="text-sm text-gray-500">Risultati Inseriti</div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow">
                    <div class="text-2xl font-bold text-warning-600">{{ $stats['trades_total'] }}</div>
                    <div class="text-sm text-gray-500">Scambi Totali</div>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-yellow-50 dark:bg-yellow-900/20 rounded-lg p-4">
                    <div class="text-xl font-bold text-yellow-600">{{ $stats['trades_pending'] }}</div>
                    <div class="text-sm text-gray-500">Scambi In Attesa</div>
                </div>

                <div class="bg-green-50 dark:bg-green-900/20 rounded-lg p-4">
                    <div class="text-xl font-bold text-green-600">{{ $stats['trades_accepted'] }}</div>
                    <div class="text-sm text-gray-500">Scambi Accettati</div>
                </div>

                <div class="bg-orange-50 dark:bg-orange-900/20 rounded-lg p-4">
                    <div class="text-xl font-bold text-orange-600">{{ $stats['expiring_contracts'] ?? 0 }}</div>
                    <div class="text-sm text-gray-500">Contratti in Scadenza (≤1 anno)</div>
                </div>

                <div class="bg-red-50 dark:bg-red-900/20 rounded-lg p-4">
                    <div class="text-xl font-bold text-red-600">{{ $stats['expired_contracts'] ?? 0 }}</div>
                    <div class="text-sm text-gray-500">Contratti Scaduti</div>
                </div>
            </div>
        </x-filament::section>

        {{-- Gestione Contratti e Fine Stagione --}}
        <x-filament::section>
            <x-slot name="heading">
                Gestione Contratti e Fine Stagione
            </x-slot>

            {{-- Pulsante principale Fine Stagione --}}
            <div class="mb-6 border-2 border-blue-300 dark:border-blue-700 rounded-lg p-6 bg-blue-50 dark:bg-blue-900/20">
                <h3 class="font-bold text-lg mb-2 text-blue-800 dark:text-blue-300">🏁 Fine Stagione Completa</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
                    Esegue tutte le operazioni di fine stagione in ordine:
                </p>
                <ol class="text-sm text-gray-600 dark:text-gray-400 mb-4 list-decimal list-inside space-y-1">
                    <li><strong>Deduce stipendi</strong> dal budget delle squadre ({{ \App\Services\SettingManager::get('salary_percentage', 20) }}% del valore corridori)</li>
                    <li><strong>Applica svalutazione</strong> ai corridori ({{ \App\Services\SettingManager::get('annual_devaluation_percentage', 20) }}% del valore)</li>
                    <li><strong>Decrementa contratti</strong> di 1 anno</li>
                    <li><strong>Svincola corridori</strong> con contratto scaduto</li>
                    <li><strong>Resetta formazioni</strong> delle gare</li>
                </ol>
                <x-filament::button
                    wire:click="endSeason"
                    wire:confirm="ATTENZIONE: Questa azione eseguirà TUTTE le operazioni di fine stagione (stipendi, svalutazione, contratti, svincoli). Sei sicuro?"
                    color="primary"
                    icon="heroicon-o-calendar"
                    size="lg"
                >
                    Esegui Fine Stagione Completa
                </x-filament::button>
            </div>

            <h4 class="font-semibold text-gray-700 dark:text-gray-300 mb-4">Operazioni Singole</h4>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">💰 Deduce Stipendi</h3>
                    <p class="text-sm text-gray-500 mb-3">
                        Deduce gli stipendi ({{ \App\Services\SettingManager::get('salary_percentage', 20) }}% del valore corridori) dal budget di ogni squadra.
                    </p>
                    <x-filament::button
                        wire:click="deductSalaries"
                        wire:confirm="Sei sicuro di voler detrarre gli stipendi da tutte le squadre?"
                        color="warning"
                        icon="heroicon-o-banknotes"
                    >
                        Deduce Stipendi
                    </x-filament::button>
                </div>

                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">📉 Applica Svalutazione</h3>
                    <p class="text-sm text-gray-500 mb-3">
                        Riduce il valore di tutti i corridori del {{ \App\Services\SettingManager::get('annual_devaluation_percentage', 20) }}%.
                    </p>
                    <x-filament::button
                        wire:click="applyDevaluation"
                        wire:confirm="Sei sicuro di voler applicare la svalutazione a tutti i corridori?"
                        color="warning"
                        icon="heroicon-o-arrow-trending-down"
                    >
                        Applica Svalutazione
                    </x-filament::button>
                </div>

                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">📅 Decrementa Contratti</h3>
                    <p class="text-sm text-gray-500 mb-3">
                        Decrementa di 1 anno tutti i contratti attivi. Non svincola automaticamente i corridori.
                    </p>
                    <x-filament::button
                        wire:click="decrementContracts"
                        wire:confirm="Sei sicuro di voler decrementare tutti i contratti di 1 anno?"
                        color="warning"
                        icon="heroicon-o-minus-circle"
                    >
                        Decrementa Contratti
                    </x-filament::button>
                </div>

                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">🚪 Svincola Contratti Scaduti</h3>
                    <p class="text-sm text-gray-500 mb-3">
                        Svincola solo i corridori con contratto scaduto (0 anni rimanenti).
                    </p>
                    <x-filament::button
                        wire:click="releaseExpiredContracts"
                        wire:confirm="Sei sicuro di voler svincolare tutti i corridori con contratto scaduto?"
                        color="danger"
                        icon="heroicon-o-user-minus"
                    >
                        Svincola Scaduti
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- Azioni Moderate --}}
        <x-filament::section>
            <x-slot name="heading">
                Azioni Moderate
            </x-slot>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">Reset Budget Squadre</h3>
                    <p class="text-sm text-gray-500 mb-3">Resetta il budget di tutte le squadre al valore iniziale. I corridori rimarranno assegnati.</p>
                    <x-filament::button
                        wire:click="resetTeamsBudget"
                        wire:confirm="Sei sicuro di voler resettare il budget di tutte le squadre?"
                        color="warning"
                        icon="heroicon-o-banknotes"
                    >
                        Reset Budget
                    </x-filament::button>
                </div>

                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">Svincola Tutti i Corridori</h3>
                    <p class="text-sm text-gray-500 mb-3">Rimuove tutti i corridori dalle squadre. Torneranno disponibili all'asta.</p>
                    <x-filament::button
                        wire:click="releaseAllRiders"
                        wire:confirm="Sei sicuro di voler svincolare TUTTI i corridori?"
                        color="warning"
                        icon="heroicon-o-user-minus"
                    >
                        Svincola Corridori
                    </x-filament::button>
                </div>

                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">Elimina Tutti gli Scambi</h3>
                    <p class="text-sm text-gray-500 mb-3">Cancella tutto lo storico degli scambi tra squadre.</p>
                    <x-filament::button
                        wire:click="deleteAllTrades"
                        wire:confirm="Sei sicuro di voler eliminare TUTTI gli scambi?"
                        color="danger"
                        icon="heroicon-o-arrows-right-left"
                    >
                        Elimina Scambi
                    </x-filament::button>
                </div>

                <div class="border rounded-lg p-4 dark:border-gray-700">
                    <h3 class="font-semibold mb-2">Elimina Risultati e Formazioni</h3>
                    <p class="text-sm text-gray-500 mb-3">Cancella risultati gare e formazioni schierate. Le gare rimarranno.</p>
                    <x-filament::button
                        wire:click="deleteAllRaceData"
                        wire:confirm="Sei sicuro di voler eliminare TUTTI i risultati e le formazioni?"
                        color="danger"
                        icon="heroicon-o-flag"
                    >
                        Elimina Dati Gare
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- Azioni Distruttive --}}
        <x-filament::section>
            <x-slot name="heading">
                Azioni Distruttive
            </x-slot>

            <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4 mb-4">
                <p class="text-sm text-red-600 dark:text-red-400">
                    <strong>Attenzione!</strong> Queste azioni sono irreversibili e hanno un impatto significativo sulla lega.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4">
                <div class="border border-red-300 dark:border-red-700 rounded-lg p-4 bg-red-50/50 dark:bg-red-900/10">
                    <h3 class="font-semibold mb-2 text-red-700 dark:text-red-400">RESET COMPLETO LEGA</h3>
                    <p class="text-sm text-gray-500 mb-3">
                        Elimina: tutti gli scambi, risultati, formazioni. Svincola tutti i corridori e resetta il budget.
                        Le squadre, le gare e i corridori rimarranno. <strong>Ideale per iniziare una nuova stagione.</strong>
                    </p>
                    <x-filament::button
                        wire:click="fullReset"
                        wire:confirm="ATTENZIONE: Questa azione resetterà TUTTA la lega. Sei assolutamente sicuro?"
                        color="danger"
                        icon="heroicon-o-exclamation-triangle"
                    >
                        RESET COMPLETO LEGA
                    </x-filament::button>
                </div>

                <div class="border border-red-300 dark:border-red-700 rounded-lg p-4 bg-red-50/50 dark:bg-red-900/10">
                    <h3 class="font-semibold mb-2 text-red-700 dark:text-red-400">ELIMINA TUTTE LE SQUADRE</h3>
                    <p class="text-sm text-gray-500 mb-3">
                        Elimina TUTTE le squadre e tutti i dati correlati. Gli utenti e i corridori rimarranno.
                        <strong>Gli utenti dovranno ricreare le squadre da zero.</strong>
                    </p>
                    <x-filament::button
                        wire:click="deleteAllTeams"
                        wire:confirm="ATTENZIONE ESTREMA: Questa azione eliminerà TUTTE le squadre. Sei assolutamente sicuro?"
                        color="danger"
                        icon="heroicon-o-trash"
                    >
                        ELIMINA TUTTE LE SQUADRE
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

```

## `resources/views/filament/pages/game-settings.blade.php`

```blade
<x-filament-panels::page>
    <x-filament-panels::form wire:submit="save">
        {{ $this->form }}

        <x-filament-panels::form.actions
            :actions="$this->getFormActions()"
        />
    </x-filament-panels::form>
</x-filament-panels::page>

```

## `resources/views/filament/resources/race-resource/pages/manage-race-results.blade.php`

```blade
<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Info Gara --}}
        <x-filament::section>
            <x-slot name="heading">
                Informazioni Gara
            </x-slot>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                <div>
                    <span class="text-gray-500">Data:</span>
                    <span class="font-medium">{{ $this->record->date->format('d/m/Y') }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Tipo:</span>
                    <span class="font-medium">{{ $this->record->type_label }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Stato:</span>
                    <x-filament::badge
                        :color="match($this->record->status) {
                            'upcoming' => 'warning',
                            'lineup_open' => 'success',
                            'in_progress' => 'info',
                            'completed' => 'gray',
                            default => 'gray',
                        }"
                    >
                        {{ $this->record->status_label }}
                    </x-filament::badge>
                </div>
                <div>
                    <span class="text-gray-500">Formazioni:</span>
                    <span class="font-medium">{{ $this->record->lineups()->count() }}</span>
                </div>
            </div>
        </x-filament::section>

        {{-- Import CSV --}}
        <x-filament::section>
            <x-slot name="heading">
                Import Risultati da CSV
            </x-slot>

            <form wire:submit="importCsv" class="space-y-4">
                <div>
                    <p class="text-sm text-gray-500 mb-2">
                        Formato CSV: <code>nome_corridore, posizione, crediti</code>
                    </p>
                    <input
                        type="file"
                        wire:model="csvFile"
                        accept=".csv,.txt"
                        class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100"
                    >
                    @error('csvFile')
                        <span class="text-sm text-danger-600">{{ $message }}</span>
                    @enderror
                </div>

                <x-filament::button type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove>Importa CSV</span>
                    <span wire:loading>Importando...</span>
                </x-filament::button>
            </form>
        </x-filament::section>

        {{-- Tabella Risultati --}}
        <x-filament::section>
            <x-slot name="heading">
                Risultati
            </x-slot>

            {{ $this->table }}
        </x-filament::section>
    </div>
</x-filament-panels::page>

```

