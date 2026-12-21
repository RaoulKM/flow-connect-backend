<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vide : douze fois le prix mensuel.
        Schema::table('plans', fn (Blueprint $t) => $t->unsignedInteger('price_year_minor')->nullable());
        Schema::table('payment_intents', fn (Blueprint $t) => $t->string('period', 5)->default('month'));
        Schema::table('promos', fn (Blueprint $t) => $t->string('period', 5)->nullable());
        // Les promos existantes ont été créées pour un mois.
        DB::table('promos')->update(['period' => 'month']);
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('price_year_minor'));
        Schema::table('payment_intents', fn (Blueprint $t) => $t->dropColumn('period'));
        Schema::table('promos', fn (Blueprint $t) => $t->dropColumn('period'));
    }
};
