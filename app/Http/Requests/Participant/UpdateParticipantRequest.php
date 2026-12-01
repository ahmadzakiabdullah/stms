<?php

namespace App\Http\Requests\Participant;

use App\Models\Participant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class UpdateParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $participant = $this->route('participant');

        foreach (['is_active', 'remove_logo', 'remove_inverse_logo'] as $field) {
            if (in_array($this->input($field), ['true', 'false'], true)) {
                $this->merge([
                    $field => $this->input($field) === 'true',
                ]);
            }
        }

        if (empty($this->organization_id)) {
            $this->merge([
                'organization_id' => $participant?->organization_id ?? $this->user()->organization_id,
            ]);
        }
    }

    public function rules(): array
    {
        $user = $this->user();
        $participant = $this->route('participant');
        $organizationId = $participant?->organization_id ?? $user?->organization_id;

        return [
            'organization_id' => ['required', 'uuid', Rule::in([$organizationId])],
            'session_id' => [
                'nullable',
                'uuid',
                Rule::exists('event_sessions', 'id')->where('organization_id', $organizationId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'name_ms' => ['nullable', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('participants', 'slug')
                    ->where('organization_id', $organizationId)
                    ->ignore($participant?->id)
                    ->whereNull('deleted_at'),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'participant_type' => ['nullable', 'in:individual,team'],
            'team_name' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:registered,confirmed,withdrawn,disqualified'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', File::image(allowSvg: true)->max('2mb')],
            'inverse_logo' => ['nullable', File::image(allowSvg: true)->max('2mb')],
            'logo_path_existing' => $this->existingLogoRules($organizationId),
            'inverse_logo_path_existing' => $this->existingLogoRules($organizationId),
            'remove_logo' => ['boolean'],
            'remove_inverse_logo' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * An existing logo may only be reused when it is a plain logos/ file that
     * a participant of the same organization already references. Anything
     * else could point the later cleanup at an arbitrary public-disk file.
     *
     * @return array<int, mixed>
     */
    private function existingLogoRules(?string $organizationId): array
    {
        return [
            'nullable',
            'string',
            'max:255',
            'not_regex:/\.\.|\\\\/',
            'regex:/^logos\/[A-Za-z0-9_\-\/]+\.(png|jpe?g|webp|gif|svg)$/i',
            function (string $attribute, mixed $value, Closure $fail) use ($organizationId): void {
                if (! is_string($value) || $value === '' || $organizationId === null) {
                    $fail('The selected logo is invalid.');

                    return;
                }

                $referenced = Participant::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->where('organization_id', $organizationId)
                    ->where(fn ($query) => $query->where('logo_path', $value)->orWhere('inverse_logo_path', $value))
                    ->exists();

                if (! $referenced) {
                    $fail('The selected logo is invalid.');
                }
            },
        ];
    }
}
