<?php

namespace App\Http\Requests\EventPerformance;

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
        return [
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.participant_id' => ['required', 'uuid', 'distinct'],
            // Milliseconds; 24 hours is a generous upper bound for a race.
            'rows.*.value' => ['nullable', 'integer', 'min:0', 'max:86400000'],
            'rows.*.status' => ['required', 'string', Rule::in(EventPerformance::STATUSES)],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
