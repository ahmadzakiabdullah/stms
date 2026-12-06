<?php

namespace App\Http\Requests\Sport;

use App\Support\LeagueRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSportRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (in_array($this->input('is_active'), ['true', 'false'], true)) {
            $this->merge([
                'is_active' => $this->input('is_active') === 'true',
            ]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $sport = $this->route('sport');
        $user = $this->user();

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sports', 'name')
                    ->where('organization_id', $sport?->organization_id ?? $user?->organization_id)
                    ->ignore($sport)
                    ->whereNull('deleted_at'),
            ],
            'name_ms' => ['nullable', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255', 'alpha_dash',
                Rule::unique('sports', 'slug')
                    ->where('organization_id', $sport?->organization_id ?? $user?->organization_id)
                    ->ignore($sport)
                    ->whereNull('deleted_at'),
            ],
            'icon' => ['nullable', 'string', 'max:255'],
            'icon_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'scoring_mode' => ['nullable', 'string', Rule::in(['none', 'individual'])],
            'scoring_profile' => ['nullable', 'array'],
            'scoring_profile.score_unit' => ['nullable', 'string', 'max:50'],
            'scoring_profile.max_score' => ['nullable', 'integer', 'min:0', 'max:999'],
            'scoring_profile.allow_draw' => ['nullable', 'boolean'],
            'scoring_profile.scoring_event_types' => ['nullable', 'array', 'max:10'],
            'scoring_profile.scoring_event_types.*' => ['required', 'string', 'alpha_dash', 'max:50', 'distinct'],
            'scoring_profile.score_step' => ['nullable', 'numeric', Rule::in(LeagueRules::SCORE_STEPS)],
            'scoring_profile.league' => ['nullable', 'array'],
            'scoring_profile.league.win_points' => ['required_with:scoring_profile.league', 'numeric', 'between:-100,100', 'multiple_of:0.5'],
            'scoring_profile.league.draw_points' => ['required_with:scoring_profile.league', 'numeric', 'between:-100,100', 'multiple_of:0.5'],
            'scoring_profile.league.loss_points' => ['required_with:scoring_profile.league', 'numeric', 'between:-100,100', 'multiple_of:0.5'],
            'scoring_profile.league.tiebreakers' => ['nullable', 'array', 'max:'.count(LeagueRules::TIEBREAKERS)],
            'scoring_profile.league.tiebreakers.*' => ['string', 'distinct', Rule::in(LeagueRules::TIEBREAKERS)],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'This sport already exists.',
            'slug.unique' => 'This sport slug already exists.',
        ];
    }
}
