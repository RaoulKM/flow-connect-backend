<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identifiant Google stable : l'e-mail d'un compte Google peut changer.
        Schema::table('accounts', fn (Blueprint $t) => $t->string('google_sub')->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropUnique(['google_sub']);
            $t->dropColumn('google_sub');
        });
    }
};
