<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Limiti per categoria finora letti dalle impostazioni "max_<nome categoria>",
     * con i valori predefiniti che valevano quando l'impostazione non era salvata.
     */
    private const LEGACY_CATEGORY_LIMITS = [
        'max_gc' => 8,
        'max_puncher' => 8,
        'max_pave' => 5,
        'max_velocisti' => 7,
        'max_cronomen' => 3,
        'max_gregari' => 6,
        'max_next_gen' => 8,
    ];

    public function up(): void
    {
        Schema::table('rider_categories', function (Blueprint $table) {
            // Massimo di corridori di questa categoria in una rosa; null = nessun limite
            $table->unsignedInteger('max_riders')->nullable();
        });

        // Travaso: ogni categoria prende il limite che le si applicava finora
        foreach (DB::table('rider_categories')->get() as $category) {
            $key = 'max_' . strtolower($category->name);
            $value = DB::table('settings')->where('key', $key)->value('value')
                ?? self::LEGACY_CATEGORY_LIMITS[$key] ?? null;

            if ($value !== null && is_numeric($value)) {
                DB::table('rider_categories')->where('id', $category->id)->update(['max_riders' => (int) $value]);
            }
        }

        Schema::table('trades', function (Blueprint $table) {
            // Stagione in cui lo scambio è stato accettato, per il limite di scambi per stagione
            $table->unsignedInteger('season')->nullable();
        });

        // Registro di acquisti e svincoli: limiti per stagione e multa per riacquisto
        Schema::create('roster_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rider_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // purchase_initial, purchase_repair, release
            $table->unsignedInteger('season');
            $table->integer('amount');
            $table->timestamps();

            $table->index(['player_team_id', 'season', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_moves');

        Schema::table('trades', function (Blueprint $table) {
            $table->dropColumn('season');
        });

        Schema::table('rider_categories', function (Blueprint $table) {
            $table->dropColumn('max_riders');
        });
    }
};
