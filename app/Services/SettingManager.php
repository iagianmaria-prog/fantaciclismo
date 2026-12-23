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
    /**
     * "active" => false: la regola è in elenco ma l'app non la applica ancora.
     * I limiti per categoria non stanno qui: sono il campo "Massimo in rosa" di ogni categoria.
     */
    public static array $specialKeys = [
        // Rosa e Contratti
        'team_size' => ['default' => 45, 'description' => 'Numero massimo di corridori in rosa (0 = nessun limite)'],
        'contract_duration_initial' => ['default' => 2, 'description' => 'Durata contratto per acquisti asta iniziale (anni)'],
        'contract_duration_repair' => ['default' => 1.5, 'description' => 'Durata contratto per acquisti aste di riparazione (anni, si usa la parte intera)'],

        // Aste e Budget
        'initial_budget' => ['default' => 700, 'description' => 'Budget iniziale per il primo anno (milioni)'],

        // Multe
        'rebuy_penalty_amount' => ['default' => 25, 'description' => 'Multa se una squadra ricompra nella stessa stagione un corridore che aveva svincolato (milioni, 0 = nessuna multa)'],

        // Svincoli
        'release_recovery_percentage_pre_season' => ['default' => 100, 'description' => '% del valore base recuperata con uno svincolo in pre-stagione'],
        'release_recovery_percentage_mid_season' => ['default' => 50, 'description' => '% del valore base recuperata con uno svincolo a stagione in corso'],

        // Scambi e Prestiti
        'max_trades_per_team' => ['default' => 5, 'description' => 'Numero massimo di scambi accettati per squadra in una stagione (0 = nessun limite)'],
        'max_new_signings_from_free_agents' => ['default' => 5, 'description' => 'Numero massimo di acquisti nelle aste di riparazione per squadra in una stagione (0 = nessun limite)'],

        // Pagamenti Post-datati
        'max_postponed_payment_amount' => ['default' => 100, 'description' => 'Massimale di milioni postdatabili a fine stagione', 'active' => false],

        // Cartellino e Svalutazione
        'annual_devaluation_percentage' => ['default' => 20, 'description' => '% di svalutazione annuale del cartellino'],

        // Stipendi
        'salary_percentage' => ['default' => 20, 'description' => '% del valore del corridore per calcolare lo stipendio'],
        'min_salary_amount' => ['default' => 1, 'description' => 'Stipendio minimo garantito (milioni)'],
        'forced_release_recovery_percentage' => ['default' => 50, 'description' => '% di recupero per svincolo forzato per mancato pagamento stipendi', 'active' => false],

        // Conferme di Fine Stagione
        'confirmations_gc' => ['default' => 5, 'description' => 'Numero conferme per GC', 'active' => false],
        'confirmations_puncher' => ['default' => 5, 'description' => 'Numero conferme per Puncher', 'active' => false],
        'confirmations_pave' => ['default' => 3, 'description' => 'Numero conferme per Pavé', 'active' => false],
        'confirmations_velocisti' => ['default' => 4, 'description' => 'Numero conferme per Velocisti', 'active' => false],
        'confirmations_crono' => ['default' => 2, 'description' => 'Numero conferme per Cronomen', 'active' => false],
        'confirmations_next' => ['default' => 5, 'description' => 'Numero conferme per Next Gen', 'active' => false],
        'confirmations_gregario' => ['default' => 4, 'description' => 'Numero conferme per Gregari', 'active' => false],
        'confirmations_free_choice' => ['default' => 5, 'description' => 'Numero conferme jolly a scelta', 'active' => false],
    ];

    public static function isActive(string $key): bool
    {
        return self::$specialKeys[$key]['active'] ?? true;
    }

    /**
     * Salva un valore; il modello Setting svuota la sua cache al salvataggio.
     */
    public static function set(string $key, $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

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
