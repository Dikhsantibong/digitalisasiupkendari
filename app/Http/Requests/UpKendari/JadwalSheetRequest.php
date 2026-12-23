<?php

namespace App\Http\Requests\UpKendari;

use App\Enums\PermissionName;
use App\Enums\UnitType;
use App\Support\UpKendariJadwal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A yearly jadwal of UP Kendari: its settings and the weeks of every
 * pembangkit. A week that is not in the year, or taken by a full-height
 * kegiatan, cannot hold a rencana / realisasi (it would not be visible).
 */
class JadwalSheetRequest extends FormRequest
{
    private const WEEK = 'regex:/^(1[0-2]|[1-9])-[1-5]$/';

    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo(PermissionName::UpKendariJadwalWrite);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'settings' => ['required', 'array'],
            'settings.five_week_months' => ['present', 'array'],
            'settings.five_week_months.*' => ['integer', 'between:1,12', 'distinct'],
            'settings.red_weeks' => ['nullable', 'array'],
            'settings.red_weeks.*' => ['string', self::WEEK],
            'settings.activities' => ['nullable', 'array', 'max:55'],
            'settings.activities.*.week' => ['required', 'string', self::WEEK, 'distinct'],
            'settings.activities.*.label' => ['required', 'string', 'max:120'],
            'settings.document' => ['nullable', 'array'],
            ...collect(UpKendariJadwal::DOCUMENT_FIELDS)->mapWithKeys(fn (string $field): array => ["settings.document.{$field}" => ['nullable', 'string', 'max:60']])->all(),
            'settings.items' => ['nullable', 'array', 'max:20'],
            'settings.items.*' => ['nullable', 'string', 'max:160'],
            'rows' => ['required', 'array'],
            'rows.*.unit_id' => ['required', 'integer', 'distinct', Rule::exists('units', 'id')->whereNot('type', UnitType::Up->value)],
            'rows.*.lama_perjalanan' => ['nullable', 'string', 'max:20'],
            'rows.*.rencana' => ['present', 'array'],
            'rows.*.rencana.*' => ['string', self::WEEK],
            'rows.*.realisasi' => ['present', 'array'],
            'rows.*.realisasi.*' => ['string', self::WEEK],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'year' => 'tahun',
            'settings.activities.*.week' => 'minggu kegiatan',
            'settings.activities.*.label' => 'nama kegiatan',
            'rows.*.unit_id' => 'unit',
            'rows.*.lama_perjalanan' => 'lama perjalanan',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $weeks = UpKendariJadwal::weekKeys($this->settings()['five_week_months']);
                $activities = array_column($this->settings()['activities'], 'week');
                $planned = collect($this->rows())->flatMap(fn (array $row): array => [...$row['rencana'], ...$row['realisasi']])->unique();

                foreach ([...$planned->all(), ...$activities] as $week) {
                    if (! in_array($week, $weeks, true)) {
                        $validator->errors()->add('settings.five_week_months', UpKendariJadwal::weekLabel($week).' masih terisi, jadi minggu ke-5 bulan itu tidak bisa dihilangkan.');
                    }
                }
                foreach ($planned->intersect($activities) as $week) {
                    $validator->errors()->add('settings.activities', UpKendariJadwal::weekLabel($week).' masih berisi rencana atau realisasi unit, jadi tidak bisa dipakai untuk kegiatan.');
                }
            },
        ];
    }

    /**
     * The settings as stored; what the sheet does not have stays at its default.
     *
     * @return array{five_week_months: list<int>, red_weeks: list<string>, activities: list<array{week: string, label: string}>, document: array<string, string>, items: list<string>}
     */
    public function settings(): array
    {
        $key = (string) $this->route('jadwal');
        $definition = UpKendariJadwal::SHEETS[$key];
        $settings = UpKendariJadwal::defaultSettings($key, $this->integer('year'));

        $settings['five_week_months'] = collect($this->input('settings.five_week_months', []))->map(fn ($month): int => (int) $month)->sort()->values()->all();

        if ($definition['activities']) {
            $settings['red_weeks'] = $this->orderedWeeks((array) $this->input('settings.red_weeks', []), $settings['five_week_months']);
            $settings['activities'] = collect((array) $this->input('settings.activities', []))
                ->map(fn (array $activity): array => ['week' => (string) $activity['week'], 'label' => trim((string) $activity['label'])])
                ->sortBy('week', SORT_NATURAL)->values()->all();
        }
        if ($definition['document_box']) {
            foreach (UpKendariJadwal::DOCUMENT_FIELDS as $field) {
                $settings['document'][$field] = trim((string) $this->input("settings.document.{$field}"));
            }
        }
        if ($definition['items'] !== null) {
            $settings['items'] = collect((array) $this->input('settings.items', []))->map(fn ($item): string => trim((string) $item))->filter()->values()->all();
        }

        return $settings;
    }

    /**
     * @return list<array{unit_id: int, lama_perjalanan: string|null, rencana: list<string>, realisasi: list<string>}>
     */
    public function rows(): array
    {
        $hasTravel = UpKendariJadwal::SHEETS[(string) $this->route('jadwal')]['travel_column'];

        return collect($this->input('rows', []))
            ->map(fn (array $row): array => [
                'unit_id' => (int) $row['unit_id'],
                'lama_perjalanan' => $hasTravel && trim((string) ($row['lama_perjalanan'] ?? '')) !== '' ? trim((string) $row['lama_perjalanan']) : null,
                'rencana' => $this->orderedWeeks($row['rencana'] ?? []),
                'realisasi' => $this->orderedWeeks($row['realisasi'] ?? []),
            ])
            ->values()->all();
    }

    /**
     * @param  array<int, string>  $weeks
     * @param  list<int>|null  $fiveWeekMonths  keeps only the weeks that exist
     * @return list<string>
     */
    private function orderedWeeks(array $weeks, ?array $fiveWeekMonths = null): array
    {
        return array_values(array_intersect(UpKendariJadwal::weekKeys($fiveWeekMonths ?? range(1, 12)), $weeks));
    }
}
