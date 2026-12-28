<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Services\Reports\ApprovalInbox;
use App\Services\Reports\SuperAdminApprovals;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Persetujuan: everything that waits for the user's decision — reports at
 * their step of the workflow (Koordinator / Team Leader / Manager UL), the
 * operators' pengajuan (e.g. the Project Leader) — what they signed, and the
 * Laporan Project they sign "Mengetahui" in. Open to accounts that approve
 * something ({@see ApprovalInbox::applies()}). The Super Admin gets a read-only
 * monitor of every approval instead ({@see SuperAdminApprovals}, user 2026-12-11).
 */
class ApprovalController extends Controller
{
    public function __construct(private readonly ApprovalInbox $inbox) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return $this->monitor($request);
        }

        abort_unless(ApprovalInbox::applies($user), 403);

        return Inertia::render('laporan/persetujuan', [
            'employee' => $user->employee?->only(['name', 'position']),
            'queue' => $this->inbox->queue($user),
            'requests' => $this->inbox->requests($user),
            'overtimes' => $this->inbox->overtimes($user),
            'mutasi_handovers' => $this->inbox->mutasiHandovers($user),
            // Daily Logsheet Operator review (user, 2026-12-11).
            'logsheet_reviews' => $this->inbox->logsheetReviews($user),
            'reviews_logsheet' => ApprovalInbox::reviewsLogsheet($user),
            'history' => $this->inbox->history($user),
            'acknowledgements' => $this->inbox->acknowledgements($user),
            'is_signer' => ApprovalInbox::isSigner($user),
            'decides_requests' => ApprovalInbox::decidesRequests($user),
            'receives_mutasi' => ApprovalInbox::receivesMutasi($user),
        ]);
    }

    /**
     * Super Admin: what waits for whom across the units and the decisions of a
     * month. No action here — approving stays with the signers.
     */
    private function monitor(Request $request): Response
    {
        $user = $request->user();
        $now = Carbon::now();
        $validated = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'type' => ['nullable', 'string', Rule::in(SuperAdminApprovals::TYPES)],
            'unit_id' => ['nullable', 'integer'],
        ]);
        $month = (int) ($validated['month'] ?? $now->month);
        $year = (int) ($validated['year'] ?? $now->year);
        $type = $validated['type'] ?? null;
        $unitId = isset($validated['unit_id']) ? (int) $validated['unit_id'] : null;
        $approvals = app(SuperAdminApprovals::class);

        return Inertia::render('admin/persetujuan/index', [
            'pending' => $approvals->pending($user),
            'history' => $approvals->history($user, $month, $year, $type, $unitId),
            'filters' => ['month' => $month, 'year' => $year, 'type' => $type, 'unit_id' => $unitId],
            'options' => [
                'units' => Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name'])->all(),
                'years' => range($now->year - 2, $now->year),
            ],
        ]);
    }
}
