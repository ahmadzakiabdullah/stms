<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->string('match_code', 50)->nullable()->after('match_number');
            $table->unique(['event_id', 'match_code']);
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'match_code']);
            $table->dropColumn('match_code');
        });
    }
};
