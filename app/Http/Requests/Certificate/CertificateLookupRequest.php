<?php

namespace App\Http\Requests\Certificate;

use Illuminate\Foundation\Http\FormRequest;

class CertificateLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'matrix_no' => ['required', 'string', 'max:20'],
            'identification_no' => ['required', 'string', 'max:20'],
        ];
    }
}
