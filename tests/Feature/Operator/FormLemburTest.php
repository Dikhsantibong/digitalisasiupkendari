<?php

namespace Tests\Feature\Operator;

use App\Enums\OvertimeOrderStatus;
use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Models\OvertimeOrder;
use App\Models\OvertimeOrderStep;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\OvertimeOrderService;
use App\Services\Reports\ApprovalInbox;
use App\Services\Reports\ReportSignatories;
use App\Support\SpklNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Form lembur (SPKL) of the Pengajuan Absensi (user, 2026-12-28): made by an
 * employee, signed by the Koordinator, then the Team Leader once the hasil
 * pekerjaan is written, then the Manager UL, with the signatures of Data Pegawai.
 */
class FormLemburTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $serviceUnit;

    private Unit $unit;

    private User $operator;

    private Employee $operatorEmployee;

    private User $colleague;

    private Employee $colleagueEmployee;

    private User $koordinator;

    private Employee $koordinatorEmployee;

    private User $teamLeader;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        $this->seedAccessControl();
        $this->travelTo('2026-08-10 04:00:00');

        $this->serviceUnit = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji Coba']);
        $this->unit = Unit::factory()->create([
            'is_active' => true, 'name' => 'PLTD Uji-Coba', 'code' => 'PLTD-UJICOBA', 'service_unit_id' => $this->serviceUnit->id, 'tl_structure' => UnitTlStructure::Terpisah,
        ]);
        [$this->operator, $this->operatorEmployee] = $this->person('Andi', RoleName::Operator, ['regu' => 'A', 'position' => 'Operator', 'nip' => '111AAA']);
        [$this->colleague, $this->colleagueEmployee] = $this->person('Budi', RoleName::Operator, ['regu' => 'B', 'position' => 'Operator', 'nip' => '222BBB']);
        [$this->koordinator, $this->koordinatorEmployee] = $this->person('Citra', RoleName::KoordinatorOperasi, ['position' => 'Koordinator Operasi', 'nip' => '333CCC']);
        [$this->teamLeader] = $this->person('Dedi', RoleName::TeamLeaderOperasi, ['position' => 'Team Leader Operasi', 'nip' => '444DDD']);
        $this->manager = $this->userWithRole(RoleName::ManagerUl, $this->serviceUnit);
        Employee::factory()->create(['unit_id' => null, 'service_unit_id' => $this->serviceUnit->id, 'is_active' => true, 'name' => 'Eka', 'position' => 'Manager UL', 'nip' => '555EEE', 'user_id' => $this->manager->id]);
    }

    public function test_the_form_is_signed_by_the_koordinator_the_team_leader_and_the_manager_in_that_order(): void
    {
        $order = $this->submit(['employee_ids' => [$this->operatorEmployee->id, $this->colleagueEmployee->id]]);

        $this->assertSame('01/VIII/UUC/2026', $order->number);
        $this->assertSame(OvertimeOrderStatus::MenungguPenugasan, $order->status);
        $this->assertSame(['Andi', 'Budi'], $order->employees->pluck('name')->all());
        $this->assertSame(
            [['menugaskan', 'Koordinator MKP', 'Citra', '333CCC'], ['memeriksa', 'TL Operasi', 'Dedi', '444DDD'], ['mengetahui', 'Manager UL PLTD Uji Coba', 'Eka', '555EEE']],
            $order->steps->map(fn (OvertimeOrderStep $s): array => [$s->stage, $s->position, $s->name, $s->nip])->all(),
        );
        $this->assertSame(['Form lembur menunggu persetujuan Anda'], $this->titles($this->koordinator));
        $this->assertSame([], $this->titles($this->teamLeader));

        // Not out of turn, and never by the maker.
        foreach ([$this->operator, $this->teamLeader, $this->manager] as $other) {
            $this->actingAs($other)->post(route('operator.lembur.approve', $order))->assertForbidden();
        }

        $this->sign($this->koordinator, $order);
        $order->refresh();
        $this->assertSame(OvertimeOrderStatus::MenungguHasil, $order->status);
        $this->assertSame(['Isi hasil pekerjaan lembur'], $this->titles($this->operator));
        $this->assertSame(['Isi hasil pekerjaan lembur'], $this->titles($this->colleague));

        // The Team Leader checks a result, so not before it is written.
        $this->actingAs($this->teamLeader)->post(route('operator.lembur.approve', $order))->assertForbidden();
        $this->assertSame(0, count(app(ApprovalInbox::class)->overtimes($this->teamLeader->fresh())));

        // An assigned colleague may write it too.
        $this->actingAs($this->colleague)->post(route('operator.lembur.result', $order), ['result' => 'Selesai semua'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(OvertimeOrderStatus::MenungguPemeriksaan, $order->refresh()->status);
        $this->assertSame(['Hasil lembur menunggu pemeriksaan Anda'], $this->titles($this->teamLeader));

        $this->sign($this->teamLeader, $order);
        $this->assertSame(OvertimeOrderStatus::MenungguMengetahui, $order->refresh()->status);
        $this->assertSame(['Form lembur menunggu Anda ketahui'], $this->titles($this->manager));

        // Checked is checked: the result is closed.
        $this->actingAs($this->operator)->post(route('operator.lembur.result', $order), ['result' => 'Berubah'])->assertStatus(422);

        $this->sign($this->manager, $order);
        $order->refresh();
        $this->assertSame(OvertimeOrderStatus::Selesai, $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertTrue($order->steps->every(fn (OvertimeOrderStep $s): bool => $s->signed_at !== null));
        $this->assertContains('Form lembur selesai ditandatangani', $this->titles($this->operator));

        // Finished: nothing left to sign, cancel or change.
        $this->actingAs($this->manager)->post(route('operator.lembur.approve', $order))->assertForbidden();
        $this->actingAs($this->operator)->post(route('operator.lembur.cancel', $order))->assertStatus(422);
        $this->assertSame(0, AttendanceRequest::query()->count());
    }

    public function test_a_result_written_with_the_form_goes_straight_to_the_team_leader(): void
    {
        $order = $this->submit(['result' => 'selesai']);

        $this->sign($this->koordinator, $order);

        $this->assertSame(OvertimeOrderStatus::MenungguPemeriksaan, $order->refresh()->status);
        $this->assertSame([], $this->titles($this->operator));
    }

    public function test_a_signer_rejects_with_a_reason_and_the_form_stops(): void
    {
        $order = $this->submit();

        $this->actingAs($this->koordinator)->post(route('operator.lembur.reject', $order))->assertSessionHasErrors('note');
        $this->actingAs($this->teamLeader)->post(route('operator.lembur.reject', $order), ['note' => 'Bukan giliran'])->assertForbidden();
        $this->actingAs($this->koordinator)->post(route('operator.lembur.reject', $order), ['note' => 'Jam tidak sesuai'])->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(OvertimeOrderStatus::Ditolak, $order->status);
        $this->assertSame('Jam tidak sesuai', $order->rejection_reason);
        $this->assertSame(['Form lembur ditolak'], $this->titles($this->operator));
        $this->actingAs($this->koordinator)->post(route('operator.lembur.approve', $order))->assertForbidden();

        // The hours are free again, and the number is not used twice.
        $this->assertSame('02/VIII/UUC/2026', $this->submit()->number);
    }

    public function test_only_the_maker_cancels_and_only_people_on_the_form_write_the_result(): void
    {
        $order = $this->submit();

        $this->actingAs($this->colleague)->post(route('operator.lembur.cancel', $order))->assertForbidden();
        $this->actingAs($this->colleague)->post(route('operator.lembur.result', $order), ['result' => 'Selesai'])->assertForbidden();
        $this->actingAs($this->colleague)->get(route('operator.lembur.pdf', $order))->assertForbidden();

        $this->actingAs($this->operator)->post(route('operator.lembur.cancel', $order))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(OvertimeOrderStatus::Dibatalkan, $order->refresh()->status);
        $this->assertSame([], app(ApprovalInbox::class)->overtimes($this->koordinator->fresh()));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('invalidForms')]
    public function test_a_wrong_form_is_refused(array $data, string $field): void
    {
        $this->send($data)->assertSessionHasErrors($field);
        $this->assertSame(0, OvertimeOrder::query()->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidForms(): array
    {
        return [
            'nobody assigned' => [['employee_ids' => []], 'employee_ids'],
            'someone who is not on the Jadwal Shift' => [['employee_ids' => [999999]], 'employee_ids'],
            'ends before it starts' => [['end_date' => '2026-08-10', 'end_time' => '08:00'], 'ends_at'],
            'longer than a day' => [['end_date' => '2026-08-12'], 'ends_at'],
            'no uraian' => [['description' => ''], 'description'],
            'no sasaran' => [['target' => ''], 'target'],
            'no alasan' => [['reason' => ''], 'reason'],
            'unknown jenis' => [['day_type' => 'hari_raya'], 'day_type'],
        ];
    }

    public function test_nobody_is_ordered_twice_for_the_same_hours(): void
    {
        $first = $this->submit();

        $this->send(['start_time' => '23:30'])->assertSessionHasErrors('employee_ids');
        $this->assertStringContainsString("Andi sudah ada di SPKL {$first->number}", session('errors')->first('employee_ids'));

        // Directly after it, or somebody else at the same hours, is fine.
        $this->submit(['start_date' => '2026-08-11', 'start_time' => '08:00', 'end_time' => '10:00']);
        $this->submit(['employee_ids' => [$this->colleagueEmployee->id]]);
        $this->assertSame(3, OvertimeOrder::query()->count());
    }

    public function test_the_koordinator_orders_the_work_by_sending_the_form_but_never_their_own_overtime(): void
    {
        $sent = $this->submit(['employee_ids' => [$this->operatorEmployee->id]], $this->koordinator);
        $this->assertSame(OvertimeOrderStatus::MenungguHasil, $sent->status);
        $this->assertSame($this->koordinator->id, $sent->steps->first()->signed_by);
        $this->assertSame(['Isi hasil pekerjaan lembur'], $this->titles($this->operator));

        // Their own overtime is ordered by the Project Leader, or without one by the Team Leader.
        $own = $this->submit(['employee_ids' => [$this->koordinatorEmployee->id]], $this->koordinator);
        $this->assertSame(['TL Operasi', 'Dedi'], [$own->steps->first()->position, $own->steps->first()->name]);
        $this->assertSame(OvertimeOrderStatus::MenungguPenugasan, $own->status);

        $this->person('Fajar', RoleName::ProjectLeaderOperasi, ['position' => 'Project Leader']);
        app(ReportSignatories::class)->flush();
        $led = $this->submit(['employee_ids' => [$this->koordinatorEmployee->id], 'start_date' => '2026-08-20', 'end_date' => '2026-08-21'], $this->koordinator);
        $this->assertSame(['Project Leader', 'Fajar'], [$led->steps->first()->position, $led->steps->first()->name]);

        // The Koordinator never orders the Project Leader's overtime: the Team Leader does.
        $leader = Employee::query()->where('name', 'Fajar')->firstOrFail();
        $above = $this->submit(['employee_ids' => [$leader->id], 'start_date' => '2026-08-22', 'end_date' => '2026-08-23'], $leader->user);
        $this->assertSame('Dedi', $above->steps->first()->name);
    }

    public function test_each_bagian_goes_to_its_own_koordinator_and_team_leader(): void
    {
        [$harmes] = $this->person('Gilang', RoleName::Harmes, ['position' => Employee::POSITION_HARMES]);
        $harmesEmployee = $harmes->employee;
        $this->person('Hadi', RoleName::KoordinatorPemeliharaan, ['position' => 'Koordinator Pemeliharaan']);
        $this->person('Indra', RoleName::TeamLeaderPemeliharaan, ['position' => 'Team Leader Pemeliharaan']);

        $order = $this->submit(['employee_ids' => [$harmesEmployee->id]], $harmes);

        $this->assertSame('pemeliharaan', $order->division);
        $this->assertSame(['Hadi', 'Indra', 'Eka'], $order->steps->pluck('name')->all());
        $this->assertSame('TL Pemeliharaan', $order->steps[1]->position);
    }

    public function test_the_form_names_the_missing_signer_instead_of_getting_stuck(): void
    {
        Employee::query()->where('position', 'Manager UL')->get()->each->update(['is_active' => false]);

        $this->send()->assertSessionHasErrors('signers');
        $this->assertStringContainsString('Manager UL', session('errors')->first('signers'));
        $this->assertSame(0, OvertimeOrder::query()->count());
    }

    public function test_the_page_shows_the_forms_and_who_will_sign(): void
    {
        $order = $this->submit();

        $this->actingAs($this->operator)->get(route('operator.pengajuan.index', ['month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->component('operator/pengajuan/index')
                ->has('requests', 0)
                ->has('lembur', 1)
                ->where('lembur.0.number', $order->number)
                ->where('lembur.0.status_label', 'Menunggu Koordinator MKP')
                ->where('lembur.0.hours', 10)
                ->where('lembur.0.can', ['sign' => false, 'fill_result' => true, 'cancel' => true, 'resubmit' => false])
                ->where('lembur_signers.assigners.0.name', 'Citra')
                ->where('lembur_signers.checker.name', 'Dedi')
                ->where('lembur_signers.manager.name', 'Eka'));

        // A colleague who is not on it sees nothing; the Koordinator sees the unit's forms and signs here too.
        $this->actingAs($this->colleague)->get(route('operator.pengajuan.index'))->assertInertia(fn ($page) => $page->has('lembur', 0));
        $this->actingAs($this->koordinator)->get(route('operator.pengajuan.index'))
            ->assertInertia(fn ($page) => $page->has('lembur', 1)->where('lembur.0.can.sign', true)->where('lembur.0.sign_label', 'Setujui')->where('lembur.0.has_signature', false));

        // Still running: also in another month. Of another unit: never.
        $this->actingAs($this->operator)->get(route('operator.pengajuan.index', ['month' => 1, 'year' => 2026]))->assertInertia(fn ($page) => $page->has('lembur', 1));
        $elsewhere = OvertimeOrder::factory()->create(['unit_id' => Unit::factory()->create(['is_active' => true])->id]);
        $this->actingAs($this->koordinator)->get(route('operator.pengajuan.index'))->assertInertia(fn ($page) => $page->has('lembur', 1));
        $this->actingAs($this->koordinator)->get(route('operator.lembur.pdf', $elsewhere))->assertForbidden();
    }

    public function test_the_forms_wait_in_the_approval_inbox_of_each_signer(): void
    {
        $order = $this->submit(['result' => 'selesai']);

        $this->actingAs($this->koordinator)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->component('laporan/persetujuan')->has('overtimes', 1)->where('overtimes.0.number', $order->number)->where('auth.approvals', 1));
        $this->sign($this->koordinator, $order);
        $this->actingAs($this->teamLeader)->get(route('approvals.index'))->assertInertia(fn ($page) => $page->has('overtimes', 1)->where('overtimes.0.sign_label', 'Setujui Hasil'));
        $this->sign($this->teamLeader, $order);
        $this->assertSame(1, count($this->actingAs($this->manager)->get(route('approvals.index'))->inertiaProps('overtimes')));
        $this->actingAs($this->manager)->get(route('portal.index'))
            ->assertInertia(fn ($page) => $page->component('portal/manager')->has('overtimes', 1)->where('overtimes.0.sign_label', 'Ketahui')->where('counts.waiting', 1));
        $this->sign($this->manager, $order);
        $this->assertSame([], app(ApprovalInbox::class)->overtimes($this->manager->fresh()));
    }

    public function test_an_office_standing_in_for_the_koordinator_gets_the_form_in_their_inbox(): void
    {
        $this->koordinatorEmployee->update(['position' => 'Office Operasi']);
        app(ReportSignatories::class)->flush();
        $this->assertFalse(ApprovalInbox::isSigner($this->koordinator->fresh()));

        $order = $this->submit();

        $this->assertSame('Citra', $order->steps->first()->name);
        $this->assertTrue(ApprovalInbox::applies($this->koordinator->fresh()));
        $this->sign($this->koordinator, $order);
        $this->assertSame(OvertimeOrderStatus::MenungguHasil, $order->refresh()->status);
    }

    public function test_the_super_admin_follows_the_forms_but_signs_none(): void
    {
        $order = $this->submit();
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($superAdmin)->get(route('approvals.index', ['month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->component('admin/persetujuan/index')
                ->has('pending.absensi', 1)
                ->where('pending.absensi.0.title', 'Form Lembur · Andi')
                ->where('pending.absensi.0.detail', "SPKL {$order->number} · Menunggu Citra (Koordinator MKP)")
                ->has('pending.absensi.0.steps', 3)
                ->where('pending.absensi.0.steps.0.name', 'Citra')
                ->where('pending.absensi.0.steps.0.current', true)
                ->has('history', 0));
        $this->actingAs($superAdmin)->post(route('operator.lembur.approve', $order))->assertForbidden();

        $this->sign($this->koordinator, $order);
        $this->actingAs($superAdmin)->get(route('approvals.index', ['month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('pending.absensi', 0)->has('history', 1)->where('history.0.by', 'Citra · Koordinator MKP')->where('history.0.type', 'absensi'));
    }

    public function test_the_pdf_follows_the_form_and_carries_the_signatures_of_data_pegawai(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->image('ttd.png', 60, 20)->store('employee-signatures', 'public');
        $this->koordinatorEmployee->update(['signature_path' => $path]);
        $order = $this->submit(['day_type' => 'hari_libur', 'result' => 'selesai']);
        $this->sign($this->koordinator, $order);

        $this->actingAs($this->operator)->get(route('operator.lembur.pdf', $order))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="SPKL-01-VIII-UUC-2026.pdf"');

        $order->refresh()->load(['employees', 'steps.employee', 'unit']);
        $first = $order->steps->first();
        $html = view('operator.lembur-pdf', [
            'order' => $order, 'unitName' => app(OvertimeOrderService::class)->printedUnit($order->unit), 'logo' => 'LOGO', 'timezone' => 'Asia/Makassar',
            'signatures' => [$first->id => app(ReportSignatories::class)->signatureImage($first->employee)],
        ])->render();
        $text = preg_replace('/\s+/u', ' ', strip_tags($html));

        foreach ([
            'SURAT PERINTAH KERJA LEMBUR (SPKL)', ': 01/VIII/UUC/2026', ': ULPLTD UJI-COBA', '1. ANDI (111AAA)', 'Mengisi logsheet', 'All Unit', 'Mengganti jaga',
            ': 10/08/2026', 'Jam : 22.00', ': 11/08/2026', 'Jam : 08.00', 'selesai',
            'Yang menugaskan Kerja', ': CITRA', 'Koordinator MKP', 'Yang memeriksa Hasil Kerja', ': DEDI', 'TL Operasi', 'Mengetahui', ': EKA', 'Manager UL PLTD Uji Coba',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        // Only the ticked box and the signature of who has signed.
        $this->assertMatchesRegularExpression('/&nbsp;<\/span> Lembur Hari Kerja/', $html);
        $this->assertMatchesRegularExpression('/√<\/span> Lembur Hari Libur/', $html);
        $this->assertSame(1, substr_count($html, 'alt="Tanda tangan'));
        $this->assertStringContainsString('src="data:image/png;base64,', $html);
        $this->assertStringNotContainsStringIgnoringCase('pengusahaan', $text);
    }

    public function test_the_number_carries_the_code_of_the_unit(): void
    {
        $codes = [
            ['PLTD-WUAWUA', 'PLTD Wua-Wua', '07/XI/UWW/2026'],
            ['PLTD-WANGIWANGI', 'PLTD Wangi-Wangi', '07/XI/UWG/2026'],
            ['PLTD-POASIA', 'PLTD Poasia', '07/XI/UPO/2026'],
            ['PLTD-POASIA-CONT', 'PLTD Poasia Containerized', '07/XI/UPC/2026'],
        ];

        foreach ($codes as [$code, $name, $number]) {
            $this->assertSame($number, SpklNumber::make(new Unit(['code' => $code, 'name' => $name]), 7, 11, 2026));
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: User, 1: Employee}
     */
    private function person(string $name, RoleName $role, array $attributes): array
    {
        $user = $this->userWithRole($role, $this->unit);
        $employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => $name, 'regu' => null, 'user_id' => $user->id, ...$attributes]);

        return [$user, $employee];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->operator)->post(route('operator.lembur.store'), [
            'day_type' => 'hari_kerja', 'employee_ids' => [$this->operatorEmployee->id],
            'description' => 'Mengisi logsheet', 'target' => 'All Unit', 'reason' => 'Mengganti jaga',
            'start_date' => '2026-08-10', 'start_time' => '22:00', 'end_date' => '2026-08-11', 'end_time' => '08:00',
            ...$data,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function submit(array $data = [], ?User $user = null): OvertimeOrder
    {
        $this->send($data, $user)->assertRedirect()->assertSessionHasNoErrors();

        return OvertimeOrder::query()->with(['employees', 'steps'])->latest('id')->firstOrFail();
    }

    private function sign(User $user, OvertimeOrder $order): void
    {
        $this->actingAs($user)->post(route('operator.lembur.approve', $order))->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * @return list<string>
     */
    private function titles(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }
}
