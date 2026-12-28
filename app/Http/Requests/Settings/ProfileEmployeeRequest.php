<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Admin\EmployeeRequest;
use App\Services\Notifications\ProfileReminders;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * The own data of a pegawai on the profile page, with the rules of the employee
 * form. Nama, NIP, jabatan, unit, regu and keterangan stay with who manages
 * Master Pegawai. Every field may be left for later: the panel asks for the rest.
 */
class ProfileEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('id_card_number')) {
            $this->merge(['id_card_number' => EmployeeRequest::plainNumber((string) $this->input('id_card_number'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Arr::except(EmployeeRequest::personalRules(), 'notes'),
            'not_owned_data' => ['nullable', 'array'],
            'not_owned_data.*' => ['string', 'distinct', Rule::in(ProfileReminders::MAY_BE_ABSENT)],
            ...EmployeeRequest::certificateRules($this->user()->employee?->getKey()),
        ];
    }

    /**
     * The columns to save; a number the pegawai does not have is emptied.
     *
     * @return array<string, mixed>
     */
    public function employeeAttributes(): array
    {
        $absent = array_values($this->validated('not_owned_data') ?? []);

        return [
            ...Arr::except($this->validated(), ['sync_certificates', 'certificates']),
            ...array_fill_keys($absent, null),
            'not_owned_data' => $absent === [] ? null : $absent,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...EmployeeRequest::personalAttributes(), ...EmployeeRequest::certificateAttributes()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...EmployeeRequest::personalMessages(), ...EmployeeRequest::certificateMessages()];
    }
}
