<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// La graine chiffrée fait 288 caractères : PostgreSQL la refuse dans un varchar(255).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qr_stations', fn (Blueprint $t) => $t->text('secret_seed')->change());
    }

    // Pas de retour à varchar(255) : il rendrait illisibles les graines déjà enregistrées.
    public function down(): void {}
};
