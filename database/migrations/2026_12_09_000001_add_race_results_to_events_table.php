<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A place-count event (e.g. indoor rowing) keeps the top four of each race
 * (e.g. 2000m, 1000m, relay); the place counts are worked out from them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->json('race_results')->nullable()->after('performance_order');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('race_results');
        });
    }
};
