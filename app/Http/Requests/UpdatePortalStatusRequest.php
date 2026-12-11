<?php

namespace App\Http\Requests;

use App\Services\PortalStatusService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePortalStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update-settings') ?? false;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::in(PortalStatusService::MODES)],
            'message_ms' => ['nullable', 'string', 'max:500'],
            'message_en' => ['nullable', 'string', 'max:500'],
            'reopen_at' => ['nullable', 'date'],
        ];
    }
}
