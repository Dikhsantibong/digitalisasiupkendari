<?php

namespace App\Support;

use App\Enums\EvidenceInput;
use App\Services\EvidenceSettings;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Foto eviden is required on every input that has one (user, 2026-12-28), as
 * long as the Super Admin left it wajib on Pengaturan Eviden (user, 2027-01-02:
 * {@see EvidenceSettings}). A store lists the entries it is about to save, then
 * calls validate() before any upload reaches the disk. An entry saved without a
 * photo earlier (before this rule, or while it was not wajib) stays savable as
 * it is, so an old row never blocks its whole month sheet; a new entry needs a
 * photo and a saved photo can only be replaced. While it is not wajib, an entry
 * is saved with or without one and its photo may be removed.
 */
final class RequiredEvidence
{
    /** Entries named in the message; the rest is counted. */
    private const NAMED = 3;

    /** @var array<string, string> field => name of the entry */
    private array $missing = [];

    /** @param  EvidenceInput  $input  the photo these entries ask for; photo() names another one where an entry has two */
    public function __construct(private readonly EvidenceInput $input) {}

    /**
     * @param  string  $field  validation key of the photo
     * @param  string  $entry  what the photo belongs to, '' on a form with one photo
     * @param  bool  $savedWithout  the entry was already saved without a photo
     */
    public function photo(string $field, string $entry, bool $hasPhoto, bool $savedWithout = false, ?EvidenceInput $input = null): self
    {
        if (! $hasPhoto && ! $savedWithout && app(EvidenceSettings::class)->required($input ?? $this->input)) {
            $this->missing[$field] = trim($entry);
        }

        return $this;
    }

    /**
     * @throws ValidationException
     */
    public function validate(): void
    {
        if ($this->missing === []) {
            return;
        }

        $entries = array_values(array_unique(array_filter($this->missing, fn (string $entry): bool => $entry !== '')));
        $rest = count($entries) - self::NAMED;
        $message = 'Foto eviden wajib diunggah'
            .($entries === [] ? '' : ': '.implode('; ', array_slice($entries, 0, self::NAMED)))
            .($rest > 0 ? " dan {$rest} lainnya" : '').'.';

        throw ValidationException::withMessages(array_fill_keys(array_keys($this->missing), $message));
    }

    /**
     * Whether an entry with a single photo still has one after the save: a new
     * upload, or the current photo sent back (a request without the field keeps it).
     *
     * @param  array<string, mixed>  $input
     */
    public static function kept(array $input, mixed $upload, ?string $current, string $field = 'eviden'): bool
    {
        if ($upload instanceof UploadedFile) {
            return true;
        }

        return ($current ?? '') !== '' && (! array_key_exists($field, $input) || $input[$field] === $current);
    }

    /**
     * Whether the entries posted now were all saved before (nothing new that needs a photo).
     *
     * @param  array<int, string|int>  $now
     * @param  array<int, string|int>  $before
     */
    public static function nothingNew(array $now, array $before): bool
    {
        return array_diff($now, $before) === [];
    }

    /**
     * Program 5S 5R (Operasi, Pemeliharaan, K3): every hari & shift with a filled program.
     *
     * @param  array<string, mixed>  $validated  rows, synced_slots, keep_evidence, evidence
     * @param  array{unit_id: int, year: int, month: int}  $period
     * @param  class-string<Model>  $items
     * @param  class-string<Model>  $photos
     * @param  Closure(array<string, mixed>): bool  $isFilled
     *
     * @throws ValidationException
     */
    public static function program5s5r(EvidenceInput $input, array $validated, array $period, string $items, string $photos, Closure $isFilled): void
    {
        $slot = fn (array|Model $row): string => "{$row['day']}_{$row['shift']}";
        $savedPrograms = $items::query()->where($period)->get()
            ->filter(fn (Model $item): bool => $isFilled($item->getAttributes()))
            ->groupBy($slot)->map(fn (Collection $rows): array => $rows->pluck('program')->all());
        $savedPhotos = $photos::query()->where($period)->get()
            ->groupBy($slot)->map(fn (Collection $rows): array => $rows->pluck('id')->map(fn ($id): int => (int) $id)->all());

        $check = new self($input);
        foreach (collect($validated['rows'])->filter($isFilled)->groupBy($slot) as $key => $rows) {
            $saved = $savedPhotos->get($key, []);
            $synced = in_array($key, $validated['synced_slots'] ?? [], true)
                || array_key_exists($key, $validated['keep_evidence'] ?? [])
                || array_key_exists($key, $validated['evidence'] ?? []);
            $kept = $synced
                ? array_intersect($saved, array_map('intval', (array) ($validated['keep_evidence'][$key] ?? [])))
                : $saved;

            $check->photo(
                "evidence.{$key}",
                "tanggal {$rows[0]['day']} shift {$rows[0]['shift']}",
                $kept !== [] || array_filter((array) ($validated['evidence'][$key] ?? [])) !== [],
                $saved === [] && self::nothingNew($rows->pluck('program')->all(), $savedPrograms->get($key, [])),
            );
        }
        $check->validate();
    }
}
