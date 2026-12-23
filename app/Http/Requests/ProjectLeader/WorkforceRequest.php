<?php

namespace App\Http\Requests\ProjectLeader;

use App\Enums\PermissionName;
use App\Http\Requests\Admin\EmployeeRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Data Tenaga Kerja of the Project Leader: the kontrak & data pribadi columns
 * of Master Pegawai, with the rules of the employee form.
 */
class WorkforceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo(PermissionName::ProjectLeaderWrite);
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows');

        if (is_array($rows)) {
            $this->merge(['rows' => array_map(
                fn (mixed $row): mixed => is_array($row) && is_string($row['id_card_number'] ?? null)
                    ? [...$row, 'id_card_number' => EmployeeRequest::plainNumber($row['id_card_number']) ?: null]
                    : $row,
                $rows,
            )]);
        }
    }

    /**
     * @return array<string, array<int, ValidationRule|string|\Stringable>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'rows' => ['required', 'array', 'max:300'],
            'rows.*' => ['array'],
            'rows.*.id' => ['required', 'integer', 'distinct'],
            ...self::perRow(EmployeeRequest::personalRules()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['unit_id' => 'unit', 'rows' => 'data tenaga kerja', 'rows.*.id' => 'pegawai', ...self::perRow(EmployeeRequest::personalAttributes())];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::perRow(EmployeeRequest::personalMessages());
    }

    /**
     * Employee id => the columns sent for that employee; a column not sent stays as it is.
     *
     * @return array<int, array<string, mixed>>
     */
    public function changes(): array
    {
        return collect($this->validated('rows'))
            ->mapWithKeys(fn (array $row): array => [(int) $row['id'] => collect($row)->except('id')->all()])
            ->all();
    }

    /**
     * @template T
     *
     * @param  array<string, T>  $items
     * @return array<string, T>
     */
    private static function perRow(array $items): array
    {
        return collect($items)->mapWithKeys(fn (mixed $item, string $key): array => ["rows.*.{$key}" => $item])->all();
    }
}
