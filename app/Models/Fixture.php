<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\MatchCode;
use App\Support\VenueLabel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Fixture extends Model
{
    use BelongsToOrganization, HasFactory, HasUuids, LogsActivity, SoftDeletes;

    /**
     * Soft-deleted fixtures are parked at match_number >= this value (and lose
     * their match_code) because the (event_id, match_number) and
     * (event_id, match_code) unique indexes also count trashed rows. Live
     * numbers stay far below it; renumbering temporarily uses +1e9.
     */
    public const PARKED_MATCH_NUMBER_BASE = 3000000000;

    protected $table = 'matches';

    protected $fillable = [
        'organization_id',
        'event_id',
        'pool_id',
        'stage',
        'round',
        'match_number',
        'match_code',
        'home_participant_id',
        'away_participant_id',
        'venue',
        'venue_unit',
        'scheduled_at',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'match_number' => 'integer',
            'round' => 'integer',
            'scheduled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::softDeleted(function (Fixture $fixture): void {
            static::parkTrashed($fixture->event_id);
        });
    }

    /**
     * Move every trashed fixture of an event out of the live numbering range
     * and free its custom code, so renumbering and validation (which ignore
     * trashed rows) agree with the database unique indexes.
     */
    public static function parkTrashed(?string $eventId): void
    {
        if ($eventId === null) {
            return;
        }

        $table = (new static)->getTable();
        $pending = DB::table($table)
            ->where('event_id', $eventId)
            ->whereNotNull('deleted_at')
            ->where(fn ($query) => $query
                ->where('match_number', '<', self::PARKED_MATCH_NUMBER_BASE)
                ->orWhereNotNull('match_code'))
            ->orderBy('deleted_at')
            ->orderBy('id')
            ->get(['id', 'match_number']);

        if ($pending->isEmpty()) {
            return;
        }

        $next = max(
            self::PARKED_MATCH_NUMBER_BASE - 1,
            (int) DB::table($table)->where('event_id', $eventId)->max('match_number'),
        );

        foreach ($pending as $row) {
            DB::table($table)->where('id', $row->id)->update([
                'match_number' => $row->match_number >= self::PARKED_MATCH_NUMBER_BASE ? $row->match_number : ++$next,
                'match_code' => null,
            ]);
        }
    }

    /** Printed code: the custom match_code, else the sport + category default (e.g. "BC9"). */
    protected function displayCode(): Attribute
    {
        return Attribute::get(fn () => MatchCode::forFixture($this));
    }

    /** Printed location: venue plus court / table, e.g. "Dewan Sukan · Gelanggang 1". */
    protected function venueLabel(): Attribute
    {
        return Attribute::get(fn () => VenueLabel::format($this->venue, $this->venue_unit));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(Pool::class, 'pool_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function homeParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'home_participant_id');
    }

    public function awayParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'away_participant_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(Result::class, 'match_id');
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty();
    }
}
