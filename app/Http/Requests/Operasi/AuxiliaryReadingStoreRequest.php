<?php

namespace App\Http\Requests\Operasi;

use App\Services\Reports\UlReportScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuxiliaryReadingStoreRequest extends FormRequest
{
    /**
     * Authorisation is handled in the controller (permission + unit scope).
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
        $unitIds = UlReportScope::unitIdsForUser($this->user(), (int) $this->integer('unit_id'));

        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'readings' => ['array'],
            'readings.*.auxiliary_source_id' => [
                'required',
                'integer',
                Rule::exists('auxiliary_sources', 'id')->whereIn('unit_id', $unitIds),
            ],
            'readings.*.day' => ['required', 'integer', 'between:1,31'],
            'readings.*.stand_kwh_akhir' => ['nullable', 'numeric', 'min:0'],
            'readings.*.stand_bbm_akhir' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
