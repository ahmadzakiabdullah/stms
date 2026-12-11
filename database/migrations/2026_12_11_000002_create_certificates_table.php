<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('event_sessions')->cascadeOnDelete();
            $table->foreignUuid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('participant_id')->constrained()->cascadeOnDelete();
            // Kept nullable so an issued certificate survives the squad member's removal.
            $table->foreignUuid('squad_member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->unsignedTinyInteger('rank')->nullable();
            $table->string('serial_no', 50)->unique();
            $table->string('verification_code', 40)->unique();
            // Snapshot of what the certificate says on the day it was issued.
            $table->string('recipient_name');
            $table->string('recipient_matrix_no', 20)->nullable();
            $table->string('recipient_role', 30)->nullable();
            $table->string('faculty_name');
            $table->string('faculty_name_ms')->nullable();
            $table->string('event_name');
            $table->string('event_name_ms')->nullable();
            $table->string('sport_name')->nullable();
            $table->string('sport_name_ms')->nullable();
            $table->string('session_name');
            $table->timestamp('issued_at');
            $table->foreignUuid('issued_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users', 'uuid')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'session_id', 'event_id']);
            $table->index(['participant_id', 'event_id']);
            $table->index('recipient_matrix_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
