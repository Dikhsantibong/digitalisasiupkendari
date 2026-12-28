<?php

namespace App\Http\Requests\Admin;

use App\Enums\ContractStatus;
use App\Enums\EducationLevel;
use App\Models\Employee;
use App\Models\User;
use App\Services\Operator\AttendanceRoster;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmployeeRequest extends FormRequest
{
    /** Largest scan of a sertifikat, in KB. */
    private const MAX_DOCUMENT_KB = 5120;

    /** A BPJS or DPLK number: its form differs per institution. */
    private const MEMBER_NUMBER = ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\/\-]*$/'];

    /** Fields the controller handles itself: files and the certificate list. */
    private const NOT_COLUMNS = [
        'signature', 'signature_base64', 'remove_signature',
        'sync_certificates', 'certificates',
    ];

    /**
     * Authorisation is handled by the controller's policy checks.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The limit the form tells: this server's PHP may allow less than ours.
     */
    public static function maxDocumentKb(): int
    {
        return (int) min(self::MAX_DOCUMENT_KB, floor(UploadedFile::getMaxFilesize() / 1024));
    }

    /**
     * A number typed as "7471 0101 …" is the same KTP.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('id_card_number')) {
            $this->merge(['id_card_number' => self::plainNumber((string) $this->input('id_card_number'))]);
        }
    }

    /** A KTP number without the spaces, dots and dashes it was typed with. */
    public static function plainNumber(string $number): string
    {
        return (string) preg_replace('/[\s.\-]+/', '', $number);
    }

    /**
     * Kontrak & data pribadi, also filled in the Data Tenaga Kerja of the
     * Project Leader.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function personalRules(): array
    {
        return [
            'contract_status' => ['nullable', Rule::enum(ContractStatus::class)],
            'address' => ['nullable', 'string', 'max:500'],
            'id_card_number' => ['nullable', 'digits:16'],
            'npwp' => ['nullable', 'string', 'max:32', 'regex:/^(?:\D*\d){15,16}\D*$/'],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[\d\s().\-]{8,}$/'],
            'education_level' => ['nullable', Rule::enum(EducationLevel::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'bpjs_kpj' => self::MEMBER_NUMBER,
            'bpjs_member_code' => self::MEMBER_NUMBER,
            'bpjs_health_number' => self::MEMBER_NUMBER,
            'dplk_account_number' => self::MEMBER_NUMBER,
        ];
    }

    /**
     * The sertifikat of an employee (null = one that is still to be saved).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function certificateRules(?int $employeeId): array
    {
        return [
            // Sent by the form: the list below is complete, what is not in it was taken off.
            'sync_certificates' => ['nullable', 'boolean'],
            'certificates' => ['nullable', 'array', 'max:20'],
            'certificates.*.id' => ['nullable', 'integer', Rule::exists('employee_certificates', 'id')->where('employee_id', $employeeId)],
            'certificates.*.name' => ['required', 'string', 'max:160'],
            'certificates.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:'.self::maxDocumentKb()],
            'certificates.*.valid_until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $id = $employee instanceof Employee ? $employee->getKey() : null;

        return [
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'service_unit_id' => ['nullable', 'integer', 'exists:service_units,id'],
            'name' => ['required', 'string', 'max:120'],
            'nip' => ['nullable', 'string', 'max:64', Rule::unique('employees', 'nip')->ignore($id)],
            'position' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'exists:users,id', Rule::unique('employees', 'user_id')->ignore($id)],
            'is_active' => ['required', 'boolean'],
            'regu' => ['nullable', Rule::in(AttendanceRoster::REGU)],
            'is_shift_leader' => ['nullable', 'boolean'],
            'signature' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'signature_base64' => ['nullable', 'string'],
            'remove_signature' => ['nullable', 'boolean'],
            ...self::personalRules(),
            ...self::certificateRules($id),
        ];
    }

    /**
     * A report-signer jabatan (Project Leader, Office, Koordinator, PIC PDM,
     * TL, Manager UL) may have only one active holder per unit, and a regu has
     * at most one active Leader Shift per unit.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->validateScope(...), $this->validateShiftLeader(...), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $key = Employee::signerAttributes(
                $this->input('position'),
                $this->filled('unit_id') ? $this->integer('unit_id') : null,
                $this->filled('service_unit_id') ? $this->integer('service_unit_id') : null,
                $this->boolean('is_active'),
            )['singleton_key'];
            if ($key === null) {
                return;
            }

            $employee = $this->route('employee');
            $holder = Employee::query()->where('singleton_key', $key)
                ->when($employee instanceof Employee, fn ($query) => $query->whereKeyNot($employee->getKey()))
                ->first();

            if ($holder !== null) {
                $validator->errors()->add('position', "Jabatan {$this->input('position')} di unit ini sudah dipegang pegawai aktif {$holder->name}. Nonaktifkan pegawai tersebut terlebih dahulu.");
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedAttributes(): array
    {
        $attributes = Arr::except($this->validated(), self::NOT_COLUMNS);
        $attributes['regu'] = $attributes['regu'] ?? null;
        // Only a regu member can lead it.
        $attributes['is_shift_leader'] = $attributes['regu'] !== null && (bool) ($attributes['is_shift_leader'] ?? false);

        return $attributes;
    }

    /**
     * The form only offers the units, UL and accounts of who fills it in; a
     * request made by hand may not go further. What the pegawai already has may
     * stay. First of the checks: the others name pegawai of the chosen unit.
     */
    private function validateScope(Validator $validator): void
    {
        /** @var User $editor */
        $editor = $this->user();

        $unitId = $this->newChoice($validator, 'unit_id');
        if ($unitId !== null && ! $editor->canAccessUnit($unitId)) {
            $validator->errors()->add('unit_id', 'Unit pembangkit ini di luar lingkup Anda.');
        }

        $serviceUnitId = $this->newChoice($validator, 'service_unit_id');
        if ($serviceUnitId !== null && ! $editor->canAccessServiceUnit($serviceUnitId)) {
            $validator->errors()->add('service_unit_id', 'Unit layanan ini di luar lingkup Anda.');
        }

        $userId = $this->newChoice($validator, 'user_id');
        if ($userId !== null && User::query()->linkableBy($editor)->whereKey($userId)->doesntExist()) {
            $validator->errors()->add('user_id', 'Akun ini di luar lingkup Anda. Minta Super Admin untuk menautkannya.');
        }
    }

    /** The id chosen in a valid field, unless the pegawai had it already. */
    private function newChoice(Validator $validator, string $field): ?int
    {
        if (! $this->filled($field) || $validator->errors()->has($field)) {
            return null;
        }

        $employee = $this->route('employee');
        $id = $this->integer($field);

        return $employee instanceof Employee && (int) $employee->getAttribute($field) === $id ? null : $id;
    }

    private function validateShiftLeader(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty() || ! $this->boolean('is_shift_leader')) {
            return;
        }

        if (! $this->filled('regu') || ! $this->filled('unit_id')) {
            $validator->errors()->add('is_shift_leader', 'Leader Shift harus punya unit pembangkit dan regu.');

            return;
        }

        if (! $this->boolean('is_active')) {
            return;
        }

        $employee = $this->route('employee');
        $leader = Employee::query()
            ->where('unit_id', $this->integer('unit_id'))->where('regu', $this->input('regu'))
            ->where('is_active', true)->where('is_shift_leader', true)
            ->when($employee instanceof Employee, fn ($query) => $query->whereKeyNot($employee->getKey()))
            ->first();

        if ($leader !== null) {
            $validator->errors()->add('is_shift_leader', "Regu {$this->input('regu')} di unit ini sudah punya Leader Shift: {$leader->name}.");
        }
    }

    /**
     * @return array<string, string>
     */
    public static function personalAttributes(): array
    {
        return [
            'contract_status' => 'status kontrak',
            'address' => 'alamat',
            'id_card_number' => 'No. KTP',
            'npwp' => 'No. NPWP',
            'personal_email' => 'email',
            'phone' => 'No. HP',
            'education_level' => 'jenjang pendidikan',
            'notes' => 'keterangan',
            'bpjs_kpj' => 'No. KPJ BPJS Ketenagakerjaan',
            'bpjs_member_code' => 'Kode TK BPJS Ketenagakerjaan',
            'bpjs_health_number' => 'No. BPJS Kesehatan',
            'dplk_account_number' => 'No. Rekening DPLK',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'unit_id' => 'unit pembangkit',
            'service_unit_id' => 'unit layanan',
            'name' => 'nama',
            'nip' => 'NID/NIP',
            'position' => 'jabatan',
            'user_id' => 'akun pengguna',
            'is_active' => 'status aktif',
            'regu' => 'regu',
            'is_shift_leader' => 'leader shift',
            'signature' => 'tanda tangan',
            ...self::personalAttributes(),
            ...self::certificateAttributes(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function certificateAttributes(): array
    {
        return [
            'certificates' => 'sertifikat',
            'certificates.*.name' => 'nama sertifikat',
            'certificates.*.file' => 'berkas sertifikat',
            'certificates.*.valid_until' => 'masa berlaku sertifikat',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function personalMessages(): array
    {
        return [
            'id_card_number.digits' => 'No. KTP harus 16 angka.',
            'npwp.regex' => 'No. NPWP harus 15 atau 16 angka.',
            'phone.regex' => 'No. HP hanya boleh berisi angka, minimal 8 angka.',
            'bpjs_kpj.regex' => 'No. KPJ hanya boleh berisi huruf dan angka.',
            'bpjs_member_code.regex' => 'Kode TK hanya boleh berisi huruf dan angka.',
            'bpjs_health_number.regex' => 'No. BPJS Kesehatan hanya boleh berisi huruf dan angka.',
            'dplk_account_number.regex' => 'No. Rekening DPLK hanya boleh berisi huruf dan angka.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...self::personalMessages(), ...self::certificateMessages()];
    }

    /**
     * @return array<string, string>
     */
    public static function certificateMessages(): array
    {
        return [
            'certificates.*.name.required' => 'Nama sertifikat wajib diisi.',
            'certificates.*.file.mimes' => 'Berkas sertifikat harus PDF atau gambar (JPG, PNG, WebP).',
            'certificates.*.file.max' => 'Berkas sertifikat terlalu besar.',
            'certificates.*.file.uploaded' => 'Berkas sertifikat gagal diunggah. Gunakan berkas yang lebih kecil.',
        ];
    }
}
