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

    /**
     * Entries ranked by how many 1st, then 2nd, then 3rd, then 4th places
     * they won in several races (e.g. indoor rowing: 1000m, 2000m and relay
     * finals). The four counts are stored in one value: see Event::encodePlacings().
     * The top four of each race may be kept in race_results, and the counts
     * are then worked out from them.
     */
    public const FORMAT_PLACINGS = 'placings';

    /**
     * Entries ranked by points won in several races (e.g. kayak: TK1 races
     * give 7-5-3 points, TK2 races 10-8-6). The top four of each race and its
     * points are kept in race_results; one race may break a tie on points.
     * The value is the total points times RACE_POINTS_TIEBREAK_BASE plus the
     * tie-break score: see Event::encodeRacePoints().
     */
    public const FORMAT_RACE_POINTS = 'race_points';

    /** The tie-break score (0-4) is the last decimal digit of the stored value. */
    public const RACE_POINTS_TIEBREAK_BASE = 10;

    /** Each placing count is one base-100 digit of the stored value. */
    public const PLACINGS_BASE = 100;

    /** Places recorded per race and counted: 1st, 2nd, 3rd and 4th (the tie-break). */
    public const PLACINGS_PLACES = 4;

    /** Lanes drawn per race (e.g. kayak: lanes 1-4 race heat A, lanes 5-8 heat B). */
    public const RACE_LANES = 8;

    /** Formats whose entries get a recorded performance (time or score). */
    public const PERFORMANCE_FORMATS = [self::FORMAT_TIMED, self::FORMAT_SEEDED_KNOCKOUT, self::FORMAT_SCORED, self::FORMAT_PLACINGS, self::FORMAT_RACE_POINTS];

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
        'race_results' => 'array',
        'performance_tie_order' => 'array',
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

    /** Events ranked by counts of 1st, 2nd, 3rd and 4th places won in several races. */
    public function isPlacings(): bool
    {
        return $this->format === self::FORMAT_PLACINGS;
    }

    /** Events ranked by points won in several races, with one race breaking a tie. */
    public function isRacePoints(): bool
    {
        return $this->format === self::FORMAT_RACE_POINTS;
    }

    /** Events whose ranking is worked out from the top four of each of several races. */
    public function usesRaceResults(): bool
    {
        return $this->isPlacings() || $this->isRacePoints();
    }

    /** Events whose final placings come straight from the recorded performances: timed, scored, placings and race-points events. */
    public function isRankedByPerformance(): bool
    {
        return $this->isTimed() || $this->isScored() || $this->isPlacings() || $this->isRacePoints();
    }

    /**
     * One sortable value for a race-points total: more points always rank
     * higher, then a better place in the tie-break race (1st => 4 ... 4th => 1,
     * none => 0). 17 points and 2nd in the tie-break race => 173.
     */
    public static function encodeRacePoints(int $points, int $tiebreak = 0): int
    {
        return $points * self::RACE_POINTS_TIEBREAK_BASE + $tiebreak;
    }

    /** The total points of a stored race-points value. */
    public static function racePointsTotal(int $value): int
    {
        return intdiv($value, self::RACE_POINTS_TIEBREAK_BASE);
    }

    /**
     * One sortable value for counts of 1st, 2nd, 3rd and 4th places: more 1sts
     * always rank higher, then more 2nds, then more 3rds, then more 4ths
     * (2-0-1-1 => 2000101).
     */
    public static function encodePlacings(int $first, int $second, int $third, int $fourth = 0): int
    {
        $base = self::PLACINGS_BASE;

        return (($first * $base + $second) * $base + $third) * $base + $fourth;
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} counts of 1st, 2nd, 3rd and 4th places */
    public static function decodePlacings(int $value): array
    {
        $base = self::PLACINGS_BASE;

        return [intdiv($value, $base ** 3), intdiv($value, $base ** 2) % $base, intdiv($value, $base) % $base, $value % $base];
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

    /**
     * A score (qualification or scored event) is a plain number of points, a
     * placings event stores encoded place counts, a timed event records milliseconds.
     */
    public function performanceKind(): string
    {
        return match (true) {
            $this->isPlacings() => 'placings',
            $this->isRacePoints() => 'race_points',
            $this->isSeededKnockout() || $this->isScored() => 'points',
            default => 'time',
        };
    }

    /** Lower value wins unless the event is configured otherwise; a score or place count is highest first. */
    public function performanceOrder(): string
    {
        if ($this->isSeededKnockout() || $this->isScored() || $this->isPlacings() || $this->isRacePoints()) {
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
