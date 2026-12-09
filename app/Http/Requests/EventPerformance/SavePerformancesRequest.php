<?php

namespace App\Http\Requests\EventPerformance;

use App\Models\Event;
use App\Models\EventPerformance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePerformancesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recordPerformances', $this->route('event'));
    }

    public function rules(): array
    {
        $event = $this->route('event');
        // Milliseconds; 24 hours is a generous upper bound for a race. Place
        // counts are encoded as four base-100 digits (at most 99-99-99-99).
        $max = $event instanceof Event && $event->isPlacings()
            ? Event::encodePlacings(99, 99, 99, 99)
            : 86400000;

        return [
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.participant_id' => ['required', 'uuid', 'distinct'],
            'rows.*.value' => ['nullable', 'integer', 'min:0', 'max:'.$max],
            'rows.*.status' => ['required', 'string', Rule::in(EventPerformance::STATUSES)],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
