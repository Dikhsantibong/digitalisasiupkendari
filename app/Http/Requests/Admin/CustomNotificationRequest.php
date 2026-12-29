<?php

namespace App\Http\Requests\Admin;

use App\Models\CustomNotification;
use App\Services\Notifications\CustomNotifications;
use App\Services\Notifications\ReminderSettings;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CustomNotificationRequest extends FormRequest
{
    /** The longest text; a phone shows the beginning of it. */
    public const BODY_LIMIT = 1000;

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
        $repeats = fn (string ...$frequencies): bool => in_array($this->input('frequency'), $frequencies, true);

        return [
            ...self::textRules(),
            'tone' => ['required', Rule::in(CustomNotification::TONES)],
            ...self::audienceRules(),
            'send_bell' => ['required', 'boolean'],
            'send_push' => ['required', 'boolean'],
            'show_panel' => ['required', 'boolean'],
            'panel_closable' => ['required', 'boolean'],
            'panel_hours' => ['required', 'integer', Rule::in(CustomNotification::PANEL_HOURS)],
            'frequency' => ['required', Rule::in(CustomNotification::FREQUENCIES)],
            'times' => [Rule::requiredIf(! $repeats(CustomNotification::MANUAL)), 'array', 'max:12'],
            'times.*' => ['required', 'date_format:H:i', 'distinct'],
            'days' => [Rule::requiredIf($repeats(CustomNotification::WEEKLY)), 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'dates' => [Rule::requiredIf($repeats(CustomNotification::MONTHLY)), 'array'],
            'dates.*' => ['integer', 'between:'.CustomNotification::LAST_DATE.',31'],
            'starts_on' => [Rule::requiredIf($repeats(CustomNotification::ONCE)), 'nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($this->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * The text and its link; also for "Kirim contoh ke saya".
     *
     * @return array<string, list<mixed>>
     */
    public static function textRules(): array
    {
        $known = ReminderSettings::knownCodes(array_keys(CustomNotifications::CODES));

        return [
            'title' => ['bail', 'required', 'string', 'max:'.ReminderSettings::TITLE_LIMIT, $known],
            'body' => ['bail', 'required', 'string', 'max:'.self::BODY_LIMIT, $known],
            'url' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if (self::cleanUrl((string) $value) === null) {
                    $fail('Isi alamat halaman aplikasi ini (misalnya /dashboard) atau alamat yang diawali https://.');
                }
            }],
        ];
    }

    /**
     * Who gets it; also for the preview of the recipients.
     *
     * @return array<string, list<mixed>>
     */
    public static function audienceRules(): array
    {
        $rules = [
            'audience' => ['required', 'array:all,roles,unit_ids,user_ids,except_ids,on_duty'],
            'audience.all' => ['sometimes', 'boolean'],
            'audience.on_duty' => ['sometimes', 'boolean'],
        ];

        foreach (['roles', 'unit_ids', 'user_ids', 'except_ids'] as $part) {
            $rules["audience.{$part}"] = ['sometimes', 'array', 'max:500'];
            $rules["audience.{$part}.*"] = ReminderSettings::memberRule($part);
        }

        return $rules;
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

                if (! $this->boolean('send_bell') && ! $this->boolean('show_panel')) {
                    $validator->errors()->add('channels', 'Pilih paling sedikit satu: panel di aplikasi atau lonceng.');
                }

                $audience = self::cleanAudience($this->input('audience'));

                if (! $audience['all'] && $audience['roles'] === [] && $audience['unit_ids'] === [] && $audience['user_ids'] === []) {
                    $validator->errors()->add('audience', 'Pilih siapa yang menerima.');
                }

                if ($this->boolean('is_active') && $this->isMissed()) {
                    $validator->errors()->add('starts_on', 'Waktu ini sudah lewat, jadi tidak akan terkirim. Pilih waktu yang akan datang.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul harus diisi.',
            'title.max' => 'Judul paling banyak '.ReminderSettings::TITLE_LIMIT.' huruf.',
            'body.required' => 'Isi pesan harus diisi.',
            'body.max' => 'Isi pesan paling banyak '.self::BODY_LIMIT.' huruf.',
            'times.required' => 'Isi paling sedikit satu jam.',
            'times.max' => 'Paling banyak 12 jam pengiriman dalam sehari.',
            'times.*.*' => 'Isi jam yang benar dan berbeda satu sama lain.',
            'days.required' => 'Pilih harinya.',
            'dates.required' => 'Pilih tanggalnya.',
            'starts_on.required' => 'Isi tanggalnya.',
            'starts_on.date_format' => 'Isi tanggal yang benar.',
            'ends_on.date_format' => 'Isi tanggal yang benar.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }

    /**
     * What to store: only the parts of the schedule its frequency uses.
     *
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        $input = $this->validated();
        $frequency = $input['frequency'];
        $times = $input['times'] ?? [];
        $sorted = function (array $numbers): array {
            $numbers = array_values(array_unique(array_map(intval(...), $numbers)));
            sort($numbers);

            return $numbers;
        };
        sort($times);

        return [
            'title' => trim($input['title']),
            'body' => trim(str_replace("\r\n", "\n", $input['body'])),
            'url' => self::cleanUrl((string) ($input['url'] ?? '')) ?: null,
            'tone' => $input['tone'],
            'audience' => self::cleanAudience($input['audience']),
            'send_bell' => $this->boolean('send_bell'),
            // A phone notification opens the bell's copy.
            'send_push' => $this->boolean('send_push') && $this->boolean('send_bell'),
            'show_panel' => $this->boolean('show_panel'),
            'panel_closable' => $this->boolean('panel_closable'),
            'panel_hours' => (int) $input['panel_hours'],
            'frequency' => $frequency,
            'times' => $frequency === CustomNotification::MANUAL ? null : $times,
            'days' => $frequency === CustomNotification::WEEKLY ? $sorted($input['days']) : null,
            'dates' => $frequency === CustomNotification::MONTHLY ? $sorted($input['dates']) : null,
            'starts_on' => $frequency === CustomNotification::MANUAL ? null : ($input['starts_on'] ?? null),
            'ends_on' => in_array($frequency, [CustomNotification::MANUAL, CustomNotification::ONCE], true) ? null : ($input['ends_on'] ?? null),
            'is_active' => $this->boolean('is_active'),
        ];
    }

    /**
     * @param  array<string, mixed>  $audience
     * @return array{all: bool, roles: list<string>, unit_ids: list<int>, user_ids: list<int>, except_ids: list<int>, on_duty: bool}
     */
    public static function cleanAudience(array $audience): array
    {
        $ids = fn (string $part): array => array_values(array_unique(array_map(intval(...), $audience[$part] ?? [])));

        return [
            'all' => filter_var($audience['all'] ?? false, FILTER_VALIDATE_BOOL),
            'roles' => array_values(array_unique($audience['roles'] ?? [])),
            'unit_ids' => $ids('unit_ids'),
            'user_ids' => $ids('user_ids'),
            'except_ids' => $ids('except_ids'),
            'on_duty' => filter_var($audience['on_duty'] ?? false, FILTER_VALIDATE_BOOL),
        ];
    }

    /**
     * A page of this application as a path, another site only over https;
     * '' without a link, null when it is neither.
     */
    public static function cleanUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || (Str::startsWith($url, '/') && ! Str::startsWith($url, ['//', '/\\']))) {
            return $url;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        if (in_array($parts['host'], [parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()], true)) {
            return ($parts['path'] ?? '/').(isset($parts['query']) ? "?{$parts['query']}" : '').(isset($parts['fragment']) ? "#{$parts['fragment']}" : '');
        }

        return $parts['scheme'] === 'https' && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    /** A single one whose last hour has gone by, unless its schedule stays as it was. */
    private function isMissed(): bool
    {
        if ($this->input('frequency') !== CustomNotification::ONCE) {
            return false;
        }

        $times = $this->input('times');
        sort($times);
        $notification = $this->route('notification');

        if ($notification instanceof CustomNotification && $notification->is_active && $notification->frequency === CustomNotification::ONCE
            && $notification->times === $times && $notification->starts_on?->toDateString() === $this->input('starts_on')) {
            return false;
        }

        return Carbon::parse($this->input('starts_on').' '.end($times), PresenceRecorder::TIMEZONE)->isPast();
    }
}
