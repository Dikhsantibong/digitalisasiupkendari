<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\TankFuelType;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operasi\FuelReceiptStoreRequest;
use App\Models\FuelReceipt;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Operasi (TL & Staf Operasi; operators through their
 * operasi.lapangan.* page permission). Page: pengusahaan/operasi/fuel-receipts/index.
 *
 * Fuel-delivery register (modul OPERASI, menu Input): manual entries of BBM
 * received from suppliers, feeding the administrative stock in the Berita Acara.
 */
class PengusahaanFuelReceiptController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView, PermissionName::OperasiLapanganFuelReceipt), 403);

        [$induk, $units, , $ulUnitIds] = $this->resolveOperasiUl($request, $user);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);

        $receipts = FuelReceipt::query()
            ->whereIn('unit_id', $ulUnitIds)
            ->whereYear('report_date', $year)
            ->whereMonth('report_date', $month)
            ->orderBy('report_date')
            ->get();

        return Inertia::render('pengusahaan/operasi/fuel-receipts/index', [
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'receipts' => $receipts->map(fn (FuelReceipt $receipt): array => [
                'id' => $receipt->id,
                'report_date' => $receipt->report_date->toDateString(),
                'fuel_type' => $receipt->fuel_type->value,
                'fuel_type_label' => $receipt->fuel_type->label(),
                'supplier' => $receipt->supplier,
                'do_number' => $receipt->do_number,
                'volume_liter' => $receipt->volume_liter,
                'price_per_liter' => $receipt->price_per_liter,
                'keterangan' => $receipt->keterangan,
            ])->all(),
            'totals' => [
                'hsd' => (float) $receipts->where('fuel_type', TankFuelType::Hsd)->sum('volume_liter'),
                'mfo' => (float) $receipts->where('fuel_type', TankFuelType::Mfo)->sum('volume_liter'),
            ],
            'options' => [
                'units' => $units->all(),
                'years' => range($year - 2, $year + 1),
                'fuel_types' => collect(TankFuelType::cases())
                    ->map(fn (TankFuelType $type): array => ['value' => $type->value, 'label' => $type->label()])
                    ->all(),
            ],
            'can_write' => $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganFuelReceipt),
        ]);
    }

    public function store(FuelReceiptStoreRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganFuelReceipt), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);

        FuelReceipt::query()->create([
            ...$request->safe()->except('unit_id'),
            'unit_id' => $induk->id,
            'input_by' => $user->id,
        ]);

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menambah penerimaan BBM {$ulLabel}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan BBM ditambahkan.']);

        return back();
    }

    public function destroy(Request $request, FuelReceipt $fuelReceipt): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganFuelReceipt), 403);
        abort_unless($this->canAccessOperasiUlUnit($user, (int) $fuelReceipt->unit_id), 403);

        $fuelReceipt->delete();

        $this->activityLogger->log(
            ActivityEvent::Deleted,
            'Menghapus penerimaan BBM',
            unit: $fuelReceipt->unit_id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan BBM dihapus.']);

        return back();
    }
}
