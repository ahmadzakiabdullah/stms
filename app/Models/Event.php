<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Event extends Model
{
    use BelongsToOrganization, HasFactory, HasUuids, LogsActivity, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'tournament_id',
        'sport_id',
        'sport_category_id',
        'name',
        'name_ms',
        'slug',
        'description',
        'venues',
        'venue_units',
        'match_duration_minutes',
        'start_date',
        'end_date',
        'registration_deadline',
        'format',
        'pool_size',
        'qualifiers_per_pool',
        'performance_order',
        'is_active',
    ];

    public const FORMAT_TIMED = 'timed';

    /**
     * A scored qualification round (e.g. archery ranking round) ranks the
     * entries; the top 4 or 8 then play a seeded knockout (1v8, 4v5, 2v7,
     * 3v6) that decides the placings.
     */
    public const FORMAT_SEEDED_KNOCKOUT = 'seeded_knockout';

    /**
     * Entries ranked by a whole-number score, highest first, with no matches
     * (e.g. tenpin bowling: total pinfall over three games).
     */
    public const FORMAT_SCORED = 'scored';

    /** Formats whose entries get a recorded performance (time or score). */
    public const PERFORMANCE_FORMATS = [self::FORMAT_TIMED, self::FORMAT_SEEDED_KNOCKOUT, self::FORMAT_SCORED];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'registration_deadline' => 'datetime',
        'is_active' => 'boolean',
        'pool_size' => 'integer',
        'qualifiers_per_pool' => 'integer',
        'venues' => 'array',
        'venue_units' => 'array',
        'match_duration_minutes' => 'integer',
        'performances_approved_at' => 'datetime',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    public function sport()
    {
        return $this->belongsTo(Sport::class);
    }

    public function sportCategory()
    {
        return $this->belongsTo(SportCategory::class, 'sport_category_id');
    }

    // Future relation (Match model not yet implemented)
    public function matches(): HasMany
    {
        return $this->hasMany(Fixture::class);
    }

    public function performances(): HasMany
    {
        return $this->hasMany(EventPerformance::class);
    }

    /** Events ranked by a recorded performance (time) instead of matches. */
    public function isTimed(): bool
    {
        return $this->format === self::FORMAT_TIMED;
    }

    /** Events ranked by a recorded score, highest first, instead of matches. */
    public function isScored(): bool
    {
        return $this->format === self::FORMAT_SCORED;
    }

    /** Events whose final placings come straight from the recorded performances: timed and scored events. */
    public function isRankedByPerformance(): bool
    {
        return $this->isTimed() || $this->isScored();
    }

    /** Events whose entries get a recorded performance: timed events and seeded-knockout qualification. */
    public function recordsPerformances(): bool
    {
        return in_array($this->format, self::PERFORMANCE_FORMATS, true);
    }

    public function isSeededKnockout(): bool
    {
        return $this->format === self::FORMAT_SEEDED_KNOCKOUT;
    }

    /** A score (qualification or scored event) is a plain number of points; a timed event records milliseconds. */
    public function performanceKind(): string
    {
        return $this->isSeededKnockout() || $this->isScored() ? 'points' : 'time';
    }

    /** Lower value wins unless the event is configured otherwise; a score is highest first. */
    public function performanceOrder(): string
    {
        if ($this->isSeededKnockout() || $this->isScored()) {
            return 'desc';
        }

        return $this->performance_order === 'desc' ? 'desc' : 'asc';
    }

    public function performancesApproved(): bool
    {
        return $this->performances_approved_at !== null;
    }

    public function pools(): HasMany
    {
        return $this->hasMany(Pool::class);
    }

    public function drawVersions(): HasMany
    {
        return $this->hasMany(DrawVersion::class)->latest('version');
    }

    public function eventParticipants()
    {
        return $this->hasMany(EventParticipant::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
