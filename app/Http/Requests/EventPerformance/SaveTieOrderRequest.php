<?php

namespace App\Http\Requests\EventPerformance;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The organisers' decision on teams still level after every tie-break:
 * participant ids, best first. Deciding a placing is an official call, so
 * it takes the right to approve the results.
 */
class SaveTieOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approvePerformances', $this->route('event'));
    }

    public function rules(): array
    {
        return [
            'tie_order' => ['present', 'array', 'max:50'],
            'tie_order.*' => ['required', 'uuid'],
        ];
    }
}
