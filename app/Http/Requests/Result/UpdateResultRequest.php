<?php

namespace App\Http\Requests\Result;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $organizationId = $this->user()?->organization_id;
        $isSuperAdmin = $this->user()?->hasRole('super-admin');
        // Global admin-sport users have no organization; ResultPolicy limits them to their
        // assigned sports and ResultService keeps the winner inside the match's organization.
        $unscoped = $isSuperAdmin || $this->user()?->isGlobalSportAdmin();
        $tenant = fn ($query) => $unscoped ? $query : $query->where('organization_id', $organizationId);

        return [
            // A result always stays on its match: moving it would bypass the
            // sport authorization done against the current match.
            'match_id' => ['sometimes', 'required', 'uuid', function (string $attribute, mixed $value, \Closure $fail) {
                $current = $this->route('result')?->match_id;
                if ($current !== null && $value !== $current) {
                    $fail('The match of an existing result cannot be changed.');
                }
            }],
            'score_home' => ['nullable', 'integer', 'min:0'],
            'score_away' => ['nullable', 'integer', 'min:0'],
            'winner_participant_id' => ['nullable', 'uuid', Rule::exists('participants', 'id')->where($tenant)],
            'notes' => ['nullable', 'string'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
            'scoring_events' => ['sometimes', 'array'],
            'scoring_events.*.participant_id' => ['required_with:scoring_events', 'uuid', Rule::exists('participants', 'id')->where($tenant)],
            'scoring_events.*.squad_member_id' => ['required_with:scoring_events', 'uuid', Rule::exists('squad_members', 'id')->where($tenant)],
            'scoring_events.*.event_type' => ['nullable', 'string', 'alpha_dash', 'max:50'],
            'scoring_events.*.period' => ['nullable', 'integer', 'min:1', 'max:10'],
            'scoring_events.*.minute' => ['nullable', 'integer', 'min:0', 'max:120'],
            'scoring_events.*.second' => ['nullable', 'integer', 'min:0', 'max:59'],
        ];
    }
}
