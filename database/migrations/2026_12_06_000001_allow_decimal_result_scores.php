<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scores may be fractional for sports whose score step is below one, such as
 * chess board points (5.5 - 2.5). Whole-number scores are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('results', function (Blueprint $table) {
            $table->decimal('score_home', 8, 2)->nullable()->change();
            $table->decimal('score_away', 8, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('results', function (Blueprint $table) {
            $table->unsignedInteger('score_home')->nullable()->change();
            $table->unsignedInteger('score_away')->nullable()->change();
        });
    }
};
