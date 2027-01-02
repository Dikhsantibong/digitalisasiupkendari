<?php

namespace App\Http\Requests\Admin;

use App\Enums\EvidenceInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EvidenceSettingsRequest extends FormRequest
{
    /**
     * Authorisation is handled by the controller's permission check.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'inputs' => ['required', 'array:'.implode(',', array_column(EvidenceInput::cases(), 'value'))],
            'inputs.*' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inputs.array' => 'Ada isian eviden yang tidak dikenal. Muat ulang halaman lalu coba lagi.',
            'inputs.*.boolean' => 'Pilih Wajib atau Tidak wajib.',
        ];
    }
}
