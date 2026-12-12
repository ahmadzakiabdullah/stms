<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teams still level after every tie-break of a performance-ranked event
 * (e.g. kayak: same points, neither placed in the tie-break race) are put in
 * order by the organisers. The order is kept as participant ids, best first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->json('performance_tie_order')->nullable()->after('race_results');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('performance_tie_order');
        });
    }
};
