<?php

namespace App\Http\Requests\EventPerformance;

use Illuminate\Foundation\Http\FormRequest;

class UnapprovePerformancesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approvePerformances', $this->route('event'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
