<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timed events (e.g. cycling, swimming) rank entries by a recorded
 * performance instead of head-to-head matches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_performances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUuid('participant_id')->constrained('participants')->cascadeOnDelete();
            // Time in milliseconds. Integer so ordering is exact.
            $table->unsignedBigInteger('value')->nullable();
            $table->string('status', 10)->default('ok');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'participant_id']);
        });

        Schema::table('events', function (Blueprint $table) {
            // 'asc' = lowest value wins (time), 'desc' = highest value wins.
            $table->string('performance_order', 4)->nullable()->after('qualifiers_per_pool');
            $table->foreignUuid('performances_approved_by')->nullable()->after('performance_order')->constrained('users', 'uuid')->nullOnDelete();
            $table->timestamp('performances_approved_at')->nullable()->after('performances_approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropForeign(['performances_approved_by']);
            $table->dropColumn(['performance_order', 'performances_approved_by', 'performances_approved_at']);
        });

        Schema::dropIfExists('event_performances');
    }
};
