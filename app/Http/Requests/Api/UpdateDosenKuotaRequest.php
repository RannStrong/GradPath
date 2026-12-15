<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDosenKuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isKaprodi() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kuota' => ['required', 'integer', 'min:1'],
        ];
    }
}
