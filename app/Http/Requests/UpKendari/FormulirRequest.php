<?php

namespace App\Http\Requests\UpKendari;

use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Enums\UnitType;
use App\Models\UpKendariFormulirRecord;
use App\Services\EvidenceSettings;
use App\Support\UpKendariFormulir;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One measurement formulir of UP Kendari, new or changed. Only the cells of
 * its definition are kept; anything else sent along is dropped.
 */
class FormulirRequest extends FormRequest
{
    public const MAX_PHOTOS = 6;

    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo(PermissionName::UpKendariFormulirWrite);
    }

    /**
     * @return array<string, array<int, ValidationRule|string|\Stringable>>
     */
    public function rules(): array
    {
        return [
            'site_unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where(fn ($query) => $query->where('type', '!=', UnitType::Up->value))],
            'measured_at' => ['required', 'date_format:Y-m-d'],
            'engine' => ['nullable', 'string', 'max:150'],
            'nomor_seri' => ['nullable', 'string', 'max:100'],
            'titik_ambil_data' => ['nullable', 'string', 'max:150'],
            'merk_tipe_oli' => ['nullable', 'string', 'max:150'],
            'values' => ['required', 'array'],
            'values.*' => ['array'],
            'values.*.*' => ['nullable', 'string', 'max:60'],
            'analisa' => ['nullable', 'string', 'max:3000'],
            'rekomendasi' => ['nullable', 'string', 'max:3000'],
            'keterangan' => ['nullable', 'string', 'max:3000'],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['string', 'max:255'],
            'new_photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'new_photos.*' => ['image', 'max:5120'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $photos = count($this->keptPhotos()) + count($this->file('new_photos') ?? []);
                if ($validator->errors()->isEmpty() && $photos > self::MAX_PHOTOS) {
                    $validator->errors()->add('new_photos', 'Dokumentasi ukur paling banyak '.self::MAX_PHOTOS.' foto.');
                }

                // At least one photo while it is wajib (user, 2026-12-28 & 2027-01-02); a formulir saved without one before stays savable.
                $record = $this->route('record');
                $savedWithout = $record instanceof UpKendariFormulirRecord && ($record->photos ?? []) === [];
                if ($validator->errors()->isEmpty() && $photos === 0 && ! $savedWithout
                    && app(EvidenceSettings::class)->required(EvidenceInput::UpKendariDokumentasiUkur)) {
                    $validator->errors()->add('new_photos', 'Foto dokumentasi ukur wajib diunggah.');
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
            'site_unit_id' => 'unit/pembangkit',
            'measured_at' => 'tanggal pelaksanaan',
            'engine' => 'engine/equipment',
            'nomor_seri' => 'nomor seri',
            'titik_ambil_data' => 'titik ambil data',
            'merk_tipe_oli' => 'merk & type oli',
            'values.*.*' => 'isian tabel',
            'photos' => 'dokumentasi ukur',
            'new_photos' => 'dokumentasi ukur',
            'new_photos.*' => 'foto dokumentasi',
        ];
    }

    /**
     * The columns of the record, without the photos.
     *
     * @return array<string, mixed>
     */
    public function record(): array
    {
        $formulir = (string) $this->route('formulir');
        $identity = UpKendariFormulir::FORMS[$formulir]['identity'];

        return [
            ...$this->safe()->only(['site_unit_id', 'measured_at', 'engine', 'analisa', 'rekomendasi', 'keterangan']),
            ...collect(array_keys(UpKendariFormulir::IDENTITY_LABELS))
                ->mapWithKeys(fn (string $field): array => [$field => in_array($field, $identity, true) ? $this->validated($field) : null])
                ->all(),
            'values' => UpKendariFormulir::values($formulir, $this->validated('values')),
        ];
    }

    /**
     * Only photos this record already has may be kept.
     *
     * @return list<string>
     */
    public function keptPhotos(): array
    {
        $record = $this->route('record');
        $saved = $record instanceof UpKendariFormulirRecord ? ($record->photos ?? []) : [];

        return array_values(array_intersect($saved, (array) $this->input('photos', [])));
    }
}
