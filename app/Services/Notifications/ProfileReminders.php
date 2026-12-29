<?php

namespace App\Services\Notifications;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\User;

/**
 * Panel "Lengkapi profil" (user, 2026-12-28): every account with a pegawai in
 * Master Pegawai, except the Team Leaders and the Manager UL, completes its own
 * data on the profile page. The panel stays until nothing is missing.
 */
class ProfileReminders
{
    /** What Master Pegawai asks of a pegawai, in the order of the form. */
    public const FIELDS = [
        'contract_status' => 'Status Kontrak',
        'phone' => 'No. HP',
        'id_card_number' => 'No. KTP',
        'npwp' => 'No. NPWP',
        'personal_email' => 'Email',
        'address' => 'Alamat',
        'bpjs_kpj' => 'KPJ BPJS Ketenagakerjaan',
        'bpjs_member_code' => 'Kode TK BPJS Ketenagakerjaan',
        'bpjs_health_number' => 'No. BPJS Kesehatan',
        'dplk_account_number' => 'No. Rekening DPLK',
        'education_level' => 'Jenjang Pendidikan',
        'signature_path' => 'Tanda Tangan Digital',
    ];

    /** Not every pegawai has these: "Tidak punya" counts as filled in. */
    public const MAY_BE_ABSENT = ['npwp', 'bpjs_kpj', 'bpjs_member_code', 'bpjs_health_number', 'dplk_account_number'];

    /** How many of the missing fields the panel names. */
    private const SHOWN_FIELDS = 4;

    public function __construct(private ReminderSettings $settings) {}

    /**
     * What the account still has to fill in (null = complete, not asked, or switched off).
     *
     * @return array{filled: int, total: int, missing: list<string>, title: string, message: string, mobile_title: string, url: string}|null
     */
    public function pendingFor(User $user): ?array
    {
        if (! $this->settings->shows(ReminderSettings::PROFILE, $user)
            || ! $user->is_active || $user->hasRole(RoleName::ManagerUl) || $user->isTeamLeaderAccount()) {
            return null;
        }

        $employee = $user->employee ?? $this->unlinkedEmployee($user);

        if ($employee === null || ! $employee->is_active
            || Employee::isTeamLeaderPosition($employee->position)
            || $employee->position === EmployeePosition::ManagerUl->value) {
            return null;
        }

        $status = self::status($employee);

        if ($status['missing'] === []) {
            return null;
        }

        $left = count($status['missing']);
        $about = [
            'nama' => $user->name,
            'terisi' => $status['filled'],
            'total' => $status['total'],
            'jumlah' => $left,
            'daftar' => implode(', ', array_slice($status['missing'], 0, self::SHOWN_FIELDS)).($left > self::SHOWN_FIELDS ? ', dan '.($left - self::SHOWN_FIELDS).' lainnya' : ''),
        ];
        $text = $this->settings->text(ReminderSettings::PROFILE, 'panel', $about);

        return [
            ...$status,
            'title' => $text['title'],
            'message' => $text['body'],
            'mobile_title' => $this->settings->text(ReminderSettings::PROFILE, 'panel_hp', $about)['title'],
            'url' => route('profile.edit', absolute: false).'#data-pegawai',
        ];
    }

    /**
     * @return array{filled: int, total: int, missing: list<string>}
     */
    public static function status(Employee $employee): array
    {
        $absent = array_intersect(self::MAY_BE_ABSENT, $employee->not_owned_data ?? []);
        $missing = array_filter(
            self::FIELDS,
            fn (string $label, string $field): bool => blank($employee->getAttribute($field)) && ! in_array($field, $absent, true),
            ARRAY_FILTER_USE_BOTH,
        );

        return [
            'filled' => count(self::FIELDS) - count($missing),
            'total' => count(self::FIELDS),
            'missing' => array_values($missing),
        ];
    }

    /** The pegawai with the NIP of the account; opening the profile links them. */
    private function unlinkedEmployee(User $user): ?Employee
    {
        return blank($user->employee_id)
            ? null
            : Employee::query()->whereNull('user_id')->where('nip', $user->employee_id)->first();
    }
}
