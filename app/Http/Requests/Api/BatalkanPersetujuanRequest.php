<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class BatalkanPersetujuanRequest extends FormRequest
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
            'alasan' => ['required', 'string', 'max:1000'],
        ];
    }
}
