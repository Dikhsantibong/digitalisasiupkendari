<?php

namespace App\Http\Requests\UpKendari;

use App\Enums\PermissionName;
use App\Models\UpKendariProjectRecord;
use App\Support\UpKendariProject;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One record of an Input Project of UP Kendari, new or changed. Only the
 * fields of its definition are kept; anything else sent along is dropped.
 */
class ProjectRequest extends FormRequest
{
    public const MAX_FILES = 6;

    private const MAX_KILOBYTES = 10240;

    /** The largest file, never above what this server takes. */
    public static function maxKilobytes(): int
    {
        return (int) min(self::MAX_KILOBYTES, floor(UploadedFile::getMaxFilesize() / 1024));
    }

    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo(PermissionName::UpKendariProjectWrite);
    }

    /**
     * @return array<string, array<int, ValidationRule|string|\Stringable>>
     */
    public function rules(): array
    {
        $definition = $this->definition();
        $rules = ['data' => ['required', 'array']];

        foreach ($definition['fields'] as $field) {
            $rules["data.{$field['key']}"] = [
                ($field['required'] ?? false) ? 'required' : 'nullable',
                ...match ($field['type']) {
                    'date' => ['date_format:Y-m-d'],
                    'textarea' => ['string', 'max:2000'],
                    default => ['string', 'max:'.($field['max'] ?? 200)],
                },
                ...is_array($field['options'] ?? null) ? [Rule::in($field['options'])] : [],
            ];
        }

        if ($definition['specs']) {
            $rules['specs'] = ['nullable', 'array'];
            $rules['specs.judul'] = ['nullable', 'string', 'max:200'];
            $rules['specs.items'] = ['nullable', 'array', 'max:30'];
            $rules['specs.items.*.label'] = ['nullable', 'string', 'max:100'];
            $rules['specs.items.*.isi'] = ['nullable', 'string', 'max:2000'];
        }

        if ($definition['files'] !== null) {
            $rules['files'] = ['nullable', 'array', 'max:'.self::MAX_FILES];
            $rules['files.*'] = ['string', 'max:255'];
            $rules['new_files'] = ['nullable', 'array', 'max:'.self::MAX_FILES];
            $rules['new_files.*'] = ['file', 'mimes:jpg,jpeg,png,webp'.($definition['files']['pdf'] ? ',pdf' : ''), 'max:'.self::maxKilobytes()];
        }

        return $rules;
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && count($this->keptFiles()) + count($this->newFiles()) > self::MAX_FILES) {
                    $validator->errors()->add('new_files', 'Berkas paling banyak '.self::MAX_FILES.' untuk satu data.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...collect($this->definition()['fields'])->mapWithKeys(fn (array $field): array => ["data.{$field['key']}" => mb_strtolower($field['label'])])->all(),
            'specs.judul' => 'judul spesifikasi',
            'specs.items' => 'spesifikasi',
            'specs.items.*.label' => 'nama spesifikasi',
            'specs.items.*.isi' => 'isi spesifikasi',
            'files' => 'berkas',
            'new_files' => 'berkas',
            'new_files.*' => 'berkas',
        ];
    }

    /**
     * The columns of the record, without the files.
     *
     * @return array{data: array<string, string>, specs: array<string, mixed>|null, dated_at: string|null}
     */
    public function record(): array
    {
        $definition = $this->definition();
        $data = UpKendariProject::data((string) $this->route('input'), $this->validated('data'));

        return [
            'data' => $data,
            'specs' => $definition['specs'] ? UpKendariProject::specs($this->validated('specs')) : null,
            'dated_at' => $definition['date_field'] === null ? null : ($data[$definition['date_field']] ?: null),
        ];
    }

    /**
     * Only files this record already has may be kept.
     *
     * @return list<array{path: string, name: string}>
     */
    public function keptFiles(): array
    {
        $record = $this->route('record');
        $saved = $record instanceof UpKendariProjectRecord ? ($record->files ?? []) : [];
        $kept = (array) $this->input('files', []);

        return array_values(array_filter($saved, fn (array $file): bool => in_array($file['path'], $kept, true)));
    }

    /**
     * @return list<UploadedFile>
     */
    public function newFiles(): array
    {
        return $this->definition()['files'] === null ? [] : array_values((array) $this->file('new_files', []));
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        return UpKendariProject::INPUTS[(string) $this->route('input')];
    }
}
