<?php

namespace App\Http\Requests\Api;

use App\Models\Pengajuan;
use Illuminate\Foundation\Http\FormRequest;

class AjukanPengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Pengajuan::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dosen_id' => ['required', 'integer', 'exists:dosens,id'],
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['required', 'string'],
        ];
    }
}
