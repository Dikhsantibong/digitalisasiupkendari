<?php

namespace Tests\Concerns;

use App\Enums\EvidenceInput;
use App\Models\EvidenceSetting;
use App\Services\EvidenceSettings;

/**
 * Sets a foto eviden to wajib or tidak wajib, as a later request sees it after
 * the Super Admin saved Pengaturan Eviden.
 */
trait ChangesEvidenceSettings
{
    protected function setEvidenceRequired(EvidenceInput $input, bool $required): void
    {
        EvidenceSetting::query()->updateOrCreate(['input' => $input->value], ['is_required' => $required]);
        $this->app->forgetInstance(EvidenceSettings::class);
    }
}
