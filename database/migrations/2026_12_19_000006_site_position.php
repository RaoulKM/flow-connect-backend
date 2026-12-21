<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sans position, le site ne vérifie rien.
        Schema::table('sites', function (Blueprint $t) {
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->unsignedInteger('radius_m')->default(100);
        });
        // Seule la distance est gardée, jamais la position de l'employé.
        Schema::table('attendance_events', fn (Blueprint $t) => $t->unsignedInteger('distance_m')->nullable());
    }

    public function down(): void
    {
        Schema::table('attendance_events', fn (Blueprint $t) => $t->dropColumn('distance_m'));
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn(['latitude', 'longitude', 'radius_m']));
    }
};
