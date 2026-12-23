<?php

namespace App\Http\Requests\ProjectLeader;

use App\Enums\PermissionName;
use App\Support\ProjectLeaderSheets;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The rows of a monthly lembar of the Project Leader. The columns come from
 * {@see ProjectLeaderSheets}; anything else sent along is dropped.
 */
class SheetRequest extends FormRequest
{
    private const MAX_ROWS = 400;

    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo(PermissionName::ProjectLeaderWrite);
    }

    /**
     * @return array<string, array<int, ValidationRule|string|\Stringable>>
     */
    public function rules(): array
    {
        $rules = [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['present', 'array', 'max:'.self::MAX_ROWS],
            'rows.*' => ['array'],
        ];

        foreach ($this->columns() as $column) {
            $rules["rows.*.{$column['key']}"] = match (true) {
                $column['type'] === 'date' => ['nullable', 'date_format:Y-m-d'],
                $column['type'] === 'select' => ['nullable', Rule::in(array_keys($column['options']))],
                $column['type'] === 'check' => ['nullable', 'boolean'],
                $column['key'] === 'target' => ['nullable', 'integer', 'between:0,31'],
                default => ['nullable', 'string', 'max:'.$column['max']],
            };
        }
        $rules['rows.*.'.$this->definition()['required']] = [...$rules['rows.*.'.$this->definition()['required']], 'required'];

        if ($this->sheet() === ProjectLeaderSheets::ADMINISTRASI) {
            $rules['rows.*.bagian'] = ['required', Rule::in(array_keys(ProjectLeaderSheets::BAGIAN))];
        }

        if ($this->sheet() === ProjectLeaderSheets::MEETING) {
            foreach (['rencana', 'realisasi'] as $kind) {
                $rules["rows.*.{$kind}"] = ['nullable', 'array'];
                $rules["rows.*.{$kind}.*"] = ['integer', 'between:1,31'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'unit_id' => 'unit',
            'month' => 'bulan',
            'year' => 'tahun',
            'rows' => 'baris',
            ...collect($this->columns())->mapWithKeys(fn (array $column): array => ["rows.*.{$column['key']}" => $column['label']])->all(),
        ];
    }

    /**
     * The rows as stored: only the columns of the lembar, empty text as null.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $days = Carbon::create($this->integer('year'), $this->integer('month'), 1)->daysInMonth;

        return array_map(function (array $row) use ($days): array {
            $values = [];
            if ($this->sheet() === ProjectLeaderSheets::ADMINISTRASI) {
                $values['bagian'] = $row['bagian'];
            }
            foreach ($this->columns() as $column) {
                $value = $row[$column['key']] ?? null;
                $values[$column['key']] = match (true) {
                    $column['type'] === 'check' => $value ? '1' : null,
                    blank($value) => null,
                    default => trim((string) $value),
                };
            }
            if ($this->sheet() === ProjectLeaderSheets::MEETING) {
                foreach (['rencana', 'realisasi'] as $kind) {
                    $values[$kind] = collect($row[$kind] ?? [])->map(fn (mixed $day): int => (int) $day)
                        ->filter(fn (int $day): bool => $day <= $days)->unique()->sort()->values()->all();
                }
            }

            return $values;
        }, array_values($this->validated('rows')));
    }

    private function sheet(): string
    {
        return (string) $this->route('sheet');
    }

    /**
     * @return array{title: string, heading: string, description: string, required: string, carry: list<string>|null, columns: list<array<string, mixed>>}
     */
    private function definition(): array
    {
        return ProjectLeaderSheets::SHEETS[$this->sheet()];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function columns(): array
    {
        return $this->definition()['columns'];
    }
}
