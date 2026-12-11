<?php

namespace App\Http\Requests\Certificate;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCertificateTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-certificate-template') ?? false;
    }

    public function rules(): array
    {
        $organizationId = $this->user()?->organization_id;

        return [
            'session_id' => [
                'required',
                'uuid',
                Rule::exists('event_sessions', 'id')->when($organizationId, fn ($rule) => $rule->where('organization_id', $organizationId)),
            ],
            'serial_prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'achievement_ranks' => ['present', 'array'],
            'achievement_ranks.*' => ['integer', Rule::in(array_keys(config('certificates.rank_labels', [])))],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_title' => ['nullable', 'string', 'max:255'],
            'public_lookup_enabled' => ['required', 'boolean'],
            // PNG or JPEG only: dompdf draws both reliably, and SVG is never accepted.
            'background' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:5120'],
            'signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
            'remove_background' => ['sometimes', 'boolean'],
            'remove_signature' => ['sometimes', 'boolean'],
        ];
    }
}
