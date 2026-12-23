<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // L'importanza ora va da 1 a 3: le gare salvate prima con valori fuori range vengono riportate dentro
    public function up(): void
    {
        DB::table('races')->where('importance', '<', 1)->update(['importance' => 1]);
        DB::table('races')->where('importance', '>', 3)->update(['importance' => 3]);
    }

    public function down(): void
    {
        // Irreversibile: i valori originali fuori range non sono conservati
    }
};
