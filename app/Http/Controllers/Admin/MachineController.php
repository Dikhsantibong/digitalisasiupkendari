<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\FuelType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MachineRequest;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\Unit;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MachineController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Machine::class);

        $machines = Machine::query()
            ->visibleTo($request->user())
            ->with('unit:id,name', 'lubricantTypes:id,name')
            ->when($request->string('search')->trim()->value(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhere('serial_number', 'like', "%{$search}%");
                });
            })
            ->when($request->input('unit_id'), fn ($query, $id) => $query->where('unit_id', $id))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/machines/index', [
            'machines' => $machines->through(fn (Machine $machine): array => $this->presentMachine($machine)),
            'filters' => $request->only(['search', 'unit_id']),
            'options' => $this->options($request),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Machine::class);

        return Inertia::render('admin/machines/create', [
            'options' => $this->options($request),
        ]);
    }

    public function store(MachineRequest $request): RedirectResponse
    {
        $this->authorize('create', Machine::class);

        $machine = Machine::query()->create($request->validatedAttributes());
        $machine->lubricantTypes()->sync($request->lubricantTypeIds());

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menambah mesin {$machine->name}",
            $machine,
            unit: $machine->unit_id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin berhasil ditambahkan.']);

        return to_route('admin.machines.index');
    }

    public function edit(Request $request, Machine $machine): Response
    {
        $this->authorize('update', $machine);

        $machine->load('lubricantTypes:id,name');

        return Inertia::render('admin/machines/edit', [
            'machine' => $this->presentMachine($machine),
            'options' => $this->options($request),
        ]);
    }

    public function update(MachineRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorize('update', $machine);

        $machine->update($request->validatedAttributes());
        $machine->lubricantTypes()->sync($request->lubricantTypeIds());

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Mengubah data mesin {$machine->name}",
            $machine,
            properties: ['changed' => array_keys($machine->getChanges())],
            unit: $machine->unit_id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin berhasil diperbarui.']);

        return to_route('admin.machines.index');
    }

    public function destroy(Machine $machine): RedirectResponse
    {
        $this->authorize('delete', $machine);

        $name = $machine->name;
        $machine->delete();

        $this->activityLogger->log(
            ActivityEvent::Deleted,
            "Menghapus mesin {$name}",
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin berhasil dihapus.']);

        return back(fallback: route('admin.machines.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMachine(Machine $machine): array
    {
        return [
            'id' => $machine->id,
            'name' => $machine->name,
            'merk' => $machine->merk,
            'type' => $machine->type,
            'fuel_type' => $machine->fuel_type?->value,
            'serial_number' => $machine->serial_number,
            'engine_hp' => $machine->engine_hp,
            'engine_rpm' => $machine->engine_rpm,
            'tahun_pembuatan' => $machine->tahun_pembuatan,
            'tahun_operasi' => $machine->tahun_operasi,
            'trafo_merk' => $machine->trafo_merk,
            'trafo_tegangan' => $machine->trafo_tegangan,
            'trafo_kapasitas_kva' => $machine->trafo_kapasitas_kva,
            'sistem' => $machine->sistem,
            'tegangan_jaringan' => $machine->tegangan_jaringan,
            'daya_mampu_gross_kw' => $machine->daya_mampu_gross_kw,
            'daya_mampu_netto_kw' => $machine->daya_mampu_netto_kw,
            'daya_mampu_slo_kw' => $machine->daya_mampu_slo_kw,
            'daya_mampu_pasok_kw' => $machine->daya_mampu_pasok_kw,
            'status_pembangkit' => $machine->status_pembangkit,
            'slo_expired_at' => $machine->slo_expired_at?->toDateString(),
            'generator_merk' => $machine->generator_merk,
            'generator_type' => $machine->generator_type,
            'generator_serial_number' => $machine->generator_serial_number,
            'generator_volt' => $machine->generator_volt,
            'generator_kva' => $machine->generator_kva,
            'generator_cos_phi' => $machine->generator_cos_phi,
            'capacity_kw' => $machine->capacity_kw,
            'kwh_faktor_kali_produksi' => $machine->kwh_faktor_kali_produksi,
            'kwh_faktor_kali_ps' => $machine->kwh_faktor_kali_ps,
            'is_active' => $machine->is_active,
            'unit_id' => $machine->unit_id,
            'unit' => $machine->relationLoaded('unit') ? $machine->unit?->name : null,
            'lubricant_type_ids' => $machine->relationLoaded('lubricantTypes')
                ? $machine->lubricantTypes->pluck('id')->all()
                : [],
            'lubricant_types' => $machine->relationLoaded('lubricantTypes')
                ? $machine->lubricantTypes->pluck('name')->all()
                : [],
        ];
    }

    /**
     * Reference data for the machine forms and filters.
     *
     * @return array<string, mixed>
     */
    private function options(Request $request): array
    {
        return [
            'units' => Unit::query()
                ->visibleTo($request->user())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'lubricant_types' => LubricantType::query()
                ->visibleTo($request->user())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'unit_id'])
                ->all(),
            'fuel_types' => collect(FuelType::cases())
                ->map(fn (FuelType $type): array => ['value' => $type->value, 'label' => $type->label()])
                ->all(),
        ];
    }
}
