<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('races', function (Blueprint $table) {
            // Moltiplicatore dei crediti della tabella base: 1.5 monumento, 1 WorldTour, 0.5 gara minore
            $table->decimal('importance', 4, 2)->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('races', function (Blueprint $table) {
            $table->dropColumn('importance');
        });
    }
};
