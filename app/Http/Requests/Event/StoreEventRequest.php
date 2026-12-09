<?php

namespace App\Http\Requests\Event;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (empty($this->organization_id)) {
            $this->merge([
                'organization_id' => $this->user()->organization_id,
            ]);
        }

        if (is_array($this->venues)) {
            $this->merge([
                'venues' => array_values(array_filter(array_map('trim', $this->venues), fn ($venue) => $venue !== '')),
            ]);
        }

        if (is_array($this->venue_units)) {
            $this->merge([
                'venue_units' => array_values(array_filter(
                    array_map(fn ($unit) => is_string($unit) ? trim($unit) : $unit, $this->venue_units),
                    fn ($unit) => $unit !== '' && $unit !== null,
                )),
            ]);
        }

        if ($this->has('match_duration_minutes') && $this->match_duration_minutes === '') {
            $this->merge(['match_duration_minutes' => null]);
        }
    }

    public function rules(): array
    {
        $user = $this->user();
        $isSuper = $user && $user->hasRole('super-admin');
        $organizationRule = $isSuper ? Rule::exists('organizations', 'id') : Rule::in([$user?->organization_id]);

        return [
            'organization_id' => ['required', 'uuid', $organizationRule],
            'tournament_id' => [
                'required',
                'uuid',
                Rule::exists('tournaments', 'id')->where('organization_id', $this->input('organization_id')),
            ],
            'sport_id' => [
                'required',
                'uuid',
                Rule::exists('sports', 'id')->where('organization_id', $this->input('organization_id')),
            ],
            'sport_category_id' => [
                'required',
                'uuid',
                Rule::exists('sport_categories', 'id')->where('organization_id', $this->input('organization_id')),
                Rule::unique('events', 'sport_category_id')
                    ->where('tournament_id', $this->tournament_id)
                    ->where('sport_id', $this->sport_id)
                    ->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:255'],
            'name_ms' => ['nullable', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('events', 'slug')->where('organization_id', $this->input('organization_id'))->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'venues' => ['nullable', 'array', 'max:20'],
            'venues.*' => ['required', 'string', 'max:255', 'distinct'],
            'venue_units' => ['nullable', 'array', 'max:50'],
            'venue_units.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'match_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['boolean'],
            'format' => ['nullable', 'string', 'in:league,group_knockout,knockout,timed,seeded_knockout,scored,placings,race_points'],
            'performance_order' => ['nullable', 'string', 'in:asc,desc'],
            'pool_size' => ['nullable', 'integer', 'min:2', 'max:32'],
            'qualifiers_per_pool' => ['nullable', 'integer', 'min:1', 'max:16', 'lte:pool_size'],
        ];
    }
}
