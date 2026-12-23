<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_races', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Percorso della corsa su ProCyclingStats, es. "tour-de-france/2027"
            $table->string('pcs_slug')->nullable();
            $table->unsignedInteger('stages_count');
            $table->date('start_date');
            $table->unsignedInteger('lineup_size')->default(9);
            $table->dateTime('lineup_deadline');
            $table->decimal('importance', 4, 2)->default(1);
            $table->timestamps();
        });

        Schema::table('races', function (Blueprint $table) {
            $table->foreignId('stage_race_id')->nullable()->constrained('stage_races')->cascadeOnDelete();
            // Numero di tappa; null per le classifiche finali
            $table->unsignedInteger('stage_number')->nullable();
        });

        // Bonus classifica: leader giornalieri dopo una tappa, podi delle classifiche finali
        Schema::create('race_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('race_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rider_id')->constrained()->cascadeOnDelete();
            $table->string('classification'); // generale, punti, scalatori, giovani
            $table->unsignedInteger('position');
            $table->integer('credits');
            $table->timestamps();

            $table->unique(['race_id', 'classification', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_bonuses');

        Schema::table('races', function (Blueprint $table) {
            $table->dropForeign(['stage_race_id']);
            $table->dropColumn(['stage_race_id', 'stage_number']);
        });

        Schema::dropIfExists('stage_races');
    }
};
