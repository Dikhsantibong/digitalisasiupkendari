<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Models\ReminderSetting;
use App\Models\User;
use App\Notifications\ReminderNotification;
use Closure;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * What the Super Admin set on every built-in notification (user, 2026-12-29:
 * "penjadwalan notifikasi bisa di atur", "dari narasinya, akan dikirim ke user
 * siapa"), on Administrasi → Pengaturan Notifikasi: the switch, the times, the
 * channels, the texts and the recipients. {@see NotificationCatalog} is the only
 * list of them: the page, the validation, the panels (pendingFor), the pushes
 * (run) and the events ({@see EventNotifier}) all read it. Only what differs
 * from the built-in value is stored.
 *
 * The rules themselves are not settings: when the absen opens and closes, when
 * a logsheet hour locks. The limits below keep a reminder inside them.
 */
#[Scoped]
class ReminderSettings
{
    /** The hours of the once-a-day reminders; not a reminder itself, so it has no switch. */
    public const GENERAL = 'umum';

    public const CHECK_IN = 'absen_masuk';

    public const CHECK_OUT = 'absen_pulang';

    public const TOMORROW = 'shift_besok';

    public const LOGSHEET = 'logsheet';

    public const MUTASI = 'mutasi';

    public const DIGEST = 'ringkasan_jadwal';

    public const DUTY = 'jadwal_tugas';

    public const COORDINATOR = 'jadwal_koordinator';

    public const FLM = 'flm';

    public const REPORT = 'laporan';

    public const PROFILE = 'profil';

    /** The longest title and text the Super Admin may write; a filled-in text is cut there too. */
    public const TITLE_LIMIT = 150;

    public const BODY_LIMIT = 500;

    public const CHANNELS = ['panel', 'bell', 'push'];

    /** Nobody left out, nobody added: whoever the notification is built for. */
    private const AUDIENCE = ['roles' => [], 'unit_ids' => [], 'except_ids' => [], 'copy_roles' => [], 'copy_user_ids' => []];

    /** @var array<string, array{active: bool, values: array<string, mixed>, texts: array<string, mixed>, channels: array<string, mixed>, audience: array<string, mixed>}>|null */
    private ?array $stored = null;

    public function __construct(private readonly NotificationRecipients $recipients) {}

    /** Whether the notification may appear at all: its panel and its push. */
    public function active(string $notification): bool
    {
        return $notification === self::GENERAL || ($this->stored()[$notification]['active'] ?? true);
    }

    public function number(string $notification, string $field): int
    {
        return (int) $this->value($notification, $field);
    }

    /** HH:MM (WITA): compares as text with a clock formatted "H:i". */
    public function time(string $notification, string $field): string
    {
        return (string) $this->value($notification, $field);
    }

    /** Whether it goes out through this channel (panel, bell, push). A phone notification opens the bell's copy, so it needs the bell. */
    public function through(string $notification, string $channel): bool
    {
        return $this->active($notification) && $this->channel($notification, $channel)
            && ($channel !== 'push' || $this->channel($notification, 'bell'));
    }

    /** Whether the account may see the panel of this notification. */
    public function shows(string $notification, User $user): bool
    {
        return $this->through($notification, 'panel') && $this->reaches($notification, $user, null);
    }

    /**
     * Whether the account passes the filter on the recipients. The unit is the
     * one the notification is about; without it, the units of the account.
     */
    public function reaches(string $notification, User $user, ?int $unitId): bool
    {
        $audience = $this->audience($notification);

        return ! in_array($user->id, $audience['except_ids'], true)
            && ($audience['roles'] === [] || $this->recipients->holdsRole($user, $audience['roles']))
            && ($unitId === null
                ? $audience['unit_ids'] === [] || $this->recipients->worksAt($user, $audience['unit_ids'])
                : $this->coversUnit($notification, $unitId));
    }

    /**
     * Who also receives it (tembusan), besides the people it is built for.
     *
     * @return Collection<int, User>
     */
    public function copies(string $notification, ?int $unitId): Collection
    {
        $audience = $this->audience($notification);

        return $unitId !== null && ! $this->coversUnit($notification, $unitId)
            ? collect()
            : $this->recipients->copies($audience['copy_roles'], $audience['copy_user_ids'], $audience['except_ids'], $unitId);
    }

    /**
     * A text of the notification with its codes filled in; {nama} stays when it
     * is not given, the sender knows the recipient.
     *
     * @param  array<string, string|int|float|null>  $values
     * @return array{title: string, body: string}
     */
    public function text(string $notification, string $message, array $values): array
    {
        $builtIn = NotificationCatalog::message($notification, $message);
        $own = $this->ownText($notification, $message);
        $body = NotificationText::render($own['body'] ?? $builtIn['body'] ?? '', $values);
        $limit = isset($own['body']) ? self::BODY_LIMIT : ($builtIn['limit'] ?? null);

        return [
            'title' => Str::limit(NotificationText::render($own['title'] ?? $builtIn['title'], $values), 250),
            'body' => $limit === null ? $body : Str::limit($body, $limit),
        ];
    }

    /**
     * The notification for the bell and the phone, ready for {@see ReminderSender}.
     *
     * @param  array<string, string|int|float|null>  $values
     */
    public function compose(string $notification, string $message, array $values, NotificationCategory $category, string $module, ?string $url, string $key, ?int $unitId): ReminderNotification
    {
        ['title' => $title, 'body' => $body] = $this->text($notification, $message, $values);

        return new ReminderNotification($category, $module, $title, $body, $url, $key,
            setting: $notification,
            unitId: $unitId,
            personal: NotificationCatalog::message($notification, $message)['personal'] ?? true,
        );
    }

    /**
     * The reminders as the page shows them, in the groups of the catalog.
     *
     * @return list<array{label: string, reminders: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        return $this->present(NotificationCatalog::reminders());
    }

    /**
     * The same for the notifications of something that was just saved.
     *
     * @return list<array{label: string, reminders: list<array<string, mixed>>}>
     */
    public function eventGroups(): array
    {
        return $this->present(NotificationCatalog::events());
    }

    /**
     * Rules of reminders.{notification}: active, values, channels, texts and
     * audience. What the request leaves out stays as it is.
     *
     * @param  list<string>  $notifications  the ones in the request
     * @return array<string, list<mixed>>
     */
    public static function rules(array $notifications): array
    {
        $catalog = NotificationCatalog::all();
        $rules = ['reminders' => ['required', 'array:'.implode(',', array_keys($catalog))]];

        foreach (array_intersect_key($catalog, array_flip($notifications)) as $key => $notification) {
            $rules["reminders.{$key}.active"] = ['sometimes', 'required', 'boolean'];

            foreach ($notification['fields'] as $field => $definition) {
                $rules["reminders.{$key}.values.{$field}"] = is_string($definition['default'])
                    ? ['bail', 'sometimes', 'required', 'date_format:H:i', "after_or_equal:{$definition['min']}", "before_or_equal:{$definition['max']}"]
                    : ['bail', 'sometimes', 'required', 'integer', "between:{$definition['min']},{$definition['max']}"];
            }

            foreach (self::CHANNELS as $channel) {
                $rules["reminders.{$key}.channels.{$channel}"] = ['sometimes', 'required', 'boolean'];
            }

            foreach ($notification['messages'] ?? [] as $message => $definition) {
                $known = self::knownCodes(array_keys(NotificationCatalog::codes($key)));
                $rules["reminders.{$key}.texts.{$message}.title"] = ['bail', 'sometimes', 'required', 'string', 'max:'.self::TITLE_LIMIT, $known];

                if (isset($definition['body'])) {
                    $rules["reminders.{$key}.texts.{$message}.body"] = ['bail', 'sometimes', 'required', 'string', 'max:'.self::BODY_LIMIT, $known];
                }
            }

            foreach (array_keys(self::AUDIENCE) as $part) {
                $rules["reminders.{$key}.audience.{$part}"] = ['sometimes', 'array', 'max:500'];
                $rules["reminders.{$key}.audience.{$part}.*"] = self::memberRule($part);
            }
        }

        return $rules;
    }

    /**
     * What one entry of a list of recipients must be; also used by the form of
     * the Super Admin's own notifications.
     *
     * @return list<mixed>
     */
    public static function memberRule(string $part): array
    {
        return match ($part) {
            'roles', 'copy_roles' => ['string', Rule::exists('roles', 'name')],
            'unit_ids' => ['integer', Rule::exists('units', 'id')->where('is_active', true)],
            default => ['integer', Rule::exists('users', 'id')],
        };
    }

    /**
     * Refuses a code the text does not know: it would reach the phones as typed.
     *
     * @param  list<string>  $codes
     */
    public static function knownCodes(array $codes): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($codes): void {
            $unknown = array_diff(NotificationText::codes((string) $value), $codes);

            if ($unknown !== []) {
                $fail('Kode '.implode(', ', array_map(fn (string $code): string => "{{$code}}", $unknown)).' tidak dikenal di teks ini.');
            }
        };
    }

    /**
     * What is wrong with a field, in the words of the page.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $messages = [
            'reminders.*.texts.*.title.required' => 'Judul harus diisi.',
            'reminders.*.texts.*.title.max' => 'Judul paling banyak '.self::TITLE_LIMIT.' huruf.',
            'reminders.*.texts.*.body.required' => 'Isi pesan harus diisi.',
            'reminders.*.texts.*.body.max' => 'Isi pesan paling banyak '.self::BODY_LIMIT.' huruf.',
        ];

        foreach (NotificationCatalog::all() as $key => $notification) {
            foreach ($notification['fields'] as $field => $definition) {
                $messages["reminders.{$key}.values.{$field}.*"] = is_string($definition['default'])
                    ? "Isi pukul {$definition['min']} sampai {$definition['max']}."
                    : "Isi {$definition['min']} sampai {$definition['max']} {$definition['unit']}.";
            }
        }

        return $messages;
    }

    /**
     * Stores the validated form; a notification back at its built-in values loses its row.
     *
     * @param  array<string, array{active?: bool, values?: array<string, int|string>, channels?: array<string, bool>, texts?: array<string, array{title?: string, body?: string}>, audience?: array<string, list<int|string>>}>  $input
     * @return list<string> what changed, for the log ("Logsheet per jam: dinonaktifkan")
     */
    public function save(array $input, User $by): array
    {
        $changes = [];

        DB::transaction(function () use ($input, $by, &$changes): void {
            foreach (array_intersect_key(NotificationCatalog::all(), $input) as $key => $notification) {
                $active = $key === self::GENERAL || (bool) ($input[$key]['active'] ?? $this->active($key));
                [$values, $said] = $this->newValues($key, $input[$key]['values'] ?? []);
                [$channels, $saidChannels] = $this->newChannels($key, $input[$key]['channels'] ?? []);
                [$texts, $saidTexts] = $this->newTexts($key, $input[$key]['texts'] ?? []);
                [$audience, $saidAudience] = $this->newAudience($key, $input[$key]['audience'] ?? []);
                $said = [
                    ...($active === $this->active($key) ? [] : [$active ? 'diaktifkan' : 'dinonaktifkan']),
                    ...$said, ...$saidChannels, ...$saidTexts, ...$saidAudience,
                ];

                if ($said === []) {
                    continue;
                }

                $changes[] = "{$notification['label']}: ".implode(', ', $said);

                if ($active && $values === [] && $channels === [] && $texts === [] && $audience === []) {
                    ReminderSetting::query()->where('reminder', $key)->delete();
                } else {
                    ReminderSetting::query()->updateOrCreate(['reminder' => $key], [
                        'is_active' => $active,
                        'values' => $values ?: null,
                        'texts' => $texts ?: null,
                        'channels' => $channels ?: null,
                        'audience' => $audience ?: null,
                        'updated_by' => $by->id,
                    ]);
                }
            }
        });

        $this->stored = null;

        return $changes;
    }

    /**
     * @param  array<string, int|string>  $input
     * @return array{0: array<string, int|string>, 1: list<string>} what to store, and what changed in words
     */
    private function newValues(string $notification, array $input): array
    {
        $store = $said = [];

        foreach (NotificationCatalog::all()[$notification]['fields'] as $field => $definition) {
            $old = $this->value($notification, $field);
            $new = $input[$field] ?? $old;
            $new = is_int($definition['default']) ? (int) $new : (string) $new;

            if ($new !== $definition['default']) {
                $store[$field] = $new;
            }

            if ($new !== $old) {
                $said[] = mb_strtolower($definition['label'])." {$old} → {$new} {$definition['unit']}";
            }
        }

        return [$store, $said];
    }

    /**
     * @param  array<string, bool>  $input
     * @return array{0: array<string, bool>, 1: list<string>}
     */
    private function newChannels(string $notification, array $input): array
    {
        $store = $said = [];

        foreach (['panel' => 'panel', 'bell' => 'lonceng', 'push' => 'notifikasi HP'] as $channel => $label) {
            if (! $this->offers($notification, $channel)) {
                continue;
            }

            $old = $this->channel($notification, $channel);
            $new = (bool) ($input[$channel] ?? $old);

            if (! $new) {
                $store[$channel] = false;
            }

            if ($new !== $old) {
                $said[] = "{$label} ".($new ? 'dinyalakan' : 'dimatikan');
            }
        }

        return [$store, $said];
    }

    /**
     * @param  array<string, array{title?: string, body?: string}>  $input
     * @return array{0: array<string, array{title?: string, body?: string}>, 1: list<string>}
     */
    private function newTexts(string $notification, array $input): array
    {
        $store = $said = [];

        foreach (NotificationCatalog::all()[$notification]['messages'] ?? [] as $message => $builtIn) {
            $old = $this->ownText($notification, $message);
            $new = [];

            foreach (['title', 'body'] as $part) {
                if (! isset($builtIn[$part])) {
                    continue;
                }

                $text = trim(str_replace("\r\n", "\n", $input[$message][$part] ?? $old[$part] ?? $builtIn[$part]));

                if ($text !== $builtIn[$part]) {
                    $new[$part] = $text;
                }
            }

            if ($new !== []) {
                $store[$message] = $new;
            }

            if ($new !== $old) {
                $said[] = 'teks "'.mb_strtolower($builtIn['label']).'" '.($new === [] ? 'kembali ke bawaan' : 'diubah');
            }
        }

        return [$store, $said];
    }

    /**
     * @param  array<string, list<int|string>>  $input
     * @return array{0: array<string, list<int|string>>, 1: list<string>}
     */
    private function newAudience(string $notification, array $input): array
    {
        $old = $this->audience($notification);
        $new = $this->cleanAudience([...$old, ...$input]);

        return [array_filter($new), $new === $old ? [] : ['penerima diubah']];
    }

    /**
     * @param  array<string, array<string, mixed>>  $catalog
     * @return list<array{label: string, reminders: list<array<string, mixed>>}>
     */
    private function present(array $catalog): array
    {
        $groups = [];

        foreach ($catalog as $key => $notification) {
            $messages = $notification['messages'] ?? [];
            $groups[$notification['group']][] = [
                'key' => $key,
                'label' => $notification['label'],
                'description' => $notification['description'],
                'panel' => $notification['panel'],
                'push' => $notification['push'],
                'switchable' => $key !== self::GENERAL,
                'active' => $this->active($key),
                'fields' => array_map(fn (string $field, array $definition): array => [
                    'key' => $field,
                    'type' => is_string($definition['default']) ? 'time' : 'number',
                    ...$definition,
                    'value' => $this->value($key, $field),
                ], array_keys($notification['fields']), $notification['fields']),
                'channels' => array_combine(self::CHANNELS, array_map(fn (string $channel): bool => $this->channel($key, $channel), self::CHANNELS)),
                'audience' => $this->audience($key),
                'codes' => $messages === [] ? [] : array_map(
                    fn (string $code, array $about): array => ['code' => $code, 'label' => $about[0], 'example' => $about[1]],
                    array_keys(NotificationCatalog::codes($key)), NotificationCatalog::codes($key),
                ),
                'messages' => array_map(fn (string $message, array $builtIn): array => [
                    'key' => $message,
                    'label' => $builtIn['label'],
                    'on' => $builtIn['on'],
                    'default' => ['title' => $builtIn['title'], 'body' => $builtIn['body'] ?? null],
                    'value' => ['title' => $builtIn['title'], 'body' => $builtIn['body'] ?? null, ...$this->ownText($key, $message)],
                ], array_keys($messages), $messages),
            ];
        }

        return array_map(fn (string $label, array $reminders): array => ['label' => $label, 'reminders' => $reminders], array_keys($groups), $groups);
    }

    private function value(string $notification, string $field): int|string
    {
        $definition = NotificationCatalog::all()[$notification]['fields'][$field];
        $stored = $this->stored()[$notification]['values'][$field] ?? null;

        // A stored value the limits no longer allow counts as not set.
        $allowed = get_debug_type($stored) === get_debug_type($definition['default'])
            && $stored >= $definition['min'] && $stored <= $definition['max'];

        return $allowed ? $stored : $definition['default'];
    }

    /** Whether the notification was built for this channel at all. */
    private function offers(string $notification, string $channel): bool
    {
        return NotificationCatalog::all()[$notification][$channel === 'panel' ? 'panel' : 'push'];
    }

    private function channel(string $notification, string $channel): bool
    {
        return $this->offers($notification, $channel) && ($this->stored()[$notification]['channels'][$channel] ?? true) !== false;
    }

    /**
     * What the Super Admin wrote instead of the built-in text.
     *
     * @return array{title?: string, body?: string}
     */
    private function ownText(string $notification, string $message): array
    {
        $stored = $this->stored()[$notification]['texts'][$message] ?? [];
        $builtIn = NotificationCatalog::message($notification, $message);

        return is_array($stored)
            ? array_filter(array_intersect_key($stored, ['title' => 1, 'body' => 1], $builtIn), fn (mixed $text): bool => is_string($text) && $text !== '')
            : [];
    }

    /**
     * @return array{roles: list<string>, unit_ids: list<int>, except_ids: list<int>, copy_roles: list<string>, copy_user_ids: list<int>}
     */
    private function audience(string $notification): array
    {
        return $this->cleanAudience($this->stored()[$notification]['audience'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $audience
     * @return array{roles: list<string>, unit_ids: list<int>, except_ids: list<int>, copy_roles: list<string>, copy_user_ids: list<int>}
     */
    private function cleanAudience(array $audience): array
    {
        $clean = [];

        foreach (self::AUDIENCE as $part => $nobody) {
            $list = array_unique(array_map(str_ends_with($part, '_ids') ? intval(...) : strval(...), (array) ($audience[$part] ?? $nobody)));
            sort($list);
            $clean[$part] = $list;
        }

        return $clean;
    }

    private function coversUnit(string $notification, int $unitId): bool
    {
        $unitIds = $this->audience($notification)['unit_ids'];

        return $unitIds === [] || in_array($unitId, $unitIds, true);
    }

    /**
     * Read once per request: the panels ask on every page.
     *
     * @return array<string, array{active: bool, values: array<string, mixed>, texts: array<string, mixed>, channels: array<string, mixed>, audience: array<string, mixed>}>
     */
    private function stored(): array
    {
        try {
            // Every column, not a list of them: the ones of a migration that has not run yet are just missing.
            return $this->stored ??= ReminderSetting::query()->get()
                ->mapWithKeys(fn (ReminderSetting $setting): array => [
                    $setting->reminder => [
                        'active' => $setting->is_active,
                        'values' => $setting->values ?? [],
                        'texts' => $setting->texts ?? [],
                        'channels' => $setting->channels ?? [],
                        'audience' => $setting->audience ?? [],
                    ],
                ])->all();
        } catch (QueryException) {
            // New code before its migration: every page asks this, so the built-in values keep the app open.
            return $this->stored = [];
        }
    }
}
