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

    /** Lower value wins unless the event is configured otherwise. */
    public function performanceOrder(): string
    {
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
