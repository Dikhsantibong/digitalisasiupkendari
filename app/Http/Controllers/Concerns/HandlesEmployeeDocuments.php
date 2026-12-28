<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\ContractStatus;
use App\Enums\EducationLevel;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The personal data and sertifikat of a pegawai, for the form of Master Pegawai
 * and for the pegawai's own profile page. The caller decides who may see them.
 */
trait HandlesEmployeeDocuments
{
    /**
     * @param  Closure(EmployeeCertificate): string  $certificateUrl
     * @return array<string, mixed>
     */
    private function presentPersonalData(Employee $employee, Closure $certificateUrl): array
    {
        return [
            'address' => $employee->address,
            'id_card_number' => $employee->id_card_number,
            'npwp' => $employee->npwp,
            'personal_email' => $employee->personal_email,
            'phone' => $employee->phone,
            'notes' => $employee->notes,
            'bpjs_kpj' => $employee->bpjs_kpj,
            'bpjs_member_code' => $employee->bpjs_member_code,
            'bpjs_health_number' => $employee->bpjs_health_number,
            'dplk_account_number' => $employee->dplk_account_number,
            'certificates' => $employee->certificates->map(fn (EmployeeCertificate $certificate): array => [
                'id' => $certificate->id,
                'name' => $certificate->name,
                'valid_until' => $certificate->valid_until?->toDateString(),
                'url' => $certificate->file_path !== null ? $certificateUrl($certificate) : null,
            ])->all(),
        ];
    }

    /**
     * The choices and upload limits of the personal data sections.
     *
     * @return array<string, mixed>
     */
    private function personalDataOptions(): array
    {
        return [
            'contract_statuses' => array_map(fn (ContractStatus $status): array => ['value' => $status->value, 'label' => $status->label()], ContractStatus::cases()),
            'education_levels' => array_map(fn (EducationLevel $level): array => ['value' => $level->value, 'label' => $level->label()], EducationLevel::cases()),
            'max_document_kb' => EmployeeRequest::maxDocumentKb(),
            'max_request_kb' => intdiv(ini_parse_quantity((string) ini_get('post_max_size')), 1024),
        ];
    }

    private function documentResponse(?string $path): StreamedResponse
    {
        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function documentDirectory(Employee $employee): string
    {
        return "pegawai/{$employee->id}";
    }

    /**
     * The sertifikat of the form. Files go to the private disk; an old file is
     * removed only once its replacement is saved.
     */
    private function saveDocuments(FormRequest $request, Employee $employee): void
    {
        $directory = self::documentDirectory($employee);
        $obsolete = [];

        if ($request->boolean('sync_certificates')) {
            /** @var array<int, array{id?: int|string|null, name: string, valid_until?: string|null}> $rows */
            $rows = $request->validated('certificates') ?? [];
            $current = $employee->certificates()->get()->keyBy('id');

            foreach ($rows as $index => $row) {
                $certificate = $current->pull((int) ($row['id'] ?? 0)) ?? $employee->certificates()->make();
                $certificate->name = $row['name'];
                // Not sent = left as it is.
                if (array_key_exists('valid_until', $row)) {
                    $certificate->valid_until = $row['valid_until'];
                }

                if ($request->hasFile("certificates.{$index}.file")) {
                    $obsolete[] = $certificate->file_path;
                    $certificate->file_path = $request->file("certificates.{$index}.file")->store($directory, 'local') ?: null;
                }

                $certificate->save();
            }

            foreach ($current as $removed) {
                $obsolete[] = $removed->file_path;
                $removed->delete();
            }
        }

        Storage::disk('local')->delete(array_filter($obsolete));
    }
}
