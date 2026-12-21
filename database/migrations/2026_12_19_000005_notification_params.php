<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $t) {
            $t->json('params')->nullable();
            $t->string('ref')->nullable(); // Un rappel n'est jamais envoyé deux fois.
            $t->unique(['account_id', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $t) {
            $t->dropUnique(['account_id', 'ref']);
            $t->dropColumn(['params', 'ref']);
        });
    }
};
