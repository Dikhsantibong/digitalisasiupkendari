<?php

namespace Database\Factories;

use App\Enums\EvidenceInput;
use App\Models\EvidenceSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EvidenceSetting>
 */
class EvidenceSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'input' => EvidenceInput::OperasiPtw->value,
            'is_required' => false,
            'updated_by' => null,
        ];
    }
}
