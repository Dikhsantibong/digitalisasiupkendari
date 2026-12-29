<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\EquipmentCategory;
use App\Models\EquipmentCertificate;
use App\Models\K3PengusahaanCertificate;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanCertificateController extends Controller
{
    use AuthorizesFieldInput, ResolvesPengusahaanUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanView, PermissionName::K3PengusahaanInput), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);

        [$stored, $categories] = UlReportScope::run($induk, function () use ($induk): array {
            $stored = K3PengusahaanCertificate::query()
                ->where('unit_id', $induk->id)
                ->with('category:id,code')
                ->orderBy('jenis')
                ->get();

            if ($stored->isEmpty()) {
                $stored = EquipmentCertificate::query()
                    ->where('unit_id', $induk->id)
                    ->with('category:id,code')
                    ->orderBy('jenis')
                    ->get();
            }

            $categories = EquipmentCategory::query()
                ->where('unit_id', $induk->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('code')
                ->get(['code', 'name'])
                ->unique('code')
                ->values();

            return [$stored, $categories];
        });

        $rows = $stored
            ->map(fn (K3PengusahaanCertificate|EquipmentCertificate $c): array => [
                'category_code' => $c->category?->code,
                'jenis' => $c->jenis,
                'kapasitas' => $c->kapasitas,
                'lokasi' => $c->lokasi,
                'merk_manufacture' => $c->merk_manufacture,
                'no_seri' => $c->no_seri,
                'regulasi' => $c->regulasi,
                'ijin_awal_nomor' => $c->ijin_awal_nomor,
                'ijin_awal_tanggal' => $c->ijin_awal_tanggal?->format('Y-m-d'),
                'uji_terakhir_nomor' => $c->uji_terakhir_nomor,
                'uji_terakhir_tanggal' => $c->uji_terakhir_tanggal?->format('Y-m-d'),
                'uji_ulang_tanggal' => $c->uji_ulang_tanggal?->format('Y-m-d'),
                'batasan_uji' => $c->batasan_uji,
                'masa_berlaku_tahun' => $c->masa_berlaku_tahun,
                'keterangan' => $c->keterangan,
            ])
            ->all();

        return Inertia::render('pengusahaan/k3/certificate/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => ['unit_id' => $induk->id],
            'rows' => $rows,
            'options' => [
                'units' => $options->all(),
                'categories' => $categories
                    ->map(fn (EquipmentCategory $c): array => ['code' => $c->code, 'name' => $c->name])->all(),
            ],
            'can_write' => $this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolvePengusahaanUl($request, $user, requireParam: true);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'rows' => ['array'],
            'rows.*.category_code' => ['nullable', 'string', 'max:255'],
            'rows.*.jenis' => ['required', 'string', 'max:255'],
            'rows.*.kapasitas' => ['nullable', 'string', 'max:255'],
            'rows.*.lokasi' => ['nullable', 'string', 'max:255'],
            'rows.*.merk_manufacture' => ['nullable', 'string', 'max:255'],
            'rows.*.no_seri' => ['nullable', 'string', 'max:255'],
            'rows.*.regulasi' => ['nullable', 'string', 'max:255'],
            'rows.*.ijin_awal_nomor' => ['nullable', 'string', 'max:255'],
            'rows.*.ijin_awal_tanggal' => ['nullable', 'date'],
            'rows.*.uji_terakhir_nomor' => ['nullable', 'string', 'max:255'],
            'rows.*.uji_terakhir_tanggal' => ['nullable', 'date'],
            'rows.*.uji_ulang_tanggal' => ['nullable', 'date'],
            'rows.*.batasan_uji' => ['nullable', 'string', 'max:255'],
            'rows.*.masa_berlaku_tahun' => ['nullable', 'integer', 'min:0', 'max:255'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $categories = EquipmentCategory::query()
            ->whereIn('unit_id', $ulUnitIds)
            ->pluck('id', 'code');
        if ($categories->isEmpty()) {
            $categories = EquipmentCategory::query()->pluck('id', 'code');
        }

        DB::transaction(function () use ($validated, $induk, $ulUnitIds, $categories, $user): void {
            K3PengusahaanCertificate::query()->whereIn('unit_id', $ulUnitIds)->delete();

            foreach ($validated['rows'] ?? [] as $row) {
                K3PengusahaanCertificate::query()->create([
                    'unit_id' => $induk->id,
                    'equipment_category_id' => ! empty($row['category_code']) ? ($categories[$row['category_code']] ?? null) : null,
                    'jenis' => trim((string) $row['jenis']),
                    'kapasitas' => $row['kapasitas'] ?? null,
                    'lokasi' => $row['lokasi'] ?? null,
                    'merk_manufacture' => $row['merk_manufacture'] ?? null,
                    'no_seri' => $row['no_seri'] ?? null,
                    'regulasi' => $row['regulasi'] ?? null,
                    'ijin_awal_nomor' => $row['ijin_awal_nomor'] ?? null,
                    'ijin_awal_tanggal' => $row['ijin_awal_tanggal'] ?? null,
                    'uji_terakhir_nomor' => $row['uji_terakhir_nomor'] ?? null,
                    'uji_terakhir_tanggal' => $row['uji_terakhir_tanggal'] ?? null,
                    'uji_ulang_tanggal' => $row['uji_ulang_tanggal'] ?? null,
                    'batasan_uji' => $row['batasan_uji'] ?? null,
                    'masa_berlaku_tahun' => $row['masa_berlaku_tahun'] ?? null,
                    'keterangan' => $row['keterangan'] ?? null,
                    'input_by' => $user->id,
                ]);
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Daftar Sertifikasi Peralatan {$ulLabel}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Daftar Sertifikasi Peralatan berhasil disimpan.']);

        return back();
    }
}
