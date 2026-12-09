<?php

namespace App\Http\Requests\EventPerformance;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The top four of each race of a place-count event (e.g. indoor rowing:
 * 2000m, 1000m and relay finals) or a race-points event (e.g. kayak), with
 * each race's points for a race-points event.
 */
class SaveRaceResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recordPerformances', $this->route('event'));
    }

    public function rules(): array
    {
        return [
            'races' => ['present', 'array', 'max:20'],
            'races.*.name' => ['required', 'string', 'max:60'],
            'races.*.places' => ['required', 'array', 'size:'.Event::PLACINGS_PLACES],
            'races.*.places.*' => ['nullable', 'uuid'],
            // Race-points events: the points for 1st to 4th place, and the race that breaks a tie.
            'races.*.points' => ['nullable', 'array', 'size:'.Event::PLACINGS_PLACES],
            'races.*.points.*' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'races.*.tiebreak' => ['nullable', 'boolean'],
            // The lane draw of the heats: one faculty per lane, lanes 1 to 8.
            'races.*.lanes' => ['nullable', 'array', 'max:'.Event::RACE_LANES],
            'races.*.lanes.*' => ['nullable', 'uuid'],
        ];
    }
}
