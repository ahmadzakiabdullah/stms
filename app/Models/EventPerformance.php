<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A recorded performance (e.g. a race time) of one participant in a timed event.
 */
class EventPerformance extends Model
{
    use BelongsToOrganization, HasUuids, LogsActivity;

    public const STATUS_OK = 'ok';

    /** Did not finish. */
    public const STATUS_DNF = 'dnf';

    /** Did not start. */
    public const STATUS_DNS = 'dns';

    /** Disqualified. */
    public const STATUS_DQ = 'dq';

    public const STATUSES = [self::STATUS_OK, self::STATUS_DNF, self::STATUS_DNS, self::STATUS_DQ];

    protected $fillable = [
        'organization_id',
        'event_id',
        'participant_id',
        'value',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['value', 'status', 'notes'])
            ->logOnlyDirty();
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }
}
