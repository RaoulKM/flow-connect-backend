<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promos', fn (Blueprint $t) => $t->boolean('visible')->default(true));
    }

    public function down(): void
    {
        Schema::table('promos', fn (Blueprint $t) => $t->dropColumn('visible'));
    }
};
