<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Certificate design and wording for one session: one template for every sport.
 */
class CertificateTemplate extends Model
{
    use BelongsToOrganization, HasUuids, LogsActivity;

    protected $fillable = [
        'organization_id',
        'session_id',
        'serial_prefix',
        'achievement_ranks',
        'background_path',
        'signatory_name',
        'signatory_title',
        'signature_path',
        'public_lookup_enabled',
        'last_sequence',
    ];

    protected function casts(): array
    {
        return [
            'achievement_ranks' => 'array',
            'public_lookup_enabled' => 'boolean',
            'last_sequence' => 'integer',
        ];
    }

    public function session()
    {
        return $this->belongsTo(Session::class);
    }

    /** @return list<int> */
    public function achievementRanks(): array
    {
        return array_values(array_map('intval', $this->achievement_ranks ?? []));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['serial_prefix', 'achievement_ranks', 'background_path', 'signatory_name', 'signatory_title', 'signature_path', 'public_lookup_enabled'])
            ->logOnlyDirty();
    }
}
