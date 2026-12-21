<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promos', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code', 30)->unique();
            $t->unsignedTinyInteger('percent');
            $t->foreignUuid('plan_id')->nullable()->constrained('plans');
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('max_uses')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('payment_intents', function (Blueprint $t) {
            $t->foreignUuid('promo_id')->nullable()->index()->constrained('promos');
            $t->unsignedBigInteger('discount')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('payment_intents', function (Blueprint $t) {
            $t->dropConstrainedForeignId('promo_id');
            $t->dropColumn('discount');
        });
        Schema::dropIfExists('promos');
    }
};
