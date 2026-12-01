<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schema only: a per-match unit (court / table / lane), the units an event
 * offers, and the match duration used for clash detection. Existing data is
 * NOT modified here; splitting legacy "Venue – Unit" strings is an explicit,
 * reversible operator step: `php artisan stms:split-venue-units --dry-run`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('matches', 'venue_unit')) {
            Schema::table('matches', function (Blueprint $table) {
                $table->string('venue_unit', 100)->nullable()->after('venue');
            });
        }

        if (! Schema::hasColumn('events', 'venue_units')) {
            Schema::table('events', function (Blueprint $table) {
                $table->json('venue_units')->nullable()->after('venues');
            });
        }

        if (! Schema::hasColumn('events', 'match_duration_minutes')) {
            Schema::table('events', function (Blueprint $table) {
                $table->unsignedSmallInteger('match_duration_minutes')->nullable()->after('venue_units');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('matches', 'venue_unit')) {
            Schema::table('matches', function (Blueprint $table) {
                $table->dropColumn('venue_unit');
            });
        }

        $columns = array_values(array_filter(
            ['venue_units', 'match_duration_minutes'],
            fn (string $column) => Schema::hasColumn('events', $column),
        ));

        if ($columns !== []) {
            Schema::table('events', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
