<?php

namespace App\Http\Requests\FuelFacility;

use App\Enums\FuelReceiptTransportMode;
use App\Models\FuelFacilityBbmReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenerimaanBbmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'transport_mode' => ['required', Rule::enum(FuelReceiptTransportMode::class)],
            'tanggal' => ['required', 'date'],
            'no_dokumen' => ['nullable', 'string', 'max:100'],
            'revisi' => ['nullable', 'string', 'max:30'],
            'tanggal_dokumen' => ['nullable', 'string', 'max:50'],
            'halaman' => ['nullable', 'string', 'max:30'],
            'no_delivery_order' => ['nullable', 'string', 'max:120'],
            'kode_gudang' => ['nullable', 'string', 'max:80'],
            'transportir' => ['nullable', 'string', 'max:160'],
            'volume_angkut' => ['nullable', 'string', 'max:120'],
            'tanki_storage' => ['nullable', 'string', 'max:120'],
            'keterlambatan' => ['nullable', 'string', 'max:120'],
            'temperatur' => ['nullable', 'string', 'max:60'],
            'density' => ['nullable', 'string', 'max:60'],
            'lokasi_ttd' => ['nullable', 'string', 'max:100'],
            'tanggal_ttd' => ['nullable', 'date'],
            'nama_transportir' => ['nullable', 'string', 'max:120'],
            'nama_petugas_penerima' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'details' => ['nullable', 'array'],
            'details.jam_keluar_depot' => ['nullable', 'string', 'max:60'],
            'details.jam_masuk_pltd' => ['nullable', 'string', 'max:60'],
            'details.no_pol_transportir' => ['nullable', 'string', 'max:120'],
            'details.no_segel' => ['nullable', 'string', 'max:255'],
            'details.tanggal_datang' => ['nullable', 'string', 'max:50'],
            'details.tanggal_keluar' => ['nullable', 'string', 'max:50'],
            'details.no_bl' => ['nullable', 'string', 'max:120'],
            'details.kompartemen' => ['nullable', 'array', 'max:3'],
            'details.kompartemen.*.kondisi_segel' => ['nullable', 'string', Rule::in(['', 'normal', 'abnormal'])],
            'details.kompartemen.*.sounding_depot' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.sounding_pltd' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.portside_mm' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.portside_status' => ['nullable', 'string', Rule::in(['', 'sesuai', 'tidak_sesuai'])],
            'details.kompartemen.*.starboard_mm' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.starboard_status' => ['nullable', 'string', Rule::in(['', 'sesuai', 'tidak_sesuai'])],
            'details.kompartemen.*.bunker_sebelum' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.bunker_sesudah' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.mutu_bbm' => ['nullable', 'string', Rule::in(['', 'normal', 'tidak_normal', 'rusak'])],
            'details.kompartemen.*.flowmeter_sebelum' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.flowmeter_sesudah' => ['nullable', 'string', 'max:60'],
            'details.kompartemen.*.kondisi_tangki' => ['nullable', 'string', Rule::in(['', 'kosong', 'tidak_kosong'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalizedPayload(): array
    {
        $validated = $this->validated();
        $mode = FuelReceiptTransportMode::from((string) $validated['transport_mode']);
        $rawDetails = is_array($validated['details'] ?? null) ? $validated['details'] : [];

        $noDokumen = trim((string) ($validated['no_dokumen'] ?? ''));

        return [
            'unit_id' => (int) $validated['unit_id'],
            'transport_mode' => $mode->value,
            'tanggal' => $validated['tanggal'],
            'no_dokumen' => $noDokumen !== '' ? $noDokumen : $mode->defaultDocumentNumber(),
            'revisi' => $this->nullableTrimmed($validated['revisi'] ?? null),
            'tanggal_dokumen' => $this->nullableTrimmed($validated['tanggal_dokumen'] ?? null),
            'halaman' => $this->nullableTrimmed($validated['halaman'] ?? null),
            'no_delivery_order' => $this->nullableTrimmed($validated['no_delivery_order'] ?? null),
            'kode_gudang' => $this->nullableTrimmed($validated['kode_gudang'] ?? null),
            'transportir' => $this->nullableTrimmed($validated['transportir'] ?? null),
            'volume_angkut' => $this->nullableTrimmed($validated['volume_angkut'] ?? null),
            'tanki_storage' => $mode === FuelReceiptTransportMode::Mobil
                ? $this->nullableTrimmed($validated['tanki_storage'] ?? null)
                : null,
            'keterlambatan' => $this->nullableTrimmed($validated['keterlambatan'] ?? null),
            'temperatur' => $this->nullableTrimmed($validated['temperatur'] ?? null),
            'density' => $this->nullableTrimmed($validated['density'] ?? null),
            'lokasi_ttd' => $this->nullableTrimmed($validated['lokasi_ttd'] ?? null) ?? 'KENDARI',
            'tanggal_ttd' => $validated['tanggal_ttd'] ?? $validated['tanggal'],
            'nama_transportir' => $this->nullableTrimmed($validated['nama_transportir'] ?? null),
            'nama_petugas_penerima' => $this->nullableTrimmed($validated['nama_petugas_penerima'] ?? null),
            'catatan' => $this->nullableTrimmed($validated['catatan'] ?? null),
            'details' => FuelFacilityBbmReceipt::normalizeDetailsFor($mode, $rawDetails),
        ];
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
