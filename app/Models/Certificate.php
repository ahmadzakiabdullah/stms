<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One issued certificate. Names, event and place are copied on issue, so a
 * later edit to the squad or the event never changes a certificate already
 * given out: a wrong certificate is revoked and a new one issued.
 */
class Certificate extends Model
{
    use BelongsToOrganization, HasUuids, LogsActivity, SoftDeletes;

    public const TYPE_PARTICIPATION = 'participation';

    public const TYPE_ACHIEVEMENT = 'achievement';

    protected $fillable = [
        'organization_id',
        'session_id',
        'event_id',
        'participant_id',
        'squad_member_id',
        'type',
        'rank',
        'serial_no',
        'verification_code',
        'recipient_name',
        'recipient_matrix_no',
        'recipient_role',
        'faculty_name',
        'faculty_name_ms',
        'event_name',
        'event_name_ms',
        'sport_name',
        'sport_name_ms',
        'session_name',
        'issued_at',
        'issued_by',
        'revoked_at',
        'revoked_reason',
        'revoked_by',
    ];

    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }

    public function squadMember()
    {
        return $this->belongsTo(SquadMember::class);
    }

    public function session()
    {
        return $this->belongsTo(Session::class);
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['serial_no', 'type', 'rank', 'revoked_at', 'revoked_reason'])
            ->logOnlyDirty();
    }
}
