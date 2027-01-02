<?php

namespace Tests\Feature\Admin;

use App\Enums\EvidenceInput;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\EvidenceSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\EvidenceSettings;
use App\Support\PdmForms\PdmForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Administrasi → Pengaturan Eviden (user, 2027-01-02): the Super Admin sets the
 * foto eviden of every input to wajib or tidak wajib. What each input does with
 * it: {@see EvidenceSettingsInputsTest}.
 */
class EvidenceSettingsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
    }

    public function test_every_foto_eviden_is_wajib_until_it_is_switched_off(): void
    {
        $this->assertSame([], app(EvidenceSettings::class)->optional());

        $this->actingAs($this->admin)->get(route('admin.evidence-settings.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/evidence-settings/index')
                ->where('last_change', null)
                ->where('optionalEvidence', [])
                ->where('groups', function ($groups): bool {
                    $inputs = collect($groups)->flatMap(fn ($group) => $group['inputs']);

                    return collect($groups)->pluck('label')->all() === ['Operasi', 'Pemeliharaan', 'K3 & Keamanan', 'Logistik & Gudang', 'PdM', 'UP Kendari']
                        && $inputs->pluck('key')->all() === array_column(EvidenceInput::cases(), 'value')
                        && $inputs->every(fn ($input): bool => $input['required'] === true);
                }));
    }

    public function test_only_the_super_admin_opens_and_saves_the_page(): void
    {
        $unit = Unit::factory()->create();

        foreach ([RoleName::Operator, RoleName::KoordinatorOperasi, RoleName::TeamLeaderOperasi, RoleName::ProjectLeaderOperasi] as $role) {
            $this->actingAs($this->userWithRole($role, $unit))->get(route('admin.evidence-settings.index'))->assertForbidden();
            $this->save(['operasi-ptw' => false])->assertForbidden();
        }

        $this->assertSame(0, EvidenceSetting::query()->count());
    }

    public function test_a_change_is_saved_logged_and_reaches_every_page(): void
    {
        $this->actingAs($this->admin);
        $this->save(['operasi-ptw' => false, 'har-daily-meeting' => true])->assertSessionHasNoErrors()->assertRedirect();

        // Only what differs is stored and logged.
        $this->assertSame([['operasi-ptw', false, $this->admin->id]], EvidenceSetting::query()->get()->map(fn (EvidenceSetting $row): array => [$row->input, $row->is_required, $row->updated_by])->all());
        $log = ActivityLog::query()->where('description', 'like', 'Mengubah pengaturan foto eviden%')->sole();
        $this->assertStringContainsString('Operasi · Permit To Work (PTW): tidak wajib', $log->description);
        $this->assertSame(['Operasi · Permit To Work (PTW): tidak wajib'], $log->properties['perubahan']);

        $this->nextRequest();
        $this->get(route('admin.evidence-settings.index'))->assertInertia(fn ($page) => $page
            ->where('optionalEvidence', ['operasi-ptw'])
            ->where('last_change.by', $this->admin->name));

        // Every user's pages know it, so the red marks follow.
        $unit = Unit::factory()->create(['is_active' => true]);
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.input.permit-to-work.index', ['unit_id' => $unit->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('optionalEvidence', ['operasi-ptw']));

        // Saving the same again changes and logs nothing; back to wajib does.
        $this->actingAs($this->admin);
        $this->nextRequest();
        $this->save(['operasi-ptw' => false])->assertSessionHasNoErrors();
        $this->assertSame(1, ActivityLog::query()->where('description', 'like', 'Mengubah pengaturan foto eviden%')->count());
        $this->nextRequest();
        $this->save(['operasi-ptw' => true])->assertSessionHasNoErrors();
        $this->nextRequest();
        $this->assertSame([], app(EvidenceSettings::class)->optional());
        $this->assertTrue(EvidenceSetting::query()->sole()->is_required);
    }

    /** The PdM forms share one page and one store: each one that asks for a photo needs its own setting. */
    public function test_every_pdm_form_with_a_photo_has_its_setting(): void
    {
        foreach (PdmForms::all() as $form) {
            $asksPhoto = $form->recapOf() === null && in_array('images', array_column($form->fields(), 'type'), true);
            $this->assertSame($asksPhoto, EvidenceInput::tryFrom("pdm-{$form->key()}") !== null, $form->key());
        }
    }

    public function test_an_unknown_input_or_value_is_refused(): void
    {
        $this->actingAs($this->admin);

        $this->save(['tidak-ada' => false])->assertSessionHasErrors('inputs');
        $this->save(['operasi-ptw' => 'mungkin'])->assertSessionHasErrors('inputs.operasi-ptw');
        $this->save([])->assertSessionHasErrors('inputs');
        $this->assertSame(0, EvidenceSetting::query()->count());
    }

    public function test_before_the_migration_everything_stays_wajib(): void
    {
        Schema::drop('evidence_settings');

        foreach (EvidenceInput::cases() as $input) {
            $this->assertTrue(app(EvidenceSettings::class)->required($input), $input->value);
        }
        $unit = Unit::factory()->create(['is_active' => true]);
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.input.permit-to-work.index', ['unit_id' => $unit->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('optionalEvidence', []));
    }

    /** @param array<string, mixed> $inputs */
    private function save(array $inputs): TestResponse
    {
        return $this->put(route('admin.evidence-settings.update'), ['inputs' => $inputs]);
    }

    private function nextRequest(): void
    {
        $this->app->forgetInstance(EvidenceSettings::class);
    }
}
