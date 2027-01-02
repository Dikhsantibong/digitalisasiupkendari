<?php

namespace App\Services;

use App\Enums\EvidenceInput;
use App\Models\EvidenceSetting;
use App\Models\User;
use App\Support\RequiredEvidence;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Which foto eviden must be there before an input is saved (user, 2027-01-02:
 * "bisa di atur di wajibkan dan tidak wajib di akun super admin"), set on
 * Administrasi → Pengaturan Eviden for every unit at once. Wajib is the built-in
 * value; {@see RequiredEvidence} asks here, and the pages get optional() as the
 * shared prop `optionalEvidence`.
 */
#[Scoped]
class EvidenceSettings
{
    /** @var array<string, bool>|null input => wajib, only the ones that were ever set */
    private ?array $stored = null;

    public function required(EvidenceInput $input): bool
    {
        return $this->stored()[$input->value] ?? true;
    }

    /**
     * @return list<string> the inputs that are saved without a photo too
     */
    public function optional(): array
    {
        return array_values(array_map(
            fn (EvidenceInput $input): string => $input->value,
            array_filter(EvidenceInput::cases(), fn (EvidenceInput $input): bool => ! $this->required($input)),
        ));
    }

    /**
     * Every input under its bidang, as the page shows them.
     *
     * @return list<array{label: string, inputs: list<array{key: string, label: string, condition: string, required: bool}>}>
     */
    public function groups(): array
    {
        return collect(EvidenceInput::cases())
            ->groupBy(fn (EvidenceInput $input): string => $input->division())
            ->map(fn ($inputs, string $division): array => [
                'label' => $division,
                'inputs' => $inputs->map(fn (EvidenceInput $input): array => [
                    'key' => $input->value,
                    'label' => $input->label(),
                    'condition' => $input->condition(),
                    'required' => $this->required($input),
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * @param  array<string, bool|int|string>  $inputs  input => wajib; an input that is left out keeps its value
     * @return list<string> what changed, in words
     */
    public function save(array $inputs, User $user): array
    {
        $changed = array_values(array_filter(
            EvidenceInput::cases(),
            fn (EvidenceInput $input): bool => array_key_exists($input->value, $inputs) && (bool) $inputs[$input->value] !== $this->required($input),
        ));

        DB::transaction(function () use ($changed, $inputs, $user): void {
            foreach ($changed as $input) {
                EvidenceSetting::query()->updateOrCreate(
                    ['input' => $input->value],
                    ['is_required' => (bool) $inputs[$input->value], 'updated_by' => $user->id],
                );
            }
        });
        $this->stored = null;

        return array_map(
            fn (EvidenceInput $input): string => "{$input->division()} · {$input->label()}: ".($inputs[$input->value] ? 'wajib' : 'tidak wajib'),
            $changed,
        );
    }

    /**
     * @return array<string, bool>
     */
    private function stored(): array
    {
        if ($this->stored === null) {
            try {
                $this->stored = EvidenceSetting::query()->pluck('is_required', 'input')->all();
            } catch (QueryException) {
                // The code is on the server before its migration ran: everything stays wajib.
                $this->stored = [];
            }
        }

        return $this->stored;
    }
}
